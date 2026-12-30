# ۰۰ — معماری کلان و انتخاب پشته فناوری

## ۱) قید استقرار و اثر آن بر معماری

محیط هدف: **هاست اشتراکی cPanel بدون دسترسی SSH/Terminal**؛ نصب فقط با File Manager و مرورگر.
محدودیت‌های رایج این محیط: نسخه PHP محدود به انتخاب‌های پنل (معمولاً 7.4 تا 8.3)، حافظه
`memory_limit` حدود 256M، نبود `exec/shell_exec` و `mysqldump`، نبود دیمون صف و WebSocket،
عدم امکان `composer install` و بیلد فرانت‌اند روی سرور، کرون فقط از طریق Cron Jobs پنل.

نتیجه معماری: **Zero-Dependency Vanilla PHP** — هیچ پکیج خارجی، هیچ مرحله بیلد، هیچ artisan.

## ۲) مقایسه گزینه‌ها و تصمیم

| معیار | **Vanilla PHP + PDO (انتخاب‌شده)** | Laravel | CodeIgniter ۴ |
|---|---|---|---|
| نصب بدون SSH | ✅ فقط آپلود ZIP + نصاب وب | ⚠️ آپلود vendor آماده یا Composer روی ماشین توسعه؛ ریسک ناسازگاری نسخه PHP هاست | ✅ مشابه Vanilla (vendor سبک) |
| حجم بسته انتشار | ~ چند MB | ده‌ها تا صدها MB (vendor) | ~ چند MB |
| مایگریشن دیتابیس | ✅ `install.php` تحت وب (schema.sql) | ⚠️ نیازمند اجرای artisan یا هک روت وب برای migrate | ⚠️ CLI اغلب غیرفعال؛ نیازمند روت وب سفارشی |
| کرون/صف/بکاپ بدون شل | ✅ PHP خالص (دامپ با SELECT) | ⚠️ scheduler نیازمند cron سیستمی؛ روی cPanel قابل تنظیم ولی وابسته به مسیر php پنل | ✅ مشابه |
| آپدیت در آینده | ✅ جایگزینی فایل‌ها + مایگریشن وب | ⚠️ composer update بدون SSH عملاً ناممکن | ⚠️ آپلود دستی vendor |
| هزینه توسعه/نگهداری | متوسط (فریم‌ورک میکرو دست‌ساز ولی کنترل کامل) | کم در شروع، **زیاد روی اشتراکی** | کم تا متوسط |
| ریسک امنیتی | کنترل کامل روی سطح حمله کوچک | سطح حمله بزرگ‌تر (vendor) | متوسط |

**تصمیم:** Vanilla PHP 8.1+ با یک میکروفریم‌ورک داخلی چندلایه (Router / Controller / Service / View).
CodeIgniter گزینه دوم است و در صورت نیاز سازمانی (تیم توسعه بزرگ‌تر) قابل مهاجرت است چون لایه‌بندی
ما شبیه MVC استاندارد است. Node.js/Docker به‌دلیل نبود SSH و پروکسی روی اشتراکی **رد** می‌شوند.

## ۳) نمای کلان (High-Level Architecture)

```
┌──────────────────────── cPanel / Apache + mod_rewrite ────────────────────────┐
│  public_html (DocumentRoot)                                                    │
│   .htaccess ──► همه درخواست‌ها (به‌جز فایل‌های موجود) به index.php             │
│   index.php ──► app/bootstrap.php ──► Router ──► Controller ──► Service ──► PDO │
│   install.php (نصاب وب، قفل‌شونده)      cron.php (توکن‌دار، بکاپ/یادآور)      │
│   assets/ (CSS/JS دستی، بدون بیلد)     uploads/animals/ (بدون اجرای PHP)     │
│   app/  (deny در .htaccess: Core/ Controllers/ Views/ + config.local.php)     │
│   storage/backups/ (deny)               database/schema.*.sql                 │
└──────────────────────────────────┬────────────────────────────────────────────┘
                                   │ PDO (PreparedStatements)
                       MySQL (utf8mb4, InnoDB)  ←  SQLite فقط توسعه/دمو
                                   │
          Cron (cPanel):  php cron/cli.php backup | reminders   (یا wget روی cron.php?token=)
                                   │
              Telegram Bot API / Bale Bot API  (curl؛ fallback: stream با context SSL)
```

### لایه‌ها و مسئولیت‌ها

