<?php
use App\Core\Auth;
use App\Core\Settings;

$user = Auth::user();
$clinicName = Settings::get('clinic_name', 'کلینیک دامپزشکی');
$whitelabel = Settings::getBool('whitelabel_enabled');
$color = Settings::get('primary_color', '#0f766e');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$color)) $color = '#0f766e';
$roleLabels = ['admin' => 'مدیر کلینیک', 'doctor' => 'پزشک', 'reception' => 'پذیرش', 'customer' => 'مشتری'];
$role = $user['role'] ?? 'customer';
$success = flash('success');
$error = flash('error');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($clinicName) ?> — <?= e($title ?? '') ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>">
<style>:root{--primary:<?= e($color) ?>}</style>
</head>
<body>
<div class="shell">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-mark">🐾</div>
      <div>
        <div class="brand-name"><?= e($clinicName) ?></div>
        <div class="brand-sub"><?= e($roleLabels[$role] ?? '') ?> · <?= e($user['full_name'] ?? '') ?></div>
      </div>
    </div>
    <nav class="nav">
      <a href="<?= e(url('/dashboard')) ?>">داشبورد</a>
      <?php if (Auth::isStaff()): ?>
        <a href="<?= e(url('/customers')) ?>">مشتریان</a>
        <a href="<?= e(url('/animals')) ?>">حیوانات</a>
      <?php endif; ?>
      <?php if ($role === 'customer'): ?>
        <a href="<?= e(url('/my-animals')) ?>">حیوان‌های من</a>
      <?php endif; ?>
      <a href="<?= e(url('/appointments')) ?>">نوبت‌ها</a>
      <?php if (Auth::hasRole('admin', 'doctor', 'reception')): ?>
        <a href="<?= e(url('/visits')) ?>">ویزیت‌ها</a>
        <a href="<?= e(url('/doctors')) ?>">پزشکان</a>
      <?php endif; ?>
      <?php if ($role === 'admin'): ?>
        <a href="<?= e(url('/settings')) ?>">تنظیمات</a>
        <a href="<?= e(url('/backups')) ?>">بکاپ‌ها</a>
      <?php endif; ?>
    </nav>
    <form method="post" action="<?= e(url('/logout')) ?>" class="logout-form">
      <?= \App\Core\Csrf::field() ?>
      <button type="submit" class="btn btn-ghost btn-block">خروج</button>
    </form>
  </aside>

  <main class="main">
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?= $content ?? '' ?>
    <footer class="footer">
      <?= e($clinicName) ?>
      <?php if (!$whitelabel): ?> · سامانه مدیریت کلینیک دامپزشکی<?php endif; ?>
    </footer>
  </main>
</div>
<script src="<?= e(url('/assets/js/app.js')) ?>"></script>
</body>
</html>
