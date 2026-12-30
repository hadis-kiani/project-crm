# ۰۱ — طراحی دیتابیس (Schema / ERD)

موتور تولید: **MySQL 5.7+/8.0 ، InnoDB ، utf8mb4_unicode_ci**. نسخه SQLite برای توسعه و تست‌ها
موازی نگه داشته می‌شود (`database/schema.sqlite.sql`)؛ هر تغییری باید در هر دو فایل اعمال و در تست‌ها پوشش شود.

## نمودار روابط (ERD)

```mermaid
erDiagram
    users ||-o| doctors : "حساب پزشک"
    users ||-o| customers : "حساب مشتری (اختیاری)"
    customers ||--many animals : "مالک است"
    animals ||--many visits : "ویزیت‌ها"
    animals ||--many appointments : "نوبت‌ها"
    animals ||--many animal_photos : "گالری عکس"
    animals ||--many vaccinations : "سوابق واکسن"
    doctors ||--many visits : "انجام می‌دهد"
    doctors ||--many appointments : "نوبت دارد"
    customers ||--many appointments : "درخواست‌کننده"
    visits ||-o| appointments : "برآمده از نوبت (اختیاری)"
    services ||--many appointments : "خدمت نوبت"
    users ||--many audit_logs : "لاگ حسابرسی"
    appointments ||--many reminders : "یادآور نوبت"
    animals ||--many reminders : "یادآور حیوان"
    backup_logs }o--|| settings : "تنظیم مقصد (منطقی)"
```

## جداول

### users — حساب‌های کاربری همه نقش‌ها
| ستون | نوع | توضیح / قید |
|---|---|---|
| id | BIGINT PK AI | |
| role | ENUM('admin','doctor','reception','customer') | مدیر / پزشک / پذیرش / مشتری |
| full_name | VARCHAR(120) NOT NULL | |
| mobile | VARCHAR(20) UNIQUE NOT NULL | کلید ورود مشتری (نرمال‌شده، فقط ارقام) |
| email | VARCHAR(190) NULL UNIQUE | |
| password_hash | VARCHAR(255) NOT NULL | `password_hash`؛ هرگز متن ساده |
| is_active | TINYINT(1) DEFAULT 1 | غیرفعال‌سازی بدون حذف |
| last_login_at | DATETIME NULL | |
| created_at/updated_at | TIMESTAMP | |

ایندکس: `idx_users_role`, `uq_users_mobile`.

### doctors — پروفایل پزشک (۱-۱ با users)
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT PK | |
| user_id | BIGINT FK→users UNIQUE | |
| specialty | VARCHAR(120) NULL | تخصص |
| default_visit_minutes | INT DEFAULT 30 | مدت پیش‌فرض ویزیت |
| buffer_after_minutes | INT NULL | بافر اختصاصی پزشک؛ NULL یعنی از تنظیمات کلینیک |
| is_available | TINYINT(1) DEFAULT 1 | |

### customers — صاحبان حیوان
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT PK | |
| user_id | BIGINT FK→users NULL UNIQUE | اگر مشتری حساب ورود داشته باشد |
| full_name | VARCHAR(120) NOT NULL | |
| mobile | VARCHAR(20) UNIQUE NOT NULL | |
| email | VARCHAR(190) NULL | |
| address | VARCHAR(500) NULL | |
| notes | TEXT NULL | |
| created_by | BIGINT FK→users NULL | کاربر ثبت‌کننده (پذیرش/ادمین) یا NULL=ثبت‌خودکار مشتری |
| created_at/updated_at | TIMESTAMP | |

### animals — حیوانات (هسته فاز ۲)
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT PK | |
| customer_id | BIGINT FK→customers NOT NULL | ایندکس پرتکرار |
| name | VARCHAR(80) NOT NULL | |
| species | ENUM('dog','cat','bird','rabbit','reptile','fish','other') | گونه |
| breed | VARCHAR(120) NULL | نژاد |
| gender | ENUM('male','female','unknown') DEFAULT 'unknown' | |
| birth_date | DATE NULL | **میلادی** در DB؛ نمایش شمسی در UI |
| weight_kg | DECIMAL(6,2) NULL | |
| color | VARCHAR(80) NULL | |
| microchip | VARCHAR(40) NULL | شماره میکروچیپ؛ ایندکس |
| is_neutered | TINYINT(1) DEFAULT 0 | عقیم/اخته‌شده |
| allergies | TEXT NULL | **حساسیت‌ها/آلرژی‌ها** (دارو، غذا، محیط) — فیلد فرم مودال |
| chronic_conditions | TEXT NULL | بیماری‌های زمینه‌ای |
| current_medications | TEXT NULL | داروهای جاری |
| notes | TEXT NULL | توضیحات آزاد |
| photo_path | VARCHAR(255) NULL | مسیر نسبی در `uploads/animals/...` |
| registered_by | ENUM('customer','staff') NOT NULL | چه‌کسی ثبت کرده (مشتری/پرسنل) |
| has_completed_visit | TINYINT(1) NOT NULL DEFAULT 0 | **ستون نگهداری‌شده وضعیت ویزیت** (ADR-2) |
| first_visit_at | DATETIME NULL | زمان اولین ویزیت تکمیل‌شده |
| is_active | TINYINT(1) DEFAULT 1 | فوت/انتقال با غیرفعال‌سازی (حفظ سابقه) |
| created_at/updated_at | TIMESTAMP | |

