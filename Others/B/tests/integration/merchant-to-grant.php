<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
$helper=$root.'/tools/testing/DisposableMariaDb.php';
if(!is_file($helper)){fwrite(STDERR,"[FAIL] Disposable MariaDB runtime is not implemented\n");exit(1);}
require_once $helper;
require_once $root.'/tools/testing/TestWorkspace.php';
$options=getopt('',['mysql-bin:']);$binary=$options['mysql-bin']??'';
if(!is_string($binary)||$binary===''){fwrite(STDERR,"Pass --mysql-bin=<Windows MariaDB bin directory>\n");exit(2);}
$workspace=null;$database=null;$checks=0;$failure=null;
function integrationCheck(bool$condition,string$message):void{if(!$condition)throw new RuntimeException($message);}
function integrationStep(string$name,callable$test):void{global$checks;$test();$checks++;echo"[PASS] $name\n";}
final class ConcurrentProfilePDO extends PDO{
    private bool$intercept=true;
    public function __construct(private readonly PDO$delegate,private readonly string$id,private readonly ?PDO$otherActor=null){}
    public function prepare(string$query,array$options=[]):PDOStatement|false{
        if($this->intercept&&str_starts_with($query,'UPDATE loan_requests SET ')){
            $this->intercept=false;$s=($this->otherActor??$this->delegate)->prepare("UPDATE loan_requests SET status='docs_verified',row_version=row_version+1 WHERE id=?");$s->execute([$this->id]);
        }
        return$this->delegate->prepare($query,$options);
    }
    public function beginTransaction():bool{return$this->delegate->beginTransaction();}
    public function commit():bool{return$this->delegate->commit();}
    public function rollBack():bool{return$this->delegate->rollBack();}
    public function inTransaction():bool{return$this->delegate->inTransaction();}
}
final class AuditFailurePDO extends PDO{
    public function __construct(private readonly PDO$delegate){}
    public function prepare(string$query,array$options=[]):PDOStatement|false{if(str_starts_with($query,'INSERT INTO loan_request_events'))throw new RuntimeException('Synthetic audit failure');return$this->delegate->prepare($query,$options);}
    public function beginTransaction():bool{return$this->delegate->beginTransaction();}
    public function commit():bool{return$this->delegate->commit();}
    public function rollBack():bool{return$this->delegate->rollBack();}
    public function inTransaction():bool{return$this->delegate->inTransaction();}
}
try{
    $workspace=Noel\Testing\TestWorkspace::create($root);
    $loanRoot=$workspace->root().'/domains/loans.noeel.ir/public_html';
    spl_autoload_register(static function(string$class)use($loanRoot):void{$prefix='Babanoell\\Loans\\';if(str_starts_with($class,$prefix)){$file=$loanRoot.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($file))require$file;}});
    $database=Noel\Testing\DisposableMariaDb::start($binary);$server=$database->pdo();
    $server->exec('CREATE DATABASE noel_test_loans CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo=$database->pdo('noel_test_loans');
    integrationStep('all real Loans migrations apply to an empty isolated database',static function()use($pdo,$loanRoot):void{$m=(new Babanoell\Loans\Database\MigrationRunner($pdo,$loanRoot.'/database/migrations'))->up();integrationCheck(count($m)===26,'Not all migrations ran');});
    $repo=new Babanoell\Loans\Repository\PdoLoanRepository($pdo);
    $plans=new Babanoell\Loans\Service\PlanService($repo,new Babanoell\Loans\Domain\PlanSettingsValidator());
    $calculator=new Babanoell\Loans\Service\CalculationService($repo,new Babanoell\Loans\Calculation\CalculatorRegistry());
    $requests=new Babanoell\Loans\Service\RequestService($repo,$calculator,new Babanoell\Loans\Domain\ScheduleGenerator());
    $workflow=new Babanoell\Loans\Service\WorkflowService($repo,new Babanoell\Loans\Domain\StatusMachine());
    $cases=new Babanoell\Loans\Service\CaseWorkflowService($repo);
    $bank=new Babanoell\Loans\Service\BankCreditService($repo);
    $admin=str_repeat('1',26);$merchant=str_repeat('2',26);$bankUser=str_repeat('3',26);
    $settings=['min_amount'=>1000000,'max_amount'=>1000000000,'active_installments'=>[6,12],
        'fixed_monthly_rate'=>3,'prepayment_percent'=>20,'supplier_costs_percent'=>1,'intermediary_deductions_percent'=>1,'babanovel_deductions_percent'=>1,
        'insurance_percent'=>1,'guarantee_check_percent'=>150,'acceptor_commission_percent'=>1,'additional_deductions_percent'=>0,'acceptor_deductions_amount'=>0,'vat_percent'=>10];
    $plan=$plans->create($admin,['code'=>'TEST_MARKET','name'=>'طرح ساختگی','type'=>'market','settings'=>$settings,'required_documents'=>['national_card'],
        'rules'=>['contract_mode'=>'physical','requires_identity_verification'=>true,'requires_bank_validation'=>true]]);
    $plan=$plans->status($plan['id'],'active');
    $input=['plan_id'=>$plan['id'],'submit'=>false,'full_name'=>'متقاضی ساختگی','father_name'=>'پدر','certificate_number'=>'123','national_code'=>'0012345679',
        'mobile_number'=>'09120000000','birth_date'=>'1368/10/11','postal_code'=>'1234567890','residential_address'=>'نشانی ساختگی','work_address'=>'نشانی کار ساختگی',
        'occupation'=>'freelancer','product_name'=>'کالای ساختگی','requested_amount'=>100000000,'order_total'=>100000000,
        'order_items'=>[['name'=>'کالای ساختگی','qty'=>1,'unit_price'=>100000000,'total_price'=>100000000]],'installment_count'=>6,'installment_interval'=>1,'first_due_date'=>'1405/10/01'];
    $loan=$requests->create($merchant,$input,'operation-integration-0001',Babanoell\Loans\Domain\RequestOrigin::MERCHANT);
    $id=$loan['id'];
    integrationStep('merchant draft preserves ownership and retry returns the same record',static function()use($loan,$merchant,$requests,$input):void{$again=$requests->create($merchant,$input,'operation-integration-0001',Babanoell\Loans\Domain\RequestOrigin::MERCHANT);integrationCheck($again['id']===$loan['id'],'Retry duplicated the request');integrationCheck($loan['acceptor_user_id']===$merchant,'Wrong merchant owner');});
    integrationStep('a different merchant cannot read this case',static function()use($loan):void{$p=new Babanoell\Loans\Security\Principal(str_repeat('4',26),'Other',['acceptor'],['loans.requests.read']);integrationCheck(!(new Babanoell\Loans\Security\RequestAccessPolicy($p))->canRead($loan),'Cross-merchant access accepted');});
    integrationStep('draft profile update advances the optimistic row version',static function()use($repo,$id,$merchant):void{$before=$repo->getRequest($id);$after=$repo->updateDraft($id,['phone_number'=>'02100000000'],$merchant);integrationCheck((int)$after['row_version']===(int)$before['row_version']+1,'Profile change did not advance row version');});
    integrationStep('profile write cannot land after another actor advances the case',static function()use($requests,$input,$merchant,$pdo,$database):void{
        $race=$requests->create($merchant,$input,'operation-integration-race',Babanoell\Loans\Domain\RequestOrigin::MERCHANT);
        $racingRepo=new Babanoell\Loans\Repository\PdoLoanRepository(new ConcurrentProfilePDO($pdo,$race['id'],$database->pdo('noel_test_loans')));$blocked=false;
        try{$racingRepo->updateDraft($race['id'],['full_name'=>'Unexpected concurrent edit'],$merchant);}catch(RuntimeException){$blocked=true;}
        integrationCheck($blocked,'Profile edit ignored a concurrent workflow transition');
        $row=$racingRepo->getRequest($race['id']);integrationCheck($row['full_name']===$race['full_name'],'Rejected profile edit changed the record');
    });
    integrationStep('audit failure rolls back the profile mutation',static function()use($requests,$input,$merchant,$pdo,$repo):void{
        $draft=$requests->create($merchant,$input,'operation-integration-audit',Babanoell\Loans\Domain\RequestOrigin::MERCHANT);
        $failing=new Babanoell\Loans\Repository\PdoLoanRepository(new AuditFailurePDO($pdo));$blocked=false;
        try{$failing->updateDraft($draft['id'],['full_name'=>'Must not persist'],$merchant);}catch(RuntimeException){$blocked=true;}
        integrationCheck($blocked,'Audit write unexpectedly succeeded');integrationCheck($repo->getRequest($draft['id'])['full_name']===$draft['full_name'],'Profile changed without its audit record');
    });
    Babanoell\Loans\Domain\InputValidator::assertStoredRequestSubmittable($loan);
    $loan=$repo->submitForReview($id,$merchant);
    integrationStep('required verification prevents premature expert approval',static function()use($workflow,$id,$admin,$bankUser):void{$blocked=false;try{$workflow->transition($id,$admin,'expert_approved','',$bankUser);}catch(InvalidArgumentException){$blocked=true;}integrationCheck($blocked,'Unverified case was approved');});
    foreach(['identity_match','credit_report']as$type){$v=$bank->queue($id,$bankUser,$type,$type==='identity_match'?'shahkar':'ics24','verification-'.$type.'-integration');$bank->complete($v['id'],$admin,['status'=>'verified','provider_reference'=>'SYNTHETIC-'.$type,'metadata'=>['source'=>'administrative_override','override_reason'=>'Synthetic test fixture only']]);}
    $loan=$workflow->transition($id,$admin,'expert_approved','',$bankUser);$loan=$workflow->transition($id,$bankUser,'docs_completion');
    $signed=[];foreach(['loan_application','facility_agreement']as$i=>$kind)$signed[]=['id'=>str_repeat((string)($i+5),26),'subject_type'=>'loan_request','subject_id'=>$id,'contract_kind'=>$kind,'revision'=>1,'mode'=>'physical','status'=>'signed','signed_at'=>gmdate('Y-m-d H:i:s'),'rendered_content'=>'<p>Synthetic contract</p>','rendered_hash'=>hash('sha256','<p>Synthetic contract</p>')];
    $loan=$workflow->transition($id,$bankUser,'docs_verified');
    integrationStep('incomplete document owner evidence blocks readiness',static function()use($repo,$loan,$signed):void{$r=Babanoell\Loans\Domain\CaseReadiness::evaluate($loan,['complete'=>false],$signed,$repo->verificationRequests($loan['id']));integrationCheck(!$r['ready_for_grant'],'Incomplete documents accepted');});
    integrationStep('missing required contract blocks readiness even after documents verified',static function()use($repo,$loan):void{$r=Babanoell\Loans\Domain\CaseReadiness::evaluate($loan,['complete'=>true],[],$repo->verificationRequests($loan['id']));integrationCheck(!$r['ready_for_grant'],'Missing signatures accepted');});
    $ready=Babanoell\Loans\Domain\CaseReadiness::evaluate($loan,['complete'=>true],$signed,$repo->verificationRequests($id));
    integrationCheck($ready['ready_for_grant'],'Complete synthetic owner evidence was not accepted');
    integrationStep('concurrent row update rolls back the grant insert',static function()use($pdo,$id,$cases,$admin,$loan,$ready):void{
        $pdo->exec("UPDATE loan_requests SET row_version=row_version+1 WHERE id=".$pdo->quote($id));$blocked=false;
        try{$cases->grant($id,$admin,(float)$loan['facility_amount'],gmdate('Y-m-d H:i:s'),'SYNTHETIC-LOAN','SYNTHETIC-CONTRACT',[],(int)$ready['loan_row_version']);}catch(RuntimeException){$blocked=true;}
        integrationCheck($blocked,'Stale readiness was accepted');$s=$pdo->prepare('SELECT COUNT(*) FROM grant_records WHERE request_id=?');$s->execute([$id]);integrationCheck((int)$s->fetchColumn()===0,'Grant insert survived failed compare-and-set');
    });
    $loan=$repo->getRequest($id);$ready=Babanoell\Loans\Domain\CaseReadiness::evaluate($loan,['complete'=>true],$signed,$repo->verificationRequests($id));
    $result=$cases->grant($id,$admin,(float)$loan['facility_amount'],gmdate('Y-m-d H:i:s'),'SYNTHETIC-LOAN','SYNTHETIC-CONTRACT',['readiness'=>$ready['evidence']],$ready['loan_row_version']);
    integrationStep('grant, status and audit persist atomically after fresh readiness',static function()use($result,$repo,$id):void{integrationCheck($result['request']['status']==='granted','Status was not granted');integrationCheck($repo->grantRecord($id)!==null,'Grant missing');$events=$repo->history($id);integrationCheck(count($events)>=5,'Workflow history missing');});
    integrationStep('repeated grant cannot create another record',static function()use($cases,$id,$admin,$loan,$pdo):void{$blocked=false;try{$cases->grant($id,$admin,(float)$loan['facility_amount'],gmdate('Y-m-d H:i:s'));}catch(Throwable){$blocked=true;}integrationCheck($blocked,'Second grant accepted');$s=$pdo->prepare('SELECT COUNT(*) FROM grant_records WHERE request_id=?');$s->execute([$id]);integrationCheck((int)$s->fetchColumn()===1,'Duplicate grant persisted');});
    echo 'Database runtime: '.$server->query('SELECT VERSION()')->fetchColumn()."; owned temporary data only.\n";
}catch(Throwable$e){$failure=$e->getMessage();fwrite(STDERR,"[FAIL] MySQL scenario: $failure\n");}
finally{if($database!==null)$database->close();if($workspace!==null)$workspace->close();}
echo"Merchant-to-grant database scenario: $checks checks, ".($failure===null?'0':'1')." failed\n";exit($failure===null?0:1);
