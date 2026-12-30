# ۰۰ — معماری کلان و پشته فناوری

> نگارش: ۱٫۰ | وضعیت: تصویب‌شده (گام نخست) | زبان سند: فارسی (RTL)

---

## ۱. پیش‌زمینه، دامنه و دسته‌بندی نیازمندی‌ها

سامانه یک **CRM کلینیک دامپزشکی** است که توسط پرسنل (مدیر، پزشک، پذیرش، حسابداری) و با مشارکت محدود مشتریان (ثبت حیوان جدید) استفاده می‌شود. نیازمندی‌ها در هشت حوزه تخصصی دسته‌بندی شده‌اند تا هیچ‌یک از بندها در فازبندی گم نشود:

| کد حوزه | حوزه | بندهای کلیدی |
| --- | --- | --- |
| `D` | Deployment & Hosting | cPanel بدون SSH، `.htaccess`، نصاب تحت وب، مایگریشن از مرورگر، Cron Job، ساختار پوشه‌بندی بهینه |
| `A` | احراز هویت و دسترسی | نقش‌ها و مجوزها، **قفل دسترسی از روت دامنه**، لاگ ممیزی |
| `C` | مشتریان و حیوانات | **مودال ثبت حیوان توسط مشتری** (اطلاعات، حساسیت‌ها، آپلود عکس)، **وضعیت «ویزیت‌نشده» و تمایز بصری کامل** |
| `L` | محدودیت‌ها و تنظیمات | **تعیین سقف حیوان ویزیت‌نشده برای هر مشتری از تنظیمات** (پیش‌فرض ۳)، تنظیمات سراسری |
| `S` | نوبت‌دهی و تقویم | **تقویم شمسی/میلادی**، **بافر استراحت بین نوبت‌ها**، جلوگیری از تداخل |
| `V` | ویزیت و پرونده پزشکی | ثبت ویزیت، تبدیل وضعیت حیوان، حساسیت‌ها، تاریخچه، تجویز |
| `W` | وایت‌لیبل و شخصی‌سازی | **حالت وایت‌لیبل** (نام، لوگو، رنگ، فوتر، امضای پیام‌ها) |
| `N` | اعلان، بکاپ و نگهداری | **یادآورها**، **بکاپ و ارسال به تلگرام/بله**، پاک‌سازی و بازیابی |

شماره‌گذاری یکتای نیازمندی‌ها (`R-01` … `R-25`) و نگاشت آن‌ها به تسک‌ها در [`90-traceability.md`](90-traceability.md) آمده است.

---

## ۲. پشته فناوری پیشنهادی و دلیل انتخاب

