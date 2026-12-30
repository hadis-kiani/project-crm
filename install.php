<?php
/**
 * Web installer wizard for shared cPanel hosting (no SSH / terminal needed).
 *
 * Four steps, state kept in the PHP session:
 *   1) بررسی پیش‌نیازها  — PHP version, extensions, writable folders
 *   2) دیتابیس          — MySQL (production) or SQLite (local/demo) + live connection test
 *   3) کلینیک و مدیر    — clinic identity + admin login (mobile + password)
 *   4) پایان            — installs schema/settings/config, shows login link + cron token
 *
 * Core logic lives in app/Core/Installer.php (unit-tested by tests/run.php);
 * this file is only the HTTP/UI layer. After success it locks itself with
 * install.lock — remove that file via cPanel File Manager to reinstall.
 */
error_reporting(E_ALL & ~E_DEPRECATED);

$root = __DIR__;
require_once $root . '/app/Core/DomainException.php';
require_once $root . '/app/Core/Installer.php';

use App\Core\DomainException;
use App\Core\Installer;

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// ---------- session (wizard state) ----------
if (session_status() !== PHP_SESSION_ACTIVE) {
    $savePath = session_save_path() ?: '';
    $firstPath = trim(explode(';', $savePath)[0] ?? '');
    if ($firstPath === '0' || $firstPath === '1') {
        $parts = explode(';', $savePath);
        $firstPath = trim((string)end($parts));
    }
    if ($firstPath === '' || !is_dir($firstPath) || !is_writable($firstPath)) {
        $fallback = $root . '/storage/sessions';
        if (!is_dir($fallback)) @mkdir($fallback, 0775, true);
        if (is_dir($fallback) && is_writable($fallback)) @session_save_path($fallback);
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'secure' => $isHttps, 'samesite' => 'Lax']);
    @session_start();
}

if (empty($_SESSION['install_wizard'])) {
    $_SESSION['install_wizard'] = ['step' => 1, 'csrf' => bin2hex(random_bytes(32)), 'db' => null, 'result' => null];
}
$state = &$_SESSION['install_wizard'];
$csrf = (string)($state['csrf'] ?? '');
$test = ['ok' => false, 'msg' => ''];

$locked = Installer::isLocked($root);
$result = $state['result'] ?? null;

