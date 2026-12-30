# ۰۶ — CI و نصب آسان

## نصب آسان محلی (ویزارد وب)

برای توسعه محلی به PHP 8.1+ و افزونه‌های `pdo` و `pdo_sqlite` نیاز است. روی Debian/Ubuntu:

```bash
sudo apt-get install php-cli php-sqlite3 php-mbstring curl
bash scripts/install-local.sh
```

سپس مرورگر را روی نشانی نمایش‌داده‌شده باز کنید (پیش‌فرض:
`http://127.0.0.1:8000/install.php`). در ویزارد:

1. **SQLite — توسعه/دموی محلی** را انتخاب کنید؛ نیازی به MySQL نیست.
2. نام کلینیک، نام مدیر، موبایل و رمز مدیر را وارد کنید.
3. دکمه «نصب سامانه» را بزنید. جداول SQLite، حساب مدیر، تنظیمات و فایل کانفیگ ساخته می‌شوند.
4. پس از نصب، نصاب با `install.lock` قفل می‌شود و صفحه ورود در دسترس است.

`HOST` و `PORT` برای تغییر نشانی/پورت قابل تنظیم‌اند، مثلاً:

```bash
HOST=127.0.0.1 PORT=8080 bash scripts/install-local.sh
```

این لانچر فقط برای توسعه است و در بسته cPanel قرار نمی‌گیرد. برای تولید، همان ویزارد تحت وب
و راهنمای [نصب cPanel](04-cpanel-deployment.md) استفاده می‌شود.

## اجرای همه بررسی‌ها به‌صورت محلی

```bash
bash scripts/ci.sh
# یا خروجی ZIP را مشخص کنید:
bash scripts/ci.sh /tmp/vet-crm-cpanel.zip
```

این اسکریپت به‌ترتیب موارد زیر را بررسی می‌کند و در صورت خطا با کد خروج nonzero متوقف می‌شود:

- سنتکس تمام فایل‌های PHP (`php -l`)
- تست‌های خودکار `php tests/run.php` روی SQLite موقت
- نصب واقعی ویزارد در یک کپی موقت، ساخته‌شدن دیتابیس/مدیر/لاک، قفل‌شدن نصاب،
  بارگذاری صفحه ورود و حفاظت از فایل‌های حساس
- ساخت بسته انتشار cPanel و بررسی غیرempty بودن آن

تست نصاب هرگز در پوشه پروژه کانفیگ، لاک یا دیتابیس واقعی نمی‌سازد.

## GitHub Actions

فایل [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) در هر push و pull request،
و همچنین اجرای دستی (`workflow_dispatch`) فعال می‌شود. ماتریس CI روی PHP 8.1، 8.2 و 8.3
اجرا می‌شود. composite action محلی [`.github/actions/php-ci/action.yml`](../.github/actions/php-ci/action.yml)
ران‌تایم را با GitHub Action محبوب جامعه `shivammathur/setup-php` نصب و سپس همه بررسی‌ها را اجرا می‌کند.

پس از موفقیت تمام نسخه‌ها، روی PHP 8.2 یک artifact به نام
`vet-crm-cpanel-php-8.2` در همان run در دسترس است. این ZIP شامل فایل‌های لازم برای استقرار
cPanel است و docs/tests/scripts و اطلاعات کانفیگ محلی در آن نیست.

## عیب‌یابی

| مشکل | راه‌حل |
|---|---|
| `php: command not found` | PHP CLI را نصب کنید و دوباره امتحان کنید. |
| `pdo_sqlite` missing | بسته `php-sqlite3` (یا معادل آن در توزیع شما) را نصب کنید. |
| پورت ۸۰۰۰ مشغول است | `PORT=8080 bash scripts/install-local.sh` را اجرا کنید. |
| نصاب قبلاً قفل شده است | برای نصب مجدد عمدی، ابتدا کانفیگ/دیتابیس محلی را پشتیبان و سپس لاک را حذف کنید؛ نصب تولید را با حذف لاک بدون پشتیبان انجام ندهید. |
