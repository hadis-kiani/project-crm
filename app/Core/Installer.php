<?php
namespace App\Core;

/**
 * Shared installation logic behind the web wizard (install.php).
 *
 * Deliberately framework-free (no bootstrap, no autoload) so the installer can
 * run on a fresh upload before app/config.local.php exists; install.php simply
 * requires this file. Everything here is plain static methods so every wizard
 * step is unit-testable from tests/run.php (SQLite temp dirs).
 */
class Installer
{
    public const MIN_PHP = '8.1.0';

    /** Lock file created after a successful install (blocks re-running the wizard). */
    public static function lockFile(string $root): string
    {
        return rtrim($root, '/\\') . '/install.lock';
    }

    public static function configFile(string $root): string
    {
        return rtrim($root, '/\\') . '/app/config.local.php';
    }

    public static function isLocked(string $root): bool
    {
        return is_file(self::lockFile($root));
    }

    /**
     * Wizard step 1: server requirements.
     * Each row: ['key','label','ok' (bool),'required' (bool),'detail' (string)].
     *
     * @return array<int, array{key:string,label:string,ok:bool,required:bool,detail:string}>
     */
    public static function requirements(string $root): array
    {
        $root = rtrim($root, '/\\');
        $drivers = class_exists('PDO', false) ? \PDO::getAvailableDrivers() : [];
        $hasMysql = in_array('mysql', $drivers, true);
        $hasSqlite = in_array('sqlite', $drivers, true);

        $rows = [];
        $rows[] = self::req('php', 'نسخه PHP 8.1 یا بالاتر', version_compare(PHP_VERSION, self::MIN_PHP, '>='), true, 'PHP ' . PHP_VERSION);
        $rows[] = self::req('pdo', 'افزونه PDO', extension_loaded('pdo'), true, extension_loaded('pdo') ? '' : 'افزونه PDO روی این هاست فعال نیست.');
        $rows[] = self::req(
            'db_driver',
            'درایور دیتابیس (pdo_mysql یا pdo_sqlite)',
            $hasMysql || $hasSqlite,
            true,
            ($hasMysql || $hasSqlite) ? 'در دسترس: ' . implode('، ', array_values(array_intersect(['mysql', 'sqlite'], $drivers))) : 'هیچ درایور PDO دیتابیس فعال نیست.'
        );
        $rows[] = self::req('pdo_mysql', 'pdo_mysql — دیتابیس MySQL (تولید)', $hasMysql, false, $hasMysql ? '' : 'برای هاست cPanel لازم است؛ از Select PHP Version فعال کنید.');
        $rows[] = self::req('pdo_sqlite', 'pdo_sqlite — دیتابیس SQLite (توسعه/دمو)', $hasSqlite, false, $hasSqlite ? '' : 'فقط برای نصب آزمایشی بدون MySQL.');
        $rows[] = self::req('session', 'پشتیبانی Session (برای ویزارد)', function_exists('session_start'), true, function_exists('session_start') ? '' : 'Session روی این هاست غیرفعال است.');
        $rows[] = self::req('mbstring', 'mbstring (متن فارسی)', extension_loaded('mbstring'), false, extension_loaded('mbstring') ? '' : 'در صورت نبود، polyfill داخلی سامانه فعال می‌شود.');
        $rows[] = self::req('gd', 'gd (تغییر سایز عکس حیوان)', extension_loaded('gd'), false, extension_loaded('gd') ? '' : 'آپلود عکس کار می‌کند ولی بدون تغییر سایز.');
        $rows[] = self::req('curl', 'curl (ارسال بکاپ/یادآور به تلگرام و بله)', extension_loaded('curl'), false, extension_loaded('curl') ? '' : 'در صورت نبود، ارسال با stream انجام می‌شود.');
        $rows[] = self::req('fileinfo', 'fileinfo', extension_loaded('fileinfo'), false, '');
        $rows[] = self::req('zip', 'zip (فشرده‌سازی بکاپ)', class_exists('ZipArchive'), false, '');

        $schemaOk = is_file($root . '/database/schema.mysql.sql')
            && is_readable($root . '/database/schema.mysql.sql')
            && is_file($root . '/database/schema.sqlite.sql')
            && is_readable($root . '/database/schema.sqlite.sql');
        $rows[] = self::req('schema', 'فایل‌های اسکیمای دیتابیس (database/schema.*.sql)', $schemaOk, true, $schemaOk ? '' : 'فایل‌های database/schema.mysql.sql و schema.sqlite.sql باید موجود باشند.');

        $appWritable = is_dir($root . '/app') && is_writable($root . '/app');
        $rows[] = self::req('app_writable', 'قابل نوشتن بودن پوشه app (نوشتن config.local.php)', $appWritable, true, $appWritable ? '' : 'مجوز پوشه app را 755 یا 775 کنید.');

        $rootWritable = is_dir($root) && is_writable($root);
        $rows[] = self::req('root_writable', 'قابل نوشتن بودن ریشه پروژه (ساخت install.lock)', $rootWritable, true, $rootWritable ? '' : 'مجوز پوشه public_html را 755 کنید.');

        $storageOk = self::pathWritable($root . '/storage');
        $rows[] = self::req('storage_writable', 'قابل نوشتن بودن پوشه storage (دیتابیس/بکاپ/سشن)', $storageOk, true, $storageOk ? '' : 'پوشه storage را بسازید یا مجوز آن را 755/775 کنید.');

        $uploadsOk = self::pathWritable($root . '/uploads');
        $rows[] = self::req('uploads_writable', 'قابل نوشتن بودن پوشه uploads (عکس حیوانات)', $uploadsOk, true, $uploadsOk ? '' : 'پوشه uploads و uploads/animals را بسازید یا مجوز 755/775 بدهید.');

        return $rows;
    }