ایندکس‌ها: `idx_animals_customer`, `idx_animals_unvisited(customer_id, has_completed_visit, is_active)`
(برای شمارش سقف حیوان ویزیت‌نشده)، `idx_animals_microchip`, `idx_animals_species`.

> **تعریف وضعیت ویزیت (قطعی):** حیوان «ویزیت‌شده» است اگر و فقط اگر دست‌کم یک رکورد در `visits`
> با `animal_id`=حیوان، `doctor_id` غیرNULL و `status='completed'` وجود داشته باشد؛ در غیر این صورت
> **«ویزیت‌نشده»**. `has_completed_visit` کشِ همین گزاره است که تراکنشی در VisitService به‌روز می‌شود
> و کرون شبانه آن را با منبع حقیقت (visits) بازبینی می‌کند. نوبت رزروشده به‌تنهایی ویزیت محسوب نمی‌شود.

### visits — پرونده ویزیت پزشک
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT PK | |
| animal_id | BIGINT FK→animals NOT NULL | ایندکس |
| customer_id | BIGINT FK→customers NOT NULL | Denormalized برای گزارش‌گیری سریع |
| doctor_id | BIGINT FK→doctors NOT NULL | پزشک ویزیت‌کننده |
| appointment_id | BIGINT FK→appointments NULL UNIQUE | اگر از دل نوبت ساخته شده |
| visit_date | DATETIME NOT NULL | زمان ویزیت (میلادی) |
| chief_complaint | TEXT NULL | شکایت اصلی |
| examination | TEXT NULL | معاینه |
| diagnosis | TEXT NULL | تشخیص |
| treatment | TEXT NULL | درمان/اقدامات |
| prescription | TEXT NULL | نسخه/داروها |
| weight_kg / temperature_c | DECIMAL NULL | علائم حیاتی همان ویزیت |
| next_visit_date | DATE NULL | مبنای یادآور ویزیت بعدی |
| status | ENUM('draft','completed','cancelled') DEFAULT 'draft' | فقط `completed` وضعیت حیوان را عوض می‌کند |
| created_by | BIGINT FK→users NULL | |
| created_at/updated_at | TIMESTAMP | |

ایندکس: `idx_visits_animal_status(animal_id,status)`, `idx_visits_doctor_date(doctor_id,visit_date)`.

### appointments — نوبت‌ها
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT PK | |
| animal_id | BIGINT FK→animals NOT NULL | |
| customer_id | BIGINT FK→customers NOT NULL | |
| doctor_id | BIGINT FK→doctors NOT NULL | |
| service_id | BIGINT FK→services NULL | خدمت انتخابی |
| starts_at / ends_at | DATETIME NOT NULL | میلادی؛ `ends_at = starts_at + duration` |
| duration_minutes | INT NOT NULL | اسنپ‌شات مدت در زمان رزرو |
| buffer_minutes | INT NOT NULL DEFAULT 0 | اسنپ‌شات بافر مؤثر *بعد* از این نوبت (از تنظیمات/پزشک) |
| status | ENUM('pending','confirmed','completed','cancelled','no_show') DEFAULT 'pending' | |
| source | ENUM('customer','staff') NOT NULL | |
| notes | TEXT NULL | |
| created_at/updated_at | TIMESTAMP | |

ایندکس: `idx_appt_doctor_time(doctor_id, starts_at, ends_at)` برای کنترل تداخل+بافر.
**قاعده تداخل:** بازه مؤثر نوبت = `[starts_at, ends_at + buffer_minutes)`؛ دو نوبت هم‌پزشک نباید بازه مؤثر هم‌پوشان داشته باشند (به‌جز نوبت‌های لغوشده).

### services — خدمات و تعرفه (فاز ۳)
`id, name, duration_minutes INT, price DECIMAL(12,2) NULL, is_active, created_at`.

### animal_photos — گالری عکس (فاز ۲ تکمیلی؛ عکس اصلی در animals.photo_path)
`id, animal_id FK, path, is_primary TINYINT, created_at` — ایندکس روی animal_id.

