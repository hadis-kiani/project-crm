# ۰۱ — طراحی کامل دیتابیس (ERD / Schema)

> نگارش: ۱٫۰ | موتور: **InnoDB** | Character Set: **`utf8mb4`** | Collation: **`utf8mb4_unicode_ci`** (سازگار با MySQL 8 و MariaDB 10.6)
> تمام تاریخ/زمان‌ها در **UTC / میلادی** ذخیره می‌شوند؛ تبدیل به تقویم شمسی فقط در لایه نمایش و ورودی انجام می‌شود.

---

## ۱. اصول طراحی

1. **یکپارچگی مرجعی با `FOREIGN KEY`:** حذف فیزیکی سوابق دارای وابستگی ممنوع (`RESTRICT`)؛ تنها موجودیت‌های سبک (`appointments`, `animals`, `clients`, `visits`, `users`) `soft delete` دارند.
2. **وضعیت ویزیت، تک‌منبع حقیقت (Single Source of Truth):** `animals.visit_status` فقط توسط `VisitStateService` و در همان تراکنش ثبت ویزیت تغییر می‌کند. `clients.unvisited_animals_count` یک کش اتمیک برای سرعت است و روزانه توسط Cron با مقدار واقعی تطبیق می‌شود.
3. **قفل‌پذیری به‌جای پیش‌بینی رقابت:** برای سقف حیوان، ردیف `clients` با `FOR UPDATE` و برای تداخل نوبت، ردیف `doctor_day_locks` با `FOR UPDATE` قفل می‌شود.
4. **ایندکس بر اساس کوئری‌های واقعی:** هر ایندکس متناظر با یک کوئری شناخته‌شده در فازها است؛ از ایندکس اضافی برای جلوگیری از کندی `INSERT` پرهیز می‌شود.
5. **رمزنگاری توکن‌ها در دیتابیس (encrypted-at-rest):** تنها `notification_channels.bot_token_enc` با `Crypt::encryptString` ذخیره می‌شود؛ بقیه داده‌ها استاندارد و قابل بکاپ متنی‌اند.
6. **سازگاری با بکاپ PHP خالص:** از تیپ‌های عجیب (Geometry، Generated Columns پیچیده) و `ENUM`های بلند پرهیز شده، از `VARCHAR` با محدودیت کوتاه برای وضعیت‌ها استفاده می‌شود تا بکاپ/بازیابی ساده بماند.

---

## ۲. نمودار ERD

