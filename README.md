# سامانه CRM کلینیک دامپزشکی

مستندات معماری، طراحی دیتابیس، استقرار و نقشه راه اجرایی این پروژه در پوشه [`docs/`](docs/00-architecture.md) نگهداری می‌شود.

> **وضعیت فعلی:** فاز مستندسازی و طراحی (گام نخست). کد.application هنوز پیاده‌سازی نشده است؛ هر تسک اتمیک پیش از کدنویسی دارای «هدف» و «سناریوهای تست / معیارهای پذیرش» است.

## شروع سریع برای ایجنت‌ها

1. [`docs/00-architecture.md`](docs/00-architecture.md) — پشته فناوری، معماری لایه‌ای، ساختار پوشه‌ها، قوانین چرخه کیفیت.
2. [`docs/01-database.md`](docs/01-database.md) — ERD، اسکیمای کامل جداول، ایندکس‌ها و منطق اتمیک وضعیت ویزیت / سقف / بافر.
3. [`docs/02-deployment-cpanel.md`](docs/02-deployment-cpanel.md) — استقرار روی cPanel بدون SSH، `.htaccess`، نصاب وب، Cron، بکاپ.
4. [`docs/03-security.md`](docs/03-security.md) — مدل تهدید، RBAC، قفل روت دامنه، وایت‌لیبل، امنیت آپلود.
5. [`docs/91-qa-loop.md`](docs/91-qa-loop.md) — قانون اجباری Objective → Test Cases → Implementation → Review.
6. [`docs/90-traceability.md`](docs/90-traceability.md) — ماتریس ردیابی نیازمندی‌ها به تسک‌ها و تست‌ها.
7. فازها: [`phase-0`](docs/phase-0.md) · [`phase-1`](docs/phase-1.md) · [`phase-2`](docs/phase-2.md) · [`phase-3`](docs/phase-3.md) · [`phase-4`](docs/phase-4.md) · [`phase-5`](docs/phase-5.md) · [`phase-6`](docs/phase-6.md) · [`phase-7`](docs/phase-7.md)

## خلاصه تصمیمات کلیدی

| موضوع | تصمیم |
| --- | --- |
| پشته | PHP 8.1+ / Laravel 10 LTS، MySQL 8.0 یا MariaDB 10.6+، Blade + Alpine.js + Tailwind (Assets کامپایل‌شده در مخزن) |
| میزبانی | cPanel اشتراکی، **بدون SSH/Terminal**، بدون فرآیند دائمی، بدون Redis الزامی، بدون symlink الزامی |
| استقرار | آپلود Zip از File Manager → `/install` در مرورگر → `install.lock`، Cron Job پنل برای یادآور/بکاپ |
| وضعیت حیوان | `visit_status = unvisited` تا نخستین ویزیت؛ تمایز بصری کامل در UI؛ شمارش اتمیک و قابل بازبینی |
| سقف ویزیت‌نشده | `clients.max_unvisited_animals` ← `settings.default_max_unvisited_animals` ← پیش‌فرض ۳ |
| تقویم | ذخیره میلادی/UTC در دیتابیس، نمایش و ورودی دوگانه شمسی و میلادی |
| بافر نوبت | محاسبه `buffer_before/after` در سطح سراسری، پزشک و خدمت + قفل اتمیک تداخل |
| وایت‌لیبل | `clinic_profiles` + متغیرهای CSS، بدون رشته برند سخت‌کدشده |
| قفل روت | `public_html/index.html` ایستا و قفل‌کننده؛ دسترسی به CRM فقط از مسیر پیکربندی‌شده + دروازه رمز |

## ساختار فایل‌های مستندات

```text
docs/
├── 00-architecture.md          معماری کلان و پشته فناوری
├── 01-database.md              ERD و طراحی کامل دیتابیس
├── 02-deployment-cpanel.md     استقرار، نصاب وب، .htaccess، Cron و بکاپ
├── 03-security.md              امنیت، RBAC، قفل روت، وایت‌لیبل
├── phase-0.md ... phase-7.md   تسک‌های اتمیک فازها (Objective + TC + Review)
├── 90-traceability.md          ماتریس نیازمندی ← تسک ← تست
└── 91-qa-loop.md               قوانین حلقه تست‌محور و قالب بازبینی
```
