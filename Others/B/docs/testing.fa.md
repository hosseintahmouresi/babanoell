# اجرای تکرارپذیر تست‌های نوئل

از ریشه پروژه روی Windows:

```powershell
powershell -NoProfile -File tools/test.ps1
powershell -NoProfile -File tools/test.ps1 -Service loans
powershell -NoProfile -File tools/test.ps1 -Lint
```

فرمان مستقیم و قابل استفاده روی سیستم‌های دارای PHP:

```sh
php tools/test.php
php tools/test.php --service=panel
php tools/test.php --lint --report=build/test-results/verification.json
```

PHP در PATH لازم است؛ در wrapper می‌توان مسیر دلخواه را با `-Php C:/php/php.exe` داد. runner افزونه‌های موجود در پوشه extension همان PHP را فقط برای فرایندهای فرزند بارگذاری می‌کند؛ php.ini یا تنظیم سراسری سیستم تغییر نمی‌کند. PHP 8.3 برای این بسته آزمایش شده است.

افزونه‌های موردنیاز: PDO، pdo_sqlite، pdo_mysql، openssl، fileinfo، mbstring، zip، curl، soap، sodium و dom. SQLite فقط برای داده ساختگی و آزمون query آمار استفاده می‌شود؛ دیتابیس محصول MySQL/MariaDB باقی می‌ماند.

## جداسازی از نصب واقعی

runner یک مسیر دارای شناسه تصادفی در پوشه موقت سیستم می‌سازد و فقط کد سرویس‌ها، تست‌ها، نمونه تنظیمات، مهاجرت‌ها و assetها را کپی می‌کند. تنظیمات محلی نصب، storage، فایل‌های خصوصی، بکاپ‌ها و dumpهای دیتابیس کپی نمی‌شوند. متغیرهای اتصال دیتابیس و ارائه‌دهنده از محیط والد به تست منتقل نمی‌شوند. تست دسترسی رکوردی نیز autoload مستقل دارد و bootstrap متصل به دیتابیس را اجرا نمی‌کند.

پاک‌سازی فقط با مسیر و نشان مالکیت همان snapshot انجام می‌شود. تست‌های tooling این رفتار را با فایل‌های ساختگی کنترل می‌کنند. هیچ فایل نصب‌شده‌ای برای اجرای تست تغییر نام داده یا جایگزین نمی‌شود.

## خروجی و شکست‌ها

هر مجموعه با کد خروج مستقل اجرا می‌شود. همه شکست‌ها گزارش می‌شوند و در پایان کد خروج runner غیرصفر است. گزارش کامل JSON پیش‌فرض در [نتیجه محلی تست](../build/test-results/latest.json) نوشته می‌شود؛ این فایل خروجی تولیدشده است و وارد بسته سرویس نمی‌شود. شمارش اسکریپت‌ها با تعداد تست/بررسی داخل آن‌ها تفاوت دارد.

موارد `[SKIP]` هم در خروجی فرمان و هم در گزارش کامل دیده می‌شوند. بررسی وجود حفاظ storage نصب‌شده، در snapshot فاقد storage ممکن است skip شود؛ ایجاد واقعی حفاظ روی مسیر موقت، جداگانه در تست PrivateStorage بررسی می‌شود. تست‌های وابسته به بسته انتشار حذف‌شده نیز ممکن است skip خود را اعلام کنند؛ skip معادل موفقیت آن بررسی نیست.

با `--lint` نحو تمام فایل‌های PHP snapshot سرویس‌ها و ابزارهای همین بسته بررسی می‌شود. اسکریپت production activation عمداً عضو اجرای خودکار نیست. اعتبارسنج‌های دستی قدیمی با نام `validate-*` نیز عضو runner اصلی نیستند؛ تغییر دادن یا اجرای آن‌ها، جایگزین آزمون migration واقعی نیست.

## حدود اطمینان