```mermaid
erDiagram
    USERS ||--o{ USER_ROLES : "دارد"
    ROLES ||--o{ USER_ROLES : "اختصاص یافته"
    ROLES ||--o{ ROLE_PERMISSIONS : "دارد"
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : "عضو"

    CLIENTS ||--o{ ANIMALS : "صاحب"
    SPECIES ||--o{ ANIMALS : "گونه"
    ANIMALS ||--o{ ANIMAL_SENSITIVITIES : "حساسیت"
    SENSITIVITIES ||--o{ ANIMAL_SENSITIVITIES : "نوع حساسیت"
    ANIMALS ||--o{ ANIMAL_DOCUMENTS : "مدارک"

    CLIENTS ||--o{ APPOINTMENTS : "نوبت"
    ANIMALS ||--o{ APPOINTMENTS : "نوبت"
    DOCTORS ||--o{ APPOINTMENTS : "پزشک"
    USERS ||--o{ DOCTORS : "حساب پزشک"
    SERVICE_TYPES ||--o{ APPOINTMENTS : "خدمت"
    DOCTORS ||--o{ DOCTOR_SCHEDULES : "برنامه هفتگی"
    DOCTORS ||--o{ DOCTOR_TIME_OFF : "مرخصی"
    DOCTORS ||--o{ DOCTOR_DAY_LOCKS : "قفل روز"

    APPOINTMENTS ||--o| VISITS : "منجر به"
    ANIMALS ||--o{ VISITS : "تاریخچه"
    CLIENTS ||--o{ VISITS : "بازدید"
    DOCTORS ||--o{ VISITS : "ویزیت‌کننده"
    APPOINTMENTS ||--o{ APPOINTMENT_LOGS : "تاریخ وضعیت"
    VISITS ||--o{ PRESCRIPTIONS : "تجویز"

    CLIENTS ||--o{ INVOICES : "صورتحساب"
    VISITS ||--o{ INVOICES : "صورتحساب"
    INVOICES ||--o{ INVOICE_ITEMS : "اقلام"
    INVOICES ||--o{ PAYMENTS : "پرداخت"

    CLINIC_PROFILES ||--o{ SETTINGS : "تنظیمات پروفایل"
    REMINDERS }o--o{ NOTIFICATION_CHANNELS : "ارسال از"
    SYSTEM_BACKUPS }o--o{ NOTIFICATION_CHANNELS : "ارسال به"

    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar phone UK
        varchar password
        varchar status
        datetime last_login_at
        smallint failed_login_attempts
        datetime locked_until
    }
    ROLES {
        bigint id PK
        varchar name UK
        varchar label_fa
    }
    PERMISSIONS {
        bigint id PK
        varchar key UK
        varchar group_key
    }
    USER_ROLES {
        bigint user_id PK,FK
        bigint role_id PK,FK
    }
    ROLE_PERMISSIONS {
        bigint role_id PK,FK
        bigint permission_id PK,FK
    }
    CLIENTS {
        bigint id PK
        varchar code UK
        varchar full_name
        varchar phone UK
        tinyint max_unvisited_animals
        int unvisited_animals_count
        varchar status
    }
    ANIMALS {
        bigint id PK
        bigint client_id FK
        bigint species_id FK
        varchar name
        varchar visit_status
        datetime first_visit_at
        varchar photo_path
        varchar created_via
    }
    SPECIES {
        bigint id PK
        varchar name_fa UK
    }
    SENSITIVITIES {
        bigint id PK
        varchar name_fa UK
        varchar category
    }
    ANIMAL_SENSITIVITIES {
        bigint id PK
        bigint animal_id FK
        bigint sensitivity_id FK
        varchar severity
    }
    ANIMAL_DOCUMENTS {
        bigint id PK
        bigint animal_id FK
        varchar file_path
    }
    DOCTORS {
        bigint id PK
        bigint user_id FK,UK
        varchar specialty
        smallint buffer_after_minutes
    }
    DOCTOR_SCHEDULES {
        bigint id PK
        bigint doctor_id FK
        tinyint weekday
        time start_time
        time end_time
    }
    DOCTOR_TIME_OFF {
        bigint id PK
        bigint doctor_id FK
        datetime start_at
        datetime end_at
    }
    DOCTOR_DAY_LOCKS {
        bigint id PK
        bigint doctor_id FK
        date lock_date
    }
    SERVICE_TYPES {
        bigint id PK
        varchar code UK
        varchar name
        smallint duration_minutes
        smallint buffer_before_minutes
        smallint buffer_after_minutes
    }
    APPOINTMENTS {
        bigint id PK
        varchar code UK
        bigint client_id FK
        bigint animal_id FK
        bigint doctor_id FK
        bigint service_type_id FK
        datetime start_at
        datetime end_at
        smallint effective_buffer_before
        smallint effective_buffer_after
        varchar status
    }
    APPOINTMENT_LOGS {
        bigint id PK
        bigint appointment_id FK
        varchar from_status
        varchar to_status
    }
    VISITS {
        bigint id PK
        varchar code UK
        bigint appointment_id FK,UK
        bigint animal_id FK
        bigint client_id FK
        bigint doctor_id FK
        datetime visited_at
        varchar status
    }
    PRESCRIPTIONS {
        bigint id PK
        bigint visit_id FK
        varchar kind
        varchar name
    }
    INVOICES {
        bigint id PK
        varchar code UK
        bigint client_id FK
        bigint visit_id FK
        varchar status
        decimal total
    }
    INVOICE_ITEMS {
        bigint id PK
        bigint invoice_id FK
        varchar description
        decimal total
    }
    PAYMENTS {
        bigint id PK
        bigint invoice_id FK
        decimal amount
        varchar method
    }
    CLINIC_PROFILES {
        bigint id PK
        varchar name
        varchar slug UK
        varchar primary_color
        varchar logo_path
    }
    SETTINGS {
        bigint id PK
        bigint clinic_profile_id FK
        varchar scope
        varchar key
        json value
    }
    REMINDERS {
        bigint id PK
        varchar channel
        varchar template_key
        datetime send_at
        varchar status
    }
    NOTIFICATION_CHANNELS {
        bigint id PK
        varchar type
        text bot_token_enc
        varchar chat_id
    }
    SYSTEM_BACKUPS {
        bigint id PK
        varchar filename
        varchar kind
        bigint size_bytes
        varchar status
    }
    AUDIT_LOGS {
        bigint id PK
        bigint user_id FK
        varchar action
        json before
        json after
    }
```

---

## ۳. تعریف جداول

