# ۰۶ — CI/CD (GitHub Actions)

پوشش خودکار کیفیت و انتشار پروژه. همه‌چیز در `.github/workflows/` است و **هیچ وابستگی خارجی
(Composer / CDN / سرویس ثالث)** لازم ندارد؛ روی رانر فقط PHP + curl اجرا می‌شود.

## نمای کلی

| فایل | تریگر | چه می‌کند |
|---|---|---|
| `.github/workflows/ci.yml` | `push` همه شاخه‌ها (به‌جز تگ‌ها)، `pull_request`، `workflow_dispatch`، `workflow_call` | lint + تست‌ها روی ۵ نسخه PHP + smoke نصاب + ساخت ZIP |
| `.github/workflows/release.yml` | تگ‌های `v*` و اجرای دستی | اجرای کامل CI (از طریق `workflow_call`) + ساخت ZIP + انتشار در GitHub Release |
| `.github/dependabot.yml` | هفتگی | آپدیت خودکار نسخه اکشن‌های GitHub Actions |

## ci.yml

### ۱) lint
- `php -l` روی همه فایل‌های PHP (`git ls-files '*.php'`) — خطای سینتکس هر فایل CI را قرمز می‌کند.
- `bash -n` روی `scripts/*.sh`.
- پارس YAML ورکفلوها (اگر PyYAML روی رانر باشد؛ در غیر این صورت رد می‌شود).

### ۲) tests
ماتریس PHP: `8.1`، `8.2`، `8.3`، `8.4`، `8.5` (fail-fast خاموش تا همه نسخه‌ها گزارش شوند).

| تست | فایل | پوشش |
|---|---|---|
| هسته | `php tests/run.php` | Jalali، سقف حیوان ویزیت‌نشده، بافر نوبت، آپلود، بکاپ، یادآور (۳۴ تست) |
| نصاب | `php tests/installer.php` | نصب کامل روی SQLite موقت، قفل، اعتبارسنجی، `--force` (۸۳ تست) |

هر دو تست **بدون MySQL و بدون وب‌سرور** اجرا می‌شوند؛ فقط `pdo_sqlite` لازم است.

### ۳) installer-e2e
`bash scripts/smoke-web-install.sh` — شبیه‌سازی نصب واقعی روی یک کپی تمیز از پروژه:

1. سرور داخلی PHP (`php -S`) بالا می‌آید و ویزارد `install.php` با `curl` اجرا می‌شود:
   `env → database (آزمایش اتصال + ادامه) → clinic → review → نصب → done`.
2. بررسی می‌شود که نصاب قفل شد (`install.lock`)، `app/config.local.php` و SQLite ساخته شد.
3. بررسی می‌شود که صفحه `/login` با نام کلینیک نصب‌شده بالا می‌آید و `/` به `/login` ریدایرکت می‌شود.
4. نصاب CLI (`scripts/install-cli.php`) روی کپی دوم اجرا می‌شود؛ اجرای دوم بدون `--force` باید رد شود.

### ۴) package
- `scripts/package-cpanel.sh vet-crm-cpanel.zip` → ZIP تمیز cPanel (بدون `docs/tests/scripts/.github`).
- بررسی وجود فایل‌های لازم (`index.php`، `install.php`، `app/Core/Installer.php`، اسکیماها، `cron/cli.php` …)
  و نبود فایل‌های حساس/توسعه (`app/config.local.php`، `install.lock`، `.github`، `tests`، `docs`، `scripts`).
- آپلود ZIP به‌عنوان artifact با نام `cpanel-package` (۱۴ روزه).
- این job وقتی CI از داخل ریلیز صدا زده می‌شود اجرا نمی‌شود (`if: github.event_name != 'workflow_call'`) تا artifact تکراری نسازد.

## release.yml

- job `ci`: با `uses: ./.github/workflows/ci.yml` کل CI (lint + تست‌ها + smoke + ZIP) قبل از انتشار اجرا می‌شود.
- job `release`: ساخت ZIP، آپلود artifact `release-package` و در صورت تگ بودن:
  - اگر ریلیز وجود ندارد: `gh release create "$TAG" vet-crm-cpanel.zip --generate-notes`
  - اگر ریلیز وجود دارد: `gh release upload "$TAG" vet-crm-cpanel.zip --clobber`
- اجرای دستی (`workflow_dispatch`) فقط artifact می‌سازد و ریلیز نمی‌سازد (چون تگی در کار نیست).

## اجرای محلی (همان کارهای CI)

```bash
php -l install.php
bash -n scripts/smoke-web-install.sh
php tests/run.php
php tests/installer.php
bash scripts/smoke-web-install.sh
scripts/package-cpanel.sh /tmp/vet-crm-cpanel.zip
```

نکته: `scripts/smoke-web-install.sh` به `php` (CLI + سرور داخلی)، `curl` و `tar` نیاز دارد؛
اگر `php` در PATH نیست: `PHP_BIN=/usr/local/bin/php scripts/smoke-web-install.sh`
(پورت را هم می‌توان با `PORT=8123` انتخاب کرد).

## امنیت و مجوزها

- همه ورکفلوها `permissions: contents: read` دارند؛ فقط job ریلیز مجوز `contents: write` می‌گیرد.
- از `GITHUB_TOKEN` داخلی استفاده می‌شود؛ **هیچ secret دستی لازم نیست**.
- artifactها ۱۴ روزه نگه داشته می‌شوند (release: ۳۰ روز).
- `dependabot` هفتگی اکشن‌ها را به‌روز می‌کند (PR خودکار).
- `concurrency` با `cancel-in-progress: true` اجراهای تکراری همان شاخه را لغو می‌کند.

## افزودن تست جدید

1. تست را در `tests/` بنویسید (CLI، خروجی `PASS/FAIL`، کد خروج غیرصفر در صورت شکست).
2. در `ci.yml` → job `tests` اضافه کنید (`run: php tests/<file>.php`).
3. اگر تست به `pdo_sqlite` نیاز دارد، اکستنشن در همان job نصب شده است؛ برای MySQL در CI باید سرویس
   (service container) اضافه شود — فعلاً تست‌ها بدون MySQL اجرا می‌شوند.
4. برای تست وب (نصاب، روت‌ها) از الگوی `scripts/smoke-web-install.sh` استفاده کنید.