- **Front Controller** (`index.php`): تنها نقطه ورود وب؛ بقیه مسیرها با rewrite به آن می‌رسند.
- **Router** (`app/Core/Router.php`): نگاشت `Method + Path` به کنترلر/اکشن؛ پارامترهای پویا (`{id}`).
- **Controller**: خواندن ورودی، اعتبارسنجی، CSRF، فراخوانی Service، انتخاب View/Redirect. بدون منطق دامنه.
- **Service** (`app/Core/*Service.php`): منطق کسب‌وکار قابل تست مستقل از HTTP (سقف حیوان ویزیت‌نشده،
  تداخل نوبت با بافر، تغییر وضعیت ویزیت، بکاپ/یادآور). تست‌های خودکار مستقیماً این لایه را صدا می‌زنند.
- **PDO Repository**: کوئری‌های آماده (Prepared)؛ ایندکس‌ها طبق `01-database.md`.
- **View**: قالب‌های PHP با `e()` (escape) اجباری؛ لی‌آوت RTL، هدر/فوتر و مودال‌ها Partial هستند.

آفلاین‌بودن: CSS/JS و فونت در خود بسته‌اند (فونت از CDN با فال‌بک سیستم؛ هیچ وابستگی به CDN برای کارکرد).

## ۴) ساختار پوشه‌ها (بسته انتشار = ریشه پروژه)

```
index.php                 ← Front Controller
install.php               ← ویزارد ۵ مرحله‌ای نصب تحت وب (پس از نصب: قفل با install.lock)
cron.php                  ← اندپوینت کرون تحت وب (توکن‌دار) برای هاست‌هایی که مسیر CLI ندارند
.htaccess                 ← rewrite + هدرهای امنیتی + deny مسیرهای حساس
app/
  bootstrap.php           ← autoload دستی، کانفیگ، سشن، polyfillهای mb_* در صورت نبود افزونه
  config.local.php        ← ساخته‌شده توسط نصاب (gitignore شده؛ در .htaccess مسدود)
  Core/                   ← Router, Database, Auth, Csrf, View, Jalali, Settings, Validator,
                            Audit, UploadService, AnimalService, AppointmentService,
                            VisitService, BackupService, ReminderService, HttpClient, Installer
                            (منطق مشترک نصاب: ویزارد، CLI و تست‌ها)
  Controllers/            ← Auth, Dashboard, Customer, Animal, Appointment, Visit, Settings, Backup
  Views/                  ← layout + auth/ animals/ customers/ appointments/ visits/ settings/ backups/
assets/css/app.css  assets/js/app.js
uploads/animals/          ← عکس حیوانات (.htaccess: ممنوعیت اجرای اسکریپت)
storage/backups/          ← فایل بکاپ (deny)   storage/database.sqlite (فقط dev)
database/schema.mysql.sql, schema.sqlite.sql
cron/cli.php              ← ورودی CLI کرون: php cron/cli.php backup|reminders
scripts/package-cpanel.sh ← ساخت ZIP انتشار
scripts/install-cli.php   ← نصب غیرتعاملی (CI/اتوماسیون/لوکال): php scripts/install-cli.php --help
scripts/smoke-web-install.sh ← تست سرتاسری ویزارد نصاب + CLI روی php -S و curl
tests/run.php             ← تست‌های CLI هسته روی SQLite موقت
tests/installer.php       ← تست‌های نصاب (روی ریشه موقت + SQLite)
.github/workflows/        ← CI (ci.yml) و انتشار (release.yml) روی GitHub Actions
docs/                     ← همین مستندات (در ZIP انتشار و در وب مسدود می‌شوند)
```

> اگر هاست اجازه دهد یک سطح بالاتر از `public_html` در دسترس باشد، می‌توان `app/` و `storage/` را
> بیرون DocumentRoot گذاشت؛ معماری هر دو حالت را پشتیبانی می‌کند (مسیرها نسبت به `app/bootstrap.php`
> محاسبه می‌شوند) ولی حالت پیش‌فرض (همه داخل public_html + deny در htaccess) برای همه هاست‌های اشتراکی کار می‌کند.

## ۵) امنیت (خلاصه — چک‌لیست کامل در phase-6)

- رمزها: `password_hash(PASSWORD_DEFAULT)`؛ سشن: `HttpOnly + SameSite=Lax` و `session_regenerate_id` پس از ورود.
- CSRF توکن در هر فرم؛ Prepared Statement در همه کوئری‌ها؛ خروجی‌ها با `htmlspecialchars` (`e()`).
- محدودسازی تلاش ورود (`login_attempts`) + قفل موقت؛ لاگ حسابرسی (`audit_logs`) برای رخدادهای حساس.
- آپلود عکس: سفیدلیست پسوند و MIME واقعی (`getimagesize`)، سقف حجم از تنظیمات، نام تصادفی،
  مسیر `uploads/` با `php_flag engine off` و deny اسکریپت؛ تغییر سایز با GD در صورت موجود بودن.
