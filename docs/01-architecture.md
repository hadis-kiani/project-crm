# ۰۱ — معماری کلان و انتخاب پشته فناوری

> **مرجع نیازمندی:** `R-01`, `R-02`, `R-03`, `R-10` | **فازهای مرتبط:** P0, P1

---

## ۱. پشته فناوری پیشنهادی و دلیل انتخاب

### ۱.۱ مقایسه گزینه‌ها در بستر cPanel بدون SSH

| معیار | **PHP 8.1+ بومی (MVC سبک، بدون Composer)** ✅ | Laravel 10/11 (بسته‌بندی vendor) | Node.js / Next.js | WordPress + افزونه |
|---|---|---|---|---|
| نیاز به SSH/Terminal | **ندارد** | برای Composer/Artisan بومی دارد؛ نصاب وب جایگزین می‌شود | **دارد** (npm، pm2، startup) | ندارد |
| نصب از File Manager | **تک ZIP + مرورگر** | ZIP حجیم (~۳۰–۴۰ MB vendor) + مرورگر | عملاً ناممکن | ممکن |
| اجرای مایگریشن از مرورگر | **بومی و ساده** | نیاز به بازنویسی Artisan در وب | نیاز به ابزار جدا | بومی |
| Cron Job پنل cPanel | **فرمان PHP ساده** | `php artisan schedule:run` | ناممکن بدون SSH | wp-cron / Cron |
| مصرف منابع روی هاست اشتراکی | **بسیار کم (~۲–۴ MB/base)** | متوسط تا بالا | بالا | متوسط |
| سطح حمله و وابستگی‌ها | **حداقل** | زیاد (vendor) | زیاد | زیاد (افزونه‌ها) |
| انعطاف وایت‌لیبل و منطق اختصاصی | **کامل** | کامل | کامل | محدود |
| مناسب برای ایجنت‌های AI (شفافیت کد) | **بسیار بالا** | بالا | بالا | کم |

### ۱.۲ تصمیم نهایی (Tech Stack)

| لایه | انتخاب | دلیل |
|---|---|---|
| **زبان / ران‌تایم** | **PHP 8.1+ (توصیه 8.2)**، بدون Composer در ران‌تایم | cPanel MultiPHP Manager به‌صورت گرافیکی نسخه PHP را تغییر می‌دهد؛ PHP در تمام هاست‌های اشتراکی available است؛ حذف Composer یعنی حذف نیاز به SSH و کاهش حجم بسته |
| **الگوی معماری** | **MVC سفارشی سبک (Front Controller + Router)** | کنترل کامل بر `.htaccess`، نصاب وب، و مسیرهای امن؛ بدون سربار فریم‌ورک |
| **پایگاه داده** | **MySQL 5.7+ / MariaDB 10.4+** با InnoDB و `utf8mb4_unicode_ci` | سازگاری حداکثر با پنل cPanel؛ تراکنش و FK؛ از ویژگی‌های انحصاری MySQL 8 پرهیز می‌شود |
| **دسترسی DB** | **PDOبا `ATTR_EMULATE_PREPARES => false`** | جلوگیری قطعی از SQL Injection و پشتیبانی از تراکنش/قفل (`FOR UPDATE`) |
| **رابط کاربری** | **HTML5 + Bootstrap 5 (فایل استاتیک محلی) + Vanilla JS + RTL** | بدون مرحله Build/Node؛ سازگار با وایت‌لیبل؛ بارگذاری سریع |
| **تقویم** | **کتابخانهinternal php `JalaliCalendar` + `Flatpickr` استاتیک (در صورت نیاز)** | تبدیل شمسی↔میلادی بدون وابستگی خارجی؛ ذخیرهٔ واحد میلادی در DB |
| **آپلود عکس** | **GD extension (یا Fallback امن مبتنی بر MIME + Job Safe)** | ویرایش/تبدیل به WebP، ساختThumbnail، محدودسازی ابعاد و حجم |
| **ایمیل / اعلان** | **cPanel Sendmail/PHPMailer-free `mail()` + Telegram/Bale Bot API (cURL)** | بدون سرویس واسط؛ ارسال مستقیم از PHP |
| **Cron** | **Cron Job پنل cPanel → `php /home/<user>/public_html/cliniccrm/cli/cron.php --job=... --key=...`** | بدون SSH؛ تمام زمان‌بندی‌ها در UI پنل cPanel تعریف می‌شود |
| **تست (توسعه فقط)** | **PHPUnit 10 (ابزار dev، خارج از بسته استقرار)** | حلقه TDD تسک‌ها را قابل اجرا می‌سازد، بدون آلوده‌سازی production |

