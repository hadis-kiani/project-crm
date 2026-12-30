<?php
/**
 * Installer tests (CLI, no web server, no MySQL needed).
 * Run: php tests/installer.php
 *
 * Exercises App\Core\Installer against temporary project roots + SQLite:
 * mobile normalization, schema splitting, environment checks, DB validation,
 * connection test, full install, guards (lock / config / existing tables),
 * --force reinstall and validation failures.
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Core\DomainException;
use App\Core\Installer;

$pass = 0;
$fail = 0;
$failures = [];
$tempRoots = [];

function ok(bool $cond, string $name): void
{
    global $pass, $fail, $failures;
    if ($cond) { $pass++; echo "PASS  {$name}\n"; }
    else { $fail++; $failures[] = $name; echo "FAIL  {$name}\n"; }
}

function throwsDomain(callable $fn, string $name): void
{
    try {
        $fn();
        ok(false, $name . ' (expected DomainException)');
    } catch (DomainException $e) {
        ok(true, $name);
    } catch (Throwable $e) {
        ok(false, $name . ' (wrong exception: ' . get_class($e) . ': ' . $e->getMessage() . ')');
    }
}

function rmrf(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $dir . '/' . $item;
        is_dir($path) ? rmrf($path) : @unlink($path);
    }
    @rmdir($dir);
}

function cleanupRoots(): void
{
    global $tempRoots;
    foreach ($tempRoots as $dir) rmrf($dir);
}

register_shutdown_function('cleanupRoots');

/** A throwaway project root that looks like a fresh checkout (schema + app/ + storage/). */
function tempRoot(): string
{
    global $tempRoots;
    $dir = sys_get_temp_dir() . '/vetcrm-installer-' . bin2hex(random_bytes(6));
    foreach (['app', 'database', 'storage', 'uploads/animals'] as $rel) {
        @mkdir($dir . '/' . $rel, 0775, true);
    }
    copy(BASE_PATH . '/database/schema.sqlite.sql', $dir . '/database/schema.sqlite.sql');
    copy(BASE_PATH . '/database/schema.mysql.sql', $dir . '/database/schema.mysql.sql');
    $tempRoots[] = $dir;
    return $dir;
}

