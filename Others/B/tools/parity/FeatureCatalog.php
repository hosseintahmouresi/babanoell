<?php
declare(strict_types=1);

namespace Noel\Parity;

use RuntimeException;

/** Reviewed product capabilities; generated documents derive from this catalog. */
final class FeatureCatalog
{
    public static function build(array $inventory): array
    {
        $features=[];
        $paths=static function(string $values):array{
            if($values==='')return[];$out=[];
            foreach(explode('|',$values)as$value){[$service,$path]=explode(':',$value,2);$out[]='domains/'.$service.'.noeel.ir/public_html/'.$path;}
            return$out;
        };
        $add=static function(string$id,string$area,string$title,string$roles,string$status,string$priority,string$legacy,string$current,string$acceptance)use(&$features,$paths):void{
            $features[$id]=['id'=>$id,'area'=>$area,'capability'=>$title,'roles'=>explode('|',$roles),'status'=>$status,'priority'=>$priority,
                'legacy_evidence'=>['plugin/my-loan-request-plugin/'.$legacy],'current_evidence'=>$paths($current),'acceptance'=>$acceptance,'reference_ids'=>[]];
        };
        $main='my-loan-request-plugin.php';
        $plans='includes/admin-pages/installment-plans.php';
        $loanUi='panel:src/Loans/LoansModule.php';
        $request='loans:src/Service/RequestService.php';
        $planCode='loans:src/Service/PlanService.php|loans:src/Domain/PlanSettingsValidator.php';
        $rules='loans:src/Domain/PlanRules.php';
        $workflow='loans:src/Service/WorkflowService.php|loans:src/Domain/StatusMachine.php';
        $documents='documents:src/Service/DocumentService.php|panel:src/Documents/DocumentsModule.php';
        $partners='partners:src/Service/PartnerService.php|panel:src/Partners/PartnersModule.php';
        $contracts='partners:src/Contract/ContractService.php|panel:src/Contracts/ContractsModule.php';
        $finance='finance:src/Service/FinanceService.php|panel:src/Finance/FinanceModule.php';
        $greenpay='finance:src/Service/GreenpayTransferService.php|integrations:src/Provider/Greenpay.php';

        $add('AUTH-001','هویت و دسترسی','ورود، خروج و تمدید نشست','همه نقش‌ها','platform_replacement','P0',$main,'identity:src/App/Routes.php|panel:src/Auth/PanelSession.php','ورود معتبر نشست ایجاد کند؛ رمز غلط رد شود و خروج دسترسی نشست قبلی را باطل کند.');
        $add('AUTH-002','هویت و دسترسی','تفکیک نقش پذیرنده، متقاضی، بانک، عملیات و مالی','مدیر','implemented_unverified','P0',$main,'identity:src/Administration/UserDirectory.php|panel:src/Users/UsersModule.php','هر نقش فقط منو و عملیات مجاز خود را داشته باشد و فراخوانی مستقیم API نیز مجوز را کنترل کند.');
        $add('AUTH-003','هویت و دسترسی','دسترسی مالک، کارشناس ارجاع‌شده و مدیر به پرونده','همه نقش‌ها','implemented_unverified','P0','includes/functions.php','loans:src/Security/RequestAccessPolicy.php','دو کاربر با پرونده مجزا نتوانند جزئیات، مدارک یا پیام یکدیگر را دریافت کنند؛ deny صریح رعایت شود.');
        $add('AUTH-004','هویت و دسترسی','اتصال پذیرنده به صفحه فروشنده و جست‌وجوی فروشندگان','مدیر|پذیرنده','partial','P1',$main,$partners,'جست‌وجو و اتصال پروفایل پذیرنده به مرجع فروشنده، با نگاشت داده قدیمی و نمایش مقصد، آزمایش شود.');
        $add('AUTH-005','هویت و دسترسی','جایگزینی ورود و تنظیمات مخصوص وردپرس با هویت مستقل','همه نقش‌ها','platform_replacement','P1',$main,'identity:src/Sso/UserPortal.php|panel:src/Sso/UserBroker.php','ورود یکپارچه، انقضای مجوز و خروج بدون نیاز به نقش یا کوکی وردپرس کار کند.');

        $add('PLAN-001','طرح‌ها','ایجاد و ویرایش طرح بازاری و لیزینگی','مدیر','implemented_unverified','P0',$plans,$planCode.'|'.$loanUi,'طرح معتبر ذخیره شود و تنظیمات نامعتبر قبل از انتشار با خطای مشخص رد شوند.');
        $add('PLAN-002','طرح‌ها','فعال، غیرفعال و بایگانی‌کردن طرح','مدیر','implemented_unverified','P1',$plans,$planCode,'طرح غیرفعال در ثبت جدید قابل انتخاب نباشد؛ پرونده قدیمی به نسخه قبلی دسترسی داشته باشد.');
        $add('PLAN-003','طرح‌ها','تکثیر طرح و بازبینی پیش از انتشار','مدیر','implemented_unverified','P1',$plans,$loanUi.'|loans:src/Repository/PdoLoanRepository.php','کپی شناسه تازه و وضعیت پیش‌نویس داشته باشد و تمام تنظیمات مالی و مدارک حفظ شوند.');
        $add('PLAN-004','طرح‌ها','ترتیب نمایش طرح‌ها','مدیر','implemented_unverified','P2',$plans,$loanUi,'ترتیب ثبت‌شده در انتخاب طرح پذیرنده، متقاضی و محاسبه‌گر یکسان دیده شود.');
        $add('PLAN-005','طرح‌ها','حداقل و حداکثر مبلغ','مدیر|پذیرنده|متقاضی','implemented_unverified','P0',$plans,$planCode,'مبلغ برابر حداقل/حداکثر پذیرفته و مبلغ خارج از بازه هم در پیش‌نمایش و هم ثبت پرونده رد شود.');
        $add('PLAN-006','طرح‌ها','نرخ ماهانه ثابت و پیش‌پرداخت طرح بازاری','مدیر','implemented_unverified','P0','includes/loan-calculations.php','loans:src/Calculation/MarketLoanCalculator.php','اقساط، پیش‌پرداخت، سود و جمع پرداخت با خروجی مرجع در نرخ صفر و نرخ اعشاری برابر باشد.');
        $add('PLAN-007','طرح‌ها','نرخ اسمی، مؤثر و سهم اعتبار لیزینگ','مدیر','implemented_unverified','P0','includes/loan-calculations.php','loans:src/Calculation/LeasingLoanCalculator.php','مبلغ اعتبار، اقساط و خالص واریز برای ترکیب نرخ‌ها و سهم اعتبار با مرجع تطبیق کند.');
        $add('PLAN-008','طرح‌ها','هزینه تأمین‌کننده، واسط، نوئل و بیمه','مدیر','implemented_unverified','P0','includes/loan-calculations.php','loans:src/Calculation/MarketLoanCalculator.php|loans:src/Calculation/LeasingLoanCalculator.php','هر درصد مستقل و ترکیب آن‌ها روی خروجی نهایی طبق محاسبه مرجع اثر کند و دوبار کسر نشود.');
        $add('PLAN-009','طرح‌ها','کمیسیون پذیرنده و جایگزینی مجاز آن','مدیر|پذیرنده','implemented_unverified','P0','includes/loan-calculations.php','loans:src/Service/CalculationService.php','کمیسیون پیش‌فرض و override مجاز مقایسه شوند؛ کاربر فاقد مجوز نتواند override تحمیل کند.');
        $add('PLAN-010','طرح‌ها','کسورات تکمیلی، مبلغ ثابت و مالیات','مدیر','implemented_unverified','P0','includes/loan-calculations.php',$planCode,'کسورات درصدی و ثابت و VAT در بازاری و لیزینگی، با ریال و گردکردن یکسان با مرجع محاسبه شوند.');
        $add('PLAN-011','طرح‌ها','درصد و مبلغ چک تضمین','مدیر|عملیات','implemented_unverified','P0','includes/loan-calculations.php',$planCode,'اصل و جمع مبلغ چک ضمانت برای هر نوع طرح و تعداد قسط با داده مرجع برابر باشد.');
        $add('PLAN-012','طرح‌ها','تعداد اقساط و فاصله سررسید','مدیر|پذیرنده|متقاضی','implemented_unverified','P0',$plans,'loans:src/Domain/PlanSettingsValidator.php|loans:src/Domain/ScheduleGenerator.php','فقط اقساط فعال انتخاب شوند؛ فاصله نامجاز رد شود و جمع جدول اقساط با کل پرداخت برابر بماند.');
        $add('PLAN-013','طرح‌ها','محل نمایش طرح و انتخاب‌گر محاسبه‌گر','مدیر','partial','P1',$plans,$rules.'|'.$loanUi,'نمایش جداگانه در فرم پذیرنده، متقاضی و محاسبه‌گر و حالت انتخاب‌گر تنظیم‌شده مرجع تطبیق شود.');
        $add('PLAN-014','طرح‌ها','فعال‌بودن طرح برای پذیرندگان مشخص','مدیر','implemented_unverified','P1',$plans,$rules.'|'.$partners,'پذیرنده خارج از allowlist نتواند با ارسال مستقیم شناسه طرح، پرونده بسازد.');
        $add('PLAN-015','طرح‌ها','الزام اعتبارسنجی و مسدودکردن مراحل حساس','مدیر|بانک','implemented_unverified','P0',$plans,'loans:src/Domain/CreditValidationPolicy.php','برای طرح الزامی، نتیجه pending یا failed نتواند تأیید بانکی یا اعطا را عبور دهد.');
        $add('PLAN-016','طرح‌ها','مدارک لازم وابسته به شغل','مدیر|متقاضی|پذیرنده','implemented_unverified','P1','includes/occupation-documents.php',$rules,'با تغییر شغل، مدارک لازم درست نمایش داده شود و snapshot پرونده قدیمی با تغییر طرح عوض نشود.');
        $add('PLAN-017','طرح‌ها','فعال‌بودن تصاویر چک و توضیح هر مدرک','مدیر','partial','P1',$plans,$rules.'|panel:src/Documents/DocumentsModule.php','تصاویر چک، متن راهنمای هر مدرک و الزام آن در UI و کنترل سرور با طرح مرجع یکسان باشد.');
        $add('PLAN-018','طرح‌ها','شرایط طرح و فایل‌های قابل دانلود','مدیر|پذیرنده|متقاضی','partial','P1',$plans,$planCode,'شرایط و فایل راهنما با دسترسی صحیح در صفحه انتخاب و جزئیات طرح قابل مشاهده/دریافت باشند.');
        $add('PLAN-019','طرح‌ها','نسخه ثابت طرح و نتیجه محاسبه در پرونده','مدیر|عملیات','implemented_unverified','P0',$plans,'loans:src/Service/RequestService.php|loans:src/Repository/PdoLoanRepository.php','پس از تغییر نرخ یا متن طرح، مبلغ و تعهد و مدارک پرونده قبلی بدون تغییر بماند.');

        $add('CALC-001','محاسبه‌گر','محاسبه اقساط برای پذیرنده، متقاضی و مدیر','مدیر|پذیرنده|متقاضی','implemented_unverified','P0','includes/shortcodes/loan-calculator.php','loans:src/Service/CalculationService.php|'.$loanUi,'یک ورودی یکسان در سه پنل خروجی یکسان بدهد و مقدار مبلغ از مرورگر قابل جعل نباشد.');
        $add('CALC-002','محاسبه‌گر','برابری محاسبات و قواعد گردکردن با افزونه','مدیر|مالی','partial','P0','includes/loan-calculations.php','loans:tests/fixtures/golden-calculations.json|loans:tests/run.php','داده مرجع شامل نرخ صفر، اقساط مرزی، کسورات ترکیبی و مبالغ بزرگ، تمام کلیدهای خروجی را پوشش دهد.');

        $add('CASE-001','پرونده','ثبت درخواست توسط پذیرنده','پذیرنده','implemented_unverified','P0','includes/shortcodes/loan-request-form.php','panel:src/Acceptor/AcceptorModule.php|'.$request,'پذیرنده طرح مجاز را انتخاب، اطلاعات معتبر را ثبت و شناسه پرونده قابل پیگیری دریافت کند.');
        $add('CASE-002','پرونده','ثبت مستقیم توسط متقاضی','متقاضی','implemented_unverified','P0','includes/shortcodes/applicant-loan-request-form.php','panel:src/Applicant/ApplicantModule.php|'.$request,'مالک متقاضی از نشست تعیین شود و ارسال applicant_user_id دیگر از مرورگر مالک پرونده را تغییر ندهد.');
        $add('CASE-003','پرونده','فیلدهای هویتی، نشانی و شغل','متقاضی|پذیرنده|عملیات','implemented_unverified','P0','includes/ajax/submit-loan-request.php','loans:src/Domain/InputValidator.php|'.$loanUi,'تمام فیلدهای اجباری، کد ملی، موبایل، تاریخ تولد و ارقام فارسی در ثبت و اصلاح بررسی شوند.');
        $add('CASE-004','پرونده','سفارش چندقلمی و کنترل جمع سفارش','متقاضی|پذیرنده','partial','P1','includes/shortcodes/loan-request-form.php','loans:src/Domain/InputValidator.php|panel:src/Applicant/ApplicantModule.php','چند قلم با تعداد و قیمت مستقل ثبت شوند؛ جمع اقلام با مبلغ سفارش و مبلغ درخواست ناسازگار نباشد.');
        $add('CASE-005','پرونده','پیش‌نویس، ویرایش و ارسال مجدد نقص','متقاضی|پذیرنده','implemented_unverified','P0','includes/shortcodes/edit-requests.php',$request.'|'.$loanUi,'پیش‌نویس ناقص قابل ذخیره باشد؛ ارسال نهایی کامل کنترل شود و پرونده اعطاشده از مسیر ویرایش عمومی تغییر نکند.');
        $add('CASE-006','پرونده','فهرست، جست‌وجو و فیلتر وضعیت پرونده','همه نقش‌ها','implemented_unverified','P1','includes/shortcodes/user-loan-requests.php','loans:src/Repository/PdoLoanRepository.php|'.$loanUi,'فیلترها و صفحه‌بندی با scope کاربر اعمال شوند و شمارش کل از مجموعه مجاز باشد.');
        $add('CASE-007','پرونده','جزئیات پرونده و اقدامات متناسب با نقش','همه نقش‌ها','implemented_unverified','P0','includes/ajax/get-request-details.php',$loanUi.'|loans:public/index.php','جزئیات، مدارک و دکمه اقدام برای مالک و بانک و مدیر درست باشد؛ اقدام پنهان با API نیز محدود شود.');
        $add('CASE-008','پرونده','ضامن و هویت مستقل هر ضامن','متقاضی|پذیرنده|عملیات','implemented_unverified','P0','includes/ajax/save-guarantor-info.php','loans:src/Domain/InputValidator.php|loans:src/Repository/PdoLoanRepository.php','دو ضامن با شناسه ثابت و مدارک جدا ثبت شوند؛ شناسه ضامن پرونده دیگر قابل استفاده نباشد.');
        $add('CASE-009','پرونده','شناسه یکتا و جلوگیری از ثبت تکراری','همه نقش‌ها','partial','P0','includes/request-id-sequence.php',$request,'ارسال تکراری یک عملیات، پرونده تازه نسازد؛ نیاز تجاری شماره گام‌دار افزونه جدا از شناسه داخلی تعیین تکلیف شود.');
        $add('CASE-010','پرونده','اصلاح مدیریتی اطلاعات و سابقه تغییر','مدیر','implemented_unverified','P0','includes/admin-pages/record-corrections.php','loans:src/Repository/PdoLoanRepository.php|'.$loanUi,'اصلاح با دلیل و نسخه رکورد انجام شود؛ مبلغ، امضا و سیکل تسویه با این ابزار تغییر نکنند.');
        $add('CASE-011','پرونده','ویرایش اضطراری محدود و جایگزینی ابزار مخفی قدیمی','مدیر','partial','P1','includes/secret-editor/mlr-secret-editor.php',$loanUi,'نیازهای مجاز ابزار قدیمی به اصلاحات دارای مجوز و audit نگاشت شوند؛ حذف پرونده مالی بدون سیاست پذیرفته نشود.');

        $add('MARKET-001','بازار پذیرندگان','انتخاب مستقیم پذیرنده و جست‌وجوی آن','متقاضی|مدیر','implemented_unverified','P1','includes/ajax/applicant-search-acceptors.php',$partners.'|panel:src/Applicant/ApplicantModule.php','پذیرنده معتبر و فعال انتخاب و محدودیت طرح و عضویت کنترل شود.');
        $add('MARKET-002','بازار پذیرندگان','نمایش درخواست باز و claim اتمیک','پذیرنده','partial','P0','includes/shortcodes/acceptor-open-applicant-requests.php',$partners.'|loans:src/Repository/PdoLoanRepository.php','دو پذیرنده همزمان یک پرونده را claim کنند؛ فقط یکی موفق شود و داده خصوصی پیش از claim نمایش داده نشود.');
        $add('MARKET-003','بازار پذیرندگان','ساخت و مصرف لینک دعوت پذیرنده','پذیرنده|متقاضی','partial','P1','includes/shortcodes/acceptor-invitation-link.php','partners:src/Repository/PdoPartnerRepository.php|partners:public/index.php','پذیرنده لینک بسازد؛ متقاضی با لینک معتبر وارد شود و انقضا و مالکیت و مصرف لینک کنترل شوند.');
        $add('MARKET-004','بازار پذیرندگان','تنظیم دسته، شهر و محدوده کشور','مدیر','gap','P1',$main,$partners,'فیلتر دسته فعالیت و شهر و سیاست سراسر کشور، روی پیشنهاد و مشاهده پرونده‌ها طبق تنظیم مدیر اثر کند.');
        $add('MARKET-005','بازار پذیرندگان','قفل دعوت، نمایش کارت claim شده و مهلت آن','مدیر|پذیرنده','partial','P1',$main,'partners:src/Repository/PdoPartnerRepository.php','انقضای قفل، override مجاز و مهلت نمایش پرونده claim شده با ساعت سرور و بدون تصاحب مجدد آزمایش شوند.');

        $add('FLOW-001','گردش پرونده','بررسی، نقص، رد و تأیید کارشناسی','عملیات|بانک','implemented_unverified','P0','includes/admin-pages/loan-requests.php',$workflow,'انتقال نامجاز رد، علت رد/نقص اجباری و تمام انتقال‌ها دارای رویداد و تاریخچه باشند.');
        $add('FLOW-002','گردش پرونده','ارجاع به کارشناس بانک و عملیات','عملیات|مدیر','implemented_unverified','P0','includes/ajax/bank-expert-actions.php','loans:src/Service/CaseWorkflowService.php|'.$loanUi,'ارجاع فقط به کاربر مناسب انجام شود و دسترسی کارشناس قدیمی پس از تغییر ارجاع مطابق سیاست به‌روز شود.');
        $add('FLOW-003','گردش پرونده','کاربرد کارتابل عملیات و مالی','عملیات|مالی','implemented_unverified','P1','includes/admin-pages/amaliat-operations.php',$loanUi.'|'.$finance,'هر کارتابل فقط پرونده و اقدام مرتبط نقش را با فیلتر و زمان پاسخ قابل قبول نشان دهد.');
        $add('FLOW-004','گردش پرونده','دریافت اصل مدارک و ثبت زمان','عملیات','implemented_unverified','P1','includes/ajax/update-document-receipt-status.php','loans:src/Service/CaseWorkflowService.php','ثبت و بازگرداندن وضعیت دریافت مدارک، تاریخ و علت و actor را حفظ کند.');
        $add('FLOW-005','گردش پرونده','تکمیل و تأیید مدارک قبل از اعطا','عملیات|بانک','implemented_unverified','P0','includes/shortcodes/complete-request.php',$workflow.'|documents:src/Domain/DocumentCompletion.php','مدرک الزامیِ ردشده یا جایگزین تأییدنشده، اعطا را مسدود کند؛ تکمیل موفق انتقال مجاز را باز کند.');
        $add('FLOW-006','گردش پرونده','ثبت اعطا و شماره وام و قرارداد','بانک|عملیات','implemented_unverified','P0','includes/admin-pages/granted-requests.php','loans:src/Service/CaseWorkflowService.php','اعطا با مبلغ و تاریخ معتبر ثبت و سابقه آن حفظ شود؛ ثبت دوباره اثر تکراری مالی نداشته باشد.');
        $add('FLOW-007','گردش پرونده','وظایف انسانی، صف و SLA','عملیات|مدیر','implemented_unverified','P1','includes/admin-pages/amaliat-operations.php','loans:src/Workflow/TaskService.php','وظیفه برای مرحله مناسب ایجاد، قابل claim/ارجاع باشد و اجرای دوره‌ای SLA تأخیر را ثبت کند.');

        $add('BANK-001','بانک و اعتبار','کارتابل ارجاعی بانک و کارتابل همه پرونده‌ها','بانک','implemented_unverified','P0','includes/shortcodes/bank-expert-dashboard.php','panel:src/Bank/BankModule.php|loans:src/Service/BankCreditService.php','بانک فقط پرونده‌های مجاز خود را ببیند و تب‌ها و شمارش‌ها با وضعیت واقعی تطبیق کنند.');
        $add('BANK-002','بانک و اعتبار','کارتابل تکمیل، تأیید مدارک و اعطاشده','بانک','implemented_unverified','P1','includes/shortcodes/bank-documents-completion-dashboard.php','panel:src/Bank/BankModule.php','فیلتر هر مرحله، همان مجموعه افزونه را با کنترل رکوردی نشان دهد.');
        $add('BANK-003','بانک و اعتبار','نظر بانک و یادداشت کارشناسی','بانک|عملیات','implemented_unverified','P0','includes/ajax/bank-expert-actions.php','loans:src/Service/CaseWorkflowService.php|panel:src/Bank/BankModule.php','نتیجه بررسی، دلیل و یادداشت با actor ثبت و اطلاعات داخلی به متقاضی ارسال نشود.');
        $add('BANK-004','بانک و اعتبار','تطبیق شاهکار','بانک|عملیات','implemented_unverified','P0',$main,'loans:src/Service/ProviderVerificationService.php|integrations:src/Provider/Shahkar.php','شماره و کد ملی معتبر با پاسخ واقعی تطبیق داده شوند؛ خطا یا عدم تطبیق به verified تبدیل نشود.');
        $add('BANK-005','بانک و اعتبار','درخواست اعتبار و تأیید OTP','متقاضی|بانک','partial','P0','includes/functions.php','loans:src/Service/ProviderVerificationService.php|integrations:src/Provider/Credit.php','OTP صحیح و غلط و منقضی آزمایش شوند؛ تأیید OTP به‌تنهایی تأیید اعتبار محسوب نشود.');
        $add('BANK-006','بانک و اعتبار','پیگیری نتیجه، دریافت و اتصال گزارش اعتبار','بانک|عملیات','partial','P0','includes/functions.php','loans:src/Service/ProviderVerificationService.php|integrations:src/Provider/Credit.php','نتیجه نهایی ارائه‌دهنده در پرونده ثبت، گزارش در مدارک خصوصی ذخیره و حالت pending تعیین تکلیف شود.');
        $add('BANK-007','بانک و اعتبار','خروجی پرونده‌های کارشناس بانک','بانک','implemented_unverified','P1','includes/ajax/bank-expert-actions.php','panel:src/Bank/BankModule.php|panel:src/Bank/SpreadsheetSafeCell.php','خروجی فقط پرونده مجاز با همان فیلترها باشد و سلول خطرناک به فرمول اجرایی تبدیل نشود.');

        $add('DOC-001','مدارک','بارگذاری، پیش‌نمایش و دانلود خصوصی','همه نقش‌ها','implemented_unverified','P0','includes/document-upload-service.php',$documents,'فایل مجاز ذخیره و فقط با دسترسی معتبر دریافت شود؛ مسیر فیزیکی و لینک مستقیم عمومی افشا نشود.');
        $add('DOC-002','مدارک','جایگزینی و حفظ نسخه قبلی فایل','متقاضی|پذیرنده|عملیات','implemented_unverified','P0','includes/ajax/upload-additional-docs.php',$documents,'جایگزینی، نسخه قبلی و audit را حفظ کند و تأیید قبلی به نسخه جدید منتقل نشود.');
        $add('DOC-003','مدارک','آپلود قطعه‌ای و بازیابی قطع بارگذاری','همه نقش‌ها','partial','P1','includes/ajax/upload-chunk.php','documents:src/Domain/UploadValidator.php|panel:src/Documents/DocumentsModule.php','فایل بزرگ با قطعه‌های نامرتب/تکراری و قطع ارتباط، بدون ساخت فایل ناقص و بدون عبور از سقف حجم مدیریت شود.');
        $add('DOC-004','مدارک','تأیید و رد مدرک با علت','عملیات|بانک','implemented_unverified','P0','includes/ajax/submit-completed-docs.php','documents:src/Domain/DocumentReview.php|'.$documents,'رد بدون علت پذیرفته نشود و آخرین نسخه فعال مبنای کامل‌بودن پرونده باشد.');
        $add('DOC-005','مدارک','مدارک ضامن و رسیدهای مالی جدا از پرونده','عملیات|مالی','implemented_unverified','P0','includes/ajax/save-transfer-receipts.php','documents:src/Service/EntityAccessService.php|'.$finance,'مدرک ضامن به همان ضامن و رسید به پرونده/سیکل درست متصل و دسترسی موضوع اصلی کنترل شود.');
        $add('DOC-006','مدارک','پیوست مدارک تکمیلی و در انتظار','متقاضی|پذیرنده|عملیات','implemented_unverified','P1','includes/ajax/save-pending-docs-attachments.php',$documents,'پیوست جدید با نوع، uploader و زمان حفظ شود و جایگزین ناخواسته مدرک دیگر نشود.');

        $add('COOP-001','همکاری و پذیرنده','فرم همکاری حقیقی','متقاضی|پذیرنده','implemented_unverified','P1','includes/shortcodes/cooperation-request-form.php',$partners,'تمام فیلدهای حقیقی مرجع، مدارک و خطاهای اجباری در مسیر ثبت همکاری قابل استفاده باشند.');
        $add('COOP-002','همکاری و پذیرنده','فرم همکاری حقوقی','متقاضی|پذیرنده','implemented_unverified','P1','includes/shortcodes/cooperation-request-form.php',$partners,'شناسه ملی، نماینده، اطلاعات شرکت و مدارک حقوقی مستقل از فرم حقیقی کنترل شوند.');
        $add('COOP-003','همکاری و پذیرنده','بررسی، رد، تأیید و اصلاح اطلاعات همکاری','مدیر|عملیات','implemented_unverified','P0','includes/admin-pages/cooperation-requests.php',$partners,'تغییر وضعیت و اصلاح با دلیل ثبت شود و هشدار اثر بر قرارداد امضاشده حفظ شود.');
        $add('COOP-004','همکاری و پذیرنده','ویرایش گزینه‌های زمینه فعالیت و نحوه آشنایی','مدیر','verified_local','P1','includes/admin-pages/form-editor.php','partners:src/Domain/CooperationFormDefinition.php|partners:src/Repository/CooperationFormRepository.php|panel:src/Partners/PartnersModule.php|panel:src/Partners/CooperationFormView.php','مدیر بدون تغییر کد، گزینه اضافه/حذف کند و مقدار پرونده قدیمی حفظ شود. آزمون HTTP چندسرویسی tests/integration/cooperation-form-scenario.php انتشار، تضاد نسخه و نگهداری مقدار تاریخی را اجرا می‌کند؛ verified_local تأیید همه گردش‌های production نیست.');
        $add('COOP-005','همکاری و پذیرنده','نمایش و اجبار فیلدهای همکاری','مدیر','verified_local','P1','includes/admin-pages/form-editor.php','partners:src/Domain/CooperationFormDefinition.php|documents:src/Domain/CooperationDocumentPolicy.php|panel:src/Partners/CooperationFormView.php|partners:tests/cooperation-form.php|documents:tests/cooperation-policy.php|panel:tests/cooperation-form-view.php','visible/required فیلد در رابط و اعتبارسنجی سرور همزمان اجرا شود؛ پنهان‌کردن، داده قدیمی را حذف نکند. آزمون tests/cooperation-form-contract.php و سناریوی HTTP، ۳۰ فیلد، داده تاریخی و مدارک واقعی بررسی‌شده را پوشش می‌دهند؛ داده مشتری واقعی تغییر نمی‌کند.');
        $add('COOP-006','همکاری و پذیرنده','پروفایل، عضویت و طرح‌های مجاز پذیرنده','مدیر|پذیرنده','implemented_unverified','P0',$main,$partners,'کاربر به پذیرنده معتبر عضو شود و تغییر تعلیق یا مجوز طرح در عملیات جدید اعمال شود.');

        $add('CONTRACT-001','قرارداد','قرارداد همکاری و مشاهده امن آن','پذیرنده|عملیات','implemented_unverified','P0','includes/shortcodes/cooperation-contract-viewer.php',$contracts,'متن، مشخصات و نسخه قرارداد همکاری درست باشد و لینک غیرمجاز دسترسی ایجاد نکند.');
        $add('CONTRACT-002','قرارداد','قرارداد درخواست و دریافت تسهیلات برای هر طرح','متقاضی|عملیات','implemented_unverified','P0','includes/loan-contract-signing.php',$contracts.'|'.$rules,'هر نوع قرارداد از قالب و قواعد منجمد همان طرح/پرونده ساخته شود و داده پرونده دیگر وارد متن نشود.');
        $add('CONTRACT-003','قرارداد','امضای دیجیتال با OTP عمومی و داخل پنل','متقاضی|پذیرنده','implemented_unverified','P0','includes/ajax/loan-contract-otp-actions.php',$contracts,'امضا فقط با OTP مربوط به همان نسخه/مخاطب انجام شود و کد منقضی یا استفاده‌شده رد شود.');
        $add('CONTRACT-004','قرارداد','امضای فیزیکی و حفظ شواهد آن','عملیات','implemented_unverified','P0','includes/loan-contract-signing.php',$contracts,'ثبت امضای فیزیکی به مدرک معتبر و نسخه مشخص متصل باشد؛ ساخت متن قرارداد معادل امضا تلقی نشود.');
        $add('CONTRACT-005','قرارداد','بازصدور و تاریخچه نسخه امضاشده','مدیر','implemented_unverified','P0','includes/loan-contract-reissue.php','partners:src/Contract/ContractRevisionService.php|panel:src/Contracts/ContractsModule.php','بازصدور با دلیل، نسخه تازه بسازد و متن، هش و شواهد امضای نسخه قبلی دست‌نخورده بماند.');
        $add('CONTRACT-006','قرارداد','تبدیل همان پرونده از دیجیتال به فیزیکی','مدیر','implemented_unverified','P0','includes/loan-contract-reissue.php','partners:src/Contract/ContractRevisionService.php','نسخه دیجیتال قبلی حفظ، نسخه فیزیکی در انتظار امضا ایجاد و ارسال OTP/SMS ناخواسته انجام نشود.');
        $add('CONTRACT-007','قرارداد','ویرایش متن قالب، سربرگ، پابرگ و فایل‌های طرح','مدیر','partial','P1',$plans,'partners:src/Contract/ContractService.php|panel:src/Contracts/ContractsModule.php','قالب و متغیرهای مجاز با پیش‌نمایش قابل مدیریت باشند و تغییر قالب، قرارداد امضاشده را تغییر ندهد.');
        $add('CONTRACT-008','قرارداد','قواعد اولین سررسید و مبلغ توسعه بازاریابی','مدیر|مالی','partial','P1','includes/loan-contract-signing.php',$rules.'|partners:src/Contract/ContractService.php','متن و مبلغ و اولین سررسید هر قالب با فیلد و قاعده متناظر افزونه تطبیق داده شود.');
        $add('CONTRACT-009','قرارداد','چاپ، دانلود HTML و PDF نهایی','همه نقش‌های مجاز','partial','P1','includes/loan-contract-reissue.php','documents:src/Pdf/ContractPdfRenderer.php|panel:src/Contracts/ContractsModule.php','PDF واقعی فارسی و چندصفحه‌ای از نسخه امضاشده ساخته و هش آن به همان قرارداد وصل شود؛ نبود mPDF خطای روشن بدهد.');

        $add('FIN-001','مالی و تسویه','ثبت تاریخ تسویه پذیرنده','مالی|مدیر','implemented_unverified','P0','includes/admin-pages/settlement-date-editor.php',$finance,'ثبت و تغییر تاریخ، وضعیت و تاریخچه را درست به‌روز کند و عضو سیکل بسته قابل تغییر مستقیم نباشد.');
        $add('FIN-002','مالی و تسویه','بازنشانی تسویه با تأیید و رفع مغایرت','مدیر','implemented_unverified','P0','includes/admin-pages/record-corrections.php',$finance,'تاریخ حذف و وضعیت به انتظار تعیین تاریخ برگردد؛ شکست projection قابل مشاهده و retry باشد.');
        $add('FIN-003','مالی و تسویه','سیکل پذیرنده و اقلام و جمع‌ها','مالی','implemented_unverified','P0','includes/shortcodes/user-settlement-cycles.php',$finance,'پرونده فقط یک بار و برای پذیرنده درست عضو شود و جمع تسویه، سهم لیزینگ و پذیرنده دقیق برابر باشد.');
        $add('FIN-004','مالی و تسویه','بستن، بازگشایی و تغییر کنترل‌شده سیکل','مالی|مدیر','implemented_unverified','P0','includes/admin-pages/settled-requests.php','finance:src/Repository/PdoFinanceRepository.php','سیکل بسته ثابت باشد؛ بازگشایی مجوز و دلیل داشته و پرداخت در جریان مانع تغییر ناسازگار شود.');
        $add('FIN-005','مالی و تسویه','رسید واریز و بررسی آن','مالی','implemented_unverified','P0','includes/ajax/save-transfer-receipts.php',$finance.'|'.$documents,'رسید با مبلغ، مرجع و مدرک خصوصی ثبت و تأیید/رد آن توسط نقش مجاز audit شود.');
        $add('FIN-006','مالی و تسویه','تسویه بانک با نوئل مستقل از پذیرنده','بانک|مالی','implemented_unverified','P0','includes/admin-pages/bank-settlements.php','finance:src/Service/BankCycleService.php','اعلام تسویه بانک روی وضعیت پذیرنده اثر نگذارد و پرونده غیرمجاز یا تکراری رد شود.');
        $add('FIN-007','مالی و تسویه','سیکل بانکی با حداکثر ۱۰۰ پرونده','بانک|مالی|مدیر','implemented_unverified','P0','includes/bank-settlement-cycles.php','finance:src/Service/BankCycleService.php|panel:src/Finance/BankCyclesModule.php','۱۰۰ شناسه یکتا پذیرفته و batch تکراری/نامعتبر رد شود؛ شکست projection به موفقیت کاذب تبدیل نشود.');
        $add('FIN-008','مالی و تسویه','پرداخت تأمین‌کننده و سابقه آن','مالی','implemented_unverified','P0','includes/admin-pages/mali-requests.php',$finance,'ثبت وضعیت پرداخت با actor و تاریخچه انجام و مجوز صرف مشاهده از ویرایش جدا باشد.');
        $add('FIN-009','مالی و تسویه','رفع مغایرت و انتقال shadow به مرجع مالی','مالی|مدیر','partial','P0','includes/admin-pages/unsettled-requests.php',$finance,'عدد و وضعیت هر پرونده و سیکل میان مراجع تطبیق شود؛ اجرای import تکراری پرداخت یا عضو تکراری نسازد.');
        $add('FIN-010','مالی و تسویه','مشاهده سیکل‌های خود پذیرنده','پذیرنده','partial','P1','includes/shortcodes/user-settlement-cycles.php','panel:src/Finance/FinanceModule.php','پذیرنده فقط سیکل‌ها و رسیدهای مجاز خود را با جزئیات و جمع صحیح ببیند.');

        $add('PAY-001','GreenPay','تنظیم محیط، نشانی‌ها و کلیدهای ارائه‌دهنده','مدیر','partial','P0','includes/greenpay/greenpay-service.php','integrations:config/local.env.example.php|finance:config/local.env.example.php','کلیدها در تنظیم خصوصی مالک خود نگهداری و در HTML، لاگ یا بسته انتشار نمایش داده نشوند.');
        $add('PAY-002','GreenPay','تست اتصال و وضعیت آمادگی','مالی|مدیر','implemented_unverified','P0','includes/greenpay/class-mlr-greenpay-api.php','integrations:src/Provider/Greenpay.php|panel:src/Finance/FinanceModule.php','پاسخ واقعی آمادگی دریافت و خطای احراز یا ارائه‌دهنده با وضعیت موفق اشتباه نشود.');
        $add('PAY-003','GreenPay','آغاز OTP، ورود و ارسال مجدد بدون از دست رفتن عملیات','مالی','partial','P0','includes/admin-pages/greenpay-transactions.php',$greenpay.'|panel:src/Finance/FinanceModule.php','OTP به همان intent و مبلغ متصل باشد؛ تکرار کلیک و refresh، انتقال تازه ایجاد نکند.');
        $add('PAY-004','GreenPay','انتقال، مرجع یکتا و جلوگیری از برداشت تکراری','مالی','implemented_unverified','P0','includes/greenpay/greenpay-service.php',$greenpay,'برای یک سیکل فقط یک تلاش مجاز پایدار ثبت شود و intent و مرجع با مبلغ درخواست انتقال تطبیق کنند.');
        $add('PAY-005','GreenPay','نتیجه نامشخص و تطبیق دستی با شواهد','مالی|مدیر','implemented_unverified','P0','includes/greenpay/greenpay-service.php',$greenpay,'timeout به پرداخت‌نشده تبدیل نشود؛ بازبین مستقل با مرجع ارائه‌دهنده نتیجه را تعیین کند.');
        $add('PAY-006','GreenPay','صف برداشت خودکار بر اساس وضعیت پرونده','مالی|مدیر','gap','P1','includes/greenpay/greenpay-service.php',$greenpay,'زمان و شرط برداشت خودکار افزونه با سیاست تأیید و مدل پرداخت جدید صریحاً تطبیق داده شود؛ خودکارسازی بدون این تصمیم فعال نشود.');
        $add('PAY-007','GreenPay','mapping کیف پول، ریال و زمان ارسال','مالی|مدیر','partial','P0','includes/greenpay/greenpay-service.php',$greenpay,'شماره کیف معتبر برای همان متقاضی، مبلغ دقیق ریال و SendTime تازه تهران با قرارداد رسمی ارائه‌دهنده آزمایش شوند.');

        $add('MSG-001','ارتباطات','پیام پرونده بین شرکت‌کنندگان','متقاضی|پذیرنده|عملیات','implemented_unverified','P1','includes/ajax/add-request-message.php','loans:src/Service/CaseWorkflowService.php|panel:src/Applicant/ApplicantModule.php','پیام و پیوست به همان پرونده متصل و برای شرکت‌کننده مجاز دیده شوند.');
        $add('MSG-002','ارتباطات','یادداشت داخلی، پیوست و تاریخچه ویرایش','عملیات|بانک|مدیر','implemented_unverified','P0','includes/ajax/add-comment.php','loans:src/Service/CaseWorkflowService.php|'.$loanUi,'ویرایش همزمان از گم‌شدن یادداشت جلوگیری کند و متن داخلی برای متقاضی و پذیرنده افشا نشود.');
        $add('MSG-003','ارتباطات','مرکز اعلان و خوانده‌شدن','مدیر|عملیات','partial','P1','includes/ajax/admin-notifications.php','loans:src/Repository/PdoLoanRepository.php|panel:src/Acceptor/AcceptorModule.php','اعلان واقعی رویداد، وضعیت خوانده‌شدن، شمارنده و دسترسی شخصی داشته باشد؛ کارت وضعیت جای آن حساب نشود.');
        $add('MSG-004','ارتباطات','پیامک تغییر وضعیت و گیرنده‌های قابل تنظیم','مدیر','partial','P1','includes/sms-functions.php','integrations:src/Provider/Sms.php','برای هر رویداد، الگو و گیرنده پذیرنده/متقاضی تنظیم و ارسال موفق/ناموفق و retry بدون تکرار ثبت شود.');
        $add('MSG-005','ارتباطات','اعتبار پیامک و گزارش خطای ارسال','مدیر','partial','P2','includes/ajax/get-sms-credit.php','integrations:src/Provider/Sms.php','اعتبار واقعی ارائه‌دهنده و تاریخچه خطای بدون افشای رمز از پنل مدیریت قابل بررسی باشد.');

        $add('REPORT-001','داشبورد و خروجی','آمار دقیق پذیرنده و متقاضی بیش از ۱۰۰۰ پرونده','پذیرنده|متقاضی','verified_local','P0','includes/shortcodes/user-stats.php','loans:tests/dashboard-summary.php|panel:tests/dashboard-summary.php','داده ساختگی ۱۲۰۹ پرونده، scope و deny، مرز ماه شمسی، مبلغ دقیق و خطای سرویس در تست‌ها کنترل شوند.');
        $add('REPORT-002','داشبورد و خروجی','گزارش مدیریتی و تاریخی','مدیر|مالی','implemented_unverified','P1',$main,'panel:src/Reports/ReportsModule.php|panel:src/Reports/HistoricalReportsModule.php','آمار فقط از منابع مجاز و بازه مشخص بیاید؛ منبع ناقص با صفر پنهان نشود و خروجی ناقص مالی مسدود شود.');
        $add('REPORT-003','داشبورد و خروجی','برابری ستون‌ها و فیلترهای Excel','مدیر|بانک|مالی','partial','P1',$main,'panel:src/Reports/ReportsModule.php|panel:src/Bank/BankModule.php','ستون‌ها و فیلتر و نوع سلول هر خروجی با افزونه تطبیق شود؛ نیاز XLSX از CSV قابل بازشدن در Excel جدا ثبت شود.');
        $add('REPORT-004','داشبورد و خروجی','خروجی کامل پرونده و PDF اعتبارسنجی','عملیات|بانک','partial','P1',$main,'documents:src/Pdf/ContractPdfRenderer.php','خروجی پرونده، مدارک و گزارش اعتبارسنجی کامل و مجاز باشد؛ PDF قرارداد به‌تنهایی جای آن پذیرفته نشود.');
        $add('REPORT-005','داشبورد و خروجی','فاکتور، اصلاح و چاپ','پذیرنده|عملیات','gap','P1','includes/shortcodes/invoice.php','documents:src/Domain/DocumentCatalog.php','ویرایش اقلام و جمع و چاپ فاکتور با نسخه و مجوز درست کار کند؛ صرف بارگذاری فایل invoice معادل این فرایند نیست.');
        $add('REPORT-006','داشبورد و خروجی','نصب و به‌روزرسانی مستقل و حفاظت تنظیمات','مدیر','platform_replacement','P0',$main,'panel:src/Update/UpdateTool.php|panel:src/Update/PackageIntegrity.php','بسته معتبر نصب و بسته دستکاری‌شده رد شود؛ تنظیمات نصب و فایل‌های خصوصی داخل بسته نباشند.');

        $lookup=[];
        foreach(ReferenceInventory::COVERED_CATEGORIES as$category=>$prefix)foreach($inventory[$category]as$item)$lookup[$prefix.':'.$item['name']]=$item;
        $reference=static function(string$id,string$type,string$names)use(&$features,$lookup):void{
            foreach(explode(' ',$names)as$name){if($name==='')continue;$key=$type.':'.$name;
                if(!isset($lookup[$key]))throw new RuntimeException('Unknown catalog reference '.$key);
                $features[$id]['reference_ids'][]=$key;
                foreach($lookup[$key]['sources']as$source)$features[$id]['legacy_evidence'][]=$source['file'];
            }
        };

        // Every literal surface is mapped explicitly; a new registration fails the integrity check.
        $reference('AUTH-004','ajax','mlr_search_acceptor_seller_posts');
        $reference('CASE-001','shortcode','mlr_loan_request_form');$reference('CASE-001','ajax','mlr_submit_loan_request');
        $reference('CASE-002','shortcode','mlr_applicant_loan_request_form');$reference('CASE-002','ajax','mlr_applicant_submit_loan_request');
        $reference('CALC-001','shortcode','mlr_loan_calculator');$reference('CALC-001','ajax','mlr_admin_calculate_loan mlr_frontend_calculate_loan mlr_applicant_frontend_calculate_loan');
        $reference('CASE-005','shortcode','mlr_edit_requests');
        $reference('CASE-006','shortcode','mlr_user_loan_requests mlr_needs_review_requests mlr_processing_requests mlr_granted_user_requests');
        $reference('CASE-006','ajax','mlr_get_user_requests mlr_applicant_get_requests');
        $reference('CASE-007','ajax','mlr_get_request_details mlr_get_frontend_request_details mlr_applicant_get_request_details mlr_get_user_actions mlr_get_front_actions');
        $reference('CASE-008','ajax','mlr_save_guarantor_info');$reference('CASE-009','admin_page','mlr-request-id-sequence');
        $reference('CASE-009','option','mlr_loan_request_id_last_allocated mlr_loan_request_id_step');
        $reference('CASE-010','admin_page','mlr-record-corrections');$reference('CASE-010','admin_action','mlr_rc_save');
        $reference('CASE-011','ajax','mlr_secret_editor_delete mlr_secret_editor_form mlr_secret_editor_get mlr_secret_editor_list mlr_secret_editor_save');
        $reference('MARKET-001','ajax','mlr_admin_search_acceptors mlr_applicant_search_acceptors');
        $reference('MARKET-002','shortcode','mlr_acceptor_open_applicant_requests');$reference('MARKET-002','ajax','mlr_acceptor_claim_applicant_request mlr_update_acceptor_marketplace_request');
        $reference('MARKET-003','shortcode','mlr_acceptor_invitation_link');$reference('MARKET-004','admin_page','mlr-acceptor-marketplace-settings');
        $reference('MARKET-004','option','mlr_acceptor_marketplace_settings');
        $reference('PLAN-001','admin_page','mlr-installment-plans');$reference('PLAN-002','admin_action','mlr_delete_installment_plan');
        $reference('PLAN-003','admin_action','mlr_duplicate_installment_plan');$reference('PLAN-013','option','mlr_calculator_plan_selector_mode');
        $reference('FLOW-001','admin_page','mlr-loan-requests mlr-loan-requests-review mlr-loan-requests-missing-docs mlr-loan-requests-rejected mlr-loan-requests-expert-approved');
        $reference('FLOW-003','admin_page','mlr-amaliat-operations mlr-mali-requests');$reference('FLOW-004','ajax','mlr_update_document_receipt_status');
        $reference('FLOW-005','shortcode','mlr_complete_request mlr_verified_docs_dashboard');
        $reference('FLOW-005','admin_page','mlr-loan-requests-docs-complete mlr-loan-requests-docs-approved');
        $reference('FLOW-005','ajax','mlr_submit_completed_docs mlr_applicant_submit_completed_docs');$reference('FLOW-006','admin_page','mlr-granted-requests');
        $reference('BANK-001','shortcode','mlr_bank_all_requests_dashboard mlr_bank_expert_dashboard');$reference('BANK-001','ajax','mlr_get_bank_all_requests mlr_get_bank_expert_requests');
        $reference('BANK-002','shortcode','mlr_bank_documents_completion_dashboard mlr_granted_expert_dashboard');
        $reference('BANK-002','ajax','mlr_get_bank_completion_requests mlr_get_granted_expert_requests mlr_get_verified_docs_requests');
        $reference('BANK-003','ajax','mlr_save_expert_notes mlr_submit_bank_expert_review');$reference('BANK-004','ajax','mlr_verify_shahkar');
        $reference('BANK-004','option','mlr_shahkar_client_id mlr_shahkar_client_secret mlr_shahkar_owner_nid');
        $reference('BANK-005','ajax','mlr_credit_request_otp mlr_credit_verify_otp');$reference('BANK-006','ajax','mlr_credit_check_status');
        $reference('BANK-007','ajax','mlr_export_bank_expert_requests');
        $reference('DOC-001','ajax','mlr_upload_single_file mlr_get_plan_documents mlr_applicant_get_plan_documents');
        $reference('DOC-002','ajax','mlr_upload_additional_docs mlr_applicant_upload_additional_docs');$reference('DOC-003','ajax','mlr_upload_chunk');
        $reference('DOC-006','ajax','mlr_save_pending_docs_attachments');
        $reference('COOP-001','shortcode','mlr_individual_request_form');$reference('COOP-002','shortcode','mlr_legal_request_form');
        $reference('COOP-001','ajax','mlr_submit_cooperation_request');$reference('COOP-003','ajax','mlr_get_cooperation_request_details mlr_update_cooperation_status');
        $reference('COOP-003','admin_page','mlr-cooperation-main');$reference('COOP-004','admin_page','mlr-form-editor');
        $reference('COOP-004','option','mlr_cooperation_form_options');$reference('COOP-005','option','mlr_cooperation_form_config');
        $reference('CONTRACT-001','shortcode','mlr_cooperation_contract_viewer');$reference('CONTRACT-001','admin_page','mlr-cooperation-contract-settings');
        $reference('CONTRACT-001','option','mlr_cooperation_contract_settings');$reference('CONTRACT-001','ajax','mlr_send_cooperation_otp mlr_verify_cooperation_otp');
        $reference('CONTRACT-003','ajax','mlr_send_loan_contract_otp mlr_verify_loan_contract_otp mlr_send_public_loan_contract_otp mlr_verify_public_loan_contract_otp');
        $reference('CONTRACT-005','admin_page','mlr-loan-contract-reissue');$reference('CONTRACT-009','admin_action','mlr_lc_physical_download');
        $reference('FIN-001','admin_page','mlr-settlement-date-editor mlr-unsettled-requests');$reference('FIN-001','ajax','mlr_update_settlement_date');
        $reference('FIN-003','shortcode','mlr_settlement_cycles mlr_user_settlement_cycles');$reference('FIN-003','ajax','mlr_get_cycle_details mlr_get_user_cycle_details');
        $reference('FIN-004','admin_page','mlr-settled-requests');$reference('FIN-005','ajax','mlr_save_transfer_receipts');
        $reference('FIN-006','admin_page','mlr-bank-settlements');$reference('FIN-006','ajax','mlr_update_bank_settlement');
        $reference('FIN-007','admin_page','mlr-bank-settlement-cycles');$reference('FIN-007','ajax','mlr_create_bank_settlement_cycle');
        $reference('PAY-001','admin_page','mlr-api-settings');$reference('PAY-001','option','mlr_greenpay_settings');
        $reference('PAY-003','admin_page','mlr-greenpay-transactions');$reference('PAY-003','ajax','mlr_greenpay_start_otp_flow mlr_greenpay_confirm_otp_ajax mlr_greenpay_resend_otp_ajax');
        $reference('PAY-005','ajax','mlr_greenpay_retry_failed_ajax');$reference('PAY-004','admin_action','mlr_greenpay_admin_action');
        $reference('MSG-001','ajax','mlr_add_request_message mlr_get_request_messages mlr_applicant_add_request_message mlr_applicant_get_request_messages');
        $reference('MSG-002','ajax','mlr_add_comment');$reference('MSG-003','ajax','mlr_get_admin_notifications mlr_mark_notifications_read');
        $reference('MSG-004','admin_page','mlr-sms-settings');$reference('MSG-004','option','mlr_sms_settings');
        $reference('MSG-005','admin_page','mlr-log-viewer');$reference('MSG-005','ajax','mlr_get_sms_credit');
        $reference('REPORT-001','shortcode','mlr_user_stats mlr_applicant_dashboard');$reference('REPORT-005','shortcode','mlr_invoice');$reference('REPORT-005','ajax','mlr_update_invoice');

        // Stage-two evidence covers local paths, not real provider or deployment acceptance.
        $stageTwo=[
            'CASE-003'=>['domains/panel.noeel.ir/public_html/src/Loans/OccupationField.php','domains/panel.noeel.ir/public_html/tests/ui-shell.php'],
            'CASE-001'=>['domains/panel.noeel.ir/public_html/src/Support/FormOperation.php','domains/panel.noeel.ir/public_html/tests/case-journey.php','tests/integration/merchant-to-grant.php'],
            'CASE-005'=>['tests/integration/merchant-to-grant.php'],
            'CASE-007'=>['domains/panel.noeel.ir/public_html/src/Loans/CaseJourney.php','domains/panel.noeel.ir/public_html/tests/case-journey.php'],
            'CASE-009'=>['domains/panel.noeel.ir/public_html/src/Support/FormOperation.php','tests/integration/merchant-to-grant.php'],
            'FLOW-005'=>['domains/loans.noeel.ir/public_html/src/Service/CaseReadinessService.php','domains/loans.noeel.ir/public_html/tests/case-readiness.php'],
            'FLOW-006'=>['domains/loans.noeel.ir/public_html/src/Domain/CaseReadiness.php','tests/integration/merchant-to-grant.php'],
            'PLAN-015'=>['domains/loans.noeel.ir/public_html/tests/case-readiness.php','tests/integration/merchant-to-grant.php'],
            'CONTRACT-002'=>['domains/loans.noeel.ir/public_html/src/Domain/ContractContext.php','domains/loans.noeel.ir/public_html/tests/case-readiness.php'],
            'CONTRACT-005'=>['domains/loans.noeel.ir/public_html/tests/case-readiness.php'],
        ];
        foreach($stageTwo as$id=>$evidence)$features[$id]['current_evidence']=array_values(array_unique([...$features[$id]['current_evidence'],...$evidence]));

        $settingMap=[
            'PLAN-005'=>'min_amount max_amount','PLAN-006'=>'fixed_monthly_rate prepayment_percent',
            'PLAN-007'=>'interest_rate effective_interest_rate credit_share_percent','PLAN-008'=>'supplier_costs_percent intermediary_deductions_percent babanovel_deductions_percent insurance_percent',
            'PLAN-009'=>'acceptor_commission_percent','PLAN-010'=>'additional_deductions_percent acceptor_deductions_amount other_deductions_amount vat_percent',
            'PLAN-011'=>'guarantee_check_percent','PLAN-012'=>'active_installments min_interval max_interval','PLAN-013'=>'visibility_contexts applicant_visible',
            'PLAN-015'=>'requires_bank_validation','PLAN-016'=>'occupation_documents_enabled required_documents_by_occupation',
            'PLAN-017'=>'completed_check_files_enabled required_document_descriptions','PLAN-018'=>'plan_conditions plan_downloadable_files',
            'CONTRACT-002'=>'contract_signing_mode plan_contract_template_key','CONTRACT-007'=>'plan_contract_text plan_footer_url plan_letterhead_url',
            'CONTRACT-008'=>'contract_first_due_rule contract_marketing_development_amount',
            'MARKET-004'=>'acceptor_category_taxonomy acceptor_cpt_slug acceptor_location_taxonomy allow_all_country require_activity_category require_category require_city_when_selected_scope require_location',
            'MARKET-002'=>'allow_applicant_selected_acceptor allow_open_marketplace applicant_help_text acceptor_shortcode_help_text',
            'MARKET-003'=>'enable_acceptor_invitation_links','MARKET-005'=>'allow_override_existing_invitation_lock claimed_cards_visible_days invitation_lock_days show_claimed_cards_to_other_acceptors',
            'PAY-001'=>'api_key auth_base_url environment enabled merchant_id password purchase_base_url request_timeout terminal_number username',
            'PAY-006'=>'auto_debit_on_docs_approved','PAY-007'=>'from_pocket_number to_pocket_number otp_time_buffer provider_time_shift_seconds',
            'MSG-004'=>'bodyId send_to_acceptor send_to_applicant var_0 var_1 var_2',
            'CONTRACT-001'=>'contract_text header_image_url footer_image_url',
        ];
        foreach($settingMap as$id=>$names)foreach(explode(' ',$names)as$name)foreach(['config_key','plan_setting']as$type)
            if(isset($lookup[$type.':'.$name]))$reference($id,$type,$name);
        $exclusions=[];
        $exclude=static function(string$reason,array$ids)use(&$exclusions,$lookup):void{
            foreach($ids as$id)if(!isset($lookup[$id]))throw new RuntimeException('Unknown excluded reference '.$id);
            $exclusions[]=['reference_ids'=>$ids,'reason'=>$reason];
        };
        $exclude('نشان نسخه schema و migration یک‌باره وردپرس؛ در سامانه مستقل با migrationهای نسخه‌دار و بدون بازاجرای اصلاح داده جایگزین می‌شود.',array_map(static fn($key)=>'option:'.$key,explode(' ',
            'mlr_bank_cycles_schema mlr_db_version mlr_greenpay_db_version mlr_greenpay_eligibility_migrated_1_1 mlr_hami_plus_contract_84653_done mlr_hami_plus_contract_header_84655_done mlr_hami_plus_contract_isolation_84676_done mlr_hami_plus_legal_details_84659_done mlr_hami_retirees_contract_84668_done mlr_hami_retirees_contract_84674_done')));
        $exclude('snapshot پایداری تنظیمات وردپرس است؛ حفاظت و بازیابی تنظیم خصوصی سرویس جایگزین آن است و مقدار رمز کپی نمی‌شود.',['option:mlr_api_settings_persistent_backup']);
        $exclude('ورود دوم ابزار مخفی، به‌عنوان رمز و نشست مستقل مهاجرت نمی‌کند؛ نیاز تجاری اصلاحات در CASE-011 با Identity و audit تعیین تکلیف می‌شود.',['option:mlr_secret_editor_pass_hash','option:mlr_secret_editor_session','option:mlr_secret_editor_user']);
        $exclude('گزینه سرویس دیگر وردپرس فقط در fallback اتصال بررسی می‌شود؛ انتقال آن بدون قرارداد رسمی پرداخت در این بسته مجاز نیست.',['option:woocommerce_bki_wallet_settings']);
        $exclude('کلید منشأ بارگذاری تنظیمات است و گزینه کسب‌وکار طرح محسوب نمی‌شود.',['plan_setting:_source','config_key:_source']);
        $exclude('bodyId در بافت پیامک قرارداد خوانده شده و تنظیم مالی طرح نیست؛ در MSG-004 پوشش دارد.',['plan_setting:bodyId']);
        $exclude('گزینه‌های bypass و OTP تستی، قابلیت قابل انتقال به production نیستند؛ فقط fixture محیط تست باید آن‌ها را جایگزین کند.',
            ['config_key:test_otp','config_key:test_profile_1023','config_key:test_skip_otp_request']);
        foreach($features as&$feature){$feature['legacy_evidence']=array_values(array_unique($feature['legacy_evidence']));$feature['reference_ids']=array_values(array_unique($feature['reference_ids']));}
        unset($feature);
        return ['schema_version'=>1,'baseline_version'=>$inventory['baseline']['plugin_version'],'baseline_source_sha256'=>$inventory['baseline']['source_sha256'],
            'status_legend'=>['verified_local'=>'رفتار مشخص در تست محلی اجرا شده؛ تأیید production نیست',
                'implemented_unverified'=>'شاهد پیاده‌سازی وجود دارد؛ پذیرش سرتاسری انجام نشده',
                'partial'=>'بخشی از مسیر یا رابط یا اتصال نهایی نیازمند تکمیل/اثبات است',
                'gap'=>'معادل کامل در بررسی کد پیدا نشده و باید ساخته یا درباره آن تصمیم گرفته شود',
                'platform_replacement'=>'سازوکار وابسته به وردپرس با سازوکار مستقل جایگزین شده است'],
            'features'=>array_values($features),'reference_exclusions'=>$exclusions];
    }
}
