<?php
/**
 * Web install wizard for shared cPanel hosting (no SSH/terminal needed).
 *
 * 5 steps: (1) requirements check (2) database (+ live connection test)
 *          (3) clinic & admin account (4) review & install (5) done / next steps.
 * On install it executes the bundled schema, seeds settings, creates the
 * clinic admin, writes app/config.local.php, then locks itself (install.lock).
 *
 * Progress is kept in the server-side PHP session (never in the page URL),
 * every POST is CSRF-protected, and the admin password is only ever kept
 * in the session as a password_hash.
 */
error_reporting(E_ALL & ~E_DEPRECATED);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
}

$root = __DIR__;
$lockFile = $root . '/install.lock';
$configFile = $root . '/app/config.local.php';

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function normMobileInstall(string $m): string {
    $m = strtr($m, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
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

function csrf_token(): string {
    if (empty($_SESSION['install_csrf'])) $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
    return (string)$_SESSION['install_csrf'];
}
function csrf_ok(): bool {
    $given = (string)($_POST['csrf_token'] ?? '');
    return !empty($_SESSION['install_csrf']) && hash_equals((string)$_SESSION['install_csrf'], $given);
}
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">'; }

// ---- Locked state: installation already completed ---------------------------
if (is_file($lockFile)) {
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>نصب انجام شده است</title></head>'
        . '<body style="font-family:Tahoma;text-align:center;padding:50px 20px"><h1>سامانه قبلاً نصب شده است</h1>'
        . '<p>برای نصب مجدد، ابتدا با مدیر هاست از File Manager فایل <code dir="ltr">install.lock</code> را حذف کنید.</p>'
        . '<p><a href="index.php">رفتن به سامانه</a></p></body></html>';
    exit;
}

// ---- Wizard state ------------------------------------------------------------
$defaults = [
    'driver' => 'mysql', 'db_host' => 'localhost', 'db_port' => '3306',
    'db_name' => '', 'db_user' => '', 'db_pass' => '',
    'clinic_name' => 'کلینیک دامپزشکی', 'clinic_phone' => '',
    'admin_name' => '', 'admin_mobile' => '', 'admin_pass_hash' => '',
];
$data = array_merge($defaults, (array)($_SESSION['install_wizard'] ?? []));
$saveWizard = static function () use (&$data): void { $_SESSION['install_wizard'] = $data; };

$stepLabels = [1 => 'نیازمندی‌ها', 2 => 'پایگاه‌داده', 3 => 'کلینیک و مدیر', 4 => 'بازبینی و نصب', 5 => 'پایان'];
$step = max(1, min(4, (int)($_GET['step'] ?? 1)));
$errors = [];
$done = false;
$cronTokenPreview = '';

// ---- Live database-connection test (AJAX, JSON) ------------------------------
if (($_GET['action'] ?? '') === 'test_db') {
    header('Content-Type: application/json; charset=utf-8');
    $reply = static function (bool $ok, string $msg): void {
        echo json_encode(['ok' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    };
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $reply(false, 'درخواست نامعتبر است.');
    if (!csrf_ok()) $reply(false, 'نشست نصب منقضی شده است؛ صفحه را تازه‌سازی کنید.');

    $driver = (($_POST['driver'] ?? 'mysql') === 'sqlite') ? 'sqlite' : 'mysql';
    try {
        if ($driver === 'mysql') {
            if (!in_array('mysql', PDO::getAvailableDrivers(), true)) $reply(false, 'افزونه pdo_mysql روی این هاست فعال نیست.');
            $host = trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost';
            $port = (int)($_POST['db_port'] ?? 3306);
            $name = trim((string)($_POST['db_name'] ?? ''));
            $user = trim((string)($_POST['db_user'] ?? ''));
            $pass = (string)($_POST['db_pass'] ?? '');
            if ($name === '' || $user === '') $reply(false, 'نام دیتابیس و کاربر دیتابیس را در cPanel ساخته و وارد کنید.');
            new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass,
                [PDO::ATTR_TIMEOUT => 5]);
            $reply(true, 'اتصال به MySQL برقرار شد. ✅');
        }
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) $reply(false, 'افزونه pdo_sqlite فعال نیست.');
        $dir = $root . '/storage';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        if (!is_writable($dir)) $reply(false, 'پوشه storage قابل نوشتن نیست؛ مجوز آن را بررسی کنید.');
        $reply(true, 'محیط SQLite آماده است (فقط توسعه/دمو). ✅');
    } catch (Throwable $e) {
        $reply(false, 'اتصال ناموفق بود: ' . $e->getMessage());
    }
}

// ---- Requirements (shared by step 1 and the review) --------------------------
$pdoDrivers = class_exists('PDO', false) ? PDO::getAvailableDrivers() : [];
$extChecks = [
    'PHP 8.1 یا بالاتر' => version_compare(PHP_VERSION, '8.1.0', '>='),
    'PDO' => extension_loaded('pdo'),
    'pdo_mysql (تولید)' => in_array('mysql', $pdoDrivers, true),
    'pdo_sqlite (توسعه/دمو)' => in_array('sqlite', $pdoDrivers, true),
    'mbstring' => extension_loaded('mbstring'),
    'gd (تغییر سایز عکس)' => extension_loaded('gd'),
    'zip (بکاپ)' => extension_loaded('zip'),
    'curl (تلگرام/بله)' => extension_loaded('curl'),
    'fileinfo' => extension_loaded('fileinfo'),
];
$dirChecks = [
    'پوشه app (نوشتن config.local.php)' => is_writable($root . '/app'),
    'پوشه storage' => is_writable($root . '/storage') || (!is_dir($root . '/storage') && is_writable($root)),
    'پوشه uploads/animals' => is_dir($root . '/uploads/animals') ? is_writable($root . '/uploads/animals') : is_writable($root . '/uploads'),
    'فایل‌های schema' => is_file($root . '/database/schema.mysql.sql') && is_file($root . '/database/schema.sqlite.sql'),
];
$blockingReqs = !$extChecks['PHP 8.1 یا بالاتر']
    || (!$extChecks['pdo_mysql (تولید)'] && !$extChecks['pdo_sqlite (توسعه/دمو)']);

// ---- Form handling -------------------------------------------------------------
$collectDb = static function () use (&$data): void {
    $data['driver'] = (($_POST['driver'] ?? 'mysql') === 'sqlite') ? 'sqlite' : 'mysql';
    $data['db_host'] = trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost';
    $data['db_port'] = (string)(int)($_POST['db_port'] ?? 3306);
    $data['db_name'] = trim((string)($_POST['db_name'] ?? ''));
    $data['db_user'] = trim((string)($_POST['db_user'] ?? ''));
    $data['db_pass'] = (string)($_POST['db_pass'] ?? '');
    $data['db_validated'] = false;
};
$collectAdmin = static function () use (&$data): void {
    $data['clinic_name'] = trim((string)($_POST['clinic_name'] ?? '')) ?: 'کلینیک دامپزشکی';
    $data['clinic_phone'] = trim((string)($_POST['clinic_phone'] ?? ''));
    $data['admin_name'] = trim((string)($_POST['admin_name'] ?? ''));
    $data['admin_mobile'] = normMobileInstall((string)($_POST['admin_mobile'] ?? ''));
};

function tryDbConnect(array $data, string $root): void {
    if ($data['driver'] === 'mysql') {
        if (!in_array('mysql', PDO::getAvailableDrivers(), true)) throw new RuntimeException('افزونه pdo_mysql روی این هاست فعال نیست.');
        new PDO("mysql:host={$data['db_host']};port={$data['db_port']};dbname={$data['db_name']};charset=utf8mb4",
            $data['db_user'], $data['db_pass'], [PDO::ATTR_TIMEOUT => 5]);
    } else {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) throw new RuntimeException('افزونه pdo_sqlite فعال نیست.');
        if (!is_dir($root . '/storage')) @mkdir($root . '/storage', 0775, true);
        if (!is_writable($root . '/storage')) throw new RuntimeException('پوشه storage قابل نوشتن نیست.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedStep = max(1, min(5, (int)($_POST['step'] ?? 1)));
    $action = (string)($_POST['action'] ?? 'next');

    if (!csrf_ok()) {
        $errors[] = 'نشست نصب منقضی شده است؛ لطفاً صفحه را تازه‌سازی کنید و دوباره تلاش کنید.';
        $step = $postedStep;
    } elseif ($action === 'back') {
        if ($postedStep === 2) $collectDb();
        if ($postedStep === 3) $collectAdmin();
        $saveWizard();
        $step = max(1, $postedStep - 1);
    } elseif ($postedStep === 1) {
        if ($blockingReqs) $errors[] = 'پیش‌نیازهای حیاتی (نسخه PHP یا افزونه PDO) برآورده نشده‌اند؛ موارد قرمز را در هاست اصلاح کنید.';
        else $step = 2;
    } elseif ($postedStep === 2) {
        $collectDb();
        if ($data['driver'] === 'mysql' && ($data['db_name'] === '' || $data['db_user'] === '')) {
            $errors[] = 'نام دیتابیس و کاربر دیتابیس را در cPanel ساخته و وارد کنید.';
        }
        if (!$errors) {
            try { tryDbConnect($data, $root); $data['db_validated'] = true; $step = 3; }
            catch (Throwable $e) { $errors[] = 'اتصال به دیتابیس برقرار نشد: ' . $e->getMessage(); }
        }
        if ($errors) $step = 2;
        $saveWizard();
    } elseif ($postedStep === 3) {
        $collectAdmin();
        $pass = (string)($_POST['admin_password'] ?? '');
        $pass2 = (string)($_POST['admin_password_confirm'] ?? '');
        if ($data['admin_name'] === '') $errors[] = 'نام مدیر کلینیک را وارد کنید.';
        if (!preg_match('/^09\d{9}$/', $data['admin_mobile'])) $errors[] = 'شماره موبایل مدیر معتبر نیست (مثال: 09123456789).';
        if ($pass !== '') {
            if (strlen($pass) < 8) $errors[] = 'رمز مدیر باید دست‌کم ۸ کاراکتر باشد.';
            elseif ($pass !== $pass2) $errors[] = 'تکرار رمز عبور با رمز اول یکسان نیست.';
            else $data['admin_pass_hash'] = password_hash($pass, PASSWORD_DEFAULT);
        } elseif (($data['admin_pass_hash'] ?? '') === '') {
            $errors[] = 'رمز عبور مدیر را وارد کنید.';
        }
        $step = $errors ? 3 : 4;
        $saveWizard();
    } elseif ($postedStep === 4) {
        // ---- Install -------------------------------------------------------
        $dbCfg = ['driver' => $data['driver']];
        if ($data['driver'] === 'mysql') {
            $dbCfg += ['host' => $data['db_host'], 'port' => (int)$data['db_port'], 'name' => $data['db_name'],
                       'user' => $data['db_user'], 'pass' => $data['db_pass'], 'charset' => 'utf8mb4'];
        } else {
            $dbCfg['path'] = $root . '/storage/database.sqlite';
        }
        if (($data['admin_pass_hash'] ?? '') === '' || $data['admin_name'] === '' || !preg_match('/^09\d{9}$/', $data['admin_mobile'])) {
            $errors[] = 'اطلاعات مرحله «کلینیک و مدیر» کامل نیست؛ به مرحله قبل برگردید.';
            $step = 3;
        } else {
            try {
                if ($data['driver'] === 'mysql') {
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

                $schemaFile = $root . '/database/' . ($data['driver'] === 'mysql' ? 'schema.mysql.sql' : 'schema.sqlite.sql');
                $sql = (string)file_get_contents($schemaFile);
                foreach (splitSql($sql) as $stmt) $pdo->exec($stmt);

                $pdo->prepare("INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('admin', ?, ?, ?)")
                    ->execute([$data['admin_name'], $data['admin_mobile'], $data['admin_pass_hash']]);

                $cronTokenPreview = bin2hex(random_bytes(16));
                $seed = [
                    'clinic_name' => $data['clinic_name'], 'clinic_phone' => $data['clinic_phone'],
                    'primary_color' => '#0f766e', 'whitelabel_enabled' => '0',
                    'max_unvisited_animals_per_customer' => '3', 'allow_admin_override_cap' => '1',
                    'default_visit_minutes' => '30', 'buffer_after_appointment_minutes' => '10',
                    'calendar_mode' => 'jalali', 'timezone' => 'Asia/Tehran', 'max_photo_mb' => '5',
                    'backup_keep_local_count' => '7', 'cron_token' => $cronTokenPreview,
                ];
                $ins = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
                foreach ($seed as $k => $v) $ins->execute([$k, $v]);

                $config = ['db' => $dbCfg, 'cron_token' => $cronTokenPreview];
                $php = "<?php\n// Generated by install.php wizard — do not share. Regenerate by reinstalling.\nreturn " . var_export($config, true) . ";\n";
                if (file_put_contents($configFile, $php) === false) throw new RuntimeException('نوشتن فایل کانفیگ ممکن نشد؛ مجوز پوشه app را بررسی کنید.');
                @chmod($configFile, 0640);

                foreach ([$root . '/uploads/animals', $root . '/storage/backups', $root . '/storage/sessions'] as $d) {
                    if (!is_dir($d)) @mkdir($d, 0775, true);
                }
                file_put_contents($lockFile, 'installed at ' . date('c') . "\n");

                try {
                    $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity, meta, ip) VALUES (NULL, 'system.install', 'system', ?, ?)")
                        ->execute([json_encode(['driver' => $data['driver']], JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? null]);
                } catch (Throwable $e) { /* audit is best-effort */ }

                unset($_SESSION['install_wizard']);
                $done = true;
                $step = 5;
            } catch (Throwable $e) {
                $errors[] = 'خطا در نصب: ' . $e->getMessage();
                $step = 4;
            }
        }
    }
}

// Direct step navigation guards (e.g. refreshing ?step=4 before step 3 is done).
if ($step === 3 && empty($data['db_validated'])) $step = 2;
if ($step === 4 && (empty($data['db_validated']) || ($data['admin_pass_hash'] ?? '') === '')) $step = empty($data['db_validated']) ? 2 : 3;

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'YOURDOMAIN') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/install.php'), '/\\');
$cronBackupCmd = 'wget -qO- "' . $baseUrl . '/cron.php?token=' . $cronTokenPreview . '&task=backup"';
$cronRemindCmd = 'wget -qO- "' . $baseUrl . '/cron.php?token=' . $cronTokenPreview . '&task=reminders"';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب سامانه کلینیک دامپزشکی — ویزارد نصب</title>
<style>
body{font-family:Tahoma,Arial,sans-serif;background:#f4f6f8;color:#1f2937;margin:0;padding:24px}
.card{max-width:680px;margin:20px auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:28px;box-shadow:0 6px 24px rgba(0,0,0,.06)}
h1{font-size:21px;margin-top:0} h2{font-size:17px;margin-top:22px}
label{display:block;margin:12px 0 4px;font-weight:700;font-size:14px}
input,select{width:100%;padding:10px;border:1px solid #d1d5db;border-radius:10px;font-family:inherit;box-sizing:border-box}
input:focus,select:focus{outline:2px solid #99f6e4;border-color:#0f766e}
button{background:#0f766e;color:#fff;border:none;padding:12px 22px;border-radius:10px;font-family:inherit;font-size:16px;cursor:pointer}
button.secondary{background:#e5e7eb;color:#374151}
button.ghost{background:#fff;color:#0f766e;border:1px solid #0f766e;padding:8px 16px;font-size:14px}
button:disabled{background:#9ca3af;cursor:not-allowed}
.actions{display:flex;gap:10px;margin-top:22px;flex-wrap:wrap}
.actions .primary{flex:1}
.error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:10px;padding:10px 14px;margin:8px 0}
.ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;border-radius:10px;padding:12px 14px}
.warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:10px;padding:10px 14px;margin:8px 0}
.muted{color:#6b7280;font-size:13px}
.checks{font-size:13px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:12px 14px;margin:14px 0}
code{direction:ltr;unicode-bidi:embed}
.steps{display:flex;gap:6px;margin:18px 0;flex-wrap:wrap}
.stepchip{flex:1;min-width:96px;text-align:center;font-size:12px;padding:8px 4px;border-radius:999px;background:#f3f4f6;color:#6b7280;border:1px solid #e5e7eb}
.stepchip.active{background:#0f766e;color:#fff;border-color:#0f766e;font-weight:700}
.stepchip.done{background:#ccfbf1;color:#115e59;border-color:#99f6e4}
.driveropts{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:8px}
.driveropt{border:2px solid #e5e7eb;border-radius:12px;padding:12px;cursor:pointer;font-size:14px}
.driveropt input{width:auto;margin-left:6px}
.driveropt:has(input:checked){border-color:#0f766e;background:#f0fdfa}
.strength{height:8px;background:#e5e7eb;border-radius:999px;margin-top:6px;overflow:hidden}
.strength>div{height:100%;width:0;background:#dc2626;transition:width .2s}
table.review{width:100%;border-collapse:collapse;font-size:14px;margin-top:10px}
table.review td{border:1px solid #e5e7eb;padding:8px 10px}
table.review td:first-child{font-weight:700;background:#f9fafb;width:38%}
.cmdbox{background:#111827;color:#e5e7eb;border-radius:10px;padding:12px;font-size:12px;overflow-x:auto;direction:ltr;text-align:left}
#dbTestResult{margin-top:10px}
@media(max-width:560px){.driveropts{grid-template-columns:1fr}}
</style>
</head>
<body>
<main class="card">
  <h1>🐾 نصب سامانه مدیریت کلینیک دامپزشکی</h1>
  <p class="muted">ویزارد نصب در ۵ مرحله — بدون SSH و ترمینال. نسخه PHP فعلی: <code dir="ltr"><?= h(PHP_VERSION) ?></code></p>

  <div class="steps" aria-label="مراحل نصب">
    <?php foreach ($stepLabels as $n => $label): ?>
      <div class="stepchip <?= $n === $step ? 'active' : ($n < $step ? 'done' : '') ?>"><?= faStepIcon($n, $step) ?> <?= h($label) ?></div>
    <?php endforeach; ?>
  </div>

  <?php foreach ($errors as $err): ?><div class="error"><?= h($err) ?></div><?php endforeach; ?>

  <?php if ($done || $step === 5): ?>
    <div class="ok"><strong>🎉 نصب با موفقیت انجام شد.</strong></div>
    <p>ورود مدیر با شماره موبایل <code dir="ltr"><?= h($data['admin_mobile']) ?></code> و رمزی که در مرحله ۳ تعیین کردید انجام می‌شود.</p>

    <h2>گام‌های بعدی (۲ دقیقه)</h2>
    <ol>
      <li>در cPanel ← Cron Jobs این دو زمان‌بند را اضافه کنید (توکن شما هنگام نصب ساخته شده است):</li>
    </ol>
    <div class="cmdbox" dir="ltr"><?= h($cronBackupCmd) ?><br><?= h($cronRemindCmd) ?></div>
    <p class="muted">توکن کرون: <code dir="ltr"><?= h($cronTokenPreview) ?></code> — در Admin ← تنظیمات ← بکاپ هم قابل مشاهده و تغییر است.</p>
    <ol start="2">
      <li>برای امنیت، نصاب خودکار قفل شده است (<code dir="ltr">install.lock</code>). برای نصب مجدد، ابتدا این فایل را از File Manager حذف و دیتابیس را خالی کنید.</li>
      <li>مشخصات کلینیک، رنگ و وایت‌لیبل از Admin ← تنظیمات قابل تغییر است.</li>
    </ol>
    <div class="actions"><a href="index.php" style="flex:1;text-decoration:none"><button class="primary" style="width:100%">ورود به سامانه</button></a></div>

  <?php elseif ($step === 1): ?>
    <h2>مرحله ۱ — بررسی نیازمندی‌های هاست</h2>
    <div class="checks">
      <strong>نسخه PHP و افزونه‌ها:</strong>
      <?php foreach ($extChecks as $name => $ok): ?>
        <div><?= $ok ? '✅' : '⚠️' ?> <?= h($name) ?></div>
      <?php endforeach; ?>
      <strong style="display:block;margin-top:10px">مجوز پوشه‌ها:</strong>
      <?php foreach ($dirChecks as $name => $ok): ?>
        <div><?= $ok ? '✅' : '⚠️' ?> <?= h($name) ?></div>
      <?php endforeach; ?>
    </div>
    <?php if ($blockingReqs): ?>
      <div class="error">پیش‌نیاز حیاتی برآورده نشده است: PHP حداقل 8.1 و دست‌کم یکی از افزونه‌های <code>pdo_mysql</code> یا <code>pdo_sqlite</code> لازم است. در cPanel نسخه PHP دامنه را از MultiPHP Manager روی 8.2 بگذارید.</div>
    <?php else: ?>
      <div class="warn">موارد ⚠️ غیرحیاتی‌اند (مثلاً gd یا zip روی بعضی هاست‌ها نبودنشان فقط همان قابلیت را محدود می‌کند)؛ نصب ادامه پیدا می‌کند.</div>
    <?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="1">
      <div class="actions"><button type="submit" name="action" value="next" class="primary" <?= $blockingReqs ? 'disabled' : '' ?>>ادامه ← پایگاه‌داده</button></div>
    </form>

  <?php elseif ($step === 2): ?>
    <h2>مرحله ۲ — اتصال پایگاه‌داده</h2>
    <p class="muted">روی هاست اشتراکی cPanel گزینه MySQL را انتخاب کنید؛ برای توسعه محلی SQLite کافی است.</p>
    <form method="post" id="dbForm"><?= csrf_field() ?><input type="hidden" name="step" value="2">
      <label>نوع دیتابیس</label>
      <div class="driveropts">
        <label class="driveropt"><input type="radio" name="driver" value="mysql" <?= $data['driver'] === 'mysql' ? 'checked' : '' ?> onchange="toggleDriver()"> <strong>MySQL</strong><span class="muted" style="display:block">هاست cPanel — پیشنهادی تولید</span></label>
        <label class="driveropt"><input type="radio" name="driver" value="sqlite" <?= $data['driver'] === 'sqlite' ? 'checked' : '' ?> onchange="toggleDriver()"> <strong>SQLite</strong><span class="muted" style="display:block">فقط توسعه/دموی محلی</span></label>
      </div>

      <div id="mysqlFields">
        <label>هاست دیتابیس</label>
        <input type="text" name="db_host" dir="ltr" value="<?= h($data['db_host']) ?>">
        <label>پورت</label>
        <input type="number" name="db_port" dir="ltr" value="<?= h($data['db_port']) ?>">
        <label>نام دیتابیس (از cPanel ← MySQL Databases)</label>
        <input type="text" name="db_name" dir="ltr" value="<?= h($data['db_name']) ?>" placeholder="cpanelusername_vetclinic">
        <label>کاربر دیتابیس</label>
        <input type="text" name="db_user" dir="ltr" value="<?= h($data['db_user']) ?>">
        <label>رمز دیتابیس</label>
        <input type="password" name="db_pass" dir="ltr" value="<?= h($data['db_pass']) ?>" autocomplete="off">
      </div>
      <div id="sqliteFields" class="warn" style="display:none">SQLite فایل <code dir="ltr">storage/database.sqlite</code> ساخته می‌شود؛ نیازی به وارد کردن مشخصات دیتابیس نیست.</div>

      <div class="actions">
        <button type="submit" name="action" value="back" formnovalidate class="secondary">→ بازگشت</button>
        <button type="button" class="ghost" id="testDbBtn">تست اتصال</button>
        <button type="submit" name="action" value="next" class="primary">ادامه ← کلینیک و مدیر</button>
      </div>
      <div id="dbTestResult"></div>
    </form>

  <?php elseif ($step === 3): ?>
    <h2>مرحله ۳ — کلینیک و حساب مدیر</h2>
    <form method="post" id="adminForm"><?= csrf_field() ?><input type="hidden" name="step" value="3">
      <label>نام کلینیک</label>
      <input type="text" name="clinic_name" value="<?= h($data['clinic_name']) ?>">
      <label>تلفن کلینیک (اختیاری)</label>
      <input type="tel" name="clinic_phone" dir="ltr" value="<?= h($data['clinic_phone']) ?>" placeholder="02112345678">

      <h2>حساب مدیر کلینیک</h2>
      <label>نام مدیر</label>
      <input type="text" name="admin_name" value="<?= h($data['admin_name']) ?>" required autocomplete="name">
      <label>شماره موبایل مدیر (نام ورود)</label>
      <input type="tel" name="admin_mobile" dir="ltr" value="<?= h($data['admin_mobile']) ?>" placeholder="09123456789" required>
      <label>رمز عبور مدیر (دست‌کم ۸ کاراکتر)</label>
      <input type="password" name="admin_password" id="adminPassword" dir="ltr" autocomplete="new-password" <?= ($data['admin_pass_hash'] ?? '') !== '' ? '' : 'required' ?>>
      <div class="strength"><div id="strengthBar"></div></div>
      <div class="muted" id="strengthText"><?= ($data['admin_pass_hash'] ?? '') !== '' ? 'رمز قبلاً وارد شده است؛ برای تغییر، رمز جدید بنویسید.' : 'ترکیب حرف، عدد و نشانه قوی‌تر است.' ?></div>
      <label>تکرار رمز عبور</label>
      <input type="password" name="admin_password_confirm" id="adminPasswordConfirm" dir="ltr" autocomplete="new-password">
      <div class="muted" id="confirmHint"></div>
      <label style="font-weight:400"><input type="checkbox" style="width:auto" onchange="togglePass(this)"> نمایش رمزها</label>

      <div class="actions">
        <button type="submit" name="action" value="back" formnovalidate class="secondary">→ بازگشت</button>
        <button type="submit" name="action" value="next" class="primary">ادامه ← بازبینی</button>
      </div>
    </form>

  <?php elseif ($step === 4): ?>
    <h2>مرحله ۴ — بازبینی و نصب</h2>
    <table class="review">
      <tr><td>نوع دیتابیس</td><td><?= $data['driver'] === 'mysql' ? 'MySQL — ' . h($data['db_host']) . ':' . h($data['db_port']) . ' / ' . h($data['db_name']) : 'SQLite (storage/database.sqlite)' ?></td></tr>
      <tr><td>نام کلینیک</td><td><?= h($data['clinic_name']) ?><?= $data['clinic_phone'] !== '' ? ' — ' . h($data['clinic_phone']) : '' ?></td></tr>
      <tr><td>مدیر کلینیک</td><td><?= h($data['admin_name']) ?> — <code dir="ltr"><?= h($data['admin_mobile']) ?></code></td></tr>
      <tr><td>نیازمندی‌ها</td><td><?= $blockingReqs ? '⚠️ مشکل حیاتی وجود دارد' : '✅ آماده نصب' ?> (PHP <?= h(PHP_VERSION) ?>)</td></tr>
    </table>
    <div class="warn">با دکمه «نصب سامانه» جداول دیتابیس ساخته، تنظیمات ذخیره و نصاب قفل می‌شود. اگر جداول از قبل وجود داشته باشند نصب خطا می‌دهد؛ برای نصب مجدد ابتدا دیتابیس را خالی کنید و <code dir="ltr">install.lock</code> را حذف کنید.</div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="4">
      <div class="actions">
        <button type="submit" name="action" value="back" formnovalidate class="secondary">→ بازگشت</button>
        <button type="submit" name="action" value="install" class="primary">نصب سامانه ✓</button>
      </div>
    </form>
  <?php endif; ?>
</main>

<script>
function currentDriver(){
  var r=document.querySelector('input[name="driver"]:checked');
  return r?r.value:'mysql';
}
function toggleDriver(){
  var mysql=currentDriver()==='mysql';
  var m=document.getElementById('mysqlFields'); if(m) m.style.display=mysql?'block':'none';
  var s=document.getElementById('sqliteFields'); if(s) s.style.display=mysql?'none':'block';
}
toggleDriver();

var testBtn=document.getElementById('testDbBtn');
if(testBtn){
  testBtn.addEventListener('click',function(){
    var box=document.getElementById('dbTestResult');
    box.innerHTML='<div class="warn">در حال تست اتصال…</div>';
    var fd=new FormData(document.getElementById('dbForm'));
    fetch('install.php?action=test_db',{method:'POST',body:fd,credentials:'same-origin'})
      .then(function(r){return r.json();})
      .then(function(j){ box.innerHTML='<div class="'+(j.ok?'ok':'error')+'">'+j.message+'</div>'; })
      .catch(function(){ box.innerHTML='<div class="error">تست اتصال ناموفق بود؛ دوباره تلاش کنید.</div>'; });
  });
}

function passScore(p){
  var s=0;
  if(p.length>=8)s++; if(p.length>=12)s++;
  if(/[a-z]/.test(p)&&/[A-Z]/.test(p))s++;
  if(/\d/.test(p))s++;
  if(/[^A-Za-z0-9]/.test(p))s++;
  return s; // 0..5
}
var pw=document.getElementById('adminPassword');
if(pw){
  pw.addEventListener('input',function(){
    var labels=['','ضعیف','متوسط','خوب','قوی','بسیار قوی'];
    var colors=['#dc2626','#dc2626','#d97706','#65a30d','#059669','#047857'];
    var sc=passScore(pw.value);
    var bar=document.getElementById('strengthBar');
    bar.style.width=(pw.value?Math.max(12,sc*20):0)+'%';
    bar.style.background=colors[sc];
    document.getElementById('strengthText').textContent=pw.value?('قدرت رمز: '+labels[sc]):'ترکیب حرف، عدد و نشانه قوی‌تر است.';
    checkConfirm();
  });
}
function checkConfirm(){
  var a=document.getElementById('adminPassword'), b=document.getElementById('adminPasswordConfirm'), hint=document.getElementById('confirmHint');
  if(!a||!b||!hint)return;
  if(b.value===''){hint.textContent='';return;}
  hint.textContent=(a.value===b.value)?'✅ رمزها یکسان‌اند.':'⚠️ رمزها یکسان نیستند.';
}
var pw2=document.getElementById('adminPasswordConfirm');
if(pw2) pw2.addEventListener('input',checkConfirm);
function togglePass(cb){
  ['adminPassword','adminPasswordConfirm'].forEach(function(id){
    var el=document.getElementById(id); if(el) el.type=cb.checked?'text':'password';
  });
}
</script>
</body>
</html>
<?php
function faStepIcon(int $n, int $current): string {
    return $n < $current ? '✓' : (string)$n;
}
