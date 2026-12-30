# ۰۲ — طراحی کامل دیتابیس (ERD / Schema)

> **مرجع نیازمندی:** `R-03`, `R-04`, `R-05`, `R-06`, `R-07`, `R-08`, `R-09`
> **منبع اجرایی:** `database/schema.sql` (هم‌تراز با این سند و مبنای نصاب تحت وب)
> **موتور:** InnoDB | **charset:** `utf8mb4` | **collation:** `utf8mb4_unicode_ci` | **زمان:** `DATETIME` به منطقهٔ زمانی Asia/Tehran، ذخیرهٔ میلادی

---

## ۱. اصول طراحی دیتابیس

1. **تاریخ‌ها همیشه میلادی ذخیره می‌شوند** (`DATE` / `DATETIME`)؛ تبدیل به شمسی فقط در لایهٔ نمایش با `JalaliCalendar` انجام می‌شود (`R-04`). این کار مقایسه، ایندکس و محاسبهٔ بافر را ساده و خطاناپذیر می‌کند.
2. **یکپارچگی مرجعی در سطح DB**:تمام Foreign Keyها با `RESTRICT` (برای سوابق پزشکی/مالی) یا `SET NULL` (برای ارجاع اختیاری کاربر) تعریف شده‌اند؛ حذف فیزیکی سوابق مجاز نیست (Soft Delete در سطح اپلیکیشن برای مشتری/حیوان در صورت نیاز).
3. **سقف حیوان ویزیت‌نشده در لایهٔ DB + App**: علاوه بر اعتبارسنجی برنامه، تراکنش با `SELECT ... FOR UPDATE` روی ردیف `customers`، هم‌زمانی (Concurrency) دو درخواست موازی راسریال‌سازی‌شده می‌کند (بخش ۵).
4. **وضعیت «ویزیت‌نشده» یک ستون وضعیت صریح است** (`animals.status`) و تنها توسط سرویس ویزیت (`VisitService`) به `visited` تغییر می‌یابد؛ هیچ مسیر دیگری مجاز به تغییر آن نیست.
5. **اسنپ‌شات تنظیمات در اسناد حساس**: در `appointments.buffer_minutes` مقدار بافر لحظهٔ رزرو ثبت می‌شود تا تغییر تنظیمات بعدی، نوبت‌های گذشته را دچار انحراف نکند.
6. **از ویژگی‌های انحصاری MySQL 8 پرهیز می‌شود** تا نصب روی MariaDB 10.4+ و MySQL 5.7+ به‌یکسان کار کند.

---

## ۲. نمودار روابط موجودیت‌ها (ERD)

```mermaid
erDiagram
    ROLES ||--o{ USERS : "has"
    ROLES ||--o{ ROLE_PERMISSIONS : "grants"
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : "included"
    USERS ||--o| CUSTOMERS : "profile"
    USERS ||--o| STAFF : "profile"
    USERS ||--o{ USER_SESSIONS : "opens"
    USERS ||--o{ OTP_CODES : "requests"

    CUSTOMERS ||--o{ ANIMALS : "owns"
    ANIMALS ||--o{ ANIMAL_ALLERGIES : "has"
    ANIMALS ||--o{ APPOINTMENTS : "books"
    CUSTOMERS ||--o{ APPOINTMENTS : "books"
    STAFF ||--o{ APPOINTMENTS : "attends"
    STAFF ||--o{ STAFF_WORKING_HOURS : "works"
    STAFF ||--o{ STAFF_BLOCKED_TIMES : "blocked"
    SERVICES ||--o{ APPOINTMENTS : "categorizes"

    APPOINTMENTS ||--o| VISITS : "produces"
    ANIMALS ||--o{ VISITS : "receives"
    CUSTOMERS ||--o{ VISITS : "belongs"
    STAFF ||--o{ VISITS : "performs"
    VISITS ||--o{ VISIT_ITEMS : "contains"
    VISITS ||--o{ PRESCRIPTIONS : "issues"
    VISITS ||--o{ VACCINATIONS : "administers"
    VISITS ||--o{ LAB_RESULTS : "records"
    VISITS ||--o{ VISIT_ATTACHMENTS : "attaches"
    ANIMALS ||--o{ VACCINATIONS : "history"

    CUSTOMERS ||--o{ INVOICES : "billed"
    ANIMALS ||--o{ INVOICES : "for"
    VISITS ||--o{ INVOICES : "linked"
    INVOICES ||--o{ INVOICE_ITEMS : "contains"
    INVOICES ||--o{ PAYMENTS : "settled_by"
    PRODUCTS ||--o{ STOCK_MOVEMENTS : "tracks"
    PRODUCTS ||--o{ VISIT_ITEMS : "used_as"

    SETTINGS ||--o{ AUDIT_LOGS : "changes_logged"
    USERS ||--o{ AUDIT_LOGS : "acts"
    CUSTOMERS ||--o{ NOTIFICATIONS : "receives"
    CRON_RUNS ||--o{ BACKUPS : "creates"
    CRON_RUNS ||--o{ NOTIFICATIONS : "dispatches"
```

