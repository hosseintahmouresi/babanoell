# ماتریس برابری قابلیت‌های نوئل با افزونه مرجع

نسخه مرجع: **8.4.6.90.7**. این سند از کاتالوگ بررسی‌شده و فهرست قابل بازتولید کد ساخته شده است؛ «موجود در کد» به معنی پذیرش عملیاتی نیست.

وضعیت‌ها:
- `verified_local`: رفتار مشخص در تست محلی اجرا شده؛ تأیید production نیست
- `implemented_unverified`: شاهد پیاده‌سازی وجود دارد؛ پذیرش سرتاسری انجام نشده
- `partial`: بخشی از مسیر یا رابط یا اتصال نهایی نیازمند تکمیل/اثبات است
- `gap`: معادل کامل در بررسی کد پیدا نشده و باید ساخته یا درباره آن تصمیم گرفته شود
- `platform_replacement`: سازوکار وابسته به وردپرس با سازوکار مستقل جایگزین شده است

تعداد قابلیت‌ها: **105**. شمارش وضعیت‌ها: platform_replacement = 3، implemented_unverified = 69، partial = 27، gap = 3، verified_local = 3.

P0: صحت و امنیت مسیر اصلی و داده مالی؛ P1: برابری کاربردی و تکمیل محصول؛ P2: بهبود قابل برنامه‌ریزی.

## هویت و دسترسی

### AUTH-001 — ورود، خروج و تمدید نشست

**وضعیت:** `platform_replacement` · **اولویت:** P0 · **نقش:** همه نقش‌ها

**معیار پذیرش:** ورود معتبر نشست ایجاد کند؛ رمز غلط رد شود و خروج دسترسی نشست قبلی را باطل کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/identity.noeel.ir/public_html/src/App/Routes.php](../../domains/identity.noeel.ir/public_html/src/App/Routes.php)، [domains/panel.noeel.ir/public_html/src/Auth/PanelSession.php](../../domains/panel.noeel.ir/public_html/src/Auth/PanelSession.php)

### AUTH-002 — تفکیک نقش پذیرنده، متقاضی، بانک، عملیات و مالی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** هر نقش فقط منو و عملیات مجاز خود را داشته باشد و فراخوانی مستقیم API نیز مجوز را کنترل کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/identity.noeel.ir/public_html/src/Administration/UserDirectory.php](../../domains/identity.noeel.ir/public_html/src/Administration/UserDirectory.php)، [domains/panel.noeel.ir/public_html/src/Users/UsersModule.php](../../domains/panel.noeel.ir/public_html/src/Users/UsersModule.php)

### AUTH-003 — دسترسی مالک، کارشناس ارجاع‌شده و مدیر به پرونده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** همه نقش‌ها

**معیار پذیرش:** دو کاربر با پرونده مجزا نتوانند جزئیات، مدارک یا پیام یکدیگر را دریافت کنند؛ deny صریح رعایت شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Security/RequestAccessPolicy.php](../../domains/loans.noeel.ir/public_html/src/Security/RequestAccessPolicy.php)

### AUTH-004 — اتصال پذیرنده به صفحه فروشنده و جست‌وجوی فروشندگان

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر، پذیرنده

**معیار پذیرش:** جست‌وجو و اتصال پروفایل پذیرنده به مرجع فروشنده، با نگاشت داده قدیمی و نمایش مقصد، آزمایش شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)

**شناسه‌های مرجع:** `ajax:mlr_search_acceptor_seller_posts`

### AUTH-005 — جایگزینی ورود و تنظیمات مخصوص وردپرس با هویت مستقل

**وضعیت:** `platform_replacement` · **اولویت:** P1 · **نقش:** همه نقش‌ها

**معیار پذیرش:** ورود یکپارچه، انقضای مجوز و خروج بدون نیاز به نقش یا کوکی وردپرس کار کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/identity.noeel.ir/public_html/src/Sso/UserPortal.php](../../domains/identity.noeel.ir/public_html/src/Sso/UserPortal.php)، [domains/panel.noeel.ir/public_html/src/Sso/UserBroker.php](../../domains/panel.noeel.ir/public_html/src/Sso/UserBroker.php)


## طرح‌ها

### PLAN-001 — ایجاد و ویرایش طرح بازاری و لیزینگی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** طرح معتبر ذخیره شود و تنظیمات نامعتبر قبل از انتشار با خطای مشخص رد شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/PlanService.php](../../domains/loans.noeel.ir/public_html/src/Service/PlanService.php)، [domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

**شناسه‌های مرجع:** `admin_page:mlr-installment-plans`

### PLAN-002 — فعال، غیرفعال و بایگانی‌کردن طرح

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** طرح غیرفعال در ثبت جدید قابل انتخاب نباشد؛ پرونده قدیمی به نسخه قبلی دسترسی داشته باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/PlanService.php](../../domains/loans.noeel.ir/public_html/src/Service/PlanService.php)، [domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php)

**شناسه‌های مرجع:** `admin_action:mlr_delete_installment_plan`

### PLAN-003 — تکثیر طرح و بازبینی پیش از انتشار

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** کپی شناسه تازه و وضعیت پیش‌نویس داشته باشد و تمام تنظیمات مالی و مدارک حفظ شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)، [domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php](../../domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php)

**شناسه‌های مرجع:** `admin_action:mlr_duplicate_installment_plan`

### PLAN-004 — ترتیب نمایش طرح‌ها

**وضعیت:** `implemented_unverified` · **اولویت:** P2 · **نقش:** مدیر

**معیار پذیرش:** ترتیب ثبت‌شده در انتخاب طرح پذیرنده، متقاضی و محاسبه‌گر یکسان دیده شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

### PLAN-005 — حداقل و حداکثر مبلغ

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، پذیرنده، متقاضی

**معیار پذیرش:** مبلغ برابر حداقل/حداکثر پذیرفته و مبلغ خارج از بازه هم در پیش‌نمایش و هم ثبت پرونده رد شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)، [plugin/my-loan-request-plugin/includes/hardening.php](../../plugin/my-loan-request-plugin/includes/hardening.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/PlanService.php](../../domains/loans.noeel.ir/public_html/src/Service/PlanService.php)، [domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php)

**شناسه‌های مرجع:** `config_key:min_amount`، `plan_setting:min_amount`، `config_key:max_amount`، `plan_setting:max_amount`

### PLAN-006 — نرخ ماهانه ثابت و پیش‌پرداخت طرح بازاری

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** اقساط، پیش‌پرداخت، سود و جمع پرداخت با خروجی مرجع در نرخ صفر و نرخ اعشاری برابر باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-calculations.php](../../plugin/my-loan-request-plugin/includes/loan-calculations.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Calculation/MarketLoanCalculator.php](../../domains/loans.noeel.ir/public_html/src/Calculation/MarketLoanCalculator.php)

**شناسه‌های مرجع:** `config_key:fixed_monthly_rate`، `plan_setting:fixed_monthly_rate`، `config_key:prepayment_percent`، `plan_setting:prepayment_percent`

### PLAN-007 — نرخ اسمی، مؤثر و سهم اعتبار لیزینگ

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** مبلغ اعتبار، اقساط و خالص واریز برای ترکیب نرخ‌ها و سهم اعتبار با مرجع تطبیق کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-calculations.php](../../plugin/my-loan-request-plugin/includes/loan-calculations.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/loan-contract-signing.php](../../plugin/my-loan-request-plugin/includes/loan-contract-signing.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Calculation/LeasingLoanCalculator.php](../../domains/loans.noeel.ir/public_html/src/Calculation/LeasingLoanCalculator.php)

**شناسه‌های مرجع:** `config_key:interest_rate`، `plan_setting:interest_rate`، `config_key:effective_interest_rate`، `plan_setting:effective_interest_rate`، `config_key:credit_share_percent`، `plan_setting:credit_share_percent`

### PLAN-008 — هزینه تأمین‌کننده، واسط، نوئل و بیمه

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** هر درصد مستقل و ترکیب آن‌ها روی خروجی نهایی طبق محاسبه مرجع اثر کند و دوبار کسر نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-calculations.php](../../plugin/my-loan-request-plugin/includes/loan-calculations.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Calculation/MarketLoanCalculator.php](../../domains/loans.noeel.ir/public_html/src/Calculation/MarketLoanCalculator.php)، [domains/loans.noeel.ir/public_html/src/Calculation/LeasingLoanCalculator.php](../../domains/loans.noeel.ir/public_html/src/Calculation/LeasingLoanCalculator.php)

**شناسه‌های مرجع:** `config_key:supplier_costs_percent`، `plan_setting:supplier_costs_percent`، `config_key:intermediary_deductions_percent`، `plan_setting:intermediary_deductions_percent`، `config_key:babanovel_deductions_percent`، `plan_setting:babanovel_deductions_percent`، `config_key:insurance_percent`، `plan_setting:insurance_percent`

### PLAN-009 — کمیسیون پذیرنده و جایگزینی مجاز آن

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، پذیرنده

**معیار پذیرش:** کمیسیون پیش‌فرض و override مجاز مقایسه شوند؛ کاربر فاقد مجوز نتواند override تحمیل کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-calculations.php](../../plugin/my-loan-request-plugin/includes/loan-calculations.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CalculationService.php](../../domains/loans.noeel.ir/public_html/src/Service/CalculationService.php)

**شناسه‌های مرجع:** `config_key:acceptor_commission_percent`، `plan_setting:acceptor_commission_percent`

### PLAN-010 — کسورات تکمیلی، مبلغ ثابت و مالیات

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** کسورات درصدی و ثابت و VAT در بازاری و لیزینگی، با ریال و گردکردن یکسان با مرجع محاسبه شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-calculations.php](../../plugin/my-loan-request-plugin/includes/loan-calculations.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/PlanService.php](../../domains/loans.noeel.ir/public_html/src/Service/PlanService.php)، [domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php)

**شناسه‌های مرجع:** `config_key:additional_deductions_percent`، `plan_setting:additional_deductions_percent`، `config_key:acceptor_deductions_amount`، `plan_setting:acceptor_deductions_amount`، `config_key:other_deductions_amount`، `plan_setting:other_deductions_amount`، `config_key:vat_percent`، `plan_setting:vat_percent`

### PLAN-011 — درصد و مبلغ چک تضمین

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، عملیات