> در همه جداول به‌جز جداول پیوت، ستون‌های `created_at` و `updated_at` (`timestamp nullable`) وجود دارند و در شرح جدول‌های زیر تکرار نمی‌شوند. تمام کلیدهای خارجی `ON UPDATE CASCADE ON DELETE RESTRICT`اند مگر آنکه خلاف آن گفته شود.

### ۳٫۱ هویت و دسترسی (`users`, `roles`, `permissions`, `user_roles`, `role_permissions`, `audit_logs`)

| جدول / ستون | نوع | محدودیت | توضیح |
| --- | --- | --- | --- |
| **users** | | | حساب پرسنل |
| `id` | bigint unsigned | PK, AI | |
| `name` | varchar(120) | NOT NULL | نام کامل |
| `email` | varchar(191) | NOT NULL, UNIQUE | ورود با ایمیل |
| `phone` | varchar(20) | NULL, UNIQUE | |
| `password` | varchar(255) | NOT NULL | bcrypt/argon2id |
| `status` | varchar(20) | NOT NULL DEFAULT 'active' | `active`,`inactive` |
| `last_login_at`, `locked_until` | datetime | NULL | قفل موقت پس از تلاش ناموفق |
| `failed_login_attempts` | smallint unsigned | DEFAULT 0 | |
| `remember_token`, `deleted_at` | varchar(100), datetime | NULL | |
| **roles** | `id`, `name` UNIQUE (`super_admin`,`manager`,`doctor`,`receptionist`,`accountant`), `label_fa`, `description` | | |
| **permissions** | `id`, `key` UNIQUE (مانند `animals.create`,`settings.write`,`backups.download`), `label_fa`, `group_key` | | |
| **user_roles** / **role_permissions** | دو کلید خارجی به‌صورت **Composite PK** | | بدون `id` اضافی |
| **audit_logs** | `id`, `user_id` FK NULL (ON DELETE SET NULL), `action` varchar(100), `model_type` varchar(120) NULL, `model_id` bigint NULL, `before` json NULL, `after` json NULL, `ip` varchar(45), `user_agent` text NULL, `created_at` | | ثبت ورود، تغییر سقف، اصلاح ویزیت، بکاپ |

### ۳٫۲ مشتریان و حیوانات (`clients`, `species`, `animals`, `sensitivities`, `animal_sensitivities`, `animal_documents`)

| جدول / ستون | نوع | محدودیت | توضیح |
| --- | --- | --- | --- |
| **clients** | | | صاحبان حیوان |
| `id` | bigint unsigned | PK, AI | |
| `code` | varchar(24) | UNIQUE | کد نمایشی `CL-1404-0001` |
| `full_name` | varchar(150) | NOT NULL | |
| `phone` | varchar(20) | NOT NULL, UNIQUE | کلید جستجوی اصلی |
| `alt_phone`, `email` | varchar(20), varchar(191) | NULL | |
| `city`, `address` | varchar(80), text | NULL | |
| `national_id` | varchar(20) | NULL, UNIQUE | اختیاری |
| **`max_unvisited_animals`** | **tinyint unsigned** | **NULL** | **سقف اختصاصی مشتری؛ `NULL` یعنی استفاده از تنظیم سراسری (پیش‌فرض ۳)** |
| **`unvisited_animals_count`** | **int unsigned** | **NOT NULL DEFAULT 0** | **کش اتمیک تعداد حیوانات ویزیت‌نشده** |
| `status` | varchar(20) | DEFAULT 'active' | `active`,`blocked` |
| `notes` | text | NULL | |
| `created_by` | bigint unsigned | FK users NULL | |
| `deleted_at` | datetime | NULL | |
| **species** | `id`, `name_fa` UNIQUE, `name_en` NULL, `icon` NULL, `sort_order` smallint, `is_active` bool | | سگ، گربه، پرنده، خرگوش، حیوانات خاص… |
| **animals** | | | |
| `id` | bigint unsigned | PK, AI | |
| `code` | varchar(24) | UNIQUE | `AN-1404-0001` |
| `client_id` | bigint unsigned | FK clients NOT NULL, INDEX | |
| `species_id` | bigint unsigned | FK species NOT NULL | |
| `name` | varchar(120) | NOT NULL | |
| `breed`, `color`, `markings` | varchar(100), varchar(60), varchar(255) | NULL | اطلاعات ظاهری |
| `gender` | varchar(12) | NOT NULL DEFAULT 'unknown' | `male`,`female`,`unknown` |
| `birth_date` | date | NULL | میلادی؛ نمایش شمسی/میلادی |
| `weight_kg` | decimal(6,2) | NULL, >= 0 | |
| `is_neutered` | tinyint(1) | DEFAULT 0 | |
| `microchip_id` | varchar(64) | NULL, UNIQUE | |
| **`visit_status`** | **varchar(16)** | **NOT NULL DEFAULT 'unvisited'** | **`unvisited` یا `visited`** |
| **`first_visit_at`** | **datetime** | **NULL** | **زمان نخستین ویزیت؛ با `visited` پر می‌شود** |
| `photo_path`, `photo_thumb_path` | varchar(255) | NULL | مسیر نسبی داخل `public/uploads/animals/` |
| `notes` | text | NULL | توضیحات تکمیلی |
| `created_via` | varchar(24) | DEFAULT 'client_modal' | `client_modal`,`reception`,`import` |
| `created_by` | bigint unsigned | FK users NULL | |
| `deleted_at` | datetime | NULL | |
| **sensitivities** | `id`, `name_fa` UNIQUE, `category` varchar(24) (`drug`,`food`,`environment`,`other`), `sort_order`, `is_active` | | لغت‌نامه حساسیت‌ها (آلرژی به پنی‌سیلین، استرس حمل‌ونقل…) |
| **animal_sensitivities** | `id`, `animal_id` FK, `sensitivity_id` FK, `severity` varchar(16) (`mild`,`moderate`,`severe`), `reaction` text NULL, `note` text NULL, `created_at` | **UNIQUE(`animal_id`,`sensitivity_id`)** | رابط many-to-many با شدت و واکنش |
| **animal_documents** | `id`, `animal_id` FK, `title`, `file_path`, `mime`, `size_bytes`, `uploaded_by` FK NULL, `created_at` | | آزمایش‌ها، عکس‌های رادیولوژی |

