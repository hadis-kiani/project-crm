<?php
/**
 * Web installer for shared cPanel hosting (no SSH/terminal needed).
 * - Checks PHP extensions, connects to MySQL (production) or SQLite (local/demo),
 *   executes the bundled schema, seeds settings, creates the clinic admin,
 *   writes app/config.local.php, then locks itself with install.lock.
 */
error_reporting(E_ALL & ~E_DEPRECATED);

$root = __DIR__;
$lockFile = $root . '/install.lock';
$configFile = $root . '/app/config.local.php';
$errors = [];
$done = false;
$cronTokenPreview = '';

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function normMobileInstall(string $m): string {
    $m = strtr($m, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
    $m = preg_replace('/[^0-9]/', '', $m) ?? '';
    if (strpos($m, '0098') === 0) $m = '0' . substr($m, 4);
    elseif (strpos($m, '98') === 0 && strlen($m) === 12) $m = '0' . substr($m, 2);
    return $m;
}
function splitSql(string $sql): array {
    // Our bundled schema has no semicolons inside string literals.
    $parts = array_map('trim', explode(";\n", $sql));
    return array_values(array_filter($parts, static fn($s) => $s !== ''));
}

if (is_file($lockFile)) {
    // Locked: installation already completed. (Delete install.lock via File Manager to reinstall.)
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>نصب انجام شده است</title></head>'
        . '<body style="font-family:Tahoma;text-align:center;padding:50px 20px"><h1>سامانه قبلاً نصب شده است</h1>'
        . '<p>برای نصب مجدد، ابتدا با مدیر هاست از File Manager فایل <code dir="ltr">install.lock</code> را حذف کنید.</p>'
        . '<p><a href="index.php">رفتن به سامانه</a></p></body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $driver = ($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
    $clinicName = trim((string)($_POST['clinic_name'] ?? '')) ?: 'کلینیک دامپزشکی';
    $adminName = trim((string)($_POST['admin_name'] ?? ''));
    $adminMobile = normMobileInstall((string)($_POST['admin_mobile'] ?? ''));
    $adminPass = (string)($_POST['admin_password'] ?? '');

    if ($adminName === '') $errors[] = 'نام مدیر کلینیک را وارد کنید.';
    if (!preg_match('/^09\d{9}$/', $adminMobile)) $errors[] = 'شماره موبایل مدیر معتبر نیست (مثال: 09123456789).';
    if (strlen($adminPass) < 8) $errors[] = 'رمز مدیر باید دست‌کم ۸ کاراکتر باشد.';

    $dbCfg = ['driver' => $driver];
    if ($driver === 'mysql') {
        $dbCfg += [
            'host' => trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost',
            'port' => (int)($_POST['db_port'] ?? 3306),
            'name' => trim((string)($_POST['db_name'] ?? '')),
            'user' => trim((string)($_POST['db_user'] ?? '')),
            'pass' => (string)($_POST['db_pass'] ?? ''),
            'charset' => 'utf8mb4',
        ];
        if ($dbCfg['name'] === '' || $dbCfg['user'] === '') $errors[] = 'نام دیتابیس و کاربر دیتابیس را در cPanel ساخته و وارد کنید.';
    } else {
        $dbCfg['path'] = $root . '/storage/database.sqlite';
    }

    $pdo = null;
    if (!$errors) {
        try {
            if ($driver === 'mysql') {
                if (!in_array('mysql', PDO::getAvailableDrivers(), true)) throw new RuntimeException('افزونه pdo_mysql روی این هاست فعال نیست.');
                $dsn = "mysql:host={$dbCfg['host']};port={$dbCfg['port']};dbname={$dbCfg['name']};charset=utf8mb4";
                $pdo = new PDO($dsn, $dbCfg['user'], $dbCfg['pass']);
            } else {
                if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) throw new RuntimeException('افزونه pdo_sqlite فعال نیست.');
                if (!is_dir($root . '/storage')) @mkdir($root . '/storage', 0775, true);
                $pdo = new PDO('sqlite:' . $dbCfg['path']);
                $pdo->exec('PRAGMA foreign_keys = ON');
            }
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $schemaFile = $root . '/database/' . ($driver === 'mysql' ? 'schema.mysql.sql' : 'schema.sqlite.sql');
            $sql = (string)file_get_contents($schemaFile);
            foreach (splitSql($sql) as $stmt) $pdo->exec($stmt);

            // Admin user
            $stmt = $pdo->prepare("INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('admin', ?, ?, ?)");
            $stmt->execute([$adminName, $adminMobile, password_hash($adminPass, PASSWORD_DEFAULT)]);

            // Seed settings (defaults + clinic name + cron token)
            $cronTokenPreview = bin2hex(random_bytes(16));
            $defaults = [
                'clinic_name' => $clinicName, 'primary_color' => '#0f766e', 'whitelabel_enabled' => '0',
                'max_unvisited_animals_per_customer' => '3', 'allow_admin_override_cap' => '1',
                'default_visit_minutes' => '30', 'buffer_after_appointment_minutes' => '10',
                'calendar_mode' => 'jalali', 'timezone' => 'Asia/Tehran', 'max_photo_mb' => '5',
                'backup_keep_local_count' => '7', 'cron_token' => $cronTokenPreview,
            ];
            $ins = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
            foreach ($defaults as $k => $v) $ins->execute([$k, $v]);

            // Write config (protected by app/.htaccess + root deny rules)
            $config = ['db' => $dbCfg, 'cron_token' => $cronTokenPreview];
            $php = "<?php\n// Generated by install.php — do not share. Regenerate by reinstalling.\nreturn " . var_export($config, true) . ";\n";
            if (file_put_contents($configFile, $php) === false) throw new RuntimeException('نوشتن فایل کانفیگ ممکن نشد؛ مجوز پوشه app را بررسی کنید.');
            @chmod($configFile, 0640);

            foreach ([$root . '/uploads/animals', $root . '/storage/backups'] as $d) {
                if (!is_dir($d)) @mkdir($d, 0775, true);
            }
            file_put_contents($lockFile, 'installed at ' . date('c') . "\n");

            // Audit install (best effort, plain insert)
            try {
                $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity, meta, ip) VALUES (NULL, 'system.install', 'system', ?, ?)")
                    ->execute([json_encode(['driver' => $driver], JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? null]);
            } catch (Throwable $e) {}

            $done = true;
        } catch (Throwable $e) {
            $errors[] = 'خطا در نصب: ' . $e->getMessage();
        }
    }
}