    /**
     * @param array<int, array{key:string,label:string,ok:bool,required:bool,detail:string}> $requirements
     * @return array<int, array{key:string,label:string,ok:bool,required:bool,detail:string}>
     */
    public static function blockingRequirements(array $requirements): array
    {
        return array_values(array_filter($requirements, static fn(array $r): bool => !empty($r['required']) && empty($r['ok'])));
    }

    /**
     * @return array{key:string,label:string,ok:bool,required:bool,detail:string}
     */
    private static function req(string $key, string $label, bool $ok, bool $required, string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'ok' => $ok, 'required' => $required, 'detail' => $ok ? '' : $detail];
    }

    /** True when $path is writable, or does not exist yet but its nearest existing parent is writable. */
    private static function pathWritable(string $path): bool
    {
        if (is_dir($path) || is_file($path)) return is_writable($path);
        $parent = dirname($path);
        while ($parent !== '' && !is_dir($parent) && $parent !== dirname($parent)) {
            $parent = dirname($parent);
        }
        return is_dir($parent) && is_writable($parent);
    }

    /** Split a schema file into statements (bundled schemas have no semicolons inside strings). */
    public static function splitSql(string $sql): array
    {
        $sql = str_replace("\r\n", "\n", $sql);
        $parts = array_map('trim', explode(";\n", $sql));
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part, " \t\n\r;");
            if ($part !== '') $out[] = $part;
        }
        return $out;
    }

    /** True when the target database already has a `users` table (an earlier install). */
    public static function hasExistingSchema(\PDO $pdo, string $driver): bool
    {
        try {
            if ($driver === 'mysql') {
                // information_schema works with native prepared statements on MySQL 5.7+/8.0.
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
                $stmt->execute(['users']);
                return (int)$stmt->fetchColumn() > 0;
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
            $stmt->execute(['users']);
            return (int)$stmt->fetchColumn() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Normalize an Iranian mobile (Persian/Arabic digits, +98/0098 prefixes) to 09xxxxxxxxx. */
    public static function normalizeMobile(string $mobile): string
    {
        $map = [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ];
        $m = strtr($mobile, $map);
        $m = preg_replace('/[^0-9]/', '', $m) ?? '';
        if (strpos($m, '0098') === 0) {
            $m = '0' . substr($m, 4);
        } elseif (strpos($m, '98') === 0 && strlen($m) === 12) {
            $m = '0' . substr($m, 2);
        } elseif (strpos($m, '9') === 0 && strlen($m) === 10) {
            $m = '0' . $m;
        }
        return $m;
    }

    private static function strLength(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }

    /**
     * Wizard step 2: validate + normalize database input.
     * Accepts ['driver','host','port','name','user','pass'] (canonical keys).
     *
     * @return array<string, mixed> PDO-style config for app/config.local.php
     * @throws DomainException with a user-facing Persian message
     */
    public static function validateDatabase(array $input, string $root): array
    {
        $driver = (string)($input['driver'] ?? 'mysql');
        $drivers = class_exists('PDO', false) ? \PDO::getAvailableDrivers() : [];

        if ($driver === 'mysql') {
            if (!in_array('mysql', $drivers, true)) {
                throw new DomainException('افزونه pdo_mysql روی این هاست فعال نیست؛ آن را از Select PHP Version فعال کنید یا موقتاً SQLite را انتخاب کنید.');
            }
            $host = trim((string)($input['host'] ?? ''));
            if ($host === '') $host = 'localhost';
            $portRaw = trim((string)($input['port'] ?? ''));
            $port = $portRaw === '' ? 3306 : (int)$portRaw;
            if ($port < 1 || $port > 65535) {
                throw new DomainException('پورت دیتابیس معتبر نیست (بین ۱ تا ۶۵۵۳۵).');
            }
            $name = trim((string)($input['name'] ?? ''));
            $user = trim((string)($input['user'] ?? ''));
            if ($name === '' || $user === '') {
                throw new DomainException('نام دیتابیس و کاربر دیتابیس را در cPanel بسازید و وارد کنید.');
            }
            return [
                'driver' => 'mysql',
                'host' => $host,
                'port' => $port,
                'name' => $name,
                'user' => $user,
                'pass' => (string)($input['pass'] ?? ''),
                'charset' => 'utf8mb4',
            ];
        }

        if ($driver === 'sqlite') {
            if (!in_array('sqlite', $drivers, true)) {
                throw new DomainException('افزونه pdo_sqlite روی این هاست فعال نیست.');
            }
            return [
                'driver' => 'sqlite',
                'path' => rtrim($root, '/\\') . '/storage/database.sqlite',
            ];
        }

        throw new DomainException('نوع دیتابیس انتخاب‌شده معتبر نیست.');
    }

    /** PDO DSN for an installer database config. */
    public static function dsn(array $cfg): string
    {
        if (($cfg['driver'] ?? '') === 'mysql') {
            return sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                (string)($cfg['host'] ?? 'localhost'),
                (int)($cfg['port'] ?? 3306),
                (string)($cfg['name'] ?? ''),
                (string)($cfg['charset'] ?? 'utf8mb4')
            );
        }
        return 'sqlite:' . (string)($cfg['path'] ?? ':memory:');
    }

    /** Open the installer PDO connection (throws PDOException / RuntimeException). */
    public static function connect(array $cfg): \PDO
    {
        $driver = (string)($cfg['driver'] ?? '');
        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ];
        if ($driver === 'mysql') {
            $pdo = new \PDO(self::dsn($cfg), (string)($cfg['user'] ?? ''), (string)($cfg['pass'] ?? ''), $options);
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
            return $pdo;
        }
        if ($driver === 'sqlite') {
            $path = (string)($cfg['path'] ?? ':memory:');
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                    throw new \RuntimeException('ساخت پوشه storage برای دیتابیس ممکن نشد؛ مجوز پوشه را بررسی کنید.');
                }
            }
            $pdo = new \PDO('sqlite:' . $path, null, null, $options);
            $pdo->exec('PRAGMA foreign_keys = ON');
            return $pdo;
        }
        throw new \RuntimeException('نوع دیتابیس پشتیبانی نمی‌شود: ' . $driver);
    }

    /**
     * Wizard step 2 "تست اتصال": connect and run SELECT 1.
     * @throws DomainException with a user-facing Persian message
     */
    public static function testConnection(array $cfg): void
    {
        try {
            $pdo = self::connect($cfg);
            $pdo->query('SELECT 1')->fetchColumn();
        } catch (\PDOException $e) {
            throw new DomainException('اتصال به دیتابیس برقرار نشد: ' . $e->getMessage());
        } catch (\RuntimeException $e) {
            throw new DomainException($e->getMessage());
        }
    }

    /**
     * Wizard step 3: validate clinic + admin input.
     *
     * @return array{clinic_name:string,clinic_phone:string,admin_name:string,admin_mobile:string,admin_password:string}
     * @throws DomainException with a user-facing Persian message
     */
    public static function validateAdmin(array $input): array
    {
        $clinicName = trim((string)($input['clinic_name'] ?? ''));
        if ($clinicName === '') $clinicName = 'کلینیک دامپزشکی';
        $clinicPhone = trim((string)($input['clinic_phone'] ?? ''));
        $adminName = trim((string)($input['admin_name'] ?? ''));
        $adminMobile = self::normalizeMobile((string)($input['admin_mobile'] ?? ''));
        $password = (string)($input['admin_password'] ?? '');
        $confirm = (string)($input['admin_password_confirm'] ?? '');

        if ($adminName === '') {
            throw new DomainException('نام و نام خانوادگی مدیر کلینیک را وارد کنید.');
        }
        if (!preg_match('/^09\d{9}$/', $adminMobile)) {
            throw new DomainException('شماره موبایل مدیر معتبر نیست (مثال: 09123456789).');
        }
        if (self::strLength($password) < 8) {
            throw new DomainException('رمز عبور مدیر باید دست‌کم ۸ کاراکتر باشد.');
        }
        if (!hash_equals($password, $confirm)) {
            throw new DomainException('تکرار رمز عبور با رمز یکسان نیست.');
        }

        return [
            'clinic_name' => $clinicName,
            'clinic_phone' => $clinicPhone,
            'admin_name' => $adminName,
            'admin_mobile' => $adminMobile,
            'admin_password' => $password,
        ];
    }

    /**
     * Default settings map (single source of truth: app/Core/Settings.php),
     * loaded without the app autoloader so the wizard works pre-install.
     * Falls back to the essential defaults when Settings.php is unavailable.
     */
    public static function defaultSettings(string $root): array
    {
        $settingsFile = rtrim($root, '/\\') . '/app/Core/Settings.php';
        if (!class_exists(Settings::class, false) && is_file($settingsFile)) {
            require_once $settingsFile;
        }
        if (class_exists(Settings::class, false)) {
            $defaults = Settings::defaults();
            if ($defaults) return $defaults;
        }
        return [
            'clinic_name' => 'کلینیک دامپزشکی',
            'primary_color' => '#0f766e',
            'whitelabel_enabled' => '0',
            'max_unvisited_animals_per_customer' => '3',
            'allow_admin_override_cap' => '1',
            'default_visit_minutes' => '30',
            'buffer_after_appointment_minutes' => '10',
            'calendar_mode' => 'jalali',
            'timezone' => 'Asia/Tehran',
            'max_photo_mb' => '5',
            'backup_keep_local_count' => '7',
            'site_lock_enabled' => '0',
            'panel_path' => 'panel',
        ];
    }

    /** Root settings seeded on install (non-empty defaults + clinic identity + cron token). */
    public static function seedSettings(string $root, array $admin, string $cronToken): array
    {
        $seed = [];
        foreach (self::defaultSettings($root) as $key => $value) {
            if ($value !== '' && $value !== null) $seed[(string)$key] = (string)$value;
        }
        $seed['clinic_name'] = (string)($admin['clinic_name'] ?? 'کلینیک دامپزشکی');
        $phone = trim((string)($admin['clinic_phone'] ?? ''));
        if ($phone !== '') $seed['clinic_phone'] = $phone;
        $seed['cron_token'] = $cronToken;
        return $seed;
    }

    /** PHP source for app/config.local.php. */
    public static function configPhp(array $config): string
    {
        return "<?php\n// Generated by install.php — do not share. Reinstall to regenerate.\nreturn " . var_export($config, true) . ";\n";
    }

    /**
     * Wizard step 4: run the whole install on $root.
     * Creates schema, admin user, settings, config.local.php and install.lock.
     *
     * @param array<string, mixed> $dbCfg normalized config from validateDatabase()
     * @param array<string, string> $admin normalized data from validateAdmin()
     * @return array{cron_token:string,driver:string,admin_id:int,admin_mobile:string,clinic_name:string,installed_at:string}
     * @throws DomainException|\\RuntimeException
     */
    public static function install(string $root, array $dbCfg, array $admin): array
    {
        $root = rtrim($root, '/\\');
        if (self::isLocked($root)) {
            throw new DomainException('سامانه قبلاً نصب شده است. برای نصب مجدد ابتدا فایل install.lock را از File Manager حذف کنید.');
        }

        $adminName = trim((string)($admin['admin_name'] ?? ''));
        $adminMobile = self::normalizeMobile((string)($admin['admin_mobile'] ?? ''));
        $adminPass = (string)($admin['admin_password'] ?? '');
        $clinicName = trim((string)($admin['clinic_name'] ?? ''));
        if ($clinicName === '') $clinicName = 'کلینیک دامپزشکی';
        if ($adminName === '' || !preg_match('/^09\d{9}$/', $adminMobile) || self::strLength($adminPass) < 8) {
            throw new DomainException('اطلاعات حساب مدیر کامل یا معتبر نیست؛ مرحله «کلینیک و مدیر» را دوباره پر کنید.');
        }

        $driver = (string)($dbCfg['driver'] ?? '');
        if ($driver !== 'mysql' && $driver !== 'sqlite') {
            throw new DomainException('اطلاعات اتصال دیتابیس معتبر نیست؛ مرحله «دیتابیس» را دوباره انجام دهید.');
        }
        if ($driver === 'mysql' && (trim((string)($dbCfg['name'] ?? '')) === '' || trim((string)($dbCfg['user'] ?? '')) === '')) {
            throw new DomainException('نام دیتابیس و کاربر دیتابیس را وارد کنید.');
        }

        $pdo = null;
        try {
            $pdo = self::connect($dbCfg);
        } catch (\PDOException $e) {
            throw new DomainException('اتصال به دیتابیس برقرار نشد: ' . $e->getMessage());
        } catch (\RuntimeException $e) {
            throw new DomainException($e->getMessage());
        }

        // 0) Refuse to run on a database that already holds this app's tables.
        if (self::hasExistingSchema($pdo, $driver)) {
            throw new DomainException('جداول سامانه از قبل در این دیتابیس وجود دارند. برای نصب مجدد، دیتابیس را خالی کنید یا دیتابیس جدیدی بسازید.');
        }

        // 1) Schema
        $schemaFile = $root . '/database/schema.' . ($driver === 'mysql' ? 'mysql' : 'sqlite') . '.sql';
        if (!is_file($schemaFile) || !is_readable($schemaFile)) {
            throw new \RuntimeException('فایل اسکیمای دیتابیس یافت نشد: database/schema.' . $driver . '.sql');
        }
        try {
            $sql = (string)file_get_contents($schemaFile);
            foreach (self::splitSql($sql) as $statement) {
                $pdo->exec($statement);
            }
        } catch (\PDOException $e) {
            throw new DomainException('اجرای اسکیمای دیتابیس ناموفق بود. اگر قبلاً نصب کرده‌اید، ابتدا دیتابیس را خالی کنید. (' . $e->getMessage() . ')');
        }

        // 2) Admin user
        $insUser = $pdo->prepare("INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('admin', ?, ?, ?)");
        $insUser->execute([$adminName, $adminMobile, password_hash($adminPass, PASSWORD_DEFAULT)]);
        $adminId = (int)$pdo->lastInsertId();

        // 3) Settings + cron token
        $cronToken = bin2hex(random_bytes(16));
        $seed = self::seedSettings($root, ['clinic_name' => $clinicName, 'clinic_phone' => (string)($admin['clinic_phone'] ?? '')], $cronToken);
        $insSetting = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
        foreach ($seed as $key => $value) {
            $insSetting->execute([$key, $value]);
        }

        // 4) Writable runtime folders
        foreach ([$root . '/storage', $root . '/storage/backups', $root . '/storage/sessions', $root . '/uploads', $root . '/uploads/animals'] as $dir) {
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
        }

        // 5) Config file (protected by app/.htaccess + root .htaccess rewrite deny)
        $configFile = self::configFile($root);
        $configDir = dirname($configFile);
        if (!is_dir($configDir) || !is_writable($configDir)) {
            throw new \RuntimeException('پوشه app قابل نوشتن نیست؛ مجوز آن را 755 یا 775 کنید.');
        }
        $php = self::configPhp(['db' => $dbCfg, 'cron_token' => $cronToken]);
        $tmpFile = $configFile . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpFile, $php, LOCK_EX) === false) {
            throw new \RuntimeException('نوشتن فایل کانفیگ ممکن نشد؛ مجوز پوشه app را بررسی کنید.');
        }
        @chmod($tmpFile, 0640);
        if (!@rename($tmpFile, $configFile)) {
            @unlink($tmpFile);
            throw new \RuntimeException('نوشتن فایل کانفیگ ممکن نشد؛ مجوز پوشه app را بررسی کنید.');
        }
        @chmod($configFile, 0640);

        // 6) Audit log (best effort — never fails the install)
        try {
            $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity, meta, ip) VALUES (NULL, 'system.install', 'system', ?, ?)")
                ->execute([json_encode(['driver' => $driver, 'version' => 'wizard'], JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (\Throwable $e) {
            // ignore
        }

        // 7) Lock file (wizard is now disabled until an admin removes it)
        $lockFile = self::lockFile($root);
        $stamp = date('c');
        if (@file_put_contents($lockFile, 'installed at ' . $stamp . "\n") === false) {
            throw new \RuntimeException('نوشتن فایل install.lock ممکن نشد؛ مجوز پوشه ریشه پروژه را بررسی کنید.');
        }

        return [
            'cron_token' => $cronToken,
            'driver' => $driver,
            'admin_id' => $adminId,
            'admin_mobile' => $adminMobile,
            'clinic_name' => $clinicName,
            'db_name' => $driver === 'mysql' ? (string)($dbCfg['name'] ?? '') : null,
            'installed_at' => $stamp,
        ];
    }
}
