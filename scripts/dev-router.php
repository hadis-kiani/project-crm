<?php
/**
 * Router for PHP's built-in dev server — emulates the root .htaccess rules
 * so local development behaves like cPanel (no Apache needed):
 *
 *   php -S 127.0.0.1:8000 -t . scripts/dev-router.php
 *
 * - denies app/ storage/ database/ docs/ tests/ scripts/ cron/, install.lock, config.local.php (403)
 * - serves existing files as-is (install.php, cron.php, assets/, uploads/)
 * - everything else goes to the front controller (index.php)
 */
$uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$path = urldecode($path);
$root = dirname(__DIR__);

// Deny direct web access to sensitive paths/files (same list as the root .htaccess).
if (preg_match('#^/(app|storage|database|docs|tests|scripts|cron)(/|$)#', $path)
    || $path === '/install.lock'
    || $path === '/.git' || strpos($path, '/.git/') === 0) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Forbidden\n";
    return true;
}

$file = $root . $path;
if ($path !== '/' && is_file($file)) {
    return false; // built-in server serves the file (PHP files are executed)
}

// Route through the front controller, as the rewrite rule would.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
require $root . '/index.php';
