# نرم‌افزار مدیریت کلینیک دامپزشکی (CRM)

[![CI](https://github.com/hadis-kiani/project-crm/actions/workflows/ci.yml/badge.svg)](https://github.com/hadis-kiani/project-crm/actions/workflows/ci.yml)

سامانه مدیریت مشتریان و حیوانات کلینیک دامپزشکی: ثبت مشتری و حیوان (با مودال و آپلود عکس)،
وضعیت «ویزیت‌شده / ویزیت‌نشده» حیوانات، سقف مجاز حیوان ویزیت‌نشده برای هر مشتری،
نوبت‌دهی با تقویم شمسی/میلادی و بافر استراحت بین نوبت‌ها، تنظیمات و وایت‌لیبل،
بکاپ خودکار (Cron) و ارسال بکاپ به تلگرام/بله، یادآورها و لاگ حسابرسی.

> **قید اصلی استقرار:** هاست اشتراکی cPanel **بدون SSH و ترمینال**. کل سامانه با چند کلیک
> (آپلود ZIP در File Manager + نصاب تحت وب) نصب می‌شود. راهنمای گام‌به‌گام: [docs/04-cpanel-deployment.md](docs/04-cpanel-deployment.md)

## پشته فناوری (خلاصه — جزئیات در docs/00-architecture.md)

| لایه | انتخاب |
|---|---|
| زبان/ران‌تایم | PHP 8.1+ (پیشنهادی 8.2) — **Vanilla PHP، بدون Composer و بدون هیچ وابستگی خارجی** |
| دیتابیس تولید | MySQL 5.7+/8.0 (InnoDB, utf8mb4) از طریق PDO |
| دیتابیس توسعه/دمو | SQLite (PDO) — همان کد، فقط کانفیگ متفاوت |
| فرانت‌اند | Server-Side Rendering + CSS/JS دستی (بدون بیلد، بدون CDN اجباری)؛ RTL و فونت فارسی |
| زمان‌بندی وظایف | Cron Job پنل cPanel → `cron/cli.php` یا فراخوانی توکن‌دار `cron.php` |
| بکاپ | دامپ PHP خالص (بدون mysqldump) + ZIP → دیسک محلی / تلگرام / بله |

**چرا Laravel نه؟** روی هاست اشتراکی بدون SSH، نصب/به‌روزرسانی Laravel (Composer، artisan،
سیم‌لینک storage، صف‌ها و حجم صدها مگابایتی vendor) شکننده و پرهزینه است. معماری Vanilla PHP
همه نیازها (PDO، هش رمز، سشن، آپلود، ZIP) را با امکانات داخلی PHP پوشش می‌دهد و آپدیت آن
فقط جایگزینی فایل‌هاست. مقایسه کامل گزینه‌ها در `00-architecture.md` آمده است.

## شروع سریع (cPanel — بدون SSH)

1. در cPanel یک MySQL Database + User بسازید و هر دو را به هم متصل کنید (MySQL® Databases).
2. فایل ZIP پروژه را در **File Manager** داخل `public_html` (یا یک پوشه مثل `crm`) اکسترکت کنید.
3. مرورگر: `https://yourdomain.com/install.php` → **ویزارد نصب سه‌مرحله‌ای**: ۱) دیتابیس
   (تست اتصال همان‌جا انجام می‌شود)، ۲) نام کلینیک + حساب مدیر، ۳) پایان (نمایش توکن کرون).
4. پس از نصب، ویزارد با `install.lock` قفل می‌شود و دیگر اجرا نمی‌شود؛ **این فایل را حذف نکنید**
   (حذفش یعنی باز شدن دوبارهٔ نصاب). برای احتیاط بیشتر می‌توانید خودِ فایل `install.php`
   را از سرور تولید حذف کنید.
5. ورود: `https://yourdomain.com/login` یا مسیر ورود (بخش تنظیمات «قفل روت دامنه»).
6. در cPanel ← Cron Jobs، دو زمان‌بند نمونه در `docs/04-cpanel-deployment.md` را اضافه کنید
   (بکاپ روزانه + یادآورها هر ساعت).

> اسکریپت `scripts/package-cpanel.sh` یک ZIP تمیز از فایل‌های قابل استقرار می‌سازد (بدون docs/tests).

## توسعه محلی

```bash
php -S 127.0.0.1:8000 -t . index.php   # یا: php -S 127.0.0.1:8000
# سپس http://127.0.0.1:8000/install.php  (ویزارد وب؛ حالت SQLite، بدون نیاز به MySQL)
```

### ویزارد نصب خط فرمان (CLI — توسعه و CI)

همان موتور نصب (`App\Core\Installer`) از خط فرمان هم در دسترس است:

```bash
php install-cli.php --check     # فقط گزارش محیط (نسخه PHP، افزونه‌ها، مجوز پوشه‌ها)
php install-cli.php --demo      # نصب سریع دمو با SQLite
php install-cli.php             # نصب تعاملی (پرسش‌وپاسخ در ترمینال)

# بدون پرسش — مناسب CI:
php install-cli.php --no-interaction --driver=sqlite \
  --sqlite-path=storage/database.sqlite --clinic="کلینیک تست" \
  --admin-name="مدیر تست" --admin-mobile=09123456789 --admin-password=TestPass1234
```

تست‌ها (بدون نیاز به وب‌سرور؛ روی SQLite موقت اجرا می‌شوند):

