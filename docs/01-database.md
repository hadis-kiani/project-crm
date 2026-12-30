# ۰۱ — طراحی دیتابیس (Database Design)

> موتور: MySQL 5.7+ / MariaDB 10.4+ — InnoDB، چرست `utf8mb4`، مرتب‌سازی `utf8mb4_unicode_ci`.
> فایل اجرایی متناظر: `database/schema.sql` (همین سند و فایل SQL باید در هر تغییر اسکیما، هم‌زمان به‌روز شوند — چک‌لیست بازبینی در `03-qa-loop.md`).
> قواعد کلی: کلید اصلی `BIGINT UNSIGNED AUTO_INCREMENT`؛ تاریخ‌ها میلادی `DATETIME`/`DATE` (تبدیل شمسی فقط در UI — R-15)؛ Soft Delete با `deleted_at` برای موجودیت‌های اصلی؛ همه مقادیر پولی `DECIMAL(12,2)`.

---

## ۱) نمودار روابط (ERD)

```mermaid
erDiagram
    users ||--o{ audit_logs : "who"
    users ||--o| doctors : "profile"
    users ||--o| customers : "portal account"
    customers ||--o{ pets : "owns"
    pets ||--o{ pet_allergies : "has"
    pets ||--o{ visits : "medical history"
    pets ||--o{ pet_vaccinations : "received"
    pets ||--o{ appointments : "booked"
    doctors ||--o{ appointments : "conducts"
    doctors ||--o{ visits : "records"
    doctors ||--o{ doctor_schedules : "weekly"
    doctors ||--o{ doctor_schedule_exceptions : "days off"
    doctors ||--o{ doctor_services : "offers"
    services ||--o{ doctor_services : "priced by"
    services ||--o{ appointments : "requested"
    appointments ||--o| visits : "results in"
    visits ||--o| prescriptions : "issues"
    prescriptions ||--o{ prescription_items : "contains"
    customers ||--o{ invoices : "billed"
    visits ||--o{ invoices : "origin"
    invoices ||--o{ invoice_items : "lines"
    invoices ||--o{ payments : "settled by"
    customers ||--o{ reminders : "receives"
    pets ||--o{ reminders : "about"
    customers ||--o{ notifications : "sent to"
    pets ||--o{ uploads : "photos"
```

---

## ۲) فهرست جداول و نقش هر کدام

| # | جدول | نقش | نیازمندی مرتبط |
|---|---|---|---|
| 1 | `users` | حساب‌های ورود همه نقش‌ها (رمز/OTP، موبایل، وضعیت فعال) | R-01, R-02 |
| 2 | `auth_otps` | کدهای یک‌بارمصرف مشتریان (هش‌شده، انقضادار) | R-02 |
| 3 | `customers` | پروفایل مشتری (ممکن است حساب پورتال نداشته باشد و پذیرش او را ثبت کند) | R-05 |
| 4 | `doctors` | پروفایل حرفه‌ای پزشک متصل یک‌به‌یک به `users` | R-12 |
| 5 | `services` | خدمات و تعرفه پایه کلینیک | R-13 |
| 6 | `doctor_services` | قیمت/مدت اختصاصی هر پزشک برای هر خدمت | R-13 |
| 7 | `pets` | حیوانات؛ قلب منطق R-06 تا R-11 | R-06..R-11 |
| 8 | `pet_allergies` | حساسیت‌های ساخت‌یافته حیوان (ردیف‌های پویای فرم مودال) | R-07 |
| 9 | `doctor_schedules` | شیفت هفتگی پزشک | R-14 |
| 10 | `doctor_schedule_exceptions` | مرخصی/ساعت کاری خاص یک روز | R-14 |
| 11 | `appointments` | نوبت‌ها با مدت و بافر Snapshot | R-16, R-17, R-18 |
| 12 | `visits` | ویزیت پزشکی؛ وجود رکورد = «ویزیت‌شده» | R-19, R-09 |
| 13 | `prescriptions` | نسخه متصل به ویزیت | R-20 |
| 14 | `prescription_items` | اقلام دارویی نسخه | R-20 |
| 15 | `pet_vaccinations` | واکسن‌ها و سررسید بعدی | R-21, R-22 |
| 16 | `reminders` | صف یادآورها (واکسن/فالوآپ/سفارشی) | R-22 |
| 17 | `notifications` | صف ارسال پیامک/تلگرام/بله/پنل با نتیجه | R-23 |
| 18 | `invoices` | فاکتور | R-24 |
| 19 | `invoice_items` | اقلام فاکتور | R-24 |
| 20 | `payments` | پرداخت‌ها | R-24 |
| 21 | `settings` | همه تنظیمات کلینیک (کلید-حانواده‌ای) | R-10, R-16, R-23, R-25 |
| 22 | `backups` | لاگ بکاپ‌ها و مقصد ارسال | R-25d |
| 23 | `audit_logs` | لاگ رویدادهای حساس | R-04 |
| 24 | `uploads` | رجیستری فایل‌های آپلودشده (عکس حیوان، لوگو…) | R-08, R-25c |
| 25 | `schema_versions` | نسخه اسکیمای اعمال‌شده برای آپدیتر وب | R-25a |

