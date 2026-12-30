# ۰۴ — نصب روی cPanel بدون SSH (گام‌به‌گام)

پیش‌نیاز از پنل: PHP 8.1+ (از MultiPHP Manager نسخه 8.2 را برای دامنه انتخاب کنید)، MySQL،
افزونه‌های `pdo_mysql, mbstring, gd, zip, curl, fileinfo` (اغلب روی اشتراکی فعال‌اند؛ نصاب چک می‌کند).

## نصب در ۱۰ دقیقه
1. **ساخت دیتابیس:** cPanel ← MySQL® Databases ← Create Database (مثلاً `user_vet`) + ساخت User و
   `Add user to database` با همه دسترسی‌ها. نام کاربری/رمز را نگه دارید.
2. **آپلود فایل‌ها:** Files ← File Manager ← پوشه `public_html` (یا زیرپوشه مثل `crm`) ← Upload فایل
   `vet-crm-cpanel.zip` (خروجی `scripts/package-cpanel.sh`) ← Extract.
   > جایگزین بدون ZIP آماده: کل محتوای پروژه را آپلود کنید؛ پوشه‌های `docs/tests/scripts` با htaccess مسدودند.
3. **نصب تحت وب:** مرورگر ← `https://YOURDOMAIN/install.php` (یا `/crm/install.php`)
   - نام هاست دیتابیس (معمولاً `localhost`)، نام DB، یوزر و پسورد DB
   - مشخصات کلینیک و حساب مدیر (موبایل به‌عنوان نام ورود)
   - دکمه «نصب» ← ساخت جداول + مدیر + کانفیگ + توکن کرون. خطاها به فارسی/روشن نمایش داده می‌شوند.
4. **ورود:** `https://YOURDOMAIN/login` (و اگر «قفل روت دامنه» فعال است: `https://YOURDOMAIN/<panel_path>`).
   اگر پروژه در زیرپوشه نصب شد، همان زیرپوشه در آدرس لحاظ می‌شود (تشخیص خودکار).
5. **قفل نهایی:** پس از نصب موفق، اگر هشدار حذف `install.lock` روی صفحه دیدید با File Manager حذفش کنید
   (نصاب دوباره از Admin ← تنظیمات قابل اجراست؛ حذف لاک فقط برای نصب مجدد لازم است و لاگ می‌شود).

## کرون‌جاب‌های پنل (Cron Jobs)
مسیر php روی هاست‌ها فرق می‌کند؛ در MultiPHP Manager مسیر باینری را ببینید (مثلاً `/usr/local/bin/php`).
اگر مسیر CLI php نامشخص بود، روش وبِ توکن‌دار همیشه کار می‌کند (`wget` روی اکثر هاست‌ها هست؛
اگر نبود از `curl -s` استفاده کنید).

```
# بکاپ روزانه ساعت ۲:۳۰ بامداد (روش CLI — ترجیحی)
30 2 * * * /usr/local/bin/php /home/USER/public_html/cron/cli.php backup

# یادآورها هر ساعت در دقیقه ۵
5 * * * * /usr/local/bin/php /home/USER/public_html/cron/cli.php reminders

# --- جایگزین وب (وقتی مسیر CLI php را نمی‌دانید) ---
30 2 * * * wget -qO- "https://YOURDOMAIN/cron.php?token=CRON_TOKEN&task=backup" >/dev/null 2>&1
5 * * * * wget -qO- "https://YOURDOMAIN/cron.php?token=CRON_TOKEN&task=reminders" >/dev/null 2>&1
```
`CRON_TOKEN` در پایان نصب نمایش داده می‌شود و در Admin ← تنظیمات ← بکاپ قابل مشاهده/تغییر است.
(در صورت نصب در زیرپوشه، `/crm/cron.php` بنویسید.)

## بکاپ و بازیابی
- بکاپ‌ها در `storage/backups/` (با htaccess مسدود) و در صورت تنظیم، کپی در تلگرام/بله:
  Admin ← تنظیمات ← بکاپ: توکن بات و Chat ID مقصد. برای تلگرام: از `@BotFather` بات بسازید،
  در چت بات یک پیام بفرستید و Chat ID را از `getUpdates` بگیرید. بله: توکن از `@BaleBot` و Chat ID مشابه.
- **بازیابی:** بکاپ را از پنل/تلگرام دانلود کنید → phpMyAdmin ← دیتابیس ← Import (فایل .sql).
  فایل ZIP بکاپ حاوی همان .sql فشرده است. قبل از ایمپورت از دیتابیس فعلی خروجی بگیرید.
- بکاپ دستی: Admin ← بکاپ‌ها ← «بکاپ فوری».

## رفع اشکال رایج
| مشکل | راه‌حل |
|---|---|
| صفحه سفید / خطای ۵۰۰ | خطای PHP را در cPanel ← Errors ببینید؛ معمولاً نسخه PHP دامنه روی 7.4 مانده؛ از MultiPHP روی 8.2 بگذارید |
| `install.php` باز نمی‌شود | .htaccess پوشه را بررسی کنید؛ فایل‌ها دقیقاً در public_html (یا یک زیرپوشه) اکسترکت شده باشند |
| آپلود عکس خطا می‌دهد | پوشه `uploads/animals` و `storage` باید قابل نوشتن باشند (Permission 755؛ در صورت نیاز 775) |
| کرون اجرا نمی‌شود | مسیر php یا توکن اشتباه است؛ با روش وب و توکن تنظیمات تست کنید؛ لاگ در Admin ← بکاپ‌ها |
| خطای اتصال دیتابیس | یوزر DB به دیتابیس متصل و privileged باشد؛ هاست دیتابیس روی اشتراکی تقریباً همیشه `localhost` است |