| لایه | انتخاب | دلیل سازگاری با cPanel بدون SSH |
| --- | --- | --- |
| زبان / Framework | **PHP 8.1+ / Laravel 10 LTS** | پشتیبانی پیش‌فرض تقریباً تمام هاست‌های cPanel، امنیت و ORM قدرتمند، Artisan قابل فراخوانی از داخل PHP (`Artisan::call`) برای نصاب وب، مستندات گسترده، بدون نیاز به ترمینال در زمان اجرا. Laravel 10 با PHP 8.1 کار می‌کند (برخلاف نسخه ۱۱ که PHP 8.2+ می‌خواهد)؛ بنابراین دامنه کاربری گسترده‌تری روی هاست اشتراکی دارد. |
| دیتابیس | **MySQL 8.0 / MariaDB 10.6+** (`utf8mb4_unicode_ci`, InnoDB) | موجود در همه بسته‌های cPanel، پشتیبانی از تراکنش و `SELECT ... FOR UPDATE` برای سقف و تداخل نوبت، ایندکس‌گذاری کامل، بکاپ‌پذیری آسان. |
| رابط کاربری | **Blade + Alpine.js + Tailwind CSS (کامپایل‌شده و Commit‌شده)** | بدون مرحله ساخت در سرور (Node لازم نیست)، RTL و مودال‌سازی سبک با Alpine، حجم کم، قابل سرویس‌دهی کاملاً ایستا از `public/`. |
| تقویم | **`morilog/jalali` (Pure PHP) + Flatpickr (JS، در مخزن)** | تبدیل شمسی/میلادی بدون وابستگی به افزونه `intl` که گاهی روی cPanel غیرفعال است؛ ذخیره همیشه میلادی/UTC. |
| آپلود عکس | **GD (`gd` extension) + سیستم‌فایل محلی `public/uploads`** | GD تقریباً همیشه فعال است؛ بازنویسی تصویر، ساخت تامبنیل و حذف EXIF بدون ImageMagick/SSH؛ **بدون نیاز به `php artisan storage:link`** (symlink اغلب در cPanel ممنوع است). |
| کش / Session | **فایل یا دیتابیس** (اختیاری Redis) | پیش‌فرض روی فایل/DB کار می‌کند تا نصب Redis الزامی نباشد. |
| صف / کارهای پس‌زمینه | **Cron Job cPanel → `php artisan schedule:run`** + مسیر HTTP محافظت‌شده با توکن | بدون Supervisor/Queue Worker دائمی؛ جایگزین HTTP برای هاست‌هایی که Cron CLI را محدود می‌کنند. |
| بکاپ | **PHP خالص (PDO + ZipArchive)** با مسیر سریع اختیاری `mysqldump` | `exec`/`shell_exec` معمولاً در `disable_functions` قرار دارند؛ بکاپ نباید به Shell وابسته باشد. |
| اعلان | **Telegram Bot API / Bale Bot API (HTTPS via cURL)** | بدون Subdomain و بدون تنظیمات DNS پیچیده و بدون SMTP الزامی؛ برای یادآور و ارسال فایل بکاپ مناسب است. |
| تست | **PHPUnit / Pest (SQLite یا MySQL محلی)** + GitHub Actions | توسعه و تست محلی/CI، اجرای تست روی هاست اشتراکی لازم نیست. |

### چرا از Node.js / Docker / Next.js / فرآیندهای دائمی صرف‌نظر شد

cPanel اشتراکی معمولاً امکان نصب پکیج، اجرای `npm`, بالا آوردن کانتینر، یا نگه‌داشتن فرآیند پس‌زمینه (PM2، Worker) را بدون SSH فراهم نمی‌کند و محدودیت `open_basedir` و `disable_functions` دارد. معماری PHP/Laravel تک‌پروسه و مبتنی بر درخواست HTTP + Cron، **تنها گزینه‌ای است که با آپلود فایل از File Manager و چند کلیک در پنل کار می‌کند**.

### بازنویسی تصویر و فشرده‌سازی در زمان توسعه

`composer install`، `npm run build` و تست‌ها فقط در محیط توسعه/CI اجرا می‌شوند. خروجی نهایی شامل `vendor/` و `public/build/` (و فایل Zip استقرار) است تا در هاست هیچ ابزار خط فرمانی لازم نباشد.

---

## ۳. معماری لایه‌ای

```mermaid
flowchart TB
    subgraph Browser["مرورگر (RTL / فارسی)"]
        UI["Blade Views + Alpine.js<br/>مودال ثبت حیوان · تقویم دوگانه · پنل تنظیمات"]
    end

    subgraph CP["cPanel / وب‌سرور (Apache + mod_rewrite)"]
        ROOT[".htaccess روت دامنه<br/>صفحه قفل ایستا"]
        PUB["public/index.php + .htaccess"]
        ROOT -->|"مسیر مجاز و رمز دروازه"| PUB
    end

    subgraph APP["لایه‌های Laravel"]
        MW["Middleware: RootGate · Auth · RBAC · CSRF · Throttle · WhiteLabel"]
        CTRL["Controllers (HTTP)<br/>Client · Animal · Appointment · Visit · Setting · Install"]
        FORM["FormRequests (اعتبارسنجی فارسی)"]
        SVC["Services (منطق اتمیک)<br/>UnvisitedLimitService · VisitStateService<br/>SlotBookingService · BackupService · NotifyService"]
        MODEL["Models / Eloquent + Query Scopes"]
    end

    subgraph DATA["زیرسازی"]
        DB[("MySQL / MariaDB<br/>InnoDB · utf8mb4")]
        FS[("public/uploads/<br/>عکس‌ها، بکاپ، لوگو")]
        EXT["Telegram / Bale Bot API"]
    end

    CRON["cPanel Cron<br/>schedule:run"] --> SVC
    UI --> ROOT
    PUB --> MW --> CTRL --> FORM --> SVC --> MODEL --> DB
    SVC --> FS
    SVC --> EXT
```