**معیار پذیرش:** اصل و جمع مبلغ چک ضمانت برای هر نوع طرح و تعداد قسط با داده مرجع برابر باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-calculations.php](../../plugin/my-loan-request-plugin/includes/loan-calculations.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/PlanService.php](../../domains/loans.noeel.ir/public_html/src/Service/PlanService.php)، [domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php)

**شناسه‌های مرجع:** `config_key:guarantee_check_percent`، `plan_setting:guarantee_check_percent`

### PLAN-012 — تعداد اقساط و فاصله سررسید

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، پذیرنده، متقاضی

**معیار پذیرش:** فقط اقساط فعال انتخاب شوند؛ فاصله نامجاز رد شود و جمع جدول اقساط با کل پرداخت برابر بماند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)، [plugin/my-loan-request-plugin/includes/hardening.php](../../plugin/my-loan-request-plugin/includes/hardening.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php)، [domains/loans.noeel.ir/public_html/src/Domain/ScheduleGenerator.php](../../domains/loans.noeel.ir/public_html/src/Domain/ScheduleGenerator.php)

**شناسه‌های مرجع:** `config_key:active_installments`، `plan_setting:active_installments`، `config_key:min_interval`، `plan_setting:min_interval`، `config_key:max_interval`، `plan_setting:max_interval`

### PLAN-013 — محل نمایش طرح و انتخاب‌گر محاسبه‌گر

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** نمایش جداگانه در فرم پذیرنده، متقاضی و محاسبه‌گر و حالت انتخاب‌گر تنظیم‌شده مرجع تطبیق شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/shortcodes/loan-calculator.php](../../plugin/my-loan-request-plugin/includes/shortcodes/loan-calculator.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

**شناسه‌های مرجع:** `option:mlr_calculator_plan_selector_mode`، `config_key:visibility_contexts`، `plan_setting:visibility_contexts`، `config_key:applicant_visible`، `plan_setting:applicant_visible`

### PLAN-014 — فعال‌بودن طرح برای پذیرندگان مشخص

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** پذیرنده خارج از allowlist نتواند با ارسال مستقیم شناسه طرح، پرونده بسازد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php)، [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)

### PLAN-015 — الزام اعتبارسنجی و مسدودکردن مراحل حساس

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، بانک

**معیار پذیرش:** برای طرح الزامی، نتیجه pending یا failed نتواند تأیید بانکی یا اعطا را عبور دهد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/ajax/submit-loan-request.php](../../plugin/my-loan-request-plugin/includes/ajax/submit-loan-request.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/CreditValidationPolicy.php](../../domains/loans.noeel.ir/public_html/src/Domain/CreditValidationPolicy.php)، [domains/loans.noeel.ir/public_html/tests/case-readiness.php](../../domains/loans.noeel.ir/public_html/tests/case-readiness.php)، [tests/integration/merchant-to-grant.php](../../tests/integration/merchant-to-grant.php)

**شناسه‌های مرجع:** `config_key:requires_bank_validation`، `plan_setting:requires_bank_validation`

### PLAN-016 — مدارک لازم وابسته به شغل

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** مدیر، متقاضی، پذیرنده

**معیار پذیرش:** با تغییر شغل، مدارک لازم درست نمایش داده شود و snapshot پرونده قدیمی با تغییر طرح عوض نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/occupation-documents.php](../../plugin/my-loan-request-plugin/includes/occupation-documents.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php)

**شناسه‌های مرجع:** `config_key:occupation_documents_enabled`، `plan_setting:occupation_documents_enabled`، `config_key:required_documents_by_occupation`، `plan_setting:required_documents_by_occupation`

### PLAN-017 — فعال‌بودن تصاویر چک و توضیح هر مدرک

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** تصاویر چک، متن راهنمای هر مدرک و الزام آن در UI و کنترل سرور با طرح مرجع یکسان باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/loan-contract-signing.php](../../plugin/my-loan-request-plugin/includes/loan-contract-signing.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php)، [domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php](../../domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php)

**شناسه‌های مرجع:** `config_key:completed_check_files_enabled`، `plan_setting:completed_check_files_enabled`، `config_key:required_document_descriptions`، `plan_setting:required_document_descriptions`

### PLAN-018 — شرایط طرح و فایل‌های قابل دانلود

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر، پذیرنده، متقاضی

**معیار پذیرش:** شرایط و فایل راهنما با دسترسی صحیح در صفحه انتخاب و جزئیات طرح قابل مشاهده/دریافت باشند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-get-request-details.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-get-request-details.php)، [plugin/my-loan-request-plugin/includes/ajax/get-frontend-request-details.php](../../plugin/my-loan-request-plugin/includes/ajax/get-frontend-request-details.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/PlanService.php](../../domains/loans.noeel.ir/public_html/src/Service/PlanService.php)، [domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanSettingsValidator.php)

**شناسه‌های مرجع:** `config_key:plan_conditions`، `plan_setting:plan_conditions`، `config_key:plan_downloadable_files`، `plan_setting:plan_downloadable_files`

### PLAN-019 — نسخه ثابت طرح و نتیجه محاسبه در پرونده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، عملیات

**معیار پذیرش:** پس از تغییر نرخ یا متن طرح، مبلغ و تعهد و مدارک پرونده قبلی بدون تغییر بماند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/RequestService.php](../../domains/loans.noeel.ir/public_html/src/Service/RequestService.php)، [domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php](../../domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php)


## محاسبه‌گر

### CALC-001 — محاسبه اقساط برای پذیرنده، متقاضی و مدیر

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، پذیرنده، متقاضی

**معیار پذیرش:** یک ورودی یکسان در سه پنل خروجی یکسان بدهد و مقدار مبلغ از مرورگر قابل جعل نباشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/loan-calculator.php](../../plugin/my-loan-request-plugin/includes/shortcodes/loan-calculator.php)، [plugin/my-loan-request-plugin/includes/ajax/admin-calculate-loan.php](../../plugin/my-loan-request-plugin/includes/ajax/admin-calculate-loan.php)، [plugin/my-loan-request-plugin/includes/ajax/frontend-calculate-loan.php](../../plugin/my-loan-request-plugin/includes/ajax/frontend-calculate-loan.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-frontend-calculate-loan.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-frontend-calculate-loan.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CalculationService.php](../../domains/loans.noeel.ir/public_html/src/Service/CalculationService.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

**شناسه‌های مرجع:** `shortcode:mlr_loan_calculator`، `ajax:mlr_admin_calculate_loan`، `ajax:mlr_frontend_calculate_loan`، `ajax:mlr_applicant_frontend_calculate_loan`

### CALC-002 — برابری محاسبات و قواعد گردکردن با افزونه

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** مدیر، مالی

**معیار پذیرش:** داده مرجع شامل نرخ صفر، اقساط مرزی، کسورات ترکیبی و مبالغ بزرگ، تمام کلیدهای خروجی را پوشش دهد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-calculations.php](../../plugin/my-loan-request-plugin/includes/loan-calculations.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/tests/fixtures/golden-calculations.json](../../domains/loans.noeel.ir/public_html/tests/fixtures/golden-calculations.json)، [domains/loans.noeel.ir/public_html/tests/run.php](../../domains/loans.noeel.ir/public_html/tests/run.php)


## پرونده

### CASE-001 — ثبت درخواست توسط پذیرنده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** پذیرنده

**معیار پذیرش:** پذیرنده طرح مجاز را انتخاب، اطلاعات معتبر را ثبت و شناسه پرونده قابل پیگیری دریافت کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/loan-request-form.php](../../plugin/my-loan-request-plugin/includes/shortcodes/loan-request-form.php)، [plugin/my-loan-request-plugin/includes/ajax/submit-loan-request.php](../../plugin/my-loan-request-plugin/includes/ajax/submit-loan-request.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Acceptor/AcceptorModule.php](../../domains/panel.noeel.ir/public_html/src/Acceptor/AcceptorModule.php)، [domains/loans.noeel.ir/public_html/src/Service/RequestService.php](../../domains/loans.noeel.ir/public_html/src/Service/RequestService.php)، [domains/panel.noeel.ir/public_html/src/Support/FormOperation.php](../../domains/panel.noeel.ir/public_html/src/Support/FormOperation.php)، [domains/panel.noeel.ir/public_html/tests/case-journey.php](../../domains/panel.noeel.ir/public_html/tests/case-journey.php)، [tests/integration/merchant-to-grant.php](../../tests/integration/merchant-to-grant.php)

**شناسه‌های مرجع:** `shortcode:mlr_loan_request_form`، `ajax:mlr_submit_loan_request`

### CASE-002 — ثبت مستقیم توسط متقاضی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** متقاضی

**معیار پذیرش:** مالک متقاضی از نشست تعیین شود و ارسال applicant_user_id دیگر از مرورگر مالک پرونده را تغییر ندهد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/applicant-loan-request-form.php](../../plugin/my-loan-request-plugin/includes/shortcodes/applicant-loan-request-form.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-submit-loan-request.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-submit-loan-request.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php](../../domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php)، [domains/loans.noeel.ir/public_html/src/Service/RequestService.php](../../domains/loans.noeel.ir/public_html/src/Service/RequestService.php)

**شناسه‌های مرجع:** `shortcode:mlr_applicant_loan_request_form`، `ajax:mlr_applicant_submit_loan_request`

### CASE-003 — فیلدهای هویتی، نشانی و شغل

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** متقاضی، پذیرنده، عملیات

**معیار پذیرش:** تمام فیلدهای اجباری، کد ملی، موبایل، تاریخ تولد و ارقام فارسی در ثبت و اصلاح بررسی شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/submit-loan-request.php](../../plugin/my-loan-request-plugin/includes/ajax/submit-loan-request.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/InputValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/InputValidator.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)، [domains/panel.noeel.ir/public_html/src/Loans/OccupationField.php](../../domains/panel.noeel.ir/public_html/src/Loans/OccupationField.php)، [domains/panel.noeel.ir/public_html/tests/ui-shell.php](../../domains/panel.noeel.ir/public_html/tests/ui-shell.php)

### CASE-004 — سفارش چندقلمی و کنترل جمع سفارش

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** متقاضی، پذیرنده

**معیار پذیرش:** چند قلم با تعداد و قیمت مستقل ثبت شوند؛ جمع اقلام با مبلغ سفارش و مبلغ درخواست ناسازگار نباشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/loan-request-form.php](../../plugin/my-loan-request-plugin/includes/shortcodes/loan-request-form.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/InputValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/InputValidator.php)، [domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php](../../domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php)