---

## ۳) جزئیات ستون‌های کلیدی (خارج از متن کامل SQL)

### `users`
- `role` ENUM: `admin | doctor | reception` (کارکنان) و `customer` (حساب پورتال مشتری).
- `mobile` یکتا و نرمال‌شده (۱۱ رقم با صفر اول)؛ کلید ورود OTP و رمز است.
- `password_hash` nullable: حساب OTP-only می‌تواند بدون رمز باشد.

### `customers`
- `user_id` nullable و یکتا: اگر پذیرش مشتری را بدون حساب پورتال ثبت کند، این ستون NULL می‌ماند؛ با فعال‌سازی پورتال پر می‌شود.
- `mobile` یکتا روی خود جدول مشتری است (چون مرجع پیامک‌ها و فاکتور، موجودیت مشتری است نه حساب ورود).

### `pets` — قلب منطق ویزیت‌نشده (R-09/R-10)
- `customer_id` مالک حیوان (FK RESTRICT — حیوان مشتری‌دار هرگز یتیم نمی‌شود).
- `species` ENUM استاندارد + `species_custom` برای «سایر».
- `birth_date` (میلادی) و در نبود آن `age_months_estimate`.
- `photo_path` مسیر نسبی داخل `storage/app/public/pets`؛ نمایش فقط از طریق کنترلر (ADR-5).
- `allergies_summary` متن خلاصه و آماده‌نمایش (از `pet_allergies` ساخته می‌شود تا لیست‌ها سریع باشند).
- `first_visit_at` ستون کش: در همان تراکنش ثبت اولین ویزیت، مقداردهی می‌شود.
> **تعریف مرجع وضعیت:** حیوان «ویزیت‌نشده» است اگر و فقط اگر هیچ ردیفی در `visits` برایش نباشد:
> ```sql
> NOT EXISTS (SELECT 1 FROM visits v WHERE v.pet_id = pets.id)
> ```
> برای سرعت، فیلتر لیست از `first_visit_at IS NULL` استفاده می‌کند و کرون شبانه (Phase 5) کش را با EXISTS آشتی می‌دهد.

### `pet_allergies`
- ردیف‌های فرم پویای مودال: `allergen` + `severity` ENUM(`mild,moderate,severe`) + `notes`. حذف حیوان ← حذف آبشاری حساسیت‌ها.

### `appointments`
- `starts_at` زمان شروع (میلادی)، `duration_minutes` مدت خدمت، `buffer_minutes` بافر Snapshot هنگام رزرو (R-16).
- `ends_at` ستون Generated (Stored) = `starts_at + duration_minutes`.
- **قانون تداخل (R-17):** دو نوبت فعال (`pending/confirmed`) از یک پزشک تداخل دارند اگر بازهٔ «شروع تا پایان+بافر» آن‌ها هم‌پوشانی داشته باشد. کنترل داخل تراکنش با `SELECT ... FOR UPDATE` روی نوبت‌های همان روز پزشک.
- روی `pets` کلید یکتای ترکیبی `(id, customer_id)` تعریف شده و `appointments` با FK ترکیبی `(pet_id, customer_id)` به آن وصل می‌شود تا نوبتِ حیوانِ مشتریِ دیگری به‌صورت ساختاری ناممکن شود.

### `visits`
- `appointment_id` یکتا و nullable: هر نوبت حداکثر یک ویزیت؛ ویزیتِ بدون نوبت قبلی (مراجعه حضوری مستقیم) هم ممکن است.
- ثبت ویزیت، هم‌زمان در یک تراکنش: (۱) درج ویزیت (۲) مقداردهی `pets.first_visit_at` در صورت اولین ویزیت (۳) اگر `follow_up_date` دارد، درج ردیف `reminders` از نوع `follow_up`.

### `pet_vaccinations`
- `next_due_date` مبنای موتور یادآور است (R-22)؛ ایندکس روی آن برای کرون.

