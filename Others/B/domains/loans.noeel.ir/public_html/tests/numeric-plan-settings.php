<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);spl_autoload_register(static function(string$class)use($root):void{$prefix='Babanoell\\Loans\\';if(str_starts_with($class,$prefix)){$file=$root.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($file))require$file;}});
use Babanoell\Loans\Domain\PlanSettingsValidator;
use Babanoell\Loans\Calculation\CalculatorRegistry;
use Babanoell\Loans\Service\CalculationService;
$checks=0;$failed=0;
function numericCase(string$name,callable$test):void{global$checks,$failed;$checks++;try{$test();echo"[PASS] $name\n";}catch(Throwable$error){$failed++;echo"[FAIL] $name: ".$error->getMessage()."\n";}}
function numericCheck(bool$ok,string$message):void{if(!$ok)throw new RuntimeException($message);}
$fixture=json_decode((string)file_get_contents(__DIR__.'/fixtures/live-wordpress-leasing.json'),true,512,JSON_THROW_ON_ERROR);
$validator=new PlanSettingsValidator();$registry=new CalculatorRegistry();
numericCase('accepted localized plan numbers become canonical before persistence',static function()use($validator,$fixture):void{
    numericCheck($validator->validate('leasing',$fixture['settings'])===[],'Live reference settings unexpectedly invalid');
    $s=$validator->normalized($fixture['settings']);
    foreach(['min_amount'=>1000000000,'max_amount'=>3000000000,'other_deductions_amount'=>1000000]as$key=>$expected)
        numericCheck(is_numeric($s[$key])&&(float)$s[$key]===(float)$expected,'Formatted amount was not canonicalized: '.$key);
});
numericCase('localized decimal percentages preserve their actual value',static function()use($validator):void{
    $s=$validator->normalized(['interest_rate'=>'۲۶٪','effective_interest_rate'=>'٥٢٫٢٥','supplier_costs_percent'=>'۶٫۵','credit_share_percent'=>'۱۰۰']);
    foreach(['interest_rate'=>26,'effective_interest_rate'=>52.25,'supplier_costs_percent'=>6.5,'credit_share_percent'=>100]as$key=>$expected)
        numericCheck(is_numeric($s[$key])&&(float)$s[$key]===(float)$expected,'Localized decimal changed or remained nonnumeric: '.$key);
});
foreach($fixture['expected']as$key=>$expected)numericCase('live WordPress sample matches '.$key,static function()use($registry,$validator,$fixture,$key,$expected):void{
    $r=$registry->calculate('leasing',$fixture['amount'],$fixture['installments'],$fixture['interval'],$validator->normalized($fixture['settings']));
    numericCheck(isset($r[$key])&&(float)$r[$key]===(float)$expected,'Reference '.$expected.' differs from '.($r[$key]??'missing'));
});
numericCase('legacy stored localized settings are handled at calculator boundary',static function()use($registry,$fixture):void{
    $r=$registry->calculate('leasing',$fixture['amount'],$fixture['installments'],$fixture['interval'],$fixture['settings']);
    numericCheck((float)$r['operationCostWithVat']===206346902.0,'Existing stored formatted amount was silently interpreted as zero');
});
numericCase('formatted market plan gives the same results as its canonical equivalent',static function()use($registry):void{
    $plain=['fixed_monthly_rate'=>3,'prepayment_percent'=>20,'supplier_costs_percent'=>1,'intermediary_deductions_percent'=>0.5,'babanovel_deductions_percent'=>1,'insurance_percent'=>0.5,'guarantee_check_percent'=>130,'acceptor_commission_percent'=>2,'additional_deductions_percent'=>0,'acceptor_deductions_amount'=>1000000,'vat_percent'=>10];
    $localized=$plain;$localized['fixed_monthly_rate']='۳';$localized['prepayment_percent']='۲۰٪';$localized['intermediary_deductions_percent']='۰٫۵';$localized['acceptor_deductions_amount']='۱٬۰۰۰٬۰۰۰';
    numericCheck($registry->calculate('market',100000000,12,1,$plain)===$registry->calculate('market',100000000,12,1,$localized),'Formatted market settings change the calculation');
});
numericCase('invalid and blank required rates remain invalid rather than becoming zero',static function()use($validator,$fixture):void{
    foreach(['not-a-rate','']as$bad){$s=$fixture['settings'];$s['interest_rate']=$bad;$n=$validator->normalized($s);
        numericCheck($n['interest_rate']===$bad,'Invalid rate was silently coerced');numericCheck($validator->validate('leasing',$n)!==[],'Invalid required rate accepted');}
});
numericCase('service accepts localized legacy plan bounds and installment rules',static function()use($fixture):void{
    $service=(new ReflectionClass(CalculationService::class))->newInstanceWithoutConstructor();
    $settings=$fixture['settings'];$settings['min_interval']='۱';$settings['max_interval']='۱';$settings['active_installments']='۱۲،۱۸،۲۴';
    $service->validateInput(['type'=>'leasing','settings'=>$settings],$fixture['amount'],12,1);
});
numericCase('localized legacy bounds still reject amounts and schedules outside plan rules',static function()use($fixture):void{
    $service=(new ReflectionClass(CalculationService::class))->newInstanceWithoutConstructor();
    $plan=['type'=>'leasing','settings'=>$fixture['settings']];
    foreach([[999999999,12,1],[3000000001,12,1],[1000000000,13,1],[1000000000,12,2]]as[$amount,$count,$interval]){
        $rejected=false;try{$service->validateInput($plan,$amount,$count,$interval);}catch(InvalidArgumentException){$rejected=true;}
        numericCheck($rejected,'Out-of-policy calculation accepted');
    }
});
numericCase('accepted localized installment arrays are canonical before validation',static function()use($validator,$fixture):void{
    $settings=$fixture['settings'];$settings['active_installments']=['۱۲','۱۸','۲۴'];
    numericCheck($validator->validate('leasing',$settings)===[],'Localized installment array unexpectedly invalid');
    $normalized=$validator->normalized($settings);
    numericCheck($normalized['active_installments']===[12,18,24],'Accepted installment array remained localized');
    $service=(new ReflectionClass(CalculationService::class))->newInstanceWithoutConstructor();
    $service->validateInput(['type'=>'leasing','settings'=>$settings],$fixture['amount'],12,1);
});
numericCase('canonicalization is idempotent and preserves unrelated rule fields',static function()use($validator,$fixture):void{
    $s=$fixture['settings']+['custom_rule'=>['keep'=>'unchanged']];$n=$validator->normalized($s);
    numericCheck($validator->normalized($n)===$n,'Normalization is not idempotent');numericCheck($n['custom_rule']===$s['custom_rule'],'Unrelated rule changed');
});
echo"Numeric plan settings: $checks checks, $failed failed\n";exit($failed===0?0:1);
