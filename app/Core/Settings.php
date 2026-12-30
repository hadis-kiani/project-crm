<?php
namespace App\Core;

/** Key-value settings table with defaults (docs/01-database.md). */
class Settings
{
    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'clinic_name' => 'کلینیک دامپزشکی',
            'clinic_phone' => '',
            'clinic_address' => '',
            'primary_color' => '#0f766e',
            'whitelabel_enabled' => '0',
            'max_unvisited_animals_per_customer' => '3',
            'allow_admin_override_cap' => '1',
            'default_visit_minutes' => '30',
            'buffer_after_appointment_minutes' => '10',
            'calendar_mode' => 'jalali', // jalali|gregorian|both
            'timezone' => 'Asia/Tehran',
            'max_photo_mb' => '5',
            'backup_keep_local_count' => '7',
            'backup_telegram_enabled' => '0',
            'backup_telegram_bot_token' => '',
            'backup_telegram_chat_id' => '',
            'backup_bale_enabled' => '0',
            'backup_bale_bot_token' => '',
            'backup_bale_chat_id' => '',
            'reminder_telegram_enabled' => '0',
            'reminder_telegram_bot_token' => '',
            'reminder_telegram_chat_id' => '',
            'site_lock_enabled' => '0',
            'panel_path' => 'panel',
            'cron_token' => '',
        ];
    }

    public static function clearCache(): void { self::$cache = null; }

    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;
        $map = self::defaults();
        try {
            $rows = Database::pdo()->query('SELECT `key`, `value` FROM settings')->fetchAll();
            foreach ($rows as $r) $map[(string)$r['key']] = $r['value'];
        } catch (\Throwable $e) {
            // Table may not exist yet (pre-install); fall back to defaults.
        }
        self::$cache = $map;
        return $map;
    }

    public static function get(string $key, $default = null)
    {
        $all = self::all();
        return $all[$key] ?? $default ?? (self::defaults()[$key] ?? null);
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $v = self::get($key, (string)$default);
        return $v === null || $v === '' ? $default : (int)$v;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $v = self::get($key, null);
        if ($v === null) return $default;
        return in_array((string)$v, ['1', 'true', 'yes', 'on'], true);
    }

    public static function set(string $key, ?string $value): void
    {
        $pdo = Database::pdo();
        $exists = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE `key` = ?');
        $exists->execute([$key]);
        if ((int)$exists->fetchColumn() > 0) {
            $stmt = $pdo->prepare('UPDATE settings SET `value` = ? WHERE `key` = ?');
            $stmt->execute([$value, $key]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
            $stmt->execute([$key, $value]);
        }
        self::clearCache();
    }

    public static function setMany(array $map): void
    {
        foreach ($map as $k => $v) self::set((string)$k, $v === null ? null : (string)$v);
    }

    public static function seedDefaults(): void
    {
        foreach (self::defaults() as $k => $v) {
            if ($v !== '') self::set($k, $v);
        }
    }
}