```bash
php tests/run.php               # تست‌های سرویس‌ها
php tests/installer.php         # تست موتور نصب: مسیر موفق + مسیرهای خطا
php tests/check-installed.php   # اسموک‌چک روی نمونهٔ نصب‌شده (کانفیگ، لاک، مدیر، تنظیمات)
tests/web-wizard-check.sh       # تست سرتاسری ویزارد وب با php -S و curl
```

## CI — GitHub Actions

ورک‌فلو در [`.github/workflows/ci.yml`](.github/workflows/ci.yml) روی هر `push` و `pull_request`
اجرا می‌شود (PHP 8.1 تا 8.3). جاب‌ها: lint سینتکس همهٔ فایل‌های PHP، تست‌های سرویس و نصب‌کننده،
نصب سرتاسری با ویزارد CLI روی SQLite و روی MySQL 8 (کانتینر سرویس)، تست سرتاسری ویزارد وب،
و ساخت ZIP استقرار cPanel به‌عنوان Artifact. جزئیات: [docs/05-testing-qa.md](docs/05-testing-qa.md).

## ساختار مستندات

| فایل | محتوا |
|---|---|
| [docs/00-architecture.md](docs/00-architecture.md) | پشته فناوری و دلیل انتخاب، معماری کلان، پوشه‌ها، امنیت، استقرار cPanel |
| [docs/01-database.md](docs/01-database.md) | طراحی کامل دیتابیس (ERD، همه جداول، ایندکس‌ها، روابط) |
| [docs/02-requirements.md](docs/02-requirements.md) | نیازمندی‌های دسته‌بندی‌شده (RQ-01…) و فرضیات |
| [docs/03-roadmap-phases.md](docs/03-roadmap-phases.md) | نقشه راه فازها و وابستگی‌ها |
| [docs/phase-0-foundation.md](docs/phase-0-foundation.md) | فاز ۰: پایه، نصاب، روتر، تنظیمات |
| [docs/phase-1-auth-users.md](docs/phase-1-auth-users.md) | فاز ۱: احراز هویت و نقش‌ها |
| [docs/phase-2-customers-animals.md](docs/phase-2-customers-animals.md) | فاز ۲: مشتری، حیوان (مودال)، وضعیت ویزیت، سقف ۳ حیوان |
| [docs/phase-3-appointments-visits.md](docs/phase-3-appointments-visits.md) | فاز ۳: نوبت‌دهی شمسی/میلادی، بافر، ویزیت پزشک |
| [docs/phase-4-settings-whitelabel.md](docs/phase-4-settings-whitelabel.md) | فاز ۴: تنظیمات مدیر و وایت‌لیبل |
| [docs/phase-5-notifications-backup-cron.md](docs/phase-5-notifications-backup-cron.md) | فاز ۵: کرون، بکاپ، تلگرام/بله، یادآور |
| [docs/phase-6-hardening-release.md](docs/phase-6-hardening-release.md) | فاز ۶: سخت‌سازی امنیتی، قفل روت دامنه، انتشار |
| [docs/04-cpanel-deployment.md](docs/04-cpanel-deployment.md) | راهنمای نصب روی cPanel بدون SSH (گام‌به‌گام) |
| [docs/05-testing-qa.md](docs/05-testing-qa.md) | چرخه TDD و بازبینی (Verification Loop) + چک‌لیست QA |

## قابلیت‌های کلیدی پیاده‌سازی‌شده

- **افزودن حیوان توسط مشتری:** مودال فرم کامل (نام، گونه، نژاد، جنسیت، تاریخ تولد شمسی، وزن،
  رنگ، میکروچیپ، عقیم‌سازی، **حساسیت‌ها و آلرژی‌ها**، بیماری زمینه‌ای، داروهای جاری، یادداشت، **آپلود عکس**) — فاز ۲.
- **وضعیت ویزیت:** حیوان ثبت‌شده توسط مشتری که هنوز هیچ پزشکی آن را ویزیت (ویزیت تکمیل‌شده) نکرده
  باشد برچسب **«ویزیت‌نشده»** می‌گیرد و در UI با حاشیه خط‌چین کهربایی، پس‌زمینه متمایز و لیست جداگانه
  فیلتر نمایش داده می‌شود؛ با ثبت اولین ویزیت تکمیل‌شده توسط پزشک، خودکار «ویزیت‌شده» می‌شود.
- **سقف حیوان ویزیت‌نشده:** از بخش تنظیمات (پیش‌فرض ۳؛ ۰ = نامحدود). کنترل در سرور با تراکنش و
  قفل ردیفی انجام می‌شود، نه فقط در رابط کاربری.
- **تقویم شمسی/میلادی، بافر بین نوبت‌ها، وایت‌لیبل، بکاپ تلگرام/بله، قفل روت دامنه:** به ترتیب فازهای ۳ تا ۶.

## وضعیت اجرا

فازهای ۰ تا ۲ به‌همراه هسته فازهای ۳ تا ۵ (نوبت/ویزیت، تنظیمات/وایت‌لیبل، بکاپ/کرون/یادآور)
پیاده‌سازی و با تست‌های خودکار (`php tests/run.php`) راستی‌آزمایی شده‌اند. جزئیات هر تسک اتمیک،
معیار پذیرش و تست‌ها در فایل فاز مربوطه ثبت است.
