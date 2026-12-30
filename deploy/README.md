# پوشه استقرار (Deploy)

قالب‌های آماده نصب روی هاست اشتراکی cPanel بدون SSH. راهنمای کامل: `docs/04-deployment-cpanel.md`

| فایل | کجا قرار می‌گیرد |
|---|---|
| `htaccess/public-root-lock.htaccess` | `~/public_html/.htaccess` — قفل روت دامنه و ریدایرکت به ساب‌دامین (R-25b) |
| `htaccess/public.htaccess` | `~/vet-crm/public/.htaccess` — روتینگ و هدر امنیتی |
| `htaccess/deny-sensitive.htaccess` | داخل پوشه‌های `storage/`، `vendor/`، `bootstrap/` (دفاع لایه دوم) |
| `htaccess/subfolder-fallback.htaccess` | فقط الگوی جایگزین زیرپوشه — `~/public_html/.htaccess` |
| `cron-jobs.txt` | دستورات آماده برای تب Cron Jobs سی‌پنل (جایگزینی دامنه و توکن) |

## نصب در ۸ گام (خلاصه)

1. ساخت دیتابیس در cPanel
2. ساخت ساب‌دامین با Document Root روی `~/vet-crm/public`
3. آپلود و Extract زیپ انتشار در `~/vet-crm`
4. کپی `public-root-lock.htaccess` در `~/public_html/.htaccess` (با دامنه واقعی)
5. اجرای ویزارد `https://clinic.example.com/install` در مرورگر
6. اطمینان از قفل نصب و تست 403 مسیرهای حساس
7. ثبت Cron Jobها از `cron-jobs.txt`
8. ورود مدیر، تنظیم برند کلینیک و تست بکاپ آزمایشی ارسال به تلگرام/بله
