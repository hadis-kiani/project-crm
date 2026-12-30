<?php
use App\Core\Csrf;
use App\Core\Settings;
$clinicName = Settings::get('clinic_name', 'کلینیک دامپزشکی');
$color = Settings::get('primary_color', '#0f766e');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$color)) $color = '#0f766e';
$error = flash('error');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ثبت‌نام مشتری — <?= e($clinicName) ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>">
<style>:root{--primary:<?= e($color) ?>}</style>
</head>
<body class="auth-body">
<main class="auth-card">
  <div class="auth-logo">🐾</div>
  <h1>ثبت‌نام مشتری</h1>
  <p class="muted">با حساب کاربری می‌توانید حیوان‌هایتان را ثبت و پیگیری کنید.</p>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(url('/register')) ?>">
    <?= Csrf::field() ?>
    <label>نام و نام خانوادگی
      <input type="text" name="full_name" required value="<?= e(old('full_name')) ?>">
    </label>
    <label>شماره موبایل
      <input type="tel" name="mobile" required dir="ltr" placeholder="09123456789" value="<?= e(old('mobile')) ?>">
    </label>
    <label>ایمیل (اختیاری)
      <input type="email" name="email" dir="ltr" value="<?= e(old('email')) ?>">
    </label>
    <label>رمز عبور (دست‌کم ۶ کاراکتر)
      <input type="password" name="password" required>
    </label>
    <label>تکرار رمز عبور
      <input type="password" name="password_confirmation" required>
    </label>
    <button type="submit" class="btn btn-primary btn-block">ساخت حساب</button>
  </form>
  <p class="auth-alt">حساب دارید؟ <a href="<?= e(url('/login')) ?>">وارد شوید</a></p>
</main>
</body>
</html>