### اصول حاکم بر لایه‌ها

1. **منطق کسب‌وکار در Service است، نه Controller و نه Model.** تمام عملیاتی که نیاز به تراکنش/قفل دارند (`ثبت حیوان با رعایت سقف`، `تبدیل وضعیت ویزیت`، `رزرو نوبت با بافر`) در یک Service و یک `DB::transaction` قرار می‌گیرند.
2. **وضعیت «ویزیت‌نشده» مشتق از وجود ویزیت است، نه تخمینی.** تنها نقطه تغییر آن `VisitStateService::markVisited()` است تا از انحراف شمارنده جلوگیری شود؛ یک Cron روزانهنیز تطبیق (Reconcile) می‌کند.
3. **همه تاریخ‌ها در DB میلادی/UTC ذخیره شده و فقط در لایه نمایش/ورودی به شمسی تبدیل می‌شوند.**
4. **هیچ رشته برند، رنگ یا لوگویی در View سخت‌کد نمی‌شود**؛ همه از `WhiteLabelContext` می‌آیند.
5. **هیچ فراخوانی Shell از درون اپلیکیشن وجود ندارد**؛ نصاب و مایگریشن از `Artisan::call()` استفاده می‌کنند.

---

## ۴. ساختار پوشه‌بندی پروژه و نگاشت به cPanel

```text
project-crm/                       ← ریشه مخزن Git (برای توسعه)
├── .htaccess                      ← فقط در بسته استقرار: حفاظت ریشه
├── app/
│   ├── Enums/                     ← VisitStatus, AppointmentStatus, ChannelType, Role
│   ├── Http/
│   │   ├── Controllers/           ← Web/, Install/, Admin/
│   │   ├── Middleware/            ← RootGate, EnsureRole, WhiteLabel, SetLocale
│   │   └── Requests/              ← StoreAnimalRequest, StoreAppointmentRequest...
│   ├── Models/                    ← Client, Animal, Visit, Appointment, Setting...
│   ├── Services/                  ← UnvisitedLimitService, VisitStateService, ...
│   ├── Support/                   ← Jalali, BufferCalculator, Backuper
│   └── Providers/
├── bootstrap/, config/, routes/   ← web.php, install.php, console.php (Cron)
├── database/
│   ├── migrations/                ← یک مایگریشن به‌ازای هر گروه جدول
│   └── seeders/                   ← Roles, Species, Sensitivities, DefaultSettings
├── public/
│   ├── index.php                  ← نقطه ورودی واحد
│   ├── .htaccess                  ← rewrite به index.php + هدرهای امنیتی
│   ├── build/                     ← CSS/JS کامپایل‌شده (بدون npm در هاست)
│   └── uploads/                   ← animals/, clinics/, backups/ + .htaccess امنیتی
├── resources/views/               ← layouts/, clients/, animals/, appointments/, visits/, settings/, install/
├── storage/                       ← logs, cache, sessions, framework (خارج از public)
├── tests/                         ← Feature/ و Unit/ با شناسه TC-*
├── vendor/                        ← در بسته استقرار آپلود می‌شود
├── .env.example
└── install.lock                   ← پس از نصب توسط نصاب ساخته می‌شود

# روی هاست cPanel:
public_html/
├── index.html                     ← صفحه قفل ایستا (دسترسی از روت دامنه ممنوع)
├── .htaccess                      ← deny bootstrap/app/storage/vendor + Force HTTPS
└── {APP_PATH}/                    ← مثلاً hms-secure/ (مسیر مخفی پیکربندی‌شده)
    ├── app/, bootstrap/, config/, database/, resources/, storage/, vendor/
    ├── .env, install.lock
    └── public/                    ← DocumentRoot مجازی این زیرپوشه است
        ├── index.php, .htaccess, build/, uploads/
```

