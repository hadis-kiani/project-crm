<?php
/**
 * Router for the local PHP development server only (scripts/install-local.sh).
 * Existing public files are served directly; application routes go to index.php.
 * Sensitive directories are denied because PHP's built-in server ignores .htaccess.
 */
$root = realpath(dirname(__DIR__));
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = rawurldecode(is_string($uri) ? $uri : '/');
$relative = ltrim($path, '/');

if ($root === false || strpos($path, "\0") !== false) {
    http_response_code(404);
    echo 'Not Found';
    exit;
}

$denied = preg_match('#^(?:app|storage|database|docs|tests|scripts|cron|\.git)(?:/|$)#', $relative)
    || $relative === 'install.lock';
if ($denied) {
    http_response_code(404);
    echo 'Not Found';
    exit;
}

$file = realpath($root . $path);
if ($file !== false && $file !== $root && strpos($file, $root . DIRECTORY_SEPARATOR) !== 0) {
    http_response_code(404);
    echo 'Not Found';
    exit;
}

// Never execute an uploaded PHP script in the development server either.
if (is_file((string)$file) && strpos($relative, 'uploads/') === 0
    && strtolower(pathinfo((string)$file, PATHINFO_EXTENSION)) === 'php') {
    http_response_code(404);
    echo 'Not Found';
    exit;
}

// Returning false lets the built-in server serve existing public files as-is.
if ($path !== '/' && $file !== false && is_file($file)) {
    return false;
}

// The built-in server does not rewrite SCRIPT_NAME for application routes.
// Keep URL generation rooted at the local project, just like Apache at domain root.
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/index.php';