### CASE-005 — پیش‌نویس، ویرایش و ارسال مجدد نقص

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** متقاضی، پذیرنده

**معیار پذیرش:** پیش‌نویس ناقص قابل ذخیره باشد؛ ارسال نهایی کامل کنترل شود و پرونده اعطاشده از مسیر ویرایش عمومی تغییر نکند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/edit-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/edit-requests.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/RequestService.php](../../domains/loans.noeel.ir/public_html/src/Service/RequestService.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)، [tests/integration/merchant-to-grant.php](../../tests/integration/merchant-to-grant.php)

**شناسه‌های مرجع:** `shortcode:mlr_edit_requests`

### CASE-006 — فهرست، جست‌وجو و فیلتر وضعیت پرونده

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** همه نقش‌ها

**معیار پذیرش:** فیلترها و صفحه‌بندی با scope کاربر اعمال شوند و شمارش کل از مجموعه مجاز باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/user-loan-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/user-loan-requests.php)، [plugin/my-loan-request-plugin/includes/shortcodes/needs-review-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/needs-review-requests.php)، [plugin/my-loan-request-plugin/includes/shortcodes/processing-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/processing-requests.php)، [plugin/my-loan-request-plugin/includes/shortcodes/granted-user-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/granted-user-requests.php)، [plugin/my-loan-request-plugin/includes/ajax/filter-user-requests.php](../../plugin/my-loan-request-plugin/includes/ajax/filter-user-requests.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-filter-requests.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-filter-requests.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php](../../domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

**شناسه‌های مرجع:** `shortcode:mlr_user_loan_requests`، `shortcode:mlr_needs_review_requests`، `shortcode:mlr_processing_requests`، `shortcode:mlr_granted_user_requests`، `ajax:mlr_get_user_requests`، `ajax:mlr_applicant_get_requests`

### CASE-007 — جزئیات پرونده و اقدامات متناسب با نقش

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** همه نقش‌ها

**معیار پذیرش:** جزئیات، مدارک و دکمه اقدام برای مالک و بانک و مدیر درست باشد؛ اقدام پنهان با API نیز محدود شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/get-request-details.php](../../plugin/my-loan-request-plugin/includes/ajax/get-request-details.php)، [plugin/my-loan-request-plugin/includes/ajax/get-frontend-request-details.php](../../plugin/my-loan-request-plugin/includes/ajax/get-frontend-request-details.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-get-request-details.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-get-request-details.php)، [plugin/my-loan-request-plugin/includes/ajax/get-user-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/get-user-actions.php)، [plugin/my-loan-request-plugin/includes/ajax/get-front-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/get-front-actions.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)، [domains/loans.noeel.ir/public_html/public/index.php](../../domains/loans.noeel.ir/public_html/public/index.php)، [domains/panel.noeel.ir/public_html/src/Loans/CaseJourney.php](../../domains/panel.noeel.ir/public_html/src/Loans/CaseJourney.php)، [domains/panel.noeel.ir/public_html/tests/case-journey.php](../../domains/panel.noeel.ir/public_html/tests/case-journey.php)

**شناسه‌های مرجع:** `ajax:mlr_get_request_details`، `ajax:mlr_get_frontend_request_details`، `ajax:mlr_applicant_get_request_details`، `ajax:mlr_get_user_actions`، `ajax:mlr_get_front_actions`

### CASE-008 — ضامن و هویت مستقل هر ضامن

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** متقاضی، پذیرنده، عملیات

**معیار پذیرش:** دو ضامن با شناسه ثابت و مدارک جدا ثبت شوند؛ شناسه ضامن پرونده دیگر قابل استفاده نباشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/save-guarantor-info.php](../../plugin/my-loan-request-plugin/includes/ajax/save-guarantor-info.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/InputValidator.php](../../domains/loans.noeel.ir/public_html/src/Domain/InputValidator.php)، [domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php](../../domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php)

**شناسه‌های مرجع:** `ajax:mlr_save_guarantor_info`

### CASE-009 — شناسه یکتا و جلوگیری از ثبت تکراری

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** همه نقش‌ها

**معیار پذیرش:** ارسال تکراری یک عملیات، پرونده تازه نسازد؛ نیاز تجاری شماره گام‌دار افزونه جدا از شناسه داخلی تعیین تکلیف شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/request-id-sequence.php](../../plugin/my-loan-request-plugin/includes/request-id-sequence.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/RequestService.php](../../domains/loans.noeel.ir/public_html/src/Service/RequestService.php)، [domains/panel.noeel.ir/public_html/src/Support/FormOperation.php](../../domains/panel.noeel.ir/public_html/src/Support/FormOperation.php)، [tests/integration/merchant-to-grant.php](../../tests/integration/merchant-to-grant.php)

**شناسه‌های مرجع:** `admin_page:mlr-request-id-sequence`، `option:mlr_loan_request_id_last_allocated`، `option:mlr_loan_request_id_step`

### CASE-010 — اصلاح مدیریتی اطلاعات و سابقه تغییر

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** اصلاح با دلیل و نسخه رکورد انجام شود؛ مبلغ، امضا و سیکل تسویه با این ابزار تغییر نکنند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/record-corrections.php](../../plugin/my-loan-request-plugin/includes/admin-pages/record-corrections.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php](../../domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

**شناسه‌های مرجع:** `admin_page:mlr-record-corrections`، `admin_action:mlr_rc_save`

### CASE-011 — ویرایش اضطراری محدود و جایگزینی ابزار مخفی قدیمی

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** نیازهای مجاز ابزار قدیمی به اصلاحات دارای مجوز و audit نگاشت شوند؛ حذف پرونده مالی بدون سیاست پذیرفته نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/secret-editor/mlr-secret-editor.php](../../plugin/my-loan-request-plugin/includes/secret-editor/mlr-secret-editor.php)، [plugin/my-loan-request-plugin/includes/ajax/secret-editor-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/secret-editor-actions.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

**شناسه‌های مرجع:** `ajax:mlr_secret_editor_delete`، `ajax:mlr_secret_editor_form`، `ajax:mlr_secret_editor_get`، `ajax:mlr_secret_editor_list`، `ajax:mlr_secret_editor_save`


## بازار پذیرندگان

### MARKET-001 — انتخاب مستقیم پذیرنده و جست‌وجوی آن

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** متقاضی، مدیر

**معیار پذیرش:** پذیرنده معتبر و فعال انتخاب و محدودیت طرح و عضویت کنترل شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/applicant-search-acceptors.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-search-acceptors.php)، [plugin/my-loan-request-plugin/includes/ajax/admin-search-acceptors.php](../../plugin/my-loan-request-plugin/includes/ajax/admin-search-acceptors.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)، [domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php](../../domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php)

**شناسه‌های مرجع:** `ajax:mlr_admin_search_acceptors`، `ajax:mlr_applicant_search_acceptors`

### MARKET-002 — نمایش درخواست باز و claim اتمیک

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** پذیرنده

**معیار پذیرش:** دو پذیرنده همزمان یک پرونده را claim کنند؛ فقط یکی موفق شود و داده خصوصی پیش از claim نمایش داده نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/acceptor-open-applicant-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/acceptor-open-applicant-requests.php)، [plugin/my-loan-request-plugin/includes/ajax/acceptor-claim-applicant-request.php](../../plugin/my-loan-request-plugin/includes/ajax/acceptor-claim-applicant-request.php)، [plugin/my-loan-request-plugin/includes/ajax/update-acceptor-marketplace-request.php](../../plugin/my-loan-request-plugin/includes/ajax/update-acceptor-marketplace-request.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-search-acceptors.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-search-acceptors.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)، [domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php](../../domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php)

**شناسه‌های مرجع:** `shortcode:mlr_acceptor_open_applicant_requests`، `ajax:mlr_acceptor_claim_applicant_request`، `ajax:mlr_update_acceptor_marketplace_request`، `config_key:allow_applicant_selected_acceptor`، `config_key:allow_open_marketplace`، `config_key:applicant_help_text`، `config_key:acceptor_shortcode_help_text`

### MARKET-003 — ساخت و مصرف لینک دعوت پذیرنده

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** پذیرنده، متقاضی

**معیار پذیرش:** پذیرنده لینک بسازد؛ متقاضی با لینک معتبر وارد شود و انقضا و مالکیت و مصرف لینک کنترل شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/acceptor-invitation-link.php](../../plugin/my-loan-request-plugin/includes/shortcodes/acceptor-invitation-link.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Repository/PdoPartnerRepository.php](../../domains/partners.noeel.ir/public_html/src/Repository/PdoPartnerRepository.php)، [domains/partners.noeel.ir/public_html/public/index.php](../../domains/partners.noeel.ir/public_html/public/index.php)

**شناسه‌های مرجع:** `shortcode:mlr_acceptor_invitation_link`، `config_key:enable_acceptor_invitation_links`

### MARKET-004 — تنظیم دسته، شهر و محدوده کشور

**وضعیت:** `gap` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** فیلتر دسته فعالیت و شهر و سیاست سراسر کشور، روی پیشنهاد و مشاهده پرونده‌ها طبق تنظیم مدیر اثر کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)

**شناسه‌های مرجع:** `admin_page:mlr-acceptor-marketplace-settings`، `option:mlr_acceptor_marketplace_settings`، `config_key:acceptor_category_taxonomy`، `config_key:acceptor_cpt_slug`، `config_key:acceptor_location_taxonomy`، `config_key:allow_all_country`، `config_key:require_activity_category`، `config_key:require_category`، `config_key:require_city_when_selected_scope`، `config_key:require_location`

### MARKET-005 — قفل دعوت، نمایش کارت claim شده و مهلت آن

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر، پذیرنده

**معیار پذیرش:** انقضای قفل، override مجاز و مهلت نمایش پرونده claim شده با ساعت سرور و بدون تصاحب مجدد آزمایش شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)، [plugin/my-loan-request-plugin/includes/shortcodes/acceptor-open-applicant-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/acceptor-open-applicant-requests.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Repository/PdoPartnerRepository.php](../../domains/partners.noeel.ir/public_html/src/Repository/PdoPartnerRepository.php)

