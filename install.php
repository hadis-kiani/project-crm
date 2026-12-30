<?php
/**
 * Web installer wizard — cPanel friendly, no SSH/terminal needed.
 *
 * Steps:
 *   1) env      — PHP version, extensions, writable folders
 *   2) database — MySQL (production) or SQLite (demo), with a live "test connection" button
 *   3) clinic   — clinic name + admin account (mobile is the login username)
 *   4) review   — summary, then install
 *   5) done     — cron token, next steps, login link
 *
 * The wizard keeps its state in the PHP session (storage/sessions fallback) and
 * locks itself with install.lock after a successful install — same contract as before.
 * All real work lives in App\Core\Installer (shared with scripts/install-cli.php).
 */
require __DIR__ . '/app/bootstrap.php';

use App\Core\Csrf;
use App\Core\DomainException;
use App\Core\Installer;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// ---------------------------------------------------------------------------
// Wizard helpers
// ---------------------------------------------------------------------------

function wiz_steps(): array
{
    return [
        'env' => 'بررسی محیط',
        'database' => 'دیتابیس',
        'clinic' => 'کلینیک و مدیر',
        'review' => 'بازبینی و نصب',
        'done' => 'پایان',
    ];
}

function wiz_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
}

/** @param list<string> $errors @param array{type:string,text:string}|null $banner */
function wiz_alerts(array $errors, ?array $banner = null): string
{
    $html = '';
    if ($banner !== null) {
        $cls = $banner['type'] === 'ok' ? 'alert-ok' : ($banner['type'] === 'warn' ? 'alert-warn' : 'alert-error');
        $html .= '<div class="alert ' . $cls . '" data-banner="' . e($banner['type']) . '">' . e((string)$banner['text']) . '</div>';
    }
    if ($errors) {
        $html .= '<div class="alert alert-error"><ul>';
        foreach ($errors as $err) {
            $html .= '<li>' . e((string)$err) . '</li>';
        }
        $html .= '</ul></div>';
    }
    return $html;
}

function wiz_steps_nav(string $current): void
{
    $steps = wiz_steps();
    $keys = array_keys($steps);
    $curIdx = array_search($current, $keys, true);
    $state = $_SESSION['installer_wizard'] ?? [];
    $maxStep = is_array($state) ? (string)($state['step'] ?? 'env') : 'env';
    $maxIdx = array_search($maxStep, $keys, true);
    if ($maxIdx === false) $maxIdx = 0;
    // The done page means the whole wizard is finished (even if the state was cleared).
    if ($current === 'done') $maxIdx = count($keys) - 1;

    echo '<ol class="steps">';
    foreach ($keys as $i => $key) {
        $cls = $i === $curIdx ? 'active' : ($i < $maxIdx ? 'done' : '');
        $label = $steps[$key];
        $num = $i + 1;
        $body = '<span class="num">' . ($i < $maxIdx && $i !== $curIdx ? '✓' : $num) . '</span><span>' . e($label) . '</span>';
        if ($i < $maxIdx && $key !== 'done' && $key !== $current) {
            $body = '<a href="?step=' . e($key) . '" class="step-link">' . $body . '</a>';
        }
        echo '<li class="' . $cls . '">' . $body . '</li>';
    }
    echo '</ol>';
}

function wiz_page_open(string $title, string $current): void
{
    wiz_steps_nav($current);
    echo '<main class="wizard">';
    echo '<header class="wiz-head">'
        . '<div class="wiz-brand" aria-hidden="true">🐾</div>'
        . '<div><h1>' . e($title) . '</h1>'
        . '<p class="muted">نصب مرحله‌به‌مرحله — بدون SSH و ترمینال · PHP <code dir="ltr">' . e(PHP_VERSION) . '</code></p></div>'
        . '</header>';
}

function wiz_page_close(): void
{
    echo '</main>';
}

/** Opens the standalone HTML document (doctype/head/body) for this wizard page. */
function wiz_document_open(string $title): void
{
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow">'
        . '<title>' . e($title) . '</title>'
        . '<style>' . wiz_css() . '</style></head><body>';
}

function wiz_document_close(): void
{
    echo '</body></html>';
}

