# گزارش بررسی فنی بابانوئل

این گزارش بر اساس نسخهٔ محلی `973a4aca` از شاخهٔ `main` تهیه شده است. وضعیت مخزن هنگام شروع گزارش تمیز بود. تست‌ها با PHP 8.3.31 و ابزارهای محلی ویندوز، به‌صورت آفلاین اجرا شدند. بررسی، سورس اختصاصی بابانوئل و نقاط اتصال سرویس‌ها و افزونه‌ها را پوشش می‌دهد. تأیید وضعیت نسخهٔ مستقر، افزونه‌های فعال وردپرس، مهاجرت‌های دیتابیس و اتصال واقعی ارائه‌دهندگان به بررسی محیط‌های مربوط نیاز دارد.

## پیشنهاد برای شروع

1. **مرجع پرونده‌های جدید را مشخص کنید.** افزونهٔ تسهیلات وردپرس و پلتفرم مستقل هر دو مسیر ثبت و پیگیری پرونده دارند. اگر Panel مقصد توسعه است و وردپرس هنوز درخواست می‌پذیرد، قبل از تغییر گردش کار، مسیر پرونده‌های جدید، پرونده‌های باز، اسناد امضاشده و تسویه‌های باز را مشخص کنید. محل ثبت، مرجع تصمیم و مسئول همگام‌سازی هر مورد را ثبت کنید. [ثبت درخواست وردپرس](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/includes/ajax/submit-loan-request.php:26>) · [مرز Loans](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Platform/ServiceBoundary.php:11>)
2. **یک خط مبنای قابل تکرار در staging بسازید.** از دیتابیس‌های مستقل و دادهٔ ساختگی، حساب آزمایشی برای متقاضی، پذیرنده، عملیات، بانک و مالی، و پاسخ آزمایشی ارائه‌دهندگان استفاده کنید. تست‌های عقب‌مانده را با قرارداد فعلی هماهنگ کنید و مقایسهٔ مسیر مدرک ضامن را روی ویندوز و لینوکس پوشش دهید. Git در این نسخه ۷ فایل تنظیمات اجرایی محلی و ۶ خروجی SQL را دنبال می‌کند. پیش از اشتراک مخزن یا ساخت محیط جدید، محتوای این اقلام را در محیط خصوصی بررسی و نسخهٔ پاک قابل‌اشتراک آماده کنید. اگر اعتبارنامهٔ فعال در تاریخچه ثبت شده، تعویض آن را با مسئول محیط هماهنگ کنید. [قرارداد بستهٔ Panel](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/release-manifest.json:8>) · [اعتبارسنجی مسیر مدرک](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/includes/document-upload-service.php:199>)
3. **اولین تحویل توسعه را یک سناریوی کامل قرار دهید.** مسیر را از ثبت درخواست و محاسبه تا آپلود و تأیید مدرک، قرارداد، اعطا و ثبت تسویه در staging اجرا کنید. در پذیرش این تحویل، مبلغ و نسخهٔ طرح باید با پرونده همخوان باشد، دسترسی هر نقش باید درست باشد، نسخهٔ امضاشده باید قابل بازیابی باشد و تکرار درخواست بعد از قطع ارتباط نباید رکورد یا اثر مالی مضاعف بسازد. [شرایط اعطا](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Domain/CaseReadiness.php:21>) · [تلاش مجدد همگام‌سازی سیکل بانک](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/src/Service/BankCycleService.php:66>)

## معماری و مالکیت

پلتفرم مستقل هفت سرویس PHP دارد. شش سرویس دیتابیس مستقل دارند و Panel رابط فارسی راست‌چین و نشست مرورگر را مدیریت می‌کند. سرویس‌ها برای خواندن و نوشتن دادهٔ تحت مالکیت سرویس دیگر از HTTP و API نسخهٔ `v1` استفاده می‌کنند. بعضی جدول‌های قدیمی شرکا و مالی در Loans برای سازگاری باقی مانده‌اند. نسخه‌های جدول، نسخهٔ سورس فعلی‌اند. بعضی READMEها شرح فازهای اولیه را دارند. [راه‌اندازی Panel](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/bootstrap.php:26>) · [مرز دادهٔ Loans](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Platform/ServiceBoundary.php:15>) · [نمونهٔ README قدیمی](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/README.md:23>)

