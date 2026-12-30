<?php
use App\Core\Csrf;
use App\Core\Jalali;
use App\Core\Auth;
?>
<header class="page-head">
  <div>
    <h1>ویزیت‌ها</h1>
    <p class="muted">با تکمیل اولین ویزیت هر حیوان، وضعیت آن از «ویزیت‌نشده» به «ویزیت‌شده» تغییر می‌کند.</p>
  </div>
</header>

<div class="grid-2">
  <?php if (Auth::hasRole('admin', 'doctor')): ?>
  <section class="card">
    <h2>ثبت ویزیت</h2>
    <form method="post" action="<?= e(url('/visits')) ?>">
      <?= Csrf::field() ?>
      <label>حیوان *
        <select name="animal_id" required>
          <option value="">انتخاب حیوان…</option>
          <?php foreach ($animals as $a): ?>
            <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?> — <?= e($a['customer_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php if (!$myDoctorId): ?>
      <label>پزشک *
        <select name="doctor_id" required>
          <option value="">انتخاب پزشک…</option>
          <?php foreach ($doctors as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= e($d['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>
      <label>تاریخ ویزیت (شمسی) *
        <?= jalali_selects_html('v', date('Y-m-d'), 0, 1) ?>
      </label>
      <label>ساعت <input type="time" name="v_time" value="<?= date('H:i') ?>"></label>
      <label>شکایت اصلی<textarea name="chief_complaint" rows="2"><?= e(old('chief_complaint')) ?></textarea></label>
      <label>معاینه<textarea name="examination" rows="2"><?= e(old('examination')) ?></textarea></label>
      <label>تشخیص<textarea name="diagnosis" rows="2"><?= e(old('diagnosis')) ?></textarea></label>
      <label>درمان / اقدامات<textarea name="treatment" rows="2"><?= e(old('treatment')) ?></textarea></label>
      <label>نسخه / داروها<textarea name="prescription" rows="2"><?= e(old('prescription')) ?></textarea></label>
      <div class="form-grid">
        <label>وزن (کیلوگرم)<input type="text" name="weight_kg" value="<?= e(old('weight_kg')) ?>"></label>
        <label>دما (°C)<input type="text" name="temperature_c" value="<?= e(old('temperature_c')) ?>"></label>
      </div>
      <label>تاریخ ویزیت بعدی (شمسی — اختیاری)
        <?= jalali_selects_html('n', null, 0, 2) ?>
      </label>
      <label>وضعیت
        <select name="status">
          <option value="draft">پیش‌نویس</option>
          <option value="completed">تکمیل‌شده (ویزیت‌شده محسوب می‌شود)</option>
        </select>
      </label>
      <button class="btn btn-primary" type="submit">ثبت ویزیت</button>
    </form>
  </section>
  <?php endif; ?>

  <section class="card">
    <h2>آخرین ویزیت‌ها</h2>
    <?php if (empty($visits)): ?>
      <p class="muted">ویزیتی ثبت نشده است.</p>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($visits as $v): ?>
          <li>
            <div class="timeline-head">
              <strong><a href="<?= e(url('/animals/' . (int)$v['animal_id'])) ?>"><?= e($v['animal_name']) ?></a></strong>
              <span class="badge <?= $v['status'] === 'completed' ? 'badge-visited' : 'badge-draft' ?>"><?= $v['status'] === 'completed' ? 'تکمیل‌شده' : 'پیش‌نویس' ?></span>
            </div>
            <p class="muted small"><?= fa_num(Jalali::formatFa((string)$v['visit_date'])) ?> · <?= e($v['customer_name']) ?></p>
            <?php if (!empty($v['diagnosis'])): ?><p><strong>تشخیص:</strong> <?= nl2br(e($v['diagnosis'])) ?></p><?php endif; ?>
            <?php if (!empty($v['next_visit_date'])): ?><p class="muted small">ویزیت بعدی: <?= fa_num(Jalali::formatFa((string)$v['next_visit_date'])) ?></p><?php endif; ?>
            <?php if ($v['status'] === 'draft' && Auth::hasRole('admin', 'doctor')): ?>
              <form method="post" action="<?= e(url('/visits/' . (int)$v['id'] . '/complete')) ?>" class="inline-form">
                <?= Csrf::field() ?>
                <button class="btn btn-small btn-primary" type="submit">تکمیل ویزیت</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
