<?php
/**
 * Smoke check for an installed instance (used by CI after the installer wizard).
 * Verifies config, database connection, admin account, settings and schema.
 * Run from the project root: php tests/check-installed.php
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Core\Settings;

function fail(string $msg): void
{
    fwrite(STDERR, 'FAIL  ' . $msg . "\n");
    exit(1);
}

$root = dirname(__DIR__);

if (!is_file($root . '/install.lock')) fail('install.lock missing (installer did not finish)');
if (!is_file($root . '/app/config.local.php')) fail('app/config.local.php missing');

try {
    Database::init(app_config()['db'] ?? []);
} catch (Throwable $e) {
    fail('database connection: ' . $e->getMessage());
}

$pdo = Database::pdo();
$driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

$admins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
if ($admins < 1) fail('no admin user found');

$settings = (int)$pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
if ($settings < 20) fail("settings not seeded ({$settings} rows)");

$token = Settings::get('cron_token', '');
if ($token === '') fail('cron_token not set');

$expected = ['users', 'doctors', 'customers', 'animals', 'appointments', 'visits', 'settings', 'audit_logs'];
$missing = [];
foreach ($expected as $table) {
    if ($driver === 'sqlite') {
        $s = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name = ?");
    } else {
        $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    }
    $s->execute([$table]);
    if ((int)$s->fetchColumn() === 0) $missing[] = $table;
}
if ($missing) fail('missing tables: ' . implode(', ', $missing));

echo "OK  installed instance verified (driver={$driver}, admins={$admins}, settings={$settings})\n";
exit(0);
