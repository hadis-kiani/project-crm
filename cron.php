<?php
/**
 * Token-protected web cron endpoint (for hosts where the CLI php path is unknown).
 * Usage: cron.php?token=SECRET&task=backup|reminders|recheck
 * Preferred on cPanel: Cron Job calling cron/cli.php (see docs/04-cpanel-deployment.md).
 */
require __DIR__ . '/app/bootstrap.php';

use App\Core\AnimalService;
use App\Core\BackupService;
use App\Core\Database;
use App\Core\ReminderService;
use App\Core\Settings;

header('Content-Type: text/plain; charset=utf-8');

function cron_fail(string $msg, int $code = 403): void {
    http_response_code($code);
    echo $msg . "\n";
    exit;
}

if (!is_file(__DIR__ . '/app/config.local.php')) cron_fail('سامانه نصب نشده است.', 503);
try {
    Database::init(app_config()['db'] ?? []);
} catch (Throwable $e) {
    cron_fail('خطا در اتصال پایگاه داده.', 500);
}

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$expected = (string)(Settings::get('cron_token', '') ?: config_get('cron_token', ''));
if ($expected === '' || !hash_equals($expected, $token)) cron_fail('توکن نامعتبر است.', 403);

$task = (string)($_GET['task'] ?? $_POST['task'] ?? 'backup');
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
        cron_fail('وظیفه نامشخص است.', 400);
    }
} catch (Throwable $e) {
    cron_fail('خطا: ' . $e->getMessage(), 500);
}
