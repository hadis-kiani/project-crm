<?php
use App\Core\Csrf;
$s = $settings;
$masked = static function ($v) { return trim((string)$v) === '' ? '' : '••••••••'; };
?>
<header class="page-head">
  <div>
    <h1>تنظیمات کلینیک</h1>
    <p class="muted">تغییرات این صفحه در لاگ حسابرسی ثبت می‌شود.</p>
  </div>
</header>

<form method="post" action="<?= e(url('/settings')) ?>">
  <?= Csrf::field() ?>

  <section class="card">
    <h2>هویت کلینیک و وایت‌لیبل</h2>
    <label>نام کلینیک<input type="text" name="clinic_name" value="<?= e($s['clinic_name'] ?? '') ?>"></label>
    <div class="form-grid">
      <label>تلفن<input type="text" name="clinic_phone" value="<?= e($s['clinic_phone'] ?? '') ?>"></label>
      <label>رنگ اصلی<input type="color" name="primary_color" value="<?= e(preg_match('/^#[0-9a-fA-F]{6}$/', (string)($s['primary_color'] ?? '')) ? $s['primary_color'] : '#0f766e') ?>"></label>
    </div>
    <label>آدرس<input type="text" name="clinic_address" value="<?= e($s['clinic_address'] ?? '') ?>"></label>
    <label class="check-label"><input type="checkbox" name="whitelabel_enabled" value="1" <?= !empty($s['whitelabel_enabled']) && $s['whitelabel_enabled'] === '1' ? 'checked' : '' ?>> حالت وایت‌لیبل (پنهان‌کردن برند سامانه؛ نمایش فقط هویت کلینیک)</label>
  </section>

  <section class="card">
    <h2>محدودیت حیوان و نوبت</h2>
    <div class="form-grid">
      <label>سقف حیوان ویزیت‌نشده برای هر مشتری (۰ = نامحدود)
        <input type="number" name="max_unvisited_animals_per_customer" min="0" max="50" value="<?= e($s['max_unvisited_animals_per_customer'] ?? 3) ?>">
      </label>
      <label>بافر استراحت بین نوبت‌ها (دقیقه)
        <input type="number" name="buffer_after_appointment_minutes" min="0" max="120" value="<?= e($s['buffer_after_appointment_minutes'] ?? 10) ?>">
      </label>
      <label>مدت پیش‌فرض ویزیت (دقیقه)
        <input type="number" name="default_visit_minutes" min="5" max="240" value="<?= e($s['default_visit_minutes'] ?? 30) ?>">
      </label>
      <label>سقف حجم عکس حیوان (مگابایت)
        <input type="number" name="max_photo_mb" min="1" max="20" value="<?= e($s['max_photo_mb'] ?? 5) ?>">
      </label>
    </div>
    <label class="check-label"><input type="checkbox" name="allow_admin_override_cap" value="1" <?= ($s['allow_admin_override_cap'] ?? '1') === '1' ? 'checked' : '' ?>> مدیر می‌تواند هنگام ثبت اضطراری از سقف حیوان ویزیت‌نشده عبور کند (با لاگ)</label>
    <label>حالت تقویم
      <select name="calendar_mode">
        <option value="jalali" <?= ($s['calendar_mode'] ?? 'jalali') === 'jalali' ? 'selected' : '' ?>>شمسی</option>
        <option value="gregorian" <?= ($s['calendar_mode'] ?? '') === 'gregorian' ? 'selected' : '' ?>>میلادی</option>
        <option value="both" <?= ($s['calendar_mode'] ?? '') === 'both' ? 'selected' : '' ?>>هر دو</option>
      </select>
    </label>
    <label>منطقه زمانی
      <select name="timezone">
        <option value="Asia/Tehran" <?= ($s['timezone'] ?? '') === 'Asia/Tehran' ? 'selected' : '' ?>>تهران</option>
        <option value="UTC" <?= ($s['timezone'] ?? '') === 'UTC' ? 'selected' : '' ?>>UTC</option>
      </select>
    </label>
  </section>

  <section class="card">
    <h2>بکاپ و یادآور (تلگرام / بله)</h2>
    <p class="muted small">توکن‌ها ماسک‌شده نمایش داده می‌شوند؛ برای تغییر، مقدار جدید را تایپ کنید و برای نگه‌داشتن مقدار قبلی فیلد را خالی بگذارید.</p>
    <label class="check-label"><input type="checkbox" name="backup_telegram_enabled" value="1" <?= ($s['backup_telegram_enabled'] ?? '') === '1' ? 'checked' : '' ?>> ارسال بکاپ به تلگرام</label>
    <div class="form-grid">
      <label>توکن بات تلگرام<input type="password" name="backup_telegram_bot_token" dir="ltr" placeholder="<?= $masked($s['backup_telegram_bot_token'] ?? '') ?>" autocomplete="off"></label>
      <label>Chat ID تلگرام<input type="text" name="backup_telegram_chat_id" dir="ltr" value="<?= trim((string)($s['backup_telegram_chat_id'] ?? '')) !== '' ? e($s['backup_telegram_chat_id']) : '' ?>"></label>
    </div>
    <label class="check-label"><input type="checkbox" name="backup_bale_enabled" value="1" <?= ($s['backup_bale_enabled'] ?? '') === '1' ? 'checked' : '' ?>> ارسال بکاپ به بله</label>
    <div class="form-grid">
      <label>توکن بات بله<input type="password" name="backup_bale_bot_token" dir="ltr" placeholder="<?= $masked($s['backup_bale_bot_token'] ?? '') ?>" autocomplete="off"></label>
      <label>Chat ID بله<input type="text" name="backup_bale_chat_id" dir="ltr" value="<?= e($s['backup_bale_chat_id'] ?? '') ?>"></label>
    </div>
    <label class="check-label"><input type="checkbox" name="reminder_telegram_enabled" value="1" <?= ($s['reminder_telegram_enabled'] ?? '') === '1' ? 'checked' : '' ?>> ارسال یادآورها به تلگرام (در غیر این صورت فقط صف داخلی)</label>
    <div class="form-grid">
      <label>توکن یادآور تلگرام (اختیاری)<input type="password" name="reminder_telegram_bot_token" dir="ltr" placeholder="<?= $masked($s['reminder_telegram_bot_token'] ?? '') ?>" autocomplete="off"></label>
      <label>Chat ID یادآور<input type="text" name="reminder_telegram_chat_id" dir="ltr" value="<?= e($s['reminder_telegram_chat_id'] ?? '') ?>"></label>
    </div>
    <label>تعداد بکاپ محلی نگه‌داشته‌شده<input type="number" name="backup_keep_local_count" min="1" max="90" value="<?= e($s['backup_keep_local_count'] ?? 7) ?>"></label>
    <label>توکن کرون (فراخوانی وب) — خالی = بدون تغییر
      <input type="password" name="cron_token" dir="ltr" placeholder="<?= $masked($s['cron_token'] ?? '') ?>" autocomplete="off">
    </label>
  </section>

  <section class="card">
    <h2>قفل روت دامنه</h2>
    <label class="check-label"><input type="checkbox" name="site_lock_enabled" value="1" <?= ($s['site_lock_enabled'] ?? '') === '1' ? 'checked' : '' ?>> فعال‌سازی قفل روت دامنه (صفحه خنثی در ریشه؛ ورود فقط از مسیر پنل)</label>
    <label>مسیر ورود پنل (بعد از نام دامنه)
      <input type="text" name="panel_path" dir="ltr" value="<?= e($s['panel_path'] ?? 'panel') ?>">
    </label>
    <p class="muted small">مثلاً اگر مسیر «panel-x7k2» باشد، آدرس ورود: ‎https://yourdomain.com/panel-x7k2/login‎</p>
  </section>

  <button class="btn btn-primary btn-large" type="submit">ذخیره تنظیمات</button>
</form>
