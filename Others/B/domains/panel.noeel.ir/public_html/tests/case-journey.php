<?php
declare(strict_types=1);
spl_autoload_register(static function(string$class):void{$prefix='Babanoell\\Panel\\';if(!str_starts_with($class,$prefix))return;$f=dirname(__DIR__).'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($f))require$f;});
use Babanoell\Panel\Loans\CaseJourney;
use Babanoell\Panel\Support\FormOperation;
use Babanoell\Panel\App\Config;
use Babanoell\Panel\Http\HttpResponse;
use Babanoell\Panel\Http\HttpTransportInterface;
use Babanoell\Panel\Http\LoansClient;
session_start(['use_cookies'=>false,'cache_limiter'=>'']);
$failed=0;$checks=0;
function journeyCheck(bool$v,string$m='Unexpected journey result'):void{if(!$v)throw new RuntimeException($m);}
function journeyCase(string$n,callable$f):void{global$failed,$checks;$checks++;try{$f();echo"[PASS] $n\n";}catch(Throwable$e){$failed++;echo"[FAIL] $n: {$e->getMessage()}\n";}}
journeyCase('case journey and stable form-operation contracts exist',static function():void{journeyCheck(class_exists(CaseJourney::class),'CaseJourney missing');journeyCheck(class_exists(FormOperation::class),'FormOperation missing');});
if(!class_exists(CaseJourney::class)||!class_exists(FormOperation::class))exit(1);
final class JourneyTransport implements HttpTransportInterface{
    public array$calls=[];public ?array$contract=null;public function __construct(public ?array$readiness,public int$status=200){}
    public function request(string$method,string$url,array$headers=[],?string$body=null,int$timeoutSeconds=6):HttpResponse{$this->calls[]=[$method,$url];return new HttpResponse($this->status,['data'=>$this->contract!==null?['contract'=>$this->contract,'events'=>[]]:['readiness'=>$this->readiness]]);}
}
$id=str_repeat('a',26);$config=new Config('panel','testing','https://identity.test',str_repeat('0',64),6,1800,28800,'https://loans.test');
$state=['request_id'=>$id,'status'=>'docs_verified','ready_for_grant'=>false,'next_action'=>'contracts','steps'=>[
    ['code'=>'profile','title'=>'اطلاعات و سفارش','status'=>'complete','action'=>'edit','message'=>'اطلاعات کامل است.'],
    ['code'=>'documents','title'=>'مدارک و ضامن‌ها','status'=>'complete','action'=>'documents','message'=>'مدارک تأیید شده است.'],
    ['code'=>'verification','title'=>'هویت و اعتبار','status'=>'complete','action'=>'verification','message'=>'اعتبار تأیید شده است.'],
    ['code'=>'contracts','title'=>'قراردادهای پرونده','status'=>'blocked','action'=>'contracts','message'=>'آخرین نسخه قرارداد باید امضا شود.'],
    ['code'=>'grant','title'=>'ثبت اعطا','status'=>'waiting','action'=>'review','message'=>'در انتظار تکمیل پیش‌نیازها.']]];
$identity=static fn(string$role,array$permissions=[]):array=>['user'=>['id'=>str_repeat('b',26)],'roles'=>[$role],'permissions'=>$permissions];
journeyCase('merchant sees clear contract handoff without a grant permission link',static function()use($id,$state,$config,$identity):void{$transport=new JourneyTransport($state);$html=CaseJourney::render(new LoansClient($config,$transport),'synthetic',$id,$identity('acceptor',['loans.requests.read']));journeyCheck(str_contains($html,'مسیر پرونده'));journeyCheck(str_contains($html,'/contracts/loan/'.$id));journeyCheck(!str_contains($html,'#case-workflow'));journeyCheck(count($transport->calls)===1);});
journeyCase('grant-capable operator sees the final action only when ready',static function()use($id,$state,$config,$identity):void{$s=$state;$s['ready_for_grant']=true;$s['next_action']='grant';$s['steps'][3]['status']='complete';$s['steps'][4]['status']='ready';$html=CaseJourney::render(new LoansClient($config,new JourneyTransport($s)),'synthetic',$id,$identity('operations',['loans.requests.grant','loans.requests.read']));journeyCheck(str_contains($html,'/loans/requests/'.$id.'#case-workflow'));journeyCheck(str_contains($html,'آماده'));});
journeyCase('dependency failure and mismatched case data do not display false progress',static function()use($id,$state,$config,$identity):void{$other=$state;$other['request_id']=str_repeat('f',26);foreach([new JourneyTransport(null,503),new JourneyTransport($other)]as$transport){$html=CaseJourney::render(new LoansClient($config,$transport),'synthetic',$id,$identity('acceptor'));journeyCheck(str_contains($html,'پیشرفت پرونده فعلاً قابل دریافت نیست'));journeyCheck(!str_contains($html,'bn-case-step--complete'));}});
journeyCase('owner text is escaped and cannot introduce an action URL',static function()use($id,$state,$config,$identity):void{$s=$state;$s['steps'][3]['message']='<script>alert(1)</script>';$s['next_action']='https://evil.test';$html=CaseJourney::render(new LoansClient($config,new JourneyTransport($s)),'synthetic',$id,$identity('acceptor'));journeyCheck(!str_contains($html,'<script>alert'));journeyCheck(!str_contains($html,'href="https://evil.test'));});
journeyCase('form operation key survives retries and is bound to user and purpose',static function():void{$key=FormOperation::issue('acceptor:user-a');journeyCheck(FormOperation::valid('acceptor:user-a',$key));journeyCheck(!FormOperation::valid('acceptor:user-b',$key));journeyCheck(FormOperation::reuseOrIssue('acceptor:user-a',$key)===$key);FormOperation::complete('acceptor:user-a',$key);journeyCheck(!FormOperation::valid('acceptor:user-a',$key));journeyCheck(FormOperation::reuseOrIssue('acceptor:user-a',$key)!==$key);});
journeyCase('unrecognized form token cannot be used to authorize a submission',static function():void{journeyCheck(!FormOperation::valid('acceptor:user-a','operation-'.str_repeat('0',32)));journeyCheck(!FormOperation::valid('acceptor:user-a',[]));});
journeyCase('uncertain submission retry cannot silently reuse its key for a different payload',static function():void{$key=FormOperation::issue('acceptor:user-a');journeyCheck(method_exists(FormOperation::class,'bind'),'Payload binding is missing');journeyCheck(FormOperation::bind('acceptor:user-a',$key,['amount'=>100]));journeyCheck(FormOperation::bind('acceptor:user-a',$key,['amount'=>100]));journeyCheck(!FormOperation::bind('acceptor:user-a',$key,['amount'=>200]));});
journeyCase('birth-date selections survive a server error and rerender',static function()use($config,$identity):void{
    $old=$_POST;$_POST=['birth_year'=>'1368','birth_month'=>'10','birth_day'=>'11'];
    $client=new LoansClient($config,new JourneyTransport(null));
    $module=new Babanoell\Panel\Acceptor\AcceptorModule($client,'synthetic',$identity('acceptor'));
    ob_start();try{(new ReflectionMethod($module,'requestForm'))->invoke($module,'Synthetic error');$html=(string)ob_get_contents();}finally{ob_end_clean();$_POST=$old;}
    $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="utf-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($previous);
    $xpath=new DOMXPath($dom);journeyCheck($xpath->evaluate('string(//select[@name="birth_year"]/option[@selected]/@value)')==='1368','Birth year was lost');
});
journeyCase('empty bank inbox does not try to render a nonexistent case journey',static function()use($config,$identity):void{
    $module=new Babanoell\Panel\Bank\BankModule(new LoansClient($config,new JourneyTransport(null)),'synthetic',$identity('bank_expert',['loans.requests.read','loans.requests.bank_review']));
    set_error_handler(static function(int$level,string$message):never{throw new RuntimeException($message);});ob_start();
    try{$module->handle('/bank','GET');$html=(string)ob_get_contents();}finally{ob_end_clean();restore_error_handler();}
    journeyCheck(!str_contains($html,'bn-case-journey'));
});
journeyCase('contract readers see contracts without unauthorized creation controls',static function()use($config,$identity,$id):void{
    $partners=new Babanoell\Panel\Http\PartnersClient($config,new JourneyTransport(null));
    foreach([false,true]as$manage){$permissions=['loans.requests.read'];if($manage)$permissions[]='loans.requests.contract';
        $module=new Babanoell\Panel\Contracts\ContractsModule($partners,'synthetic',$identity('acceptor',$permissions));
        ob_start();try{$module->handle('/contracts/loan/'.$id,'GET');$html=(string)ob_get_contents();}finally{ob_end_clean();}
        journeyCheck(str_contains($html,'name="contract_kind"')===$manage,'Creation controls ignore contract permission');
    }
});
journeyCase('read-only contract detail retains printing but hides mutation actions',static function()use($config,$identity,$id):void{
    foreach(['pending','signed']as$status){$transport=new JourneyTransport(null);$transport->contract=['id'=>$id,'subject_type'=>'loan_request','contract_kind'=>'facility_agreement','mode'=>'physical','status'=>$status,'rendered_content'=>'<p>Fixture</p>','rendered_hash'=>hash('sha256','<p>Fixture</p>')];
        $module=new Babanoell\Panel\Contracts\ContractsModule(new Babanoell\Panel\Http\PartnersClient($config,$transport),'synthetic',$identity('acceptor',['loans.requests.read']));
        ob_start();try{$module->handle('/contracts/'.$id,'GET');$html=(string)ob_get_contents();}finally{ob_end_clean();}
        journeyCheck(!str_contains($html,'action="/contracts/'.$id.'/'),'read-only user sees mutation form');journeyCheck(str_contains($html,'/contracts/'.$id.'/print'));
    }
});
session_abort();echo"Case journey: $checks checks, $failed failed\n";exit($failed?1:0);