تست‌های اجرای پیش‌فرض به سرویس‌دهندگان واقعی متصل نمی‌شوند و migration محصول را روی MySQL اجرا نمی‌کنند؛ گزینه اختیاری MariaDB در بخش بعد، این قسمت را برای Loans روی دیتابیس موقت آزمایش می‌کند. درستی SQL آمار با PDO SQLite و مجوزهای ساختگی بررسی می‌شود؛ پیش از استقرار، رفتار سرور مقصد، UTC بودن timestampهای موجود، دسترسی نقش‌ها و کارکرد مرورگر باید روی staging تأیید شوند. نصب‌بودن mPDF و تولید PDF واقعی نیز آزمون عملیاتی جدا می‌خواهد.

## آزمون اختیاری دیتابیس واقعی در مرحله دوم

گزینه زیر به runner، سناریوی واقعی SQL را در MariaDB موقت اضافه می‌کند:

```powershell
php tools/test.php --mysql-bin=C:/Tools/mariadb-11.4.5-winx64/bin --lint --report=build/test-results/merchant-to-grant-verification.json
powershell -NoProfile -File tools/test.ps1 -MysqlBin C:/Tools/mariadb-11.4.5-winx64/bin
```

مسیر نمونه را با پوشه bin واقعی بسته Windows ZIP عوض کنید. runtime این بررسی، MariaDB 11.4.5 بود؛ این انتخاب برای تست موقت است و توصیه نسخه سرور عملیاتی محسوب نمی‌شود. [روش ZIP رسمی](https://mariadb.com/docs/server/server-management/install-and-upgrade-mariadb/installing-mariadb/binary-packages/installing-mariadb-windows-zip-packages) و [آرشیو و checksum رسمی همین نسخه](https://archive.mariadb.org/mariadb-11.4.5/winx64-packages/) مبنای دریافت بودند. SHA-256 ZIP استفاده‌شده:

```text
b7c11d38657f16b837e68199d73670510aadb78f42dfa5d5fdea31a7aab342e3
```

ابزار یک datadir تازه، پورت تصادفی loopback و رمز تصادفی می‌سازد و Windows service نصب نمی‌کند. با no-defaults از تنظیمات سرور نصب‌شده استفاده نمی‌شود؛ پیش از هر کار، datadir واقعی اتصال با مسیر متعلق به تست تطبیق داده می‌شود. فقط دیتابیس noel_test_loans داخل همان instance ساخته می‌شود. در پایان، همان فرایند و پوشه دارای نشان مالکیت پاک‌سازی می‌شوند.

این سناریو migrationهای واقعی Loans، ثبت و retry پرونده، scope مالک، گارد اعتبار، تغییر مراحل، شواهد قرارداد، اعطای تکراری، تغییر همزمان نسخه و rollback را بررسی می‌کند. مدارک و قراردادهای سرویس‌های مالک در این سناریو شواهد ساختگی کنترل‌شده‌اند؛ این آزمون، اتصال واقعی Documents/Partners/Identity و ارائه‌دهندگان روی staging را جایگزین نمی‌کند.

## پیش‌نمایش رابط با داده ساختگی

```powershell
php -S 127.0.0.1:18088 -t tests/fixtures tests/fixtures/merchant-preview.php
```

مسیرهای `/acceptor/requests/new` و `/preview/journey` از کلاس‌ها و assetهای واقعی پنل با transport ساختگی استفاده می‌کنند. صفحه اول عمداً خطای ارسال ساختگی می‌دهد تا حفظ ورودی و شناسه عملیات قابل بررسی باشد. این fixture جزو سرویس یا بسته انتشار نیست.

## ساخت انتشار و تمرین آپدیتر هفت‌سرویسی

```powershell
php -d extension_dir=C:/php/ext -d extension=zip tools/release.php --out=build/releases/my-new-candidate
php tools/test.php --lint --mysql-bin=C:/Tools/mariadb-11.4.5-winx64/bin --release-dir=build/releases/my-new-candidate --report=build/test-results/hosting-complete-verification.json
```

مسیر runtime و extensionها را مطابق نصب خود تغییر دهید. سازنده در مسیر خروجی موجود نمی‌نویسد؛ هر کاندید یک پوشه تازه دارد. manifest و روش اعتبارسنجی Identity و Integrations با قالب واقعی خودشان تولید می‌شوند؛ تمام هفت ZIP باید از اعتبارسنج سرویس مربوط عبور کنند. تست بسته‌سازی، تغییر فایل پس از ثبت هش و حذف تصادفی declaration وابستگی Documents را نیز بررسی می‌کند.

با هر دو گزینه `--mysql-bin` و `--release-dir`، سناریوی نصب/آپدیت اضافه می‌شود: شش دیتابیس و شش کاربر مستقل، migrationهای خود فایل‌های candidate در callback واقعی آپدیتر، حفظ تنظیمات و storage ساختگی، تطبیق هش تمام فایل‌های نصب‌شده، خطای migration و gate بازیابی. این تست DDL واقعی را از بکاپ برنمی‌گرداند؛ تأیید و بازیابی فایل‌ها را می‌آزماید.

سپس front controllerهای واقعی هفت سرویس با پیکربندی تولیدشده روی loopback اجرا می‌شوند: سلامت، ورود/نشست، احراز هویت HMAC، دسترسی دو پذیرنده، ارتباط واقعی readiness با Documents/Partners و رد اعطای ناقص. فرایندهای callback اضافی Loans و Partners از انتظار متقابل سرور تک‌ریسمانی PHP در Windows جلوگیری می‌کنند. این سرور جای وب‌سرور هاست را در آزمون rewrite، TLS یا ظرفیت نمی‌گیرد.

متغیرهای TEMP/TMP/TMPDIR فرایندهای تست زیر مسیر متعلق به runner قرار می‌گیرند. روی Windows، timeout کل درخت فرایند متعلق به همان تست را با PID معتبر متوقف می‌کند و پاک‌سازی مسیرهای دارای نشان مالکیت در والد باقی می‌ماند. رگرسیون دو‌مرحله‌ایِ timeout، زنده‌نماندن فرایند فرزند را با اتصال واقعی TCP بررسی می‌کند. ابزار MariaDB موقت این پروژه مختص بسته Windows است.

## پذیرش نقش‌ها، قرارداد و تسویه با HTTP واقعی

با `--mysql-bin`، سناریوی مستقل نقش‌ها هم اجرا می‌شود. برای پوشش واقعی آرشیوPDF، بستهٔ وابستگیِ دارای هش تأییدشده را صریحاً معرفی کنید:

```powershell
php tools/test.php --lint --mysql-bin=C:/Users/Hossein-PC/Desktop/B/build/runtime-tools/mariadb-11.4.5/mariadb-11.4.5-winx64/bin --release-dir=build/releases/role-workflow-20261101-rc4 --pdf-runtime-zip=build/pdf-runtime-20261031/noel-documents-pdf-runtime-8.3.1.zip --report=build/test-results/role-workflow-final.json
```

مسیر MariaDB را مطابق دستگاه تنظیم کنید. گزینهٔ PDF یا انتشار به `--mysql-bin` نیاز دارد. در wrapper نیز `-PdfRuntimeZip` پشتیبانی می‌شود. وابستگی PDF فقط زیر snapshot دارای نشان مالکیت استخراج می‌شود و روی نصب موجود نوشته نمی‌شود.

این اجرا117بررسی شامل9حساب،7فضای کاری نقش‌ها، مالکیت، عضویت پذیرنده، مدارک متقاضی/ضامن، دو قرارداد فیزیکی ساختگی، دوPDF واقعی، اعطا، تسویه و سیکل دارد. خطای SQL واقعی برای درج HTML و نمایهٔPDF تزریق و rollback/retry بررسی می‌شود؛ قطع و پاسخ نامعتبر سرویس مالک نیز به‌عنوان موفقیت یا نبود عضویت جا زده نمی‌شود.

بدون گزینهٔ PDF، شمار بررسی‌ها کمتر است و گزارش صریحاً نبود آزمون آرشیوPDF را مشخص می‌کند. حتی در حالت کامل، استعلام و پیامک یا انتقال وجه واقعی اجرا نمی‌شود؛ سیاست طرح ساختگیِ همان محیط، بررسی خارجی را الزامی نمی‌کند. این، غیرفعال‌کردن سیاست طرح واقعی یا تزریق نتیجهٔ verified به تولید نیست.

خروجی56اسکریپت و677بررسی نحو نسخهٔ نهایی در [گزارش آزمون](../build/test-results/role-workflow-final.json)، جزئیات سناریو در [گزارش نقش‌ها](../build/test-results/role-workflow.json)، و استقرار واقعی جداگانه در [گزارش تحویل](role-workflow-acceptance-result.fa.md) ثبت شده‌اند.

## فرم‌های همکاری و سیاست مدارک

با `--mysql-bin` سناریوی همکاری نیز به اجرای کامل اضافه می‌شود. این سناریو محیط مستقل هفت سرویس و شش دیتابیس دارد و با ورود واقعی Identity، انتشار تنظیمات، تضاد نسخه، حفظ گزینه تاریخی، نوع حقیقی/حقوقی، تکرار ارسال و جعل داده را کنترل می‌کند. مدارک از مسیر multipart سرویس Documents بارگذاری و بازبینی می‌شوند؛ نبود مدرک، بازبینی معلق و قطع سرویس نباید به تأیید همکاری منجر شوند. خطای درج ممیزی هم برای انتشار تنظیمات و ثبت درخواست با rollback و retry بررسی می‌شود.

```powershell
php tools/test.php --lint --mysql-bin=C:/Users/Hossein-PC/Desktop/B/build/runtime-tools/mariadb-11.4.5/mariadb-11.4.5-winx64/bin --release-dir=build/releases/cooperation-forms-20261103-rc2 --pdf-runtime-zip=build/pdf-runtime-20261031/noel-documents-pdf-runtime-8.3.1.zip --report=build/test-results/cooperation-forms-verified.json
```

آزمون ۳۰ فیلد و نگاشت مدارک در [قرارداد بین سرویس‌ها](../tests/cooperation-form-contract.php)، سناریوی HTTP در [آزمون همکاری](../tests/integration/cooperation-form-scenario.php) و نتیجه در [گزارش خام](../build/test-results/cooperation-forms.json) قابل بررسی‌اند. اجرای کامل از تنظیمات، فایل‌ها و دیتابیس‌های نصب‌شده استفاده نمی‌کند و هیچ پیامک، امضا یا انتقال وجه واقعی ندارد.

## نمایش نسخه آپدیترها

سناریوی نصب هفت سرویس، ۱۵ کنترل واقعی HTTP نیز برای پنج آپدیتر Identity، Loans، Documents، Partners و Finance دارد: نسخه صفحه ورود، ورود مدیر ساختگی، و توافق تمام برچسب‌های نسخه در داشبورد احرازشده با metadata نصب‌شده. این ۱۵ مورد جزئی از کل ۱۱۸ کنترل سناریوی نصب و HTTP هستند.

```powershell
php tools/test.php --lint --mysql-bin=C:/Users/Hossein-PC/Desktop/B/build/runtime-tools/mariadb-11.4.5/mariadb-11.4.5-winx64/bin --release-dir=build/releases/updater-display-20261103-rc1 --pdf-runtime-zip=build/pdf-runtime-20261031/noel-documents-pdf-runtime-8.3.1.zip --report=build/test-results/updater-display-20261104-final.json
```

[گزارش استقرار و نسخه‌ها](updater-version-verification-result.fa.md) میان آزمون محیط مستقل، بررسی واقعی هاست و وضعیت پشتیبان تفکیک می‌کند. نصب مجدد بسته‌ای که همین نسخه‌اش روی هاست تأیید شده لازم نیست.
