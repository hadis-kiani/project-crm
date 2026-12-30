# فاز ۰ — پایه و فونداسیون (Foundation)

**Objective فاز:** زیرساخت قابل استقرار روی cPanel بدون SSH: نصاب تحت وب، اسکیما، روتر، تنظیمات، کانفیگ و بسته‌بندی.
**معیار پذیرش فاز:** روی یک محیط تمیز (بدون config.local) با اجرای `install.php` در مرورگر، سامانه نصب،
مدیر ساخته و صفحه ورود نمایش داده شود؛ تست‌های `tests/run.php` مربوط به این فاز سبز باشند.

| تسک | Objective | پیاده‌سازی | تست / معیار پذیرش |
|---|---|---|---|
| P0-T01 اسکیمای دیتابیس | جداول کامل طبق 01-database برای MySQL و SQLite | `database/schema.mysql.sql` + `schema.sqlite.sql` | اجرای اسکیما روی SQLite موقت بدون خطا؛ همه جداول/ایندکس‌ها موجود |
| P0-T02 اتصال PDO | لایه Database با Prepared و خطای امن | `app/Core/Database.php` | اتصال موفق sqlite حافظه‌ای و mysql (در صورت کانفیگ)؛ exception با پیام فارسی |
| P0-T03 نصاب وب | ویزارد ۴ مرحله‌ای بدون ترمینال: پیش‌نیازها ← دیتابیس (تست اتصال) ← کلینیک/مدیر ← پایان (اسکیما، ادمین، کانفیگ، قفل، توکن و دستورهای کرون) | `install.php` (UI) + `app/Core/Installer.php` (هسته) + `scripts/dev-router.php` (سرور محلی) | تست واحد نصب کامل SQLite در پوشه موقت + رد نصب دوم (install.lock) + رد اسکیمای موجود؛ تست دود HTTP کل ویزارد (`tests/http-smoke.sh`) |
| P0-T04 روتر و Front Controller | مسیریابی Method+Path و .htaccess سازگار با زیرپوشه | `index.php`, `.htaccess`, `app/Core/Router.php` | مسیریابی پارامتر `{id}`؛ کار در روت و زیرپوشه |
| P0-T05 تنظیمات (Settings) | خواندن/نوشتن کلید-مقدار با پیش‌فرض‌ها | `app/Core/Settings.php` + seed در نصاب | پیش‌فرض `max_unvisited…=3` و `buffer=10`؛ ست(get) صحیح |
| P0-T06 تقویم شمسی | تبدیل میلادی↔شمسی و قالب‌بندی فارسی | `app/Core/Jalali.php` | بردارهای معلوم: 2024-03-20=1403-01-01، 2025-03-20=1403-12-30، رفت‌وبرگشت کامل ۱۹۰۰..۲۱۰۰ |

**Verification Loop فاز ۰:** خروجی هر تسک با تست همان تسک مقایسه شد (run.php)؛ انحراف خاصی یافت نشد.
چک‌لیست هر تسک = Objective ← Test Case ← Implementation ← Re-check (رجوع: 05-testing-qa.md).
