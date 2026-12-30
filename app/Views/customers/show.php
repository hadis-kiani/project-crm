<?php
use App\Core\Jalali;
use App\Core\UploadService;
use App\Core\View;
use App\Core\Auth;
$quotaFull = empty($quota['unlimited']) && ($quota['remaining'] ?? 1) <= 0;
?>
<header class="page-head">
  <div>
    <h1><?= e($customer['full_name']) ?></h1>
    <p class="muted" dir="ltr"><?= e($customer['mobile']) ?><?php if (!empty($customer['email'])): ?> · <?= e($customer['email']) ?><?php endif; ?></p>
  </div>
  <?php if ($canAddAnimal): ?>
    <button class="btn btn-primary" data-open-modal="animalModal" <?= $quotaFull ? 'disabled title="سقف حیوان ویزیت‌نشده تکمیل است"' : '' ?>>＋ افزودن حیوان</button>
  <?php endif; ?>
</header>
<?php if (!empty($customer['address'])): ?><p class="muted"><?= e($customer['address']) ?></p><?php endif; ?>
<?php if (!empty($customer['notes'])): ?><p class="muted"><?= e($customer['notes']) ?></p><?php endif; ?>

<p class="muted">
  حیوان ویزیت‌نشده: <?= fa_num($quota['used']) ?>
  <?php if (!empty($quota['unlimited'])): ?>(نامحدود)<?php else: ?>از <?= fa_num($quota['cap']) ?><?php endif; ?>
</p>

<?php if (empty($animals)): ?>
  <section class="card empty"><p>برای این مشتری هنوز حیوانی ثبت نشده است.</p></section>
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
          <p class="muted small"><?= e(\App\Core\AnimalService::SPECIES[$animal['species']] ?? 'سایر') ?><?php if (!empty($animal['birth_date'])): ?> · <?= fa_num(Jalali::formatFa((string)$animal['birth_date'])) ?><?php endif; ?></p>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php if ($canAddAnimal): ?>
<?php
$animal = null; $showCustomerSelect = false; $isStaffAdd = Auth::isAdmin(); $modalId = 'animalModal';
// Force this customer: preselect by hidden input through a wrapper variable used by modal JS? Modal select hidden; add hidden field via JS-less approach:
echo '<form style="display:none"><input type="hidden" name="preset_customer_id" value="' . (int)$customer['id'] . '"></form>';
echo View::partial('animals/_form_modal', compact('animal', 'quota', 'showCustomerSelect', 'isStaffAdd', 'modalId'));
?>
<script>
  // Inject preset customer into the modal form (staff adding for this customer)
  document.addEventListener('DOMContentLoaded', function () {
    var m = document.getElementById('animalModal');
    if (!m) return;
    var f = m.querySelector('form');
    var inp = document.createElement('input');
    inp.type = 'hidden'; inp.name = 'customer_id'; inp.value = '<?= (int)$customer['id'] ?>';
    f.appendChild(inp);
  });
</script>
<?php endif; ?>
