<?php
use App\Core\Csrf;
use App\Core\Settings;
$clinicName = Settings::get('clinic_name', 'کلینیک دامپزشکی');
$whitelabel = Settings::getBool('whitelabel_enabled');
$color = Settings::get('primary_color', '#0f766e');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$color)) $color = '#0f766e';
$error = flash('error'); $success = flash('success');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ورود — <?= e($clinicName) ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>">
<style>:root{--primary:<?= e($color) ?>}</style>
</head>
<body class="auth-body">
<main class="auth-card">
  <div class="auth-logo">🐾</div>
  <h1><?= e($clinicName) ?></h1>
  <p class="muted">سامانه مدیریت کلینیک دامپزشکی</p>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
  <form method="post" action="<?= e(url('/login')) ?>">
    <?= Csrf::field() ?>
    <label>شماره موبایل
      <input type="tel" name="mobile" required dir="ltr" placeholder="09123456789" value="<?= e(old('mobile')) ?>">
    </label>
    <label>رمز عبور
      <input type="password" name="password" required>
    </label>
    <button type="submit" class="btn btn-primary btn-block">ورود</button>
  </form>
  <p class="auth-alt">مشتری هستید و حساب ندارید؟ <a href="<?= e(url('/register')) ?>">ثبت‌نام کنید</a></p>
  <?php if (!$whitelabel): ?><p class="muted small">نسخه کلینیک دامپزشکی</p><?php endif; ?>
</main>
</body>
</html>
