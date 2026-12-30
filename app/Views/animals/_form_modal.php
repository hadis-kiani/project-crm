<?php
use App\Core\Csrf;
use App\Core\AnimalService;

/**
 * Animal add/edit modal (Phase 2, RQ-CU-01).
 * Expected variables: $animal (nullable), $customers (staff select), $showCustomerSelect (bool),
 * $quota (AnimalService::quota), $modalId, $isStaffAdd (bool).
 */
$animal = $animal ?? null;
$modalId = $modalId ?? 'animalModal';
$old = static function (string $key, $default = '') {
    $v = old($key, null);
    return $v === null ? $default : $v;
};
$val = static function (string $field) use ($animal, $old) {
    $o = old($field, null);
    if ($o !== null && $o !== '') return $o;
    return $animal[$field] ?? '';
};
$isEdit = $animal !== null;
$quotaFull = isset($quota) && empty($quota['unlimited']) && ($quota['remaining'] ?? 1) <= 0;
?>
<dialog id="<?= e($modalId) ?>" class="modal" <?= $isEdit ? '' : '' ?>>
  <form method="post" enctype="multipart/form-data" action="<?= e(url($isEdit ? '/animals/' . (int)$animal['id'] . '/update' : '/animals')) ?>" class="modal-form">
    <?= Csrf::field() ?>
    <div class="modal-head">
      <h2><?= $isEdit ? 'ویرایش حیوان' : 'افزودن حیوان جدید' ?></h2>
      <button type="button" class="icon-btn" data-close-modal aria-label="بستن">✕</button>
    </div>

    <?php if (isset($quota) && !empty($quota['customerName'] ?? false)): ?>
      <p class="muted small"><?= e($quota['customerName']) ?></p>
    <?php endif; ?>

    <?php if (isset($quota)): ?>
      <div class="quota-box <?= $quotaFull ? 'quota-full' : '' ?>">
        <?php if (!empty($quota['unlimited'])): ?>
          محدودیتی برای حیوان ویزیت‌نشده تعیین نشده است (نامحدود).
        <?php else: ?>
          سهمیه حیوان ویزیت‌نشده: <?= fa_num($quota['used']) ?> از <?= fa_num($quota['cap']) ?> ثبت شده است
          <?php if ($quotaFull): ?> — سقف تکمیل است؛ پس از ثبت اولین ویزیت پزشک برای یکی از حیوان‌ها، جا باز می‌شود.<?php else: ?> — <?= fa_num($quota['remaining']) ?> جای باقی‌مانده.<?php endif; ?>
      <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($showCustomerSelect)): ?>
      <label>مشتری *
        <select name="customer_id" required>
          <option value="">انتخاب مشتری…</option>
          <?php foreach (($customers ?? []) as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= (string)old('customer_id') === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?> — <?= e($c['mobile']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>

    <div class="form-grid">
      <label>نام حیوان *
        <input type="text" name="name" required value="<?= e($val('name')) ?>" placeholder="مثلاً پیشی">
      </label>
      <label>گونه *
        <select name="species">
          <?php foreach (AnimalService::SPECIES as $k => $label): ?>
            <?php $sel = ($val('species') ?: 'other') === $k; ?>
            <option value="<?= e($k) ?>" <?= $sel ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>نژاد
        <input type="text" name="breed" value="<?= e($val('breed')) ?>">
      </label>
      <label>جنسیت
        <select name="gender">
          <?php foreach (AnimalService::GENDERS as $k => $label): ?>
            <?php $sel = ($val('gender') ?: 'unknown') === $k; ?>
            <option value="<?= e($k) ?>" <?= $sel ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>وزن (کیلوگرم)
        <input type="text" inputmode="decimal" name="weight_kg" value="<?= e($val('weight_kg')) ?>">
      </label>
      <label>رنگ
        <input type="text" name="color" value="<?= e($val('color')) ?>">
      </label>
      <label>شماره میکروچیپ
        <input type="text" name="microchip" dir="ltr" value="<?= e($val('microchip')) ?>">
      </label>
      <label class="check-label">
        <input type="checkbox" name="is_neutered" value="1" <?= $val('is_neutered') ? 'checked' : '' ?>> عقیم/اخته شده است
      </label>
    </div>

    <label>تاریخ تولد (شمسی)
      <?= jalali_selects_html('b', $animal['birth_date'] ?? null, -80, 1) ?>
    </label>

    <label>حساسیت‌ها و آلرژی‌ها (دارو، غذا، محیط و…)
      <textarea name="allergies" rows="3" placeholder="مثلاً: حساسیت به پنی‌سیلین؛ آلرژی فصلی به گرده…"><?= e($val('allergies')) ?></textarea>
    </label>
    <div class="form-grid">
      <label>بیماری‌های زمینه‌ای
        <textarea name="chronic_conditions" rows="2"><?= e($val('chronic_conditions')) ?></textarea>
      </label>
      <label>داروهای جاری
        <textarea name="current_medications" rows="2"><?= e($val('current_medications')) ?></textarea>
      </label>
    </div>
    <label>یادداشت‌های دیگر
      <textarea name="notes" rows="2"><?= e($val('notes')) ?></textarea>
    </label>

    <label>عکس حیوان (JPG/PNG/WEBP)
      <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo-input>
    </label>
    <div class="photo-preview">
      <?php if ($isEdit && !empty($animal['photo_path'])): ?>
        <img src="<?= e(\App\Core\UploadService::url($animal['photo_path'])) ?>" alt="<?= e($animal['name']) ?>">
      <?php endif; ?>
      <img data-photo-preview alt="" hidden>
    </div>

    <?php if (!empty($isStaffAdd)): ?>
      <label class="check-label">
        <input type="checkbox" name="override_cap" value="1"> ثبت اضطراری توسط مدیر — نادیده‌گرفتن سقف حیوان ویزیت‌نشده (ثبت در لاگ حسابرسی)
      </label>
    <?php endif; ?>

    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" data-close-modal>انصراف</button>
      <button type="submit" class="btn btn-primary" <?= $quotaFull && !$isEdit && empty($isStaffAdd) ? 'disabled' : '' ?>>
        <?= $isEdit ? 'ذخیره تغییرات' : 'ثبت حیوان' ?>
      </button>
    </div>
    <?php if ($quotaFull && !$isEdit && empty($isStaffAdd)): ?>
      <p class="field-error">سقف حیوان ویزیت‌نشده تکمیل است؛ ثبت حیوان جدید ممکن نیست.</p>
    <?php endif; ?>
  </form>
</dialog>