| بخش | نسخهٔ سورس | مسئولیت |
| --- | --- | --- |
| Panel | [2.24.0](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/config/version.php:3>) | ورود، نشست مرورگر، کارتابل نقش‌ها، گزارش و مدیریت دسترسی عملیاتی |
| Identity | [1.13.3](<C:/Users/Hossein-PC/Desktop/babanoell/identity.noeel.ir/public_html/config/version.php:3>) | حساب، نشست، نقش، مجوز، سازمان، شعبه و محدودهٔ دسترسی |
| Loans | [2.16.7](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/config/version.php:3>) | طرح، محاسبهٔ اقساط، پرونده، ضامن، کارهای گردش بررسی و اعطا |
| Partners | [1.10.1](<C:/Users/Hossein-PC/Desktop/babanoell/partners.noeel.ir/public_html/config/version.php:3>) | پذیرنده، عضویت، همکاری، بازار پرونده‌ها و قرارداد |
| Documents | [1.21.1](<C:/Users/Hossein-PC/Desktop/babanoell/documents.noeel.ir/public_html/config/version.php:3>) | فایل خصوصی، نسخه‌بندی، بازبینی، لینک دسترسی و آرشیو قرارداد |
| Finance | [1.8.6](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/config/version.php:3>) | تسویهٔ بانک و پذیرنده، سیکل، رسید، پرداخت و مغایرت |
| Integrations | [1.5.0](<C:/Users/Hossein-PC/Desktop/babanoell/integrations.noeel.ir/public_html/config/version.php:3>) | ارسال پیامک، شاهکار، اعتبارسنجی و GreenPay |
| وردپرس | [افزونهٔ تسهیلات 8.4.6.90.7](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/my-loan-request-plugin.php:5>) · [WooCommerce 10.4.3](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/woocommerce/woocommerce.php:6>) | فروشگاه، صفحات Elementor، گردش تسهیلات مبتنی بر کاربران و جداول وردپرس |

## مسیرهای اصلی اجرا

