#!/usr/bin/env php
<?php
/**
 * Non-interactive installer — for CI, automation and local development.
 *
 * Usage:
 *   php scripts/install-cli.php --admin-name="دکتر تست" --admin-mobile=09120000000 --admin-password="StrongPass123"
 *
 * Options:
 *   --root=DIR             Project root to install into (default: repository root)
 *   --driver=sqlite|mysql  Database driver (default: sqlite)
 *   --path=FILE            SQLite database file (default: <root>/storage/database.sqlite)
 *   --host=HOST            MySQL host (default: localhost)
 *   --port=N               MySQL port (default: 3306)
 *   --name=NAME            MySQL database name
 *   --user=USER            MySQL user
 *   --pass=PASS            MySQL password
 *   --clinic=NAME          Clinic name (default: کلینیک دامپزشکی)
 *   --admin-name=NAME      Admin full name (required)
 *   --admin-mobile=NUM     Admin mobile / login username (required)
 *   --admin-password=PASS  Admin password, min 8 chars (required)
 *   --force                Continue even if install.lock / config.local.php already exist
 *   --json                 Print a machine-readable JSON summary
 *   --help, -h             Show this help
 *
 * Exit codes: 0 success, 1 usage/validation error, 2 installation failed.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\DomainException;
use App\Core\Installer;

function cli_help(): string
{
    return <<<TXT
Non-interactive installer for Vet Clinic CRM (see install.php for the web wizard).

Usage:
  php scripts/install-cli.php --admin-name="NAME" --admin-mobile=09XXXXXXXXX --admin-password="PASSWORD" [options]

Options:
  --root=DIR             Project root to install into (default: repository root)
  --driver=sqlite|mysql  Database driver (default: sqlite)
  --path=FILE            SQLite database file (default: <root>/storage/database.sqlite)
  --host=HOST            MySQL host (default: localhost)
  --port=N               MySQL port (default: 3306)
  --name=NAME            MySQL database name
  --user=USER            MySQL user
  --pass=PASS            MySQL password
  --clinic=NAME          Clinic name (default: کلینیک دامپزشکی)
  --admin-name=NAME      Admin full name (required)
  --admin-mobile=NUM     Admin mobile / login username (required)
  --admin-password=PASS  Admin password, min 8 chars (required)
  --force                Continue even if install.lock / config.local.php already exist
  --json                 Print a machine-readable JSON summary
  --help, -h             Show this help

Examples:
  php scripts/install-cli.php --admin-name="Admin" --admin-mobile=09120000000 --admin-password="Pass12345"
  php scripts/install-cli.php --driver=mysql --name=cpanel_vet --user=cpanel_vet --pass=secret \\
      --clinic="کلینیک من" --admin-name="Admin" --admin-mobile=09120000000 --admin-password="Pass12345"
  php scripts/install-cli.php --json --root=/tmp/site --admin-name="CI" --admin-mobile=09120000001 --admin-password="CIPass12345"

Exit codes: 0 success, 1 usage/validation error, 2 installation failed.
TXT;
}

function cli_fail(string $message, bool $json, int $code = 2): void
{
    if ($json) {
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        fwrite(STDERR, '✗ ' . $message . "\n");
    }
    exit($code);
}

// ---- parse arguments ------------------------------------------------------
$options = [];
$rawArgs = array_slice($argv, 1);
for ($i = 0; $i < count($rawArgs); $i++) {
    $arg = $rawArgs[$i];
    if ($arg === '--help' || $arg === '-h') {
        echo cli_help();
        exit(0);
    }
    if (strpos($arg, '--') !== 0) {
        fwrite(STDERR, "Unknown argument: {$arg}\n\n" . cli_help());
        exit(1);
    }
    $arg = substr($arg, 2);
    if (strpos($arg, '=') !== false) {
        [$key, $value] = explode('=', $arg, 2);
        $options[$key] = $value;
    } elseif (isset($rawArgs[$i + 1]) && strpos($rawArgs[$i + 1], '--') !== 0) {
        // Also accept the "--key value" form
        $options[$arg] = $rawArgs[++$i];
    } else {
        $options[$arg] = true; // boolean flag (--force, --json)
    }
}

$json = !empty($options['json']);
$root = isset($options['root']) ? rtrim((string)$options['root'], '/\\') : dirname(__DIR__);
$force = !empty($options['force']);

$required = ['admin-name', 'admin-mobile', 'admin-password'];
$missing = [];
foreach ($required as $key) {
    if (!isset($options[$key]) || trim((string)$options[$key]) === '') $missing[] = '--' . $key;
}
if ($missing) {
    if (!$json) fwrite(STDERR, "Missing required options: " . implode(', ', $missing) . "\n\n" . cli_help());
    else echo json_encode(['ok' => false, 'error' => 'missing required options: ' . implode(', ', $missing)], JSON_UNESCAPED_UNICODE) . "\n";
    exit(1);
}

if (!is_dir($root)) {
    cli_fail('Project root not found: ' . $root, $json, 1);
}

$data = [
    'driver' => (string)($options['driver'] ?? 'sqlite'),
    'db_host' => (string)($options['host'] ?? 'localhost'),
    'db_port' => (int)($options['port'] ?? 3306),
    'db_name' => (string)($options['name'] ?? ''),
    'db_user' => (string)($options['user'] ?? ''),
    'db_pass' => (string)($options['pass'] ?? ''),
    'db_path' => (string)($options['path'] ?? ''),
    'clinic_name' => (string)($options['clinic'] ?? ''),
    'admin_name' => (string)($options['admin-name'] ?? ''),
    'admin_mobile' => (string)($options['admin-mobile'] ?? ''),
    'admin_password' => (string)($options['admin-password'] ?? ''),
];

try {
    $result = Installer::install($data, $root, ['force' => $force, 'source' => 'cli']);
} catch (DomainException $e) {
    cli_fail($e->getMessage(), $json, 2);
} catch (Throwable $e) {
    cli_fail('Install failed: ' . $e->getMessage(), $json, 2);
}

if ($json) {
    echo json_encode(['ok' => true] + $result, JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

echo "✔ Installed successfully\n";
echo "  database : {$result['driver']} ({$result['database']})\n";
echo "  clinic   : {$result['clinic_name']}\n";
echo "  admin    : {$result['admin_name']} <{$result['admin_mobile']}>\n";
echo "  config   : {$result['config_file']}\n";
echo "  lock     : {$result['lock_file']}\n";
echo "  cron     : {$result['cron_token']}\n";
echo "Next: php -S 127.0.0.1:8000 -t " . $root . "  →  http://127.0.0.1:8000/login\n";
exit(0);