**شناسه‌های مرجع:** `config_key:allow_override_existing_invitation_lock`، `config_key:claimed_cards_visible_days`، `config_key:invitation_lock_days`، `config_key:show_claimed_cards_to_other_acceptors`


## گردش پرونده

### FLOW-001 — بررسی، نقص، رد و تأیید کارشناسی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** عملیات، بانک

**معیار پذیرش:** انتقال نامجاز رد، علت رد/نقص اجباری و تمام انتقال‌ها دارای رویداد و تاریخچه باشند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/loan-requests.php](../../plugin/my-loan-request-plugin/includes/admin-pages/loan-requests.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/WorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/WorkflowService.php)، [domains/loans.noeel.ir/public_html/src/Domain/StatusMachine.php](../../domains/loans.noeel.ir/public_html/src/Domain/StatusMachine.php)

**شناسه‌های مرجع:** `admin_page:mlr-loan-requests`، `admin_page:mlr-loan-requests-review`، `admin_page:mlr-loan-requests-missing-docs`، `admin_page:mlr-loan-requests-rejected`، `admin_page:mlr-loan-requests-expert-approved`

### FLOW-002 — ارجاع به کارشناس بانک و عملیات

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** عملیات، مدیر

**معیار پذیرش:** ارجاع فقط به کاربر مناسب انجام شود و دسترسی کارشناس قدیمی پس از تغییر ارجاع مطابق سیاست به‌روز شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

### FLOW-003 — کاربرد کارتابل عملیات و مالی

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** عملیات، مالی

**معیار پذیرش:** هر کارتابل فقط پرونده و اقدام مرتبط نقش را با فیلتر و زمان پاسخ قابل قبول نشان دهد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/amaliat-operations.php](../../plugin/my-loan-request-plugin/includes/admin-pages/amaliat-operations.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)، [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

**شناسه‌های مرجع:** `admin_page:mlr-amaliat-operations`، `admin_page:mlr-mali-requests`

### FLOW-004 — دریافت اصل مدارک و ثبت زمان

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** عملیات

**معیار پذیرش:** ثبت و بازگرداندن وضعیت دریافت مدارک، تاریخ و علت و actor را حفظ کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/update-document-receipt-status.php](../../plugin/my-loan-request-plugin/includes/ajax/update-document-receipt-status.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php)

**شناسه‌های مرجع:** `ajax:mlr_update_document_receipt_status`

### FLOW-005 — تکمیل و تأیید مدارک قبل از اعطا

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** عملیات، بانک

**معیار پذیرش:** مدرک الزامیِ ردشده یا جایگزین تأییدنشده، اعطا را مسدود کند؛ تکمیل موفق انتقال مجاز را باز کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/complete-request.php](../../plugin/my-loan-request-plugin/includes/shortcodes/complete-request.php)، [plugin/my-loan-request-plugin/includes/shortcodes/verified-docs-dashboard.php](../../plugin/my-loan-request-plugin/includes/shortcodes/verified-docs-dashboard.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/ajax/submit-completed-docs.php](../../plugin/my-loan-request-plugin/includes/ajax/submit-completed-docs.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-submit-completed-docs.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-submit-completed-docs.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/WorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/WorkflowService.php)، [domains/loans.noeel.ir/public_html/src/Domain/StatusMachine.php](../../domains/loans.noeel.ir/public_html/src/Domain/StatusMachine.php)، [domains/documents.noeel.ir/public_html/src/Domain/DocumentCompletion.php](../../domains/documents.noeel.ir/public_html/src/Domain/DocumentCompletion.php)، [domains/loans.noeel.ir/public_html/src/Service/CaseReadinessService.php](../../domains/loans.noeel.ir/public_html/src/Service/CaseReadinessService.php)، [domains/loans.noeel.ir/public_html/tests/case-readiness.php](../../domains/loans.noeel.ir/public_html/tests/case-readiness.php)

**شناسه‌های مرجع:** `shortcode:mlr_complete_request`، `shortcode:mlr_verified_docs_dashboard`، `admin_page:mlr-loan-requests-docs-complete`، `admin_page:mlr-loan-requests-docs-approved`، `ajax:mlr_submit_completed_docs`، `ajax:mlr_applicant_submit_completed_docs`

### FLOW-006 — ثبت اعطا و شماره وام و قرارداد

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** بانک، عملیات

**معیار پذیرش:** اعطا با مبلغ و تاریخ معتبر ثبت و سابقه آن حفظ شود؛ ثبت دوباره اثر تکراری مالی نداشته باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/granted-requests.php](../../plugin/my-loan-request-plugin/includes/admin-pages/granted-requests.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php)، [domains/loans.noeel.ir/public_html/src/Domain/CaseReadiness.php](../../domains/loans.noeel.ir/public_html/src/Domain/CaseReadiness.php)، [tests/integration/merchant-to-grant.php](../../tests/integration/merchant-to-grant.php)

**شناسه‌های مرجع:** `admin_page:mlr-granted-requests`

### FLOW-007 — وظایف انسانی، صف و SLA

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** عملیات، مدیر

**معیار پذیرش:** وظیفه برای مرحله مناسب ایجاد، قابل claim/ارجاع باشد و اجرای دوره‌ای SLA تأخیر را ثبت کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/amaliat-operations.php](../../plugin/my-loan-request-plugin/includes/admin-pages/amaliat-operations.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Workflow/TaskService.php](../../domains/loans.noeel.ir/public_html/src/Workflow/TaskService.php)


## بانک و اعتبار

### BANK-001 — کارتابل ارجاعی بانک و کارتابل همه پرونده‌ها

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** بانک

**معیار پذیرش:** بانک فقط پرونده‌های مجاز خود را ببیند و تب‌ها و شمارش‌ها با وضعیت واقعی تطبیق کنند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/bank-expert-dashboard.php](../../plugin/my-loan-request-plugin/includes/shortcodes/bank-expert-dashboard.php)، [plugin/my-loan-request-plugin/includes/shortcodes/bank-all-requests-dashboard.php](../../plugin/my-loan-request-plugin/includes/shortcodes/bank-all-requests-dashboard.php)، [plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Bank/BankModule.php](../../domains/panel.noeel.ir/public_html/src/Bank/BankModule.php)، [domains/loans.noeel.ir/public_html/src/Service/BankCreditService.php](../../domains/loans.noeel.ir/public_html/src/Service/BankCreditService.php)

**شناسه‌های مرجع:** `shortcode:mlr_bank_all_requests_dashboard`، `shortcode:mlr_bank_expert_dashboard`، `ajax:mlr_get_bank_all_requests`، `ajax:mlr_get_bank_expert_requests`

### BANK-002 — کارتابل تکمیل، تأیید مدارک و اعطاشده

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** بانک

**معیار پذیرش:** فیلتر هر مرحله، همان مجموعه افزونه را با کنترل رکوردی نشان دهد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/bank-documents-completion-dashboard.php](../../plugin/my-loan-request-plugin/includes/shortcodes/bank-documents-completion-dashboard.php)، [plugin/my-loan-request-plugin/includes/shortcodes/granted-expert-dashboard.php](../../plugin/my-loan-request-plugin/includes/shortcodes/granted-expert-dashboard.php)، [plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Bank/BankModule.php](../../domains/panel.noeel.ir/public_html/src/Bank/BankModule.php)

**شناسه‌های مرجع:** `shortcode:mlr_bank_documents_completion_dashboard`، `shortcode:mlr_granted_expert_dashboard`، `ajax:mlr_get_bank_completion_requests`، `ajax:mlr_get_granted_expert_requests`، `ajax:mlr_get_verified_docs_requests`

### BANK-003 — نظر بانک و یادداشت کارشناسی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** بانک، عملیات

**معیار پذیرش:** نتیجه بررسی، دلیل و یادداشت با actor ثبت و اطلاعات داخلی به متقاضی ارسال نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php)، [plugin/my-loan-request-plugin/includes/ajax/save-expert-notes.php](../../plugin/my-loan-request-plugin/includes/ajax/save-expert-notes.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php)، [domains/panel.noeel.ir/public_html/src/Bank/BankModule.php](../../domains/panel.noeel.ir/public_html/src/Bank/BankModule.php)

**شناسه‌های مرجع:** `ajax:mlr_save_expert_notes`، `ajax:mlr_submit_bank_expert_review`

### BANK-004 — تطبیق شاهکار

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** بانک، عملیات

**معیار پذیرش:** شماره و کد ملی معتبر با پاسخ واقعی تطبیق داده شوند؛ خطا یا عدم تطبیق به verified تبدیل نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php](../../plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/ProviderVerificationService.php](../../domains/loans.noeel.ir/public_html/src/Service/ProviderVerificationService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Shahkar.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Shahkar.php)

**شناسه‌های مرجع:** `ajax:mlr_verify_shahkar`، `option:mlr_shahkar_client_id`، `option:mlr_shahkar_client_secret`، `option:mlr_shahkar_owner_nid`

### BANK-005 — درخواست اعتبار و تأیید OTP

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** متقاضی، بانک

**معیار پذیرش:** OTP صحیح و غلط و منقضی آزمایش شوند؛ تأیید OTP به‌تنهایی تأیید اعتبار محسوب نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/ProviderVerificationService.php](../../domains/loans.noeel.ir/public_html/src/Service/ProviderVerificationService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Credit.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Credit.php)

**شناسه‌های مرجع:** `ajax:mlr_credit_request_otp`، `ajax:mlr_credit_verify_otp`

### BANK-006 — پیگیری نتیجه، دریافت و اتصال گزارش اعتبار

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** بانک، عملیات

**معیار پذیرش:** نتیجه نهایی ارائه‌دهنده در پرونده ثبت، گزارش در مدارک خصوصی ذخیره و حالت pending تعیین تکلیف شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/functions.php](../../plugin/my-loan-request-plugin/includes/functions.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/ProviderVerificationService.php](../../domains/loans.noeel.ir/public_html/src/Service/ProviderVerificationService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Credit.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Credit.php)

**شناسه‌های مرجع:** `ajax:mlr_credit_check_status`

### BANK-007 — خروجی پرونده‌های کارشناس بانک

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** بانک

**معیار پذیرش:** خروجی فقط پرونده مجاز با همان فیلترها باشد و سلول خطرناک به فرمول اجرایی تبدیل نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Bank/BankModule.php](../../domains/panel.noeel.ir/public_html/src/Bank/BankModule.php)، [domains/panel.noeel.ir/public_html/src/Bank/SpreadsheetSafeCell.php](../../domains/panel.noeel.ir/public_html/src/Bank/SpreadsheetSafeCell.php)

