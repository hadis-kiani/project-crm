<?php
use App\Core\Jalali;
use App\Core\UploadService;
use App\Core\View;
use App\Core\Auth;
$tabs = ['all' => 'همه حیوانات', 'unvisited' => 'ویزیت‌نشده', 'visited' => 'ویزیت‌شده'];
?>
<header class="page-head">
  <div>
    <h1>حیوانات</h1>
    <p class="muted">حیوان‌های ویزیت‌نشده با حاشیه خط‌چین کهربایی و برچسب متمایز نمایش داده می‌شوند.</p>
  </div>
  <button class="btn btn-primary" data-open-modal="animalModal">＋ افزودن حیوان</button>
</header>

<form method="get" class="toolbar">
  <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="جستجو: نام حیوان، مشتری، میکروچیپ…">
  <input type="hidden" name="filter" value="<?= e($filter ?? 'all') ?>">
  <button class="btn btn-primary" type="submit">جستجو</button>
</form>

<nav class="tabs">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="<?= ($filter ?? 'all') === $k ? 'active' : '' ?>" href="<?= e(url('/animals?filter=' . $k . (!empty($q) ? '&q=' . urlencode($q) : ''))) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if (empty($animals)): ?>
  <section class="card empty"><p>حیوانی یافت نشد.</p></section>
<?php else: ?>
  <section class="animals-grid">
    <?php foreach ($animals as $animal): ?>
      <?php $visited = !empty($animal['has_completed_visit']); ?>
      <article class="animal-card <?= $visited ? '' : 'is-unvisited' ?>">
        <?php if (!empty($animal['photo_path'])): ?>
          <img class="animal-photo" src="<?= e(UploadService::url($animal['photo_path'])) ?>" alt="<?= e($animal['name']) ?>">
        <?php else: ?>
          <div class="animal-photo animal-photo-empty">🐾</div>
        <?php endif; ?>
        <div class="animal-body">
          <div class="animal-title">
            <h3><a href="<?= e(url('/animals/' . (int)$animal['id'])) ?>"><?= e($animal['name']) ?></a></h3>
            <?php include __DIR__ . '/../partials/animal_badge.php'; ?>
          </div>
          <p class="muted small"><?= e($animal['customer_name']) ?> · <?= e(\App\Core\AnimalService::SPECIES[$animal['species']] ?? 'سایر') ?><?php if (!empty($animal['breed'])): ?> · <?= e($animal['breed']) ?><?php endif; ?></p>
          <?php if (!empty($animal['allergies'])): ?><p class="allergy-note">⚠ حساسیت: <?= e(mb_substr($animal['allergies'], 0, 90)) ?></p><?php endif; ?>
          <?php if (!empty($animal['birth_date'])): ?><p class="muted small">تولد: <?= fa_num(Jalali::formatFa((string)$animal['birth_date'])) ?></p><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php
$animal = null; $showCustomerSelect = true; $isStaffAdd = Auth::isAdmin(); $modalId = 'animalModal';
// Staff add needs per-customer quota; server enforces cap for chosen customer (quota box hidden here).
$quota = null;
echo View::partial('animals/_form_modal', compact('animal', 'customers', 'quota', 'showCustomerSelect', 'isStaffAdd', 'modalId'));
?>
