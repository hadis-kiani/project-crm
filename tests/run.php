<?php
/**
 * Automated tests (CLI, SQLite in-memory). Run: php tests/run.php
 * Covers Phase 0-5 contracts: Jalali, Settings defaults, unvisited cap (3),
 * visit-status flip, appointment buffer conflicts, upload validation,
 * backup dump/delivery (mocked), reminder dedup.
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Core\Settings;
use App\Core\Jalali;
use App\Core\AnimalService;
use App\Core\VisitService;
use App\Core\AppointmentService;
use App\Core\UploadService;
use App\Core\BackupService;
use App\Core\ReminderService;
use App\Core\DomainException;
use App\Core\Installer;

$pass = 0; $fail = 0; $failures = [];
function ok(bool $cond, string $name): void {
    global $pass, $fail, $failures;
    if ($cond) { $pass++; echo "PASS  {$name}\n"; }
    else { $fail++; $failures[] = $name; echo "FAIL  {$name}\n"; }
}
function throwsDomain(callable $fn, string $name): void {
    try { $fn(); ok(false, $name . ' (expected DomainException)'); }
    catch (DomainException $e) { ok(true, $name); }
    catch (Throwable $e) { ok(false, $name . ' (wrong exception: ' . $e->getMessage() . ')'); }
}

function freshDb(): void {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $sql = file_get_contents(BASE_PATH . '/database/schema.sqlite.sql');
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) {
        if ($stmt !== '') $pdo->exec($stmt);
    }
    Database::setPdo($pdo);
    Settings::clearCache();
    Settings::seedDefaults();
}

function makeCustomer(string $name, string $mobile): int {
    $s = Database::pdo()->prepare('INSERT INTO customers (full_name, mobile) VALUES (?, ?)');
    $s->execute([$name, $mobile]);
    return (int)Database::pdo()->lastInsertId();
}
function makeDoctor(string $name, string $mobile, ?int $buffer = null): int {
    $u = Database::pdo()->prepare("INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('doctor', ?, ?, 'x')");
    $u->execute([$name, $mobile]);
    $uid = (int)Database::pdo()->lastInsertId();
    $d = Database::pdo()->prepare('INSERT INTO doctors (user_id, default_visit_minutes, buffer_after_minutes) VALUES (?, 30, ?)');
    $d->execute([$uid, $buffer]);
    return (int)Database::pdo()->lastInsertId();
}
function animalRow(int $id): array {
    $s = Database::pdo()->prepare('SELECT * FROM animals WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch();
}

// ---------------- Jalali ----------------
ok(Jalali::fromGregorian(2024, 3, 20) === [1403, 1, 1], 'Jalali: 2024-03-20 = 1403-01-01');
ok(Jalali::fromGregorian(2025, 3, 20) === [1403, 12, 30], 'Jalali: 2025-03-20 = 1403-12-30 (leap)');
ok(Jalali::fromGregorian(2026, 3, 21) === [1405, 1, 1], 'Jalali: 2026-03-21 = 1405-01-01');
ok(Jalali::fromGregorian(2026, 12, 30) === [1405, 10, 9], 'Jalali: 2026-12-30 = 1405-10-09');
ok(Jalali::toGregorian(1403, 1, 1) === [2024, 3, 20], 'Jalali reverse: 1403-01-01 = 2024-03-20');
ok(Jalali::isLeap(1403) === true && Jalali::isLeap(1404) === false, 'Jalali leap flags 1403/1404');
ok(Jalali::parseInput(1403, 12, 30) === '2025-03-20', 'Jalali parseInput leap Esfand');
throwsDomain(fn() => Jalali::parseInput(1404, 12, 30), 'Jalali rejects 30 Esfand in non-leap year');
$roundtrip = true;
for ($jy = 1379; $jy <= 1410 && $roundtrip; $jy++) {
    foreach ([[1,1],[6,31],[7,30],[12,29]] as [$jm, $jd]) {
        [$gy, $gm, $gd] = Jalali::toGregorian($jy, $jm, $jd);
        if (Jalali::fromGregorian($gy, $gm, $gd) !== [$jy, $jm, $jd]) { $roundtrip = false; break; }
    }
}
ok($roundtrip, 'Jalali round-trip 1379..1410');

// ---------------- Settings & Animals: cap + visit status ----------------
freshDb();
ok(Settings::getInt('max_unvisited_animals_per_customer', 0) === 3, 'Settings default cap = 3');
ok(Settings::getInt('buffer_after_appointment_minutes', 0) === 10, 'Settings default buffer = 10');
$cid = makeCustomer('مشتری اول', '09120000001');
$doc = makeDoctor('دکتر تست', '09120000002');

$ids = [];
for ($i = 1; $i <= 3; $i++) {
    $ids[] = AnimalService::create(['name' => 'حیوان ' . $i, 'species' => 'cat', 'allergies' => 'به مرغ حساسیت دارد'], $cid, 'customer');
}
ok(count($ids) === 3, 'Cap: 3 unvisited animals accepted');
ok(AnimalService::countUnvisited($cid) === 3, 'Cap: unvisited count = 3');
throwsDomain(function () use ($cid) {
    AnimalService::create(['name' => 'چهارمی', 'species' => 'dog'], $cid, 'customer');
}, 'Cap: 4th unvisited animal rejected');
ok(AnimalService::quota($cid)['remaining'] === 0, 'Cap: quota remaining = 0 at cap');

// Draft visit does NOT flip status; completed visit does.
$vDraft = VisitService::create(['animal_id' => $ids[0], 'doctor_id' => $doc, 'status' => 'draft', 'visit_date' => date('Y-m-d H:i:s')]);
ok((int)animalRow($ids[0])['has_completed_visit'] === 0, 'VisitStatus: draft visit keeps unvisited');
VisitService::complete($vDraft);
ok((int)animalRow($ids[0])['has_completed_visit'] === 1, 'VisitStatus: completed visit flips to visited');
ok(animalRow($ids[0])['first_visit_at'] !== null, 'VisitStatus: first_visit_at recorded');
VisitService::complete($vDraft); // idempotent
ok((int)animalRow($ids[0])['has_completed_visit'] === 1, 'VisitStatus: completing twice is idempotent');

// After one visited, a slot frees up.
$ids[] = AnimalService::create(['name' => 'حیوان جدید', 'species' => 'dog'], $cid, 'customer');
ok(AnimalService::countUnvisited($cid) === 3, 'Cap: slot freed after first visit, new animal accepted');

// Unlimited when cap = 0
Settings::set('max_unvisited_animals_per_customer', '0');
$cid2 = makeCustomer('مشتری دوم', '09120000003');
for ($i = 1; $i <= 5; $i++) AnimalService::create(['name' => 'حیوان آزاد ' . $i], $cid2, 'staff');
ok(AnimalService::countUnvisited($cid2) === 5, 'Cap: 0 means unlimited');

// Filter lists
Settings::set('max_unvisited_animals_per_customer', '3');
$unvisited = AnimalService::listAnimals(null, 'unvisited');
$visited = AnimalService::listAnimals(null, 'visited');
ok(count($visited) === 1 && count(array_filter($unvisited, fn($a) => (int)$a['has_completed_visit'] === 1)) === 0, 'Lists: visited/unvisited filters are disjoint partition');

// ---------------- Appointments & buffer ----------------
$tomorrow = date('Y-m-d', strtotime('+1 day'));
AppointmentService::create(['animal_id' => $ids[1], 'doctor_id' => $doc, 'starts_at' => $tomorrow . ' 10:00:00', 'duration_minutes' => 30]);
throwsDomain(function () use ($ids, $doc, $tomorrow) {
    AppointmentService::create(['animal_id' => $ids[1], 'doctor_id' => $doc, 'starts_at' => $tomorrow . ' 10:30:00', 'duration_minutes' => 30]);
}, 'Buffer: back-to-back appointment (10:30) rejected, buffer is 10');
throwsDomain(function () use ($ids, $doc, $tomorrow) {
    AppointmentService::create(['animal_id' => $ids[1], 'doctor_id' => $doc, 'starts_at' => $tomorrow . ' 09:21:00', 'duration_minutes' => 30]);
}, 'Buffer: appointment before, ending+buffer overlapping existing, rejected');
$a2 = AppointmentService::create(['animal_id' => $ids[1], 'doctor_id' => $doc, 'starts_at' => $tomorrow . ' 10:40:00', 'duration_minutes' => 30]);
ok($a2 > 0, 'Buffer: starting exactly at end+buffer (10:40) accepted');
// Cancelled no longer blocks
AppointmentService::setStatus($a2, 'cancelled');
$a3 = AppointmentService::create(['animal_id' => $ids[1], 'doctor_id' => $doc, 'starts_at' => $tomorrow . ' 10:40:00', 'duration_minutes' => 30]);
ok($a3 > 0, 'Buffer: cancelled appointment frees the slot');
// Doctor-specific buffer 0 allows back-to-back
$doc0 = makeDoctor('دکتر بدون بافر', '09120000004', 0);
AppointmentService::create(['animal_id' => $ids[1], 'doctor_id' => $doc0, 'starts_at' => $tomorrow . ' 10:00:00', 'duration_minutes' => 30]);
$a4 = AppointmentService::create(['animal_id' => $ids[1], 'doctor_id' => $doc0, 'starts_at' => $tomorrow . ' 10:30:00', 'duration_minutes' => 30]);
ok($a4 > 0, 'Buffer: doctor-specific buffer=0 allows back-to-back');

// ---------------- Upload validation ----------------
$tmpTxt = tempnam(sys_get_temp_dir(), 'upl');
file_put_contents($tmpTxt, 'this is not an image');
throwsDomain(function () use ($tmpTxt) {
    UploadService::storeFromPath($tmpTxt, 'fake.jpg', filesize($tmpTxt), 'animals', false);
}, 'Upload: non-image renamed .jpg rejected');
$pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=');
$tmpPng = tempnam(sys_get_temp_dir(), 'upl');
file_put_contents($tmpPng, $pngBytes);
throwsDomain(function () use ($tmpPng) {
    UploadService::storeFromPath($tmpPng, 'evil.php', filesize($tmpPng), 'animals', false);
}, 'Upload: .php extension rejected even with image content');
$rel = UploadService::storeFromPath($tmpPng, 'cat.png', filesize($tmpPng), 'animals', false);
ok($rel !== null && is_file(BASE_PATH . '/uploads/' . $rel), 'Upload: valid PNG stored under uploads/');
UploadService::deleteRel($rel);
@unlink($tmpTxt); @unlink($tmpPng);

// ---------------- Backup ----------------
$dump = BackupService::dumpSql();
ok(strpos($dump, 'INSERT INTO `customers`') !== false || strpos($dump, 'INSERT INTO customers') !== false, 'Backup: SQL dump contains customers inserts');
Settings::set('backup_telegram_enabled', '1');
Settings::set('backup_telegram_bot_token', 'FAKE');
Settings::set('backup_telegram_chat_id', '123');
BackupService::$documentSender = static fn($u, $f, $field, $p, $n) => [200, '{"ok":true}'];
$res = BackupService::runBackup();
$titles = array_column($res['results'], 'status');
ok(in_array('success', $titles, true) && is_file(BASE_PATH . '/storage/backups/' . $res['file']), 'Backup: local file created and telegram (mocked) success');
@unlink(BASE_PATH . '/storage/backups/' . $res['file']);
BackupService::$documentSender = null;
Settings::set('backup_telegram_enabled', '0');

// ---------------- Reminders dedup ----------------
$n1 = ReminderService::generate();
$n2 = ReminderService::generate();
ok($n1 >= 3 && $n2 === $n1 - $n1 || $n2 === 0, 'Reminders: generation is deduped on re-run (second run creates none)');
ok(ReminderService::dispatchPending() >= 0, 'Reminders: dispatch runs without error');

// ---------------- Schema parity (MySQL vs SQLite mirrors) ----------------
preg_match_all('/CREATE TABLE\s+`?(\w+)`?/i', (string)file_get_contents(BASE_PATH . '/database/schema.mysql.sql'), $mTables);
preg_match_all('/CREATE TABLE\s+`?(\w+)`?/i', (string)file_get_contents(BASE_PATH . '/database/schema.sqlite.sql'), $sTables);
ok($mTables[1] === $sTables[1] && count($mTables[1]) >= 10,
    'Schema: mysql and sqlite schema define the same tables in the same order');

// ---------------- Installer (web wizard core, install.php) ----------------
function makeInstallRoot(): string {
    $dir = sys_get_temp_dir() . '/vet-install-' . bin2hex(random_bytes(4));
    foreach (['app/Core', 'database', 'storage', 'uploads/animals'] as $sub) {
        mkdir($dir . '/' . $sub, 0775, true);
    }
    copy(BASE_PATH . '/database/schema.mysql.sql', $dir . '/database/schema.mysql.sql');
    copy(BASE_PATH . '/database/schema.sqlite.sql', $dir . '/database/schema.sqlite.sql');
    copy(BASE_PATH . '/app/Core/Settings.php', $dir . '/app/Core/Settings.php');
    copy(BASE_PATH . '/app/Core/DomainException.php', $dir . '/app/Core/DomainException.php');
    return $dir;
}
function rrmdir(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        $p = $dir . '/' . $f;
        is_dir($p) ? rrmdir($p) : @unlink($p);
    }
    @rmdir($dir);
}

// Requirements: fresh root passes the mandatory rows (PHP modern enough, PDO present).
$iRoot = makeInstallRoot();
$reqs = Installer::requirements($iRoot);
$reqKeys = array_column($reqs, 'key');
ok(in_array('php', $reqKeys, true) && in_array('schema', $reqKeys, true) && in_array('storage_writable', $reqKeys, true),
    'Installer: requirements report includes php/schema/writable rows');
ok(Installer::blockingRequirements($reqs) === [], 'Installer: fresh root has no blocking requirements');
@chmod($iRoot . '/storage', 0555);
if (is_writable($iRoot . '/storage')) {
    // Running as root (chmod does not restrict root) — permission check is not enforceable here.
    ok(true, 'Installer: read-only storage check skipped (permissions not enforceable for this user)');
} else {
    $blocked = Installer::blockingRequirements(Installer::requirements($iRoot));
    ok(count($blocked) >= 1 && in_array('storage_writable', array_column($blocked, 'key'), true),
        'Installer: read-only storage is reported as a blocking requirement');
}
@chmod($iRoot . '/storage', 0775);

// SQL splitting and mobile normalization.
$stmts = Installer::splitSql(file_get_contents(BASE_PATH . '/database/schema.sqlite.sql'));
$stmtBlob = implode("\n", $stmts);
ok(count($stmts) >= 20 && strpos($stmtBlob, 'CREATE TABLE users') !== false && strpos($stmtBlob, 'PRAGMA foreign_keys = ON') !== false,
    'Installer: sqlite schema splits into statements');
ok(Installer::normalizeMobile('۰۹۱۲ ۳۴۵ ۶۷۸۹') === '09123456789'
    && Installer::normalizeMobile('+98 912 345 6789') === '09123456789'
    && Installer::normalizeMobile('00989123456789') === '09123456789',
    'Installer: Persian/+98/0098 mobile input is normalized to 09xxxxxxxxx');

// Input validation.
throwsDomain(fn() => Installer::validateAdmin(['admin_name' => '', 'admin_mobile' => '09120000010', 'admin_password' => '12345678', 'admin_password_confirm' => '12345678']),
    'Installer: empty admin name rejected');
throwsDomain(fn() => Installer::validateAdmin(['admin_name' => 'مدیر', 'admin_mobile' => '12345', 'admin_password' => '12345678', 'admin_password_confirm' => '12345678']),
    'Installer: invalid admin mobile rejected');
throwsDomain(fn() => Installer::validateAdmin(['admin_name' => 'مدیر', 'admin_mobile' => '09120000010', 'admin_password' => 'short', 'admin_password_confirm' => 'short']),
    'Installer: short admin password rejected');
throwsDomain(fn() => Installer::validateAdmin(['admin_name' => 'مدیر', 'admin_mobile' => '09120000010', 'admin_password' => '12345678', 'admin_password_confirm' => '87654321']),
    'Installer: mismatched password confirmation rejected');
$adminIn = Installer::validateAdmin([
    'clinic_name' => 'کلینیک تست', 'clinic_phone' => '02100000000', 'admin_name' => 'مدیر تست',
    'admin_mobile' => '0912 000 0010', 'admin_password' => '12345678', 'admin_password_confirm' => '12345678',
]);
ok($adminIn['admin_mobile'] === '09120000010' && $adminIn['clinic_name'] === 'کلینیک تست', 'Installer: valid admin input is normalized');
throwsDomain(fn() => Installer::validateDatabase(['driver' => 'mysql', 'name' => '', 'user' => ''], $iRoot),
    'Installer: mysql without db name/user rejected');
throwsDomain(fn() => Installer::validateDatabase(['driver' => 'oracle'], $iRoot),
    'Installer: unknown database driver rejected');

// Full SQLite wizard flow (what step 2 + step 3 of install.php call).
$dbCfg = Installer::validateDatabase(['driver' => 'sqlite'], $iRoot);
Installer::testConnection($dbCfg);
ok(true, 'Installer: sqlite connection test succeeds');
$res = Installer::install($iRoot, $dbCfg, $adminIn);
ok(strlen($res['cron_token']) === 32 && $res['admin_id'] > 0, 'Installer: install returns cron token and admin id');
ok(Installer::isLocked($iRoot) && is_file($iRoot . '/install.lock'), 'Installer: install.lock created');
ok(is_file($iRoot . '/app/config.local.php'), 'Installer: app/config.local.php written');
$cfgLoaded = require $iRoot . '/app/config.local.php';
ok(($cfgLoaded['db']['driver'] ?? '') === 'sqlite' && ($cfgLoaded['cron_token'] ?? '') === $res['cron_token'],
    'Installer: generated config has db and cron_token');
$ipdo = new PDO('sqlite:' . $iRoot . '/storage/database.sqlite');
$iAdmin = $ipdo->query("SELECT * FROM users WHERE role = 'admin'")->fetch(PDO::FETCH_ASSOC);
ok($iAdmin && $iAdmin['mobile'] === '09120000010' && password_verify('12345678', (string)$iAdmin['password_hash']),
    'Installer: admin user created with hashed password');
$settingCount = (int)$ipdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
$cronSetting = (string)$ipdo->query("SELECT `value` FROM settings WHERE `key` = 'cron_token'")->fetchColumn();
$capSetting = (string)$ipdo->query("SELECT `value` FROM settings WHERE `key` = 'max_unvisited_animals_per_customer'")->fetchColumn();
$clinicSetting = (string)$ipdo->query("SELECT `value` FROM settings WHERE `key` = 'clinic_name'")->fetchColumn();
ok($settingCount >= 16 && $cronSetting === $res['cron_token'] && $capSetting === '3' && $clinicSetting === 'کلینیک تست',
    'Installer: settings seeded (defaults + clinic name + cron token)');
ok(is_dir($iRoot . '/storage/backups') && is_dir($iRoot . '/storage/sessions') && is_dir($iRoot . '/uploads/animals'),
    'Installer: runtime folders ensured');
$iAudit = (int)$ipdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'system.install'")->fetchColumn();
ok($iAudit === 1, 'Installer: system.install audit row written');

// Re-running the wizard is blocked by the lock, and install() refuses again.
throwsDomain(fn() => Installer::install($iRoot, $dbCfg, $adminIn), 'Installer: second install blocked by install.lock');
$ipdo = null;
@unlink($iRoot . '/install.lock');
// Without a lock, the existing schema is still detected (no duplicate tables).
throwsDomain(fn() => Installer::install($iRoot, $dbCfg, $adminIn), 'Installer: existing schema refused after lock removal');
rrmdir($iRoot);

echo "\n{$pass} passed, {$fail} failed\n";
if ($fail > 0) { echo "Failures: " . implode('; ', $failures) . "\n"; exit(1); }
exit(0);