> **نکته مهم:** در cPanel، DocumentRoot دامنه `public_html` است و زیرپوشه `public/` به‌طور پیش‌فرض قابل دسترسی نیست. دو راهکار استاندارد: (الف) در پنل cPanel از **Add-on Domain / Subdomain** با DocumentRoot برابر `public_html/{APP_PATH}/public` استفاده شود، یا (ب) اگر فقط File Manager در دسترس است، محتویات `public/` مستقیماً داخل `public_html/{APP_PATH}/` قرار گیرد و بقیه کد یک سطح بالاتر (خارج از public_html) یا در پوشه محافظت‌شده با `.htaccess` نگهداری شود. فاز ۰ هر دو حالت را پشتیبانی می‌کند و نصاب مسیر صحیح را تشخیص می‌دهد.

---

## ۵. جریان‌های اجرایی کلیدی

### ۵٫۱ ثبت حیوان توسط مشتری (مودال) + اعمال سقف

```mermaid
sequenceDiagram
    actor U as مشتری/پذیرش
    participant M as مودال Alpine
    participant C as AnimalController
    participant V as StoreAnimalRequest
    participant S as UnvisitedLimitService
    participant DB as MySQL
    U->>M: پر کردن فرم + عکس + حساسیت‌ها
    M->>C: POST /clients/{id}/animals ( multipart, CSRF )
    C->>V: اعتبارسنجی فارسی + MIME/سایز
    V->>S: createForClient(clientId, data)
    S->>DB: BEGIN; SELECT * FROM clients WHERE id=? FOR UPDATE
    DB-->>S: max_unvisited_animals, unvisited_animals_count
    S->>S: effective_limit = client.max ?? global ?? 3
    alt count + 1 > effective_limit
        S-->>C: UnvisitedLimitException(422)
        C-->>M: خطای فارسی «سقف ... تکمیل است»
    else مجاز
        S->>DB: INSERT animals(visit_status='unvisited')
        S->>DB: INSERT animal_sensitivities
        S->>DB: UPDATE clients SET unvisited_animals_count = count+1
        S->>DB: COMMIT (بازنویسی و ذخیره عکس پس از COMMIT، پاک‌سازی در صورت خطا)
        C-->>M: 201 + HTML ردیف جدید با استایل «ویزیت‌نشده»
    end
```

### ۵٫۲ تبدیل به «ویزیت‌شده»

تنها `VisitStateService::markVisited(animal_id, visit_id)` مجاز است: در یک تراکنش، `visits` ساخته می‌شود، `animals.visit_status='visited'` و `first_visit_at` تنظیم، و `clients.unvisited_animals_count` یک واحد کاهش می‌یابد (با `GREATEST(0, count-1)`). نوبت مرتبط در همان تراکنش «تکمیل» می‌شود.

### ۵٫۳ رزرو نوبت با بافر

`BufferCalculator` بازه مؤثر را `start - buffer_before` تا `end + buffer_after` محاسبه می‌کند (اولویت: خدمت ← پزشک ← تنظیم سراسری). `SlotBookingService` با قفل ردیف `doctor_day_locks(doctor_id, lock_date)` (`SELECT ... FOR UPDATE`) از تداخل همزمان دو درخواست جلوگیری می‌کند و در صورت تداخل، نزدیک‌ترین بازه آزاد را پیشنهاد می‌دهد.

---

## ۶. استراتژی تست و حلقه تضمین کیفیت (الزامی)

برای **هر پنل و هر تسک اتمیک** این چرخه سه‌گامی بدون استثناء اجرا می‌شود؛ جزئیات و قالب‌ها در [`91-qa-loop.md`](91-qa-loop.md) است:

| گام | نام | خروجی الزامی |
| --- | --- | --- |
| ۱ | **قبل از کدنویسی** | `Objective` (هدف دقیق، یک مسئولیت) + `Test Cases & Acceptance Criteria` با شناسه `TC-Px-Tyy-NN` شامل ورودی، اقدام، نتیجه مورد انتظار و حالت خطا/همزمانی |
| ۲ | **پیاده‌سازی** | کد مطابق اسکیمای [`01-database.md`](01-database.md) و قوانین [`03-security.md`](03-security.md) + تست PHPUnit معادل شناسه TCها |
| ۳ | **بازبینی و بهبود** | مقایسه خروجی با Objective و تک‌تک TCها، اجرای تست، بررسی انحراف/باگ/N+1/امنیت، **اصلاح پیش از رفتن به تسک بعدی**، ثبت نتیجه در چک‌لیست بازبینی |

