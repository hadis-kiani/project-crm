<?php
/**
 * Web installation wizard for shared cPanel hosting (no SSH/terminal needed).
 * Three steps: 1) database, 2) clinic + admin, 3) done.
 * Shares App\Core\Installer with the CLI wizard (install-cli.php).
 */
require __DIR__ . '/app/bootstrap.php';

use App\Core\Csrf;
use App\Core\DomainException;
use App\Core\Installer;

error_reporting(E_ALL & ~E_DEPRECATED);

$root = __DIR__;
$lockFile = $root . '/install.lock';
$errors = [];
$done = false;
$result = null;
$draft = $_SESSION['_install'] ?? [];

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function val(array $draft, string $key, string $default = ''): string
{
    return isset($draft[$key]) ? (string)$draft[$key] : $default;
}

// Already installed?
if (is_file($lockFile)) {
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>نصب انجام شده است</title>'
        . '<style>body{font-family:Tahoma,Arial,sans-serif;background:#f4f6f8;color:#1f2937;margin:0;padding:24px}'
        . '.card{max-width:560px;margin:40px auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:28px;text-align:center}'
        . 'a{color:#0f766e}</style></head><body><main class="card"><h1>سامانه قبلاً نصب شده است</h1>'
        . '<p>برای نصب مجدد، ابتدا با مدیر هاست از File Manager فایل <code dir="ltr">install.lock</code> را حذف کنید.</p>'
        . '<p><a href="index.php">رفتن به سامانه</a></p></main></body></html>';
    exit;
}