### vaccinations — سوابق واکسیناسیون (فاز ۳؛ مبنای یادآور)
`id, animal_id FK, vaccine_name, administered_date DATE, next_due_date DATE NULL, clinic_name, notes, created_at`. ایندکس `idx_vacc_due(next_due_date, animal_id)`.

### reminders — یادآورها
`id, animal_id FK NULL, customer_id FK NULL, appointment_id FK NULL, type ENUM('appointment','next_visit','vaccination','custom'), due_at DATETIME, channel VARCHAR(30) DEFAULT 'internal', status ENUM('pending','sent','cancelled','failed') DEFAULT 'pending', sent_at, message TEXT, created_at`. ایندکس `idx_reminders_status_due(status, due_at)`.
تولید خودکار توسط کرون از `appointments` فردا، `visits.next_visit_date` و `vaccinations.next_due_date`.

### settings — تنظیمات کلیدی-مقداری (فاز ۰/۴)
`key VARCHAR(80) PK, value TEXT NULL, updated_at`. کلیدهای اصلی:

| کلید | پیش‌فرض | معنی |
|---|---|---|
| clinic_name / clinic_phone / clinic_address | — | هویت کلینیک (وایت‌لیبل) |
| primary_color | `#0f766e` | رنگ اصلی UI |
| whitelabel_enabled | `0` | نمایش نام/برند سامانه پیش‌فرض |
| **max_unvisited_animals_per_customer** | **`3`** | **سقف حیوان ویزیت‌نشده هر مشتری؛ ۰ = نامحدود** |
| allow_admin_override_cap | `1` | امکان عبور اضطراری مدیر از سقف (با لاگ) |
| default_visit_minutes | `30` | مدت پیش‌فرض نوبت |
| buffer_after_appointment_minutes | `10` | **بافر استراحت بعد از هر نوبت** |
| calendar_mode | `jalali` | `jalali` / `gregorian` / `both` |
| timezone | `Asia/Tehran` | |
| max_photo_mb | `5` | سقف حجم عکس حیوان |
| backup_keep_local_count | `7` | تعداد بکاپ محلی نگه‌داشته‌شده |
| backup_telegram_enabled / _bot_token / _chat_id | — | مقصد بکاپ تلگرام |
| backup_bale_enabled / _bot_token / _chat_id | — | مقصد بکاپ بله |
| reminder_telegram_enabled / _bot_token / _chat_id | — | ارسال یادآور (فاز ۵) |
| site_lock_enabled / panel_path | `0` / `panel` | قفل روت دامنه + مسیر ورود پنل (فاز ۶) |
| cron_token | (تولید نصاب) | توکن اندپوینت کرون وب |

### backup_logs
`id, filename, size_bytes, destination ENUM('local','telegram','bale','email'), status ENUM('success','failed'), message, created_at`.

### audit_logs
`id, user_id FK NULL, action VARCHAR(80), entity VARCHAR(80) NULL, entity_id BIGINT NULL, meta TEXT NULL (JSON), ip VARCHAR(45), created_at`. ایندکس `idx_audit_user_time(user_id, created_at)`.
رخدادهای اجباری: ورود/خروج، ثبت حیوان (و عبور از سقف)، تکمیل ویزیت، تغییر تنظیمات، بکاپ دستی/کرون، نصب مجدد.

### login_attempts
`id, mobile, ip, success TINYINT, created_at` — محدودسازی ورود در ۱۵ دقیقه (آستانه از کانفیگ کد: ۵ تلاش).

## قواعد یکپارچگی و قراردادها

- همه FKها با `ON DELETE RESTRICT` (حذف فیزیکی رکورد دارای سابقه ممنوع؛ غیرفعال‌سازی با `is_active`).
- حذف حیوان/مشتری هرگز فیزیکی نیست؛ سابقه ویزیت باید حفظ شود.
- `mobile` در همه جداول نرمال‌شده (فقط ارقام لاتین، حذف فاصله/+98→0) تا UNIQUE درست کار کند.
- تاریخ/زمان فقط میلادی ذخیره می‌شود؛ تبدیل شمسی صرفاً در لایه نمایش/ورودی.
- شمارش سقف: `SELECT COUNT(*) FROM animals WHERE customer_id=? AND has_completed_visit=0 AND is_active=1`
  داخل تراکنش با `SELECT ... FOR UPDATE` روی ردیف مشتری (MySQL)؛ در SQLite تراکنش سریالی کفایت می‌کند.
- فایل‌های اسکیما: `database/schema.mysql.sql` (تولید) و `database/schema.sqlite.sql` (توسعه/تست).
  نصاب وب برحسب درایور انتخابی، فایل درست را اجرا می‌کند؛ CASCADE/ENUM در SQLite با CHECK شبیه‌سازی می‌شود.
