<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix='Babanoell\\Panel\\';
    if (!str_starts_with($class,$prefix)) return;
    $file=dirname(__DIR__).'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
    if (is_file($file)) require $file;
});
use Babanoell\Panel\Acceptor\AcceptorModule;
use Babanoell\Panel\Applicant\ApplicantModule;
use Babanoell\Panel\App\Config;
use Babanoell\Panel\Http\HttpResponse;
use Babanoell\Panel\Http\HttpTransportInterface;
use Babanoell\Panel\Http\LoansClient;
use Babanoell\Panel\Http\PartnersClient;
use Babanoell\Panel\Loans\DashboardSummary;

session_start(['use_cookies'=>false,'cache_limiter'=>'']);
$failures=0;$checks=0;
function panelDashboardCheck(bool $condition,string $message='Unexpected result'):void { if(!$condition)throw new RuntimeException($message); }
function panelDashboardCase(string $name,callable $test):void {
    global $checks,$failures;$checks++;
    try{$test();echo "[PASS] $name\n";}catch(Throwable $error){$failures++;echo "[FAIL] $name: {$error->getMessage()}\n";}
}
final class DashboardFixtureTransport implements HttpTransportInterface {
    public array $calls=[];
    public function __construct(public array $payload,public int $status=200){}
    public function request(string $method,string $url,array $headers=[],?string $body=null,int $timeoutSeconds=6):HttpResponse {
        $this->calls[]=['method'=>$method,'url'=>$url,'authorization'=>$headers['Authorization']??null];
        $path=parse_url($url,PHP_URL_PATH);
        if($path==='/api/v1/dashboard/summary')return new HttpResponse($this->status,$this->status===200?['data'=>$this->payload]:null);
        // Legacy paginated endpoint intentionally models 1209 actual cases, exposing the old 1000-case cap.
        if($path==='/api/v1/requests'){
            parse_str((string)parse_url($url,PHP_URL_QUERY),$query);$page=(int)($query['page']??1);$size=(int)($query['per_page']??100);$items=[];
            for($i=($page-1)*$size;$i<min(1209,$page*$size);$i++)$items[]=['request_no'=>'LN-'.$i,'status'=>'under_review','order_total'=>'100.25','requested_amount'=>'200.50','created_at'=>'2026-10-29 10:00:00'];
            return new HttpResponse(200,['data'=>['items'=>$items,'total'=>1209]]);
        }
        return new HttpResponse(404,null);
    }
}
$payload=['summary'=>['total_cases'=>1209,'in_progress'=>1206,'need_correction'=>1,'granted'=>1,
    'total_order_amount'=>'122377.75','month_order_amount'=>'120852.00','open_requested_amount'=>'241653.25'],
    'period'=>['calendar'=>'jalali','timezone'=>'Asia/Tehran','label'=>'1405/08','from_utc'=>'2026-10-22 20:30:00','to_utc'=>'2026-11-21 20:30:00'],
    'follow_up'=>[['id'=>str_repeat('a',26),'request_no'=>'LN-1208','status'=>'need_correction']],
    'generated_at'=>'2026-10-29T12:00:00+00:00'];
$config=new Config('panel','testing','https://identity.test',str_repeat('0',64),6,1800,28800,'https://loans.test');
$identity=static fn(string $role):array=>['user'=>['id'=>str_repeat('a',26),'display_name'=>'کاربر آزمایشی'],'roles'=>[$role],'permissions'=>['loans.requests.read']];

