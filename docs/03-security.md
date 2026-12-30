# ۰۳ — امنیت، نقش‌ها، قفل روت دامنه و وایت‌لیبل

---

## ۱. ماتریس تهدید و کنترل

| تهدید | کنترل پیاده‌سازی‌شده | فاز |
| --- | --- | --- |
| دسترسی مستقیم به روت دامنه یا فایل‌های `.env`/`vendor` | `public_html/index.html` ایستا، `.htaccess` deny، `RootGate`، قرارگیری کد خارج از DocumentRoot | ۰، ۱ |
| ورود غیرمجاز /Brute-force | `Hash` بکرپت/آرگون، `RateLimiter` (۵ تلاش/دقیقه)، قفل موقت حساب، CSRF، `HttpOnly`+`Secure`+`SameSite=Lax` | ۱ |
| ارتقای مجوز (Privilege Escalation) | RBAC مبتنی بر `permissions` در میان‌افزار و Policy، بررسی مجوز در سرویس و View | ۱ |
| دور زدن سقف حیوان ویزیت‌نشده با درخواست همزمان | `SELECT ... FOR UPDATE` روی ردیف `clients` داخل تراکنش | ۲ |
| تزریق SQL / XSS | Query Builder/Eloquent با Binding، Blade `{{ }}`، CSP و `X-Content-Type-Options` | تمام فازها |
| آپلود فایل مخرب (PHP در عکس) | اعتبارسنجی `finfo` + لیست سفید MIME، **بازنویسی تصویر توسط GD**، نام تصادفی، `.htaccess` با `php_flag engine off`، ممنوعیت مسیرهای `..` | ۲ |
| افشای توکن تلگرام/بله | ذخیره با `Crypt::encryptString`، عدم نمایش کامل در UI (فقط آخر ۴ کاراکتر)، لاگ‌نکردن توکن | ۶ |
| لوگو/رنگ وایت‌لیبل ناسازگار یا تزریق CSS | اعتبارسنجی Hex Color (`^#[0-9A-Fa-f]{6}$`)، بازنویسی لوگو با GD، عدم اجازه ورود CSS خام | ۳ |
| دستکاری بکاپ یا دانلود غیرمجاز | بکاپ خارج از `public`، لینک موقت امضا‌شده، مجوز `backups.download`، ثبت در `audit_logs` | ۶ |
| خطاهای فاش‌کننده در produção | `APP_DEBUG=false`, `display_errors=Off`, صفحه خطای فارسی عمومی، جزئیات فقط در `storage/logs` | ۰، ۷ |

---

## ۲. نقش‌ها و ماتریس مجوزها (RBAC)

| مجوز | `super_admin` | `manager` | `doctor` | `receptionist` | `accountant` |
| --- | :---: | :---: | :---: | :---: | :---: |
| `users.manage` | ✔ | ✔ | — | — | — |
| `settings.read` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `settings.write` | ✔ | ✔ | — | — | — |
| `clients.view` / `clients.create` / `clients.edit` | ✔ | ✔ | ✔(خواندن) | ✔ | ✔(خواندن) |
| `animals.view` / `animals.create` (مودال) | ✔ | ✔ | ✔(خواندن) | ✔ | — |
| `animals.edit` / `animals.delete` | ✔ | ✔ | ✔(پزشک معالج) | ✔ | — |
| `appointments.view` / `appointments.create` / `appointments.edit` | ✔ | ✔ | ✔ | ✔ | ✔(خواندن) |
| `visits.create` / `visits.edit` | ✔ | ✔ | ✔ | — | — |
| `visits.view_sensitivities` | ✔ | ✔ | ✔ | ✔ | — |
| `invoices.manage` / `payments.create` | ✔ | ✔ | — | — | ✔ |
| `white_label.manage` | ✔ | ✔ | — | — | — |
| `backups.manage` / `backups.download` / `backups.restore` | ✔ | ✔ / — / — | — | — | — |
| `audit.view` | ✔ | ✔ | — | — | — |

> **قانون:** نمایش دکمه در View به‌تنهایی امنیت نیست؛ هر endpoint باید میان‌افزار `can:{permission}` و هر Service باید بررسی مجوز مربوط به رکورد (مثلاً پزشک معالج) را داشته باشد.

---

## ۳. قفل دسترسی از روت دامنه (`RootGate`)

### هدف
بازدیدکننده‌ای که دامنه اصلی را بدون مسیر و رمز باز می‌کند **نباید هیچ نشانی، فرم ورود، لوگو یا پیامی از CRM ببیند**.CRM تنها از `{APP_URL}/{root_lock_secret_path}` قابل دسترسی است و در صورت فعال بودن دروازه رمز، پس از وارد کردن رمز، می‌تواند فرم ورود پرسنل را ببیند.

### جریان

```mermaid
flowchart LR
    A["GET / (روت دامنه)"] --> B["index.html ایستا<br/>«سامانه موقتاً در دسترس نیست»"]
    C["GET /{secret_path}"] --> D{"RootGate middleware"}
    D -->|"مسیر نادرست"| B
    D -->|"رمز دروازه فعال و کوکی امضا نشده"| E["فرم رمز دروازه<br/>throttle:5,1"]
    D -->|"معتبر"| F["Auth / Login پرسنل"]
    E -->|"رمز صحیح → کوکی امضا‌شده HttpOnly ۸ ساعته"| F
```