$extChecks = [
    'PDO' => extension_loaded('pdo'),
    'pdo_mysql (تولید)' => in_array('mysql', class_exists('PDO', false) ? PDO::getAvailableDrivers() : [], true),
    'pdo_sqlite (توسعه)' => in_array('sqlite', class_exists('PDO', false) ? PDO::getAvailableDrivers() : [], true),
    'mbstring' => extension_loaded('mbstring'),
    'gd (تغییر سایز عکس)' => extension_loaded('gd'),
    'zip' => extension_loaded('zip'),
    'curl (تلگرام/بله)' => extension_loaded('curl'),
    'fileinfo' => extension_loaded('fileinfo'),
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب سامانه کلینیک دامپزشکی</title>
<style>
body{font-family:Tahoma,Arial,sans-serif;background:#f4f6f8;color:#1f2937;margin:0;padding:24px}
.card{max-width:640px;margin:20px auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:28px;box-shadow:0 6px 24px rgba(0,0,0,.06)}
h1{font-size:21px;margin-top:0} label{display:block;margin:12px 0 4px;font-weight:700;font-size:14px}
input,select{width:100%;padding:10px;border:1px solid #d1d5db;border-radius:10px;font-family:inherit;box-sizing:border-box}
button{background:#0f766e;color:#fff;border:none;padding:12px 22px;border-radius:10px;font-family:inherit;font-size:16px;cursor:pointer;width:100%;margin-top:18px}
.error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:10px;padding:10px 14px;margin:8px 0}
.ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;border-radius:10px;padding:12px 14px}
.muted{color:#6b7280;font-size:13px}
.checks{font-size:13px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:10px 14px;margin:14px 0}
code{direction:ltr}
[dir=ltr]{text-align:left}
</style>
</head>
<body>
<main class="card">
  <h1>🐾 نصب سامانه مدیریت کلینیک دامپزشکی</h1>
  <p class="muted">بدون نیاز به SSH و ترمینال — فقط یک بار. PHP فعلی: <code dir="ltr"><?= h(PHP_VERSION) ?></code></p>

  <div class="checks">
    <strong>بررسی افزونه‌ها:</strong>
    <?php foreach ($extChecks as $name => $ok): ?>
      <div><?= $ok ? '✅' : '⚠️' ?> <?= h($name) ?></div>
    <?php endforeach; ?>
  </div>

  <?php foreach ($errors as $err): ?><div class="error"><?= h($err) ?></div><?php endforeach; ?>

  <?php if ($done): ?>
    <div class="ok">
      <p><strong>نصب با موفقیت انجام شد.</strong></p>
      <p>ورود مدیر: <a href="index.php">صفحه ورود</a> با شماره موبایل مدیر و رمزی که تعیین کردید.</p>
      <p>توکن کرون شما: <code dir="ltr"><?= h($cronTokenPreview) ?></code></p>
      <p class="muted">در cPanel ← Cron Jobs دستورها را طبق راهنمای docs/04-cpanel-deployment.md اضافه کنید. برای امنیت، فایل‌ها را دست نزنید؛ نصاب قفل شده است.</p>
    </div>
  <?php else: ?>
    <form method="post">
      <label>نوع دیتابیس</label>
      <select name="driver" onchange="document.getElementById('mysqlFields').style.display=this.value==='mysql'?'block':'none'">
        <option value="mysql">MySQL — هاست cPanel (پیشنهادی تولید)</option>
        <option value="sqlite">SQLite — فقط توسعه/دموی محلی</option>
      </select>

      <div id="mysqlFields">
        <label>هاست دیتابیس</label>
        <input type="text" name="db_host" dir="ltr" value="localhost">
        <label>پورت</label>
        <input type="number" name="db_port" dir="ltr" value="3306">
        <label>نام دیتابیس (از cPanel ← MySQL Databases)</label>
        <input type="text" name="db_name" dir="ltr" placeholder="cpanelusername_vetclinic">
        <label>کاربر دیتابیس</label>
        <input type="text" name="db_user" dir="ltr">
        <label>رمز دیتابیس</label>
        <input type="password" name="db_pass" dir="ltr">
      </div>

      <label>نام کلینیک</label>
      <input type="text" name="clinic_name" value="کلینیک دامپزشکی">

      <h2 style="font-size:17px;margin-top:22px">حساب مدیر کلینیک</h2>
      <label>نام مدیر</label>
      <input type="text" name="admin_name" required>
      <label>شماره موبایل مدیر (نام ورود)</label>
      <input type="tel" name="admin_mobile" dir="ltr" placeholder="09123456789" required>
      <label>رمز عبور مدیر (دست‌کم ۸ کاراکتر)</label>
      <input type="password" name="admin_password" required>

      <button type="submit">نصب سامانه</button>
      <p class="muted">با نصب، جداول دیتابیس ساخته می‌شوند. اگر جداول از قبل وجود داشته باشند خطا می‌گیرید؛ برای نصب مجدد ابتدا دیتابیس را خالی کنید و install.lock را حذف کنید.</p>
    </form>
  <?php endif; ?>
</main>
</body>
</html>