---

## ۳. فهرست جداول (۳۳ جدول)

| # | جدول | نقش | حوزه |
|---|---|---|---|
| 1 | `schema_migrations` | ردیابی نسخه‌های اجراشده توسط نصاب/ارتقا وب | R-01 |
| 2 | `roles` | نقش‌های سیستم | R-02 |
| 3 | `permissions` | مجوزهای ریزدانه | R-02 |
| 4 | `role_permissions` | اتصال نقش و مجوز | R-02 |
| 5 | `users` | احراز هویت کاربران (پرسنل و مشتریان دارای حساب) | R-02 |
| 6 | `user_sessions` | نشست‌های امن و ابطال‌پذیر | R-02 |
| 7 | `otp_codes` | کدهای یکبار مصرف ورود/تأیید موبایل | R-02 |
| 8 | `customers` | پروفایل صاحبان حیوان + پوشش سقف اختصاصی | R-05 |
| 9 | `staff` | پروفایل پزشکان و پرسنل | R-06 |
| 10 | `staff_working_hours` | ساعات کاری هفتگی و طول اسلات/بافر پزشک | R-06 |
| 11 | `staff_blocked_times` | بازه‌های مسدود (مرخصی، عملیات) | R-06 |
| 12 | `animals` | **حیوانات + وضعیت «ویزیت‌نشده» / «ویزیت‌شده»** | R-05, R-07 |
| 13 | `animal_allergies` | حساسیت‌های ساختاریافته حیوان (فرم مودال) | R-05 |
| 14 | `services` | خدمات کلینیک و مدت زمان پیش‌فرض | R-06, R-08 |
| 15 | `products` | دارو، واکسن، غذا و تجهیزات | R-08 |
| 16 | `appointments` | نوبت‌ها + بافر استراحت اسنپ‌شات‌شده | R-06 |
| 17 | `appointment_logs` | تاریخچه تغییر وضعیت نوبت | R-06 |
| 18 | `visits` | پرونده ویزیت (تنها منبع تغییر وضعیت حیوان) | R-07 |
| 19 | `visit_items` | اقلام مصرفی/خدمات در ویزیت | R-07, R-08 |
| 20 | `prescriptions` | نسخه‌های تجویزی | R-07 |
| 21 | `vaccinations` | سوابق واکسیناسیون و تاریخ دوز بعدی | R-07, R-09 |
| 22 | `lab_results` | نتایج آزمایش و پیوست | R-07 |
| 23 | `visit_attachments` | فایل‌های پیوست پرونده | R-07 |
| 24 | `invoices` | صورتحساب | R-08 |
| 25 | `invoice_items` | ردیف‌های صورتحساب | R-08 |
| 26 | `payments` | پرداخت‌ها | R-08 |
| 27 | `stock_movements` | حرکت موجودی انبار | R-08 |
| 28 | `settings` | تنظیمات مرکزی، وایت‌لیبل، سقف، بافر، تقویم، بکاپ | R-03, R-04, R-09 |
| 29 | `notification_templates` | قالب‌های اعلان/یادآور | R-09 |
| 30 | `notifications` | صف اعلان‌ها و یادآورهای Cron | R-09 |
| 31 | `cron_runs` | لاگ اجراهای Cron Job | R-09 |
| 32 | `backups` | سوابق بکاپ و نتیجه ارسال به تلگرام/بله | R-09 |
| 33 | `audit_logs` | لاگ ممیزی عملیات حساس و تلاش دسترسی غیرمجاز | R-02 |

