# ۰۳ — امنیت، استقرار cPanel، Cron و بکاپ

> **مرجع نیازمندی:** `R-01`, `R-02`, `R-09` | **فازهای مرتبط:** P1, P2, P8

---

## ۱. مدل تهدید و دفاع لایه‌ای

| تهدید | دفاع | محل پیاده‌سازی |
|---|---|---|
| دسترسی از روت دامنه / دامنهٔ ناخواسته | **قفل Host** (`security.domain_lock_enabled` + `security.allowed_hosts`) در `.htaccess` + بررسی ثانویه در `App.php` + ثبت `audit_logs` | `public_html/.htaccess`, `core/App.php` |
| فهرست‌بندی پوشه‌ها / خواندن `config.php` | `Options -Indexes`، مسدودسازی الگوهای حساس، انتقال کد به خارج از Document Root | `.htaccess`, ساختار پوشه |
| اجرای فایل آپلودی (PHP در `uploads/`) | `.htaccess` با `php_flag engine off` + `Options -ExecCGI` + نام تصادفی + بررسی MIME واقعی | `public_html/uploads/.htaccess`, `core/Uploader.php` |
| SQL Injection | PDO Prepared Statements + `EMULATE_PREPARES=false` | `core/Database.php` |
| XSS | `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` در تمام خروجی HTML؛ `Content-Security-Policy` | `core/View.php`, Headers |
| CSRF | توکن رمزنگاری‌شده منحصربه‌فرد نشست در تمام فرم‌ها و درخواست‌های AJAX | `core/Csrf.php` |
| Brute Force | Rate Limiting مبتنی بر DB/IP + قفل موقت پس از ۵ تلاش ناموفق | `core/RateLimiter.php`, `core/Auth.php` |
| نشست‌دزدی | `HttpOnly`, `Secure` (HTTPS), `SameSite=Lax`، هش توکن در DB، چرخش ID پس از ورود | `core/Auth.php` |
| نصاب رها‌شده | فایل `installed.lock` + ریدایرکت `/install` به 404/403 پس از نصب | `install/index.php` |
| افشای توکن بکاپ/ربات | ذخیره در `config.php` خارج از Document Root، never در `settings.is_public=1` | `SettingsService.php` |
| حذف یا تغییر سوابق پزشکی | FK `RESTRICT` + `audit_logs` + RBAC | `database/schema.sql`, `core/Rbac.php` |

---

## ۲. فایل `.htaccess` استقرار (پیشنهادی)

> **نکتهٔ cPanel:** برای قفل Host پویا مبتنی بر تنظیمات، `.htaccess` تنها «الگوی پایه» است و نصاب لیست دامنه‌های مجاز را در `/install` نوشته و یا `App.php` بررسی نهایی را انجام می‌دهد. در تمام موارد دسترسی از Host غیرمجاز با `403` مسدود است.

```apache
# ---- ClinicCRM Security & Routing ----
Options -Indexes -ExecCGI -MultiViews
DirectoryIndex index.php

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase /

    # مسدودسازی پوشه‌ها و فایل‌های حساس
    RewriteRule ^(cliniccrm|install|storage|config|database|docs|cli)(/|$) - [F,L]
    RewriteRule ^(.*)\.(sql|log|lock|ini|env|bak|old|orig|swp|md)$ - [F,L]
    RewriteCond %{REQUEST_URI} /\.git [NC]
    RewriteRule .* - [F,L]

    # قفل Host (نصاب، دامنه مجاز را جایگذاری می‌کند)
    RewriteCond %{HTTP_HOST} !^example\.com$ [NC]
    RewriteCond %{HTTP_HOST} !^www\.example\.com$ [NC]
    RewriteCond %{HTTP_HOST} !^localhost$ [NC]
    RewriteRule .* - [F,L]

    # Front Controller
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [QSA,L]
</IfModule>

# هدرهای امنیتی
<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
</IfModule>

# جلوگیری از اجرای PHP در پوشه آپلود
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
```

**پوشهٔ `public_html/uploads/.htaccess`:**
```apache
Options -Indexes -ExecCGI
<FilesMatch "\.(php|phtml|php3|php4|php5|phar|cgi|pl|py|sh)$">
    Require all denied
</FilesMatch>
AddType text/plain .php .phtml .php5
```