**شناسه‌های مرجع:** `ajax:mlr_export_bank_expert_requests`


## مدارک

### DOC-001 — بارگذاری، پیش‌نمایش و دانلود خصوصی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** همه نقش‌ها

**معیار پذیرش:** فایل مجاز ذخیره و فقط با دسترسی معتبر دریافت شود؛ مسیر فیزیکی و لینک مستقیم عمومی افشا نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/document-upload-service.php](../../plugin/my-loan-request-plugin/includes/document-upload-service.php)، [plugin/my-loan-request-plugin/includes/ajax/upload-single-file.php](../../plugin/my-loan-request-plugin/includes/ajax/upload-single-file.php)، [plugin/my-loan-request-plugin/includes/ajax/get-plan-documents.php](../../plugin/my-loan-request-plugin/includes/ajax/get-plan-documents.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-get-plan-documents.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-get-plan-documents.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Service/DocumentService.php](../../domains/documents.noeel.ir/public_html/src/Service/DocumentService.php)، [domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php](../../domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php)

**شناسه‌های مرجع:** `ajax:mlr_upload_single_file`، `ajax:mlr_get_plan_documents`، `ajax:mlr_applicant_get_plan_documents`

### DOC-002 — جایگزینی و حفظ نسخه قبلی فایل

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** متقاضی، پذیرنده، عملیات

**معیار پذیرش:** جایگزینی، نسخه قبلی و audit را حفظ کند و تأیید قبلی به نسخه جدید منتقل نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/upload-additional-docs.php](../../plugin/my-loan-request-plugin/includes/ajax/upload-additional-docs.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-upload-additional-docs.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-upload-additional-docs.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Service/DocumentService.php](../../domains/documents.noeel.ir/public_html/src/Service/DocumentService.php)، [domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php](../../domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php)

**شناسه‌های مرجع:** `ajax:mlr_upload_additional_docs`، `ajax:mlr_applicant_upload_additional_docs`

### DOC-003 — آپلود قطعه‌ای و بازیابی قطع بارگذاری

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** همه نقش‌ها

**معیار پذیرش:** فایل بزرگ با قطعه‌های نامرتب/تکراری و قطع ارتباط، بدون ساخت فایل ناقص و بدون عبور از سقف حجم مدیریت شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/upload-chunk.php](../../plugin/my-loan-request-plugin/includes/ajax/upload-chunk.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Domain/UploadValidator.php](../../domains/documents.noeel.ir/public_html/src/Domain/UploadValidator.php)، [domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php](../../domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php)

**شناسه‌های مرجع:** `ajax:mlr_upload_chunk`

### DOC-004 — تأیید و رد مدرک با علت

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** عملیات، بانک

**معیار پذیرش:** رد بدون علت پذیرفته نشود و آخرین نسخه فعال مبنای کامل‌بودن پرونده باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/submit-completed-docs.php](../../plugin/my-loan-request-plugin/includes/ajax/submit-completed-docs.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Domain/DocumentReview.php](../../domains/documents.noeel.ir/public_html/src/Domain/DocumentReview.php)، [domains/documents.noeel.ir/public_html/src/Service/DocumentService.php](../../domains/documents.noeel.ir/public_html/src/Service/DocumentService.php)، [domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php](../../domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php)

### DOC-005 — مدارک ضامن و رسیدهای مالی جدا از پرونده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** عملیات، مالی

**معیار پذیرش:** مدرک ضامن به همان ضامن و رسید به پرونده/سیکل درست متصل و دسترسی موضوع اصلی کنترل شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/save-transfer-receipts.php](../../plugin/my-loan-request-plugin/includes/ajax/save-transfer-receipts.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Service/EntityAccessService.php](../../domains/documents.noeel.ir/public_html/src/Service/EntityAccessService.php)، [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

### DOC-006 — پیوست مدارک تکمیلی و در انتظار

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** متقاضی، پذیرنده، عملیات

**معیار پذیرش:** پیوست جدید با نوع، uploader و زمان حفظ شود و جایگزین ناخواسته مدرک دیگر نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/save-pending-docs-attachments.php](../../plugin/my-loan-request-plugin/includes/ajax/save-pending-docs-attachments.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Service/DocumentService.php](../../domains/documents.noeel.ir/public_html/src/Service/DocumentService.php)، [domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php](../../domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php)

**شناسه‌های مرجع:** `ajax:mlr_save_pending_docs_attachments`


## همکاری و پذیرنده

### COOP-001 — فرم همکاری حقیقی

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** متقاضی، پذیرنده

**معیار پذیرش:** تمام فیلدهای حقیقی مرجع، مدارک و خطاهای اجباری در مسیر ثبت همکاری قابل استفاده باشند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php](../../plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php)، [plugin/my-loan-request-plugin/includes/ajax/submit-cooperation-request.php](../../plugin/my-loan-request-plugin/includes/ajax/submit-cooperation-request.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)

**شناسه‌های مرجع:** `shortcode:mlr_individual_request_form`، `ajax:mlr_submit_cooperation_request`

### COOP-002 — فرم همکاری حقوقی

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** متقاضی، پذیرنده

**معیار پذیرش:** شناسه ملی، نماینده، اطلاعات شرکت و مدارک حقوقی مستقل از فرم حقیقی کنترل شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php](../../plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)

**شناسه‌های مرجع:** `shortcode:mlr_legal_request_form`

### COOP-003 — بررسی، رد، تأیید و اصلاح اطلاعات همکاری

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، عملیات

**معیار پذیرش:** تغییر وضعیت و اصلاح با دلیل ثبت شود و هشدار اثر بر قرارداد امضاشده حفظ شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/cooperation-requests.php](../../plugin/my-loan-request-plugin/includes/admin-pages/cooperation-requests.php)، [plugin/my-loan-request-plugin/includes/ajax/get-cooperation-request-details.php](../../plugin/my-loan-request-plugin/includes/ajax/get-cooperation-request-details.php)، [plugin/my-loan-request-plugin/includes/ajax/update-cooperation-status.php](../../plugin/my-loan-request-plugin/includes/ajax/update-cooperation-status.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)

**شناسه‌های مرجع:** `ajax:mlr_get_cooperation_request_details`، `ajax:mlr_update_cooperation_status`، `admin_page:mlr-cooperation-main`

### COOP-004 — ویرایش گزینه‌های زمینه فعالیت و نحوه آشنایی

**وضعیت:** `verified_local` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** مدیر بدون تغییر کد، گزینه اضافه/حذف کند و مقدار پرونده قدیمی حفظ شود. آزمون HTTP چندسرویسی tests/integration/cooperation-form-scenario.php انتشار، تضاد نسخه و نگهداری مقدار تاریخی را اجرا می‌کند؛ verified_local تأیید همه گردش‌های production نیست.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/form-editor.php](../../plugin/my-loan-request-plugin/includes/admin-pages/form-editor.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/admin-pages/cooperation-requests.php](../../plugin/my-loan-request-plugin/includes/admin-pages/cooperation-requests.php)، [plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php](../../plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Domain/CooperationFormDefinition.php](../../domains/partners.noeel.ir/public_html/src/Domain/CooperationFormDefinition.php)، [domains/partners.noeel.ir/public_html/src/Repository/CooperationFormRepository.php](../../domains/partners.noeel.ir/public_html/src/Repository/CooperationFormRepository.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)، [domains/panel.noeel.ir/public_html/src/Partners/CooperationFormView.php](../../domains/panel.noeel.ir/public_html/src/Partners/CooperationFormView.php)

**شناسه‌های مرجع:** `admin_page:mlr-form-editor`، `option:mlr_cooperation_form_options`

### COOP-005 — نمایش و اجبار فیلدهای همکاری

**وضعیت:** `verified_local` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** visible/required فیلد در رابط و اعتبارسنجی سرور همزمان اجرا شود؛ پنهان‌کردن، داده قدیمی را حذف نکند. آزمون tests/cooperation-form-contract.php و سناریوی HTTP، ۳۰ فیلد، داده تاریخی و مدارک واقعی بررسی‌شده را پوشش می‌دهند؛ داده مشتری واقعی تغییر نمی‌کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/form-editor.php](../../plugin/my-loan-request-plugin/includes/admin-pages/form-editor.php)، [plugin/my-loan-request-plugin/includes/ajax/submit-cooperation-request.php](../../plugin/my-loan-request-plugin/includes/ajax/submit-cooperation-request.php)، [plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php](../../plugin/my-loan-request-plugin/includes/shortcodes/cooperation-request-form.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Domain/CooperationFormDefinition.php](../../domains/partners.noeel.ir/public_html/src/Domain/CooperationFormDefinition.php)، [domains/documents.noeel.ir/public_html/src/Domain/CooperationDocumentPolicy.php](../../domains/documents.noeel.ir/public_html/src/Domain/CooperationDocumentPolicy.php)، [domains/panel.noeel.ir/public_html/src/Partners/CooperationFormView.php](../../domains/panel.noeel.ir/public_html/src/Partners/CooperationFormView.php)، [domains/partners.noeel.ir/public_html/tests/cooperation-form.php](../../domains/partners.noeel.ir/public_html/tests/cooperation-form.php)، [domains/documents.noeel.ir/public_html/tests/cooperation-policy.php](../../domains/documents.noeel.ir/public_html/tests/cooperation-policy.php)، [domains/panel.noeel.ir/public_html/tests/cooperation-form-view.php](../../domains/panel.noeel.ir/public_html/tests/cooperation-form-view.php)

**شناسه‌های مرجع:** `option:mlr_cooperation_form_config`

### COOP-006 — پروفایل، عضویت و طرح‌های مجاز پذیرنده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر، پذیرنده

**معیار پذیرش:** کاربر به پذیرنده معتبر عضو شود و تغییر تعلیق یا مجوز طرح در عملیات جدید اعمال شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Service/PartnerService.php](../../domains/partners.noeel.ir/public_html/src/Service/PartnerService.php)، [domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php](../../domains/panel.noeel.ir/public_html/src/Partners/PartnersModule.php)


## قرارداد

### CONTRACT-001 — قرارداد همکاری و مشاهده امن آن

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** پذیرنده، عملیات