// ---------- actions ----------
if (!$locked && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $posted = (string)($_POST['_token'] ?? '');
    if ($csrf === '' || !hash_equals($csrf, $posted)) {
        $state['error'] = 'نشست امنیتی منقضی شده است. صفحه را تازه‌سازی کنید و دوباره تلاش کنید.';
        $state['step'] = min(3, max(1, (int)($state['step'] ?? 1)));
    } else {
        unset($state['error']);
        $driver = (string)($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
        $dbInput = [
            'driver' => $driver,
            'host' => trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost',
            'port' => (int)($_POST['db_port'] ?? 3306),
            'name' => trim((string)($_POST['db_name'] ?? '')),
            'user' => trim((string)($_POST['db_user'] ?? '')),
            'pass' => (string)($_POST['db_pass'] ?? ''),
        ];
        // Password fields are never prefilled in HTML; when the user already tested
        // the same connection in this session, reuse the stored password.
        $storedDb = is_array($state['db'] ?? null) ? $state['db'] : null;
        if ($dbInput['pass'] === '' && $storedDb && ($storedDb['driver'] ?? '') === $driver
            && ($storedDb['host'] ?? 'localhost') === $dbInput['host']
            && ($storedDb['name'] ?? '') === $dbInput['name']
            && ($storedDb['user'] ?? '') === $dbInput['user']) {
            $dbInput['pass'] = (string)($storedDb['pass'] ?? '');
        }

        if ($action === 'next_requirements') {
            $blocking = Installer::blockingRequirements(Installer::requirements($root));
            if ($blocking) {
                $state['error'] = 'برای ادامه، پیش‌نیازهای الزامیِ علامت‌خورده را رفع کنید.';
                $state['step'] = 1;
            } else {
                $state['step'] = 2;
            }
        } elseif ($action === 'test_db') {
            $state['step'] = 2;
            try {
                $cfg = Installer::validateDatabase($dbInput, $root);
                Installer::testConnection($cfg);
                $state['db'] = $cfg;
                $test = ['ok' => true, 'msg' => 'اتصال به دیتابیس موفق بود.'];
            } catch (DomainException $e) {
                $state['db'] = null;
                $test = ['ok' => false, 'msg' => $e->getMessage()];
            }
        } elseif ($action === 'next_database') {
            $state['step'] = 2;
            try {
                $cfg = Installer::validateDatabase($dbInput, $root);
                Installer::testConnection($cfg);
                $state['db'] = $cfg;
                $state['step'] = 3;
            } catch (DomainException $e) {
                $state['db'] = null;
                $state['error'] = $e->getMessage();
            }
        } elseif ($action === 'back') {
            $state['step'] = max(1, ((int)($state['step'] ?? 1)) - 1);
        } elseif ($action === 'install') {
            $state['step'] = 3;
            try {
                if (empty($state['db']) || !is_array($state['db'])) {
                    throw new DomainException('اطلاعات دیتابیس در دسترس نیست؛ مرحله «دیتابیس» را دوباره انجام دهید.');
                }
                $admin = Installer::validateAdmin([
                    'clinic_name' => $_POST['clinic_name'] ?? '',
                    'clinic_phone' => $_POST['clinic_phone'] ?? '',
                    'admin_name' => $_POST['admin_name'] ?? '',
                    'admin_mobile' => $_POST['admin_mobile'] ?? '',
                    'admin_password' => $_POST['admin_password'] ?? '',
                    'admin_password_confirm' => $_POST['admin_password_confirm'] ?? '',
                ]);
                $state['result'] = Installer::install($root, $state['db'], $admin);
                $state['db'] = null;
                $state['step'] = 4;
                $result = $state['result'];
                $locked = true;
            } catch (DomainException | RuntimeException $e) {
                $state['error'] = 'خطا در نصب: ' . $e->getMessage();
            }
        }
    }
}

$step = $locked ? (is_array($result) ? 4 : 0) : (int)($state['step'] ?? 1);
$error = (string)($state['error'] ?? '');
unset($state['error']); // show once; the next request starts clean
$savedDb = is_array($state['db'] ?? null) ? $state['db'] : [];

// Prefill values (never re-print saved passwords)
$val = static function (string $key, string $default = '') use ($savedDb): string {
    if ($key === 'db_host') return (string)($_POST['db_host'] ?? $savedDb['host'] ?? 'localhost');
    if ($key === 'db_port') return (string)($_POST['db_port'] ?? $savedDb['port'] ?? '3306');
    if ($key === 'db_name') return (string)($_POST['db_name'] ?? $savedDb['name'] ?? '');
    if ($key === 'db_user') return (string)($_POST['db_user'] ?? $savedDb['user'] ?? '');
    if ($key === 'driver') return (string)($_POST['driver'] ?? $savedDb['driver'] ?? 'mysql');
    if ($key === 'clinic_name') return (string)($_POST['clinic_name'] ?? 'کلینیک دامپزشکی');
    if ($key === 'clinic_phone') return (string)($_POST['clinic_phone'] ?? '');
    if ($key === 'admin_name') return (string)($_POST['admin_name'] ?? '');
    if ($key === 'admin_mobile') return (string)($_POST['admin_mobile'] ?? '');
    return $default;
};

$requirements = Installer::requirements($root);
$blocking = Installer::blockingRequirements($requirements);

// Absolute path + base URL for the final cron commands
$absRoot = (string)(realpath($root) ?: $root);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'YOURDOMAIN');
$selfDir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/install.php'))), '/');
$baseUrl = $scheme . '://' . $host . ($selfDir === '' || $selfDir === '.' ? '' : $selfDir);
$cronToken = is_array($result) ? (string)($result['cron_token'] ?? '') : '';
$steps = [1 => 'پیش‌نیازها', 2 => 'دیتابیس', 3 => 'حساب مدیر', 4 => 'پایان'];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>نصب سامانه کلینیک دامپزشکی</title>
<style>
:root{--primary:#0f766e;--primary-dark:#115e59;--bg:#f4f6f8;--text:#1f2937;--muted:#6b7280;--border:#e5e7eb;--red:#b91c1c;--green:#065f46;--amber:#b45309}
*{box-sizing:border-box}
body{font-family:Tahoma,Arial,sans-serif;background:var(--bg);color:var(--text);margin:0;padding:24px 14px;line-height:1.8}
.card{max-width:680px;margin:16px auto;background:#fff;border:1px solid var(--border);border-radius:16px;padding:26px;box-shadow:0 6px 24px rgba(0,0,0,.06)}
h1{font-size:21px;margin:0 0 4px} h2{font-size:17px;margin:20px 0 8px}
label{display:block;margin:12px 0 4px;font-weight:700;font-size:14px}
input,select{width:100%;padding:10px;border:1px solid #d1d5db;border-radius:10px;font-family:inherit;box-sizing:border-box}
button{background:var(--primary);color:#fff;border:none;padding:12px 22px;border-radius:10px;font-family:inherit;font-size:16px;cursor:pointer;width:100%;margin-top:18px}
button.secondary{background:#fff;color:var(--text);border:1px solid var(--border);width:auto;padding:9px 18px;font-size:14px;margin-top:0}
button.ghost{background:#f3f4f6;color:var(--text);width:auto;padding:9px 18px;font-size:14px;margin-top:8px}
button[disabled]{opacity:.5;cursor:not-allowed}
.btn{display:inline-block;background:var(--primary);color:#fff;padding:10px 22px;border-radius:10px;text-decoration:none;font-size:15px}
.btn:hover{background:var(--primary-dark)}
.error{background:#fef2f2;border:1px solid #fecaca;color:var(--red);border-radius:10px;padding:10px 14px;margin:10px 0}
.ok{background:#ecfdf5;border:1px solid #a7f3d0;color:var(--green);border-radius:10px;padding:10px 14px;margin:10px 0}
.warn{background:#fffbeb;border:1px dashed #d97706;color:var(--amber);border-radius:10px;padding:10px 14px;margin:10px 0;font-size:14px}
.muted{color:var(--muted);font-size:13px}
.steps{display:flex;gap:6px;margin:16px 0 20px;flex-wrap:wrap}
.step{flex:1;min-width:110px;text-align:center;font-size:12px;padding:8px 6px;border-radius:10px;background:#f3f4f6;color:var(--muted);border:1px solid var(--border)}
.step.active{background:var(--primary);color:#fff;border-color:var(--primary);font-weight:700}
.step.done{background:#ecfdf5;color:var(--green);border-color:#a7f3d0}
.checks{font-size:13px;background:#f9fafb;border:1px solid var(--border);border-radius:10px;padding:10px 14px;margin:14px 0}
.check{display:flex;justify-content:space-between;gap:10px;padding:4px 0;border-bottom:1px dashed #eef0f2}
.check:last-child{border-bottom:none}
.check .detail{color:var(--muted);font-size:12px;text-align:left}
.tag{font-size:11px;border-radius:999px;padding:1px 8px;white-space:nowrap}
.tag-req{background:#fef2f2;color:var(--red)} .tag-opt{background:#f3f4f6;color:var(--muted)}
code{direction:ltr;font-family:Consolas,Monaco,monospace;font-size:12.5px;background:#f3f4f6;padding:1px 6px;border-radius:6px}
pre{background:#0b2e2a;color:#d1fae5;direction:ltr;text-align:left;padding:12px 14px;border-radius:12px;overflow-x:auto;font-size:12px;line-height:1.7;font-family:Consolas,Monaco,monospace}
[dir=ltr]{text-align:left}
.row{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:16px}
.row form{margin:0}
.row button{margin-top:0}
.inline-form{display:inline}
.hr{border:none;border-top:1px solid var(--border);margin:18px 0}
</style>
</head>
<body>
<main class="card">
  <h1>🐾 نصب سامانه مدیریت کلینیک دامپزشکی</h1>
  <p class="muted">بدون نیاز به SSH و ترمینال — ویزارد ۴ مرحله‌ای. PHP فعلی: <code dir="ltr"><?= h(PHP_VERSION) ?></code></p>

  <?php if ($step !== 0): ?>
  <div class="steps">
    <?php foreach ($steps as $n => $label): ?>
      <div class="step <?= $n === $step ? 'active' : ($n < $step ? 'done' : '') ?>"><?= $n < $step ? '✓ ' : '' ?><?= h($label) ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($step === 0): ?>
    <div class="ok">
      <strong>سامانه قبلاً نصب شده است.</strong>
      <p>برای نصب مجدد، ابتدا با File Manager هاست فایل <code dir="ltr">install.lock</code> را حذف کنید و دیتابیس را خالی کنید.</p>
      <p><a class="btn" href="index.php">رفتن به سامانه ←</a></p>
    </div>
  <?php endif; ?>

  <?php if ($error !== ''): ?><div class="error"><?= h($error) ?></div><?php endif; ?>

  <?php if ($step === 1 && !$locked): ?>
    <!-- ============ STEP 1: requirements ============ -->
    <h2>۱) بررسی پیش‌نیازهای سرور</h2>
    <p class="muted">موارد الزامی باید سبز باشند؛ موارد اختیاری در صورت نبود، فقط قابلیت‌های فرعی را محدود می‌کنند.</p>
    <div class="checks">
      <?php foreach ($requirements as $r): ?>
        <div class="check">
          <span>
            <?= $r['ok'] ? '✅' : ($r['required'] ? '❌' : '⚠️') ?>
            <?= h($r['label']) ?>
            <span class="tag <?= $r['required'] ? 'tag-req' : 'tag-opt' ?>"><?= $r['required'] ? 'الزامی' : 'اختیاری' ?></span>
          </span>
          <?php if ($r['detail'] !== ''): ?><span class="detail"><?= h($r['detail']) ?></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($blocking): ?>
      <div class="warn">پیش‌نیازهای الزامی زیر برقرار نیست: <?= h(implode('، ', array_column($blocking, 'label'))) ?></div>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="_token" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="next_requirements">
      <button type="submit" <?= $blocking ? 'disabled' : '' ?>>مرحله بعد: دیتابیس ←</button>
    </form>
    <p class="muted">راهنمای کامل نصب روی cPanel: <code>docs/04-cpanel-deployment.md</code></p>

  <?php elseif ($step === 2 && !$locked): ?>
    <!-- ============ STEP 2: database ============ -->
    <h2>۲) اتصال به دیتابیس</h2>
    <p class="muted">برای هاست cPanel یک MySQL Database و User در cPanel ← MySQL® Databases بسازید و اینجا وارد کنید.</p>
    <?php if ($test['ok']): ?><div class="ok">✅ <?= h($test['msg']) ?></div><?php endif; ?>
    <?php if (!$test['ok'] && $test['msg'] !== ''): ?><div class="error"><?= h($test['msg']) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="_token" value="<?= h($csrf) ?>">
      <label>نوع دیتابیس</label>
      <select name="driver" id="driver" onchange="document.getElementById('mysqlFields').style.display=this.value==='mysql'?'block':'none'">
        <option value="mysql" <?= $val('driver') === 'mysql' ? 'selected' : '' ?>>MySQL — هاست cPanel (پیشنهادی تولید)</option>
        <option value="sqlite" <?= $val('driver') === 'sqlite' ? 'selected' : '' ?>>SQLite — فقط توسعه/دموی محلی</option>
      </select>

      <div id="mysqlFields" style="<?= $val('driver') === 'sqlite' ? 'display:none' : '' ?>">
        <label>هاست دیتابیس (معمولاً localhost)</label>
        <input type="text" name="db_host" dir="ltr" value="<?= h($val('db_host')) ?>">
        <label>پورت</label>
        <input type="number" name="db_port" dir="ltr" value="<?= h($val('db_port')) ?>">
        <label>نام دیتابیس (cPanel ← MySQL Databases)</label>
        <input type="text" name="db_name" dir="ltr" placeholder="cpaneluser_vetclinic" value="<?= h($val('db_name')) ?>">
        <label>نام کاربری دیتابیس</label>
        <input type="text" name="db_user" dir="ltr" value="<?= h($val('db_user')) ?>">
        <label>رمز عبور دیتابیس</label>
        <input type="password" name="db_pass" dir="ltr" autocomplete="off">
      </div>
      <p class="muted">در حالت SQLite فایل دیتابیس در <code>storage/database.sqlite</code> ساخته می‌شود.</p>

      <div class="row">
        <button type="submit" name="action" value="test_db" class="secondary">تست اتصال</button>
        <button type="submit" name="action" value="next_database">مرحله بعد: حساب مدیر ←</button>
      </div>
    </form>
    <form method="post" class="inline-form">
      <input type="hidden" name="_token" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="back">
      <button type="submit" class="ghost">→ بازگشت به پیش‌نیازها</button>
    </form>

  <?php elseif ($step === 3 && !$locked): ?>
    <!-- ============ STEP 3: clinic + admin ============ -->
    <h2>۳) مشخصات کلینیک و حساب مدیر</h2>
    <p class="muted">شماره موبایل مدیر، نام کاربری ورود به پنل است.</p>
    <form method="post">
      <input type="hidden" name="_token" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="install">
      <label>نام کلینیک</label>
      <input type="text" name="clinic_name" value="<?= h($val('clinic_name')) ?>">
      <label>تلفن کلینیک (اختیاری)</label>
      <input type="text" name="clinic_phone" dir="ltr" value="<?= h($val('clinic_phone')) ?>">

      <h2>حساب مدیر کلینیک</h2>
      <label>نام و نام خانوادگی مدیر</label>
      <input type="text" name="admin_name" required value="<?= h($val('admin_name')) ?>">
      <label>شماره موبایل مدیر (نام ورود)</label>
      <input type="tel" name="admin_mobile" dir="ltr" placeholder="09123456789" required value="<?= h($val('admin_mobile')) ?>">
      <label>رمز عبور مدیر (دست‌کم ۸ کاراکتر)</label>
      <input type="password" name="admin_password" required autocomplete="new-password">
      <label>تکرار رمز عبور</label>
      <input type="password" name="admin_password_confirm" required autocomplete="new-password">

      <button type="submit">نصب سامانه 🚀</button>
      <p class="muted">در این مرحله جداول دیتابیس ساخته می‌شوند، تنظیمات پیش‌فرض ذخیره می‌شود، فایل <code>app/config.local.php</code> نوشته می‌شود و نصاب با <code>install.lock</code> قفل می‌شود.</p>
    </form>
    <form method="post" class="inline-form">
      <input type="hidden" name="_token" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="back">
      <button type="submit" class="ghost">→ بازگشت به دیتابیس</button>
    </form>

  <?php elseif ($step === 4 && is_array($result)): ?>
    <!-- ============ STEP 4: done ============ -->
    <h2>۴) نصب با موفقیت انجام شد 🎉</h2>
    <div class="ok">
      <p><strong>سامانه آماده است.</strong> با شماره موبایل مدیر و رمزی که تعیین کردید وارد شوید.</p>
      <p>ورود از: <a href="index.php"><code><?= h(($selfDir === '' || $selfDir === '.' ? '' : $selfDir) . '/login') ?></code></a></p>
      <?php if (($result['driver'] ?? '') === 'mysql'): ?><p class="muted">دیتابیس: MySQL — <?= h((string)($result['db_name'] ?? '')) ?></p>
      <?php else: ?><p class="muted">دیتابیس: SQLite — <code>storage/database.sqlite</code></p><?php endif; ?>
    </div>

    <h2>توکن کرون (فراخوانی وب)</h2>
    <p class="muted">این توکن در پنل ← تنظیمات ← بکاپ قابل مشاهده/تغییر است. آن را جایی امن نگه دارید.</p>
    <p><code><?= h($cronToken) ?></code></p>

    <h2>افزودن کرون‌جاب‌ها در cPanel ← Cron Jobs</h2>
    <p class="muted">روش CLI (ترجیحی — اگر مسیر php روی هاست فرق دارد، در MultiPHP Manager ببینید):</p>
<pre>30 2 * * * /usr/local/bin/php <?= h($absRoot) ?>/cron/cli.php backup
5 * * * * /usr/local/bin/php <?= h($absRoot) ?>/cron/cli.php reminders</pre>
    <p class="muted">جایگزین وب (وقتی مسیر CLI php را نمی‌دانید):</p>
<pre>30 2 * * * wget -qO- "<?= h($baseUrl) ?>/cron.php?token=<?= h($cronToken) ?>&amp;task=backup" &gt;/dev/null 2&gt;&amp;1
5 * * * * wget -qO- "<?= h($baseUrl) ?>/cron.php?token=<?= h($cronToken) ?>&amp;task=reminders" &gt;/dev/null 2&gt;&amp;1</pre>

    <div class="warn">
      <strong>مهم:</strong> نصاب قفل شده است (<code>install.lock</code>). برای امنیت بیشتر آن را نگه دارید؛ برای نصب مجدد بعداً،
      آن را از File Manager حذف کنید. همچنین مطمئن شوید فایل <code>app/config.local.php</code> از طریق وب قابل دانلود نیست (به‌صورت پیش‌فرض توسط <code>.htaccess</code> مسدود است).
    </div>
    <p><a class="btn" href="index.php">ورود به سامانه ←</a></p>

  <?php elseif ($step !== 0): ?>
    <div class="error">وضعیت ویزارد نامشخص است؛ صفحه را تازه‌سازی کنید.</div>
  <?php endif; ?>
</main>
</body>
</html>