> **قفل روت دامنه (`R-02`) — دو لایه:**
> 1. **Host Lock:** هر Hostی جز `security.allowed_hosts` (شامل Subdomain/Alias/IP مستقیم) با `403` مواجه می‌شود؛ تلاش توسط `audit_logs` ثبت می‌شود.
> 2. **Path Lock:** اگر مدیر بخواهد ورود به پنل فقط از مسیر مشخصی (مثلاً `/panel`) ممکن باشد و روت دامنه فقط صفحهٔ عمومی/معرفی یا 403 نمایش دهد، گزینهٔ `security.root_path_lock` در تنظیمات این رفتار را کنترل می‌کند.
> نصاب هنگام نصب، Host فعلی را به‌طور خودکار به `security.allowed_hosts` اضافه می‌کند تا قفل، نصب را مسدود نکند.

---

## ۳. نصاب تحت وب (بدون SSH) — `/install`

### ۳.۱ مراحل نصاب

| مرحله | ورودی | اقدام | معیار پذیرش |
|---|---|---|---|
| **Step 1: Preflight** | — | بررسی PHP ≥ 8.1، extensions (`pdo_mysql`, `gd`, `curl`, `mbstring`, `json`)، قابل‌نوشته‌بودن `cliniccrm/config/` و `cliniccrm/storage/` | پیام واضح فارسی برای هر پیش‌نیاز ناقص |
| **Step 2: Database** | host, port, dbname, username, password | اتصال PDO و تست `SELECT VERSION()`؛ بررسی حداقل نسخه | اتصال موفق قبل از ذخیرهٔ تنظیمات |
| **Step 3: Install** | نام کلینیک، نام/موبایل/گذرواژهٔ مدیر کل | اجرای `database/schema.sql` درون تراکنش/مرحله‌ای، درج `V001` در `schema_migrations`، ساخت `config.php` با Permissions `0600`، تنظیم `security.allowed_hosts` = Host فعلی، هش گذرواژه با `PASSWORD_BCRYPT`، ساخت `installed.lock` | بدون خطا؛ ورود با حساب manager ممکن |
| **Step 4: Finish** | — | قفل `/install` (ایجاد `.lock`)، نمایش دستورات Cron آماده برای کپی در cPanel | تلاش مجدد `/install` → 403 |

### ۳.۲ قوانین امنیتی نصاب
- فایل `config.php` حاوی Credentials **هرگز** داخل `public_html` قابل خواندن نیست.
- نصاب تا زمان ساخت `installed.lock` قابل اجراست؛ وجود فایل قفل، هر درخواست به `/install` را مسدود می‌کند.
- اجرای مجدد نصاب نیازمند حذف دستی `installed.lock` از File Manager است (با مستندسازی روند در پنل مدیریت).
- تمام خطاها به‌صورت فارسی و بدون افشای جزئیات DB نمایش داده می‌شوند؛ جزئیات کامل فقط در `storage/logs/install.log`.

### ۳.۳ ارتقا از مرورگر (`/install/upgrade.php`)
- تنها برای کاربران `super_admin` با احراز هویت و CSRF معتبر قابل دسترس.
- `MigrationRunner` لیست `cliniccrm/migrations/V*.sql` را با `schema_migrations` مقایسه و نسخه‌های جدید را اجرا می‌کند.
- پیش از اجرا، به‌صورت خودکار یک بکاپ DB تهیه می‌شود (قابل تأیید در UI).

---

## ۴. Cron Job در پنل cPanel (بدون SSH)

در cPanel → **Cron Jobs** سه فرمان آماده (با مسیر مطلق پنل کاربر) کپی می‌شود:

|_job| فرمان نمونه | توصیه زمانی | وظیفه |
|---|---|---|---|
| `appointment_reminders` | `php /home/USER/public_html/cliniccrm/cli/cron.php --job=appointment_reminders --key=CRON_SECRET` | `0 * * * *` (ساعتی) | ثبت/ارسال یادآور نوبت‌های `reminders.appointment_hours_before` ساعت آینده |
| `vaccination_reminders` | `php /home/USER/public_html/cliniccrm/cli/cron.php --job=vaccination_reminders --key=CRON_SECRET` | `30 1 * * *` (روزانه) | یادآور واکسن‌های سررسید `reminders.vaccination_days_before` روز آینده |
| `daily_backup` | `php /home/USER/public_html/cliniccrm/cli/cron.php --job=daily_backup --key=CRON_SECRET` | `0 2 * * *` (روزانه) | تهیه بکاپ، پاک‌سازی بکاپ‌های قدیمی، ارسال به تلگرام/بله |

> **جایگزین در صورتی که Cron CLI در هاست فعال نباشد:** فرمان `curl -sS "https://domain.tld/cron/run?job=daily_backup&key=CRON_SECRET"` در همان پنل Cron Jobs قابل استفاده است؛Endpoint با `CRON_SECRET` و Rate Limit محافظت می‌شود.