> **چرا Laravel انتخاب نشد؟** هرچند Laravel قدرتمند است، اجرای Artisan migrations، Composer install و cache commands در هاست بدون SSH اصطکاک جدی ایجاد می‌کند و نسخهٔ وب‌محور آن عملاً به بازنویسی بخش بزرگی از چرخهٔ فریم‌ورک نیاز دارد. معماری بومی PHP با همان الگوی لایه‌ای (Router → Controller → Service → Repository → Model) تمام قابلیت‌های لازم را با **صفر وابستگی ران‌تایم** و **نصب ۱۰۰٪ مرورگری** فراهم می‌کند.

---

## ۲. نمای کلی معماری (Layered Architecture)

```mermaid
flowchart TB
    subgraph Browser["مرورگر (RTL / فارسی)"]
        UI_CUST["پنل مشتری<br/>مودال ثبت حیوان"]
        UI_STAFF["پنل پزشک / منشی / مدیر"]
        UI_INST["نصاب تحت وب /install"]
    end

    subgraph Public["public_html (Document Root)"]
        HTA[".htaccess<br/>Rewrite + Host Lock + Headers"]
        IDX["index.php<br/>Front Controller"]
        ASSETS["assets/ (CSS/JS/IMG static)"]
        UPLOADS["uploads/ (غیرقابل اجرا)"]
        CLI["cli/cron.php"]
    end

    subgraph App["cliniccrm/ (خارج از Document Root توصیه می‌شود)"]
        ROUTER["Core/Router"]
        AUTH["Core/Auth + RBAC + CSRF"]
        CTRL["Controllers"]
        SVC["Services (قوانین کسب‌وکار)<br/>AnimalPolicy · BookingEngine · VisitService<br/>BackupService · SettingsService"]
        REPO["Repositories / PDO Gateway"]
        HELP["Helpers: JalaliCalendar · Validator · Uploader · Telemetry"]
        MIGR["migrations/ + install/"]
        VIEW["views/ (PHP Templates)"]
        CONFIG["config.php (تولیدشده توسط نصاب)"]
    end

    subgraph Data["داده و سرویس‌های خارجی"]
        DB[("MySQL / MariaDB<br/>InnoDB utf8mb4")]
        FS["storage/ (بکاپ، لاگ، عکس)"]
        EXT["Telegram / Bale Bot API<br/>SMS Gateway (اختیاری)"]
    end

    UI_CUST --> HTA
    UI_STAFF --> HTA
    UI_INST --> HTA
    HTA --> IDX --> ROUTER --> AUTH --> CTRL --> SVC --> REPO --> DB
    CTRL --> VIEW
    SVC --> HELP
    SVC --> FS
    SVC -.->|cURL| EXT
    CLI --> SVC
    ASSETS -.-> UI_CUST
    UPLOADS -.-> UI_STAFF
    CONFIG -.-> ROUTER
```

> **قانون مهم استقرار:** در cPanel، تنها پوشهٔ `public_html` قابل دسترس از وب است. کد و تنظیمات حساس (`config.php`، `storage/`، `migrations/`) در مسیر `public_html/cliniccrm/` (یا ترجیحاً `../cliniccrm_private/` در صورت دسترسی File Manager به سطح بالای public_html) قرار می‌گیرد و با `.htaccess` کاملاً مسدود است.

