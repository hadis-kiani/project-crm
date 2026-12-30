# ۰۲ — استقرار روی cPanel بدون SSH، نصاب وب، Cron و بکاپ

> این سند تضمین می‌کند که **هیچ مرحله‌ای از نصب، به‌روزرسانی، بکاپ و یادآور به SSH/Terminal نیاز نداشته باشد**.

---

## ۱. پیش‌نیازهای هاست (قابل بررسی در پنل cPanel)

| مورد | حداقل | محل بررسی در cPanel |
| --- | --- | --- |
| PHP | **8.1+** (توصیه 8.2) | `Select PHP Version` |
| Extensions | `openssl`, `pdo_mysql`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `gd`, `curl`, `zip` | `Select PHP Version → Extensions` |
| Apache | `mod_rewrite` فعال | پیش‌فرض cPanel |
| دیتابیس | MySQL 8.0+ یا MariaDB 10.6+،یک کاربر با تمام اختیارات (`ALL PRIVILEGES`) | `MySQL Databases` |
| ابزار آپلود | `File Manager → Upload → Zip → Extract` | File Manager |
| Cron | `Cron Jobs` (حداقل هر ۵ دقیقه؛ توصیه هر ۱ دقیقه) | `Cron Jobs` |
| حجم آپلود PHP | `upload_max_filesize ≥ 8M`, `post_max_size ≥ 10M`, `memory_limit ≥ 256M`, `max_execution_time ≥ 120` | `Select PHP Version → Options` یا `.user.ini` |

> **محدودیت‌هایی که اپ نباید به آن‌ها وابسته باشد:** `exec`, `shell_exec`, `proc_open`, `symlink`, `Redis`, `Supervisor`, `Node.js`, `Composer` در سرور، `php artisan storage:link`.

### فایل `.user.ini` (در صورت نیاز، از File Manager)

```ini
upload_max_filesize = 8M
post_max_size = 10M
memory_limit = 256M
max_execution_time = 120
display_errors = Off
log_errors = On
```

---

## ۲. ساختار فیزیکی روی هاست

### حالت الف (توصیه‌شده): Subdomain / Add-on Domain با DocumentRoot جدا

```text
/home/{cpanel_user}/
├── clinic_app/                     ← خارج از public_html (کد و storage امن‌اند)
│   ├── app/, bootstrap/, config/, database/, resources/, routes/, storage/, vendor/
│   ├── .env, install.lock, artisan
│   └── public/  ─────────────────────┐ DocumentRoot دامنه/clinic_sub
└── public_html/                     │
    ├── .htaccess                    │ ← قفل روت دامنه اصلی
    ├── index.html                   │ ← صفحه ایستا «دسترسی محدود»
    └── readme.txt                   └─ توضیح مسیر ورود مجاز (بدون لینک به اپ)
```

### حالت ب: فقط File Manager روی دامنه اصلی (بدون Add-on Domain)

```text
public_html/
├── .htaccess                       ← قفل روت + deny فایل‌های حساس
├── index.html                      ← صفحه قفل ایستا (بدون لینک)
└── {APP_SECRET_PATH}/              ← مثلاً `v9k2-care/`
    ├── index.php, .htaccess, build/, uploads/     ← محتویات public/
    └── _core/                      ← app/, bootstrap/, config/, database/, resources/, routes/, storage/, vendor/, .env, install.lock
        └── .htaccess               ← Deny from all
```

نصاب هر دو حالت را تشخیص می‌دهد: اگر `../bootstrap/app.php` وجود داشته باشد حالت الف، وگرنه `_core/bootstrap/app.php` را جستجو می‌کند. **در حالت ب، `index.php` مسیر `_core` را به‌درستی بارگذاری می‌کند و هیچ فایل کدی مستقیماً از مرورگر قابل خواندن نیست.**

---

## ۳. فایل‌های `.htaccess`

### ۳٫۱ `public_html/.htaccess` (قفل روت دامنه)

