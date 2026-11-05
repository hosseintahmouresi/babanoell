<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$project=dirname(__DIR__,2);
foreach(['TestWorkspace','DisposableMariaDb','LocalPhpCluster']as$name)require_once$project.'/tools/testing/'.$name.'.php';
require_once$project.'/tools/releasing/ReleaseBuilder.php';
use Noel\Testing\{TestWorkspace,DisposableMariaDb,LocalPhpCluster};
use Noel\Releasing\ReleaseBuilder;
$options=getopt('',['mysql-bin:','pdf-runtime-zip:','scenario:','report:']);
if(empty($options['mysql-bin'])){fwrite(STDERR,"Pass --mysql-bin\n");exit(2);}
$workspace=null;$database=null;$cluster=null;$checks=[];$failures=[];$connections=[];$accounts=[];$secret='';$diagnostics=[];$httpOwnersSeen=[];$pdfDownloads=0;
function roleCheck(bool$ok,string$message):void{global$checks,$failures;$checks[]=['ok'=>$ok,'check'=>$message];echo($ok?'[PASS] ':'[FAIL] ').$message."\n";if(!$ok)$failures[]=$message;}
function roleRequire(bool$ok,string$message):void{if(!$ok)throw new RuntimeException($message);}
function roleCall(string$owner,string$path,string$role='super_admin',string$method='GET',?array$body=null,?string$key=null):array{global$cluster,$secret,$accounts;$h=Babanoell\Auth\Platform\ServiceAuth::outbound('panel',$method,explode('?',$path)[0],null,$secret)+['Authorization'=>'Bearer '.$accounts[$role]['token']];if($key!==null)$h['Idempotency-Key']=$key;return$cluster->request($owner,$path,$method,$body,$h);}
function roleStatus(array$r,int$status,string$message):void{roleCheck($r['status']===$status,$message);roleRequire($r['status']===$status,$message.' (HTTP '.$r['status'].', '.($r['json']['error']['code']??'no_error_code').', '.($r['json']['error']['message']??'').')');}
function roleUpload(string$request,string$role,string$file,string$entity='loan_request',string$type='national_card'):array{global$cluster,$secret,$accounts;$path='/api/v1/entities/'.$entity.'/'.$request.'/documents';$h=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','POST',$path,null,$secret)+['Authorization'=>'Bearer '.$accounts[$role]['token']];$lines=[];foreach($h as$k=>$v)$lines[]=$k.': '.$v;$ch=curl_init($cluster->url('documents').$path);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$lines,CURLOPT_TIMEOUT=>20,CURLOPT_POSTFIELDS=>['file'=>new CURLFile($file,'image/png','synthetic-proof.png'),'document_type'=>$type]]);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);return['status'=>$status,'json'=>is_string($raw)?json_decode($raw,true):null];}
try{
    $workspace=TestWorkspace::create($project);$temporary=$workspace->root();ReleaseBuilder::registerAutoload($temporary);
    $database=DisposableMariaDb::start($options['mysql-bin']);$admin=$database->pdo();$dbPort=(int)$admin->query('SELECT @@port')->fetchColumn();
    $cluster=new LocalPhpCluster($temporary);$secret=bin2hex(random_bytes(32));
    foreach(ReleaseBuilder::SERVICES as$service){
        $root=$temporary.'/domains/'.$service.'.noeel.ir/public_html';mkdir($root.'/storage',0700,true);
        $prefix=$service==='identity'?'AUTH':strtoupper($service);
        $env=['APP_ENV'=>'staging','SERVICE_NAME'=>$service,'NOEEL_SERVICE_AUTH_MODE'=>'required','NOEEL_SERVICE_SHARED_SECRET'=>$secret,'FINANCE_GREENPAY_TRANSFERS_ENABLED'=>'0','INTEGRATIONS_GREENPAY_TRANSFERS_ENABLED'=>'0'];
        foreach(ReleaseBuilder::SERVICES as$target)$env[$prefix.'_'.strtoupper($target).'_BASE_URL']=$cluster->url($target,$target==='loans'||($target==='partners'&&$service==='documents'));
        if($service!=='panel'){
            $name='noel_test_'.$service;$password=bin2hex(random_bytes(24));$account=$admin->quote($name)."@'127.0.0.1'";
            $admin->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$admin->exec('CREATE USER '.$account.' IDENTIFIED BY '.$admin->quote($password));$admin->exec('GRANT ALL PRIVILEGES ON `'.$name.'`.* TO '.$account);
            $pdo=new PDO('mysql:host=127.0.0.1;port='.$dbPort.';dbname='.$name.';charset=utf8mb4',$name,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);$pdo->exec("SET time_zone='+00:00'");$connections[$service]=$pdo;
            foreach(['HOST'=>'127.0.0.1','PORT'=>(string)$dbPort,'NAME'=>$name,'USER'=>$name,'PASSWORD'=>$password,'CHARSET'=>'utf8mb4']as$k=>$v)$env[$prefix.'_DB_'.$k]=$v;
            if($service==='integrations')Babanoell\Integrations\Database\Migrator::up($pdo,$root);else{$runner=ReleaseBuilder::namespace($service).'Database\\MigrationRunner';(new$runner($pdo,$root.'/database/migrations'))->up();}
        }
        if($service==='identity')$env+=['AUTH_ENVIRONMENT'=>'staging','AUTH_ALLOW_HTTP_LOGIN_IN_STAGING'=>'true','AUTH_LOGIN_ENABLED'=>'true','AUTH_SESSION_ISSUING_ENABLED'=>'true','AUTH_REFRESH_ENABLED'=>'true','AUTH_REQUIRE_TOKEN_PEPPER'=>'true','AUTH_TOKEN_PEPPER'=>bin2hex(random_bytes(32))];
        if($service==='panel')$env['PANEL_SESSION_ENCRYPTION_KEY']=base64_encode(random_bytes(32));
        file_put_contents($root.'/config/local.env.php',"<?php\nreturn ".var_export($env,true).";\n");file_put_contents($root.'/storage/installed.lock','{"test_owner":"role-workflow"}');
    }
    $withPdf=isset($options['pdf-runtime-zip']);
    if($withPdf){
        $archive=realpath($options['pdf-runtime-zip']);roleRequire($archive!==false&&hash_file('sha256',$archive)==='92ab1a8d9ef1badf1c538c3b7cd107a1a33cc28558c71502f69b270c8d992fc3','Unverified synthetic PDF dependency archive');
        $zip=new ZipArchive();roleRequire($zip->open($archive)===true,'Cannot open verified PDF dependency archive');
        for($i=0;$i<$zip->numFiles;$i++){$name=$zip->getNameIndex($i);roleRequire(is_string($name)&&!str_contains($name,'\\')&&!preg_match('#(^/|(^|/)\.\.(/|$)|:)#',$name),'Unsafe dependency path');}
        roleRequire($zip->extractTo($temporary.'/domains/documents.noeel.ir/public_html'),'Cannot install owned PDF dependencies');$zip->close();
    }
    $auth=$connections['identity'];
    foreach(['super_admin','acceptor','other_acceptor','applicant','operations_expert','bank_expert','other_bank','contract_expert','finance_expert']as$i=>$role){
        $mobile='091200001'.str_pad((string)$i,2,'0',STR_PAD_LEFT);$password=bin2hex(random_bytes(20));$id=bin2hex(random_bytes(13));
        $s=$auth->prepare("INSERT INTO users(id,mobile,display_name,status,password_hash) VALUES(?,?,?,'active',?)");$s->execute([$id,$mobile,'Synthetic '.$role,password_hash($password,PASSWORD_DEFAULT)]);
        $s=$auth->prepare('INSERT INTO user_roles(user_id,role_id) SELECT ?,id FROM roles WHERE name=?');$s->execute([$id,match($role){'other_acceptor'=>'acceptor','other_bank'=>'bank_expert',default=>$role}]);roleRequire($s->rowCount()===1,'Missing seeded role '.$role);
        $accounts[$role]=['id'=>$id,'mobile'=>$mobile,'password'=>$password];
    }
    $cluster->start();
    foreach(ReleaseBuilder::SERVICES as$owner){$health=$cluster->request($owner,'/health');roleCheck($health['status']===200,'actual '.$owner.' owner is healthy');if($health['status']===200)$httpOwnersSeen[]=$owner;}
    foreach($accounts as$role=>$a){$h=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','POST','/api/v1/auth/login',null,$secret);$r=$cluster->request('identity','/api/v1/auth/login','POST',['identifier'=>$a['mobile'],'password'=>$a['password']],$h);roleRequire($r['status']===200&&is_string($r['json']['data']['session']['session_credential']??null),'Role login failed: '.$role);$accounts[$role]['token']=$r['json']['data']['session']['session_credential'];roleCheck(true,'actual Identity login for '.$role);}
    if(($options['scenario']??'')==='cooperation-form'){
        require __DIR__.'/cooperation-form-scenario.php';
    }else{
    $repo=new Babanoell\Loans\Repository\PdoLoanRepository($connections['loans']);$plans=new Babanoell\Loans\Service\PlanService($repo,new Babanoell\Loans\Domain\PlanSettingsValidator());
    $plan=$plans->create($accounts['super_admin']['id'],['code'=>'QA_ROLE_WORKFLOW','name'=>'Synthetic physical workflow','type'=>'market','settings'=>['min_amount'=>1000000,'max_amount'=>1000000000,'active_installments'=>[6,12],'fixed_monthly_rate'=>3,'prepayment_percent'=>20,'supplier_costs_percent'=>1,'intermediary_deductions_percent'=>1,'babanovel_deductions_percent'=>1,'insurance_percent'=>1,'guarantee_check_percent'=>150,'acceptor_commission_percent'=>1,'additional_deductions_percent'=>0,'acceptor_deductions_amount'=>0,'vat_percent'=>10],'required_documents'=>['national_card','guarantor_identity'],'rules'=>['contract_mode'=>'physical','requires_identity_verification'=>false,'requires_bank_validation'=>false]]);$plan=$plans->status($plan['id'],'active');
    $r=roleCall('partners','/api/v1/merchants','super_admin','POST',['code'=>'QA_ROLE','name'=>'Synthetic acceptance merchant','owner_user_id'=>$accounts['acceptor']['id'],'status'=>'active']);roleStatus($r,201,'Partners creates synthetic merchant through actual API');$merchant=$r['json']['data']['merchant']['id']??null;roleRequire(is_string($merchant),'Missing merchant id');
    $r=roleCall('partners','/api/v1/merchants/'.$merchant.'/memberships','super_admin','POST',['user_id'=>$accounts['acceptor']['id'],'membership_role'=>'owner','status'=>'active','is_primary'=>true]);roleStatus($r,201,'merchant membership is assigned by actual Partners owner');
    $payload=['plan_id'=>$plan['id'],'submit'=>false,'full_name'=>'Synthetic Applicant','father_name'=>'Synthetic Father','certificate_number'=>'123','national_code'=>'0012345679','mobile_number'=>'09120000103','birth_date'=>'1368/10/11','postal_code'=>'1234567890','residential_address'=>'Synthetic address','work_address'=>'Synthetic work','occupation'=>'freelancer','product_name'=>'Synthetic order','requested_amount'=>100000000,'order_total'=>100000000,'order_items'=>[['name'=>'Synthetic item','qty'=>1,'unit_price'=>100000000,'total_price'=>100000000]],'installment_count'=>6,'installment_interval'=>1,'first_due_date'=>'1405/10/01'];
    $loanConfig=$temporary.'/domains/loans.noeel.ir/public_html/config/local.env.php';$originalConfig=file_get_contents($loanConfig);$ownedConfig=require$loanConfig;
    $faultFile=$temporary.'/domains/integrations.noeel.ir/public_html/public/qa-membership-fault.php';file_put_contents($faultFile,'<?php header("Content-Type: application/json"); echo \'{"data":{}}\';');
    try{foreach(['unavailable'=>'http://127.0.0.1:1','malformed'=>$cluster->url('integrations').'/qa-membership-fault.php?']as$fault=>$base){$faultConfig=$ownedConfig;$faultConfig['LOANS_PARTNERS_BASE_URL']=$base;file_put_contents($loanConfig,"<?php return ".var_export($faultConfig,true).";\n");$r=roleCall('loans','/api/v1/requests','acceptor','POST',$payload,'qa-role-'.$fault.'-owner');roleCheck($r['status']===503,'unverified '.$fault.' merchant lookup reports service failure instead of missing membership');}}
    finally{file_put_contents($loanConfig,$originalConfig);unlink($faultFile);}
    $r=roleCall('loans','/api/v1/requests','acceptor','POST',$payload,'qa-role-create-1');roleStatus($r,201,'merchant creates draft through actual Loans API');$id=$r['json']['data']['request']['id'];
    roleCheck(($r['json']['data']['request']['merchant_id']??null)===$merchant,'merchant-created case is linked to its actual Partners membership');
    $forged=$payload;$forged['merchant_id']=str_repeat('f',26);roleCheck(roleCall('loans','/api/v1/requests','acceptor','POST',$forged,'qa-role-forged-merchant')['status']===403,'caller cannot create a case for a forged merchant');
    roleCheck(roleCall('loans','/api/v1/requests','other_acceptor','POST',$payload,'qa-role-unlinked-merchant')['status']===409,'unlinked merchant role cannot create an unowned merchant case');
    $retry=roleCall('loans','/api/v1/requests','acceptor','POST',$payload,'qa-role-create-1');roleCheck(($retry['json']['data']['request']['id']??null)===$id,'same operation retries return the same draft');
    foreach(['other_acceptor','applicant','other_bank']as$role)roleCheck(roleCall('loans','/api/v1/requests/'.$id,$role)['status']===403,$role.' cannot read unrelated draft');
    $r=roleCall('loans','/api/v1/requests','applicant','POST',$payload,'qa-role-applicant-create');roleStatus($r,201,'applicant creates its own draft through actual API');$selfId=$r['json']['data']['request']['id'];
    roleCheck(($r['json']['data']['request']['applicant_user_id']??null)===$accounts['applicant']['id'],'applicant ownership is bound by the server');
    roleCheck(roleCall('loans','/api/v1/requests/'.$selfId,'acceptor')['status']===403,'merchant cannot read unassigned applicant case');
    $r=roleCall('finance','/api/v1/requests/'.$id.'/merchant-settlement','finance_expert','POST',['status'=>'settled','settlement_date'=>'2026-11-01','note'=>'Synthetic premature settlement']);
    roleCheck($r['status']===422,'merchant settlement cannot mark an ungranted request settled');
    roleCheck((int)$connections['finance']->query('SELECT COUNT(*) FROM merchant_settlements')->fetchColumn()===0,'premature settlement does not create finance records');
    $beforeGuarantor=$repo->getRequest($id)['row_version'];
    $guarantorData=['full_name'=>'Synthetic Guarantor','relation_label'=>'Synthetic proof only'];
    $r=roleCall('loans','/api/v1/requests/'.$id.'/guarantors','acceptor','POST',['guarantors'=>[$guarantorData]]);roleStatus($r,200,'owner registers a guarantor through actual Loans API');$guarantor=$r['json']['data']['guarantors'][0]['id'];
    roleCheck((int)$repo->getRequest($id)['row_version']>(int)$beforeGuarantor,'guarantor changes advance parent version for grant concurrency');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/submit','acceptor','POST',[]);roleStatus($r,200,'owner submits complete draft');
    roleCheck(($r['json']['data']['request']['status']??null)==='under_review','self-service submission enters review queue');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/assignment','operations_expert','POST',['type'=>'bank_expert','user_id'=>$accounts['bank_expert']['id'],'reason'=>'Synthetic workflow assignment']);roleStatus($r,200,'operations assigns reviewing bank through actual assignment API');
    roleCheck(roleCall('loans','/api/v1/requests/'.$id,'other_bank')['status']===403,'unassigned bank still cannot read assigned case');
    $r=roleCall('loans','/api/v1/requests/'.$id,'bank_expert');roleStatus($r,200,'assigned bank can read its actual case');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/bank-review','bank_expert','POST',['status'=>'approved','note'=>'Synthetic independent review']);roleStatus($r,201,'assigned bank records its review without external verification requirement');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/transition','operations_expert','POST',['status'=>'expert_approved']);roleStatus($r,200,'operations confirms expert-approved workflow stage');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/transition','bank_expert','POST',['status'=>'docs_completion']);roleStatus($r,200,'assigned bank advances to document completion');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/transition','operations_expert','POST',['status'=>'docs_verified']);roleCheck($r['status']===409,'missing required document blocks document approval');
    $fixture=$temporary.'/synthetic-proof.png';file_put_contents($fixture,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zl1sAAAAASUVORK5CYII='));
    $r=roleUpload($id,'other_acceptor',$fixture);roleCheck($r['status']===403,'unrelated merchant cannot upload to the case');
    $r=roleUpload($id,'acceptor',$fixture);roleStatus($r,201,'owner uploads required proof through multipart HTTP');$document=$r['json']['data']['document']['id'];
    $r=roleCall('documents','/api/v1/files/'.$document.'/review','acceptor','POST',['status'=>'approved']);roleCheck($r['status']===403,'uploader cannot approve its own evidence without review permission');
    $r=roleCall('documents','/api/v1/files/'.$document.'/review','operations_expert','POST',['status'=>'approved']);roleStatus($r,200,'operations reviews proof in actual Documents service');
    $r=roleCall('documents','/api/v1/entities/loan_request/'.$id.'/completion','operations_expert');roleCheck($r['status']===200&&($r['json']['data']['complete']??true)===false,'missing guarantor proof still blocks actual completion');
    $r=roleUpload($guarantor,'other_acceptor',$fixture,'loan_guarantor','guarantor_identity');roleCheck($r['status']===403,'unrelated merchant cannot attach proof to guarantor');
    $r=roleUpload($guarantor,'acceptor',$fixture,'loan_guarantor','guarantor_identity');roleStatus($r,201,'owner uploads proof directly to the actual guarantor');$guarantorDocument=$r['json']['data']['document']['id'];
    $r=roleCall('documents','/api/v1/files/'.$guarantorDocument.'/review','operations_expert','POST',['status'=>'approved']);roleStatus($r,200,'operations approves guarantor proof');
    $r=roleCall('documents','/api/v1/entities/loan_request/'.$id.'/completion','operations_expert');roleCheck($r['status']===200&&($r['json']['data']['complete']??false)===true,'actual owner completion confirms applicant and guarantor proof');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/transition','operations_expert','POST',['status'=>'docs_verified']);roleStatus($r,200,'Loans accepts actual Documents evidence');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/readiness');roleCheck($r['status']===200&&($r['json']['data']['readiness']['ready_for_grant']??true)===false,'missing required contracts still block grant');
    foreach(['loan_application','facility_agreement']as$kind){
        $r=roleCall('partners','/api/v1/loan-requests/'.$id.'/contracts','contract_expert','POST',['contract_kind'=>$kind,'mode'=>'physical']);roleStatus($r,201,'contract specialist creates '.$kind.' from actual Loans snapshot');$contract=$r['json']['data']['contract']['id'];
        $r=roleCall('partners','/api/v1/contracts/'.$contract.'/sign-physical','acceptor','POST',[]);roleCheck($r['status']===403,'merchant cannot record privileged physical confirmation');
        if($kind==='loan_application'){
            $privateRoot=$temporary.'/domains/documents.noeel.ir/public_html/storage/private';
            $countFiles=static function()use($privateRoot):int{$n=0;foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($privateRoot,FilesystemIterator::SKIP_DOTS))as$f)if($f->isFile()&&$f->getFilename()!=='.htaccess')$n++;return$n;};$beforeFiles=$countFiles();
            $connections['documents']->exec("CREATE TRIGGER qa_artifact_insert_failure BEFORE INSERT ON documents FOR EACH ROW BEGIN IF NEW.document_type='signed_contract' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic artifact insert failure'; END IF; END");
            try{$r=roleCall('partners','/api/v1/contracts/'.$contract.'/sign-physical','contract_expert','POST',[]);}finally{$connections['documents']->exec('DROP TRIGGER qa_artifact_insert_failure');}
            roleStatus($r,200,'physical confirmation survives explicitly pending artifact persistence');
            roleCheck(($r['json']['data']['contract']['artifact_status']??null)==='pending','failed document insert remains visibly pending');
            roleCheck($countFiles()===$beforeFiles,'failed artifact database insert leaves no orphan private file');
            $r=roleCall('partners','/api/v1/contracts/'.$contract.'/artifact/retry','contract_expert','POST',[]);roleStatus($r,200,'actual owner artifact retry recovers after database failure');
        }elseif($withPdf){
            $pdfCountBefore=(int)$connections['documents']->query("SELECT COUNT(*) FROM documents WHERE document_type='signed_contract_pdf'")->fetchColumn();
            $connections['documents']->exec("CREATE TRIGGER qa_pdf_metadata_failure BEFORE INSERT ON contract_pdf_artifacts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic PDF metadata insert failure'");
            try{$r=roleCall('partners','/api/v1/contracts/'.$contract.'/sign-physical','contract_expert','POST',[]);}finally{$connections['documents']->exec('DROP TRIGGER qa_pdf_metadata_failure');}
            roleStatus($r,200,'physical confirmation retains HTML while PDF metadata write fails');
            roleCheck(empty($r['json']['data']['contract']['pdf_document_id']),'failed PDF metadata remains visibly unarchived');
            roleCheck((int)$connections['documents']->query("SELECT COUNT(*) FROM documents WHERE document_type='signed_contract_pdf'")->fetchColumn()===$pdfCountBefore,'failed PDF metadata insert rolls back its document version and link');
            $r=roleCall('partners','/api/v1/contracts/'.$contract.'/artifact/retry','contract_expert','POST',[]);roleStatus($r,200,'PDF archive retry recovers after metadata failure');
            $q=$connections['documents']->prepare('SELECT COUNT(*) FROM document_links WHERE relation_code=?');$q->execute(['signed_contract_pdf_'.$contract]);roleCheck((int)$q->fetchColumn()===1,'PDF retry leaves exactly one immutable linked document');
        }else{$r=roleCall('partners','/api/v1/contracts/'.$contract.'/sign-physical','contract_expert','POST',[]);roleStatus($r,200,'contract specialist records synthetic physical confirmation');}
        roleCheck(($r['json']['data']['contract']['status']??null)==='signed','signed status belongs to actual Partners revision');
        roleCheck(($r['json']['data']['contract']['artifact_status']??null)==='stored','signed '.$kind.' artifact reaches actual private Documents owner');
        if($withPdf){
            $pdfId=$r['json']['data']['contract']['pdf_document_id']??null;roleCheck(is_string($pdfId)&&preg_match('/^[a-f0-9]{26}$/D',$pdfId)===1,'signed '.$kind.' gets a separately archived PDF');
            if(is_string($pdfId)){$pdf=roleCall('documents','/api/v1/files/'.$pdfId.'/download','contract_expert');$validPdf=$pdf['status']===200&&str_starts_with($pdf['body'],'%PDF-');roleCheck($validPdf,'contract specialist can download immutable PDF over actual HTTP');if($validPdf)$pdfDownloads++;if($kind==='facility_agreement'&&$validPdf)file_put_contents($project.'/build/qa/role-workflow-facility-synthetic.pdf',$pdf['body']);}
        }
        if(($r['json']['data']['contract']['artifact_status']??null)!=='stored'){
            $logLines=preg_grep('/\[documents\].*(runtime error|database error|unexpected error)/',explode("\n",(string)file_get_contents($temporary.'/http-documents.log')));
            $diagnostics[]=['phase'=>'artifact-server-log','messages'=>array_values($logLines)];foreach($logLines as$logLine)echo'[DIAGNOSTIC] '.$logLine."\n";
            $cr=new Babanoell\Partners\Contract\ContractRepository($connections['partners']);$handoff=$cr->createArtifactHandoff($contract);
            $body=['contract_id'=>$contract,'handoff_token'=>$handoff['token'],'sha256'=>$handoff['sha256'],'content_base64'=>base64_encode($handoff['content']),'filename'=>$handoff['filename'],'mime_type'=>$handoff['mime_type']];
            $h=Babanoell\Auth\Platform\ServiceAuth::outbound('partners','POST','/api/v1/contracts/artifacts',json_encode($body,JSON_THROW_ON_ERROR),$secret);
            $probe=$cluster->request('documents','/api/v1/contracts/artifacts','POST',$body,$h);
            $diagnostics[]=['phase'=>'artifact-store','status'=>$probe['status'],'error'=>$probe['json']['error']??null];
            echo'[DIAGNOSTIC] artifact HTTP '.$probe['status'].' '.json_encode($probe['json']['error']??null,JSON_UNESCAPED_UNICODE)."\n";
        }
    }
    $r=roleCall('loans','/api/v1/requests/'.$id.'/readiness');roleCheck($r['status']===200&&($r['json']['data']['readiness']['ready_for_grant']??false)===true,'complete profile proof and real owner contracts permit grant');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/grant','acceptor','POST',['amount'=>100000000]);roleCheck($r['status']===403,'merchant cannot grant its own case');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/grant','operations_expert','POST',['granted_amount'=>100000000,'granted_at'=>'2026-11-01 12:00:00']);roleStatus($r,201,'authorized operations grants after actual owner readiness');
    $r=roleCall('loans','/api/v1/requests/'.$id.'/grant','operations_expert','POST',['amount'=>100000000,'granted_at'=>'2026-11-01 12:00:00']);roleCheck($r['status']===409,'repeated grant is rejected');roleCheck($repo->grantRecord($id)!==null,'grant record persists in actual Loans owner');
    $changedGuarantor=$guarantorData;$changedGuarantor['id']=$guarantor;$changedGuarantor['full_name']='Synthetic changed after grant';
    $r=roleCall('loans','/api/v1/requests/'.$id.'/guarantors','acceptor','POST',['guarantors'=>[$changedGuarantor]]);roleCheck($r['status']===422&&($r['json']['error']['code']??null)==='validation_failed','normal guarantor editing cannot rewrite granted evidence');
    roleCheck(($repo->guarantors($id)[0]['full_name']??null)===$guarantorData['full_name'],'denied post-grant edit preserves guarantor evidence');
    $r=roleCall('finance','/api/v1/requests/'.$id.'/merchant-settlement','acceptor','POST',['status'=>'settled','settlement_date'=>'2026-11-01']);roleCheck($r['status']===403,'merchant cannot settle its own loan');
    $r=roleCall('finance','/api/v1/requests/'.$id.'/merchant-settlement','finance_expert','POST',['status'=>'settled','settlement_date'=>'2026-11-01','note'=>'Synthetic completed workflow']);roleStatus($r,200,'finance specialist records settlement only after grant');
    roleCheck(($r['json']['data']['merchant_settlement']['status']??null)==='settled','actual Finance owns settled result');
    $cycleBody=['merchant_id'=>$merchant,'settlement_date'=>'2026-11-01','description'=>'Synthetic acceptance cycle'];
    roleCheck(roleCall('partners','/api/v1/merchants/'.$merchant,'finance_expert')['status']===403,'finance retains denial of private merchant administration');
    roleCheck(roleCall('partners','/api/v1/directory/merchants/'.$merchant,'finance_expert')['status']===200,'finance has the existing active-directory read permission');
    $r=roleCall('finance','/api/v1/cycles','finance_expert','POST',$cycleBody,'qa-role-cycle-1');roleStatus($r,201,'finance creates actual merchant cycle');$cycle=$r['json']['data']['cycle']['id'];
    $r=roleCall('finance','/api/v1/cycles','finance_expert','POST',$cycleBody,'qa-role-cycle-1');roleCheck(($r['json']['data']['cycle']['id']??null)===$cycle,'cycle retry returns same actual cycle');
    $r=roleCall('finance','/api/v1/cycles/'.$cycle.'/items','finance_expert','POST',['request_id'=>$id,'settlement_amount'=>100000000,'leasing_amount'=>20000000,'merchant_amount'=>70000000],'qa-role-item-bad');roleCheck($r['status']===422,'imbalanced cycle item cannot enter financial ledger');
    $item=['request_id'=>$id,'settlement_amount'=>100000000,'leasing_amount'=>20000000,'merchant_amount'=>80000000];
    $r=roleCall('finance','/api/v1/cycles/'.$cycle.'/items','finance_expert','POST',$item,'qa-role-item-1');roleStatus($r,200,'balanced granted case joins actual finance cycle');
    $r=roleCall('finance','/api/v1/cycles/'.$cycle.'/items','finance_expert','POST',$item,'qa-role-item-1');roleStatus($r,200,'same cycle item operation retries safely');
    $r=roleCall('finance','/api/v1/cycles/'.$cycle.'/close','finance_expert','POST',[]);roleStatus($r,200,'finance closes reconciled synthetic cycle');roleCheck(($r['json']['data']['cycle']['status']??null)==='closed','closed cycle persists in Finance');
    foreach(['acceptor'=>'/acceptor','applicant'=>'/applicant','operations_expert'=>'/loans/tasks?scope=mine','bank_expert'=>'/bank','contract_expert'=>'/contracts/loan/'.$id,'finance_expert'=>'/finance','super_admin'=>'/dashboard']as$role=>$pagePath){
        $cookie=$temporary.'/http-cookies.txt';if(is_file($cookie))unlink($cookie);
        $login=$cluster->request('panel','/login');preg_match('/name="_csrf" value="([^"]+)"/',$login['body'],$csrf);roleRequire(isset($csrf[1]),'Missing local Panel login CSRF');
        $r=$cluster->request('panel','/login','POST',['_csrf'=>$csrf[1],'identifier'=>$accounts[$role]['mobile'],'password'=>$accounts[$role]['password']],[],true);roleCheck(in_array($r['status'],[302,303],true),'actual Panel web login for '.$role);
        $r=$cluster->request('panel',$pagePath);roleCheck($r['status']===200&&!str_contains($r['body'],'Fatal error'),'actual Panel '.$role.' workspace renders');
        if(in_array($role,['acceptor','applicant','bank_expert','finance_expert'],true)){
            roleCheck(in_array($cluster->request('panel','/users')['status'],[403,404],true),$role.' cannot access organization user administration');
            roleCheck(roleCall('identity','/api/v1/admin/users',$role)['status']===403,$role.' is denied by actual Identity user administration API');
        }
    }
    }
}catch(Throwable$error){$failures[]=$error->getMessage();fwrite(STDERR,'[FAIL] role workflow: '.$error->getMessage()."\n");}
finally{if($cluster!==null)$cluster->stop();if($database!==null)$database->close();if($workspace!==null)$workspace->close();}
$report=['generated_at_utc'=>gmdate('c'),'scenario'=>$options['scenario']??'role-workflow','checks'=>$checks,'failures'=>$failures,'diagnostics'=>$diagnostics,'transport_mode'=>'actual loopback HTTP','http_services_reached'=>$httpOwnersSeen,'pdf_runtime_configured'=>$withPdf??false,'actual_pdf_archive_exercised'=>$pdfDownloads===2,'verified_pdf_downloads'=>$pdfDownloads,'real_remote_staging'=>false,'provider_calls'=>false,'production_customer_mutations'=>false,'policy'=>($options['scenario']??'')==='cooperation-form'?'owned synthetic cooperation forms and private document workflow':'owned synthetic physical-contract plan; identity and bank verification disabled only in its policy'];
$path=$options['report']??$project.'/build/test-results/role-workflow.json';if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
echo'Role workflow: '.count($checks).' checks, '.count($failures)." failures\n";exit($failures===[]?0:1);