function wiz_css(): string
{
    return <<<CSS
:root{--primary:#0f766e;--primary-dark:#115e59;--bg:#f4f6f8;--card:#fff;--text:#1f2937;--muted:#6b7280;--border:#e5e7eb;--radius:14px;--green:#15803d;--red:#b91c1c;--amber:#b45309}
*{box-sizing:border-box}
body{margin:0;font-family:Tahoma,'Segoe UI',Arial,sans-serif;background:var(--bg);color:var(--text);font-size:15px;line-height:1.7;padding:24px 14px}
.wizard{max-width:780px;margin:0 auto}
.wiz-head{display:flex;gap:14px;align-items:center;margin-bottom:16px}
.wiz-brand{font-size:34px;background:#fff;border:1px solid var(--border);border-radius:14px;padding:6px 12px;line-height:1.4}
.wiz-head h1{margin:0;font-size:21px}
.muted{color:var(--muted);font-size:13px;margin:2px 0 0}
code{direction:ltr;font-family:Consolas,Menlo,monospace;background:#f1f5f9;border-radius:6px;padding:1px 6px;font-size:.92em}
.steps{list-style:none;display:flex;gap:8px;flex-wrap:wrap;padding:0;margin:0 0 16px}
.steps li{flex:1 1 120px;background:#fff;border:1px solid var(--border);border-radius:12px;padding:8px 10px;font-size:13px;color:var(--muted)}
.steps li.active{border-color:var(--primary);color:var(--text);font-weight:700;box-shadow:0 0 0 2px rgba(15,118,110,.12)}
.steps li.done{border-color:#a7f3d0;background:#f0fdf4;color:var(--green)}
.steps .num{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:#e5e7eb;color:#374151;font-size:12px;font-weight:700;margin-inline-end:6px}
.steps li.active .num{background:var(--primary);color:#fff}
.steps li.done .num{background:#dcfce7;color:var(--green)}
.steps .step-link{display:flex;align-items:center;color:inherit;text-decoration:none}
.card{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:22px;box-shadow:0 6px 24px rgba(0,0,0,.05);margin-bottom:18px}
.card h2{margin:0 0 6px;font-size:18px}
.card h3{margin:20px 0 8px;font-size:16px}
.card p.lead{margin:0 0 14px;color:var(--muted);font-size:14px}
.alert{border-radius:12px;padding:11px 14px;margin:0 0 14px;font-size:14px}
.alert ul{margin:6px 0 0;padding-inline-start:18px}
.alert-error{background:#fef2f2;border:1px solid #fecaca;color:var(--red)}
.alert-ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46}
.alert-warn{background:#fffbeb;border:1px dashed #d97706;color:var(--amber)}
label{display:block;margin-bottom:12px;font-weight:600;font-size:14px}
input,select{width:100%;margin-top:5px;padding:9px 11px;border:1px solid var(--border);border-radius:10px;font-family:inherit;font-size:14px;background:#fff;color:var(--text)}
input:focus,select:focus{outline:2px solid var(--primary);outline-offset:1px}
.hint{display:block;color:var(--muted);font-size:12.5px;margin-top:4px;font-weight:400}
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
@media(max-width:640px){.grid-2{grid-template-columns:1fr}}
.btn{display:inline-block;border:1px solid var(--border);background:#fff;color:var(--text);padding:9px 16px;border-radius:10px;cursor:pointer;font-family:inherit;font-size:14px;text-decoration:none}
.btn:hover{filter:brightness(.97)}
.btn-primary{background:var(--primary);border-color:var(--primary);color:#fff}
.btn-primary:hover{background:var(--primary-dark)}
.btn-ghost{background:transparent}
.btn[disabled]{opacity:.5;cursor:not-allowed}
.btn-large{padding:12px 22px;font-size:15px}
.actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:16px}
.checks{display:grid;gap:8px;margin:12px 0}
.check{display:flex;gap:10px;align-items:flex-start;border:1px solid var(--border);border-radius:10px;padding:8px 12px;background:#fafafa}
.check .icon{font-size:16px;line-height:1.6;flex:0 0 22px;text-align:center}
.check.ok .icon{color:var(--green)}
.check.warn .icon{color:var(--amber)}
.check.fail{border-color:#fecaca;background:#fef2f2}
.check .label{font-weight:600;font-size:14px}
.check .detail{color:var(--muted);font-size:12.5px}
.check .req{font-size:11px;background:#fee2e2;color:#991b1b;border-radius:999px;padding:1px 7px;margin-inline-start:4px}
.summary{border:1px solid var(--border);border-radius:12px;overflow:hidden;margin-bottom:14px}
.summary .row{display:flex;justify-content:space-between;gap:12px;padding:9px 14px;border-bottom:1px solid var(--border);font-size:14px}
.summary .row:last-child{border-bottom:none}
.summary .k{color:var(--muted)}
.summary .v{font-weight:600;word-break:break-word}
.done-hero{text-align:center;padding:6px 0}
.done-hero .big{font-size:46px;line-height:1.2}
.token-box{direction:ltr;text-align:left;background:#0b2e2a;color:#a7f3d0;border-radius:12px;padding:12px 14px;font-family:Consolas,Menlo,monospace;font-size:14px;word-break:break-all;user-select:all}
.next-steps{margin:0;padding-inline-start:20px}
.next-steps li{margin-bottom:6px}
pre{background:#0b2e2a;color:#d1fae5;border-radius:12px;padding:12px 14px;overflow-x:auto;direction:ltr;text-align:left;font-size:12.5px;line-height:1.6;margin:10px 0}
.hidden{display:none}
CSS;
}

// ---------------------------------------------------------------------------
// Step renderers
// ---------------------------------------------------------------------------

function wiz_step_env(array $state, array $errors, ?array $banner): void
{
    $checks = Installer::environmentChecks(__DIR__);
    $missing = Installer::missingRequired($checks);
    ?>
    <section class="card" data-step="env">
      <h2>۱. بررسی محیط نصب</h2>
      <p class="lead">نصب روی هاست اشتراکی cPanel نیازی به SSH و ترمینال ندارد. پیش‌نیازهای الزامی باید سبز باشند؛
        موارد پیشنهادی در صورت نبودن هم نصب انجام می‌شود، ولی ممکن است بخشی از قابلیت‌ها (مثل تغییر سایز عکس یا ارسال بکاپ به تلگرام) کار نکند.</p>
      <?= wiz_alerts($errors, $banner) ?>
      <?php if (session_status() !== PHP_SESSION_ACTIVE): ?>
        <div class="alert alert-warn">نشست PHP فعال نشد؛ برای ادامه باید کوکی‌های مرورگر فعال باشند و پوشه
          <code dir="ltr">storage/sessions</code> قابل نوشتن باشد.</div>
      <?php endif; ?>
      <div class="checks">
        <?php foreach ($checks as $c): ?>
          <div class="check <?= $c['ok'] ? 'ok' : ($c['required'] ? 'fail' : 'warn') ?>"
               data-check="<?= e($c['key']) ?>" data-ok="<?= $c['ok'] ? '1' : '0' ?>">
            <span class="icon"><?= $c['ok'] ? '✅' : ($c['required'] ? '❌' : '⚠️') ?></span>
            <span>
              <span class="label"><?= e($c['label']) ?><?= $c['required'] ? '<span class="req">الزامی</span>' : '' ?></span>
              <?php if ($c['detail'] !== ''): ?><br><span class="detail"><?= e($c['detail']) ?></span><?php endif; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
      <form method="post" action="install.php">
        <?= Csrf::field() ?>
        <input type="hidden" name="step" value="env">
        <div class="actions">
          <button type="submit" name="action" value="next" class="btn btn-primary btn-large" <?= $missing ? 'disabled' : '' ?>>ادامه به مرحله دیتابیس</button>
          <?php if ($missing): ?>
            <span class="muted">برای ادامه، <?= count($missing) ?> مورد الزامی را برطرف کنید.</span>
          <?php endif; ?>
        </div>
      </form>
    </section>
    <?php
}

function wiz_step_database(array $state, array $errors, ?array $banner): void
{
    $db = is_array($state['db'] ?? null) ? $state['db'] : [];
    $driver = (string)($db['driver'] ?? 'mysql');
    if ($driver !== 'sqlite') $driver = 'mysql';
    $hasPass = (string)($db['pass'] ?? '') !== '';
    ?>
    <section class="card" data-step="database">
      <h2>۲. اتصال به دیتابیس</h2>
      <p class="lead">برای هاست cPanel یک دیتابیس <strong>MySQL</strong> بسازید (cPanel ← MySQL® Databases) و کاربر را به آن متصل کنید،
        سپس اطلاعات را وارد کنید. برای دموی محلی یا تست سریع، <strong>SQLite</strong> بدون دیتابیس جداگانه کار می‌کند.</p>
      <?= wiz_alerts($errors, $banner) ?>
      <form method="post" action="install.php" id="dbForm">
        <?= Csrf::field() ?>
        <input type="hidden" name="step" value="database">
        <label>نوع دیتابیس
          <select name="driver" id="driverSelect">
            <option value="mysql" <?= $driver === 'mysql' ? 'selected' : '' ?>>MySQL — هاست cPanel (پیشنهادی تولید)</option>
            <option value="sqlite" <?= $driver === 'sqlite' ? 'selected' : '' ?>>SQLite — دمو و توسعه محلی</option>
          </select>
        </label>

        <div id="mysqlFields" class="<?= $driver === 'mysql' ? '' : 'hidden' ?>">
          <div class="grid-2">
            <label>هاست دیتابیس
              <input type="text" name="db_host" dir="ltr" value="<?= e((string)($db['host'] ?? 'localhost')) ?>">
            </label>
            <label>پورت
              <input type="number" name="db_port" dir="ltr" value="<?= e((string)($db['port'] ?? 3306)) ?>">
            </label>
          </div>
          <label>نام دیتابیس
            <input type="text" name="db_name" dir="ltr" value="<?= e((string)($db['name'] ?? '')) ?>" placeholder="cpanelusername_vetclinic" autocomplete="off">
          </label>
          <div class="grid-2">
            <label>کاربر دیتابیس
              <input type="text" name="db_user" dir="ltr" value="<?= e((string)($db['user'] ?? '')) ?>" autocomplete="off">
            </label>
            <label>رمز دیتابیس
              <input type="password" name="db_pass" dir="ltr" autocomplete="new-password" placeholder="<?= $hasPass ? 'ذخیره شده — برای تغییر وارد کنید' : '' ?>">
            </label>
          </div>
          <span class="hint">نام کاربر و دیتابیس در cPanel معمولاً به شکل <code dir="ltr">username_vetclinic</code> است و یوزر باید با «Add user to database» به دیتابیس وصل شود.</span>
        </div>

        <div id="sqliteFields" class="<?= $driver === 'sqlite' ? '' : 'hidden' ?>">
          <label>مسیر فایل SQLite (اختیاری)
            <input type="text" name="db_path" dir="ltr" value="<?= e((string)($db['path'] ?? '')) ?>" placeholder="storage/database.sqlite">
          </label>
          <span class="hint">اگر خالی بگذارید، فایل در <code dir="ltr">storage/database.sqlite</code> ساخته می‌شود.</span>
        </div>

        <div class="actions">
          <button type="submit" name="action" value="test" class="btn" data-action="test">آزمایش اتصال</button>
          <button type="submit" name="action" value="next" class="btn btn-primary btn-large">ذخیره و ادامه</button>
          <button type="submit" name="action" value="back" class="btn btn-ghost">بازگشت</button>
        </div>
      </form>
      <script>
        (function () {
          var sel = document.getElementById('driverSelect');
          if (!sel) return;
          function sync() {
            document.getElementById('mysqlFields').classList.toggle('hidden', sel.value !== 'mysql');
            document.getElementById('sqliteFields').classList.toggle('hidden', sel.value !== 'sqlite');
          }
          sel.addEventListener('change', sync);
          sync();
        })();
      </script>
    </section>
    <?php
}

function wiz_step_clinic(array $state, array $errors, ?array $banner): void
{
    $clinic = is_array($state['clinic'] ?? null) ? $state['clinic'] : [];
    $hasPass = (string)($clinic['admin_password'] ?? '') !== '';
    ?>
    <section class="card" data-step="clinic">
      <h2>۳. مشخصات کلینیک و حساب مدیر</h2>
      <p class="lead">نام کلینیک در صفحه ورود و پنل نمایش داده می‌شود. شماره موبایل مدیر، <strong>نام کاربری ورود</strong> است.</p>
      <?= wiz_alerts($errors, $banner) ?>
      <form method="post" action="install.php">
        <?= Csrf::field() ?>
        <input type="hidden" name="step" value="clinic">
        <label>نام کلینیک
          <input type="text" name="clinic_name" value="<?= e((string)($clinic['clinic_name'] ?? 'کلینیک دامپزشکی')) ?>">
        </label>
        <div class="grid-2">
          <label>نام مدیر کلینیک
            <input type="text" name="admin_name" value="<?= e((string)($clinic['admin_name'] ?? '')) ?>" required>
          </label>
          <label>شماره موبایل مدیر (نام ورود)
            <input type="tel" name="admin_mobile" dir="ltr" value="<?= e((string)($clinic['admin_mobile'] ?? '')) ?>" placeholder="09123456789" required>
          </label>
        </div>
        <div class="grid-2">
          <label>رمز عبور مدیر (دست‌کم <?= Installer::MIN_PASSWORD_LENGTH ?> کاراکتر)
            <input type="password" name="admin_password" autocomplete="new-password" placeholder="<?= $hasPass ? 'ذخیره شده — برای تغییر وارد کنید' : '' ?>">
          </label>
          <label>تکرار رمز عبور
            <input type="password" name="admin_password_confirm" autocomplete="new-password" placeholder="<?= $hasPass ? 'خالی بگذارید تا رمز فعلی بماند' : '' ?>">
          </label>
        </div>
        <div class="actions">
          <button type="submit" name="action" value="next" class="btn btn-primary btn-large">ادامه به بازبینی</button>
          <button type="submit" name="action" value="back" class="btn btn-ghost">بازگشت</button>
        </div>
      </form>
    </section>
    <?php
}

function wiz_step_review(array $state, array $errors, ?array $banner): void
{
    $db = is_array($state['db'] ?? null) ? $state['db'] : [];
    $clinic = is_array($state['clinic'] ?? null) ? $state['clinic'] : [];
    $driver = (string)($db['driver'] ?? 'mysql');
    ?>
    <section class="card" data-step="review">
      <h2>۴. بازبینی و نصب</h2>
      <p class="lead">اطلاعات زیر را بررسی کنید و سپس دکمه نصب را بزنید. جداول ساخته می‌شوند و نصاب قفل می‌شود.</p>
      <?= wiz_alerts($errors, $banner) ?>
      <div class="summary">
        <div class="row">
          <span class="k">نوع دیتابیس</span>
          <span class="v"><?= $driver === 'mysql' ? 'MySQL' : 'SQLite' ?> · <a href="?step=database">ویرایش</a></span>
        </div>
        <?php if ($driver === 'mysql'): ?>
          <div class="row"><span class="k">هاست / پورت</span><span class="v" dir="ltr"><?= e((string)($db['host'] ?? 'localhost')) ?>:<?= e((string)($db['port'] ?? 3306)) ?></span></div>
          <div class="row"><span class="k">نام دیتابیس</span><span class="v" dir="ltr"><?= e((string)($db['name'] ?? '')) ?></span></div>
          <div class="row"><span class="k">کاربر دیتابیس</span><span class="v" dir="ltr"><?= e((string)($db['user'] ?? '')) ?></span></div>
        <?php else: ?>
          <div class="row"><span class="k">فایل دیتابیس</span><span class="v" dir="ltr"><?= e((string)($db['path'] ?? '')) ?></span></div>
        <?php endif; ?>
        <div class="row"><span class="k">نام کلینیک</span><span class="v"><?= e((string)($clinic['clinic_name'] ?? '')) ?> · <a href="?step=clinic">ویرایش</a></span></div>
        <div class="row"><span class="k">مدیر کلینیک</span><span class="v"><?= e((string)($clinic['admin_name'] ?? '')) ?> · <span dir="ltr"><?= e((string)($clinic['admin_mobile'] ?? '')) ?></span></span></div>
      </div>
      <p class="muted">رمزها در این صفحه نمایش داده نمی‌شوند. با نصب، جداول ساخته می‌شود، حساب مدیر و تنظیمات اولیه
        (از جمله توکن کرون) ایجاد می‌شود و فایل <code dir="ltr">install.lock</code> نوشته می‌شود.</p>
      <form method="post" action="install.php">
        <?= Csrf::field() ?>
        <input type="hidden" name="step" value="review">
        <div class="actions">
          <button type="submit" name="action" value="install" class="btn btn-primary btn-large"
                  onclick="return confirm('نصب آغاز شود؟ جداول دیتابیس ساخته می‌شوند.');">نصب و راه‌اندازی</button>
          <button type="submit" name="action" value="back" class="btn btn-ghost">بازگشت</button>
        </div>
      </form>
    </section>
    <?php
}

function wiz_render_done(array $result, string $title = 'نصب سامانه کلینیک دامپزشکی'): void
{
    wiz_page_open($title, 'done');
    ?>
    <section class="card" data-step="done">
      <div class="done-hero">
        <div class="big">🎉</div>
        <h2>نصب با موفقیت انجام شد</h2>
        <p class="muted">سامانه آماده استفاده است.</p>
      </div>
      <div class="summary">
        <div class="row"><span class="k">نام کلینیک</span><span class="v"><?= e((string)($result['clinic_name'] ?? '')) ?></span></div>
        <div class="row"><span class="k">مدیر کلینیک</span><span class="v"><?= e((string)($result['admin_name'] ?? '')) ?> · <span dir="ltr"><?= e((string)($result['admin_mobile'] ?? '')) ?></span></span></div>
        <div class="row"><span class="k">نوع دیتابیس</span><span class="v"><?= ($result['driver'] ?? '') === 'mysql' ? 'MySQL' : 'SQLite' ?></span></div>
      </div>

      <h3>ورود به سامانه</h3>
      <p>با شماره موبایل <code dir="ltr"><?= e((string)($result['admin_mobile'] ?? '')) ?></code> و رمزی که تعیین کردید وارد شوید:</p>
      <div class="actions">
        <a class="btn btn-primary btn-large" href="<?= e(url('/login')) ?>">رفتن به صفحه ورود</a>
      </div>

      <h3>توکن کرون</h3>
      <p class="muted">این توکن در cron jobها و آدرس <code dir="ltr">cron.php</code> استفاده می‌شود (در Admin ← تنظیمات ← بکاپ قابل مشاهده/تغییر است):</p>
      <div class="token-box" data-cron-token><?= e((string)($result['cron_token'] ?? '')) ?></div>
      <pre># cPanel ← Cron Jobs (مسیر php را از MultiPHP Manager ببینید)
30 2 * * * /usr/local/bin/php /home/USER/public_html/cron/cli.php backup
5 * * * * /usr/local/bin/php /home/USER/public_html/cron/cli.php reminders</pre>

      <h3>قدم‌های بعدی</h3>
      <ol class="next-steps">
        <li>فایل <code dir="ltr">install.lock</code> باقی می‌ماند تا نصاب دوباره اجرا نشود؛ برای نصب مجدد آن را از File Manager حذف کنید.</li>
        <li>از <strong>Admin ← تنظیمات</strong> نام و رنگ کلینیک، سقف حیوان ویزیت‌نشده، بکاپ و پیام‌ها را تنظیم کنید.</li>
        <li>دو زمان‌بند کرون بالا را در <strong>cPanel ← Cron Jobs</strong> اضافه کنید (روش وبِ توکن‌دار هم در <code dir="ltr">docs/04-cpanel-deployment.md</code> آمده است).</li>
      </ol>
    </section>
    <?php
    wiz_page_close();
    wiz_document_close();
}

function wiz_render(string $step, array $state, array $errors, ?array $banner = null): void
{
    $title = 'نصب سامانه کلینیک دامپزشکی';
    wiz_document_open($title);
    wiz_page_open($title, $step);
    switch ($step) {
        case 'database':
            wiz_step_database($state, $errors, $banner);
            break;
        case 'clinic':
            wiz_step_clinic($state, $errors, $banner);
            break;
        case 'review':
            wiz_step_review($state, $errors, $banner);
            break;
        default:
            wiz_step_env($state, $errors, $banner);
            break;
    }
    wiz_page_close();
    wiz_document_close();
}

// ---------------------------------------------------------------------------
// Guard: already installed / locked
// ---------------------------------------------------------------------------

$wizBase = __DIR__;
wiz_session();
$wizLocked = Installer::isLocked($wizBase);
$wizInstalled = Installer::isInstalled($wizBase);
$wizDone = $_SESSION['installer_done'] ?? null;

if ($wizLocked || $wizInstalled) {
    if (is_array($wizDone)) {
        wiz_render_done($wizDone);
    } else {
        $title = 'نصب سامانه کلینیک دامپزشکی';
        wiz_document_open($title);
        wiz_page_open($title, 'done');
        $msg = $wizLocked && $wizInstalled
            ? 'نصب قبلاً انجام شده و نصاب قفل است (install.lock).'
            : ($wizLocked
                ? 'نصاب قفل شده است (install.lock موجود است).'
                : 'سامانه از قبل نصب شده است (app/config.local.php موجود است).');
        ?>
        <section class="card" data-step="locked">
          <div class="done-hero">
            <div class="big">🔒</div>
            <h2>نصاب غیرفعال است</h2>
            <p class="muted"><?= e($msg) ?></p>
          </div>
          <ul class="next-steps">
            <li>برای استفاده از سامانه: <a href="<?= e(url('/login')) ?>">صفحه ورود</a></li>
            <li>برای نصب مجدد، از File Manager فایل <code dir="ltr">install.lock</code><?= $wizInstalled ? ' و <code dir="ltr">app/config.local.php</code>' : '' ?> را حذف کنید؛
              سپس <code dir="ltr">install.php</code> دوباره فعال می‌شود.</li>
          </ul>
        </section>
        <?php
        wiz_page_close();
        wiz_document_close();
    }
    exit;
}

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------

$state = $_SESSION['installer_wizard'] ?? [];
if (!is_array($state)) $state = [];
unset($_SESSION['installer_done']);

$errors = [];
$banner = null; // ['type' => 'ok|warn|error', 'text' => '...']

$maxStep = (string)($state['step'] ?? 'env');
$stepKeys = array_keys(wiz_steps());
if (!in_array($maxStep, $stepKeys, true)) $maxStep = 'env';
$step = $maxStep;

// GET: allow jumping back to a step that was already reached
if (isset($_GET['step']) && is_string($_GET['step'])) {
    $want = $_GET['step'];
    if (in_array($want, $stepKeys, true) && $want !== 'done') {
        $wantIdx = array_search($want, $stepKeys, true);
        $maxIdx = array_search($maxStep, $stepKeys, true);
        if ($wantIdx <= $maxIdx) $step = $want;
    }
}

// ---------------------------------------------------------------------------
// POST processing
// ---------------------------------------------------------------------------

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postedStep = (string)($_POST['step'] ?? '');
    $action = (string)($_POST['action'] ?? 'next');

    if (!Csrf::verify((string)($_POST['_token'] ?? ''))) {
        $errors[] = 'نشست امنیتی منقضی شده است. صفحه را تازه‌سازی و دوباره تلاش کنید.';
        $step = (in_array($postedStep, $stepKeys, true) && $postedStep !== 'done') ? $postedStep : 'env';
    } else {
        switch ($postedStep) {
            // ----------------------------------------------------------------
            case 'env':
                $step = 'env';
                if ($action === 'next') {
                    $checks = Installer::environmentChecks($wizBase);
                    $missing = Installer::missingRequired($checks);
                    if ($missing) {
                        $errors[] = 'برای ادامه، پیش‌نیازهای الزامی را برطرف کنید: ' . implode('، ', array_column($missing, 'label')) . '.';
                    } else {
                        $state['step'] = 'database';
                        $step = 'database';
                    }
                }
                break;

            // ----------------------------------------------------------------
            case 'database': {
                $driver = (($_POST['driver'] ?? 'mysql') === 'sqlite') ? 'sqlite' : 'mysql';
                $input = [
                    'driver' => $driver,
                    'db_host' => (string)($_POST['db_host'] ?? ''),
                    'db_port' => (string)($_POST['db_port'] ?? ''),
                    'db_name' => (string)($_POST['db_name'] ?? ''),
                    'db_user' => (string)($_POST['db_user'] ?? ''),
                    'db_pass' => (string)($_POST['db_pass'] ?? ''),
                    'db_path' => (string)($_POST['db_path'] ?? ''),
                ];
                $cfg = Installer::dbConfigFromInput($input, $wizBase);
                // Keep the stored password when the field was left blank (never echoed back).
                if ($driver === 'mysql' && $cfg['pass'] === '' && !empty($state['db']['pass'])) {
                    $cfg['pass'] = (string)$state['db']['pass'];
                }
                $state['db'] = $cfg;
                $dbErrors = Installer::validateDbConfig($cfg);
                $step = 'database';

                if ($action === 'back') {
                    $step = 'env';
                    break;
                }

                if ($action === 'test') {
                    if ($dbErrors) {
                        $errors = array_merge($errors, $dbErrors);
                        break;
                    }
                    $result = Installer::testConnection($cfg);
                    $state['db_test'] = [
                        'connected' => $result['connected'],
                        'empty' => $result['empty'],
                        'table_count' => $result['table_count'],
                    ];
                    if (!$result['connected']) {
                        $banner = ['type' => 'error', 'text' => $result['message']];
                    } elseif (!$result['empty']) {
                        $banner = ['type' => 'warn', 'text' => $result['message']];
                    } else {
                        $banner = ['type' => 'ok', 'text' => $result['message']];
                    }
                    break;
                }

                if ($action === 'next') {
                    if ($dbErrors) {
                        $errors = array_merge($errors, $dbErrors);
                        break;
                    }
                    $result = Installer::testConnection($cfg);
                    if (!$result['connected']) {
                        $errors[] = $result['message'];
                        break;
                    }
                    if (!$result['empty']) {
                        $errors[] = $result['message'];
                        break;
                    }
                    $state['db'] = $cfg;
                    unset($state['db_test']);
                    $state['step'] = 'clinic';
                    $step = 'clinic';
                }
                break;
            }

            // ----------------------------------------------------------------
            case 'clinic': {
                $clinicName = trim((string)($_POST['clinic_name'] ?? '')) ?: 'کلینیک دامپزشکی';
                $adminName = trim((string)($_POST['admin_name'] ?? ''));
                $typedMobile = (string)($_POST['admin_mobile'] ?? '');
                $adminMobile = Installer::normalizeMobile($typedMobile);

                $typedPass = (string)($_POST['admin_password'] ?? '');
                $typedConfirm = (string)($_POST['admin_password_confirm'] ?? '');
                $storedPass = (string)($state['clinic']['admin_password'] ?? '');

                if ($typedPass === '' && $typedConfirm === '') {
                    // No new password typed: reuse the one saved in this session.
                    $adminPass = $storedPass;
                    $adminConfirm = $storedPass;
                } else {
                    $adminPass = $typedPass;
                    $adminConfirm = $typedConfirm;
                }

                $step = 'clinic';
                if ($action === 'back') {
                    $step = 'database';
                    break;
                }

                // Remember what was typed (except invalid passwords) for the next render.
                $state['clinic'] = array_merge(is_array($state['clinic'] ?? null) ? $state['clinic'] : [], [
                    'clinic_name' => $clinicName,
                    'admin_name' => $adminName,
                    'admin_mobile' => $adminMobile,
                ]);

                $clinicErrors = [];
                if ($adminName === '') $clinicErrors[] = 'نام مدیر کلینیک را وارد کنید.';
                if (!preg_match('/^09\d{9}$/', $adminMobile)) $clinicErrors[] = 'شماره موبایل مدیر معتبر نیست (مثال: 09123456789).';
                if ($typedPass !== '' || $typedConfirm !== '') {
                    if ($typedPass === '' || $typedConfirm === '') $clinicErrors[] = 'رمز جدید را در هر دو فیلد وارد کنید.';
                    elseif ($typedConfirm !== $typedPass) $clinicErrors[] = 'تکرار رمز عبور با رمز واردشده یکسان نیست.';
                }
                if (strlen($adminPass) < Installer::MIN_PASSWORD_LENGTH) {
                    $clinicErrors[] = 'رمز مدیر باید دست‌کم ' . Installer::MIN_PASSWORD_LENGTH . ' کاراکتر باشد.';
                }

                if ($clinicErrors) {
                    $errors = array_merge($errors, $clinicErrors);
                    break;
                }

                $state['clinic']['admin_password'] = $adminPass;
                $state['step'] = 'review';
                $step = 'review';
                break;
            }

            // ----------------------------------------------------------------
            case 'review': {
                $step = 'review';
                if ($action === 'back') {
                    $step = 'clinic';
                    break;
                }
                if ($action === 'install') {
                    $db = is_array($state['db'] ?? null) ? $state['db'] : null;
                    $clinic = is_array($state['clinic'] ?? null) ? $state['clinic'] : null;
                    if ($db === null || $clinic === null || empty($clinic['admin_password'])) {
                        $errors[] = 'اطلاعات نصب کامل نیست؛ از مرحله قبل دوباره ادامه دهید.';
                        $step = $db === null ? 'database' : 'clinic';
                        break;
                    }
                    $data = array_merge($db, [
                        'clinic_name' => (string)($clinic['clinic_name'] ?? ''),
                        'admin_name' => (string)($clinic['admin_name'] ?? ''),
                        'admin_mobile' => (string)($clinic['admin_mobile'] ?? ''),
                        'admin_password' => (string)$clinic['admin_password'],
                        'admin_password_confirm' => (string)$clinic['admin_password'],
                    ]);
                    try {
                        $result = Installer::install($data, $wizBase, ['source' => 'web']);
                    } catch (DomainException $e) {
                        $errors[] = $e->getMessage();
                        break;
                    } catch (Throwable $e) {
                        $errors[] = 'خطا در نصب: ' . $e->getMessage();
                        break;
                    }

                    // Success: show the done page right away and remember it for this session.
                    $_SESSION['installer_done'] = $result;
                    unset($_SESSION['installer_wizard']);
                    wiz_render_done($result);
                    exit;
                }
                break;
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Render
// ---------------------------------------------------------------------------

$_SESSION['installer_wizard'] = $state;

// The done page is rendered inside the POST handler; everything else renders here.
wiz_render($step, $state, $errors, $banner);