---

## ۴. مشخصات دقیق جداول کلیدی

### ۴.۱ `customers`
| ستون | نوع | محدودیت | توضیح |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AI | |
| `user_id` | BIGINT UNSIGNED | NULL, UNIQUE, FK→`users(id)` SET NULL | حساب کاربری اختیاری پنل مشتری |
| `full_name` | VARCHAR(150) | NOT NULL | نام و نام خانوادگی صاحب حیوان |
| `mobile` | VARCHAR(20) | NOT NULL, UNIQUE | شماره تماس اصلی |
| `email` | VARCHAR(190) | NULL | |
| `national_code` | CHAR(10) | NULL, UNIQUE | کد ملی (اختیاری) |
| `address`, `city` | TEXT / VARCHAR(100) | NULL | |
| `notes` | TEXT | NULL | یادداشت پذیرش |
| `max_unvisited_override` | TINYINT UNSIGNED | NULL, 0–255 | **پوشش سقف سراسری** برای این مشتری؛ `NULL` یعنی استفاده از `animals.max_unvisited_per_customer` |
| `status` | ENUM('active','blocked') | DEFAULT 'active' | |
| `created_by` | BIGINT UNSIGNED | NULL, FK→`users(id)` SET NULL | |
| `created_at`, `updated_at` | DATETIME | | |

### ۴.۲ `animals` — قلب منطق «ویزیت‌نشده»
| ستون | نوع | محدودیت | توضیح |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AI | |
| `customer_id` | BIGINT UNSIGNED | NOT NULL, FK→`customers(id)` RESTRICT | صاحب حیوان |
| `name` | VARCHAR(100) | NOT NULL | نام حیوان |
| `species` | ENUM('dog','cat','bird','rodent','reptile','fish','other') | NOT NULL DEFAULT 'dog' | گونه |
| `breed` | VARCHAR(100) | NULL | نژاد |
| `gender` | ENUM('male','female','unknown') | DEFAULT 'unknown' | |
| `birth_date` | DATE | NULL | تاریخ تولد دقیق (میلادی) |
| `estimated_age_months` | SMALLINT UNSIGNED | NULL | سن تخمینی در صورت عدم اطلاع از تاریخ تولد |
| `weight_kg` | DECIMAL(6,2) | NULL | |
| `color_marks` | VARCHAR(255) | NULL | رنگ و علائم ظاهری |
| `microchip_no` | VARCHAR(64) | NULL, UNIQUE | شماره تراشه |
| `has_allergies` | TINYINT(1) | NOT NULL DEFAULT 0 | پرچم سریع نمایش هشدار در UI |
| `allergies` | TEXT | NULL | خلاصهٔ حساسیت‌ها و واکنش‌ها (از مودال) |
| `chronic_conditions` | TEXT | NULL | بیماری‌های مزمن |
| `photo_path` | VARCHAR(255) | NULL | مسیر نسبی عکس اصلی در `uploads/animals/` |
| `photo_thumb_path` | VARCHAR(255) | NULL | مسیر Thumbnail |
| **`status`** | **ENUM('unvisited','visited')** | **NOT NULL DEFAULT 'unvisited'** | **وضعیت ویزیت: پیش‌فرض «ویزیت‌نشده»** |
| `source` | ENUM('customer_panel','staff_panel') | NOT NULL DEFAULT 'customer_panel' | منبع ثبت |
| `created_by` | BIGINT UNSIGNED | NULL, FK→`users(id)` SET NULL | |
| `first_visit_at` | DATETIME | NULL | زمان اولین ویزیت نهایی‌شده |
| `last_visit_at` | DATETIME | NULL | زمان آخرین ویزیت |
| `visit_count` | SMALLINT UNSIGNED | NOT NULL DEFAULT 0 | تعداد ویزیت‌های نهایی‌شده |
| `created_at`, `updated_at` | DATETIME | | |

