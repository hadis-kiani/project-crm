# فاز ۵ — کرون، بکاپ (تلگرام/بله) و یادآورها

**Objective فاز:** وظایف زمان‌بندی‌شده روی cPanel بدون SSH: بکاپ روزانه با ارسال به تلگرام/بله و
یادآور نوبت/ویزیت بعدی/واکسن؛ با لاگ کامل و امکان اجرای دستی از پنل.

| تسک | Objective | پیاده‌سازی | تست / معیار پذیرش |
|---|---|---|---|
| P5-T01 بکاپ PHP خالص | دامپ همه جداول (INSERT چندردیفی) + فشرده‌سازی، بدون mysqldump | `BackupService::dump()` جریانی | دامپ روی DB آزمایشی قابل بازیابی؛ حجم و هش منطقی |
| P5-T02 ارسال تلگرام/بله | `sendDocument` با Bot API (curl؛ fallback استریم SSL)؛ خطا ⇒ لاگ failed بدون توقف بکاپ محلی | `HttpClient` + `BackupService::sendToTelegram/Bale` | با توکن فیک: خطا لاگ شود، بکاپ محلی سالم بماند (تست با mock HTTP) |
| P5-T03 کرون دو مسیره | CLI: `php cron/cli.php backup\|reminders`؛ وب: `cron.php?token=…&task=…` | `cron/cli.php`, `cron.php` | توکن اشتباه رد؛ CLI بدون وب‌سرور کار کند؛ اجرای هم‌زمان قفل فایلی |
| P5-T04 یادآورها | تولید از نوبت فردا / `next_visit_date` / واکسن موعد، حذف تکراری، ارسال به کانال تنظیم‌شده وگرنه صف داخلی | `ReminderService` | نمونه‌سازی داده موعددار ⇒ دقیقاً رکوردهای درست؛ اجرای دوباره تکراری نسازد |
| P5-T05 (اختیاری آینده) | درگاه پیامک و کانال‌های بیشتر | رابط `NotificationChannel` | خارج از اسکوپ انتشار اول؛ فقط درگاه تعریف شده |
| P5-T06 چرخش بکاپ محلی | نگه‌داری N نسخه اخیر (`backup_keep_local_count`) | `BackupService::prune()` | قدیمی‌تر از N حذف، جدیدها بمانند |
| P5-T07 بازبینی وضعیت ویزیت | کرون `recheck-visits`: همگام‌سازی `has_completed_visit` با منبع حقیقت visits | `VisitService::recheckAll()` | دست‌کاری داده ⇒ کرون اصلاح می‌کند |

**دستورهای Cron پنل (نمونه در 04-cpanel-deployment):** بکاپ روزانه ۰۲:۳۰ و یادآور هر ساعت.
اندپوینت تلگرام: `https://api.telegram.org/bot<TOKEN>/sendDocument`؛ بله:
`https://tapi.bale.ai/bot<TOKEN>/sendDocument` (پارامترها: `chat_id`, `document`, `caption`).
