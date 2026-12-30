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
3. مرورگر: `https://yourdomain.com/install.php` → **ویزارد ۵ مرحله‌ای نصب**:
   - ۱) بررسی خودکار محیط (نسخه PHP، افزونه‌ها، دسترسی نوشتن پوشه‌ها)
   - ۲) دیتابیس (MySQL برای تولید / SQLite برای دمو) با دکمه «آزمایش اتصال»
   - ۳) نام کلینیک + حساب مدیر (شماره موبایل = نام کاربری ورود)
   - ۴) بازبینی و دکمه «نصب و راه‌اندازی»
   - ۵) پایان: توکن کرون، لینک ورود و قدم‌های بعدی
4. پس از نصب، `install.php` خودکار قفل می‌شود (`install.lock`) و صفحه «نصاب غیرفعال است» نشان می‌دهد؛
   برای نصب مجدد باید `install.lock` (و `app/config.local.php`) را از File Manager حذف کنید.
5. ورود: `https://yourdomain.com/login` یا مسیر ورود (بخش تنظیمات «قفل روت دامنه»).
6. در cPanel ← Cron Jobs، دو زمان‌بند نمونه در `docs/04-cpanel-deployment.md` را اضافه کنید
   (بکاپ روزانه + یادآورها هر ساعت).

> اسکریپت `scripts/package-cpanel.sh` یک ZIP تمیز از فایل‌های قابل استقرار می‌سازد (بدون docs/tests).
> برای نصب غیرتعاملی (CI / اتوماسیون / لوکال): `php scripts/install-cli.php --help`

## CI / تست خودکار

گیت‌های کیفیت روی GitHub Actions اجرا می‌شوند (`.github/workflows/ci.yml`):

| کار | چه چیزی چک می‌شود |
|---|---|
| `lint` | `php -l` همه فایل‌های PHP، `bash -n` اسکریپت‌های شل، پارس YAML ورکفلوها |
| `tests` | `php tests/run.php` + `php tests/installer.php` روی PHP 8.1 تا 8.5 |
| `installer-e2e` | `bash scripts/smoke-web-install.sh` — ویزارد نصاب + نصاب CLI روی `php -S` |
| `package` | ساخت ZIP cPanel و بررسی محتویات (فایل‌های لازم/ممنوعه) + artifact |

`.github/workflows/release.yml` روی تگ‌های `v*` ابتدا کل CI را اجرا و سپس ZIP را در GitHub Release منتشر می‌کند.
جزئیات و اجرای محلی: [docs/06-ci-cd.md](docs/06-ci-cd.md)

```bash
php tests/run.php                    # تست‌های هسته (۳۴ تست)
php tests/installer.php              # تست‌های نصاب (۸۳ تست)
bash scripts/smoke-web-install.sh    # تست سرتاسری ویزارد نصاب + CLI
```

## توسعه محلی

```bash
php -S 127.0.0.1:8000 -t . index.php   # یا: php -S 127.0.0.1:8000
# سپس http://127.0.0.1:8000/install.php  (حالت SQLite، بدون نیاز به MySQL)
```

تست‌ها (بدون نیاز به وب‌سرور و MySQL؛ روی SQLite موقت اجرا می‌شوند):

```bash
php tests/run.php
php tests/installer.php
```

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
| [docs/06-ci-cd.md](docs/06-ci-cd.md) | CI/CD: ورک‌فلوهای GitHub Actions، ماتریس PHP، smoke نصاب و انتشار |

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
پیاده‌سازی و با تست‌های خودکار (`php tests/run.php` و `php tests/installer.php`) راستی‌آزمایی شده‌اند.
نصب تحت وب به‌صورت ویزارد ۵ مرحله‌ای بازطراحی شده (`install.php` + منطق مشترک `app/Core/Installer.php` +
نصاب غیرتعاملی `scripts/install-cli.php`) و با تست سرتاسری `scripts/smoke-web-install.sh` در CI پوشش داده شده است.
جزئیات هر تسک اتمیک، معیار پذیرش و تست‌ها در فایل فاز مربوطه ثبت است.