### ۳٫۳ تنظیمات و وایت‌لیبل (`clinic_profiles`, `settings`)

| جدول / ستون | نوع | محدودیت | توضیح |
| --- | --- | --- | --- |
| **clinic_profiles** | `id`, `name` varchar(150), `legal_name` NULL, `slug` varchar(80) UNIQUE, `logo_path` NULL, `favicon_path` NULL, `primary_color` varchar(9) DEFAULT '#0F766E', `accent_color` varchar(9), `tagline` NULL, `phone` NULL, `address` text NULL, `footer_text` text NULL, `message_signature` varchar(255) NULL, `is_default` tinyint(1), `is_active` tinyint(1) DEFAULT 1 | | حالت وایت‌لیبل؛ یک پروفایل پیش‌فرض همیشه فعال است |
| **settings** | `id`, `clinic_profile_id` FK NULL, `scope` varchar(40) NOT NULL DEFAULT 'global', `key` varchar(100) NOT NULL, `value` json NULL, `type` varchar(20), `label_fa` varchar(150), `is_public` tinyint(1) DEFAULT 0, `updated_by` FK users NULL, `updated_at` | **UNIQUE(`scope`,`key`)** | در صورت `clinic_profile_id`، Scope برابر `profile:{id}` است |

**کلیدهای تعریف‌شده در `settings` (سیدر فاز ۰ / ۳):**

| Scope | Key | نوع | پیش‌فرض | توضیح |
| --- | --- | --- | --- | --- |
| global | `default_max_unvisited_animals` | int | **3** | سقف سراسری حیوانات ویزیت‌نشده هر مشتری |
| global | `appointment_buffer_minutes` | int | 10 | بافر استراحت پیش‌فرض بین نوبت‌ها |
| global | `buffer_before_minutes` | int | 0 | بافر قبل از نوبت |
| global | `calendar_default` | string | `jalali` | `jalali` یا `gregorian` |
| global | `root_lock_enabled` | bool | true | فعال‌سازی قفل روت دامنه |
| global | `root_lock_secret_path` | string | — |بخش مسیر مخفی CRM |
| global | `root_lock_password_hash` | string | — | رمز دروازه ورود (_hash) |
| global | `backup_retention_days` | int | 30 | نگهداری بکاپ‌ها |
| global | `reminder_hours_before` | int | 24 | فاصله یادآور نوبت |
| global | `max_photo_size_kb` | int | 5120 | حداکثر حجم عکس حیوان |
| profile:{id} | `white_label.*` | mixed | — | رنگ، لوگو، امضا، فوتر مختص پروفایل |