- **ورود و نقش‌ها.** Panel از Identity ورود، وضعیت کاربر، تمدید و خروج را می‌گیرد و اعتبار نشست را رمزگذاری‌شده در سمت سرور نگه می‌دارد. ورود یکپارچهٔ پورتال‌ها و ورود به به‌روزرسان جداگانه پیاده شده‌اند. هر کارتابل علاوه بر نقش، مجوز رکورد را از سرویس مالک می‌گیرد. [نشست Panel](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/src/Auth/PanelSession.php:20>) · [مسیرهای Identity](<C:/Users/Hossein-PC/Desktop/babanoell/identity.noeel.ir/public_html/src/App/Routes.php:77>) · [ورود یکپارچه](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/src/Sso/UserBroker.php:37>) · [دسترسی به پرونده](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Security/RequestAccessPolicy.php:5>)
- **تسهیلات.** ثبت‌کننده می‌تواند متقاضی، پذیرنده یا اپراتور مجاز باشد. Loans صلاحیت طرح را بررسی و محاسبهٔ Market یا Leasing و زمان‌بندی اقساط را ذخیره می‌کند. قبل از اعطا، شرایط پرونده، مدارک و ضامن‌ها، نتیجهٔ معتبر هویت و اعتبار و آخرین نسخهٔ قرارداد الزامی را بررسی می‌کند. [ثبت پرونده](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Service/RequestService.php:16>) · [انتخاب محاسبه‌گر](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Calculation/CalculatorRegistry.php:10>) · [شرایط اعطا](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Domain/CaseReadiness.php:21>)
- **همکاری و قرارداد.** Partners نسخهٔ فرم را با درخواست ذخیره می‌کند و برای تأیید مدارک الزامی از Documents وضعیت می‌گیرد. پس از تأیید، پذیرنده را ایجاد و رکورد سازگاری Loans را به‌روز می‌کند. قرارداد امضاشده با کنترل هش و مجوز یک‌بارمصرف به Documents تحویل می‌شود و مسیر تولید PDF دارد. انتشار قابلیت فرم قابل تنظیم به ترتیب Documents، Partners و Panel مستند شده است. [ثبت و تأیید همکاری](<C:/Users/Hossein-PC/Desktop/babanoell/partners.noeel.ir/public_html/src/Service/PartnerService.php:28>) · [ترتیب انتشار](<C:/Users/Hossein-PC/Desktop/babanoell/partners.noeel.ir/public_html/RELEASE-1.10.0.md:5>) · [تحویل آرشیو قرارداد](<C:/Users/Hossein-PC/Desktop/babanoell/documents.noeel.ir/public_html/src/Service/ContractArtifactService.php:8>)
- **مدارک.** Documents دسترسی و الزامات را از مالک پرونده یا سیکل می‌پرسد. نوع مدرک و مجوز پیش از ذخیره کنترل می‌شوند و فایل در فضای خصوصی می‌ماند. [کنترل دسترسی موجودیت](<C:/Users/Hossein-PC/Desktop/babanoell/documents.noeel.ir/public_html/src/Service/EntityAccessService.php:13>) · [ذخیره و اعتبارسنجی مدارک](<C:/Users/Hossein-PC/Desktop/babanoell/documents.noeel.ir/public_html/src/Service/DocumentService.php:18>)
- **مالی و ارائه‌دهندگان.** Finance مبلغ و انتساب پروندهٔ اعطاشده را از Loans می‌گیرد و سیکل بانک را قبل از همگام‌سازی ثبت می‌کند. عملیات GreenPay در Finance به تأیید مستقل نیاز دارد، از Integrations عبور می‌کند و نتیجهٔ نامشخص برای رفع مغایرت نگه داشته می‌شود. ارسال مجدد خودکار برای انتقال نامشخص در این مسیر پیش‌بینی نشده است. [سیکل بانک](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/src/Service/BankCycleService.php:38>) · [ثبت و تأیید انتقال](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php:99>) · [مسیرهای ارائه‌دهندگان](<C:/Users/Hossein-PC/Desktop/babanoell/integrations.noeel.ir/public_html/src/App/Router.php:22>)
- **وردپرس.** درخواست متقاضی و پذیرنده از فرم‌های جدا ثبت می‌شود. بررسی سورس افزونهٔ تسهیلات فراخوان مستقیمی به API سرویس Loans یا اتصال مستقیم پرونده به سبد یا سفارش WooCommerce نشان نداد. GreenPay می‌تواند بخشی از تنظیمات را از گزینهٔ کیف پول WooCommerce بخواند. دو پیاده‌سازی جست‌وجوی پذیرنده در نسخهٔ محلی دیده شد و افزونهٔ فعال روی سایت هنوز مشخص نیست. [ثبت متقاضی](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/includes/ajax/applicant-submit-loan-request.php:25>) · [تنظیمات GreenPay وردپرس](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/includes/greenpay/greenpay-service.php:406>) · [جست‌وجوی پذیرنده](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/raavi-seller-ajax-search/readme.txt:4>)

## نتایج اجرای محلی

### پلتفرم مستقل

**۴۱۸ تست اجرا شد، ۴۰۹ قبول و ۹ شکست.** بررسی نحو ۵۴۵ فایل PHP اختصاصی سرویس‌ها نیز قبول شد. جدول مکان بررسی هر شکست را نشان می‌دهد.

