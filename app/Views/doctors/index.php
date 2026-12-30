<?php
use App\Core\Csrf;
use App\Core\Auth;
use App\Core\Settings;
?>
<header class="page-head"><div><h1>پزشکان</h1></div></header>
<div class="grid-2">
  <section class="card table-card">
    <table>
      <thead><tr><th>نام</th><th>موبایل</th><th>تخصص</th><th>مدت ویزیت</th><th>بافر</th></tr></thead>
      <tbody>
      <?php if (empty($doctors)): ?><tr><td colspan="5" class="muted">پزشکی ثبت نشده است.</td></tr><?php endif; ?>
      <?php foreach ($doctors as $d): ?>
        <tr>
          <td><?= e($d['full_name']) ?></td>
          <td dir="ltr"><?= e($d['mobile']) ?></td>
          <td><?= e($d['specialty'] ?? '—') ?></td>
          <td><?= fa_num($d['default_visit_minutes']) ?> دقیقه</td>
          <td><?= ($d['buffer_after_minutes'] === null || $d['buffer_after_minutes'] === '') ? ('کلینیک: ' . fa_num(Settings::getInt('buffer_after_appointment_minutes', 10))) : (fa_num($d['buffer_after_minutes']) . ' دقیقه') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <?php if (Auth::isAdmin()): ?>
  <section class="card">
    <h2>پزشک جدید</h2>
    <form method="post" action="<?= e(url('/doctors')) ?>">
      <?= Csrf::field() ?>
      <label>نام و نام خانوادگی *<input type="text" name="full_name" required value="<?= e(old('full_name')) ?>"></label>
      <label>شماره موبایل (نام ورود) *<input type="tel" name="mobile" required dir="ltr" value="<?= e(old('mobile')) ?>"></label>
      <label>رمز عبور *<input type="password" name="password" required></label>
      <label>تخصص<input type="text" name="specialty" value="<?= e(old('specialty')) ?>"></label>
      <label>مدت پیش‌فرض ویزیت (دقیقه)<input type="number" name="default_visit_minutes" min="5" max="240" value="<?= fa_num(Settings::getInt('default_visit_minutes', 30)) ?>"></label>
      <label>بافر اختصاصی بعد از نوبت (دقیقه — خالی = از تنظیمات کلینیک)
        <input type="number" name="buffer_after_minutes" min="0" max="120" placeholder="مثلاً ۱۵">
      </label>
      <button class="btn btn-primary" type="submit">ساخت پزشک</button>
    </form>
  </section>
  <?php endif; ?>
</div>
