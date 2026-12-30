<?php
/**
 * Installer tests — run the shared install routine (App\Core\Installer) against a
 * temporary SQLite root and verify config, lock, schema, admin and settings.
 * Run: php tests/installer.php
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Core\Installer;
use App\Core\Settings;

$pass = 0;
$fail = 0;
$failures = [];

function ok(bool $cond, string $name): void
{
    global $pass, $fail, $failures;
    if ($cond) { $pass++; echo "PASS  {$name}\n"; }
    else { $fail++; $failures[] = $name; echo "FAIL  {$name}\n"; }
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        $p = $dir . '/' . $f;
        if (is_dir($p)) rrmdir($p); else @unlink($p);
    }
    @rmdir($dir);
}

/** Create a minimal fake project root (app/ + database/) for the installer. */
function makeRoot(string $root): void
{
    mkdir($root . '/app', 0775, true);
    mkdir($root . '/database', 0775, true);
    copy(BASE_PATH . '/database/schema.sqlite.sql', $root . '/database/schema.sqlite.sql');
    copy(BASE_PATH . '/database/schema.mysql.sql', $root . '/database/schema.mysql.sql');
}

$root = sys_get_temp_dir() . '/crm-install-' . bin2hex(random_bytes(6));
makeRoot($root);

// ---------------- happy path ----------------
$res = Installer::install([
    'driver' => 'sqlite',
    'sqlite_path' => $root . '/storage/database.sqlite',
    'clinic_name' => 'کلینیک تست',
    'admin_name' => 'مدیر تست',
    'admin_mobile' => '09123456789',
    'admin_password' => 'password123',
], $root);

ok(is_file($root . '/app/config.local.php'), 'Installer: config file written');
ok(is_file($root . '/install.lock'), 'Installer: lock file written');
ok(($res['cron_token'] ?? '') !== '', 'Installer: cron token generated');
ok($res['driver'] === 'sqlite', 'Installer: returns driver');

$config = require $root . '/app/config.local.php';
ok(($config['db']['driver'] ?? '') === 'sqlite', 'Installer: config driver is sqlite');
ok(($config['db']['path'] ?? '') === $root . '/storage/database.sqlite', 'Installer: config sqlite path');
ok(($config['cron_token'] ?? '') === $res['cron_token'], 'Installer: config cron token matches');

$pdo = new PDO('sqlite:' . $root . '/storage/database.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$admin = $pdo->query("SELECT * FROM users WHERE role='admin'")->fetch();
ok(is_array($admin), 'Installer: admin user created');
ok(($admin['mobile'] ?? '') === '09123456789', 'Installer: admin mobile normalized');
ok(password_verify('password123', (string)$admin['password_hash']), 'Installer: admin password hash valid');

$settingsCount = (int)$pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
ok($settingsCount >= count(Settings::defaults()), 'Installer: settings seeded (' . $settingsCount . ')');
ok($pdo->query("SELECT value FROM settings WHERE `key`='clinic_name'")->fetchColumn() === 'کلینیک تست', 'Installer: clinic name stored');

$tables = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
ok($tables >= 14, 'Installer: schema tables created (' . $tables . ')');

$audit = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='system.install'")->fetchColumn();
ok($audit === 1, 'Installer: install audit logged');

// ---------------- rejection paths ----------------
$reject = static function (array $input, string $name) use ($root): void {
    try {
        Installer::install($input, $root);
        ok(false, $name);
    } catch (RuntimeException $e) {
        ok(true, $name);
    }
};

$reject([
    'driver' => 'sqlite', 'sqlite_path' => $root . '/storage/database.sqlite',
    'admin_name' => 'مدیر', 'admin_mobile' => '09123456789', 'admin_password' => 'password123',
], 'Installer: refuses a non-empty database');

$reject([
    'driver' => 'sqlite', 'sqlite_path' => $root . '/fresh1.sqlite',
    'admin_name' => '', 'admin_mobile' => '09123456789', 'admin_password' => 'password123',
], 'Installer: rejects empty admin name');

$reject([
    'driver' => 'sqlite', 'sqlite_path' => $root . '/fresh2.sqlite',
    'admin_name' => 'مدیر', 'admin_mobile' => '12345', 'admin_password' => 'password123',
], 'Installer: rejects invalid mobile');

$reject([
    'driver' => 'sqlite', 'sqlite_path' => $root . '/fresh3.sqlite',
    'admin_name' => 'مدیر', 'admin_mobile' => '09123456789', 'admin_password' => 'short',
], 'Installer: rejects short password');

$reject([
    'driver' => 'mysql',
    'admin_name' => 'مدیر', 'admin_mobile' => '09123456789', 'admin_password' => 'password123',
], 'Installer: rejects mysql without db name/user');

// ---------------- environment report ----------------
$checks = Installer::checkEnvironment(BASE_PATH);
ok(isset($checks['php'], $checks['pdo'], $checks['pdo_sqlite']), 'Installer: environment report has core keys');
ok($checks['php']['ok'] === version_compare(PHP_VERSION, Installer::MIN_PHP_VERSION, '>='), 'Installer: php check matches runtime');

rrmdir($root);

echo "\n{$pass} passed, {$fail} failed\n";
if ($fail > 0) {
    echo 'Failures: ' . implode('; ', $failures) . "\n";
    exit(1);
}
exit(0);