| سرویس | اجرا / قبول / شکست | نتیجهٔ قابل پیگیری |
| --- | --- | --- |
| Identity | ۱۶۵ / ۱۶۴ / ۱ | تست لینک CSS، JS و لوگو رشتهٔ ثابت `1.6.0` می‌خواهد. کد به‌روزرسان نسخه را از تنظیمات انتشار می‌خواند. [تست](<C:/Users/Hossein-PC/Desktop/babanoell/identity.noeel.ir/public_html/tests/unit/UiAssetsTest.php:25>) · [کد به‌روزرسان](<C:/Users/Hossein-PC/Desktop/babanoell/identity.noeel.ir/public_html/public/update.php:926>) |
| Panel | ۶۳ / ۶۲ / ۱ | ZIP آزمایشی مانیفست ندارد و به‌روزرسان فعلی مانیفست را الزامی می‌داند. [ساخت ZIP آزمایشی](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/tests/run.php:50>) · [اعتبارسنجی بسته](<C:/Users/Hossein-PC/Desktop/babanoell/panel.noeel.ir/public_html/src/Update/UpdateTool.php:35>) |
| Loans | ۷۵ / ۷۳ / ۲ | رانر اصلی ۲۴ مهاجرت انتظار دارد و ۲۶ فایل دارد. اعتبارسنج جداگانه انتظار ۲۳ فایل دارد. تست قرارداد دنبال قواعد طرح در ورودی وب می‌گردد و پیاده‌سازی فعلی آن قواعد را به کلاس دامنه سپرده است. [شمارش اصلی](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/tests/run.php:20>) · [اعتبارسنج جداگانه](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/tests/validate-migrations.php:3>) · [تست قرارداد](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/tests/run.php:200>) · [قواعد قرارداد](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Domain/ContractContext.php:7>) |
| Partners | ۳۲ / ۳۰ / ۲ | تست‌ها نسخهٔ 1.6.0 و ۷ مهاجرت انتظار دارند. نسخهٔ فعلی 1.10.1 و شمارش واقعی ۸ است. [تست‌ها](<C:/Users/Hossein-PC/Desktop/babanoell/partners.noeel.ir/public_html/tests/run.php:7>) |
| Documents | ۵۲ / ۵۲ / ۰ | مجموعهٔ اصلی قبول شد. [رانر](<C:/Users/Hossein-PC/Desktop/babanoell/documents.noeel.ir/public_html/tests/run.php:48>) |
| Finance | ۲۳ / ۲۱ / ۲ | تست‌ها نسخهٔ 1.4.0 و ۵ مهاجرت انتظار دارند. نسخهٔ فعلی 1.8.6 و شمارش واقعی ۶ است. [تست‌ها](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/tests/run.php:5>) |
| Integrations | ۸ / ۷ / ۱ | یک بررسی عمداً نبود فایل تنظیمات محلی را شرط کرده و این فایل در نسخهٔ محلی Git وجود دارد. شکست تست به‌تنهایی محتوای فایل را مشخص نمی‌کند. [تست](<C:/Users/Hossein-PC/Desktop/babanoell/integrations.noeel.ir/public_html/tests/run.php:27>) |

بعضی آزمون‌های بین‌سرویسی جداگانه، مسیر خواهرِ `partners` یا `loans` را مطابق چیدمان بسته‌های انتشار انتظار دارند. چیدمان این مخزن به‌صورت پوشهٔ دامنه و `public_html` است. برای آزمون بین سرویس‌ها این مسیرها باید در محیط اجرای تست قابل تنظیم شوند. [تست اتصال Partners و Integrations](<C:/Users/Hossein-PC/Desktop/babanoell/integrations.noeel.ir/public_html/tests/partners-interoperability.php:5>) · [تست سیکل بانک](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/tests/phase11b-bank-cycles.php:18>)

### افزونهٔ تسهیلات وردپرس

| بررسی | نتیجه |
| --- | --- |
| نحو PHP | ۱۲۱ فایل قبول |
| نحو JavaScript | ۲۳ فایل قبول |
| بررسی‌های ایستا | ۳۸۵ قبول |
| ایمن‌سازی، مدارک شغلی، پیام مدیریت طرح، ترتیب و تکثیر طرح | ۷۹ قبول در پنج مجموعه |
| بارگذاری موقت مدرک ضامن | ۱۱ قبول، ۲ شکست |
| ذخیرهٔ مدرک ضامن در هندلر واقعی با وابستگی‌های آزمایشی | ۹ قبول، ۷ شکست |
| چهار حالت هندلر تکثیر طرح، ایمنی GreenPay، چیدمان قرارداد قدیمی، تبدیل فیزیکی، سیکل بانک، یادداشت قدیمی و اصلاح اطلاعات | اجرا شدند و قبول شدند |

رانر وردپرس پس از شکست بارگذاری مدرک ضامن متوقف شد و تست‌های بعدی جداگانه اجرا شدند. بازآزمایی مقایسهٔ مسیر روی ویندوز نشان داد خروجی `realpath` و پیشوند ساخته‌شده با `/` متفاوت‌اند. یکسان‌کردن جداکننده‌ها نتیجهٔ مقایسه را از ناموفق به موفق رساند. تست کامل آپلود روی هاست لینوکسی هنوز انجام نشده است. [رانر افزونه](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/tests/run-tests.sh:13>) · [تست بارگذاری موقت](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/tests/unit-guarantor-upload.php:70>) · [مقایسهٔ مسیر](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/includes/document-upload-service.php:199>)

