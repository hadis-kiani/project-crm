# ۰۵ — چرخه تضمین کیفیت و تست‌محور (Verification Loop)

برای **هر پنل و هر تسک اتمیک** این چرخه اجباری است و ایجنت قبل از رفتن به تسک بعدی باید آن را کامل کند:

## گام ۱ — قبل از کدنویسی: هدف و تست
- در فایل فاز همان تسک: **Objective** دقیق + **Test Cases / Acceptance Criteria** مکتوب (چه ورودی، چه خروجی مورد انتظار، چه خطایی).
- تست خودکار در `tests/run.php` (در صورت قابل‌تست‌بودن در لایه Service) اول نوشته/قرمز می‌شود.

## گام ۲ — پیاده‌سازی
- مطابق استانداردهای فاز (Prepared Statement، escape، CSRF، تراکنش)؛ حداقل تغییر لازم (بدون رگرسیون فازهای قبل).

## گام ۳ — بازبینی و بهبود (بلافاصله پس از تسک)
- اجرای تست‌های همان تسک + کل مجموعه؛ مقایسه خروجی با Objective و Acceptance فایل فاز.
- در صورت باگ/نقص منطقی/انحراف: **همان‌جا اصلاح** و تست دوباره؛ سپس باگ و راه‌حل در صورت مهم‌بودن در فایل فاز ثبت شود.
- بازبینی دستی UI برای تسک‌های نمایشی (مودال، بج ویزیت‌نشده) در حالت‌های مرزی (سقف پر، عکس نامعتبر…).

## اجرای تست‌ها
```bash
php tests/run.php               # تست‌های سرویس‌ها؛ روی SQLite موقت (pdo_sqlite)
php tests/installer.php         # تست موتور نصب (App\Core\Installer) روی روت موقت
php tests/check-installed.php   # اسموک‌چک روی نسخهٔ نصب‌شده: کانفیگ، لاک، مدیر، تنظیمات، جداول
tests/web-wizard-check.sh       # تست سرتاسری ویزارد وب: php -S + curl (مرحله ۱ تا قفل شدن نصاب)
```
خروجی: هر تست `PASS/FAIL` و خلاصه؛ کد خروج ≠ ۰ اگر تستی fail شود (مناسب CI).

## CI — GitHub Actions

ورک‌فلو [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) روی هر `push` و `pull_request`
(و دستی با `workflow_dispatch`) اجرا می‌شود؛ روی PHP 8.1/8.2/8.3 و فقط با `php` CLI
(پروژه وابستگی Composer ندارد، پس مرحلهٔ install وجود ندارد):

| جاب | کار |
|---|---|
| `lint` | سینتکس همهٔ فایل‌های PHP با `php -l` (ماتریس 8.1–8.3) |
| `test` | `php tests/run.php` + `php tests/installer.php` (ماتریس 8.1–8.3) |
| `installer-sqlite` | کپی پروژه به پوشهٔ موقت ← `php install-cli.php --no-interaction --driver=sqlite ...` ← `tests/check-installed.php` ← اجرای کل سوئیت روی کپی نصب‌شده |
| `installer-mysql` | همان مسیر روی MySQL 8.0 (کانتینر سرویس گیت‌هاب) |
| `web-wizard` | `tests/web-wizard-check.sh` سرتاسری علیه `php -S` |
| `package` | ساخت ZIP استقرار cPanel با `scripts/package-cpanel.sh` و آپلود به‌عنوان Artifact |

اجراهای هم‌زمان روی یک رف با `concurrency: cancel-in-progress` لغو می‌شوند تا صف CI کوتاه بماند.

## پوشش فعلی تست‌ها (tests/run.php)
- Jalali: بردارهای معلوم + رفت‌وبرگشت سال‌های ۱۳۷۹..۱۴۱۰ شمسی، کبیسه ۱۴۰۳.
- AnimalService: سقف پیش‌فرض ۳، رد ثبت چهارم، نامحدود با ‎۰‎، جا باز شدن بعد از ویزیت، وضعیت‌ها.
- VisitService: چرخش draft→completed، idempotent بودن، `first_visit_at`.
- AppointmentService: تداخل+بافر هر دو جهت، لغوشده بی‌اثر، بافر اختصاصی پزشک.
- Settings: پیش‌فرض‌ها و ذخیره/خواندن.
- UploadService: رد فایل غیرتصویری و پسوند خطرناک (با فایل موقت).
- BackupService: دامپ بازیابی‌پذیر روی DB آزمایشی.
- Installer (tests/installer.php): ساخت کانفیگ/لاک/توکن کرون، هش رمز مدیر، سید تنظیمات، ساخت جداول
  از هر دو اسکیما، رد دیتابیس غیرخالی و ورودی نامعتبر (موبایل/رمز/نام مدیر)، گزارش محیط.
- Web wizard (tests/web-wizard-check.sh): گردش کامل مرورگر-کم (CSRF، سشن، ریدایرکت مرحله‌ها) + قفل شدن نصاب.
