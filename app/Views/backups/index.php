<?php
use App\Core\Csrf;
use App\Core\Jalali;
?>
<header class="page-head">
  <div>
    <h1>بکاپ‌ها</h1>
    <p class="muted">بکاپ‌ها به‌صورت خودکار با Cron پنل cPanel ساخته و (در صورت تنظیم) به تلگرام/بله ارسال می‌شوند.</p>
  </div>
  <form method="post" action="<?= e(url('/backups')) ?>">
    <?= Csrf::field() ?>
    <button class="btn btn-primary" type="submit">بکاپ فوری</button>
  </form>
</header>

<div class="grid-2">
  <section class="card">
    <h2>فایل‌های بکاپ محلی</h2>
    <?php if (empty($files)): ?>
      <p class="muted">هنوز بکاپی ساخته نشده است.</p>
    <?php else: ?>
      <ul class="mini-list">
        <?php foreach ($files as $f): ?>
          <li>
            <span dir="ltr"><?= e($f['name']) ?></span>
            <span class="muted small"><?= fa_num(Jalali::formatFa((string)$f['modified'])) ?> · <?= fa_num(round($f['size'] / 1024, 1)) ?> KB</span>
            <a class="btn btn-small btn-ghost" href="<?= e(url('/backups/download/' . urlencode($f['name']))) ?>">دانلود</a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <h3>دستورهای کرون cPanel</h3>
    <pre class="code" dir="ltr">30 2 * * * /usr/local/bin/php /home/USER/public_html/cron/cli.php backup
5 * * * * /usr/local/bin/php /home/USER/public_html/cron/cli.php reminders</pre>
    <p class="muted small">یا روش وب توکن‌دار:
      <span dir="ltr"><?= e(url('/cron.php')) ?>?token=•••&amp;task=backup</span>
      <?php if (!empty($cronToken)): ?>(توکن فعلی در تنظیمات قابل تغییر است)<?php endif; ?>
    </p>
  </section>

  <section class="card table-card">
    <h2>لاگ ارسال بکاپ</h2>
    <?php if (empty($logs)): ?>
      <p class="muted">لاگی ثبت نشده است.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>زمان</th><th>مقصد</th><th>وضعیت</th><th>پیام</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $l): ?>
          <tr>
            <td><?= fa_num(Jalali::formatFa((string)$l['created_at'])) ?></td>
            <td><?= e($l['destination'] === 'local' ? 'محلی' : ($l['destination'] === 'telegram' ? 'تلگرام' : 'بله')) ?></td>
            <td><span class="badge <?= $l['status'] === 'success' ? 'badge-visited' : 'badge-unvisited' ?>"><?= $l['status'] === 'success' ? 'موفق' : 'ناموفق' ?></span></td>
            <td class="muted small"><?= e($l['message'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</div>
