<?php
use App\Core\Jalali;
use App\Core\UploadService;
use App\Core\View;
$tabs = ['all' => 'همه', 'unvisited' => 'ویزیت‌نشده', 'visited' => 'ویزیت‌شده'];
$quotaFull = empty($quota['unlimited']) && ($quota['remaining'] ?? 1) <= 0;
?>
<header class="page-head">
  <div>
    <h1>حیوان‌های من</h1>
    <p class="muted">
      <?php if (!empty($quota['unlimited'])): ?>
        سقف حیوان ویزیت‌نشده: نامحدود
      <?php else: ?>
        <?= fa_num($quota['used']) ?> از <?= fa_num($quota['cap']) ?> حیوان ویزیت‌نشده ثبت شده است (<?= fa_num($quota['remaining']) ?> جای باقی‌مانده)
      <?php endif; ?>
    </p>
  </div>
  <button class="btn btn-primary" data-open-modal="animalModal" <?= $quotaFull ? 'disabled title="سقف تکمیل است"' : '' ?>>＋ افزودن حیوان</button>
</header>
<?php if ($quotaFull): ?>
  <div class="alert alert-warn">سقف مجاز حیوان ویزیت‌نشده شما تکمیل است. پس از اولین ویزیت پزشک برای یکی از حیوان‌ها، می‌توانید حیوان جدیدی ثبت کنید.</div>
<?php endif; ?>

<nav class="tabs">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="<?= ($filter ?? 'all') === $k ? 'active' : '' ?>" href="<?= e(url('/my-animals?filter=' . $k)) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if (empty($animals)): ?>
  <section class="card empty">
    <p>هنوز حیوانی ثبت نشده است.</p>
    <button class="btn btn-primary" data-open-modal="animalModal" <?= $quotaFull ? 'disabled' : '' ?>>افزودن حیوان</button>
  </section>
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
          <p class="muted small">
            <?= e(\App\Core\AnimalService::SPECIES[$animal['species']] ?? 'سایر') ?>
            <?php if (!empty($animal['breed'])): ?>· <?= e($animal['breed']) ?><?php endif; ?>
            <?php if (!empty($animal['birth_date'])): ?>· متولد <?= fa_num(Jalali::formatFa((string)$animal['birth_date'])) ?><?php endif; ?>
          </p>
          <?php if (!empty($animal['allergies'])): ?>
            <p class="allergy-note">⚠ حساسیت: <?= e(mb_substr($animal['allergies'], 0, 90)) ?></p>
          <?php endif; ?>
          <?php if (!$visited): ?>
            <p class="muted small">منتظر اولین ویزیت توسط پزشک</p>
          <?php elseif (!empty($animal['first_visit_at'])): ?>
            <p class="muted small">اولین ویزیت: <?= fa_num(Jalali::formatFa((string)$animal['first_visit_at'])) ?></p>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php
$animal = null; $showCustomerSelect = false; $isStaffAdd = false; $modalId = 'animalModal';
echo View::partial('animals/_form_modal', compact('animal', 'quota', 'showCustomerSelect', 'isStaffAdd', 'modalId'));
?>