panelDashboardCase('applicant dashboard counts all 1209 cases with one bounded API request',static function()use($payload,$config,$identity):void{
    $transport=new DashboardFixtureTransport($payload);$client=new LoansClient($config,$transport);
    $module=new ApplicantModule($client,new PartnersClient($config,$transport),'synthetic-token',$identity('applicant'));
    $data=(new ReflectionMethod($module,'applicantDashboardData'))->invoke($module);
    panelDashboardCheck($data['total_cases']===1209,'expected 1209 cases, got '.($data['total_cases']??'null'));
    panelDashboardCheck(count($transport->calls)===1,'dashboard still paginates all cases');
    panelDashboardCheck($transport->calls[0]['authorization']==='Bearer synthetic-token','authenticated API contract was lost');
});
panelDashboardCase('acceptor dashboard uses exact owner-service totals and Jalali period',static function()use($payload,$config,$identity):void{
    $transport=new DashboardFixtureTransport($payload);$module=new AcceptorModule(new LoansClient($config,$transport),'synthetic-token',$identity('acceptor'));
    $data=(new ReflectionMethod($module,'acceptorDashboardData'))->invoke($module);
    panelDashboardCheck($data['monthly_sales_amount']==='120852.00','monthly amount is still computed from truncated pages');
    panelDashboardCheck($data['total_sales_amount']==='122377.75');
    panelDashboardCheck($data['period_label']==='1405/08');
    panelDashboardCheck(count($transport->calls)===1);
});
panelDashboardCase('unknown service response never becomes zero or a valid D grade',static function()use($payload,$config,$identity):void{
    $transport=new DashboardFixtureTransport($payload,503);$module=new AcceptorModule(new LoansClient($config,$transport),'synthetic-token',$identity('acceptor'));
    $data=(new ReflectionMethod($module,'acceptorDashboardData'))->invoke($module);
    panelDashboardCheck($data['total_sales_amount']===null && $data['merchant_grade']==='—');
    panelDashboardCheck($data['error']!=='');
});
panelDashboardCase('incomplete or inconsistent summaries are rejected',static function()use($payload,$config):void{
    panelDashboardCheck(class_exists(DashboardSummary::class),'DashboardSummary is not implemented');
    foreach(['missing','negative','inconsistent','wrong_calendar','invalid_status_type']as$case){
        $bad=$payload;
        if($case==='missing')unset($bad['summary']['granted']);
        if($case==='negative')$bad['summary']['total_order_amount']='-1.00';
        if($case==='inconsistent')$bad['summary']['need_correction']=2000;
        if($case==='wrong_calendar')$bad['period']['calendar']='gregorian';
        if($case==='invalid_status_type')$bad['follow_up'][0]['status']=['unexpected'];
        $result=DashboardSummary::load(new LoansClient($config,new DashboardFixtureTransport($bad)),'synthetic-token');
        panelDashboardCheck($result['total_cases']===null && $result['total_sales_amount']===null && $result['error']!=='',$case.' was accepted');
    }
});
panelDashboardCase('Rial formatting and grade thresholds preserve exact decimal strings',static function():void{
    panelDashboardCheck(class_exists(DashboardSummary::class),'DashboardSummary is not implemented');
    panelDashboardCheck(DashboardSummary::money('9007199254740993.25')==='۹٬۰۰۷٬۱۹۹٬۲۵۴٬۷۴۰٬۹۹۳٫۲۵');
    panelDashboardCheck(DashboardSummary::money('122377.75')==='۱۲۲٬۳۷۷٫۷۵');
    panelDashboardCheck(DashboardSummary::money('0.00')==='۰');
    panelDashboardCheck(DashboardSummary::money(null)==='—');
    panelDashboardCheck(DashboardSummary::grade('4999999999.99')==='A');
    panelDashboardCheck(DashboardSummary::grade('5000000000.00')==='A+');
});
panelDashboardCase('rendered applicant errors show unknown values and retain role navigation',static function()use($payload,$config,$identity):void{
    $transport=new DashboardFixtureTransport($payload,503);$client=new LoansClient($config,$transport);
    $module=new ApplicantModule($client,new PartnersClient($config,$transport),'synthetic-token',$identity('applicant'));
    ob_start();try{$module->handle('/applicant','GET');$html=(string)ob_get_contents();}finally{ob_end_clean();}
    panelDashboardCheck(str_contains($html,'اطلاعات داشبورد کامل نیست'));
    panelDashboardCheck(substr_count($html,'bn-stat-value">—')===4,'unknown counts were displayed as zero');
    panelDashboardCheck(str_contains($html,'/applicant/requests/new'));
});
session_abort();
echo "Dashboard Panel: $checks checks, $failures failed\n";
exit($failures===0?0:1);