> **چرا `scope` به‌جای `clinic_profile_id` در کلید یکتا؟** در MySQL، مقادیر `NULL` در ایندکس UNIQUE تکرار می‌شوند و یکتایی تنظیمات سراسری را نقض می‌کنند؛ `scope='global'` این مشکل را حذف می‌کند.

### ۳٫۴ نوبت‌دهی (`service_types`, `doctors`, `doctor_schedules`, `doctor_time_off`, `doctor_day_locks`, `appointments`, `appointment_logs`)

| جدول / ستون | نوع | محدودیت | توضیح |
| --- | --- | --- | --- |
| **service_types** | `id`, `code` UNIQUE, `name`, `duration_minutes` smallint unsigned NOT NULL, `price` decimal(10,2) DEFAULT 0, `buffer_before_minutes` smallint unsigned DEFAULT 0, `buffer_after_minutes` smallint unsigned DEFAULT 0, `is_active` tinyint(1) DEFAULT 1 | | واکسیناسیون، معاینه، جراحی… |
| **doctors** | `id`, `user_id` FK users UNIQUE, `specialty` varchar(120), `license_no` NULL, `calendar_color` varchar(9), `slot_minutes` smallint unsigned DEFAULT 30, `buffer_after_minutes` smallint unsigned NULL, `is_active` tinyint(1) DEFAULT 1 | | `NULL` در بافر = ارث‌بری از تنظیم سراسری |
| **doctor_schedules** | `id`, `doctor_id` FK, `weekday` tinyint unsigned (۱=دوشنبه … ۷=یکشنبه), `start_time` time, `end_time` time, `break_start_time` time NULL, `break_end_time` time NULL, `is_active` tinyint(1) | UNIQUE(`doctor_id`,`weekday`,`start_time`) | ساعات کاری و استراحت (غیرقابل نوبت‌دهی) |
| **doctor_time_off** | `id`, `doctor_id` FK, `start_at` datetime, `end_at` datetime, `reason` varchar(255) NULL | INDEX(`doctor_id`,`start_at`,`end_at`) | تعطیلی/مرخصی |
| **doctor_day_locks** | `id`, `doctor_id` FK, `lock_date` date | **UNIQUE(`doctor_id`,`lock_date`)** | **فقط برای قفل صف (`FOR UPDATE`) هنگام رزرو؛ وابسته به وضعیت واقعی نیست** |
| **appointments** | | | |
| `id`, `code` | bigint, varchar(24) UNIQUE | | `AP-1404-0001` |
| `client_id`, `animal_id`, `doctor_id`, `service_type_id` | bigint unsigned FK | NOT NULL | |
| `start_at`, `end_at` | datetime | NOT NULL | بازه واقعی خدمت (بدون بافر) |
| `effective_buffer_before`, `effective_buffer_after` | smallint unsigned | DEFAULT 0 | بافر محاسبه‌شده هنگام ثبت (برای ممیزی و آزادسازی) |
| `status` | varchar(20) | DEFAULT 'scheduled' | `scheduled`,`confirmed`,`checked_in`,`completed`,`cancelled`,`no_show` |
| `source`, `calendar_display` | varchar(20), varchar(12) | | منبع ثبت و تقویم انتخابی کاربر |
| `notes`, `cancellation_reason` | text NULL | | |
| `created_by`, `confirmed_at`, `checked_in_at`, `completed_at`, `deleted_at` | | | |
| **appointment_logs** | `id`, `appointment_id` FK, `from_status` varchar(20) NULL, `to_status` varchar(20), `changed_by` FK users NULL, `note` NULL, `created_at` | | تاریخچه تغییر وضعیت |

### ۳٫۵ ویزیت، تجویز و مالی (`visits`, `prescriptions`, `invoices`, `invoice_items`, `payments`)

