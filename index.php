<?php
/**
 * Front controller — the single web entry point (cPanel friendly).
 * Plus: web installer lock handling, site-lock gate (Phase 6), routing.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\DomainException;
use App\Core\Router;
use App\Core\Settings;
use App\Controllers\AuthController;
use App\Controllers\AnimalController;
use App\Controllers\AppointmentController;
use App\Controllers\BackupController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\DoctorController;
use App\Controllers\SettingsController;
use App\Controllers\VisitController;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$configFile = __DIR__ . '/app/config.local.php';
if (!is_file($configFile)) {
    header('Location: install.php');
    exit;
}

try {
    Database::init(app_config()['db'] ?? []);
} catch (Throwable $e) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>خطای سرور</title></head><body style="font-family:Tahoma;text-align:center;padding:40px"><h1>خطا در اتصال سامانه</h1><p>لطفاً کمی بعد دوباره تلاش کنید یا با مدیر سیستم تماس بگیرید.</p></body></html>';
    exit;
}

try {
    date_default_timezone_set(Settings::get('timezone', 'Asia/Tehran') ?: 'Asia/Tehran');
} catch (Throwable $e) { /* keep default */ }

$path = Router::normalizePath($_SERVER['REQUEST_URI'] ?? '/');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ---- Site lock gate (Phase 6, RQ-SE-02): root domain shows a neutral locked page;
//      the panel is only reachable under the configured panel_path segment. ----
if (Settings::getBool('site_lock_enabled')) {
    $panelPath = trim((string)Settings::get('panel_path', 'panel'), '/');
    $allowedPrefixes = ['/assets/', '/uploads/'];
    $allowed = false;
    foreach ($allowedPrefixes as $p) if (strpos($path, $p) === 0) $allowed = true;
    if ($panelPath !== '' && ($path === '/' . $panelPath || strpos($path, '/' . $panelPath . '/') === 0)) $allowed = true;
    if (!$allowed) {
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>دسترسی محدود</title></head>'
            . '<body style="font-family:Tahoma;text-align:center;padding:60px 20px;color:#374151"><h1>دسترسی محدود است</h1><p>این نشانی عمومی نیست.</p></body></html>';
        exit;
    }
    // Strip panel prefix so routes below stay unchanged.
    if ($panelPath !== '' && strpos($path, '/' . $panelPath) === 0) {
        $path = substr($path, strlen('/' . $panelPath));
        if ($path === '') $path = '/';
    }
}

$router = new Router();
$auth = new AuthController();
$dashboard = new DashboardController();
$customers = new CustomerController();
$animals = new AnimalController();
$appointments = new AppointmentController();
$visits = new VisitController();
$doctors = new DoctorController();
$settings = new SettingsController();
$backups = new BackupController();

$router->get('/', function () use ($dashboard) {
    if (\App\Core\Auth::check()) { redirect_to('/dashboard'); }
    redirect_to('/login');
});
$router->get('/login', fn() => $auth->showLogin());
$router->post('/login', fn() => $auth->login());
$router->post('/logout', fn() => $auth->logout());
$router->get('/register', fn() => $auth->showRegister());
$router->post('/register', fn() => $auth->register());

$router->get('/dashboard', fn() => $dashboard->index());

$router->get('/customers', fn() => $customers->index());
$router->post('/customers', fn() => $customers->store());
$router->get('/customers/{id}', fn(array $p) => $customers->show($p));

$router->get('/animals', fn() => $animals->index());
$router->post('/animals', fn() => $animals->store());
$router->get('/animals/{id}', fn(array $p) => $animals->show($p));
$router->post('/animals/{id}/update', fn(array $p) => $animals->update($p));
$router->get('/my-animals', fn() => $animals->mine());

$router->get('/appointments', fn() => $appointments->index());
$router->post('/appointments', fn() => $appointments->store());
$router->post('/appointments/{id}/status', fn(array $p) => $appointments->updateStatus($p));

$router->get('/visits', fn() => $visits->index());
$router->post('/visits', fn() => $visits->store());
$router->post('/visits/{id}/complete', fn(array $p) => $visits->complete($p));

$router->get('/doctors', fn() => $doctors->index());
$router->post('/doctors', fn() => $doctors->store());

$router->get('/settings', fn() => $settings->index());
$router->post('/settings', fn() => $settings->update());

$router->get('/backups', fn() => $backups->index());
$router->post('/backups', fn() => $backups->store());
$router->get('/backups/download/{name}', fn(array $p) => $backups->download($p));

try {
    $matched = $router->dispatch($method, $path);
    if (!$matched) {
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>یافت نشد</title><link rel="stylesheet" href="' . e(url('/assets/css/app.css')) . '"></head><body style="font-family:Tahoma;text-align:center;padding:50px"><h1>صفحه یافت نشد</h1><p><a href="' . e(url('/dashboard')) . '">بازگشت به داشبورد</a></p></body></html>';
    }
} catch (DomainException $e) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        flash('error', $e->getMessage());
        $ref = $_SERVER['HTTP_REFERER'] ?? '/dashboard';
        $p = parse_url((string)$ref, PHP_URL_PATH) ?: '/dashboard';
        redirect_to(internal_path($p));
    }
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>خطا</title></head><body style="font-family:Tahoma;text-align:center;padding:50px"><h1>' . e($e->getMessage()) . '</h1></body></html>';
}