**معیار پذیرش:** متن، مشخصات و نسخه قرارداد همکاری درست باشد و لینک غیرمجاز دسترسی ایجاد نکند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/cooperation-contract-viewer.php](../../plugin/my-loan-request-plugin/includes/shortcodes/cooperation-contract-viewer.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/admin-pages/cooperation-contract-settings.php](../../plugin/my-loan-request-plugin/includes/admin-pages/cooperation-contract-settings.php)، [plugin/my-loan-request-plugin/includes/ajax/cooperation-otp-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/cooperation-otp-actions.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Contract/ContractService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractService.php)، [domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php](../../domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php)

**شناسه‌های مرجع:** `shortcode:mlr_cooperation_contract_viewer`، `admin_page:mlr-cooperation-contract-settings`، `option:mlr_cooperation_contract_settings`، `ajax:mlr_send_cooperation_otp`، `ajax:mlr_verify_cooperation_otp`، `config_key:contract_text`، `config_key:header_image_url`، `config_key:footer_image_url`

### CONTRACT-002 — قرارداد درخواست و دریافت تسهیلات برای هر طرح

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** متقاضی، عملیات

**معیار پذیرش:** هر نوع قرارداد از قالب و قواعد منجمد همان طرح/پرونده ساخته شود و داده پرونده دیگر وارد متن نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-contract-signing.php](../../plugin/my-loan-request-plugin/includes/loan-contract-signing.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Contract/ContractService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractService.php)، [domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php](../../domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php)، [domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php)، [domains/loans.noeel.ir/public_html/src/Domain/ContractContext.php](../../domains/loans.noeel.ir/public_html/src/Domain/ContractContext.php)، [domains/loans.noeel.ir/public_html/tests/case-readiness.php](../../domains/loans.noeel.ir/public_html/tests/case-readiness.php)

**شناسه‌های مرجع:** `config_key:contract_signing_mode`، `plan_setting:contract_signing_mode`، `config_key:plan_contract_template_key`، `plan_setting:plan_contract_template_key`

### CONTRACT-003 — امضای دیجیتال با OTP عمومی و داخل پنل

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** متقاضی، پذیرنده

**معیار پذیرش:** امضا فقط با OTP مربوط به همان نسخه/مخاطب انجام شود و کد منقضی یا استفاده‌شده رد شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/loan-contract-otp-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/loan-contract-otp-actions.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Contract/ContractService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractService.php)، [domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php](../../domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php)

**شناسه‌های مرجع:** `ajax:mlr_send_loan_contract_otp`، `ajax:mlr_verify_loan_contract_otp`، `ajax:mlr_send_public_loan_contract_otp`، `ajax:mlr_verify_public_loan_contract_otp`

### CONTRACT-004 — امضای فیزیکی و حفظ شواهد آن

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** عملیات

**معیار پذیرش:** ثبت امضای فیزیکی به مدرک معتبر و نسخه مشخص متصل باشد؛ ساخت متن قرارداد معادل امضا تلقی نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-contract-signing.php](../../plugin/my-loan-request-plugin/includes/loan-contract-signing.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Contract/ContractService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractService.php)، [domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php](../../domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php)

### CONTRACT-005 — بازصدور و تاریخچه نسخه امضاشده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** بازصدور با دلیل، نسخه تازه بسازد و متن، هش و شواهد امضای نسخه قبلی دست‌نخورده بماند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-contract-reissue.php](../../plugin/my-loan-request-plugin/includes/loan-contract-reissue.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Contract/ContractRevisionService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractRevisionService.php)، [domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php](../../domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php)، [domains/loans.noeel.ir/public_html/tests/case-readiness.php](../../domains/loans.noeel.ir/public_html/tests/case-readiness.php)

**شناسه‌های مرجع:** `admin_page:mlr-loan-contract-reissue`

### CONTRACT-006 — تبدیل همان پرونده از دیجیتال به فیزیکی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** نسخه دیجیتال قبلی حفظ، نسخه فیزیکی در انتظار امضا ایجاد و ارسال OTP/SMS ناخواسته انجام نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-contract-reissue.php](../../plugin/my-loan-request-plugin/includes/loan-contract-reissue.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Contract/ContractRevisionService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractRevisionService.php)

### CONTRACT-007 — ویرایش متن قالب، سربرگ، پابرگ و فایل‌های طرح

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** قالب و متغیرهای مجاز با پیش‌نمایش قابل مدیریت باشند و تغییر قالب، قرارداد امضاشده را تغییر ندهد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)، [plugin/my-loan-request-plugin/includes/loan-contract-reissue.php](../../plugin/my-loan-request-plugin/includes/loan-contract-reissue.php)، [plugin/my-loan-request-plugin/includes/loan-contract-signing.php](../../plugin/my-loan-request-plugin/includes/loan-contract-signing.php)

**شاهد سامانه مستقل:** [domains/partners.noeel.ir/public_html/src/Contract/ContractService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractService.php)، [domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php](../../domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php)

**شناسه‌های مرجع:** `config_key:plan_contract_text`، `plan_setting:plan_contract_text`، `config_key:plan_footer_url`، `plan_setting:plan_footer_url`، `config_key:plan_letterhead_url`، `plan_setting:plan_letterhead_url`

### CONTRACT-008 — قواعد اولین سررسید و مبلغ توسعه بازاریابی

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر، مالی

**معیار پذیرش:** متن و مبلغ و اولین سررسید هر قالب با فیلد و قاعده متناظر افزونه تطبیق داده شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-contract-signing.php](../../plugin/my-loan-request-plugin/includes/loan-contract-signing.php)، [plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php](../../plugin/my-loan-request-plugin/includes/admin-pages/installment-plans.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php](../../domains/loans.noeel.ir/public_html/src/Domain/PlanRules.php)، [domains/partners.noeel.ir/public_html/src/Contract/ContractService.php](../../domains/partners.noeel.ir/public_html/src/Contract/ContractService.php)

**شناسه‌های مرجع:** `config_key:contract_first_due_rule`، `plan_setting:contract_first_due_rule`، `config_key:contract_marketing_development_amount`، `plan_setting:contract_marketing_development_amount`

### CONTRACT-009 — چاپ، دانلود HTML و PDF نهایی

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** همه نقش‌های مجاز

**معیار پذیرش:** PDF واقعی فارسی و چندصفحه‌ای از نسخه امضاشده ساخته و هش آن به همان قرارداد وصل شود؛ نبود mPDF خطای روشن بدهد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/loan-contract-reissue.php](../../plugin/my-loan-request-plugin/includes/loan-contract-reissue.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Pdf/ContractPdfRenderer.php](../../domains/documents.noeel.ir/public_html/src/Pdf/ContractPdfRenderer.php)، [domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php](../../domains/panel.noeel.ir/public_html/src/Contracts/ContractsModule.php)

**شناسه‌های مرجع:** `admin_action:mlr_lc_physical_download`


## مالی و تسویه

### FIN-001 — ثبت تاریخ تسویه پذیرنده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی، مدیر

**معیار پذیرش:** ثبت و تغییر تاریخ، وضعیت و تاریخچه را درست به‌روز کند و عضو سیکل بسته قابل تغییر مستقیم نباشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/settlement-date-editor.php](../../plugin/my-loan-request-plugin/includes/admin-pages/settlement-date-editor.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/ajax/update-settlement-date.php](../../plugin/my-loan-request-plugin/includes/ajax/update-settlement-date.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

**شناسه‌های مرجع:** `admin_page:mlr-settlement-date-editor`، `admin_page:mlr-unsettled-requests`، `ajax:mlr_update_settlement_date`

### FIN-002 — بازنشانی تسویه با تأیید و رفع مغایرت

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** تاریخ حذف و وضعیت به انتظار تعیین تاریخ برگردد؛ شکست projection قابل مشاهده و retry باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/record-corrections.php](../../plugin/my-loan-request-plugin/includes/admin-pages/record-corrections.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

### FIN-003 — سیکل پذیرنده و اقلام و جمع‌ها

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی

**معیار پذیرش:** پرونده فقط یک بار و برای پذیرنده درست عضو شود و جمع تسویه، سهم لیزینگ و پذیرنده دقیق برابر باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/user-settlement-cycles.php](../../plugin/my-loan-request-plugin/includes/shortcodes/user-settlement-cycles.php)، [plugin/my-loan-request-plugin/includes/shortcodes/settlement-cycles.php](../../plugin/my-loan-request-plugin/includes/shortcodes/settlement-cycles.php)، [plugin/my-loan-request-plugin/includes/ajax/get-cycle-details.php](../../plugin/my-loan-request-plugin/includes/ajax/get-cycle-details.php)، [plugin/my-loan-request-plugin/includes/ajax/get-user-cycle-details.php](../../plugin/my-loan-request-plugin/includes/ajax/get-user-cycle-details.php)، [plugin/my-loan-request-plugin/includes/shortcodes/get-user-cycle-details.php](../../plugin/my-loan-request-plugin/includes/shortcodes/get-user-cycle-details.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

**شناسه‌های مرجع:** `shortcode:mlr_settlement_cycles`، `shortcode:mlr_user_settlement_cycles`، `ajax:mlr_get_cycle_details`، `ajax:mlr_get_user_cycle_details`

### FIN-004 — بستن، بازگشایی و تغییر کنترل‌شده سیکل

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی، مدیر

**معیار پذیرش:** سیکل بسته ثابت باشد؛ بازگشایی مجوز و دلیل داشته و پرداخت در جریان مانع تغییر ناسازگار شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/settled-requests.php](../../plugin/my-loan-request-plugin/includes/admin-pages/settled-requests.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Repository/PdoFinanceRepository.php](../../domains/finance.noeel.ir/public_html/src/Repository/PdoFinanceRepository.php)

**شناسه‌های مرجع:** `admin_page:mlr-settled-requests`

### FIN-005 — رسید واریز و بررسی آن

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی

**معیار پذیرش:** رسید با مبلغ، مرجع و مدرک خصوصی ثبت و تأیید/رد آن توسط نقش مجاز audit شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/save-transfer-receipts.php](../../plugin/my-loan-request-plugin/includes/ajax/save-transfer-receipts.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)، [domains/documents.noeel.ir/public_html/src/Service/DocumentService.php](../../domains/documents.noeel.ir/public_html/src/Service/DocumentService.php)، [domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php](../../domains/panel.noeel.ir/public_html/src/Documents/DocumentsModule.php)

