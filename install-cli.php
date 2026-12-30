<?php
/**
 * CLI installation wizard — local development & CI.
 *
 *   php install-cli.php                        # interactive wizard
 *   php install-cli.php --demo                 # quick SQLite demo install
 *   php install-cli.php --check                # environment report only
 *   php install-cli.php --no-interaction --driver=sqlite \
 *        --sqlite-path=storage/database.sqlite --clinic="کلینیک تست" \
 *        --admin-name="مدیر تست" --admin-mobile=09123456789 \
 *        --admin-password=TestPass1234
 *
 * Shares App\Core\Installer with the web wizard, so both paths behave the same.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این اسکریپت فقط از خط فرمان اجرا می‌شود.');
}

require __DIR__ . '/app/bootstrap.php';

use App\Core\Installer;

$root = __DIR__;
$lockFile = $root . '/install.lock';
$configFile = $root . '/app/config.local.php';

// ---------- arguments ----------
$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        $opts['help'] = true;
    } elseif ($arg === '--check') {
        $opts['check'] = true;
    } elseif ($arg === '--force') {
        $opts['force'] = true;
    } elseif ($arg === '--no-interaction' || $arg === '-n') {
        $opts['no-interaction'] = true;
    } elseif ($arg === '--demo') {
        $opts['demo'] = true;
    } elseif (strncmp($arg, '--', 2) === 0) {
        $body = substr($arg, 2);
        if (strpos($body, '=') !== false) {
            [$k, $v] = explode('=', $body, 2);
            $opts[$k] = $v;
        } else {
            $opts[$body] = true;
        }
    }
}
$noInteraction = !empty($opts['no-interaction']);
$force = !empty($opts['force']);
$demo = !empty($opts['demo']);

function usage(): void
{
    echo <<<TXT
    ویزارد نصب سامانه کلینیک دامپزشکی (CLI)

    استفاده:
      php install-cli.php                         نصب تعاملی
      php install-cli.php --demo                  نصب سریع دمو با SQLite
      php install-cli.php --check                 فقط گزارش محیط
      php install-cli.php --no-interaction ...    نصب بدون پرسش (مناسب CI)

    گزینه‌ها:
      --driver=mysql|sqlite        نوع دیتابیس (پیش‌فرض در تعاملی: sqlite)
      --db-host= --db-port= --db-name= --db-user= --db-pass=
      --sqlite-path=PATH            مسیر فایل SQLite (پیش‌فرض: storage/database.sqlite)
      --clinic=NAME                 نام کلینیک
      --admin-name= --admin-mobile= --admin-password=
      --no-interaction , -n         بدون پرسش؛ در صورت نبود مقدار، خطا می‌دهد
      --force                       اجازه نصب مجدد (بازنویسی کانفیگ/لاک)
      --check                       فقط بررسی محیط و خروج
      --help , -h                   این راهنما

    TXT;
}

if (!empty($opts['help'])) {
    usage();
    exit(0);
}

// ---------- environment report ----------
$checks = Installer::checkEnvironment($root);
foreach ($checks as $key => $c) {
    printf("  %s %s\n", $c['ok'] ? '✅' : '⚠️ ', $c['label']);
}
$blockers = Installer::environmentBlockers($root);

if (!empty($opts['check'])) {
    if ($blockers) {
        fwrite(STDERR, "\nمحیط آماده نیست:\n - " . implode("\n - ", $blockers) . "\n");
        exit(1);
    }
    echo "\nمحیط آماده نصب است.\n";
    exit(0);
}

if ($blockers) {
    fwrite(STDERR, "\nمحیط آماده نصب نیست:\n - " . implode("\n - ", $blockers) . "\n");
    exit(1);
}

// ---------- guards ----------
if (is_file($lockFile) && !$force) {
    fwrite(STDERR, "سامانه قبلاً نصب شده است (install.lock وجود دارد).\n"
        . "برای نصب مجدد، ابتدا فایل install.lock را حذف کنید یا از --force استفاده کنید.\n");
    exit(1);
}
if (is_file($configFile) && !$force) {
    fwrite(STDERR, "فایل کانفیگ (app/config.local.php) وجود دارد. برای بازنویسی از --force استفاده کنید.\n");
    exit(1);
}

// ---------- input helpers ----------
$prompt = static function (string $label, string $default = '', ?callable $validate = null) use ($noInteraction): string {
    if ($noInteraction) {
        throw new RuntimeException("مقدار «{$label}» در حالت --no-interaction ارائه نشده است.");
    }
    while (true) {
        echo $label . ($default !== '' ? " [{$default}]" : '') . ': ';
        $line = fgets(STDIN);
        if ($line === false) { echo "\n"; exit(1); }
        $value = trim($line);
        if ($value === '' && $default !== '') $value = $default;
        if ($validate !== null) {
            $err = $validate($value);
            if ($err !== null) { echo "  ✗ {$err}\n"; continue; }
        }
        return $value;
    }
};

$input = [];

$driver = $opts['driver'] ?? null;
if ($driver !== 'mysql' && $driver !== 'sqlite') {
    if ($demo) {
        $driver = 'sqlite';
    } else {
        $driver = $prompt('نوع دیتابیس (mysql|sqlite)', 'sqlite', static function ($v) {
            return in_array($v, ['mysql', 'sqlite'], true) ? null : 'فقط mysql یا sqlite مجاز است.';
        });
    }
}
$input['driver'] = $driver;

if ($driver === 'mysql') {
    $input['db_host'] = $opts['db-host'] ?? $prompt('هاست دیتابیس', 'localhost');
    $input['db_port'] = $opts['db-port'] ?? $prompt('پورت دیتابیس', '3306');
    $input['db_name'] = $opts['db-name'] ?? $prompt('نام دیتابیس');
    $input['db_user'] = $opts['db-user'] ?? $prompt('کاربر دیتابیس');
    $input['db_pass'] = $opts['db-pass'] ?? $prompt('رمز دیتابیس');
} else {
    $input['sqlite_path'] = $opts['sqlite-path']
        ?? ($demo ? $root . '/storage/database.sqlite' : $prompt('مسیر فایل SQLite', $root . '/storage/database.sqlite'));
}

$input['clinic_name'] = $opts['clinic'] ?? ($demo ? 'کلینیک دامپزشکی' : $prompt('نام کلینیک', 'کلینیک دامپزشکی'));
$input['admin_name'] = $opts['admin-name'] ?? ($demo ? 'مدیر کلینیک' : $prompt('نام مدیر کلینیک'));
$input['admin_mobile'] = $opts['admin-mobile'] ?? ($demo ? '09123456789' : $prompt('شماره موبایل مدیر', '09123456789', static function ($v) {
    return preg_match('/^09\d{9}$/', normalize_mobile($v)) ? null : 'مثال معتبر: 09123456789';
}));
$input['admin_password'] = $opts['admin-password'] ?? ($demo ? bin2hex(random_bytes(6)) : $prompt('رمز عبور مدیر (حداقل ۸ کاراکتر)', '', static function ($v) {
    return strlen($v) >= 8 ? null : 'رمز باید دست‌کم ۸ کاراکتر باشد.';
}));

// ---------- confirm ----------
echo "\n--- خلاصه نصب ---\n";
echo 'دیتابیس: ' . $input['driver'] . ($driver === 'sqlite' ? ' (' . $input['sqlite_path'] . ')' : '') . "\n";
echo 'کلینیک: ' . $input['clinic_name'] . "\n";
echo 'مدیر: ' . $input['admin_name'] . ' (' . $input['admin_mobile'] . ")\n";
if (!$noInteraction && !$demo) {
    $ans = $prompt('ادامه می‌دهید؟ (y/N)', 'n', static function ($v) {
        return in_array(strtolower($v), ['y', 'n', 'yes', 'no', '1', '0'], true) ? null : 'y یا n وارد کنید.';
    });
    if (!in_array(strtolower($ans), ['y', 'yes', '1'], true)) {
        echo "لغو شد.\n";
        exit(0);
    }
}

// ---------- run ----------
echo "\nدر حال نصب...\n";
try {
    $result = Installer::install($input, $root);
} catch (Throwable $e) {
    fwrite(STDERR, 'خطا در نصب: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "✅ نصب با موفقیت انجام شد.\n";
echo '   دیتابیس: ' . $result['driver'] . "\n";
echo '   کانفیگ: ' . $result['config_path'] . "\n";
echo '   توکن کرون: ' . $result['cron_token'] . "\n";
echo "\nقدم‌های بعدی:\n";
echo "  1. وارد سامانه شوید: php -S 127.0.0.1:8000 -t . index.php\n";
echo "  2. کرون‌ها را مطابق docs/04-cpanel-deployment.md اضافه کنید.\n";
echo "  3. پوشه docs/tests/scripts را از هاست تولید حذف کنید.\n";
exit(0);
