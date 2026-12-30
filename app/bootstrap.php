<?php
/**
 * Vet Clinic CRM bootstrap.
 * Zero-dependency: manual autoload, config loader, session, small global helpers.
 * Works both in public_html (cPanel) and as project root in local dev.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// ---------- mbstring polyfills (only when extension missing, e.g. minimal PHP builds) ----------
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null) {
        $string = (string)$string;
        $count = preg_match_all('/./us', $string, $m);
        return $count === false ? strlen($string) : $count;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null) {
        preg_match_all('/./us', (string)$string, $m);
        $slice = array_slice($m[0], $start, $length === null ? null : $length);
        return implode('', $slice);
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null) { return strtolower((string)$string); }
}
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper($string, $encoding = null) { return strtoupper((string)$string); }
}

// ---------- config ----------
function app_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $file = BASE_PATH . '/app/config.local.php';
    $cfg = file_exists($file) ? (array) require $file : [];
    return $cfg;
}

function config_get(string $key, $default = null) {
    $cfg = app_config();
    return $cfg[$key] ?? $default;
}

// ---------- autoload (App\Foo\Bar -> app/Foo/Bar.php) ----------
spl_autoload_register(function ($class) {
    if (strncmp($class, 'App\\', 4) !== 0) return;
    $rel = str_replace('\\', '/', substr($class, 4)) . '.php';
    $file = BASE_PATH . '/app/' . $rel;
    if (is_file($file)) require_once $file;
});

// ---------- session (web only) ----------
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    // Some minimal/shared PHP builds point session.save_path at a missing dir;
    // fall back to storage/sessions inside the app so login keeps working.
    $savePath = ini_get('session.save_path') ?: '';
    $firstPath = trim(explode(';', $savePath)[0] ?? '');
    // save_path may be "0;path" style; take the last segment if needed.
    if ($firstPath === '0' || $firstPath === '1') {
        $parts = explode(';', $savePath);
        $firstPath = trim(end($parts));
    }
    if ($firstPath === '' || !is_dir($firstPath) || !is_writable($firstPath)) {
        $fallback = BASE_PATH . '/storage/sessions';
        if (!is_dir($fallback)) @mkdir($fallback, 0775, true);
        if (is_dir($fallback) && is_writable($fallback)) ini_set('session.save_path', $fallback);
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    @session_start();
}

// ---------- small helpers ----------
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Convert latin digits to Persian digits (for display). */
function fa_num($value): string {
    return strtr((string)$value, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹', '.'=>'٫', ','=>'٬']);
}

/** Normalize an Iranian mobile to canonical 09xxxxxxxxx form. */
function normalize_mobile(?string $mobile): string {
    $d = preg_replace('/[^0-9]/', '', (string)$mobile) ?? '';
    // Persian/Arabic digits to latin
    $map = ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'];
    $d = strtr((string)$mobile, $map);
    $d = preg_replace('/[^0-9]/', '', $d) ?? '';
    if (strpos($d, '0098') === 0) $d = '0' . substr($d, 4);
    elseif (strpos($d, '98') === 0 && strlen($d) === 12) $d = '0' . substr($d, 2);
    return $d;
}

function is_valid_mobile(string $mobile): bool {
    return (bool)preg_match('/^09\d{9}$/', normalize_mobile($mobile));
}

/** URL of the application base ('' at domain root, '/crm' in a subfolder). */
function base_path(): string {
    static $base = null;
    if ($base !== null) return $base;
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = rtrim(dirname($script), '/');
    $base = ($dir === '/' || $dir === '.') ? '' : $dir;
    return $base;
}

function url(string $path = '/'): string {
    $path = '/' . ltrim($path, '/');
    $prefix = base_path();
    // Site-lock mode (Phase 6): page URLs live under the secret panel segment,
    // while static assets/uploads stay at the base (they are allowlisted by the gate).
    $isAsset = strpos($path, '/assets/') === 0 || strpos($path, '/uploads/') === 0;
    if (!$isAsset && class_exists('App\\Core\\Settings')) {
        try {
            if (\App\Core\Settings::getBool('site_lock_enabled')) {
                $panel = trim((string)\App\Core\Settings::get('panel_path', 'panel'), '/');
                if ($panel !== '') $prefix .= '/' . $panel;
            }
        } catch (Throwable $e) { /* pre-install / CLI: no prefix */ }
    }
    return $prefix . $path;
}

/** Strip base (+ panel segment when site-lock is on) from a URL path, for internal redirects. */
function internal_path(string $path): string {
    $base = base_path();
    if ($base !== '' && strpos($path, $base) === 0) $path = substr($path, strlen($base));
    if (class_exists('App\\Core\\Settings')) {
        try {
            if (\App\Core\Settings::getBool('site_lock_enabled')) {
                $panel = trim((string)\App\Core\Settings::get('panel_path', 'panel'), '/');
                if ($panel !== '' && strpos($path, '/' . $panel) === 0) {
                    $path = substr($path, strlen('/' . $panel));
                }
            }
        } catch (Throwable $e) {}
    }
    return $path === '' ? '/' : $path;
}

function redirect_to(string $path): void {
    if (PHP_SAPI === 'cli' || (defined('APP_TEST_MODE') && APP_TEST_MODE)) return;
    header('Location: ' . url($path));
    exit;
}

function flash(string $key, ?string $message = null) {
    if (session_status() !== PHP_SESSION_ACTIVE) return $message;
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    $val = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $val;
}

function old_input(array $data): void {
    if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['_old'] = $data;
}
function old(string $key, $default = '') {
    if (session_status() !== PHP_SESSION_ACTIVE) return $default;
    return $_SESSION['_old'][$key] ?? $default;
}
function clear_old(): void {
    if (session_status() === PHP_SESSION_ACTIVE) unset($_SESSION['_old']);
}

/**
 * Renders Jalali year/month/day <select>s (names: {$prefix}_y/_m/_d).
 * Prefills from a Gregorian Y-m-d date when given; otherwise empty "—" option.
 */
function jalali_selects_html(string $prefix, ?string $gregorianDate, int $yearFromOffset, int $yearToOffset): string
{
    [$cy, $cm, $cd] = \App\Core\Jalali::todayJalali();
    $selY = $selM = $selD = null;
    if ($gregorianDate) {
        [$selY, $selM, $selD] = \App\Core\Jalali::fromGregorian(
            (int)substr($gregorianDate, 0, 4), (int)substr($gregorianDate, 5, 2), (int)substr($gregorianDate, 8, 2)
        );
    }
    $html = '<div class="jalali-selects">';
    $html .= '<select name="' . e($prefix) . '_y"><option value="">سال</option>';
    for ($y = $cy + $yearFromOffset; $y <= $cy + $yearToOffset; $y++) {
        $html .= '<option value="' . $y . '"' . ($selY === $y ? ' selected' : '') . '>' . fa_num($y) . '</option>';
    }
    $html .= '</select><select name="' . e($prefix) . '_m"><option value="">ماه</option>';
    foreach (\App\Core\Jalali::$monthNames as $i => $name) {
        $m = $i + 1;
        $html .= '<option value="' . $m . '"' . ($selM === $m ? ' selected' : '') . '>' . e($name) . '</option>';
    }
    $html .= '</select><select name="' . e($prefix) . '_d"><option value="">روز</option>';
    for ($d = 1; $d <= 31; $d++) {
        $html .= '<option value="' . $d . '"' . ($selD === $d ? ' selected' : '') . '>' . fa_num($d) . '</option>';
    }
    $html .= '</select></div>';
    return $html;
}
