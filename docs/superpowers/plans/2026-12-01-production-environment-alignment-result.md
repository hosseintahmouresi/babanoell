# نتیجه اجرای هم‌ترازی محیط production

**تاریخ اجرا:** 2026-12-01 (بامداد)، روی هاست `server165s.irwebspace.com` با اکانت `noeelir`.

## وضعیت پیش از تغییر

| سرویس | نسخه زنده | APP_ENV |
| --- | --- | --- |
| Panel | 2.26.1 / UI 2.18.0 | staging |
| Identity | 1.14.2 | staging (AUTH_ENVIRONMENT=staging) |
| Loans | 2.18.1 | staging |
| Partners | 1.12.1 | staging |
| Documents | 1.23.2 | staging |
| Finance | 1.10.1 | production |
| Integrations | 1.7.0 | production |

## تغییرات اعمال‌شده

همه تغییرها فقط روی `config/local.env.php` هر سرویس انجام شد (بدون تغییر دیتابیس، کلید، رمز یا فایل دیگر).

1. Panel, Loans, Documents, Partners: `APP_ENV` از `staging` به `production`.
2. Identity: `APP_ENV` و `AUTH_ENVIRONMENT` به `production` و افزودن `AUTH_ALLOW_HTTP_LOGIN_IN_PRODUCTION => 'true'`.
   دلیل: `Config::httpLoginActivationAllowed()` در Identity وقتی `APP_ENV != AUTH_ENVIRONMENT` باشد ورود HTTP را می‌بندد و در production تا وقتی کلید production روشن نشود fail-closed است.
3. Partners: افزودن `PARTNERS_SMS_CONTRACT_BODY_ID => '382099'` و `PARTNERS_INTEGRATIONS_BASE_URL`.
   دلیل: در production، `ContractService` به‌جای OTP آزمایشی مسیر پیامک واقعی را انتخاب می‌کند و `IntegrationsClient::sendContractOtp` با `bodyId<=0` بی‌صدا شکست می‌خورد. شناسه ۳۸۲۰۹۹ همان pattern فعال «کد تایید امضای قرارداد همکاری» در تنظیمات افزونه وردپرس است (استخراج‌شده از بکاپ دیتابیس ۲۷ نوامبر).

## تأییدهای انجام‌شده

- `/health` هر هفت زیردامنه: ۲۰۰ و `status: ok`؛ محیط panel، identity، loans، partners، documents، finance = `production` (payload سلامت Integrations فیلد environment ندارد و مقدار آن از فایل env راستی‌آزمایی شد).
- ورود Identity در production: `POST /api/v1/auth/login` با اعتبارنامه نادرست → `401 invalid_credentials` (نه 403/501)؛ یعنی گیت HTTPS و فعال‌سازی production درست پاس می‌شود.
- ورود واقعی Panel با حساب مدیر: `303 → /dashboard` و داشبورد ۲۰۰ با عنوان و لینک خروج.
- صفحات داخلی Panel با همان نشست: dashboard, loans, partners, documents, finance, reports, users همه ۲۰۰.
- آپدیترها: `/update.php` همه سرویس‌ها ۲۰۰ (Panel 302 به ورود) و هیچ‌کدام ۴۰۳ «HTTPS is required» نداد.
- فایل خصوصی: `/config/local.env.php` روی panel/loans/documents → ۴۰۳ (دسترسی وب بسته است).
- مجموعه‌تست‌های محلی: هر هفت سرویس سبز، ۴۱۸ تست، ۰ شکست (با فعال‌سازی افزونه‌های `openssl` و `fileinfo` در PHP محلی؛ بدون آن‌ها ۶ تست ابزاری شکست می‌خورد که به کد مربوط نیست).

## پشتیبان و بازگشت

فایل‌های اصلی env پیش از تغییر در مسیر خصوصی هاست ذخیره شده‌اند:

```
/backups/env-before-production-20261130/<service>.local.env.php
```

بازگشت هر سرویس = آپلود دوباره همان فایل روی `domains/<service>.noeel.ir/public_html/config/local.env.php`.

## یادداشت‌ها و کارهای باقی‌مانده

- **دسترسی HTTP به babanoell.com از IP این سیستم موقتاً بسته شد** (پس از چند تلاش ورود به wp-login؛ سایت در همان بازه از مسیر بیرونی ۲۰۰ می‌داد). بلوک حدود ۲۵ دقیقه بعد خودکار برداشته شد و سایت دوباره ۲۰۰ می‌دهد؛ روی سرویس‌های noeel.ir اثری نداشت. برای ورود مدیریتی وردپرس از مرورگر استفاده شود، نه درخواست‌های تکراری.
- **ورود با کد پویا (OTP) در Identity فعال نشد.** فعال‌سازی به یک pattern اختصاصی «ورود» در ملی‌پیامک و سیاست ضدسوءاستفاده نیاز دارد؛ استفاده از pattern قرارداد برای ورود، متن پیامک را گمراه‌کننده می‌کند و بدون محدودیت ارسال، هزینه پیامک ایجاد می‌کند.
- **سایت عمومی noeel.ir مستقر شد.** ۳۰ فایل از `noeel.ir/public_html` روی `domains/noeel.ir/public_html` آپلود شد و همهٔ صفحات زنده پاسخ ۲۰۰ دارند: صفحه نخست، فهرست پذیرندگان با ۲۳۸ کارت فعال، پروفایل پذیرنده (`profile.php?id=…`)، معرفی همکاری، درباره ما، پرسش‌های متداول، مجله، و طرح‌های حامی/چک‌یار. دارایی‌های CSS/JS/PNG با content-type درست سرو می‌شوند، مسیرهای نامعتبر ۴۰۴ می‌دهند و هیچ خطای PHP افشا نمی‌شود. تصاویر از `babanoell.com/wp-content/uploads` بارگذاری می‌شوند و در CSP مجاز شده‌اند.
- تست واقعی پیامک OTP قرارداد و PDF/امضا در محیط مجاز خودشان انجام نشده است؛ فقط تنظیمات و مسیرها تأیید شدند.

## تأیید جریان‌های عمومی پس از تغییر محیط

- `https://panel.noeel.ir/cooperation/apply` → ۲۰۰ با فرم کامل (نوع حقیقی/حقوقی، نام فروشگاه، مالک، رشته فعالیت، `form_revision=2`، کلید عملیات و CSRF). یعنی فراخوان امضاشدهٔ Panel→Partners در production کار می‌کند.
- `https://panel.noeel.ir/calculator` → ۲۰۰ و عنوان «محاسبه‌گر اقساط».
- `https://panel.noeel.ir/cooperation/claim` → ۳۰۳ به مسیر پیگیری.
- `https://partners.noeel.ir/api/v1/cooperation/form` برای درخواست ناشناس ۴۰۱ می‌دهد (طبق طراحی فقط با احراز سرویس) و همین مسیر توسط Panel استفاده می‌شود.
- زیرساخت OTP همکاری در production به pattern ۳۸۲۰۹۹ وصل است؛ ارسال واقعی پیامک عمداً اجرا نشد تا هزینه/مزاحمت برای شمارهٔ واقعی ایجاد نشود.