function sqlitePdo(string $path): PDO
{
    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

function installData(array $overrides = []): array
{
    return $overrides + [
        'driver' => 'sqlite',
        'clinic_name' => 'کلینیک تست نصب',
        'admin_name' => 'مدیر تست',
        'admin_mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
        'admin_password' => 'TestPass123!',
        'admin_password_confirm' => 'TestPass123!',
    ];
}

// ---------------- normalizeMobile ----------------
ok(Installer::normalizeMobile('۰۹۱۲۳۴۵۶۷۸۹') === '09123456789', 'Mobile: Persian digits normalized');
ok(Installer::normalizeMobile('٠٩١٢٣٤٥٦٧٨٩') === '09123456789', 'Mobile: Arabic digits normalized');
ok(Installer::normalizeMobile('+98 912 345 6789') === '09123456789', 'Mobile: +98 with spaces normalized');
ok(Installer::normalizeMobile('00989123456789') === '09123456789', 'Mobile: 0098 prefix normalized');
ok(Installer::normalizeMobile('989123456789') === '09123456789', 'Mobile: 98 prefix normalized');
ok(Installer::normalizeMobile('abc') === '', 'Mobile: non-numeric input becomes empty');

// ---------------- splitSql + schema ----------------
$sqliteSql = (string)file_get_contents(BASE_PATH . '/database/schema.sqlite.sql');
$sqliteStmts = Installer::splitSql($sqliteSql);
ok(count($sqliteStmts) >= 15, 'Schema: sqlite schema splits into ' . count($sqliteStmts) . ' statements');
$pdoMem = new PDO('sqlite::memory:');
$pdoMem->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$execOk = true;
foreach ($sqliteStmts as $stmt) {
    try { $pdoMem->exec($stmt); } catch (Throwable $e) { $execOk = false; break; }
}
$tableCount = (int)$pdoMem->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
ok($execOk && $tableCount === 14, 'Schema: every split sqlite statement executes (tables: ' . $tableCount . ')');

$mysqlStmts = Installer::splitSql((string)file_get_contents(BASE_PATH . '/database/schema.mysql.sql'));
ok(count($mysqlStmts) >= 15, 'Schema: mysql schema splits into ' . count($mysqlStmts) . ' statements');
ok(!in_array('', $mysqlStmts, true), 'Schema: no empty statements in split output');

// ---------------- environment checks ----------------
$root = tempRoot();
$checks = Installer::environmentChecks($root);
$byKey = [];
foreach ($checks as $c) {
    ok(
        isset($c['key'], $c['label']) && is_bool($c['ok']) && is_bool($c['required']),
        'Env check shape: ' . ($c['key'] ?? '?')
    );
    $byKey[$c['key']] = $c;
}
ok(count($checks) >= 12, 'Env checks cover ' . count($checks) . ' items');
foreach (['php_version', 'pdo', 'pdo_driver', 'writable_storage', 'writable_app'] as $requiredKey) {
    ok(($byKey[$requiredKey]['required'] ?? false) === true, 'Env check required: ' . $requiredKey);
}
ok(($byKey['php_version']['ok'] ?? false) === true, 'Env: PHP version check passes');
ok(($byKey['pdo_driver']['ok'] ?? false) === true, 'Env: at least one PDO driver is available');
ok(($byKey['writable_storage']['ok'] ?? false) === true && ($byKey['writable_app']['ok'] ?? false) === true, 'Env: writable folders pass in temp root');
ok(Installer::missingRequired($checks) === [], 'Env: no required check missing in temp root');

// Read-only storage must fail the required writable check (skipped when running as root).
@chmod($root . '/storage', 0555);
clearstatcache();
$blocked = !is_writable($root . '/storage');
if ($blocked) {
    $roChecks = Installer::environmentChecks($root);
    $roStorage = null;
    foreach ($roChecks as $c) if ($c['key'] === 'writable_storage') $roStorage = $c;
    ok($roStorage !== null && $roStorage['ok'] === false && in_array('writable_storage', array_column(Installer::missingRequired($roChecks), 'key'), true), 'Env: read-only storage fails the required check');
} else {
    echo "SKIP  Env: read-only storage check (running with root privileges)\n";
}
@chmod($root . '/storage', 0775);
clearstatcache();

// ---------------- db config + validation ----------------
$cfgMysql = Installer::dbConfigFromInput(['driver' => 'mysql', 'db_host' => '', 'db_port' => '', 'db_name' => 'db1', 'db_user' => 'u1', 'db_pass' => 'p1'], $root);
ok($cfgMysql['host'] === 'localhost' && $cfgMysql['port'] === 3306 && $cfgMysql['charset'] === 'utf8mb4', 'DB config: mysql defaults (localhost:3306, utf8mb4)');
$cfgSqlite = Installer::dbConfigFromInput(['driver' => 'sqlite'], $root);
ok($cfgSqlite['path'] === $root . '/storage/database.sqlite', 'DB config: sqlite default path under storage/');
$cfgRel = Installer::dbConfigFromInput(['driver' => 'sqlite', 'db_path' => 'storage/custom.sqlite'], $root);
ok($cfgRel['path'] === $root . '/storage/custom.sqlite', 'DB config: relative sqlite path resolved against project root');
$cfgAbs = Installer::dbConfigFromInput(['driver' => 'sqlite', 'db_path' => '/tmp/vetcrm-abs.sqlite'], $root);
ok($cfgAbs['path'] === '/tmp/vetcrm-abs.sqlite', 'DB config: absolute sqlite path kept as-is');

$errs = Installer::validateDbConfig(['driver' => 'mysql', 'host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => '']);
ok(count($errs) >= 2, 'DB validation: mysql without name/user reports errors (' . count($errs) . ')');
$errs = Installer::validateDbConfig(['driver' => 'mysql', 'host' => 'localhost', 'port' => 0, 'name' => 'd', 'user' => 'u', 'pass' => 'p']);
ok(count($errs) >= 1 && strpos(implode(' ', $errs), 'پورت') !== false, 'DB validation: invalid port reported');
$errs = Installer::validateDbConfig(['driver' => 'sqlite', 'path' => $root . '/storage/x.sqlite']);
ok($errs === [], 'DB validation: valid sqlite config has no errors');
$roDir = $root . '/storage-ro';
@mkdir($roDir, 0775, true);
@chmod($roDir, 0555);
clearstatcache();
$roErrs = Installer::validateDbConfig(['driver' => 'sqlite', 'path' => $roDir . '/db.sqlite']);
if (is_writable($roDir)) {
    echo "SKIP  DB validation: read-only directory check (running with root privileges)\n";
} else {
    ok(count($roErrs) >= 1, 'DB validation: read-only sqlite directory reported');
}
@chmod($roDir, 0775);
clearstatcache();

// ---------------- testConnection ----------------
$connPath = $root . '/storage/conn-test.sqlite';
$res = Installer::testConnection(['driver' => 'sqlite', 'path' => $connPath]);
ok($res['connected'] === true && $res['empty'] === true && $res['table_count'] === 0, 'Connection: fresh sqlite is connected and empty');
$pdoConn = sqlitePdo($connPath);
$pdoConn->exec('CREATE TABLE t (id INTEGER PRIMARY KEY)');
$res = Installer::testConnection(['driver' => 'sqlite', 'path' => $connPath]);
ok($res['connected'] === true && $res['empty'] === false && $res['table_count'] === 1, 'Connection: sqlite with a table is reported as not empty');
$res = Installer::testConnection(['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'name' => 'nope', 'user' => 'nope', 'pass' => 'nope']);
ok($res['connected'] === false && is_string($res['message']) && $res['message'] !== '', 'Connection: unreachable mysql fails gracefully with a message');
ok(strpos(Installer::friendlyDbError(new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'x'@'localhost'", '1045')), 'Access denied') !== false, 'friendlyDbError: maps 1045 to a Persian message');
ok(strpos(Installer::friendlyDbError(new PDOException("SQLSTATE[HY000] [1049] Unknown database 'vet'", '1049')), 'دیتابیس') !== false, 'friendlyDbError: maps 1049 to a Persian message');

// ---------------- full install (SQLite) ----------------
$root = tempRoot();
$result = Installer::install(installData(), $root, ['source' => 'test']);
ok($result['driver'] === 'sqlite', 'Install: sqlite driver reported');
ok(strlen($result['cron_token']) === 32 && ctype_xdigit($result['cron_token']), 'Install: cron token is 32 hex chars');
ok($result['admin_mobile'] === '09123456789', 'Install: admin mobile normalized');
ok($result['clinic_name'] === 'کلینیک تست نصب', 'Install: clinic name kept');
ok($result['statements'] >= 15, 'Install: schema statements applied (' . $result['statements'] . ')');
ok(is_file($root . '/app/config.local.php'), 'Install: app/config.local.php written');
ok(is_file($root . '/install.lock'), 'Install: install.lock written');
ok(Installer::isLocked($root) && Installer::isInstalled($root), 'Install: isLocked()/isInstalled() report true');

$cfg = require $root . '/app/config.local.php';
ok(($cfg['db']['driver'] ?? '') === 'sqlite' && ($cfg['db']['path'] ?? '') === $root . '/storage/database.sqlite', 'Install: config.local.php has the sqlite config');
ok(($cfg['cron_token'] ?? '') === $result['cron_token'], 'Install: config cron_token matches install result');

$pdo = sqlitePdo($root . '/storage/database.sqlite');
$admin = $pdo->query("SELECT * FROM users WHERE role = 'admin'")->fetch();
ok($admin !== false && $admin['full_name'] === 'مدیر تست' && $admin['mobile'] === '09123456789', 'Install: admin user created');
ok(password_verify('TestPass123!', (string)$admin['password_hash']), 'Install: admin password hashed (password_verify passes)');
$settings = [];
foreach ($pdo->query('SELECT `key`, `value` FROM settings')->fetchAll() as $row) {
    $settings[$row['key']] = $row['value'];
}
ok(($settings['clinic_name'] ?? '') === 'کلینیک تست نصب', 'Install: clinic_name seeded');
ok(($settings['cron_token'] ?? '') === $result['cron_token'], 'Install: cron_token seeded in settings');
ok(($settings['max_unvisited_animals_per_customer'] ?? '') === '3', 'Install: default cap = 3 seeded');
ok(($settings['buffer_after_appointment_minutes'] ?? '') === '10', 'Install: default buffer = 10 seeded');
ok(($settings['timezone'] ?? '') === 'Asia/Tehran', 'Install: timezone default seeded');
ok(count($settings) >= 15, 'Install: settings defaults seeded (' . count($settings) . ' rows)');
$audit = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'system.install'")->fetchColumn();
ok($audit === 1, 'Install: system.install audit row written');
ok(Installer::countTables($pdo, 'sqlite') === 14, 'Install: all 14 schema tables created');
$lockContent = (string)file_get_contents($root . '/install.lock');
ok(strpos($lockContent, 'driver: sqlite') !== false && strpos($lockContent, 'source: test') !== false, 'Install: lock file records driver + source');
ok(is_dir($root . '/storage/sessions') && is_dir($root . '/storage/backups') && is_dir($root . '/uploads/animals'), 'Install: runtime directories ensured');

// ---------------- guards ----------------
throwsDomain(fn() => Installer::install(installData(), $root, ['source' => 'test']), 'Guard: second install refused while install.lock exists');

$rootNoLock = tempRoot();
file_put_contents($rootNoLock . '/app/config.local.php', "<?php return [];\n");
throwsDomain(fn() => Installer::install(installData(), $rootNoLock, ['source' => 'test']), 'Guard: install refused when config.local.php already exists');

$rootExisting = tempRoot();
Installer::install(installData(), $rootExisting, ['source' => 'test']);
@unlink($rootExisting . '/install.lock');
@unlink($rootExisting . '/app/config.local.php');
throwsDomain(fn() => Installer::install(installData(), $rootExisting, ['source' => 'test']), 'Guard: install refused on a database that already has tables');
ok(!is_file($rootExisting . '/install.lock') && !is_file($rootExisting . '/app/config.local.php'), 'Guard: failed install leaves no config/lock behind');

// --force into a fresh database overwrites config + lock
$forceResult = Installer::install(installData(['clinic_name' => 'کلینیک دوم', 'db_path' => 'storage/second.sqlite']), $rootExisting, ['force' => true, 'source' => 'test']);
ok($forceResult['clinic_name'] === 'کلینیک دوم', 'Force: reinstall with --force into a fresh database succeeds');
$cfgForced = require $rootExisting . '/app/config.local.php';
ok(($cfgForced['db']['path'] ?? '') === $rootExisting . '/storage/second.sqlite', 'Force: config.local.php rewritten with the new database');
ok(($cfgForced['cron_token'] ?? '') === $forceResult['cron_token'], 'Force: cron token regenerated');

// ---------------- validation failures ----------------
$rootBad = tempRoot();
throwsDomain(fn() => Installer::install(installData(['admin_password' => 'short', 'admin_password_confirm' => 'short']), $rootBad, ['source' => 'test']), 'Validation: short admin password rejected');
throwsDomain(fn() => Installer::install(installData(['admin_mobile' => '12345']), $rootBad, ['source' => 'test']), 'Validation: invalid admin mobile rejected');
throwsDomain(fn() => Installer::install(installData(['admin_name' => '']), $rootBad, ['source' => 'test']), 'Validation: empty admin name rejected');
throwsDomain(fn() => Installer::install(installData(['admin_password_confirm' => 'Different123']), $rootBad, ['source' => 'test']), 'Validation: password confirmation mismatch rejected');
throwsDomain(fn() => Installer::install(installData(['driver' => 'mysql', 'db_name' => '', 'db_user' => '']), $rootBad, ['source' => 'test']), 'Validation: empty mysql name/user rejected');
ok(!is_file($rootBad . '/install.lock') && !is_file($rootBad . '/app/config.local.php'), 'Validation: rejected installs write no config/lock');

echo "\n{$pass} passed, {$fail} failed\n";
if ($fail > 0) {
    echo 'Failures: ' . implode('; ', $failures) . "\n";
    exit(1);
}
exit(0);