| جدول / ستون | نوع | محدودیت | توضیح |
| --- | --- | --- | --- |
| **visits** | `id`, `code` UNIQUE, `appointment_id` FK NULL **UNIQUE** (یک ویزیت برای هر نوبت), `animal_id` FK, `client_id` FK, `doctor_id` FK, `visited_at` datetime NOT NULL, `chief_complaint` text NULL, `clinical_exam` text NULL, `diagnosis` text NULL, `treatment_plan` text NULL, `follow_up_at` datetime NULL, `weight_kg` decimal(6,2) NULL, `temperature_c` decimal(4,1) NULL, `status` varchar(16) DEFAULT 'finalized' (`draft`,`finalized`), `is_first_visit` tinyint(1) DEFAULT 0, `created_by`, `finalized_by`, `finalized_at`, `deleted_at` | | **`finalized` تنها محرک تبدیل `visit_status` به `visited` است** |
| **prescriptions** | `id`, `visit_id` FK, `kind` varchar(20) (`medication`,`vaccine`,`procedure`,`food`), `name` varchar(150), `dosage` NULL, `frequency` NULL, `duration_days` smallint NULL, `quantity` decimal(8,2) NULL, `unit` varchar(30) NULL, `unit_price` decimal(10,2) DEFAULT 0, `note` text NULL, `created_at` | | |
| **invoices** | `id`, `code` UNIQUE, `client_id` FK, `visit_id` FK NULL, `appointment_id` FK NULL, `status` varchar(16) DEFAULT 'draft', `subtotal`, `discount`, `tax`, `total` decimal(12,2) DEFAULT 0, `issued_at`, `paid_at`, `created_by`, `created_at`, `updated_at` | | صورتحساب دستی/مرتبط با ویزیت |
| **invoice_items** | `id`, `invoice_id` FK, `description` varchar(255), `quantity` decimal(8,2), `unit_price` decimal(10,2), `total` decimal(12,2) | | |
| **payments** | `id`, `invoice_id` FK, `amount` decimal(12,2), `method` varchar(20) (`cash`,`card`,`transfer`,`other`), `reference_no` NULL, `paid_at` datetime, `received_by` FK users NULL, `note` NULL, `created_at` | | |

### ۳٫۶ اعلان، بکاپ و زیرساخت (`notification_channels`, `reminders`, `system_backups`)

| جدول / ستون | نوع | محدودیت | توضیح |
| --- | --- | --- | --- |
| **notification_channels** | `id`, `name` varchar(100), `type` varchar(16) (`telegram`,`bale`,`email`), `bot_token_enc` text NULL, `chat_id` varchar(191) NULL, `smtp_config` json NULL, `events` json NULL (مثلاً `["appointment_reminder","backup"]`), `is_active` tinyint(1), `last_test_at` datetime NULL, `created_at`, `updated_at` | | توکن به‌صورت رمزنگاری‌شده ذخیره می‌شود |
| **reminders** | `id`, `channel` varchar(16), `target` varchar(191), `template_key` varchar(60), `payload` json NULL, `send_at` datetime NOT NULL, `status` varchar(16) DEFAULT 'pending' (`pending`,`sending`,`sent`,`failed`,`cancelled`), `attempts` tinyint unsigned DEFAULT 0, `last_error` text NULL, `related_type` varchar(60) NULL, `related_id` bigint NULL, `sent_at` datetime NULL, `created_at`, `updated_at` | INDEX(`status`,`send_at`) | صف سبک مبتنی بر دیتابیس (بدون Redis/Queue Worker) |
| **system_backups** | `id`, `filename` varchar(191), `disk_path` varchar(255), `kind` varchar(16) (`database`,`files`,`full`), `size_bytes` bigint unsigned, `checksum` varchar(64), `status` varchar(16), `channels` json NULL, `sent_at` datetime NULL, `created_at` | | تاریخچه بکاپ‌های ارسال‌شده |

---

## ۴. منطق وضعیت «ویزیت‌نشده» و سقف مجاز

### ۴٫۱ ماشین وضعیت

```mermaid
stateDiagram-v2
    [*] --> unvisited: ثبت حیوان از مودال (client_modal / reception)
    unvisited --> visited: VisitStateService::markVisited() داخل تراکنش ویزیت نهایی
    visited --> visited: ویزیت‌های بعدی (تغییری در وضعیت و شمارش نیست)
    unvisited --> unvisited: ویرایش اطلاعات/حساسیت/عکس (بدون تغییر وضعیت)
```

### ۴٫۲ تعیین سقف مؤثر (Effective Limit)

```text
effective_limit(client) =
    client.max_unvisited_animals  (اگر NULL نباشد)
    else settings('global', 'default_max_unvisited_animals')  (پیش‌فرض ۳)
    else 3
```

محدوده معتبر: `1..50`. مقدار `0` به‌معنای «استفاده از پیش‌فرض» نیست و برای جلوگیری از ابهام پذیرفته نمی‌شود؛ در صورت نیاز به بستن ثبت، مشتری `status=blocked` می‌شود.

### ۴٫۳ الگوریتم اتمیک ثبت حیوان (ضد رقابت)

