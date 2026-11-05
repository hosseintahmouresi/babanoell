<?php
declare(strict_types=1);
spl_autoload_register(static function(string$class):void{$prefix='Babanoell\\Loans\\';if(!str_starts_with($class,$prefix))return;$file=dirname(__DIR__).'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($file))require$file;});
use Babanoell\Loans\Domain\CaseReadiness;
use Babanoell\Loans\Domain\ContractContext;
$failed=0;$checks=0;
function readinessCheck(bool$value,string$message='Unexpected readiness result'):void{if(!$value)throw new RuntimeException($message);}
function readinessCase(string$name,callable$test):void{global$failed,$checks;$checks++;try{$test();echo"[PASS] $name\n";}catch(Throwable$e){$failed++;echo"[FAIL] $name: {$e->getMessage()}\n";}}
readinessCase('case readiness and canonical contract context exist',static function():void{readinessCheck(class_exists(CaseReadiness::class),'CaseReadiness missing');readinessCheck(class_exists(ContractContext::class),'ContractContext missing');});
if(!class_exists(CaseReadiness::class)||!class_exists(ContractContext::class))exit(1);
readinessCase('omitted merchant-access setting normalizes to all without warnings',static function():void{
    set_error_handler(static function(int$level,string$message):never{throw new RuntimeException($message);});
    try{$rules=Babanoell\Loans\Domain\PlanRules::normalize([]);}finally{restore_error_handler();}
    readinessCheck($rules['merchant_access_mode']==='all');
});
$id=str_repeat('a',26);$loan=['id'=>$id,'request_no'=>'LN-SYNTHETIC','status'=>'docs_verified','row_version'=>7,
    'full_name'=>'متقاضی آزمایشی','father_name'=>'پدر','certificate_number'=>'123','national_code'=>'0012345679','mobile_number'=>'09120000000',
    'postal_code'=>'1234567890','birth_date'=>'1990-01-01','residential_address'=>'نشانی ساختگی','work_address'=>'نشانی کار ساختگی',
    'order_items'=>[['name'=>'کالا','qty'=>1,'unit_price'=>1000000,'total_price'=>1000000]],'requested_amount'=>'1000000.00','installment_count'=>6,'first_due_date'=>'2026-12-01',
    'plan_id'=>str_repeat('b',26),'plan_name'=>'طرح آزمایشی','plan_version'=>2,'facility_amount'=>'1000000.00','applicant_user_id'=>null,
    'plan_rules'=>['contract_mode'=>'physical','loan_application_contract_enabled'=>true,'facility_agreement_contract_enabled'=>true,'requires_identity_verification'=>true,'requires_bank_validation'=>true],
    'identity_verification_status'=>'verified','credit_validation_status'=>'verified'];
$proofs=[];foreach(['identity_match','credit_report']as$i=>$type)$proofs[]=['id'=>str_repeat((string)($i+1),26),'verification_type'=>$type,'status'=>'verified','subject_fingerprint'=>hash('sha256','0012345679|09120000000')];
$contracts=[];foreach(['loan_application','facility_agreement']as$i=>$kind)$contracts[]=['id'=>str_repeat((string)($i+3),26),'subject_type'=>'loan_request','subject_id'=>$id,'contract_kind'=>$kind,'revision'=>1,'mode'=>'physical','status'=>'signed','signed_at'=>'2026-10-29 10:00:00','rendered_content'=>'<p>قرارداد آزمایشی</p>','rendered_hash'=>hash('sha256','<p>قرارداد آزمایشی</p>')];
$evaluate=static fn(array$l,?array$d=null,?array$c=null,?array$p=null):array=>CaseReadiness::evaluate($l,$d,$c,$p??$proofs);
readinessCase('complete latest contracts and owner prerequisites permit grant',static function()use($evaluate,$loan,$contracts):void{$r=$evaluate($loan,['complete'=>true],$contracts);readinessCheck($r['ready_for_grant']===true);readinessCheck($r['blockers']===[]);readinessCheck($r['steps'][4]['status']==='ready','ready for grant must not appear already granted');readinessCheck($r['loan_row_version']===7);readinessCheck(count($r['evidence']['contracts'])===2);readinessCheck(!str_contains(json_encode($r),'09120000000'),'readiness exposed personal data');});
readinessCase('mobile handoff uses mobile_number and frozen contract policy',static function()use($loan):void{$c=ContractContext::fromLoan($loan);readinessCheck($c['mobile']==='09120000000');readinessCheck($c['contract_policy']['mode']==='physical');readinessCheck($c['request_id']===$loan['id']);});
foreach(['missing','pending','cancelled','legacy_imported','wrong_subject','wrong_mode','bad_hash','duplicate_revision']as$case){
    readinessCase('required contract blocks grant: '.$case,static function()use($evaluate,$loan,$contracts,$case):void{
        $items=$contracts;
        if($case==='missing')array_pop($items);
        elseif($case==='duplicate_revision'){$copy=$items[1];$copy['id']=str_repeat('f',26);$items[]=$copy;}
        elseif($case==='wrong_subject')$items[1]['subject_id']=str_repeat('c',26);
        elseif($case==='wrong_mode')$items[1]['mode']='digital';
        elseif($case==='bad_hash')$items[1]['rendered_hash']=str_repeat('0',64);
        else$items[1]['status']=$case;
        $r=$evaluate($loan,['complete'=>true],$items);readinessCheck(!$r['ready_for_grant']);readinessCheck($r['steps'][3]['status']!=='complete');
    });
}
readinessCase('a new unsigned revision overrides an old signed version regardless of array order',static function()use($evaluate,$loan,$contracts):void{$new=$contracts[1];$new['id']=str_repeat('f',26);$new['revision']=2;$new['status']='pending';foreach([[$new,...$contracts],[...$contracts,$new]]as$items)readinessCheck(!$evaluate($loan,['complete'=>true],$items)['ready_for_grant']);});
readinessCase('an authorized signed physical reissue preserves digital-to-physical conversion',static function()use($evaluate,$loan,$contracts):void{
    $l=$loan;$l['plan_rules']['contract_mode']='digital';$items=$contracts;foreach($items as&$item)$item['mode']='digital';unset($item);
    $new=$items[1];$new['id']=str_repeat('f',26);$new['revision']=2;$new['mode']='physical';$new['reissued_from_id']=$items[1]['id'];$new['reissue_reason']='Authorized physical conversion';$new['created_by_user_id']=str_repeat('7',26);$items[]=$new;
    readinessCheck($evaluate($l,['complete'=>true],$items)['ready_for_grant'],'Valid per-contract conversion was rejected');
    $items[2]['reissued_from_id']=str_repeat('8',26);readinessCheck(!$evaluate($l,['complete'=>true],$items)['ready_for_grant'],'Broken conversion chain was accepted');
});
readinessCase('disabled contracts do not depend on Partners availability',static function()use($evaluate,$loan):void{$l=$loan;$l['plan_rules']['loan_application_contract_enabled']=false;$l['plan_rules']['facility_agreement_contract_enabled']=false;readinessCheck($evaluate($l,['complete'=>true],null)['ready_for_grant']);});
foreach(['missing_documents','invalid_documents','incomplete_documents','missing_contract_owner']as$case){
    readinessCase('owner uncertainty remains blocked: '.$case,static function()use($evaluate,$loan,$contracts,$case):void{$docs=match($case){'missing_documents'=>null,'invalid_documents'=>['complete'=>'true'],'incomplete_documents'=>['complete'=>false],default=>['complete'=>true]};$r=$evaluate($loan,$docs,$case==='missing_contract_owner'?null:$contracts);readinessCheck(!$r['ready_for_grant']);});
}
readinessCase('credit and identity proof must belong to the current national code/mobile',static function()use($evaluate,$loan,$contracts,$proofs):void{$l=$loan;$l['mobile_number']='09121111111';$r=$evaluate($l,['complete'=>true],$contracts,$proofs);readinessCheck(!$r['ready_for_grant']);readinessCheck($r['steps'][2]['status']==='blocked');});
readinessCase('pending validation cannot be bypassed by signed contracts',static function()use($evaluate,$loan,$contracts):void{$l=$loan;$l['credit_validation_status']='pending';readinessCheck(!$evaluate($l,['complete'=>true],$contracts)['ready_for_grant']);});
readinessCase('a newer failed verification cannot be hidden by an older verified proof',static function()use($evaluate,$loan,$contracts,$proofs):void{$new=$proofs[1];$new['id']=str_repeat('9',26);$new['status']='failed';readinessCheck(!$evaluate($loan,['complete'=>true],$contracts,[$new,...$proofs])['ready_for_grant']);});
readinessCase('draft and already-granted records cannot be granted again',static function()use($evaluate,$loan,$contracts):void{foreach(['draft','granted','rejected','archived']as$status){$l=$loan;$l['status']=$status;readinessCheck(!$evaluate($l,['complete'=>true],$contracts)['ready_for_grant']);}});
readinessCase('archiving an ungranted case does not claim a completed grant',static function()use($evaluate,$loan,$contracts):void{$l=$loan;$l['status']='archived';$l['granted_at']=null;$r=$evaluate($l,['complete'=>true],$contracts);readinessCheck($r['steps'][4]['status']!=='complete');readinessCheck($r['next_action']==='closed');});
readinessCase('profile missing required information blocks final grant',static function()use($evaluate,$loan,$contracts):void{$l=$loan;$l['postal_code']='';readinessCheck(!$evaluate($l,['complete'=>true],$contracts)['ready_for_grant']);});
readinessCase('malformed contract payload fails closed instead of raising a type error',static function()use($evaluate,$loan):void{foreach([[null],[['contract_kind'=>[]]],[['contract_kind'=>'facility_agreement','revision'=>[]]]]as$items)readinessCheck(!$evaluate($loan,['complete'=>true],$items)['ready_for_grant']);});
echo"Case readiness: $checks checks, $failed failed\n";exit($failed?1:0);