**ایندکس‌ها:**
- `idx_animals_customer_status (customer_id, status)` → شمارش سریع حیوانات ویزیت‌نشده یک مشتری (سقف ۳)
- `idx_animals_status_created (status, created_at)` → لیست «ویزیت‌نشده‌ها» در پنل پذیرش/مدیریت
- `idx_animals_customer_name (customer_id, name)` → جستجو

### ۴.۳ `animal_allergies` (جزئیات حساسیت‌ها در مودال)
| ستون | نوع | توضیح |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `animal_id` | BIGINT UNSIGNED FK→`animals(id)` ON DELETE CASCADE | |
| `allergen` | VARCHAR(150) NOT NULL | ماده/غذا/دارو حساسیت‌زا |
| `reaction` | VARCHAR(255) NULL | علائم بروز واکنش |
| `severity` | ENUM('mild','moderate','severe') DEFAULT 'mild' | شدت |
| `notes` | TEXT NULL | |
| `created_at` | DATETIME | |

> هم‌زمانی `animals.allergies` (متن آزاد) و `animal_allergies` (ردیف‌های ساختاریافته) امکان پر کردن سریع مودال و نیز نمایش هشدار دقیق به پزشک را فراهم می‌کند.

### ۴.۴ `appointments` — بافر استراحت و جلوگیری از تداخل
| ستون | نوع | توضیح |
|---|---|---|
| `scheduled_start`, `scheduled_end` | DATETIME NOT NULL | بازه نوبت به میلادی |
| `duration_minutes` | SMALLINT UNSIGNED DEFAULT 30 | طول نوبت |
| `buffer_minutes` | SMALLINT UNSIGNED DEFAULT 0 | **اسنپ‌شات بافر استراحت تنظیم‌شده در لحظه رزرو** |
| `status` | ENUM('pending','confirmed','in_progress','completed','cancelled','no_show') | |
| `calendar_preference` | ENUM('jalali','gregorian') DEFAULT 'jalali' | تقویم مورد استفاده کاربر هنگام رزرو |
| `source` | ENUM('customer_panel','staff_panel','phone') | |
| `reason`, `notes`, `cancel_reason`, `cancelled_at`, `cancelled_by` | | |

**ایندکس کلیدی:** `idx_appointments_vet_start (vet_id, scheduled_start, status)` برای محاسبهٔ بازه‌های آزاد با بافر.

### ۴.۵ `visits` — تنها مرجع تغییر وضعیت حیوان
| ستون | نوع | توضیح |
|---|---|---|
| `appointment_id` | BIGINT UNSIGNED NULL, UNIQUE, FK→`appointments(id)` SET NULL | |
| `animal_id`, `customer_id`, `vet_id` | FK (RESTRICT) | |
| `visit_at` | DATETIME NOT NULL | |
| `visit_type` | ENUM('consultation','vaccination','grooming','surgery','follow_up','emergency','checkup') | |
| `chief_complaint`, `diagnosis`, `treatment_plan`, `clinical_notes` | TEXT NULL | |
| `temperature_c`, `weight_kg`, `heart_rate` | | علائم حیاتی |
| `follow_up_at` | DATETIME NULL | مبنای یادآور پیگیری |
| `status` | ENUM('draft','finalized') DEFAULT 'draft' | **تبدیل وضعیت حیوان فقط هنگام `finalized` رخ می‌دهد** |

