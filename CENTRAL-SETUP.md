# Farovation WP Doctor — CENTRAL SETUP (نصب و تست مرکز کنترل)

راهنمای نصب و تست افزونه سایت و داشبورد مرکزی روی سرور.

> معماری فعلی: سایت مرکزی (`doctor.example.com`) و سایت‌های کلاینت‌ها روی **همان سرور** هستند.
> برای آینده: قرارداد گزارش JSON + HMAC و نقاط REST آماده است تا یک سرویس کنترل مرکزی‌تر
> نیز بتواند همین داده‌ها را مصرف کند.

## ۱. فایل‌ها

| فایل | نصب روی |
|---|---|
| `farovation-wp-doctor.zip` | **هر سایت کلاینت** (وردپرس هر دامنه) |
| `farovation-wp-doctor-central.zip` | **نصب مرکزی** (مثلاً `doctor.example.com`) |

هر دو روی Release موجودند: https://github.com/farbs-softwares/farovation-wp-doctor/releases

## ۲. نصب افزونه مرکزی (یک‌بار)

یک وردپرس **جدا** روی همان سرور بسازید (دیتابیس و کاربر دیتابیس جدا، بدون ووکامرس، قالب سبک مثل Twenty Twenty-Four):

1. **افزونه‌ها → افزودن → بارگذاری** → `farovation-wp-doctor-central.zip` → نصب → فعال‌سازی.
2. در منوی ادمین: **WP Doctor → Sites**.
3. سایت را اضافه کنید:
   - **Site id**: مثلاً `wp-farboyar`
   - **Site URL**: `https://wp.farboyar.ir`
   - **Label**: نام مشتری
   - **API key**: خالی بگذارید تا خودش بسازد → **Save site**
4. API key تولیدشده را کپی کنید (در جدول Sites نمایش داده می‌شود).

## ۳. نصب افزونه سایت (روی هر سایت کلاینت)

1. **افزونه‌ها → افزودن → بارگذاری** → `farovation-wp-doctor.zip` → نصب → فعال‌سازی.
2. **WP Doctor → Settings**:
   - **Hosting tier** → `VPS / dedicated (shell or root available)`
   - **Hosting control panel** → `DirectAdmin`
3. در بخش **Central reporting**:
   - تیک **Enable: Send signed reports to a central install**
   - **Central URL**: `https://doctor.example.com`  (دامنه عمومی مرکز، نه localhost)
   - **Site id**: همان `wp-farboyar` که در مرکز ساخته‌اید
   - **Shared site key**: همان API key مرکز
   - تیک **Allow remote actions**
   - **Save settings**

## ۴. تست و تأیید

### الف) گزارش سایت به مرکز

```bash
# روی سرور، از ریشه وردپرس سایت کلاینت:
wp eval 'do_action("fwd_hourly_scan");'
```

بعد در مرکز: **WP Doctor → Sites** → سایت باید `last_seen_at` داشته باشد و در Overview با Health Score دیده شود.

### ب) اقدام از راه‌دور (اسکن از مرکز)

در مرکز: **WP Doctor → Site detail** → دکمه **Run scan now** → پیام موفقیت + به‌روزرسانی جدول.

- اگر پیام `FAILED: Signature` دیدید، سایت کلاینت باید نسخه **1.0.3** به بالا باشد (امضای مسیر درست‌شده).
- اگر `403` گرفتید: تیک **Allow remote actions** در سایت کلاینت زده نشده است.

### ج) بررسی سلامت کلی روی سایت

- **WP Doctor → Diagnostics** — راهنمای Remedy و دکمه‌های Apply
- **WP Doctor → Status** — امتیاز سلامت و جزئیات

### د) تست Rollback

یک Fix کم‌خطر اعمال کنید → **WP Doctor → Fixes** → دکمه **Rollback**.

## ۵. رفع اشکالات رایج

| علامت | علت / راه‌حل |
|---|---|
| مرکز گزارش نمی‌گیرد | Site id یا API key در دو طرف یکی نیست؛ Central URL را باز کنید و `/wp-json/fwd-central/v1/reports` را در مرورگر تست کنید (باید ۴۰۰ بدهد نه ۴۰۴) |
| Remote → 401 Signature | نسخه سایت کلاینت را به 1.0.3+ برسانید (مسیر canonical بدون `/wp-json`) |
| Remote → 403 | تیک **Allow remote actions** در سایت کلاینت زده نشده |
| گزارش ارسال نمی‌شود | **WP-Cron** باید فعال باشد؛ در Site Health → Scheduled Events ببینید `fwd_hourly_scan` هست یا با `wp eval` دستی اجرا کنید |

## ۶. امنیت

- نصب مرکزی را از IP خودتان محدود کنید و در صورت امکان ناحیه ادمین را با Basic Auth یا IP allowlist در DirectAdmin محافظت کنید (طبق `SECURITY.md`).
- API key هر سایت فقط در تنظیمات همان سایت و جدول مرکز است؛ هرگز در ایمیل/لاگ نمایش داده نمی‌شود.
- همه گزارش‌ها و فرمان‌های از راه‌دور با HMAC-SHA256 + timestamp + nonce (ضد Replay) امضا می‌شوند.

## ۷. مسیر آینده (لایه کنترل مرکزی‌تر)

قرارداد فعلی از قبل آماده است:

- هر سایت یک JSON امضاشده به `/wp-json/fwd-central/v1/reports` می‌فرستد (شامل `site_id`, `health_score`, `open_events`, `recent_events`, ...).
- یک سرویس بیرونی می‌تواند یا همین گزارش‌ها را مستقیم با همان `Verifier` دریافت کند، یا از API خواندنی مرکز (`GET /wp-json/fwd-central/v1/sites`) بخواند (فاز بعد).
- در سایت‌ها نقاط `/wp-json/fwd/v1/remote/{status|scan|fix/ID|rollback/ID}` با HMAC آماده‌اند و با `Allow remote actions` کنترل می‌شوند.