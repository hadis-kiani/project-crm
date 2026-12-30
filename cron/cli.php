<?php
/**
 * CLI cron entry (cPanel Cron Jobs, no SSH needed — پنل خودش اجرا می‌کند):
 *   php cron/cli.php backup|reminders|recheck
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\AnimalService;
use App\Core\BackupService;
use App\Core\Database;
use App\Core\ReminderService;
use App\Core\Settings;

if (!is_file(dirname(__DIR__) . '/app/config.local.php')) {
    fwrite(STDERR, "App is not installed (app/config.local.php missing).\n");
    exit(1);
}

Database::init(app_config()['db'] ?? []);
try { date_default_timezone_set(Settings::get('timezone', 'Asia/Tehran') ?: 'Asia/Tehran'); } catch (Throwable $e) {}

$task = $argv[1] ?? 'backup';
$lockFile = dirname(__DIR__) . '/storage/cron.lock';
$lock = @fopen($lockFile, 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Another cron run is in progress.\n");
    exit(75);
}

try {
    if ($task === 'backup') {
        $r = BackupService::runBackup();
        echo "backup ok: {$r['file']} ({$r['size']} bytes)\n";
        foreach ($r['results'] as $res) echo "- {$res['destination']}: {$res['status']} {$res['message']}\n";
    } elseif ($task === 'reminders') {
        $r = ReminderService::run();
        echo "reminders ok: created={$r['created']} sent={$r['sent']}\n";
    } elseif ($task === 'recheck') {
        $changed = AnimalService::recheckAllFlags();
        echo "visit-flag recheck ok: changed={$changed}\n";
    } else {
        fwrite(STDERR, "Unknown task: {$task}\n");
        exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
} finally {
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
}