**ایندکس:** `idx_visits_animal_at (animal_id, visit_at)`, `idx_visits_vet_at (vet_id, visit_at)`.

### ۴.۶ `settings` — تنظیمات مرکزی
| ستون | نوع | توضیح |
|---|---|---|
| `setting_key` | VARCHAR(120) UNIQUE | کلید دات‌نوتیشن مثل `animals.max_unvisited_per_customer` |
| `setting_value` | TEXT NULL | مقدار (برای `json` و `file` همین ستون) |
| `setting_type` | ENUM('string','int','float','bool','json','file') | اعتبارسنجی تایپ |
| `setting_group` | VARCHAR(60) | `clinic`, `whitelabel`, `animals`, `appointments`, `calendar`, `security`, `reminders`, `backup` |
| `label_fa` | VARCHAR(180) | عنوان فارسی در پنل تنظیمات |
| `is_public` | TINYINT(1) DEFAULT 0 | قابل خواندن توسط پنل مشتری (مثلاً نام وایت‌لیبل) |
| `is_editable` | TINYINT(1) DEFAULT 1 | برخی کلیدها فقط توسط نصاب قابل تنظیم‌اند |
| `updated_by`, `updated_at` | | |

**کلیدهای پیش‌فرض حیاتی** (مقادیر کامل در `04-settings-white-label.md` و `database/schema.sql`):

| کلید | پیش‌فرض | معنی |
|---|---|---|
| `animals.max_unvisited_per_customer` | `3` | **سقف حیوان ویزیت‌نشده برای هر مشتری** |
| `appointments.buffer_minutes` | `10` | **بافر استراحت بین نوبت‌ها (دقیقه)** |
| `appointments.slot_minutes` | `30` | طول پیش‌فرض اسلات |
| `calendar.default` | `jalali` | تقویم پیش‌فرض (`jalali` / `gregorian`) |
| `calendar.allow_user_switch` | `1` | امکان تغییر تقویم توسط کاربر |
| `whitelabel.enabled` | `0` | حالت وایت‌لیبل |
| `security.domain_lock_enabled` | `1` | **قفل دسترسی از روت دامنهٔ غیرمجاز** |
| `security.allowed_hosts` | `["localhost"]` | لیست Hostهای مجاز (توسط نصاب پر می‌شود) |
| `backup.delivery_channel` | `none` | `none` / `telegram` / `bale` |

### ۴.۷ `notifications`, `cron_runs`, `backups`, `audit_logs`
- `notifications`: صف یادآورها با `(status, scheduled_at)` ایندeks شده؛ Cron با `WHERE status='pending' AND scheduled_at <= NOW()` تغذیه می‌شود؛ تلاش ناموفق تا ۳ بار با `attempts` و `last_error`.
- `cron_runs`: هر اجرا (`appointment_reminders`, `vaccination_reminders`, `daily_backup`, `log_cleanup`) با زمان شروع/پایان، تعداد پردازش و پیام.
- `backups`: نام فایل، مسیر، حجم، `sha256`، کانال ارسال، `delivery_message_id`، خطا.
- `audit_logs`: ثبت ورود ناموفق، تغییر تنظیمات، ثبت/ویرایش حیوان، ویزیت، لغو نوبت، تلاش Host غیرمجاز، و اجرای نصاب/ارتقا.

---

## ۵. الگوریتم‌های بحرانی و تضمین یکپارچگی

### ۵.۱ اعمال سقف حیوان ویزیت‌نشده (Race-safe)

```sql
-- داخل تراکنش، پیش از INSERT در animals:
START TRANSACTION;
SELECT id FROM customers WHERE id = :customer_id FOR UPDATE;   -- سریال‌سازی هم‌زمانی

SELECT COALESCE(c.max_unvisited_override,
       CAST((SELECT setting_value FROM settings
             WHERE setting_key='animals.max_unvisited_per_customer') AS UNSIGNED)
      ) AS limit_value,
      (SELECT COUNT(*) FROM animals
        WHERE customer_id = :customer_id AND status = 'unvisited') AS current_count;
-- اگر current_count >= limit_value → ROLLBACK + پاسخ 422 با پیام فارسی
INSERT INTO animals (...) VALUES (..., 'unvisited', ...);
INSERT INTO animal_allergies (...) ...;
COMMIT;
```