```apache
Options -Indexes -MultiViews
ServerSignature Off

# جلوگیری از دسترسی به فایل‌های حساس در روت
<FilesMatch "^(\.env|\.htaccess|\.user\.ini|composer\.(json|lock)|artisan|.*\.sql|.*\.zip|readme\.txt)$">
    Require all denied
</FilesMatch>

# نمایش صفحه قفل ایستا برای روت دامنه؛ مسیر مخفی CRM توسط RootGate رسیدگی می‌شود
DirectoryIndex index.html

<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "DENY"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
</IfModule>
```

### ۳٫۲ `public/.htaccess` (ورودی اپ)

```apache
Options -Indexes -MultiViews
<IfModule mod_rewrite.c>
    RewriteEngine On
    # مرورگر را به HTTPS هدایت می‌کند (پس از فعال‌سازی SSL رایگان cPanel)
    RewriteCond %{HTTPS} !=on
    RewriteCond %{HTTP:X-Forwarded-Proto} !https
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>

<FilesMatch "^(\.env|\.htaccess|\.user\.ini|.*\.sql|.*\.log|.*\.zip)$">
    Require all denied
</FilesMatch>

<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "DENY"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
</IfModule>
```

### ۳٫۳ `public/uploads/.htaccess` (ضد اجرای کد در عکس‌ها و بکاپ‌ها)

```apache
Options -Indexes -ExecCGI
AddHandler cgi-script .php .phtml .php3 .php4 .php5 .phar .pl .py .sh .cgi
<FilesMatch "\.(php|phtml|phar|pl|py|sh|cgi|sql|env|htaccess)$">
    Require all denied
</FilesMatch>
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
```

> بکاپ‌ها در `storage/app/backups` (خارج از `public`) نگهداری می‌شوند تا حتی از طریق مسیر عمومی قابل دانلود نباشند؛ دانلود آن‌ها تنها با مجوز `backups.download` و یک لینک موقت امضا‌شده ممکن است.

---

## ۴. نصاب تحت وب (`/install`)

نصاب یک مسیر مستقل با Controllers و View مخصوص است، **بدون نیاز به ورود کاربر**، اما فقط تا زمانی که `install.lock` وجود ندارد.

| گام | مسیر | اقدام | معیار پذیرش |
| --- | --- | --- | --- |
| ۱ | `GET /install` | نمایش پیش‌شرط‌ها | نسخه PHP، تمام افزونه‌ها، قابل‌نوشته بودن `.env`، `storage/`, `bootstrap/cache`, `public/uploads` بررسی و سبز/قرمز نمایش داده می‌شود |
| ۲ | `POST /install/database` | دریافت نام دیتابیس، کاربر، رمز، هاست، پیشوند جدول | اتصال PDO موفق + نسخه MySQL/MariaDB ≥ حداقل + ساخت `.env` با `APP_KEY` و `APP_URL` و `APP_PATH` |
| ۳ | `POST /install/finish` | فراخوانی `Artisan::call('migrate', ['--force'=>true])` و سیدرها، ساخت ادمین، نوشتن `install.lock` | جدول‌ها ساخته، نقش `super_admin` و تنظیمات پیش‌فرض (سقف ۳) و پروفایل وایت‌لیبل ایجاد، ادمین با رمز.hash ذخیره، `/install` از این پس **۴۰۳** |
| ۴ | `GET /install/health` | صفحه سلامت پس از نصب (فقط super_admin) | وضعیت DB، کش، uploads، زمان آخرین اجرای Cron، آخرین بکاپ |

**حفاظت نصاب:**
- وجود `install.lock` ⇒ هر درخواست به `/install*` با `403` رد می‌شود.
- CSRF الزامی، محدودیت تلاش (`throttle:5,1`)، و عدم نمایش جزئیات استثنا به کاربر (فقط پیام فارسی + لاگ محلی).
- رمز ادمین حداقل ۱۰ کاراکتر و با `Hash::make()` ذخیره می‌شود.
- **پس از نصب توصیه می‌شود فایل `install.lock` به‌صورت دستی بررسی شود و نصاب درون Migrationها یک‌بار سازگاریِ backward را بررسی کند.**