$step = (int)($_REQUEST['step'] ?? 1);
if ($step < 1) $step = 1;
if ($step > 3) $step = 3;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $draft = array_merge($draft, $_POST);
    try {
        Csrf::verifyRequest();
    } catch (DomainException $e) {
        $errors[] = $e->getMessage();
    }

    if (!$errors && (int)($_POST['step'] ?? 0) === 1) {
        $driver = ($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
        $draft['driver'] = $driver;
        if ($driver === 'sqlite') {
            $draft['sqlite_path'] = $root . '/storage/database.sqlite';
        }
        $dbCfg = ['driver' => $driver];
        if ($driver === 'mysql') {
            $dbCfg += [
                'host' => trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost',
                'port' => (int)($_POST['db_port'] ?? 3306),
                'name' => trim((string)($_POST['db_name'] ?? '')),
                'user' => trim((string)($_POST['db_user'] ?? '')),
                'pass' => (string)($_POST['db_pass'] ?? ''),
            ];
        } else {
            $dbCfg['path'] = $draft['sqlite_path'];
        }
        try {
            Installer::testConnection($dbCfg);
            $_SESSION['_install'] = $draft;
            header('Location: install.php?step=2');
            exit;
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }

    if (!$errors && (int)($_POST['step'] ?? 0) === 2) {
        if (empty($_SESSION['_install'])) {
            header('Location: install.php?step=1');
            exit;
        }
        $draft = array_merge($_SESSION['_install'] ?? [], $_POST);
        $_SESSION['_install'] = $draft;
        try {
            $result = Installer::install($draft, $root);
            unset($_SESSION['_install']);
            $draft = [];
            $done = true;
            $step = 3;
        } catch (Throwable $e) {
            $errors[] = 'خطا در نصب: ' . $e->getMessage();
        }
    }
}

if ($step === 2 && empty($_SESSION['_install']) && !$done) {
    header('Location: install.php?step=1');
    exit;
}

if ($step === 3 && !$done) {
    header('Location: install.php?step=1');
    exit;
}

$checks = Installer::checkEnvironment($root);
$blockers = Installer::environmentBlockers($root);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب سامانه کلینیک دامپزشکی</title>
<style>
:root{--brand:#0f766e;--ink:#1f2937;--muted:#6b7280;--line:#e5e7eb;--bg:#f4f6f8}
*{box-sizing:border-box}
body{font-family:Tahoma,Arial,sans-serif;background:var(--bg);color:var(--ink);margin:0;padding:24px}
.card{max-width:660px;margin:20px auto;background:#fff;border:1px solid var(--line);border-radius:16px;padding:28px;box-shadow:0 6px 24px rgba(0,0,0,.06)}
h1{font-size:21px;margin-top:0}h2{font-size:17px;margin:22px 0 8px}
.steps{display:flex;gap:8px;margin:18px 0 22px}
.step{flex:1;text-align:center;font-size:13px;color:var(--muted);padding:8px 4px;border-bottom:3px solid var(--line)}
.step.active{color:var(--brand);border-color:var(--brand);font-weight:700}
label{display:block;margin:12px 0 4px;font-weight:700;font-size:14px}
input,select{width:100%;padding:10px;border:1px solid #d1d5db;border-radius:10px;font-family:inherit;font-size:14px}
button{background:var(--brand);color:#fff;border:none;padding:12px 22px;border-radius:10px;font-family:inherit;font-size:16px;cursor:pointer;width:100%;margin-top:18px}
button:disabled{background:#9ca3af;cursor:not-allowed}
.error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:10px;padding:10px 14px;margin:8px 0;font-size:14px}
.ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;border-radius:10px;padding:12px 14px;font-size:14px}
.warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:10px;padding:10px 14px;margin:8px 0;font-size:14px}
.muted{color:var(--muted);font-size:13px}
.checks{font-size:13px;background:#f9fafb;border:1px solid var(--line);border-radius:10px;padding:10px 14px;margin:14px 0}
.checks div{padding:2px 0}
code{direction:ltr;background:#f3f4f6;padding:1px 5px;border-radius:6px}
.token{direction:ltr;font-size:15px;background:#f9fafb;border:1px dashed #d1d5db;border-radius:10px;padding:10px;word-break:break-all}
</style>
</head>
<body>
<main class="card">
  <h1>🐾 نصب سامانه مدیریت کلینیک دامپزشکی</h1>
  <p class="muted">بدون نیاز به SSH و ترمینال — فقط سه مرحله. PHP فعلی: <code dir="ltr"><?= h(PHP_VERSION) ?></code></p>

  <div class="steps">
    <div class="step <?= $step === 1 ? 'active' : '' ?>">۱. دیتابیس</div>
    <div class="step <?= $step === 2 ? 'active' : '' ?>">۲. کلینیک و مدیر</div>
    <div class="step <?= $step === 3 ? 'active' : '' ?>">۳. پایان</div>
  </div>

  <?php foreach ($errors as $err): ?><div class="error"><?= h($err) ?></div><?php endforeach; ?>

  <?php if ($step === 1): ?>
    <div class="checks">
      <strong>بررسی محیط:</strong>
      <?php foreach ($checks as $c): ?>
        <div><?= $c['ok'] ? '✅' : '⚠️' ?> <?= h($c['label']) ?></div>
      <?php endforeach; ?>
    </div>
    <?php if ($blockers): ?>
      <div class="error">قبل از نصب باید موارد زیر رفع شوند:<br>• <?= h(implode('<br>• ', $blockers)) ?></div>
    <?php endif; ?>

    <form method="post">
      <?= Csrf::field() ?>
      <input type="hidden" name="step" value="1">

      <label>نوع دیتابیس</label>
      <select name="driver" id="driver" onchange="document.getElementById('mysqlFields').style.display=this.value==='mysql'?'block':'none'">
        <option value="mysql" <?= val($draft, 'driver', 'mysql') === 'mysql' ? 'selected' : '' ?>>MySQL — هاست cPanel (پیشنهادی تولید)</option>
        <option value="sqlite" <?= val($draft, 'driver') === 'sqlite' ? 'selected' : '' ?>>SQLite — فقط توسعه/دموی محلی</option>
      </select>
      <p class="muted">در مرحله بعد اتصال دیتابیس تست می‌شود؛ اگر ناموفق باشد به همین مرحله برمی‌گردید.</p>

      <div id="mysqlFields" <?= val($draft, 'driver', 'mysql') === 'mysql' ? '' : 'style="display:none"' ?>>
        <label>هاست دیتابیس</label>
        <input type="text" name="db_host" dir="ltr" value="<?= h(val($draft, 'db_host', 'localhost')) ?>">
        <label>پورت</label>
        <input type="number" name="db_port" dir="ltr" value="<?= h(val($draft, 'db_port', '3306')) ?>">
        <label>نام دیتابیس (از cPanel ← MySQL Databases)</label>
        <input type="text" name="db_name" dir="ltr" placeholder="cpanelusername_vetclinic" value="<?= h(val($draft, 'db_name')) ?>">
        <label>کاربر دیتابیس</label>
        <input type="text" name="db_user" dir="ltr" value="<?= h(val($draft, 'db_user')) ?>">
        <label>رمز دیتابیس</label>
        <input type="password" name="db_pass" dir="ltr">
      </div>

      <button type="submit" <?= $blockers ? 'disabled' : '' ?>>تست اتصال و ادامه</button>
    </form>

  <?php elseif ($step === 2): ?>
    <form method="post">
      <?= Csrf::field() ?>
      <input type="hidden" name="step" value="2">

      <h2>اطلاعات کلینیک</h2>
      <label>نام کلینیک</label>
      <input type="text" name="clinic_name" value="<?= h(val($draft, 'clinic_name', 'کلینیک دامپزشکی')) ?>">

      <h2>حساب مدیر کلینیک</h2>
      <label>نام مدیر</label>
      <input type="text" name="admin_name" required value="<?= h(val($draft, 'admin_name')) ?>">
      <label>شماره موبایل مدیر (نام ورود)</label>
      <input type="tel" name="admin_mobile" dir="ltr" placeholder="09123456789" required value="<?= h(val($draft, 'admin_mobile')) ?>">
      <label>رمز عبور مدیر (دست‌کم ۸ کاراکتر)</label>
      <input type="password" name="admin_password" required>

      <button type="submit">نصب سامانه</button>
      <p class="muted">با نصب، جداول دیتابیس ساخته می‌شوند. اگر دیتابیس از قبل حاوی جدول باشد، نصاب آن را رد می‌کند.</p>
    </form>

  <?php else: ?>
    <div class="ok">
      <p><strong>نصب با موفقیت انجام شد.</strong> ✅</p>
      <p>ورود مدیر: <a href="index.php">صفحه ورود</a> با شماره موبایل مدیر و رمزی که تعیین کردید.</p>
      <p>توکن کرون شما:</p>
      <p class="token"><?= h($result['cron_token'] ?? '') ?></p>
      <p class="muted">توکن را در cPanel ← Cron Jobs مطابق <code dir="ltr">docs/04-cpanel-deployment.md</code> استفاده کنید.
      نصاب قفل شده است (<code dir="ltr">install.lock</code>).</p>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