```sql
START TRANSACTION;
SELECT id, max_unvisited_animals, unvisited_animals_count
FROM clients WHERE id = :clientId AND status = 'active' FOR UPDATE;

-- effective_limit را در PHP محاسبه کنید
-- اگر unvisited_animals_count + 1 > effective_limit → ROLLBACK + 422

INSERT INTO animals (..., visit_status, created_via, ...)
VALUES (..., 'unvisited', :via, ...);
INSERT INTO animal_sensitivities (...) VALUES (...);
UPDATE clients
   SET unvisited_animals_count = unvisited_animals_count + 1
 WHERE id = :clientId;
COMMIT;
```

> **چرا `FOR UPDATE` روی `clients`؟** دو درخواست همزمان برای آخرین ظرفیت، پشت قفل ردیف مشتری صف می‌ایستند؛ دومی پس از آزاد شدن قفل، شمارنده به‌روز را می‌بیند و با خطای ۴۲۲ رد می‌شود. بدون این قفل، هر دو می‌توانستند ظرفیت را دور بزنند (Race Condition).

### ۴٫۴ الگوریتم اتمیک تبدیل به ویزیت‌شده

```sql
START TRANSACTION;
SELECT id, visit_status FROM animals WHERE id = :animalId FOR UPDATE;

INSERT INTO visits (..., status='finalized', ...) VALUES (...);

UPDATE animals
   SET visit_status = 'visited', first_visit_at = COALESCE(first_visit_at, :now)
 WHERE id = :animalId AND visit_status = 'unvisited';

-- فقط در صورتی که تغییر واقعی رخ دهد، شمارنده کاهش یابد
UPDATE clients
   SET unvisited_animals_count = GREATEST(0, unvisited_animals_count - 1)
 WHERE id = :clientId AND ROW_COUNT() > 0;   -- در PHP با affected rows چک شود

UPDATE appointments SET status='completed', completed_at=:now WHERE id=:appointmentId;
COMMIT;
```

### ۴٫۵ تطبیق دوره‌ای (Reconciliation)

Cron روزانه، برای تمام مشتریان فعال:
```sql
UPDATE clients c
   LEFT JOIN (
       SELECT client_id, COUNT(*) AS cnt
       FROM animals
       WHERE visit_status = 'unvisited' AND deleted_at IS NULL
       GROUP BY client_id
   ) a ON a.client_id = c.id
SET c.unvisited_animals_count = COALESCE(a.cnt, 0)
WHERE c.unvisited_animals_count <> COALESCE(a.cnt, 0);
```
انحراف در `audit_logs` با `action = 'unvisited_counter_reconciled'` ثبت می‌شود. حذف نرم یک حیوان ویزیت‌نشده نیز در همان تراکنش، شمارنده را یک واحد کاهش می‌دهد.

---

## ۵. محاسبه بافر استراحت و جلوگیری از تداخل نوبت

### ۵٫۱ سلسله‌مراتب بافر

```text
buffer_before = service_type.buffer_before_minutes
                (اگر 0 نباشد) else settings('global','buffer_before_minutes') else 0

buffer_after  = service_type.buffer_after_minutes
                (اگر 0 نباشد) else doctor.buffer_after_minutes
                (اگر NULL نباشد) else settings('global','appointment_buffer_minutes') else 10
```

بازه مسدود‌شده برای تداخل:
```text
occupied_start = start_at - buffer_before
occupied_end   = end_at   + buffer_after
```
دو نوبت روی یک پزشک تداخل دارند iff:
`occupied_start_A < occupied_end_B AND occupied_start_B < occupied_end_A`
(با استثناء نوبت‌های `cancelled`, `no_show` و خود نوبت در حال ویرایش).

همچنین بازه باید کاملاً داخل یکی از دوره‌های `doctor_schedules` همان روز (و خارج `break_*` و `doctor_time_off`) باشد.

### ۵٫۲ قفل اتمیک

```sql
START TRANSACTION;
INSERT IGNORE INTO doctor_day_locks (doctor_id, lock_date) VALUES (:doctorId, :date);
SELECT id FROM doctor_day_locks WHERE doctor_id=:doctorId AND lock_date=:date FOR UPDATE;

-- اکنون هیچ تراکنش دیگری نمی‌تواند برای همین پزشک/روز رزرو کند
SELECT start_at, end_at, effective_buffer_before, effective_buffer_after
FROM appointments
WHERE doctor_id=:doctorId AND DATE(start_at)=:date
  AND status NOT IN ('cancelled','no_show') AND deleted_at IS NULL;

-- بررسی تداخل با occupied_start/end؛ در صورت تداخل → ROLLBACK + پیشنهاد نزدیک‌ترین بازه آزاد
INSERT INTO appointments (...) VALUES (...);
INSERT INTO appointment_logs (...) VALUES (...);
COMMIT;
```

