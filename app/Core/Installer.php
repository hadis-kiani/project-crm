<?php
namespace App\Core;

/**
 * Shared installation logic used by:
 *  - the web wizard  (install.php)
 *  - the CLI wizard  (install-cli.php)
 *  - the automated tests (tests/installer.php)
 *
 * Zero external dependencies: it opens its own PDO connection, creates the
 * schema, the clinic admin, the seeded settings, the config file and the
 * install lock. It never touches the static Database connection, so it is
 * safe to call before (or without) an installed configuration.
 */
class Installer
{
    public const MIN_PHP_VERSION = '8.1.0';

    /** @return array<int, array{0:string,1:string,2:bool}> */
    public static function requirements(): array
    {
        $hasPdo = class_exists('PDO', false);
        $drivers = $hasPdo ? \PDO::getAvailableDrivers() : [];
        return [
            ['php', 'نسخه PHP حداقل ' . self::MIN_PHP_VERSION, version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '>=')],
            ['pdo', 'افزونه PDO', $hasPdo],
            ['pdo_mysql', 'افزونه pdo_mysql (دیتابیس تولید)', in_array('mysql', $drivers, true)],
            ['pdo_sqlite', 'افزونه pdo_sqlite (توسعه/دمو)', in_array('sqlite', $drivers, true)],
            ['mbstring', 'افزونه mbstring', extension_loaded('mbstring')],
            ['gd', 'افزونه gd (تغییر اندازه عکس)', extension_loaded('gd')],
            ['zip', 'افزونه zip (فشرده‌سازی بکاپ)', extension_loaded('zip')],
            ['curl', 'افزونه curl (تلگرام/بله)', extension_loaded('curl')],
            ['fileinfo', 'افزونه fileinfo', extension_loaded('fileinfo')],
        ];
    }

    /**
     * Full environment report: extensions + writable folders.
     * @return array<string, array{label:string, ok:bool}>
     */
    public static function checkEnvironment(string $root): array
    {
        $checks = [];
        foreach (self::requirements() as [$key, $label, $ok]) {
            $checks[$key] = ['label' => $label, 'ok' => (bool)$ok];
        }
        foreach (['storage', 'storage/backups', 'uploads/animals', 'app'] as $rel) {
            $path = $root . '/' . $rel;
            $checks['writable:' . $rel] = [
                'label' => 'قابل نوشتن: ' . $rel,
                'ok' => is_dir($path) && is_writable($path),
            ];
        }
        return $checks;
    }

    /** Only the hard blockers (PHP, PDO, at least one DB driver, writable app/storage). */
    public static function environmentBlockers(string $root): array
    {
        $blockers = [];
        $checks = self::checkEnvironment($root);
        foreach (['php', 'pdo', 'writable:app', 'writable:storage'] as $key) {
            if (isset($checks[$key]) && !$checks[$key]['ok']) $blockers[] = $checks[$key]['label'];
        }
        $hasSqlite = $checks['pdo_sqlite']['ok'] ?? false;
        $hasMysql = $checks['pdo_mysql']['ok'] ?? false;
        if (!$hasSqlite && !$hasMysql) $blockers[] = 'حداقل یکی از افزونه‌های pdo_mysql یا pdo_sqlite باید فعال باشد.';
        return $blockers;
    }

    /**
     * Open a connection using a db config array (driver + fields).
     * @param array $dbCfg
     * @throws \RuntimeException on failure (Persian message)
     */
    public static function testConnection(array $dbCfg): void
    {
        try {
            if (($dbCfg['driver'] ?? '') === 'mysql') {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s',
                    $dbCfg['host'] ?? 'localhost',
                    (int)($dbCfg['port'] ?? 3306),
                    $dbCfg['name'] ?? ''
                );
                $pdo = new \PDO($dsn, $dbCfg['user'] ?? '', $dbCfg['pass'] ?? '');
            } else {
                $path = (string)($dbCfg['path'] ?? '');
                if ($path === '' || $path === ':memory:') {
                    $pdo = new \PDO('sqlite::memory:');
                } else {
                    $dir = dirname($path);
                    if (!is_dir($dir)) @mkdir($dir, 0775, true);
                    $pdo = new \PDO('sqlite:' . $path);
                }
            }
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        } catch (\Throwable $e) {
            throw new \RuntimeException('اتصال به دیتابیس برقرار نشد: ' . $e->getMessage());
        }
    }

    /**
     * Run the full installation.
     *
     * @param array $input driver, db_host, db_port, db_name, db_user, db_pass,
     *                    sqlite_path, clinic_name, admin_name, admin_mobile, admin_password
     * @param string|null $root installation root (defaults to BASE_PATH)
     * @return array{driver:string, config_path:string, lock_path:string, cron_token:string, admin_id:int}
     * @throws \RuntimeException on any failure (Persian message, safe to show to the user)
     */
    public static function install(array $input, ?string $root = null): array
    {
        $root = ($root === null || $root === '') ? BASE_PATH : rtrim($root, '/');
        $driver = ($input['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';

        $clinicName = trim((string)($input['clinic_name'] ?? '')) ?: 'کلینیک دامپزشکی';
        $adminName = trim((string)($input['admin_name'] ?? ''));
        $adminMobile = self::normalizeMobile((string)($input['admin_mobile'] ?? ''));
        $adminPass = (string)($input['admin_password'] ?? '');

        if ($adminName === '') {
            throw new \RuntimeException('نام مدیر کلینیک را وارد کنید.');
        }
        if (!preg_match('/^09\d{9}$/', $adminMobile)) {
            throw new \RuntimeException('شماره موبایل مدیر معتبر نیست (مثال: 09123456789).');
        }
        if (strlen($adminPass) < 8) {
            throw new \RuntimeException('رمز مدیر باید دست‌کم ۸ کاراکتر باشد.');
        }

        $dbCfg = ['driver' => $driver];
        if ($driver === 'mysql') {
            $dbCfg += [
                'host' => trim((string)($input['db_host'] ?? 'localhost')) ?: 'localhost',
                'port' => (int)($input['db_port'] ?? 3306),
                'name' => trim((string)($input['db_name'] ?? '')),
                'user' => trim((string)($input['db_user'] ?? '')),
                'pass' => (string)($input['db_pass'] ?? ''),
                'charset' => 'utf8mb4',
            ];
            if ($dbCfg['name'] === '' || $dbCfg['user'] === '') {
                throw new \RuntimeException('نام دیتابیس و کاربر دیتابیس را در cPanel ساخته و وارد کنید.');
            }
        } else {
            $dbCfg['path'] = (string)($input['sqlite_path'] ?? ($root . '/storage/database.sqlite'));
        }

        $schemaFile = $root . '/database/' . ($driver === 'mysql' ? 'schema.mysql.sql' : 'schema.sqlite.sql');
        if (!is_file($schemaFile)) {
            throw new \RuntimeException('فایل اسکیمای دیتابیس یافت نشد؛ فایل‌های پروژه به‌طور کامل آپلود نشده‌اند.');
        }

        foreach ([$root . '/app', $root . '/storage'] as $dir) {
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            if (!is_dir($dir) || !is_writable($dir)) {
                throw new \RuntimeException('پوشه «' . basename($dir) . '» قابل نوشتن نیست؛ مجوز پوشه را بررسی کنید.');
            }
        }

        self::testConnection($dbCfg);

        // Re-connect (testConnection is side-effect free for MySQL; for SQLite it may
        // create an empty file, which is fine) and refuse to overwrite a used database.
        $pdo = self::connect($dbCfg);
        if (!self::databaseIsEmpty($pdo, $driver, $dbCfg)) {
            throw new \RuntimeException('دیتابیس حاوی جدول است. برای نصب مجدد ابتدا دیتابیس را خالی کنید.');
        }

        $sql = (string)file_get_contents($schemaFile);
        try {
            foreach (self::splitSql($sql) as $stmt) {
                if ($stmt !== '') $pdo->exec($stmt);
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('اجرای اسکیما ممکن نشد (دیتابیس را خالی کنید و دوباره تلاش کنید): ' . $e->getMessage());
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('admin', ?, ?, ?)");
            $stmt->execute([$adminName, $adminMobile, password_hash($adminPass, PASSWORD_DEFAULT)]);
            $adminId = (int)$pdo->lastInsertId();
        } catch (\Throwable $e) {
            throw new \RuntimeException('ساخت حساب مدیر ممکن نشد: ' . $e->getMessage());
        }

        $cronToken = bin2hex(random_bytes(16));
        $defaults = Settings::defaults();
        $defaults['clinic_name'] = $clinicName;
        $defaults['cron_token'] = $cronToken;
        try {
            $ins = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
            foreach ($defaults as $k => $v) {
                $ins->execute([(string)$k, (string)$v]);
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('ثبت تنظیمات اولیه ممکن نشد: ' . $e->getMessage());
        }

        $configFile = $root . '/app/config.local.php';
        $php = "<?php\n"
            . "// Generated by the installer — do not share. Regenerate by reinstalling.\n"
            . "return " . var_export(['db' => $dbCfg, 'cron_token' => $cronToken], true) . ";\n";
        if (!is_dir(dirname($configFile))) @mkdir(dirname($configFile), 0775, true);
        if (file_put_contents($configFile, $php) === false) {
            throw new \RuntimeException('نوشتن فایل کانفیگ ممکن نشد؛ مجوز پوشه app را بررسی کنید.');
        }
        @chmod($configFile, 0640);

        foreach ([$root . '/uploads/animals', $root . '/storage/backups', $root . '/storage/sessions'] as $d) {
            if (!is_dir($d)) @mkdir($d, 0775, true);
        }

        $lockFile = $root . '/install.lock';
        if (file_put_contents($lockFile, 'installed at ' . date('c') . "\n") === false) {
            throw new \RuntimeException('نوشتن install.lock ممکن نشد؛ مجوز پوشه پروژه را بررسی کنید.');
        }

        try {
            $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity, meta, ip) VALUES (?, 'system.install', 'system', ?, ?)")
                ->execute([$adminId, json_encode(['driver' => $driver], JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (\Throwable $e) {
            // Audit must never break the installation.
        }

        return [
            'driver' => $driver,
            'config_path' => $configFile,
            'lock_path' => $lockFile,
            'cron_token' => $cronToken,
            'admin_id' => $adminId,
        ];
    }

    /** @param array $dbCfg */
    private static function connect(array $dbCfg): \PDO
    {
        if (($dbCfg['driver'] ?? '') === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $dbCfg['host'] ?? 'localhost',
                (int)($dbCfg['port'] ?? 3306),
                $dbCfg['name'] ?? '',
                $dbCfg['charset'] ?? 'utf8mb4'
            );
            $pdo = new \PDO($dsn, $dbCfg['user'] ?? '', $dbCfg['pass'] ?? '');
        } else {
            $path = (string)($dbCfg['path'] ?? ':memory:');
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if (!is_dir($dir)) @mkdir($dir, 0775, true);
            }
            $pdo = new \PDO('sqlite:' . $path);
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        return $pdo;
    }

    private static function databaseIsEmpty(\PDO $pdo, string $driver, array $dbCfg): bool
    {
        try {
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?'
                );
                $stmt->execute([$dbCfg['name'] ?? '']);
                return (int)$stmt->fetchColumn() === 0;
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='users'");
            $stmt->execute();
            return (int)$stmt->fetchColumn() === 0;
        } catch (\Throwable $e) {
            return true; // Let the schema execution surface the real error.
        }
    }

    /** Split the bundled schema into statements (no semicolons inside string literals). */
    public static function splitSql(string $sql): array
    {
        $sql = str_replace(["\r\n", "\r"], "\n", $sql);
        $parts = array_map('trim', explode(";\n", $sql));
        return array_values(array_filter($parts, static fn($s) => $s !== ''));
    }

    private static function normalizeMobile(string $m): string
    {
        if (function_exists('normalize_mobile')) return normalize_mobile($m);
        $d = strtr($m, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
        $d = preg_replace('/[^0-9]/', '', $d) ?? '';
        if (strpos($d, '0098') === 0) $d = '0' . substr($d, 4);
        elseif (strpos($d, '98') === 0 && strlen($d) === 12) $d = '0' . substr($d, 2);
        return $d;
    }
}
