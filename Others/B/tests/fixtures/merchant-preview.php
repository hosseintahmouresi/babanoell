<?php
declare(strict_types=1);
// Local visual fixture only. Run with PHP's loopback server; never include in a service ZIP.
$project=dirname(__DIR__,2);$panel=$project.'/domains/panel.noeel.ir/public_html';
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/ui-asset.php'){require$panel.'/public/ui-asset.php';exit;}
spl_autoload_register(static function(string$class)use($panel):void{$prefix='Babanoell\\Panel\\';if(str_starts_with($class,$prefix)){$file=$panel.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($file))require$file;}});
session_start();
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
use Babanoell\Panel\Http\HttpResponse;
use Babanoell\Panel\Http\HttpTransportInterface;
final class PreviewTransport implements HttpTransportInterface{
    public function request(string$method,string$url,array$headers=[],?string$body=null,int$timeoutSeconds=6):HttpResponse{
        $path=parse_url($url,PHP_URL_PATH);$id=str_repeat('a',26);
        if($path==='/api/v1/plans')return new HttpResponse(200,['data'=>['items'=>[['id'=>str_repeat('b',26),'name'=>'طرح خرید اعتباری','type'=>'market','code'=>'PREVIEW','status'=>'active']]]]);
        if($path==='/api/v1/requests'&&$method==='POST')return new HttpResponse(503,['error'=>['message'=>'خطای آزمایشی ارتباط؛ اطلاعات شما برای تلاش مجدد حفظ شده است.']]);
        if(str_ends_with((string)$path,'/readiness'))return new HttpResponse(200,['data'=>['readiness'=>['request_id'=>$id,'status'=>'docs_verified','ready_for_grant'=>false,'next_action'=>'contracts','steps'=>[
            ['code'=>'profile','title'=>'اطلاعات و سفارش','status'=>'complete','action'=>'edit','message'=>'اطلاعات اصلی پرونده کامل است.'],
            ['code'=>'documents','title'=>'مدارک و ضامن‌ها','status'=>'complete','action'=>'documents','message'=>'مدارک الزامی تأیید شده‌اند.'],
            ['code'=>'verification','title'=>'هویت و اعتبار','status'=>'complete','action'=>'verification','message'=>'کنترل‌های الزامی برقرارند.'],
            ['code'=>'contracts','title'=>'قراردادهای پرونده','status'=>'blocked','action'=>'contracts','message'=>'آخرین نسخه قرارداد باید امضا شود.'],
            ['code'=>'grant','title'=>'ثبت اعطا','status'=>'waiting','action'=>'review','message'=>'پس از تکمیل قرارداد، عملیات اعطا قابل ثبت است.']]]]]);
        return new HttpResponse(404,null);
    }
}
$config=new Babanoell\Panel\App\Config('panel','testing','https://identity.test',str_repeat('0',64),6,1800,28800,'https://loans.test');
$client=new Babanoell\Panel\Http\LoansClient($config,new PreviewTransport());
$identity=['user'=>['id'=>str_repeat('c',26),'display_name'=>'پذیرنده آزمایشی'],'roles'=>['acceptor'],'permissions'=>['loans.requests.read','loans.requests.create','loans.requests.update','loans.calculate','documents.read']];
if(in_array($path,['/preview/admin-intake','/loans/requests/new'],true)){
    $admin=['user'=>['id'=>str_repeat('c',26),'display_name'=>'مدیر آزمایشی'],'roles'=>['super_admin'],'permissions'=>[]];
    (new Babanoell\Panel\Loans\LoansModule($client,'synthetic',$admin))->handle('/loans/requests/new',$_SERVER['REQUEST_METHOD']??'GET');exit;
}
if($path==='/preview/journey'){
    echo Babanoell\Panel\View\Renderer::page('پیش‌نمایش مسیر پرونده',Babanoell\Panel\Loans\CaseJourney::render($client,'synthetic',str_repeat('a',26),$identity),$identity,'acceptor');exit;
}
(new Babanoell\Panel\Acceptor\AcceptorModule($client,'synthetic',$identity))->handle('/acceptor/requests/new',$_SERVER['REQUEST_METHOD']??'GET');