قوانین نام‌گذاری: `P{فاز}-T{تسک}` برای تسک، `TC-P{فاز}-T{تسک}-{شماره}` برای تست، `R-{شماره}` برای نیازمندی.

---

## ۷. فهرست فازها و دروازه خروج (Exit Gate)

| فاز | سند | هدف کلی | دروازه خروج |
| --- | --- | --- | --- |
| ۰ | [`phase-0.md`](phase-0.md) | اسکلت، `.htaccess`، نصاب وب، مایگریشن از مرورگر | نصب کامل روی cPanel خالی فقط با File Manager + `/install` موفق است |
| ۱ | [`phase-1.md`](phase-1.md) | احراز هویت، RBAC، قفل روت دامنه، ممیزی | روت دامنه هیچ مسیر/فایل اپ را لو نمی‌دهد؛ نقش‌ها اعمال‌اند |
| ۲ | [`phase-2.md`](phase-2.md) | مشتری، مودال حیوان، حساسیت، عکس، وضعیت ویزیت، سقف | ثبت حیوان با مودال + سقف ۳ اتمیک + تمایز بصری کامل |
| ۳ | [`phase-3.md`](phase-3.md) | تنظیمات سقف سراسری/فردی، تقویم، وایت‌لیبل، بافر | تغییر سقف از تنظیمات بلافاصله اثرگذار است |
| ۴ | [`phase-4.md`](phase-4.md) | نوبت‌دهی، تقویم شمسی/میلادی، بافر و ضدتداخل | بدون دابل‌بوکینگ حتی با دو درخواست همزمان |
| ۵ | [`phase-5.md`](phase-5.md) | ویزیت، پرونده پزشکی، تبدیل وضعیت، تجویز | ویزیت ⇒ «ویزیت‌شده» و آزاد شدن ظرفیت سقف |
| ۶ | [`phase-6.md`](phase-6.md) | یادآور، بکاپ، تلگرام/بله، Cron | Cron و بکاپ/اعلان بدون SSH اجرا می‌شوند |
| ۷ | [`phase-7.md`](phase-7.md) | بهینه‌سازی، سخت‌سازی، E2E، بسته استقرار | تمام ۲۵ نیازمندی پاس و بسته Zip تحویل شد |

---

## ۸. فرضیات و موارد قابل تأیید با کارفرما

متن بازنویسی‌شده به بندهای ۲۵گانه قبلی اشاره دارد که در اینجا به‌صورت کامل درج نشده‌اند. بر اساس نشانه‌های موجود در متن، فرضیات زیر اتخاذ شده و در [`90-traceability.md`](90-traceability.md) با علامت «مشتق‌شده» مشخص است:

1. «قفل دسترسی از روت دامنه» = جلوگیری از بارگذاری CRM در `public_html/` و الزام ورود از مسیر پیکربندی‌شده همراه با دروازه رمز اختیاری (نه صرفاً ریدایرکت).
2. «سقف ۳ حیوان ویزیت‌نشده» = مقدار **پیش‌فرض** سراسری است و برای هر مشتری می‌تواند در تنظیمات تغییر کند (`null` = استفاده از پیش‌فرض).
3. «ثبت حیوان توسط مشتری» = از پنل مشتری/پذیرش با همان مودال؛ احراز هویت مشتری از طریق شماره تلفن + کد یکبار مصرف در فاز بعدی اختیاری است و در فاز ۲، مودال در محیط پذیرش/نماینده مشتری در دسترس است.
4. ارسال بکاپ به «تلگرام/بله» هر دو کانال به‌صورت Bot API پشتیبانی می‌شوند و فعال‌سازی هر کدام اختیاری است.
5. پرداخت/فاکتوردهی به‌صورت پایه (ثبت فاکتور و پرداخت دستی) در فاز ۵ گنجانده شده است؛ درگاه بانکی جزء ۲۵ بند فرض نشده است.

> در صورت وجود بندهایی خارج از این فهرست، کافی است در `90-traceability.md` ردیف `R-*` اضافه و به تسک مربوط در فازها نگاشت شود؛ معماری و اسکیمای فعلی به‌گونه‌ای طراحی شده که گسترش آن بدون مهاجرت مخرب ممکن است.