### `reminders` و `notifications`
- دو صف مجزا: `reminders` «چه چیزی، برای چه کسی، چه زمانی سررسید است»؛ `notifications` «چه پیامی، از چه کانالی، با چه نتیجه‌ای ارسال شد». یکتایی منطقی یادآور با ترکیب `(related_type, related_id, type)` در کد سرویس کرون تضمین می‌شود (جلوگیری از ارسال تکراری).

### `settings` (الگوی کلید-خانواده)
- `key` یکتا با پیشوند خانواده، مثال‌ها:
  - `pets.max_unvisited_per_customer` = `3` — R-10
  - `pets.allow_customer_add_pet` = `1`
  - `booking.default_buffer_minutes` = `10` — R-16
  - `booking.default_slot_minutes` = `30`
  - `booking.allow_customer_booking` = `1`
  - `branding.clinic_name`, `branding.logo_path`, `branding.primary_color`, `branding.favicon_path`, `branding.footer_text` — R-25c
  - `notifications.sms_provider`, `notifications.sms_api_key`, `notifications.sms_sender`, `notifications.otp_enabled` — R-23/R-02
  - `backup.telegram_enabled/bot_token/chat_id`, `backup.bale_enabled/bot_token/chat_id`, `backup.retention_days`=`14`, `backup.local_enabled` — R-25d
  - `security.login_throttle_attempts` = `5`
- مقادیر حساس (توکن ربات‌ها و کلید پیامک) در UI ماسک می‌شوند و تغییرشان در `audit_logs` ثبت می‌گردد.

### `backups`
- هر اجرای بکاپ یک ردیف: نام فایل، حجم، مقصدها (`local,telegram,bale`)، وضعیت (`running/success/failed`) و خطا. فایل‌ها در `storage/backups` (خارج روت وب) با نام تصادفی-زمان‌دار.

---

## ۴) استراتژی ایندکس‌ها (برای هاست اشتراکی، هر ایندکس هزینه دارد)

| جدول | ایندکس‌های کلیدی | چرا |
|---|---|---|
| `pets` | `(customer_id)`, `(customer_id, first_visit_at)`, `(name)` | لیست حیوانات مشتری، فیلتر ویزیت‌نشده، جستجو |
| `appointments` | `(doctor_id, starts_at)`, `(pet_id, starts_at)`, `(status, starts_at)` | چک تداخل، سوابق حیوان، صف تأیید پذیرش |
| `visits` | `(pet_id, visited_at)`, `(doctor_id, visited_at)`, یکتا روی `appointment_id` | تایم‌لاین پرونده، گزارش پزشک |
| `pet_vaccinations` | `(next_due_date)`, `(pet_id, administered_date)` | کرون یادآور، سابقه واکسن |
| `reminders` | `(status, due_date)`, `(related_type, related_id)` | صف کرون، ضد تکرار |
| `notifications` | `(status, created_at)` | صف ارسال و Retry |
| `customers` | یکتا روی `mobile` | جستجو/ورود |
| `audit_logs` | `(entity_type, entity_id)`, `(user_id, created_at)` | رهگیری موجودیت/کاربر |

کوئری‌های داغ با `EXPLAIN` در تسک پایانی Phase 8 بازبینی می‌شوند و ایندکس اضافه فقط با توجیه EXPLAIN افزوده می‌شود (جلوگیری از تورم ایندکس روی هاست اشتراکی).

---

## ۵) سیاست حذف و یکپارچگی

- موجودیت‌های مالی/پزشکی (فاکتور، پرداخت، ویزیت، نوبت) هرگز hard/hard-cascade حذف نمی‌شوند: FK آن‌ها `RESTRICT`/`SET NULL` است؛ حذف از طریق Soft Delete یا وضعیت لغو انجام می‌شود.
- فرزندان صرفاً نمایشی/جزئی (حساسیت، اقلام نسخه/فاکتور) با حذف والد آبشاری (`CASCADE`) پاک می‌شوند.
- هیچ داده پزشکی یا مالی بدون ردپای Audit تغییر نمی‌کند (R-04).

---

## ۶) نگهداری اسکیما

1. منبع حقیقت اجرایی: `database/schema.sql` (نصب تازه) و `database/updates/*.sql` (افزایشی).
2. سند ۰۱ و فایل SQL در **همان تسک** و با هم ویرایش می‌شوند؛ ناهم‌خوانی = نقص بازبینی (به سند ۰۳ مراجعه شود).
3. نصاب وب و آپدیتر وب جدول `schema_versions` را مبنا قرار می‌دهند.
4. تست سازگاری: اجرای `schema.sql` روی دیتابیس خالی و سپس `SHOW TABLES` و تست درج/جوین نمونه (Phase 0).