- هدرها: `X-Content-Type-Options: nosniff`، `X-Frame-Options: SAMEORIGIN`، `Referrer-Policy`.
- فایل‌های حساس (`app/config.local.php`, `storage/`, `database/`, `docs/`, `tests/`) با `.htaccess` مسدودند.
- توکن کرون و توکن تلگرام/بله فقط در کانفیگ سرور؛ توکن‌ها در UI ماسک‌شده نمایش داده می‌شوند.
- نصاب: پس از نصب قفل می‌شود؛ حذف `install.lock` توسط مدیر برای نصب مجدد لازم است (لاگ می‌شود).

## ۶) کارایی روی هاست اشتراکی

- ایندکس روی همه FKها و ستون‌های فیلتر پرتکرار (`animals.customer_id`, `visits.animal_id`,
  `appointments.doctor_id+starts_at` …)؛ وضعیت ویزیت حیوان با ستون نگهداری‌شده `has_completed_visit`
  (به‌روزرسانی تراکنشی در VisitService) تا لیست حیوانات بدون JOIN سنگین فیلتر شود.
- Pagination سمت سرور در لیست‌ها؛ کوئری N+1 ممنوع (JOIN/LAZY-load کنترل‌شده در Service).
- بدون بیلد فرانت و بدون درخواست خارجی در مسیر بحرانی؛ CSS/JS یک فایل تجمیع‌شده هر کدام.
- بکاپ با دامپ جریانی (Stream) سطر‌به‌سطر، مناسب حافظه 256M؛ فشرده‌سازی gzip/zip.

## ۷) کرون و بکاپ بدون شل

- روش اول (ترجیحی): Cron Job پنل با دستور `php /home/USER/public_html/cron/cli.php backup` (مسیر php در cPanel از MultiPHP Manager مشخص می‌شود).
- روش دوم: `wget -qO- "https://domain/cron.php?token=SECRET&task=backup"` (توکن از تنظیمات/کانفیگ).
- بکاپ: دامپ SQL با PDO (به‌جای mysqldump که روی اشتراکی در دسترس نیست) + آرشیو؛ ارسال به تلگرام/بله
  با Bot API؛ نتیجه در `backup_logs`. نگه‌داری N بکاپ اخیر محلی قابل تنظیم در تنظیمات.

## ۸) تقویم و زمان

ذخیره‌سازی همیشه **میلادی** (`DATE/DATETIME` در MySQL)؛ نمایش/ورود UI برحسب تنظیم کلینیک:
شمسی (پیش‌فرض)، میلادی، یا هر دو. تبدیل در `Jalali.php` (الگوریتم 33‌ساله) با تست بردارهای معلوم
(1403-01-01 = 2024-03-20 و …). منطقه زمانی سرور از تنظیمات (`timezone` پیش‌فرض Asia/Tehran).

## ۹) وایت‌لیبل و قفل روت دامنه

- وایت‌لیبل: نام کلینیک، لوگو، رنگ اصلی، متن فوتر؛ نام/برند سامانه پیش‌فرض فقط وقتی
  `whitelabel_enabled=0` نمایش داده می‌شود.
- قفل روت دامنه (`site_lock_enabled` + `panel_path`): ریشه دامنه صفحه خنثی/قفل نشان می‌دهد و
  پنل فقط از مسیر ورود تنظیم‌شده (مثلاً `/panel-x7k2`) در دسترس است؛ گام‌به‌گام در phase-6.

## ۱۰) تصمیم‌های ثبت‌شده (ADR خلاصه)

- ADR-1: حذف Laravel به‌خاطر قید بدون SSH (بند ۲).
- ADR-2: وضعیت ویزیت = مشتق از وجود ویزیت تکمیل‌شده پزشک؛ ستون `has_completed_visit` برای کارایی،
  با منبع حقیقت خودِ جدول `visits` و بازبینی کرون (phase-2/5).
- ADR-3: سقف حیوان ویزیت‌نشده در سرور با تراکنش + قفل ردیفی مشتری اعمال می‌شود (نه فقط UI).
- ADR-4: بکاپ PHP خالص به‌جای mysqldump.
- ADR-5: یک کدبیس برای MySQL (تولید) و SQLite (توسعه/تست) با PDO؛ اسکیماهای موازی در `database/`.