---

## ۵. به‌روزرسانی و اجرای مایگریشن از مرورگر

برای نصب نسخه جدید، کاربر بسته Zip جدید را استخراج می‌کند (فایل `.env` و `install.lock` و `public/uploads` را نگه می‌دارد)، سپس وارد پنل می‌شود:

1. مسیر `Admin → System → Migration` (فقط `super_admin` + CSRF + رمز تأییدعملیات) پیام «نسخه نصب‌شده ← نسخه بسته» را نمایش می‌دهد.
2. دکمه «اجرای به‌روزرسانی»:
   - **گام ۰:** بکاپ خودکار دیتابیس (Phase 6 `BackupService`) و ثبت در `system_backups`.
   - **گام ۱:** `Artisan::call('migrate', ['--force' => true])` داخل `try/catch` با ثبت خروجی در `audit_logs`.
   - **گام ۲:** `Artisan::call('config:clear')` و `Artisan::call('cache:clear')` (از طریق Artisan، نه Shell).
   - **گام ۳:** نمایش نتیجه و در صورت خطا، امکان «بازیابی از آخرین بکاپ» (فاز ۶).
3. اگر هاست اجازه اجرای طولانی (<120s) ندهد، مایگریشن‌ها باید خرد و در چند درخواست متوالی اجرا شوند (هر درخواست ≤ ۱ مایگریشن).

---

## ۶. وظایف Cron در cPanel

در پنل `Cron Jobs` یک خط زیر کافی است (هر ۱ دقیقه):

```bash
/usr/bin/php -d disable_functions= /home/{cpanel_user}/clinic_app/artisan schedule:run >> /dev/null 2>&1
```

> در برخی هاست‌ها مسیر PHP `/usr/local/bin/php` یا `opt/cpanel/ea-php82/root/usr/bin/php` است؛ مسیر دقیق در `Select PHP Version → PHP Information` نمایش داده می‌شود.

**زمان‌بندی‌های تعریف‌شده در `routes/console.php`:**

| فرکانس | کار | توضیح |
| --- | --- | --- |
| هر دقیقه | `schedule:run` → ارسال `reminders` با وضعیت `pending` و `send_at <= now` | یادآور نوبت و پیگیری حیوان ویزیت‌نشده |
| روزانه ۰۲:۰۰ | `backup:run` | بکاپ دیتابیس + فایل‌های آپلود، فشرده و ارسال به تلگرام/بله |
| روزانه ۰۳:۰۰ | `visits:reconcile` | تطبیق `clients.unvisited_animals_count` با تعداد واقعی |
| هفتگی یکشنبه ۰۴:۰۰ | `backups:prune` | حذف بکاپ‌های قدیمی‌تر از `backup_retention_days` |
| روزانه ۰۴:۰۰ | `logs:prune` | پاک‌سازی لاگ‌های قدیمی و `security_events` |

### جایگزین HTTP (برای هاست‌هایی که Cron CLI را مسدود می‌کنند)

مسیر `POST /system/cron/tick` با هدر `X-Cron-Token` (توکن تصادفی ذخیره‌شده در `.env` و قابل تنظیم در پنل) همان وظایف را اجرا می‌کند و با `throttle` محافظت می‌شود. کاربر می‌تواند در cPanel به‌جای فرمان CLI یک **Cron Job با `curl`** به آن مسیر بسازد یا از سرویس External Cron استفاده کند.

---

## ۷. بکاپ و ارسال به تلگرام / بله (بدون Shell)

### ۷٫۱ ساخت بکاپ در PHP خالص

`BackupService`:
1. `SHOW TABLES` و برای هر جدول `SHOW CREATE TABLE` + `SELECT` با `PDO::fetch(PDO::FETCH_NUM)` و نوشتن جریانی `INSERT` به فایل `.sql` (بدون بارگذاری کل جدول در حافظه).
2. فایل‌های `public/uploads/animals`, `clinics` و `.env` به ZipArchive اضافه می‌شوند.
3. بسته نهایی: `backup-{YYYY-MM-DD-HHMM}-{random}.zip` در `storage/app/backups`، با `hash_file('sha256')`.
4. مسیر سریع اختیاری: اگر `function_exists('exec')` و `mysqldump` موجود بود، از آن استفاده می‌شود؛ **اما نبود exec هیچ‌گاه نصب را ناموفق نمی‌کند**.

