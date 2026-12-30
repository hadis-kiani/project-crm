<?php use App\Core\Csrf; ?>
<header class="page-head">
  <div><h1>مشتریان</h1></div>
</header>
<form method="get" class="toolbar">
  <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="جستجو نام یا موبایل…">
  <button class="btn btn-primary" type="submit">جستجو</button>
</form>

<div class="grid-2">
  <section class="card table-card">
    <table>
      <thead><tr><th>نام</th><th>موبایل</th><th>تعداد حیوان</th><th></th></tr></thead>
      <tbody>
      <?php if (empty($customers)): ?>
        <tr><td colspan="4" class="muted">مشتری‌ای یافت نشد.</td></tr>
      <?php endif; ?>
      <?php foreach ($customers as $c): ?>
        <tr>
          <td><?= e($c['full_name']) ?></td>
          <td dir="ltr"><?= e($c['mobile']) ?></td>
          <td><?= fa_num($c['animals_count'] ?? 0) ?></td>
          <td><a class="btn btn-small btn-ghost" href="<?= e(url('/customers/' . (int)$c['id'])) ?>">مشاهده</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <section class="card">
    <h2>مشتری جدید</h2>
    <form method="post" action="<?= e(url('/customers')) ?>">
      <?= Csrf::field() ?>
      <label>نام و نام خانوادگی *<input type="text" name="full_name" required value="<?= e(old('full_name')) ?>"></label>
      <label>شماره موبایل *<input type="tel" name="mobile" required dir="ltr" value="<?= e(old('mobile')) ?>"></label>
      <label>ایمیل<input type="email" name="email" dir="ltr" value="<?= e(old('email')) ?>"></label>
      <label>آدرس<input type="text" name="address" value="<?= e(old('address')) ?>"></label>
      <label>یادداشت<textarea name="notes" rows="2"><?= e(old('notes')) ?></textarea></label>
      <button class="btn btn-primary" type="submit">ثبت مشتری</button>
    </form>
  </section>
</div>
