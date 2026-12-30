<?php
namespace App\Controllers;

use App\Core\Audit;
use App\Core\Settings;
use App\Core\Validator;

class SettingsController extends Controller
{
    private const SECRET_KEYS = [
        'backup_telegram_bot_token', 'backup_bale_bot_token',
        'reminder_telegram_bot_token', 'cron_token',
    ];

    public function index(): void
    {
        $this->requireRoles('admin');
        $this->view('settings/index', ['title' => 'تنظیمات', 'settings' => Settings::all()]);
    }

    public function update(): void
    {
        $user = $this->requireRoles('admin');
        $this->verifyCsrfOrBack($_POST);

        $ok = $this->guard(function ()use ($user) {
            $map = [];
            $map['clinic_name'] = trim((string)($_POST['clinic_name'] ?? '')) ?: 'کلینیک دامپزشکی';
            $map['clinic_phone'] = trim((string)($_POST['clinic_phone'] ?? ''));
            $map['clinic_address'] = trim((string)($_POST['clinic_address'] ?? ''));
            $color = trim((string)($_POST['primary_color'] ?? '#0f766e'));
            $map['primary_color'] = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#0f766e';
            $map['whitelabel_enabled'] = isset($_POST['whitelabel_enabled']) ? '1' : '0';
            $map['max_unvisited_animals_per_customer'] = (string)Validator::intRange($_POST['max_unvisited_animals_per_customer'] ?? 3, 0, 50, 'سقف حیوان ویزیت‌نشده');
            $map['allow_admin_override_cap'] = isset($_POST['allow_admin_override_cap']) ? '1' : '0';
            $map['buffer_after_appointment_minutes'] = (string)Validator::intRange($_POST['buffer_after_appointment_minutes'] ?? 10, 0, 120, 'بافر بین نوبت‌ها');
            $map['default_visit_minutes'] = (string)Validator::intRange($_POST['default_visit_minutes'] ?? 30, 5, 240, 'مدت پیش‌فرض ویزیت');
            $map['calendar_mode'] = Validator::inList($_POST['calendar_mode'] ?? 'jalali', ['jalali', 'gregorian', 'both'], 'حالت تقویم');
            $map['timezone'] = Validator::inList($_POST['timezone'] ?? 'Asia/Tehran', ['Asia/Tehran', 'UTC'], 'منطقه زمانی');
            $map['max_photo_mb'] = (string)Validator::intRange($_POST['max_photo_mb'] ?? 5, 1, 20, 'سقف حجم عکس');
            $map['backup_keep_local_count'] = (string)Validator::intRange($_POST['backup_keep_local_count'] ?? 7, 1, 90, 'تعداد بکاپ محلی');
            $map['backup_telegram_enabled'] = isset($_POST['backup_telegram_enabled']) ? '1' : '0';
            $map['backup_bale_enabled'] = isset($_POST['backup_bale_enabled']) ? '1' : '0';
            $map['reminder_telegram_enabled'] = isset($_POST['reminder_telegram_enabled']) ? '1' : '0';
            $map['site_lock_enabled'] = isset($_POST['site_lock_enabled']) ? '1' : '0';
            $panel = preg_replace('/[^a-zA-Z0-9\-_]/', '', (string)($_POST['panel_path'] ?? 'panel'));
            $map['panel_path'] = $panel !== '' ? $panel : 'panel';

            // Secrets: empty input means "unchanged" (masked field).
            $secretMap = [
                'backup_telegram_bot_token' => $_POST['backup_telegram_bot_token'] ?? '',
                'backup_telegram_chat_id' => $_POST['backup_telegram_chat_id'] ?? '',
                'backup_bale_bot_token' => $_POST['backup_bale_bot_token'] ?? '',
                'backup_bale_chat_id' => $_POST['backup_bale_chat_id'] ?? '',
                'reminder_telegram_bot_token' => $_POST['reminder_telegram_bot_token'] ?? '',
                'reminder_telegram_chat_id' => $_POST['reminder_telegram_chat_id'] ?? '',
                'cron_token' => $_POST['cron_token'] ?? '',
            ];
            foreach ($secretMap as $k => $v) {
                $v = trim((string)$v);
                if ($v !== '') $map[$k] = $v;
            }

            Settings::setMany($map);
            Audit::log('settings.update', 'settings', null, ['keys' => array_keys($map)], (int)$user['id']);
            return true;
        });

        if ($ok === null) return;
        flash('success', 'تنظیمات ذخیره شد.');
        $this->redirect('/settings');
    }
}
