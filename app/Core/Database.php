<?php
namespace App\Core;

/**
 * Single PDO connection holder. Production: MySQL; dev/tests: SQLite.
 * All queries in the app go through prepared statements on this connection.
 */
class Database
{
    private static ?\PDO $pdo = null;
    private static array $cfg = [];

    public static function init(array $cfg): void
    {
        self::$cfg = $cfg;
        self::$pdo = self::connect($cfg);
    }

    /** Inject an existing PDO (used by tests with an in-memory SQLite database). */
    public static function setPdo(\PDO $pdo): void
    {
        self::$pdo = $pdo;
        self::$cfg = ['driver' => $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)];
    }

    public static function pdo(): \PDO
    {
        if (self::$pdo === null) {
            $cfg = function_exists('app_config') ? app_config()['db'] ?? [] : [];
            self::$cfg = $cfg;
            self::$pdo = self::connect($cfg);
        }
        return self::$pdo;
    }

    public static function config(): array
    {
        return self::$cfg;
    }

    public static function driver(): string
    {
        return (string)(self::$cfg['driver'] ?? self::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME));
    }

    private static function connect(array $cfg): \PDO
    {
        $driver = $cfg['driver'] ?? 'sqlite';
        try {
            if ($driver === 'mysql') {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $cfg['host'] ?? 'localhost',
                    (int)($cfg['port'] ?? 3306),
                    $cfg['name'] ?? '',
                    $cfg['charset'] ?? 'utf8mb4'
                );
                $pdo = new \PDO($dsn, $cfg['user'] ?? '', $cfg['pass'] ?? '');
            } else {
                $path = $cfg['path'] ?? ':memory:';
                if ($path !== ':memory:') {
                    $dir = dirname($path);
                    if (!is_dir($dir)) @mkdir($dir, 0775, true);
                }
                $pdo = new \PDO('sqlite:' . $path);
                $pdo->exec('PRAGMA foreign_keys = ON');
            }
        } catch (\PDOException $ex) {
            throw new \RuntimeException('خطا در اتصال به پایگاه داده. لطفاً تنظیمات اتصال را بررسی کنید.', 0, $ex);
        }
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        if ($driver === 'mysql') {
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        }
        return $pdo;
    }

    /** Run $fn inside a transaction; roll back and rethrow on any error. */
    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn($pdo);
        }
        $pdo->beginTransaction();
        try {
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