### جزئیات پیاده‌سازی
- کلیدها در `settings`: `root_lock_enabled`, `root_lock_secret_path` (حداقل ۱۲ کاراکتر تصادفی، `[a-zA-Z0-9_-]`), `root_lock_password_hash`.
- کوکی `root_gate` با `HMAC-SHA256` امضا می‌شود و شامل `expires_at` و `path_hash` است؛ تغییر مسیر مخفی، کوکی را باطل می‌کند.
- تمام مسیرهای اپلیکیشن (غیر از `/install`, `/system/cron/tick`, `/assets/*`) پشت `RootGate`اند؛ بنابراین با حدس زدن مسیر یک View هم نمی‌توان به آن رسید.
- تلاش ناموفق رمز دروازه با `RateLimiter` و `audit_logs` (`action='root_gate_failed'`) ثبت می‌شود.
- فعال‌سازی/تغییر مسیر و رمز فقط توسط `super_admin` در `Admin → Security` امکان‌پذیر است و **تغییر مسیر، بلافاصله تمام نشست‌های دروازه را باطل می‌کند**.

---

## ۴. حالت وایت‌لیبل

- پروفایل فعال از `clinic_profiles` خوانده و در `WhiteLabelContext` کش می‌شود (تغییر پروفایل، کش را flush می‌کند).
- متغیرهای CSS در `<head>` به‌صورت `--brand-primary`, `--brand-accent`, `--brand-logo` تزریق می‌شوند؛ **هیچ رنگ/نامی در Blade سخت‌کد نیست**.
- موارد قابل شخصی‌سازی: نام کلینیک، نام حقوقی، لوگو، Favicon، رنگ اصلی/فرعی، شعار، تلفن، نشانی، متن فوتر، امضای پیام‌های یادآور، پیشوند شماره فاکتور/نوبت.
- اعتبارسنجی: رنگ Hex، لوگو حداکثر ۲ MB (PNG/JPG/WebP، بازنویسی GD، حداقل ۱۲۰×۱۲۰، حذف EXIF)، متون حداکثر طول مشخص و escaped در Blade.
- در صورت خالی بودن لوگو، یک حرف اول نام کلینیک به‌صورت SVG ایمن نمایش داده می‌شود.

---

## ۵. امنیت فرم مودال حیوان و آپلود عکس

1. **CSRF:** تمام درخواست‌های `POST/PUT/DELETE` توکن CSRF الزامی؛ مودال آن را از `<meta name="csrf-token">` می‌خواند.
2. **اعتبارسنجی (`StoreAnimalRequest`):** `name` الزامی ≤120، `species_id` وجود دارد و `is_active` است، `weight_kg` عددی 0..500، `birth_date` ≤ امروز، `microchip_id` یکتا، `sensitivities.*.severity` در لیست مجاز، حداکثر ۲۰ حساسیت.
3. **عکس:**
   - حداکثر `max_photo_size_kb` (پیش‌فرض ۵۱۲۰)، فرمت مجاز `jpeg,png,webp`.
   - بررسی واقعی با `finfo_file` (نه پسوند و نه `$_FILES['type']`)، سپس خواندن توسط GD و `imagecreatefrom*`.
   - **بازنویسی به تصویر جدید** (حداکثر ۱۲۰۰×۱۲۰۰، تامبنیل ۳۰۰×۳۰۰) ⇒ EXIF و هرگونه Payload جاسازی‌شده حذف می‌شود.
   - نام فایل: `{random_uuid}.webp` در `public/uploads/animals/{YYYY}/{MM}/`، بدون مسیر کاربر در نام فایل.
   - در صورت شکست تراکنش ثبت حیوان، فایل نوشته‌شده حذف می‌شود؛ در ویرایش، عکس قدیمی post-commit پاک می‌شود.
4. **محدودیت نرخ:** `throttle:20,1` روی ثبت حیوان برای جلوگیری از اسپم/آزمون سقف.

---

## ۶. تنظیمات امنیتی عمومی و لاگ‌ها

- کوکی‌ها: `HttpOnly`, `Secure` (در HTTPS), `SameSite=Lax`; `SESSION_ENCRYPT` اختیاری.
- هدرها در `.htaccess` (بخش ۳ از سند استقرار) + CSP ملایم برای صفحات اپ.
- `APP_DEBUG=false` و `APP_ENV=production` الزامی در `.env` استقرار؛ نصاب به‌طور خودکار این مقادیر را می‌نویسد.
- رموز عبور: حداقل ۱۰ کاراکتر، ترکیب حرف و عدد، `Hash::make()` (Bcrypt با cost ۱۲؛ اگر `argon2id` در هاست موجود باشد ترجیح داده می‌شود).
- `audit_logs` تمام رویدادهای حساس را ثبت می‌کند: ورود/خروج، شکست ورود، تغییر سقف، ثبت/حذف حیوان ویزیت‌نشده، تبدیل وضعیت ویزیت، تغییر وایت‌لیبل/قفل روت، اجرای مایگریشن، بکاپ/بازیابی.
- **هرگز** در لاگ ثبت نشود: رمز عبور، توکن بات، محتوای `.env`, شماره کارت.
- برای جزئیات پیاده‌سازی و یادآورها به [`02-deployment-cpanel.md`](02-deployment-cpanel.md) و [`phase-6.md`](phase-6.md) مراجعه شود.