**امنیت Cron:**
- `CRON_SECRET` توسط نصاب به‌صورت تصادفی ۴۸ کاراکتری ساخته و در `config.php` ذخیره می‌شود.
- بدون `--key` معتبر، اجرا با `401` متوقف و در `audit_logs` ثبت می‌شود.
- هر اجرا یک ردیف `cron_runs` ایجاد می‌کند؛ قفل جلوگیری از اجرای هم‌زمان (Advisory File Lock در `storage/cache/`) وجود دارد.

---

## ۵. بکاپ و ارسال به تلگرام / بله (`R-09`)

### ۵.۱ تهیه بکاپ
1. **Database-only (پیش‌فرض):** producing SQL dump با `mysqldump` در صورت دسترسی، یا **PDO Streaming Dump** (خواندن جدول‌به‌جدول با `LIMIT` و نوشتن `INSERT` به فایل موقت)؛ بدون نیاز به `exec()` و بدون وابستگی به binaryهای سیستم.
2. **Full (اختیاری `backup.include_uploads=1`):** فشرده‌سازی ZIP با `ZipArchive` (PHP extension استاندارد) شامل dump + `uploads/`.
3. فایل در `cliniccrm/storage/backups/` با نام `backup_YYYYMMDD_HHMMSS.sql[.zip]` ذخیره و `sha256` آن در جدول `backups` ثبت می‌شود.
4. حذف بکاپ‌های قدیمی‌تر از `backup.retention_days` (پیش‌فرض ۱۴ روز).

### ۵.۲ ارسال به تلگرام / بله (Bot API)
| کانال | Endpoint ارسال فایل | نکته |
|---|---|---|
| **تلگرام** | `https://api.telegram.org/bot<TOKEN>/sendDocument` | `multipart/form-data` با `chat_id` و `document`؛ محدودیت ۵۰ MB (سقف تنظیماتی ۴۵ MB) |
| **بله** | `https://api.bale.ai/bot<TOKEN>/sendDocument` | قرارداد مشابه Bot API؛ `chat_id` اختصاصی بله |

- ارسال با `cURL` و Timeout ۳۰ ثانیه؛ در صورت شکست، `status='failed'` و `delivery_error` در `backups` ثبت و ۳ بار با فاصله در اجرای بعدی Cron بعدی تلاش مجدد می‌شود.
- توکن و chat_id **هرگز** در لاگ یا پاسخ HTTP نمایش داده نمی‌شوند.
- پیام کوتاه همراه فایل شامل: نام کلینیک، تاریخ شمسی بکاپ، حجم، نوع بکاپ و `sha256` خلاصه.
- در صورت `backup.delivery_channel='none'`، بکاپ تنها به‌صورت محلی نگهداری شده و بند «ارسال» اجرا نمی‌شود.
- مقدار `both` یعنی فایل جداگانه به هر دو کانال ارسال می‌شود و نتیجهٔ هر کانال مستقلاً در جدول `backups` ثبت می‌گردد؛ خرابی یکی، دیگری را متوقف نمی‌کند.

### ۵.۳ نحوه بازیابی (Restore)
از پنل مدیریت → بکاپ → «بازیابی» (فقط `super_admin`): آپلود فایل SQL معتبر + تأیید Passphrase → اجرای دستورات با محدودیت حجم و ثبت `audit_logs`. جایگزین بدون SSH: دانلود فایل بکاپ، ایمپورت از phpMyAdmin پنل cPanel.

---

## ۶. چک‌لیست امنیتی پیش از تحویل (Go-Live)

- [ ] HTTPS فعال و `Secure` روی کوکی نشست
- [ ] `security.domain_lock_enabled = 1` و `allowed_hosts` دقیقاً دامنهٔ کلینیک
- [ ] `/install` با `403` مسدود و `installed.lock` موجود
- [ ] امتحان دسترسی مستقیم به `config.php`, `schema.sql`, `storage/`, `uploads/x.php` → همگی `403`
- [ ]گذرواژهٔ `super_admin` حداقل ۱۲ کاراکتر و `password_hash` بcrypt
- [ ] توکن Cron و توکن‌های تلگرام/بله در `config.php` خارج از Document Root
- [ ] سه Cron Job در پنل cPanel ثبت و لاگ `cron_runs` موفقیت‌آمیز
- [ ] بکاپ آزمایشی تهیه و فایل آن در تلگرام/بله تحویل داده شده
- [ ] آپلود عکس حیوان آزمایشی: فایل PHP با پسوند jpg رد شود
- [ ] تست هم‌زمانی سقف ۳ حیوان ویزیت‌نشده (دو درخواست هم‌زمان) → دقیقاً ۳ ثبت شود
