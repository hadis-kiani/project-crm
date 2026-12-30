<?php
use App\Core\Csrf;
use App\Core\Jalali;
use App\Core\Auth;
use App\Core\Settings;
$statusLabels = ['pending' => 'در انتظار تأیید', 'confirmed' => 'تأییدشده', 'completed' => 'انجام‌شده', 'cancelled' => 'لغوشده', 'no_show' => 'عدم مراجعه'];
$calendarMode = Settings::get('calendar_mode', 'jalali');
?>
<header class="page-head">
  <div>
    <h1>نوبت‌ها</h1>
    <p class="muted">بافر استراحت بین نوبت‌ها: <?= fa_num(Settings::getInt('buffer_after_appointment_minutes', 10)) ?> دقیقه (قابل تنظیم در تنظیمات؛ پزشک می‌تواند بافر اختصاصی داشته باشد).</p>
  </div>
</header>

<div class="grid-2">
  <section class="card">
    <h2><?= $isCustomer ? 'درخواست نوبت' : 'ثبت نوبت جدید' ?></h2>
    <form method="post" action="<?= e(url('/appointments')) ?>">
      <?= Csrf::field() ?>
      <label>حیوان *
        <select name="animal_id" required>
          <option value="">انتخاب حیوان…</option>
          <?php foreach ($animals as $a): ?>
            <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?><?php if (!empty($a['customer_name'])): ?> — <?= e($a['customer_name']) ?><?php endif; ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>پزشک *
        <select name="doctor_id" required>
          <option value="">انتخاب پزشک…</option>
          <?php foreach ($doctors as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= e($d['full_name']) ?><?php if (!empty($d['specialty'])): ?> (<?= e($d['specialty']) ?>)<?php endif; ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>تاریخ نوبت (شمسی) *
        <?= jalali_selects_html('a', date('Y-m-d'), 0, 2) ?>
      </label>
      <?php if ($calendarMode !== 'jalali'): ?>
        <p class="muted small">معادل میلادی: <?= fa_num(date('Y-m-d')) ?> (امروز)</p>
      <?php endif; ?>
      <label>ساعت شروع *
        <input type="time" name="a_time" required value="10:00">
      </label>
      <label>مدت (دقیقه)
        <input type="number" name="duration_minutes" min="5" max="240" placeholder="<?= fa_num(Settings::getInt('default_visit_minutes', 30)) ?> (پیش‌فرض پزشک)">
      </label>
      <label>یادداشت
        <textarea name="notes" rows="2"><?= e(old('notes')) ?></textarea>
      </label>
      <button class="btn btn-primary" type="submit"><?= $isCustomer ? 'ارسال درخواست نوبت' : 'ثبت نوبت' ?></button>
    </form>
  </section>

  <section class="card table-card">
    <h2>نوبت‌های پیش رو</h2>
    <?php if (empty($appointments)): ?>
      <p class="muted">نوبتی ثبت نشده است.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>تاریخ</th><th>حیوان</th><th>پزشک</th><th>وضعیت</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($appointments as $ap): ?>
          <tr>
            <td><?= fa_num(Jalali::formatFa((string)$ap['starts_at'])) ?><br><span class="muted small"><?= fa_num(date('H:i', strtotime((string)$ap['starts_at']))) ?> تا <?= fa_num(date('H:i', strtotime((string)$ap['ends_at']))) ?></span></td>
            <td><a href="<?= e(url('/animals/' . (int)$ap['animal_id'])) ?>"><?= e($ap['animal_name']) ?></a><br><span class="muted small"><?= e($ap['customer_name']) ?></span></td>
            <td><?= e($ap['doctor_name']) ?></td>
            <td><span class="badge badge-status"><?= e($statusLabels[$ap['status']] ?? $ap['status']) ?></span></td>
            <td>
              <?php if (Auth::isStaff()): ?>
                <form method="post" action="<?= e(url('/appointments/' . (int)$ap['id'] . '/status')) ?>" class="inline-form">
                  <?= Csrf::field() ?>
                  <select name="status" onchange="this.form.submit()">
                    <?php foreach ($statusLabels as $k => $label): ?>
                      <option value="<?= e($k) ?>" <?= $ap['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</div>