> ردیف `doctor_day_locks` دائمی و سبک است (یک ردیف به‌ازای هر پزشک/روز) و تنها نقشش سریال‌سازی رزروها است؛ نیازی به حذف ندارد.

---

## ۶. استراتژی ایندکس و بودجه کوئری

| جدول | ایندکس | کوئری هدف |
| --- | --- | --- |
| `animals` | `idx_animals_client_status (client_id, visit_status)` | شمارش/لیست حیوانات ویزیت‌نشده مشتری |
| `animals` | `idx_animals_status_created (visit_status, created_at)` | فیلتر سراسری «ویزیت‌نشده» و مرتب‌سازی |
| `animals` | `idx_animals_client_name (client_id, name)` | جستجو در پرونده مشتری |
| `clients` | `uk_clients_phone (phone)`, `idx_clients_unvisited (unvisited_animals_count, status)` | جستجو با تلفن، گزارش ظرفیت |
| `visits` | `idx_visits_animal_date (animal_id, visited_at DESC)` | تاریخچه ویزیت حیوان |
| `visits` | `idx_visits_doctor_date (doctor_id, visited_at DESC)` | گزارش پزشک |
| `appointments` | `idx_appt_doctor_start (doctor_id, start_at, status)` | تداخل و تقویم پزشک |
| `appointments` | `idx_appt_start_status (start_at, status)` | برنامه روزانه کلینیک |
| `appointments` | `idx_appt_animal_start (animal_id, start_at)` | نوبت‌های حیوان |
| `appointments` | `idx_appt_client_start (client_id, start_at)` | نوبت‌های مشتری |
| `reminders` | `idx_reminders_status_send (status, send_at)` | صف Cron |
| `audit_logs` | `idx_audit_user_created (user_id, created_at)` | ممیزی |

**قوانین اجرا:**
- تمام لیست‌ها `paginate(15/25)` و همیشه با `with()` به‌صورت eager loading (جلوگیری از N+1).
- کوئری‌های dashboard و تقویم باید با `EXPLAIN` بررسی شوند؛ هدف `< 100ms` روی دیتابیس تست با ۱۰٬۰۰۰ حیوان و ۵۰٬۰۰۰ نوبت.
- از `SELECT *` در کوئری‌های پرتکرار پرهیز شود؛ فقط ستون‌های موردنیاز.
- تنظیمات پس از هر تغییر در کش فضایی/دیتابیس، با Cache Tag/Flush، خوانده می‌شوند (حداکثر ۱ کوئری برای تمام تنظیمات صفحه).

---

## ۷. مهاجرت‌ها و سیدرها

ترتیب مایگریشن‌ها (هر فاز، فایل‌های با پیشوند زمانی جدا):

| فاز | مایگریشن‌ها |
| --- | --- |
| ۰ | `create_clinic_profiles`, `create_settings`, `create_users_roles_permissions`, `create_audit_logs` |
| ۲ | `create_clients`, `create_species`, `create_animals`, `create_sensitivities`, `create_animal_sensitivities`, `create_animal_documents` |
| ۴ | `create_service_types`, `create_doctors`, `create_doctor_schedules`, `create_doctor_time_off`, `create_doctor_day_locks`, `create_appointments`, `create_appointment_logs` |
| ۵ | `create_visits`, `create_prescriptions`, `create_invoices`, `create_invoice_items`, `create_payments` |
| ۶ | `create_notification_channels`, `create_reminders`, `create_system_backups` |

**سیدرها:**
- `RolesAndPermissionsSeeder`: ۵ نقش و مجموعه مجوزها.
- `DefaultSettingsSeeder`: `default_max_unvisited_animals=3`, بافرها، تقویم، قفل روت، retention.
- `SpeciesSeeder`: گونه‌های رایج فارسی.
- `SensitivitiesSeeder`: حساسیت‌های رایج دارویی/غذایی/محیطی.
- `DefaultClinicProfileSeeder`: پروفایل وایت‌لیبل پیش‌فرض.

> **قانون مایگریشن:** تمام مایگریشن‌ها باید **idempotent و قابل اجرا از مرورگر** (`Artisan::call('migrate', ['--force' => true])`) باشند و نباید به `exec`/Shell وابسته باشند. پیش از هر اجرا، نصاب/پنل یک بکاپ خودکار از دیتابیس می‌گیرد.