**شناسه‌های مرجع:** `ajax:mlr_save_transfer_receipts`

### FIN-006 — تسویه بانک با نوئل مستقل از پذیرنده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** بانک، مالی

**معیار پذیرش:** اعلام تسویه بانک روی وضعیت پذیرنده اثر نگذارد و پرونده غیرمجاز یا تکراری رد شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/bank-settlements.php](../../plugin/my-loan-request-plugin/includes/admin-pages/bank-settlements.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/bank-expert-actions.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/BankCycleService.php](../../domains/finance.noeel.ir/public_html/src/Service/BankCycleService.php)

**شناسه‌های مرجع:** `admin_page:mlr-bank-settlements`، `ajax:mlr_update_bank_settlement`

### FIN-007 — سیکل بانکی با حداکثر ۱۰۰ پرونده

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** بانک، مالی، مدیر

**معیار پذیرش:** ۱۰۰ شناسه یکتا پذیرفته و batch تکراری/نامعتبر رد شود؛ شکست projection به موفقیت کاذب تبدیل نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/bank-settlement-cycles.php](../../plugin/my-loan-request-plugin/includes/bank-settlement-cycles.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/BankCycleService.php](../../domains/finance.noeel.ir/public_html/src/Service/BankCycleService.php)، [domains/panel.noeel.ir/public_html/src/Finance/BankCyclesModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/BankCyclesModule.php)

**شناسه‌های مرجع:** `admin_page:mlr-bank-settlement-cycles`، `ajax:mlr_create_bank_settlement_cycle`

### FIN-008 — پرداخت تأمین‌کننده و سابقه آن

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی

**معیار پذیرش:** ثبت وضعیت پرداخت با actor و تاریخچه انجام و مجوز صرف مشاهده از ویرایش جدا باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/mali-requests.php](../../plugin/my-loan-request-plugin/includes/admin-pages/mali-requests.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

### FIN-009 — رفع مغایرت و انتقال shadow به مرجع مالی

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** مالی، مدیر

**معیار پذیرش:** عدد و وضعیت هر پرونده و سیکل میان مراجع تطبیق شود؛ اجرای import تکراری پرداخت یا عضو تکراری نسازد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/unsettled-requests.php](../../plugin/my-loan-request-plugin/includes/admin-pages/unsettled-requests.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/FinanceService.php](../../domains/finance.noeel.ir/public_html/src/Service/FinanceService.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

### FIN-010 — مشاهده سیکل‌های خود پذیرنده

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** پذیرنده

**معیار پذیرش:** پذیرنده فقط سیکل‌ها و رسیدهای مجاز خود را با جزئیات و جمع صحیح ببیند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/user-settlement-cycles.php](../../plugin/my-loan-request-plugin/includes/shortcodes/user-settlement-cycles.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)


## GreenPay

### PAY-001 — تنظیم محیط، نشانی‌ها و کلیدهای ارائه‌دهنده

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** کلیدها در تنظیم خصوصی مالک خود نگهداری و در HTML، لاگ یا بسته انتشار نمایش داده نشوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php](../../plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/greenpay/class-mlr-greenpay-api.php](../../plugin/my-loan-request-plugin/includes/greenpay/class-mlr-greenpay-api.php)، [plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php](../../plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php)، [plugin/my-loan-request-plugin/includes/admin-pages/sms-settings.php](../../plugin/my-loan-request-plugin/includes/admin-pages/sms-settings.php)، [plugin/my-loan-request-plugin/includes/ajax/acceptor-claim-applicant-request.php](../../plugin/my-loan-request-plugin/includes/ajax/acceptor-claim-applicant-request.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-search-acceptors.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-search-acceptors.php)، [plugin/my-loan-request-plugin/includes/shortcodes/acceptor-open-applicant-requests.php](../../plugin/my-loan-request-plugin/includes/shortcodes/acceptor-open-applicant-requests.php)، [plugin/my-loan-request-plugin/includes/sms-functions.php](../../plugin/my-loan-request-plugin/includes/sms-functions.php)

**شاهد سامانه مستقل:** [domains/integrations.noeel.ir/public_html/config/local.env.example.php](../../domains/integrations.noeel.ir/public_html/config/local.env.example.php)، [domains/finance.noeel.ir/public_html/config/local.env.example.php](../../domains/finance.noeel.ir/public_html/config/local.env.example.php)

**شناسه‌های مرجع:** `admin_page:mlr-api-settings`، `option:mlr_greenpay_settings`، `config_key:api_key`، `config_key:auth_base_url`، `config_key:environment`، `config_key:enabled`، `config_key:merchant_id`، `config_key:password`، `config_key:purchase_base_url`، `config_key:request_timeout`، `config_key:terminal_number`، `config_key:username`

### PAY-002 — تست اتصال و وضعیت آمادگی

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی، مدیر

**معیار پذیرش:** پاسخ واقعی آمادگی دریافت و خطای احراز یا ارائه‌دهنده با وضعیت موفق اشتباه نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/greenpay/class-mlr-greenpay-api.php](../../plugin/my-loan-request-plugin/includes/greenpay/class-mlr-greenpay-api.php)

**شاهد سامانه مستقل:** [domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

### PAY-003 — آغاز OTP، ورود و ارسال مجدد بدون از دست رفتن عملیات

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** مالی

**معیار پذیرش:** OTP به همان intent و مبلغ متصل باشد؛ تکرار کلیک و refresh، انتقال تازه ایجاد نکند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php](../../plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php](../../domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php)، [domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php](../../domains/panel.noeel.ir/public_html/src/Finance/FinanceModule.php)

**شناسه‌های مرجع:** `admin_page:mlr-greenpay-transactions`، `ajax:mlr_greenpay_start_otp_flow`، `ajax:mlr_greenpay_confirm_otp_ajax`، `ajax:mlr_greenpay_resend_otp_ajax`

### PAY-004 — انتقال، مرجع یکتا و جلوگیری از برداشت تکراری

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی

**معیار پذیرش:** برای یک سیکل فقط یک تلاش مجاز پایدار ثبت شود و intent و مرجع با مبلغ درخواست انتقال تطبیق کنند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php](../../plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php)، [plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php](../../plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php](../../domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php)

**شناسه‌های مرجع:** `admin_action:mlr_greenpay_admin_action`

### PAY-005 — نتیجه نامشخص و تطبیق دستی با شواهد

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** مالی، مدیر

**معیار پذیرش:** timeout به پرداخت‌نشده تبدیل نشود؛ بازبین مستقل با مرجع ارائه‌دهنده نتیجه را تعیین کند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php](../../plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php)، [plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php](../../plugin/my-loan-request-plugin/includes/admin-pages/greenpay-transactions.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php](../../domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php)

**شناسه‌های مرجع:** `ajax:mlr_greenpay_retry_failed_ajax`

### PAY-006 — صف برداشت خودکار بر اساس وضعیت پرونده

**وضعیت:** `gap` · **اولویت:** P1 · **نقش:** مالی، مدیر

**معیار پذیرش:** زمان و شرط برداشت خودکار افزونه با سیاست تأیید و مدل پرداخت جدید صریحاً تطبیق داده شود؛ خودکارسازی بدون این تصمیم فعال نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php](../../plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php](../../domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php)

**شناسه‌های مرجع:** `config_key:auto_debit_on_docs_approved`

### PAY-007 — mapping کیف پول، ریال و زمان ارسال

**وضعیت:** `partial` · **اولویت:** P0 · **نقش:** مالی، مدیر

**معیار پذیرش:** شماره کیف معتبر برای همان متقاضی، مبلغ دقیق ریال و SendTime تازه تهران با قرارداد رسمی ارائه‌دهنده آزمایش شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php](../../plugin/my-loan-request-plugin/includes/greenpay/greenpay-service.php)

**شاهد سامانه مستقل:** [domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php](../../domains/finance.noeel.ir/public_html/src/Service/GreenpayTransferService.php)، [domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Greenpay.php)

**شناسه‌های مرجع:** `config_key:from_pocket_number`، `config_key:to_pocket_number`، `config_key:otp_time_buffer`، `config_key:provider_time_shift_seconds`


## ارتباطات

### MSG-001 — پیام پرونده بین شرکت‌کنندگان

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** متقاضی، پذیرنده، عملیات

**معیار پذیرش:** پیام و پیوست به همان پرونده متصل و برای شرکت‌کننده مجاز دیده شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/add-request-message.php](../../plugin/my-loan-request-plugin/includes/ajax/add-request-message.php)، [plugin/my-loan-request-plugin/includes/ajax/get-request-messages.php](../../plugin/my-loan-request-plugin/includes/ajax/get-request-messages.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-add-request-message.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-add-request-message.php)، [plugin/my-loan-request-plugin/includes/ajax/applicant-get-request-messages.php](../../plugin/my-loan-request-plugin/includes/ajax/applicant-get-request-messages.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php)، [domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php](../../domains/panel.noeel.ir/public_html/src/Applicant/ApplicantModule.php)

**شناسه‌های مرجع:** `ajax:mlr_add_request_message`، `ajax:mlr_get_request_messages`، `ajax:mlr_applicant_add_request_message`، `ajax:mlr_applicant_get_request_messages`

### MSG-002 — یادداشت داخلی، پیوست و تاریخچه ویرایش

**وضعیت:** `implemented_unverified` · **اولویت:** P0 · **نقش:** عملیات، بانک، مدیر

**معیار پذیرش:** ویرایش همزمان از گم‌شدن یادداشت جلوگیری کند و متن داخلی برای متقاضی و پذیرنده افشا نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/add-comment.php](../../plugin/my-loan-request-plugin/includes/ajax/add-comment.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php](../../domains/loans.noeel.ir/public_html/src/Service/CaseWorkflowService.php)، [domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php](../../domains/panel.noeel.ir/public_html/src/Loans/LoansModule.php)

**شناسه‌های مرجع:** `ajax:mlr_add_comment`

### MSG-003 — مرکز اعلان و خوانده‌شدن

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر، عملیات

