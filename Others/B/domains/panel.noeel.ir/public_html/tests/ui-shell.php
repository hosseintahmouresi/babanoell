<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);spl_autoload_register(static function(string$class)use($root):void{$prefix='Babanoell\\Panel\\';if(str_starts_with($class,$prefix)){$file=$root.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($file))require$file;}});
session_start();
use Babanoell\Panel\Http\{HttpTransportInterface,HttpResponse,FinanceClient};
use Babanoell\Panel\App\Config;
use Babanoell\Panel\View\Renderer;
use Babanoell\Panel\Http\{LoansClient,PartnersClient,IntegrationsClient};
$checks=0;$failed=0;
function shellCase(string$name,callable$test):void{global$checks,$failed;$checks++;try{$test();echo"[PASS] $name\n";}catch(Throwable$error){$failed++;echo"[FAIL] $name: ".$error->getMessage()."\n";}}
function shellCheck(bool$ok,string$message):void{if(!$ok)throw new RuntimeException($message);}
function shellDom(string$html):DOMXPath{$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);return new DOMXPath($dom);}
$identity=['user'=>['id'=>str_repeat('a',26),'display_name'=>'Synthetic admin'],'roles'=>['super_admin'],'permissions'=>[]];
shellCase('authenticated page uses only CSP-compatible external scripts',static function()use($identity):void{
    $xpath=shellDom(Renderer::page('Synthetic','<p>Fixture</p>',$identity));
    shellCheck($xpath->query('//script[not(@src) and normalize-space(.)!=""]')->length===0,'inline executable script violates strict script-src self');
    shellCheck($xpath->query('//script[contains(@src,"platform.js")]')->length===1,'served application script missing or duplicated');
});
final class ShellTransport implements HttpTransportInterface{
    public function request(string$method,string$url,array$headers=[],?string$body=null,int$timeoutSeconds=6):HttpResponse{return new HttpResponse(200,['data'=>['summary'=>[]]]);}
}
shellCase('finance overview has one bank-cycle quick-access tile',static function()use($identity):void{
    $config=new Config('panel','testing','https://identity.test',str_repeat('0',64));
    $module=new Babanoell\Panel\Finance\FinanceModule(new FinanceClient($config,new ShellTransport()),'synthetic',$identity);
    ob_start();try{$module->handle('/finance','GET');$html=(string)ob_get_contents();}finally{ob_end_clean();}
    shellCheck(shellDom($html)->query('//a[@href="/finance/bank-cycles" and .//strong]')->length===1,'bank-cycle quick-access tile is duplicated');
});
shellCase('settings explain missing service key without claiming complete integration readiness',static function()use($identity):void{
    $config=new Config('panel','testing','https://identity.test',str_repeat('0',64));$transport=new ShellTransport();
    $module=new Babanoell\Panel\Reports\ReportsModule(new LoansClient($config,$transport),new PartnersClient($config,$transport),new FinanceClient($config,$transport),new IntegrationsClient($config,$transport),$config,'synthetic',$identity);
    ob_start();try{$module->handle('/system/settings','GET');$html=(string)ob_get_contents();}finally{ob_end_clean();}
    shellCheck(str_contains($html,'data-service-auth-warning'),'missing service authentication key has no actionable warning');
});
shellCase('configured service key is never rendered in settings',static function()use($identity):void{
    $secret=str_repeat('s',64);$config=new Config('panel','testing','https://identity.test',str_repeat('0',64),6,1800,28800,'https://loans.test','https://documents.test',$secret);$transport=new ShellTransport();
    $module=new Babanoell\Panel\Reports\ReportsModule(new LoansClient($config,$transport),new PartnersClient($config,$transport),new FinanceClient($config,$transport),new IntegrationsClient($config,$transport),$config,'synthetic',$identity);
    ob_start();try{$module->handle('/system/settings','GET');$html=(string)ob_get_contents();}finally{ob_end_clean();}
    shellCheck(!str_contains($html,'data-service-auth-warning'),'configured key incorrectly reported missing');
    shellCheck(!str_contains($html,$secret),'service secret leaked into settings HTML');
});
$ownerRules=dirname($root,2).'/loans.noeel.ir/public_html/src/Domain/PlanRules.php';require_once $ownerRules;
foreach(['Loans\\LoansModule','Acceptor\\AcceptorModule','Applicant\\ApplicantModule']as$shortClass){
    shellCase($shortClass.' sends canonical occupation values accepted by Loans',static function()use($shortClass):void{
        $class='Babanoell\\Panel\\'.$shortClass;$object=(new ReflectionClass($class))->newInstanceWithoutConstructor();$method=new ReflectionMethod($class,'occupationField');
        $xpath=shellDom($method->invoke($object,'official_employee'));$values=[];foreach($xpath->query('//select[@name="occupation"]/option[@value!=""]')as$option)$values[]=$option->getAttribute('value');
        shellCheck($values===array_keys(Babanoell\Loans\Domain\PlanRules::OCCUPATIONS),'occupation option values do not match the owner contract');
        shellCheck($xpath->evaluate('string(//option[@selected]/@value)')==='official_employee','stored canonical occupation is not selected');
    });
    shellCase($shortClass.' keeps posted birth selection when an edit is rejected',static function()use($shortClass):void{
        $before=$_POST;$_POST=['birth_year'=>'1368','birth_month'=>'10','birth_day'=>'11'];
        try{$class='Babanoell\\Panel\\'.$shortClass;$object=(new ReflectionClass($class))->newInstanceWithoutConstructor();$method=new ReflectionMethod($class,'birthDateField');$xpath=shellDom($method->invoke($object,'1350/01/01'));
            shellCheck($xpath->evaluate('string(//select[@name="birth_year"]/option[@selected]/@value)')==='1368','posted birth date replaced by old or empty value');
        }finally{$_POST=$before;}
    });
    shellCase($shortClass.' retains legacy occupation without silently reclassifying it',static function()use($shortClass):void{
        $class='Babanoell\\Panel\\'.$shortClass;$object=(new ReflectionClass($class))->newInstanceWithoutConstructor();$method=new ReflectionMethod($class,'occupationField');$xpath=shellDom($method->invoke($object,'کارمند'));
        shellCheck($xpath->evaluate('string(//option[@selected]/@value)')==='کارمند','legacy category was discarded or inferred');
    });
}
echo"UI shell: $checks checks, $failed failed\n";exit($failed===0?0:1);
