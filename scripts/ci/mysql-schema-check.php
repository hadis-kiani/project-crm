<?php
/**
 * CI check: import database/schema.mysql.sql into a real MySQL server
 * through PDO — exactly the way install.php does it on cPanel — and verify
 * the expected tables exist. Used by the `mysql-schema` job in ci.yml.
 *
 * Env: DB_HOST (127.0.0.1) DB_PORT (3306) DB_NAME (vetclinic_ci)
 *      DB_USER (vetclinic) DB_PASS (vetclinic_pass)
 * Failures are printed as ::error:: GitHub annotations as well as STDERR.
 */
error_reporting(E_ALL & ~E_DEPRECATED);

function fail(string $msg): void {
    fwrite(STDERR, $msg . "\n");
    echo "::error::mysql-schema: {$msg}\n";
    exit(1);
}

try {
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $db = getenv('DB_NAME') ?: 'vetclinic_ci';
    $user = getenv('DB_USER') ?: 'vetclinic';
    $pass = getenv('DB_PASS') ?: '';

    echo "Target: {$host}:{$port}/{$db} user={$user}\n";

    $pdo = null;
    $last = null;
    for ($i = 0; $i < 30; $i++) {
        try {
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4", $user, $pass);
            break;
        } catch (Throwable $e) {
            $last = $e;
            sleep(2);
        }
    }
    if ($pdo === null) {
        fail('MySQL not reachable: ' . ($last ? $last->getMessage() : 'unknown error'));
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo 'Connected, current DB: ' . var_export($pdo->query('SELECT DATABASE()')->fetchColumn(), true) . "\n";

    $root = dirname(__DIR__, 2);
    $sql = (string)file_get_contents($root . '/database/schema.mysql.sql');
    $parts = array_values(array_filter(array_map('trim', explode(";\n", $sql)), fn($s) => $s !== ''));
    echo 'Statements to import: ' . count($parts) . "\n";

    foreach ($parts as $n => $stmt) {
        try {
            $pdo->exec($stmt);
        } catch (Throwable $e) {
            fail('statement #' . ($n + 1) . ' failed: ' . $e->getMessage()
                . ' || ' . substr((string)preg_replace('/\s+/', ' ', $stmt), 0, 200));
        }
    }

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);
    echo 'Imported MySQL schema. Tables (' . count($tables) . '): ' . implode(', ', $tables) . "\n";

    foreach (['users', 'customers', 'animals', 'appointments', 'visits', 'settings', 'audit_logs'] as $t) {
        if (!in_array($t, $tables, true)) {
            fail("Missing table: {$t}");
        }
    }
    echo "MySQL schema OK.\n";
} catch (Throwable $e) {
    fail($e->getMessage());
}