**معیار پذیرش:** اعلان واقعی رویداد، وضعیت خوانده‌شدن، شمارنده و دسترسی شخصی داشته باشد؛ کارت وضعیت جای آن حساب نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/admin-notifications.php](../../plugin/my-loan-request-plugin/includes/ajax/admin-notifications.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php](../../domains/loans.noeel.ir/public_html/src/Repository/PdoLoanRepository.php)، [domains/panel.noeel.ir/public_html/src/Acceptor/AcceptorModule.php](../../domains/panel.noeel.ir/public_html/src/Acceptor/AcceptorModule.php)

**شناسه‌های مرجع:** `ajax:mlr_get_admin_notifications`، `ajax:mlr_mark_notifications_read`

### MSG-004 — پیامک تغییر وضعیت و گیرنده‌های قابل تنظیم

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر

**معیار پذیرش:** برای هر رویداد، الگو و گیرنده پذیرنده/متقاضی تنظیم و ارسال موفق/ناموفق و retry بدون تکرار ثبت شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/sms-functions.php](../../plugin/my-loan-request-plugin/includes/sms-functions.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)، [plugin/my-loan-request-plugin/includes/admin-pages/sms-settings.php](../../plugin/my-loan-request-plugin/includes/admin-pages/sms-settings.php)، [plugin/my-loan-request-plugin/includes/ajax/cooperation-otp-actions.php](../../plugin/my-loan-request-plugin/includes/ajax/cooperation-otp-actions.php)، [plugin/my-loan-request-plugin/includes/loan-contract-signing.php](../../plugin/my-loan-request-plugin/includes/loan-contract-signing.php)

**شاهد سامانه مستقل:** [domains/integrations.noeel.ir/public_html/src/Provider/Sms.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Sms.php)

**شناسه‌های مرجع:** `admin_page:mlr-sms-settings`، `option:mlr_sms_settings`، `config_key:bodyId`، `plan_setting:bodyId`، `config_key:send_to_acceptor`، `config_key:send_to_applicant`، `config_key:var_0`، `config_key:var_1`، `config_key:var_2`

### MSG-005 — اعتبار پیامک و گزارش خطای ارسال

**وضعیت:** `partial` · **اولویت:** P2 · **نقش:** مدیر

**معیار پذیرش:** اعتبار واقعی ارائه‌دهنده و تاریخچه خطای بدون افشای رمز از پنل مدیریت قابل بررسی باشد.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/ajax/get-sms-credit.php](../../plugin/my-loan-request-plugin/includes/ajax/get-sms-credit.php)، [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/integrations.noeel.ir/public_html/src/Provider/Sms.php](../../domains/integrations.noeel.ir/public_html/src/Provider/Sms.php)

**شناسه‌های مرجع:** `admin_page:mlr-log-viewer`، `ajax:mlr_get_sms_credit`


## داشبورد و خروجی

### REPORT-001 — آمار دقیق پذیرنده و متقاضی بیش از ۱۰۰۰ پرونده

**وضعیت:** `verified_local` · **اولویت:** P0 · **نقش:** پذیرنده، متقاضی

**معیار پذیرش:** داده ساختگی ۱۲۰۹ پرونده، scope و deny، مرز ماه شمسی، مبلغ دقیق و خطای سرویس در تست‌ها کنترل شوند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/user-stats.php](../../plugin/my-loan-request-plugin/includes/shortcodes/user-stats.php)، [plugin/my-loan-request-plugin/includes/shortcodes/applicant-dashboard.php](../../plugin/my-loan-request-plugin/includes/shortcodes/applicant-dashboard.php)

**شاهد سامانه مستقل:** [domains/loans.noeel.ir/public_html/tests/dashboard-summary.php](../../domains/loans.noeel.ir/public_html/tests/dashboard-summary.php)، [domains/panel.noeel.ir/public_html/tests/dashboard-summary.php](../../domains/panel.noeel.ir/public_html/tests/dashboard-summary.php)

**شناسه‌های مرجع:** `shortcode:mlr_user_stats`، `shortcode:mlr_applicant_dashboard`

### REPORT-002 — گزارش مدیریتی و تاریخی

**وضعیت:** `implemented_unverified` · **اولویت:** P1 · **نقش:** مدیر، مالی

**معیار پذیرش:** آمار فقط از منابع مجاز و بازه مشخص بیاید؛ منبع ناقص با صفر پنهان نشود و خروجی ناقص مالی مسدود شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Reports/ReportsModule.php](../../domains/panel.noeel.ir/public_html/src/Reports/ReportsModule.php)، [domains/panel.noeel.ir/public_html/src/Reports/HistoricalReportsModule.php](../../domains/panel.noeel.ir/public_html/src/Reports/HistoricalReportsModule.php)

### REPORT-003 — برابری ستون‌ها و فیلترهای Excel

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** مدیر، بانک، مالی

**معیار پذیرش:** ستون‌ها و فیلتر و نوع سلول هر خروجی با افزونه تطبیق شود؛ نیاز XLSX از CSV قابل بازشدن در Excel جدا ثبت شود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Reports/ReportsModule.php](../../domains/panel.noeel.ir/public_html/src/Reports/ReportsModule.php)، [domains/panel.noeel.ir/public_html/src/Bank/BankModule.php](../../domains/panel.noeel.ir/public_html/src/Bank/BankModule.php)

### REPORT-004 — خروجی کامل پرونده و PDF اعتبارسنجی

**وضعیت:** `partial` · **اولویت:** P1 · **نقش:** عملیات، بانک

**معیار پذیرش:** خروجی پرونده، مدارک و گزارش اعتبارسنجی کامل و مجاز باشد؛ PDF قرارداد به‌تنهایی جای آن پذیرفته نشود.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Pdf/ContractPdfRenderer.php](../../domains/documents.noeel.ir/public_html/src/Pdf/ContractPdfRenderer.php)

### REPORT-005 — فاکتور، اصلاح و چاپ

**وضعیت:** `gap` · **اولویت:** P1 · **نقش:** پذیرنده، عملیات

**معیار پذیرش:** ویرایش اقلام و جمع و چاپ فاکتور با نسخه و مجوز درست کار کند؛ صرف بارگذاری فایل invoice معادل این فرایند نیست.

**شاهد افزونه:** [plugin/my-loan-request-plugin/includes/shortcodes/invoice.php](../../plugin/my-loan-request-plugin/includes/shortcodes/invoice.php)، [plugin/my-loan-request-plugin/includes/ajax/update-invoice.php](../../plugin/my-loan-request-plugin/includes/ajax/update-invoice.php)

**شاهد سامانه مستقل:** [domains/documents.noeel.ir/public_html/src/Domain/DocumentCatalog.php](../../domains/documents.noeel.ir/public_html/src/Domain/DocumentCatalog.php)

**شناسه‌های مرجع:** `shortcode:mlr_invoice`، `ajax:mlr_update_invoice`

### REPORT-006 — نصب و به‌روزرسانی مستقل و حفاظت تنظیمات

**وضعیت:** `platform_replacement` · **اولویت:** P0 · **نقش:** مدیر

**معیار پذیرش:** بسته معتبر نصب و بسته دستکاری‌شده رد شود؛ تنظیمات نصب و فایل‌های خصوصی داخل بسته نباشند.

**شاهد افزونه:** [plugin/my-loan-request-plugin/my-loan-request-plugin.php](../../plugin/my-loan-request-plugin/my-loan-request-plugin.php)

**شاهد سامانه مستقل:** [domains/panel.noeel.ir/public_html/src/Update/UpdateTool.php](../../domains/panel.noeel.ir/public_html/src/Update/UpdateTool.php)، [domains/panel.noeel.ir/public_html/src/Update/PackageIntegrity.php](../../domains/panel.noeel.ir/public_html/src/Update/PackageIntegrity.php)

## موارد فنی که عیناً منتقل نمی‌شوند

- نشان نسخه schema و migration یک‌باره وردپرس؛ در سامانه مستقل با migrationهای نسخه‌دار و بدون بازاجرای اصلاح داده جایگزین می‌شود. شناسه‌ها: `option:mlr_bank_cycles_schema`، `option:mlr_db_version`، `option:mlr_greenpay_db_version`، `option:mlr_greenpay_eligibility_migrated_1_1`، `option:mlr_hami_plus_contract_84653_done`، `option:mlr_hami_plus_contract_header_84655_done`، `option:mlr_hami_plus_contract_isolation_84676_done`، `option:mlr_hami_plus_legal_details_84659_done`، `option:mlr_hami_retirees_contract_84668_done`، `option:mlr_hami_retirees_contract_84674_done`
- snapshot پایداری تنظیمات وردپرس است؛ حفاظت و بازیابی تنظیم خصوصی سرویس جایگزین آن است و مقدار رمز کپی نمی‌شود. شناسه‌ها: `option:mlr_api_settings_persistent_backup`
- ورود دوم ابزار مخفی، به‌عنوان رمز و نشست مستقل مهاجرت نمی‌کند؛ نیاز تجاری اصلاحات در CASE-011 با Identity و audit تعیین تکلیف می‌شود. شناسه‌ها: `option:mlr_secret_editor_pass_hash`، `option:mlr_secret_editor_session`، `option:mlr_secret_editor_user`
- گزینه سرویس دیگر وردپرس فقط در fallback اتصال بررسی می‌شود؛ انتقال آن بدون قرارداد رسمی پرداخت در این بسته مجاز نیست. شناسه‌ها: `option:woocommerce_bki_wallet_settings`
- کلید منشأ بارگذاری تنظیمات است و گزینه کسب‌وکار طرح محسوب نمی‌شود. شناسه‌ها: `plan_setting:_source`، `config_key:_source`
- bodyId در بافت پیامک قرارداد خوانده شده و تنظیم مالی طرح نیست؛ در MSG-004 پوشش دارد. شناسه‌ها: `plan_setting:bodyId`
- گزینه‌های bypass و OTP تستی، قابلیت قابل انتقال به production نیستند؛ فقط fixture محیط تست باید آن‌ها را جایگزین کند. شناسه‌ها: `config_key:test_otp`، `config_key:test_profile_1023`، `config_key:test_skip_otp_request`

فهرست تمام فیلدهای HTML کاندید، نام hookها و محل دقیق کد در [فهرست مرجع](reference-inventory.json) و داده قابل پردازش ماتریس در [feature-matrix.json](feature-matrix.json) است. فیلدهای HTML شامل فیلدهای فنی مانند nonce نیز هستند و به‌تنهایی گزینه محصول محسوب نمی‌شوند.
