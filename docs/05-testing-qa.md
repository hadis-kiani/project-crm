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
php tests/run.php        # روی SQLite موقت؛ نیازمند: pdo_sqlite (mbstring اختیاری؛ polyfill داخلی هست)
bash tests/http-smoke.sh # تست دود HTTP ویزارد نصب + ورود + کرون (PHP built-in server؛ نیازمند curl)
```
خروجی: هر تست `PASS/FAIL` و خلاصه؛ کد خروج ≠ ۰ اگر تستی fail شود (مناسب CI).

## CI (GitHub Actions) — `.github/workflows/ci.yml`
با هر push به `main`، هر Pull Request، اجرای دستی (workflow_dispatch) و زمان‌بندی هفتگی:
1. **lint** (ماتریس PHP 8.1 / 8.6 / latest): `php -l` روی همه فایل‌های PHP.
2. **tests** (ماتریس PHP 8.1 تا 8.6): اجرای `php tests/run.php` روی SQLite.
3. **smoke**: اجرای `tests/http-smoke.sh` — کپی تمیز پروژه، سرور داخلی PHP با `scripts/dev-router.php`
   (شبیه‌ساز قواعد `.htaccess`)، طی کردن ویزارد ۱→۴ با curl، بررسی `install.lock`/کانفیگ، رد شدن حالت
   قفل‌شده، ورود مدیر، داشبورد، توکن کرون (رد/قبول) و 403 مسیرهای حساس.
4. **package**: ساخت `vet-crm-cpanel.zip` با `scripts/package-cpanel.sh`، بررسی نبودن `docs/tests/scripts/.github`
   و فایل‌های حساس در ZIP، و اجرای همان تست دود روی محتوای اکسترکت‌شده ZIP (شبیه نصب واقعی cPanel).

تست‌های محلی بدون GitHub:
```bash
php -S 127.0.0.1:8000 -t . scripts/dev-router.php   # سرور محلی شبیه cPanel
SMOKE_SRC=/path/to/extracted-zip bash tests/http-smoke.sh   # تست یک ZIP انتشار
KEEP=1 bash tests/http-smoke.sh                     # نگه‌داشتن پوشه موقت و لاگ سرور برای عیب‌یابی
```

## پوشش فعلی تست‌ها (tests/run.php)
- Jalali: بردارهای معلوم + رفت‌وبرگشت سال‌های ۱۳۷۹..۱۴۱۰ شمسی، کبیسه ۱۴۰۳.
- AnimalService: سقف پیش‌فرض ۳، رد ثبت چهارم، نامحدود با ‎۰‎، جا باز شدن بعد از ویزیت، وضعیت‌ها.
- VisitService: چرخش draft→completed، idempotent بودن، `first_visit_at`.
- AppointmentService: تداخل+بافر هر دو جهت، لغوشده بی‌اثر، بافر اختصاصی پزشک.
- Settings: پیش‌فرض‌ها و ذخیره/خواندن.
- UploadService: رد فایل غیرتصویری و پسوند خطرناک (با فایل موقت).
- BackupService: دامپ بازیابی‌پذیر روی DB آزمایشی.
- Installer (هسته ویزارد نصب): پیش‌نیازها/موارد مسدودکننده، نرمال‌سازی موبایل فارسی/+98، اعتبارسنجی
  ورودی‌های مدیر و دیتابیس، نصب کامل SQLite در پوشه موقت (اسکیما، مدیر با هش رمز، seed تنظیمات،
  `config.local.php`، `install.lock`، لاگ `system.install`)، رد نصب دوم (قفل) و رد اسکیمای موجود.
- Schema parity: یکسان بودن ترتیب/نام جداول اسکیمای MySQL و SQLite.