## مواردی که اول در staging بررسی می‌شوند

| اولویت | مشاهده در سورس و آزمون پیشنهادی |
| --- | --- |
| بالا، در صورت استفاده از تسویهٔ قدیمی | در سه مسیر تسویهٔ تک‌پرونده‌ای، کلید تکرار به ثبت Finance نمی‌رسد و ثبت Finance پیش از به‌روزرسانی Loans انجام می‌شود. پس از ثبت مالی، قطع ارتباط را شبیه‌سازی کنید و بررسی کنید تکرار درخواست چه اثری روی تاریخچه و وضعیت پرونده دارد. [مسیرهای Finance](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/public/index.php:103>) · [ترتیب ثبت Loans](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/public/index.php:432>) |
| بالا، در صورت فعال‌بودن افزونهٔ اصلاح قرارداد وردپرس | افزونهٔ اصلاحات روی نسخهٔ نمایشی برچسب «بدون امضا» می‌گذارد. نمایشگر عمومی در صورت وجود آرایهٔ مدرک، عنوان امضاشده و گواهی را رندر می‌کند. نمایش، چاپ و گواهی نسخهٔ اصلاحی را با دادهٔ آزمایشی تطبیق دهید. [فیلتر اصلاح قرارداد](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/babanoell-contract-revisions/babanoell-contract-revisions.php:23>) · [نمایشگر عمومی](<C:/Users/Hossein-PC/Desktop/babanoell/wordpress/plugins/my-loan-request-plugin/includes/shortcodes/loan-contract-public-viewer.php:89>) |
| بالا، پیش از تغییر محاسبات یا انتشار طرح | ثبت پرونده و محاسبه هرکدام طرح را جداگانه می‌خوانند. هم‌زمانی انتشار نسخهٔ طرح و ثبت درخواست را بررسی کنید تا نسخهٔ ثبت‌شده در پرونده و نتیجهٔ محاسبه منطبق باشند. مسیریابی متقاضی هم بعد از ایجاد پرونده انجام می‌شود و بازاجرای دارای کلید یکسان می‌تواند پروندهٔ موجود را زودتر برگرداند. [ثبت پرونده](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Service/RequestService.php:16>) · [خواندن طرح در محاسبه](<C:/Users/Hossein-PC/Desktop/babanoell/loans.noeel.ir/public_html/src/Service/CalculationService.php:11>) |
| عملیاتی | تأیید همکاری، ایجاد پذیرنده و همگام‌سازی Loans چند گام دارند. آرشیو قرارداد نیز ذخیره، تأیید تحویل و تولید PDF دارد. بررسی کنید در شکست بین گام‌ها وضعیت قابل مشاهده باشد و تکرار، پذیرنده یا سند مضاعف نسازد. [تأیید و ساخت پذیرنده](<C:/Users/Hossein-PC/Desktop/babanoell/partners.noeel.ir/public_html/src/Service/PartnerService.php:52>) · [آرشیو و تولید PDF](<C:/Users/Hossein-PC/Desktop/babanoell/documents.noeel.ir/public_html/src/Service/ContractArtifactService.php:16>) |
| عملیاتی | Finance دسترسی به مدرک رسید را از Documents کنترل می‌کند. لازم است سیاست نوع مدرک و الزام اتصال رسید به همان پرونده یا سیکل مشخص و با دادهٔ آزمایشی بررسی شود. [ثبت رسید در Finance](<C:/Users/Hossein-PC/Desktop/babanoell/finance.noeel.ir/public_html/src/Service/FinanceService.php:28>) |

## تصمیم‌هایی که چارچوب توسعه باید مشخص کند

- الان پرونده‌های جدید در وردپرس ثبت می‌شوند، در Panel یا در هر دو؟ برای قرارداد و تسویه مرجع فعلی کدام است؟
- اگر گردش تسهیلات به Panel منتقل شود، پرونده‌های باز و قراردادهای امضاشدهٔ وردپرس کجا پیگیری می‌شوند و انتقال از چه مرحله‌ای آغاز می‌شود؟
- همین مخزن مبنای تغییرات آینده است؟ محیط staging و نقش‌های نمونه برای اجرای مسیر کامل در دسترس‌اند؟
