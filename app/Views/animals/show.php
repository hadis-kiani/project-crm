<?php
use App\Core\Auth;
use App\Core\Jalali;
use App\Core\UploadService;
use App\Core\View;
$visited = !empty($animal['has_completed_visit']);
?>
<header class="page-head">
  <div>
    <h1><?= e($animal['name']) ?></h1>
    <p class="muted">صاحب: <?= e($animal['customer_name']) ?> · <?= e($animal['customer_mobile']) ?></p>
  </div>
  <div class="head-actions">
    <?php include __DIR__ . '/../partials/animal_badge.php'; ?>
    <button class="btn btn-primary" data-open-modal="animalEditModal">ویرایش حیوان</button>
  </div>
</header>

<div class="grid-2">
  <section class="card <?= $visited ? '' : 'card-unvisited' ?>">
    <?php if (!empty($animal['photo_path'])): ?>
      <img class="animal-hero" src="<?= e(UploadService::url($animal['photo_path'])) ?>" alt="<?= e($animal['name']) ?>">
    <?php endif; ?>
    <dl class="details">
      <dt>گونه / نژاد</dt><dd><?= e(\App\Core\AnimalService::SPECIES[$animal['species']] ?? 'سایر') ?><?php if (!empty($animal['breed'])): ?> · <?= e($animal['breed']) ?><?php endif; ?></dd>
      <dt>جنسیت</dt><dd><?= e(\App\Core\AnimalService::GENDERS[$animal['gender']] ?? 'نامشخص') ?></dd>
      <dt>تاریخ تولد</dt><dd><?= !empty($animal['birth_date']) ? fa_num(Jalali::formatFa((string)$animal['birth_date'])) . ' (' . fa_num(Jalali::formatDate((string)$animal['birth_date'])) . ' شمسی)' : '—' ?></dd>
      <dt>وزن</dt><dd><?= !empty($animal['weight_kg']) ? fa_num($animal['weight_kg']) . ' کیلوگرم' : '—' ?></dd>
      <dt>رنگ</dt><dd><?= e($animal['color'] ?? '—') ?></dd>
      <dt>میکروچیپ</dt><dd dir="ltr"><?= e($animal['microchip'] ?? '—') ?></dd>
      <dt>عقیم‌سازی</dt><dd><?= !empty($animal['is_neutered']) ? 'بله' : 'خیر' ?></dd>
      <dt>وضعیت ویزیت</dt><dd><?php include __DIR__ . '/../partials/animal_badge.php'; ?> <?php if (!empty($animal['first_visit_at'])): ?><span class="muted small">اولین ویزیت: <?= fa_num(Jalali::formatFa((string)$animal['first_visit_at'])) ?></span><?php endif; ?></dd>
      <dt>ثبت‌شده توسط</dt><dd><?= ($animal['registered_by'] ?? '') === 'customer' ? 'مشتری' : 'پرسنل کلینیک' ?> · <?= fa_num(Jalali::formatFa((string)$animal['created_at'])) ?></dd>
    </dl>
    <?php if (!empty($animal['allergies'])): ?>
      <div class="allergy-box"><strong>⚠ حساسیت‌ها و آلرژی‌ها</strong><p><?= nl2br(e($animal['allergies'])) ?></p></div>
    <?php endif; ?>
    <?php if (!empty($animal['chronic_conditions'])): ?>
      <p><strong>بیماری‌های زمینه‌ای:</strong> <?= nl2br(e($animal['chronic_conditions'])) ?></p>
    <?php endif; ?>
    <?php if (!empty($animal['current_medications'])): ?>
      <p><strong>داروهای جاری:</strong> <?= nl2br(e($animal['current_medications'])) ?></p>
    <?php endif; ?>
    <?php if (!empty($animal['notes'])): ?>
      <p><strong>یادداشت:</strong> <?= nl2br(e($animal['notes'])) ?></p>
    <?php endif; ?>
  </section>

  <div>
    <section class="card">
      <h2>سوابق ویزیت</h2>
      <?php if (empty($visits)): ?>
        <p class="muted">هنوز ویزیتی ثبت نشده است — این حیوان «ویزیت‌نشده» محسوب می‌شود.</p>
      <?php else: ?>
        <ul class="timeline">
          <?php foreach ($visits as $v): ?>
            <li>
              <div class="timeline-head">
                <strong><?= fa_num(Jalali::formatFa((string)$v['visit_date'])) ?></strong>
                <span class="badge <?= $v['status'] === 'completed' ? 'badge-visited' : 'badge-draft' ?>"><?= $v['status'] === 'completed' ? 'تکمیل‌شده' : ($v['status'] === 'draft' ? 'پیش‌نویس' : 'لغوشده') ?></span>
              </div>
              <p class="muted small">پزشک: <?= e($v['doctor_name'] ?? '') ?></p>
              <?php if (!empty($v['chief_complaint'])): ?><p><strong>شکایت:</strong> <?= nl2br(e($v['chief_complaint'])) ?></p><?php endif; ?>
              <?php if (!empty($v['diagnosis'])): ?><p><strong>تشخیص:</strong> <?= nl2br(e($v['diagnosis'])) ?></p><?php endif; ?>
              <?php if (!empty($v['treatment'])): ?><p><strong>درمان:</strong> <?= nl2br(e($v['treatment'])) ?></p><?php endif; ?>
              <?php if (!empty($v['prescription'])): ?><p><strong>نسخه:</strong> <?= nl2br(e($v['prescription'])) ?></p><?php endif; ?>
              <?php if (!empty($v['next_visit_date'])): ?><p class="muted small">ویزیت بعدی: <?= fa_num(Jalali::formatFa((string)$v['next_visit_date'])) ?></p><?php endif; ?>
              <?php if ($v['status'] === 'draft' && Auth::hasRole('admin', 'doctor')): ?>
                <form method="post" action="<?= e(url('/visits/' . (int)$v['id'] . '/complete')) ?>" class="inline-form">
                  <?= \App\Core\Csrf::field() ?>
                  <button class="btn btn-small btn-primary" type="submit">تکمیل ویزیت</button>
                </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (Auth::hasRole('admin', 'doctor')): ?>
        <a class="btn btn-primary" href="<?= e(url('/visits')) ?>">ثبت ویزیت جدید</a>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>واکسیناسیون</h2>
      <?php if (empty($vaccinations)): ?>
        <p class="muted">رکوردی ثبت نشده است.</p>
      <?php else: ?>
        <ul class="mini-list">
          <?php foreach ($vaccinations as $vac): ?>
            <li><?= e($vac['vaccine_name']) ?> — <?= fa_num(Jalali::formatFa((string)$vac['administered_date'])) ?>
              <?php if (!empty($vac['next_due_date'])): ?><span class="muted">(موعد بعدی: <?= fa_num(Jalali::formatFa((string)$vac['next_due_date'])) ?>)</span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php
$showCustomerSelect = false; $isStaffAdd = false; $modalId = 'animalEditModal';
// $animal already set (edit mode)
echo View::partial('animals/_form_modal', compact('animal', 'quota', 'showCustomerSelect', 'isStaffAdd', 'modalId', 'customers'));
?>
