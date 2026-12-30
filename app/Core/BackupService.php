<?php
namespace App\Core;

/**
 * PHP-only backup (no mysqldump on shared hosting):
 * stream tables into a .sql dump, gzip it under storage/backups/,
 * optionally deliver to Telegram/Bale via Bot API, log every destination.
 * Sender is injectable for tests.
 */
class BackupService
{
    /** @var null|callable(string $url, array $fields, string $field, string $path, string $name): array */
    public static $documentSender = null;

    /** @var null|callable(string $url, array $fields): array */
    public static $formSender = null;

    public static function backupDir(): string
    {
        $dir = BASE_PATH . '/storage/backups';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        return $dir;
    }

    public static function tables(): array
    {
        $pdo = Database::pdo();
        if (Database::driver() === 'mysql') {
            $rows = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
            return array_values($rows);
        }
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** Full logical SQL dump (INSERT statements) of every table. */
    public static function dumpSql(): string
    {
        $pdo = Database::pdo();
        $out = "-- Vet Clinic CRM backup " . date('Y-m-d H:i:s') . "\n";
        $out .= "PRAGMA foreign_keys = OFF;\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach (self::tables() as $table) {
            $out .= "\n-- Table: {$table}\n";
            try {
                $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '', (string)$table) . '`')->fetchAll();
            } catch (\Throwable $e) {
                continue;
            }
            if (!$rows) continue;
            foreach ($rows as $row) {
                $cols = array_keys($row);
                $vals = [];
                foreach ($row as $v) {
                    $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
                }
                $out .= 'INSERT INTO `' . $table . '` (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', $vals) . ");\n";
            }
        }
        return $out;
    }

    /**
     * Create a local backup file and (when configured) send copies.
     * @return array{file:string,size:int,results:array<int,array{destination:string,status:string,message:string}>}
     */
    public static function runBackup(): array
    {
        $dir = self::backupDir();
        $filename = 'backup-' . date('Ymd-His') . '.sql.gz';
        $path = $dir . '/' . $filename;
        $sql = self::dumpSql();
        $gz = function_exists('gzencode') ? gzencode($sql, 6) : $sql;
        if ($gz === false || file_put_contents($path, $gz) === false) {
            self::log($filename, null, 'local', 'failed', 'ساخت فایل بکاپ ناموفق بود.');
            throw new \RuntimeException('ساخت فایل بکاپ ناموفق بود.');
        }
        @chmod($path, 0640);
        $size = (int)filesize($path);
        self::log($filename, $size, 'local', 'success', 'بکاپ محلی ساخته شد.');
        self::prune();

        $results = [['destination' => 'local', 'status' => 'success', 'message' => 'بکاپ محلی ساخته شد.']];
        $caption = 'بکاپ خودکار کلینیک — ' . date('Y-m-d H:i');

        if (Settings::getBool('backup_telegram_enabled')) {
            $results[] = self::sendDocument('telegram', $path, $filename, $caption);
        }
        if (Settings::getBool('backup_bale_enabled')) {
            $results[] = self::sendDocument('bale', $path, $filename, $caption);
        }
        Audit::log('backup.run', 'backup', null, ['file' => $filename, 'size' => $size]);
        return ['file' => $filename, 'size' => $size, 'results' => $results];
    }

    public static function sendDocument(string $channel, string $path, string $filename, string $caption): array
    {
        $tokenKey = $channel === 'bale' ? 'backup_bale_bot_token' : 'backup_telegram_bot_token';
        $chatKey = $channel === 'bale' ? 'backup_bale_chat_id' : 'backup_telegram_chat_id';
        $token = trim((string)Settings::get($tokenKey, ''));
        $chatId = trim((string)Settings::get($chatKey, ''));
        $dest = $channel === 'bale' ? 'bale' : 'telegram';
        if ($token === '' || $chatId === '') {
            $msg = 'توکن یا Chat ID مقصد تنظیم نشده است.';
            self::log($filename, is_file($path) ? (int)filesize($path) : null, $dest, 'failed', $msg);
            return ['destination' => $dest, 'status' => 'failed', 'message' => $msg];
        }
        $url = $channel === 'bale'
            ? 'https://tapi.bale.ai/bot' . $token . '/sendDocument'
            : 'https://api.telegram.org/bot' . $token . '/sendDocument';
        try {
            $sender = self::$documentSender ?? static function (string $u, array $fields, string $field, string $p, string $n): array {
                return HttpClient::postMultipart($u, $fields, $field, $p, $n);
            };
            [$status, $body] = $sender($url, ['chat_id' => $chatId, 'caption' => $caption], 'document', $path, $filename);
            $ok = $status >= 200 && $status < 300;
            $msg = $ok ? 'ارسال شد.' : ('پاسخ سرور: HTTP ' . $status . ' ' . mb_substr(trim($body), 0, 120));
            self::log($filename, (int)filesize($path), $dest, $ok ? 'success' : 'failed', $msg);
            return ['destination' => $dest, 'status' => $ok ? 'success' : 'failed', 'message' => $msg];
        } catch (\Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 200);
            self::log($filename, is_file($path) ? (int)filesize($path) : null, $dest, 'failed', $msg);
            return ['destination' => $dest, 'status' => 'failed', 'message' => $msg];
        }
    }

    public static function sendMessage(string $channel, string $text): bool
    {
        $tokenKey = $channel === 'bale' ? 'reminder_bale_bot_token' : 'reminder_telegram_bot_token';
        // Reminder channels reuse backup tokens when reminder-specific ones are empty.
        $token = trim((string)Settings::get($tokenKey, ''));
        $chatKey = $channel === 'bale' ? 'reminder_bale_chat_id' : 'reminder_telegram_chat_id';
        $chatId = trim((string)Settings::get($chatKey, ''));
        if ($token === '') $token = trim((string)Settings::get($channel === 'bale' ? 'backup_bale_bot_token' : 'backup_telegram_bot_token', ''));
        if ($chatId === '') $chatId = trim((string)Settings::get($channel === 'bale' ? 'backup_bale_chat_id' : 'backup_telegram_chat_id', ''));
        if ($token === '' || $chatId === '') return false;
        $url = $channel === 'bale'
            ? 'https://tapi.bale.ai/bot' . $token . '/sendMessage'
            : 'https://api.telegram.org/bot' . $token . '/sendMessage';
        try {
            $sender = self::$formSender ?? static function (string $u, array $fields): array {
                return HttpClient::postForm($u, $fields);
            };
            [$status] = $sender($url, ['chat_id' => $chatId, 'text' => $text]);
            return $status >= 200 && $status < 300;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function prune(): void
    {
        $keep = max(1, Settings::getInt('backup_keep_local_count', 7));
        $files = glob(self::backupDir() . '/backup-*.sql.gz') ?: [];
        sort($files);
        $extra = count($files) - $keep;
        for ($i = 0; $i < $extra; $i++) @unlink($files[$i]);
    }

    public static function listFiles(): array
    {
        $files = glob(self::backupDir() . '/backup-*.sql.gz') ?: [];
        sort($files);
        return array_map(static function ($f) {
            return ['name' => basename($f), 'size' => (int)filesize($f), 'modified' => date('Y-m-d H:i', (int)filemtime($f))];
        }, array_reverse($files));
    }

    public static function listLogs(int $limit = 30): array
    {
        try {
            $stmt = Database::pdo()->prepare('SELECT * FROM backup_logs ORDER BY id DESC LIMIT ?');
            $stmt->bindValue(1, $limit, \PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function log(?string $filename, ?int $size, string $destination, string $status, string $message): void
    {
        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO backup_logs (filename, size_bytes, destination, status, message) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$filename, $size, $destination, $status, mb_substr($message, 0, 480)]);
        } catch (\Throwable $e) { /* logging must not break backup */ }
    }
}
