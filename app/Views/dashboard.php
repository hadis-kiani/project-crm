<?php
use App\Core\Jalali;
$role = $user['role'] ?? '';
?>
<header class="page-head">
  <div>
    <h1>داشبورد</h1>
    <p class="muted"><?= e($user['full_name'] ?? '') ?> عزیز، خوش آمدید.</p>
  </div>
  <?php if ($role === 'customer'): ?>
    <a class="btn btn-primary" href="<?= e(url('/my-animals')) ?>">حیوان‌های من</a>
  <?php endif; ?>
</header>

<?php if ($role === 'customer'): ?>
  <section class="stats">
    <div class="stat"><span class="stat-num"><?= fa_num($stats['my_animals'] ?? 0) ?></span><span>حیوان‌های من</span></div>
    <div class="stat stat-warn"><span class="stat-num"><?= fa_num($stats['my_unvisited'] ?? 0) ?></span><span>ویزیت‌نشده (منتظر اولین ویزیت پزشک)</span></div>
  </section>
  <section class="card">
    <h2>ثبت حیوان جدید</h2>
    <p class="muted">حیوان شما تا زمان اولین ویزیت توسط پزشک، با برچسب «ویزیت‌نشده» نمایش داده می‌شود.</p>
    <a class="btn btn-primary" href="<?= e(url('/my-animals')) ?>">رفتن به حیوان‌های من و افزودن حیوان</a>
  </section>
<?php else: ?>
  <section class="stats">
    <div class="stat"><span class="stat-num"><?= fa_num($stats['customers'] ?? 0) ?></span><span>مشتری</span></div>
    <div class="stat"><span class="stat-num"><?= fa_num($stats['animals'] ?? 0) ?></span><span>حیوان فعال</span></div>
    <div class="stat stat-warn"><span class="stat-num"><?= fa_num($stats['unvisited'] ?? 0) ?></span><span>ویزیت‌نشده</span></div>
    <div class="stat stat-ok"><span class="stat-num"><?= fa_num($stats['visited'] ?? 0) ?></span><span>ویزیت‌شده</span></div>
    <div class="stat"><span class="stat-num"><?= fa_num($stats['today_appointments'] ?? 0) ?></span><span>نوبت امروز</span></div>
  </section>

  <div class="grid-2">
    <section class="card">
      <h2>آخرین حیوان‌های ثبت‌شده</h2>
      <?php if (empty($recentAnimals)): ?>
        <p class="muted">هنوز حیوانی ثبت نشده است.</p>
      <?php else: ?>
        <ul class="mini-list">
          <?php foreach ($recentAnimals as $a): ?>
            <li>
              <a href="<?= e(url('/animals/' . (int)$a['id'])) ?>"><?= e($a['name']) ?></a>
              <span class="muted">· <?= e($a['customer_name']) ?></span>
              <?php $animal = $a; include __DIR__ . '/partials/animal_badge.php'; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
    <section class="card">
      <h2>نوبت‌های پیش رو</h2>
      <?php if (empty($upcomingAppointments)): ?>
        <p class="muted">نوبتی ثبت نشده است.</p>
      <?php else: ?>
        <ul class="mini-list">
          <?php foreach ($upcomingAppointments as $ap): ?>
            <li>
              <?= fa_num(Jalali::formatFa((string)$ap['starts_at'])) ?> — <?= fa_num(date('H:i', strtotime((string)$ap['starts_at']))) ?>
              <span class="muted">· <?= e($ap['animal_name']) ?> (<?= e($ap['doctor_name']) ?>)</span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>
