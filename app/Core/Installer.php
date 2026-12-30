<?php
namespace App\Core;

/**
 * Shared installation logic (single source of truth).
 *
 * Used by:
 *   - install.php             (5-step web wizard, cPanel without SSH)
 *   - scripts/install-cli.php (non-interactive CLI installer / CI)
 *   - tests/installer.php     (automated tests on a temp root + SQLite)
 *
 * Deployment contract (unchanged):
 *   schema -> admin user -> settings (+cron_token) -> app/config.local.php -> install.lock
 */
final class Installer
{
    public const MIN_PHP_VERSION = '8.1';
    public const MIN_PASSWORD_LENGTH = 8;
    public const CONFIG_FILE = 'app/config.local.php';
    public const LOCK_FILE = 'install.lock';

    private function __construct()
    {
    }

    // ---------------------------------------------------------------------
    // State
    // ---------------------------------------------------------------------

    public static function isLocked(?string $basePath = null): bool
    {
        return is_file(self::path($basePath, self::LOCK_FILE));
    }

    public static function isInstalled(?string $basePath = null): bool
    {
        return is_file(self::path($basePath, self::CONFIG_FILE));
    }

    /** Absolute path helper (always rooted at the given project root). */
    public static function path(?string $basePath, string $relative): string
    {
        return rtrim($basePath ?? BASE_PATH, '/\\') . '/' . ltrim($relative, '/\\');
    }

    // ---------------------------------------------------------------------
    // Environment checks (wizard step 1)
    // ---------------------------------------------------------------------

    /**
     * @return list<array{key:string,label:string,ok:bool,required:bool,detail:string}>
     */
    public static function environmentChecks(?string $basePath = null): array
    {
        $drivers = class_exists('PDO', false) ? \PDO::getAvailableDrivers() : [];
        $checks = [];
        $add = static function (string $key, string $label, bool $ok, bool $required, string $detail = '') use (&$checks): void {
            $checks[] = [
                'key' => $key,
                'label' => $label,
                'ok' => $ok,
                'required' => $required,
                'detail' => $detail,
            ];
        };

        $phpOk = version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '>=');
        $add('php_version', 'نسخه PHP ' . self::MIN_PHP_VERSION . ' یا بالاتر', $phpOk, true, PHP_VERSION);

        $pdoOk = extension_loaded('pdo');
        $add('pdo', 'افزونه PDO', $pdoOk, true, 'drivers: ' . (implode(', ', $drivers) ?: '—'));

        $anyDriver = in_array('mysql', $drivers, true) || in_array('sqlite', $drivers, true);
        $add('pdo_driver', 'حداقل یکی از درایورهای PDO (mysql یا sqlite)', $anyDriver, true, 'فعال: ' . (implode(', ', $drivers) ?: 'هیچ'));

        $add('pdo_mysql', 'pdo_mysql — دیتابیس تولید (MySQL)', in_array('mysql', $drivers, true), false, 'برای نصب روی cPanel لازم است');
        $add('pdo_sqlite', 'pdo_sqlite — دمو و توسعه محلی (SQLite)', in_array('sqlite', $drivers, true), false, 'برای تست سریع و بدون دیتابیس');

        $add('json', 'json', extension_loaded('json'), true, 'برای تنظیمات و APIهای تلگرام/بله');
        $add('fileinfo', 'fileinfo (اختیاری)', extension_loaded('fileinfo'), false, 'برنامه از getimagesize استفاده می‌کند؛ فقط برای بررسی‌های تکمیلی');
        $add('mbstring', 'mbstring (پلی‌فیل داخلی موجود است)', extension_loaded('mbstring'), false, 'متن فارسی');
        $add('gd', 'gd (تغییر سایز عکس)', extension_loaded('gd'), false, 'بدون آن عکس‌ها بدون تغییر سایز ذخیره می‌شوند');
        $add('zip', 'zip (بکاپ ZIP)', extension_loaded('zip'), false, 'بدون آن بکاپ فقط SQL است');
        $add('curl', 'curl (ارسال بکاپ/یادآور به تلگرام و بله)', extension_loaded('curl'), false, 'بدون آن ارسال غیرفعال است');