---

## ۳. ساختار پوشه‌بندی بسته استقرار

```
project-crm/
├── README.md                          # معرفی کوتاه و لینک اسناد
├── docs/                              # تمام اسناد Markdown (این مجموعه)
│   ├── README.md
│   ├── 00-roadmap.md
│   ├── 01-architecture.md
│   ├── 02-database.md
│   ├── 03-security-deployment.md
│   ├── 04-settings-white-label.md
│   ├── 05-api-and-roles.md
│   ├── templates/atomic-task-template.md
│   └── phase-0.md … phase-9.md
├── database/
│   └── schema.sql                     # DDL کامل ( پایه نصاب تحت وب )
├── public_html/                       # محتوی قابل آپلود به Document Root
│   ├── .htaccess                      # Rewrite / Host Lock / Security Headers
│   ├── index.php                      # Front Controller

│   ├── assets/
│   │   ├── css/  (bootstrap.min.css, app.css, rtl.css, whitelabel.css)
│   │   ├── js/   (bootstrap.bundle.min.js, app.js, jalali.js, modal-animal.js)
│   │   └── img/  (logo-default.svg, favicon.ico)
│   ├── uploads/                       # عکس حیوانات (دسترسی اجرا مسدود)
│   │   ├── .htaccess
│   │   └── animals/
│   └── install/
│       ├── index.php                  # نصاب مرحله‌ای تحت وب
│       └── assets/
├── cliniccrm/                         # کد برنامه (خارج از مسیر مستقیم وب)
│   ├── config/
│   │   ├── config.example.php
│   │   └── config.php                 # توسط نصاب ساخته می‌شود (منبع Credentials)
│   ├── core/
│   │   ├── App.php, Router.php, Request.php, Response.php
│   │   ├── Database.php, Model.php, MigrationRunner.php
│   │   ├── Auth.php, Rbac.php, Csrf.php, RateLimiter.php
│   │   ├── Validator.php, Uploader.php, JalaliCalendar.php
│   │   ├── Settings.php, Logger.php, View.php
│   ├── controllers/
│   │   ├── AuthController.php, CustomerController.php, AnimalController.php
│   │   ├── AppointmentController.php, VisitController.php, InvoiceController.php
│   │   ├── SettingsController.php, BackupController.php, InstallController.php
│   ├── services/
│   │   ├── AnimalPolicyService.php    # سقف حیوان ویزیت‌نشده + وضعیت
│   │   ├── BookingService.php         # بافر استراحت + جلوگیری تداخل
│   │   ├── VisitService.php           # تبدیل وضعیت حیوان در تراکنش
│   │   ├── SettingsService.php, WhiteLabelService.php
│   │   ├── BackupService.php, MessengerService.php, CronService.php
│   ├── views/
│   │   ├── layouts/  (app.php, auth.php, install.php)
│   │   ├── customer/ (animals/index.php, animals/modal.php, appointments/)
│   │   ├── staff/, admin/, emails/
│   ├── migrations/                    # فایل‌های SQL نسخه‌ای (V001...V0xx)
│   ├── cli/
│   │   ├── cron.php                   # نقطه ورود Cron Job cPanel
│   │   └── migrate.php                # فقط برای توسعه محلی؛ وب‌مigration در نصاب
│   ├── storage/
│   │   ├── backups/, logs/, cache/, installed.lock
│   └── tests/                         # PHPUnit (توسعه، در بسته production حذف می‌شود)
└── scripts/
    └── package-release.sh             # ساخت ZIP استقرار بدون فایل‌های توسعه
```

---

## ۴. جریان درخواست (Request Lifecycle)