> با قفل ردیف مشتری، حتی اگر دو درخواست مودال به‌طور هم‌زمان ارسال شوند، دومی پس از آزادشدن قفل، شمارش به‌روز را می‌بیند و **هرگز از سقف تجاوز نمی‌شود**.

### ۵.۲ تبدیل وضعیت «ویزیت‌نشده» → «ویزیت‌شده»

```sql
START TRANSACTION;
INSERT INTO visits (..., status='finalized') ...;
UPDATE animals
   SET status = 'visited',
       first_visit_at = COALESCE(first_visit_at, :visit_at),
       last_visit_at  = :visit_at,
       visit_count    = visit_count + 1
 WHERE id = :animal_id;
UPDATE appointments SET status='completed' WHERE id = :appointment_id;
COMMIT;
```

**قوانین:**
- تا زمانی که هیچ ردیف `visits` با `status='finalized'` برای حیوان وجود نداشته باشد، `animals.status` حتماً `unvisited` است (Invariant).
- لغو ویزیتِ نهایی‌شده (در صورت نیاز به اصلاح) تنها از طریق سرویس ویزیت و با بازمحاسبهٔ `visit_count` و `status` مجاز است، نه با UPDATE مستقیم.
- ویزیت `draft` وضعیت حیوان را تغییر **نمی‌دهد**.

### ۵.۳ محاسبهٔ تداخل نوبت با بافر استراحت

برای پزشک `V` و بازهٔ درخواستی `[S, E)` با بافر تنظیماتی `B` (دقیقه)، نوبت موجود `[S_i, E_i)` با بافر اسنپ‌شات‌شدهٔ خود `B_i` تداخل دارد اگر:

```
[S - B, E + B) ∩ [S_i - B_i, E_i + B_i) ≠ ∅
```

معادل SQL (پیش از درج، درون همان تراکنش با قفل ردیف پزشک):

```sql
SELECT id FROM appointments
 WHERE vet_id = :vet_id
   AND status NOT IN ('cancelled', 'no_show')
   AND DATE_SUB(scheduled_start, INTERVAL buffer_minutes MINUTE) < DATE_ADD(:E, INTERVAL :B MINUTE)
   AND DATE_ADD(scheduled_end,   INTERVAL buffer_minutes MINUTE) > DATE_SUB(:S, INTERVAL :B MINUTE)
 LIMIT 1;
```

> نکتهٔ بهینه‌سازی: ایندکس `(vet_id, scheduled_start, status)` جستجو را محدود به روز موردنظر می‌کند؛ در سرویس، بازهٔ جستجو با `scheduled_start BETWEEN :day_start AND :day_end` محدودتر می‌شود تا از اسکن کامل جدول جلوگیری شود.

---

## ۶. استراتژی مهاجرت (Migration)

- `database/schema.sql` شامل **نسخهٔ ۱ (V001_initial_schema)** به‌همراه Seedهای ضروری (نقش‌ها، مجوزها، تنظیمات پیش‌فرض، قالب اعلان) است.
- ارتقاهای آینده در `cliniccrm/migrations/V002_*.sql` … قرار می‌گیرند.
- جدول `schema_migrations(version VARCHAR(32) PK, name VARCHAR(180), checksum CHAR(64), applied_at DATETIME)` توسط `MigrationRunner` مدیریت می‌شود؛ نصاب-backedRunner فقط فایل‌هایی را اجرا می‌کند که `version` آن‌ها در جدول نباشد و هر فایل درون تراکنش اجرا شود.
- **هیچ فرمان CLIای برای نصب یا ارتقا لازم نیست** (`R-01`).
