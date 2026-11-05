# مرجع وردپرس برای هم‌ترازی سامانهٔ اختصاصی

این پوشه، تنظیمات واقعی وردپرس `babanoell.com` را نگه می‌دارد تا سامانهٔ اختصاصی (`noeel.ir`) دقیقاً با آن هم‌تراز شود.

**منبع:** دامپ دیتابیس `babanoe5_bndb_1795726420.sql` (۲۷ نوامبر ۲۰۲۶) و بازدید مستقیم پیشخوان وردپرس در ۱ دسامبر ۲۰۲۶.
**رمزها حذف شده‌اند:** نام کاربری/رمز سرویس پیامک و توکن‌های API در این فایل‌ها نیست.

## فایل‌ها

| فایل | محتوا |
| --- | --- |
| `plans.json` | ۳۳ طرح اقساطی از جدول `bnd_installment_plans` با تنظیمات کامل (نرخ سود، سود مؤثر، سهم اعتبار، هزینهٔ تأمین‌کننده، کارمزد پذیرنده، مالیات، سقف/کف مبلغ، اقساط فعال، مدارک لازم، متن قرارداد هر طرح، شرایط طرح) و فهرست طرح‌های مجاز (`allowed_plan_ids`) و غیرفعال (`disabled_plan_ids`) |
| `cooperation-form.json` | تعریف فیلدهای فرم همکاری (نمایش/الزام) و گزینه‌های «زمینه فعالیت» و «نحوه آشنایی» |
| `cooperation-contract.json` | تنظیمات قرارداد همکاری: سربرگ، پابرگ و متن کامل قرارداد (۱۷٫۶ کیلوبایت) |
| `sms-patterns.json` | الگوهای پیامک وضعیت‌های همکاری و تسهیلات (bodyId و متغیرها) بدون اطلاعات ورود ارائه‌دهنده |

## نقشهٔ تبدیل (وردپرس → سامانهٔ اختصاصی)

مدل تنظیمات طرح در سرویس Loans با وردپرس **هم‌کلید** است؛ نمونه:

| وردپرس (`settings`) | سامانه (`PlanSettingsValidator` / ماشین‌حساب) |
| --- | --- |
| `interest_rate` | `interest_rate` (نرخ سود اسمی) |
| `effective_interest_rate` | `effective_interest_rate` (نرخ مؤثر) |
| `credit_share_percent` | `credit_share_percent` |
| `supplier_costs_percent` | `supplier_costs_percent` |
| `intermediary_deductions_percent` | `intermediary_deductions_percent` |
| `babanovel_deductions_percent` | `babanovel_deductions_percent` |
| `insurance_percent` | `insurance_percent` |
| `guarantee_check_percent` | `guarantee_check_percent` |
| `acceptor_commission_percent` | `acceptor_commission_percent` |
| `additional_deductions_percent` / `acceptor_deductions_amount` | همان کلیدها |
| `vat_percent` | `vat_percent` |
| `min_amount` / `max_amount` | حدود مبلغ طرح |
| `min_interval` / `max_interval` | فاصلهٔ اقساط |
| `active_installments` (`6,12,18,24`) | تعداد اقساط مجاز |
| `plan_contract_text` | متن قرارداد طرح (اسناد/قرارداد) |
| `plan_conditions` | شرایط طرح |
| `required_documents` و `required_document_descriptions` | مدارک الزامی طرح |

بنابراین ورود دادهٔ طرح‌ها یک نگاشت داده است، نه بازنویسی موتور محاسبه.

## وضعیت هم‌ترازی

| مورد | وردپرس | سامانهٔ اختصاصی | وضعیت |
| --- | --- | --- | --- |
| فیلدهای فرم همکاری + گزینه‌ها | ۳۰ فیلد، ۲۱ الزامی، گزینه‌های واقعی | همان | **اعمال شد** (نسخهٔ فرم ۴، ۱ دسامبر ۲۰۲۶) |
| طرح‌های اقساطی | ۳۲ طرح غیرغیرفعال (۱۱ فعال)؛ فقط `34` غیرفعال است | ۳۳ طرح (۳۲ طرح وردپرس + `TEST`)؛ ۱۱ فعال | **اعمال شد** (کامل) |
| الگوهای پیامک وضعیت‌ها | ۷ وضعیت همکاری + ۶ وضعیت تسهیلات | همان bodyIdها با متغیرهای یکسان | **اعمال شد** (Partners rev 2، Loans rev 2) |
| متن قرارداد همکاری | ۱۷٫۶ کیلوبایت در تنظیمات | متن پاک‌سازی‌شده + مرحلهٔ پذیرش نسخه‌دار | **اعمال شد** (نسخهٔ `eef7452ffc6fcc67`، فرم ۴) |
| متن قرارداد هر طرح | ۵ طرح غیرغیرفعال دارای متن (۵ متن یکتا) | قالب `facility_agreement` + کد در نسخهٔ طرح | **اعمال شد** برای MLR-4، MLR-8، MLR-9، MLR-32، MLR-37 |
| ویرایش تنظیمات قرارداد همکاری | صفحهٔ «تنظیمات قرارداد» در پیشخوان | `/partners/cooperation/contract-settings` + `GET/POST /api/v1/cooperation/contract-settings` | **اعمال شد** (نسخه‌دار، ثبت‌کنندهٔ آخرین ویرایش) |
| ثبت‌نام عمومی | فعال (`users_can_register=1`, نقش پیش‌فرض `mlr_applicant`) | `POST /api/v1/auth/register` و صفحهٔ `/register` پنل با نقش ثابت `applicant` | **اعمال شد** |
| بازار پذیرنده | فعال | فعال | هم‌تراز |
| انتخاب‌گر طرح در محاسبه‌گر | `dropdown` | dropdown | هم‌تراز |

## ابزارهای هم‌ترازی

| ابزار | کار |
| --- | --- |
| `loans.noeel.ir/public_html/bin/wordpress-plan-import.php` | ورود تکرارپذیر ۱۸ طرح مجاز به Loans (`--dry-run`/`--update`/`--check`) |
| `tools/build-cooperation-contract.mjs` | ساخت `partners.../resources/cooperation-contract.json` از متن وردپرس با پاک‌سازی و نسخهٔ هش |
| `tools/apply-wordpress-alignments.mjs` | ساخت قالب قرارداد هر طرح + اتصال آن به نسخهٔ طرح، و نگاشت full الگوهای پیامک به Partners و Loans (`contracts sms --dry-run`) |

## گام بعدی پیشنهادی

۱. همهٔ طرح‌های غیرغیرفعال وردپرس (۳۲ طرح، شامل ۳۲ و ۳۷) وارد شدند و متن قرارداد همهٔ ۵ طرح دارای متن به قالب فعال تبدیل شد.
۲. ارسال واقعی پیامک، PDF و امضای دیجیتال با ارائه‌دهندهٔ واقعی آزمون نشده است.
