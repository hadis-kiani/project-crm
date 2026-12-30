<?php
namespace App\Controllers;

use App\Core\BackupService;
use App\Core\Settings;

class BackupController extends Controller
{
    public function index(): void
    {
        $this->requireRoles('admin');
        $this->view('backups/index', [
            'title' => 'بکاپ‌ها',
            'logs' => BackupService::listLogs(),
            'files' => BackupService::listFiles(),
            'cronToken' => (string)Settings::get('cron_token', ''),
            'settings' => Settings::all(),
        ]);
    }

    public function store(): void
    {
        $this->requireRoles('admin');
        $this->verifyCsrfOrBack($_POST);
        $result = $this->guard(fn() => BackupService::runBackup(), $_POST);
        if ($result === null) return;
        $failed = array_filter($result['results'], fn($r) => $r['status'] === 'failed');
        if ($failed) {
            $names = implode('، ', array_map(fn($r) => $r['destination'], $failed));
            flash('error', 'بکاپ محلی ساخته شد ولی ارسال به این مقصدها ناموفق بود: ' . $names . ' (جزئیات در لاگ)');
        } else {
            flash('success', 'بکاپ ساخته شد: ' . $result['file']);
        }
        $this->redirect('/backups');
    }

    public function download(array $params): void
    {
        $this->requireRoles('admin');
        $name = basename((string)($params['name'] ?? ''));
        if (!preg_match('/^backup-[\d\-]+\.sql\.gz$/', $name)) throw new \App\Core\DomainException('نام فایل نامعتبر است.');
        $path = BackupService::backupDir() . '/' . $name;
        if (!is_file($path)) throw new \App\Core\DomainException('فایل بکاپ یافت نشد.');
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }
}