        foreach ([
            ['key' => 'writable_storage', 'label' => 'پوشه storage قابل نوشتن', 'rel' => 'storage', 'required' => true],
            ['key' => 'writable_app', 'label' => 'پوشه app قابل نوشتن (نوشتن config.local.php)', 'rel' => 'app', 'required' => true],
            ['key' => 'writable_uploads', 'label' => 'پوشه uploads/animals قابل نوشتن', 'rel' => 'uploads/animals', 'required' => false],
        ] as $dir) {
            $abs = self::path($basePath, $dir['rel']);
            $exists = is_dir($abs);
            if (!$exists) {
                @mkdir($abs, 0775, true);
                $exists = is_dir($abs);
            }
            $writable = $exists && is_writable($abs);
            $detail = $exists ? ($writable ? '' : 'مجوز نوشتن ندارد (755/775)') : 'ساخته نشد؛ دسترسی پوشه را بررسی کنید';
            $add($dir['key'], $dir['label'], $writable, $dir['required'], $detail);
        }

        return $checks;
    }

    /** @param list<array{key:string,label:string,ok:bool,required:bool,detail:string}> $checks */
    public static function missingRequired(array $checks): array
    {
        return array_values(array_filter($checks, static fn(array $c): bool => $c['required'] && !$c['ok']));
    }

    // ---------------------------------------------------------------------
    // DB config
    // ---------------------------------------------------------------------

    /** Normalize Iranian/Arabic mobile digits to latin; canonical 09xxxxxxxxx. */
    public static function normalizeMobile(string $mobile): string
    {
        $map = [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ];
        $digits = preg_replace('/[^0-9]/', '', strtr($mobile, $map)) ?? '';
        if (strpos($digits, '0098') === 0) $digits = '0' . substr($digits, 4);
        elseif (strpos($digits, '98') === 0 && strlen($digits) === 12) $digits = '0' . substr($digits, 2);
        return $digits;
    }

    /** Build the canonical db config array from raw wizard/CLI input. */
    public static function dbConfigFromInput(array $input, ?string $basePath = null): array
    {
        $driver = (($input['driver'] ?? 'mysql') === 'sqlite') ? 'sqlite' : 'mysql';
        $cfg = ['driver' => $driver];

        if ($driver === 'mysql') {
            $portRaw = $input['db_port'] ?? '';
            $port = ($portRaw === '' || $portRaw === null) ? 3306 : (int)$portRaw;
            $cfg += [
                'host' => trim((string)($input['db_host'] ?? '')) ?: 'localhost',
                'port' => $port,
                'name' => trim((string)($input['db_name'] ?? '')),
                'user' => trim((string)($input['db_user'] ?? '')),
                'pass' => (string)($input['db_pass'] ?? ''),
                'charset' => 'utf8mb4',
            ];
        } else {
            $path = trim((string)($input['db_path'] ?? ''));
            if ($path === '') {
                $cfg['path'] = self::path($basePath, 'storage/database.sqlite');
            } elseif (preg_match('#^(/|[A-Za-z]:[\\\\/])#', $path)) {
                $cfg['path'] = $path; // absolute path
            } else {
                $cfg['path'] = self::path($basePath, $path); // relative to project root
            }
        }

        return $cfg;
    }

    /** @return list<string> Persian error messages (empty when valid). */
    public static function validateDbConfig(array $cfg): array
    {
        $errors = [];
        $driver = $cfg['driver'] ?? 'mysql';

        if ($driver === 'mysql') {
            $drivers = class_exists('PDO', false) ? \PDO::getAvailableDrivers() : [];
            if (!in_array('mysql', $drivers, true)) {
                $errors[] = 'افزونه pdo_mysql روی این هاست فعال نیست؛ از MultiPHP Manager نسخه PHP مناسب را انتخاب کنید یا دیتابیس SQLite را امتحان کنید.';
            }
            if (trim((string)($cfg['name'] ?? '')) === '') $errors[] = 'نام دیتابیس را وارد کنید (در cPanel ← MySQL Databases بسازید).';
            if (trim((string)($cfg['user'] ?? '')) === '') $errors[] = 'کاربر دیتابیس را وارد کنید.';
            $port = (int)($cfg['port'] ?? 3306);
            if ($port < 1 || $port > 65535) $errors[] = 'پورت دیتابیس معتبر نیست (معمولاً 3306).';
        } else {
            $drivers = class_exists('PDO', false) ? \PDO::getAvailableDrivers() : [];
            if (!in_array('sqlite', $drivers, true)) {
                $errors[] = 'افزونه pdo_sqlite روی این هاست فعال نیست.';
            }
            $path = trim((string)($cfg['path'] ?? ''));
            if ($path === '' || $path === ':memory:') {
                $errors[] = 'مسیر فایل SQLite معتبر نیست.';
            } else {
                $dir = dirname($path);
                if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                    $errors[] = 'ساخت پوشه دیتابیس ممکن نشد: ' . $dir;
                } elseif (!is_writable($dir) && !is_file($path)) {
                    $errors[] = 'پوشه دیتابیس قابل نوشتن نیست: ' . $dir;
                }
            }
        }

        return $errors;
    }

    /** Connect to the target database (throws RuntimeException with Persian message on failure). */
    public static function connect(array $cfg): \PDO
    {
        $driver = $cfg['driver'] ?? 'mysql';
        $drivers = class_exists('PDO', false) ? \PDO::getAvailableDrivers() : [];

        if ($driver === 'mysql') {
            if (!in_array('mysql', $drivers, true)) {
                throw new \RuntimeException('افزونه pdo_mysql روی این هاست فعال نیست.');
            }
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $cfg['host'] ?? 'localhost',
                (int)($cfg['port'] ?? 3306),
                (string)($cfg['name'] ?? ''),
                (string)($cfg['charset'] ?? 'utf8mb4')
            );
            $pdo = new \PDO($dsn, (string)($cfg['user'] ?? ''), (string)($cfg['pass'] ?? ''));
        } else {
            if (!in_array('sqlite', $drivers, true)) {
                throw new \RuntimeException('افزونه pdo_sqlite روی این هاست فعال نیست.');
            }
            $path = (string)($cfg['path'] ?? ':memory:');
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                    throw new \RuntimeException('ساخت پوشه دیتابیس ممکن نشد: ' . $dir);
                }
            }
            $pdo = new \PDO('sqlite:' . $path);
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        if ($driver === 'mysql') $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);

        return $pdo;
    }

    /** Number of user tables in the connected database (0 = fresh database). */
    public static function countTables(\PDO $pdo, string $driver): int
    {
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
            $stmt->execute();
            return (int)$stmt->fetchColumn();
        }
        $stmt = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
        return (int)$stmt->fetchColumn();
    }

    /**
     * Test a DB configuration without installing anything.
     *
     * @return array{connected:bool, empty:bool, table_count:int, message:string}
     */
    public static function testConnection(array $cfg): array
    {
        try {
            $pdo = self::connect($cfg);
            $count = self::countTables($pdo, (string)($cfg['driver'] ?? 'mysql'));
            if ($count === 0) {
                return [
                    'connected' => true,
                    'empty' => true,
                    'table_count' => 0,
                    'message' => 'اتصال برقرار است و دیتابیس خالی است؛ آماده نصب.',
                ];
            }
            return [
                'connected' => true,
                'empty' => false,
                'table_count' => $count,
                'message' => 'اتصال برقرار است، اما دیتابیس ' . $count . ' جدول دارد؛ برای نصب باید خالی باشد (یا دیتابیس دیگری انتخاب کنید).',
            ];
        } catch (\Throwable $e) {
            return [
                'connected' => false,
                'empty' => false,
                'table_count' => 0,
                'message' => self::friendlyDbError($e),
            ];
        }
    }

    /** Translate common PDO/connection errors into actionable Persian messages. */
    public static function friendlyDbError(\Throwable $e): string
    {
        $code = $e instanceof \PDOException ? (string)$e->getCode() : '';
        $msg = $e->getMessage();

        if ($code === '1045' || stripos($msg, 'Access denied for user') !== false) {
            return 'نام کاربری یا رمز دیتابیس نادرست است (Access denied).';
        }
        if ($code === '1044' || stripos($msg, 'Access denied; you need') !== false) {
            return 'کاربر دیتابیس به این دیتابیس دسترسی ندارد؛ در cPanel ← MySQL Databases کاربر را به دیتابیس اضافه کنید (Add user to database).';
        }
        if ($code === '1049' || stripos($msg, 'Unknown database') !== false) {
            return 'دیتابیس با این نام پیدا نشد؛ در cPanel ← MySQL Databases آن را بسازید.';
        }
        if ($code === '2002' || stripos($msg, 'Connection refused') !== false || stripos($msg, 'No such file or directory') !== false) {
            return 'اتصال به سرور دیتابیس برقرار نشد؛ هاست معمولاً localhost و پورت 3306 است.';
        }
        if (stripos($msg, 'could not find driver') !== false) {
            return 'درایور PDO این دیتابیس روی هاست فعال نیست.';
        }
        return 'اتصال به دیتابیس برقرار نشد: ' . $msg;
    }

    // ---------------------------------------------------------------------
    // Schema
    // ---------------------------------------------------------------------

    /** Split the bundled SQL schema into statements (no semicolons inside string literals). */
    public static function splitSql(string $sql): array
    {
        $parts = array_map('trim', explode(";\n", $sql));
        return array_values(array_filter($parts, static fn($s): bool => $s !== ''));
    }

    // ---------------------------------------------------------------------
    // Install
    // ---------------------------------------------------------------------

    /**
     * Run a full installation into $basePath.
     *
     * @param array $data    {driver, db_host?, db_port?, db_name?, db_user?, db_pass?, db_path?, clinic_name?, admin_name, admin_mobile, admin_password, admin_password_confirm?}
     * @param array $options {force?: bool, source?: 'web'|'cli'|'test'}
     * @return array{driver:string,database:string,clinic_name:string,admin_name:string,admin_mobile:string,cron_token:string,config_file:string,lock_file:string,statements:int,installed_at:string}
     */
    public static function install(array $data, ?string $basePath = null, array $options = []): array
    {
        $basePath = rtrim($basePath ?? BASE_PATH, '/\\');
        $force = (bool)($options['force'] ?? false);
        $source = (string)($options['source'] ?? 'web');

        if (!$force) {
            if (self::isLocked($basePath)) {
                throw new DomainException('نصاب قفل شده است (فایل install.lock موجود است). برای نصب مجدد، ابتدا install.lock را حذف کنید.');
            }
            if (self::isInstalled($basePath)) {
                throw new DomainException('سامانه از قبل نصب شده است (app/config.local.php موجود است). برای نصب مجدد، app/config.local.php و install.lock را حذف کنید.');
            }
        }

        if (version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '<')) {
            throw new DomainException('نسخه PHP باید ' . self::MIN_PHP_VERSION . ' یا بالاتر باشد (نسخه فعلی: ' . PHP_VERSION . ').');
        }

        $clinicName = trim((string)($data['clinic_name'] ?? '')) ?: 'کلینیک دامپزشکی';
        $adminName = trim((string)($data['admin_name'] ?? ''));
        $adminMobile = self::normalizeMobile((string)($data['admin_mobile'] ?? ''));
        $adminPass = (string)($data['admin_password'] ?? '');

        $errors = [];
        if ($adminName === '') $errors[] = 'نام مدیر کلینیک را وارد کنید.';
        if (!preg_match('/^09\d{9}$/', $adminMobile)) $errors[] = 'شماره موبایل مدیر معتبر نیست (مثال: 09123456789).';
        if (strlen($adminPass) < self::MIN_PASSWORD_LENGTH) {
            $errors[] = 'رمز مدیر باید دست‌کم ' . self::MIN_PASSWORD_LENGTH . ' کاراکتر باشد.';
        }
        if (isset($data['admin_password_confirm']) && $data['admin_password_confirm'] !== $adminPass) {
            $errors[] = 'تکرار رمز مدیر با رمز واردشده یکسان نیست.';
        }
        if ($errors) throw new DomainException(implode(' ', $errors));

        $dbCfg = self::dbConfigFromInput($data, $basePath);
        $dbErrors = self::validateDbConfig($dbCfg);
        if ($dbErrors) throw new DomainException(implode(' ', $dbErrors));

        try {
            $pdo = self::connect($dbCfg);
        } catch (\Throwable $e) {
            throw new DomainException(self::friendlyDbError($e), 0, $e);
        }

        $existing = self::countTables($pdo, (string)$dbCfg['driver']);
        if ($existing > 0) {
            throw new DomainException(
                'دیتابیس انتخاب‌شده از قبل ' . $existing . ' جدول دارد. برای نصب، یک دیتابیس خالی بسازید (یا اگر نصب قبلی ناتمام مانده، جداول ناقص را پاک کنید).'
            );
        }

        // 1) Schema
        $schemaFile = $basePath . '/database/' . ($dbCfg['driver'] === 'mysql' ? 'schema.mysql.sql' : 'schema.sqlite.sql');
        if (!is_file($schemaFile)) {
            throw new \RuntimeException('فایل اسکیما پیدا نشد: ' . $schemaFile);
        }
        $statements = self::splitSql((string)file_get_contents($schemaFile));
        if (!$statements) {
            throw new \RuntimeException('فایل اسکیما خالی است: ' . $schemaFile);
        }
        $applied = 0;
        foreach ($statements as $stmt) {
            $pdo->exec($stmt);
            $applied++;
        }

        $cronToken = bin2hex(random_bytes(16));

        // 2) Admin + settings + audit (transactional)
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('admin', ?, ?, ?)");
            $stmt->execute([$adminName, $adminMobile, password_hash($adminPass, PASSWORD_DEFAULT)]);

            $seed = Settings::defaults();
            $seed['clinic_name'] = $clinicName;
            $seed['cron_token'] = $cronToken;
            $ins = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
            foreach ($seed as $k => $v) {
                if ($v === '' || $v === null) continue;
                $ins->execute([(string)$k, (string)$v]);
            }

            try {
                $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity, meta, ip) VALUES (NULL, 'system.install', 'system', ?, ?)")
                    ->execute([
                        json_encode(['driver' => $dbCfg['driver'], 'source' => $source], JSON_UNESCAPED_UNICODE),
                        $_SERVER['REMOTE_ADDR'] ?? null,
                    ]);
            } catch (\Throwable $e) {
                // audit is best effort
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw new \RuntimeException('نصب داده‌های اولیه ناموفق بود: ' . $e->getMessage(), 0, $e);
        }

        // 3) Runtime directories
        foreach (['storage', 'storage/sessions', 'storage/backups', 'uploads/animals'] as $rel) {
            $dir = $basePath . '/' . $rel;
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('ساخت پوشه ممکن نشد: ' . $dir);
            }
        }

        // 4) app/config.local.php
        $configFile = self::path($basePath, self::CONFIG_FILE);
        if (!is_dir(dirname($configFile))) {
            throw new \RuntimeException('پوشه app پیدا نشد: ' . dirname($configFile));
        }
        $config = ['db' => $dbCfg, 'cron_token' => $cronToken];
        $php = "<?php\n// Generated by installer — do not share. Regenerate by reinstalling.\nreturn " . var_export($config, true) . ";\n";
        if (@file_put_contents($configFile, $php) === false) {
            throw new \RuntimeException('نوشتن فایل کانفیگ ممکن نشد؛ مجوز پوشه app را بررسی کنید.');
        }
        @chmod($configFile, 0640);

        // 5) install.lock
        $lockFile = self::path($basePath, self::LOCK_FILE);
        $lockContent = 'installed at ' . date('c') . " (driver: {$dbCfg['driver']}, source: {$source})\n";
        if (@file_put_contents($lockFile, $lockContent) === false) {
            @unlink($configFile);
            throw new \RuntimeException('نوشتن فایل قفل ممکن نشد؛ مجوز پوشه اصلی را بررسی کنید.');
        }

        return [
            'driver' => (string)$dbCfg['driver'],
            'database' => $dbCfg['driver'] === 'mysql'
                ? (($dbCfg['name'] ?? '') . '@' . ($dbCfg['host'] ?? 'localhost') . ':' . ($dbCfg['port'] ?? 3306))
                : (string)($dbCfg['path'] ?? ''),
            'clinic_name' => $clinicName,
            'admin_name' => $adminName,
            'admin_mobile' => $adminMobile,
            'cron_token' => $cronToken,
            'config_file' => self::CONFIG_FILE,
            'lock_file' => self::LOCK_FILE,
            'statements' => $applied,
            'installed_at' => date('c'),
        ];
    }
}