### ۷٫۲ ارسال به کانال‌ها

| کانال | متد Bot API | محدودیت و راهکار |
| --- | --- | --- |
| تلگرام | `POST https://api.telegram.org/bot{TOKEN}/sendDocument` (multipart/cURL) | حداکثر **۵۰ MB** برای فایل ارسالی توسط ربات؛ بکاپ‌ها با آستانه ۴۵ MB به قطعات `part01..partNN` تقسیم می‌شوند و پیام خلاصه شامل تعداد قطعات و checksum ارسال می‌گردد. |
| بله | `POST https://api.bale.ai/bot{TOKEN}/sendDocument` | مشابه؛ در صورت عدم پشتیبانی Multipart، ابتدا `sendMessage` با خلاصه و سپس ارسال فایل با `caption`؛ خطاها در `system_backups` و لاگ ثبت می‌شوند. |

پس از ارسال موفق، `status='sent'` و `sent_at` به‌روزرسانی و اعلان کوتاه «بکاپ موفق / ناموفق» برای مدیر ارسال می‌شود. در صورت شکست، `attempts` افزایش و تلاش مجدد در اجرای بعدی Cron (تا ۳ بار) انجام می‌شود.

### ۷٫۳ بازیابی (Restore)

از مسیر `Admin → System → Backups` (فقط `super_admin`): مشاهده لیست، دانلود امضا‌شده، و «بازیابی» با تأیید رمز و بکاپ پیش از بازیابی. بازیابی شامل اجرای دستورات SQL به‌صورت تراکنش‌محور (به‌ازای هر جدول) و بازگرداندن فایل‌های Zip است.

---

## ۸. بسته استقرار (Deployment Zip)

محتوای بسته‌ای که برای مشتری ارسال می‌شود:

```text
project-crm-v1.0.0.zip
├── app/, bootstrap/, config/, database/, resources/, routes/, storage/, vendor/
├── public/                  (index.php, .htaccess, build/, uploads/.htaccess)
├── .htaccess                (مخصوص روت public_html)
├── index.html               (صفحه قفل روت)
├── .env.example
├── install.lock.sample      (پس از نصب توسط نصاب ساخته می‌شود)
└── DEPLOY-FA.md             (راهنمای ۵ دقیقه‌ای فارسی)
```

**قواعد بسته‌بندی:** بدون `.git`، بدون `node_modules`، بدون تست‌ها و اسناد توسعه، بدون `.env` حاوی راز، بدون فایل‌های عکس نمونه بیماران.

---

## ۹. عیب‌یابی رایج

| نشانه | علت احتمالی | رفع |
| --- | --- | --- |
| صفحه ۵۰۰ پس از آپلود | `.env` نوشته نشده یا `APP_KEY` خالی | حذف `install.lock` و تکرار `/install` |
| خطای «مسیر یافت نشد» | `RewriteBase` نادرست در زیرپوشه | تنظیم `RewriteBase /{APP_PATH}/` در `public/.htaccess` |
| عکس آپلود نمی‌شود | `upload_max_filesize` یا نبود `gd` | تنظیم `.user.ini` و فعال‌سازی `gd` |
| Cron اجرا نمی‌شود | مسیر PHP اشتباه یا `disable_functions` | استفاده از مسیر `Select PHP Version` یا Cron HTTP با توکن |
| بکاپ ارسال نمی‌شود | توکن/چت‌آیدی نادرست یا حجم > ۵۰MB | دکمه «تست کانال» و تقسیم‌بندی خودکار قطعات |
| خطای SQL در نصب | کاربر دیتابیس اختیار `CREATE` ندارد | اعطای `ALL PRIVILEGES` در `MySQL Databases` |