1. **Host Lock (`.htaccess`):** بررسی `HTTP_HOST` در برابر لیست مجاز تنظیم‌شده؛ اگر قفل فعال و Host مطابقت نداشت → `403 Forbidden` (پاسخ پویا توسط `index.php` و با ثبت در `audit_logs`).
2. **Front Controller (`index.php`):** بارگذاری `config.php`، راه‌اندازی جلسه امن، بررسی نصب (`installed.lock`)، مسیر به Router.
3. **Router:** تطابق `METHOD + PATH`؛ بارگذاری `Middleware`ها به ترتیب: `SecurityHeaders → Csrf → Auth → Rbac → RateLimit`.
4. **Controller:** اعتبارسنجی ورودی (`Validator`)، فراخوانی `Service` مربوطه.
5. **Service:** اجرای قوانین کسب‌وکار درون `Transaction` (مثلاً سقف ۳ حیوان ویزیت‌نشده یا تبدیل وضعیت در هنگام ویزیت).
6. **Repository / PDO:** کوئری‌های پارامتره‌شده، استفاده از ایندکس‌ها، قفل‌های `FOR UPDATE` در نقاط بحرانی.
7. **Response:** رندر View (RTL) یا JSON (برای مودال/AJAX) + ثبت `audit_logs` در عملیات حساس.

---

## ۵. اصول طراحی و بهینه‌سازی برای هاست اشتراکی

| اصل | پیاده‌سازی |
|---|---|
| **کوئری سبک** | تمام فهرست‌ها صفحه‌بندی‌شده (`LIMIT` + ایندکس ترکیبی)، از `SELECT *` پرهیز، `COUNT` جداگانه و کش‌شده |
| **جلوگیری از N+1** | `JOIN` برای نمایش نام مشتری/پزشک در لیست حیوانات و نوبت‌ها |
| **تراکنش کوتاه** | قفل تنها روی ردیف مشتری (`SELECT ... FOR UPDATE`) و بلافاصله `COMMIT`؛ هرگز عملیات فایل/HTTP داخل تراکنش DB |
| **آپلود امن** | ذخیره خارج از مسیر اجرا، نام تصادفی، بررسی MIME واقعی، محدودیت ۲ MB، تبدیل به WebP،Thumbnail |
| **حافظه کم** | `memory_limit` پیشنهادی 128 MB؛ بکاپ با جریان خواندن (streaming) و محدودیت ۴۵ MB برای ارسال تلگرام |
| **بدون وابستگی خارجی اجباری** | تمام کتابخانه‌ها (Bootstrap، تقویم) به‌صورت فایل استاتیک محلی داخل بسته |
| **سازگاری PHP/MySQL** | بدون `match` پیشرفته در مسیرهای حساس؟ PHP 8.1 OK؛ بدون ویژگی‌های انحصاری MySQL 8 |
| **لاگ‌گذاری کم‌حجم** | چرخش خودکار لاگ‌ها در `storage/logs`، پاک‌سازی در Cron هفتگی |

---

## ۶. استراتژی نصب و ارتقا (بدون SSH)

```
[1] آپلود ZIP در cPanel → File Manager → Extract
[2] ساخت دیتابیس و کاربر در cPanel → MySQL Databases
[3] باز کردن https://domain.tld/install در مرورگر
[4] نصاب: بررسی PHP Extensions (pdo_mysql, gd, curl, mbstring, json)
          ← دریافت اطلاعات DB ← اجرای database/schema.sql ← ساخت config.php
          ← ایجاد super_admin ← ساخت installed.lock ← قفل نصاب
[5] تنظیم Cron Jobs در پنل cPanel (دستور آماده در پنل مدیریت نمایش داده می‌شود)
[6] ارتقا: آپلود فایل‌های نسخه جدید ← باز کردن /install/upgrade.php
           ← MigrationRunner فایل‌های Vxxx را بر اساس جدول schema_migrations اجرا می‌کند
```

جزئیات امنیتی و دیاگرام کامل نصاب در `docs/03-security-deployment.md` و تسک‌های اتمیک آن در `docs/phase-1.md` آمده است.
