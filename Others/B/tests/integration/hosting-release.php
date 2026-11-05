<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$project=dirname(__DIR__,2);
require_once$project.'/tools/testing/TestWorkspace.php';
require_once$project.'/tools/testing/DisposableMariaDb.php';
require_once$project.'/tools/testing/LocalPhpCluster.php';
require_once$project.'/tools/releasing/ReleaseBuilder.php';
use Noel\Testing\{TestWorkspace,DisposableMariaDb,LocalPhpCluster};
use Noel\Releasing\ReleaseBuilder;
$options=getopt('',['mysql-bin:','release-dir:','report:']);
if(empty($options['mysql-bin'])||empty($options['release-dir'])){fwrite(STDERR,"Pass --mysql-bin and --release-dir\n");exit(2);}
$release=realpath($options['release-dir']);
if($release===false||!is_file($release.'/release-index.json')){fwrite(STDERR,"Release index missing\n");exit(2);}
$index=json_decode((string)file_get_contents($release.'/release-index.json'),true,512,JSON_THROW_ON_ERROR);
$workspace=null;$database=null;$cluster=null;$checks=0;$failures=[];$details=[];
function hostCheck(bool$condition,string$message):void{global$checks,$failures;$checks++;echo($condition?'[PASS] ':'[FAIL] ').$message."\n";if(!$condition)$failures[]=$message;}
function hostRequire(bool$condition,string$message):void{if(!$condition)throw new RuntimeException($message);}
function runOwnerMigrations(string$service,PDO$pdo,string$root):array{
    if($service==='integrations')return Babanoell\Integrations\Database\Migrator::up($pdo,$root);
    $class=ReleaseBuilder::namespace($service).'Database\\MigrationRunner';return(new $class($pdo,$root.'/database/migrations'))->up();
}
try{
    $workspace=TestWorkspace::create($project);$temporary=$workspace->root();
    ReleaseBuilder::registerAutoload($temporary);
    $database=DisposableMariaDb::start($options['mysql-bin']);$admin=$database->pdo();
    $dbPort=(int)$admin->query('SELECT @@port')->fetchColumn();
    $cluster=new LocalPhpCluster($temporary);$secret=bin2hex(random_bytes(32));$connections=[];$repairFixtures=[];
    foreach(ReleaseBuilder::SERVICES as$service){
        $item=$index['services'][$service]??null;
        hostRequire(is_array($item)&&basename($item['file'])===$item['file'],'Invalid release index entry');
        $archive=$release.'/'.$item['file'];hostRequire(hash_file('sha256',$archive)===$item['sha256'],'Release ZIP changed: '.$service);
        $root=$temporary.'/domains/'.$service.'.noeel.ir/public_html';$storage=$root.'/storage';
        if(!is_dir($storage))mkdir($storage,0700,true);
        $env=['APP_ENV'=>'staging','SERVICE_NAME'=>$service,'NOEEL_SERVICE_AUTH_MODE'=>'required','NOEEL_SERVICE_SHARED_SECRET'=>$secret,
            'FINANCE_GREENPAY_TRANSFERS_ENABLED'=>'0','INTEGRATIONS_GREENPAY_TRANSFERS_ENABLED'=>'0'];
        $prefix=$service==='identity'?'AUTH':strtoupper($service);
        foreach(ReleaseBuilder::SERVICES as$target)$env[$prefix.'_'.strtoupper($target).'_BASE_URL']=$cluster->url($target,true);
        if($service!=='panel'){
            $name='noel_test_'.$service;$password=bin2hex(random_bytes(24));$user=$name;
            $admin->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $account=$admin->quote($user)."@'127.0.0.1'";
            $admin->exec('CREATE USER '.$account.' IDENTIFIED BY '.$admin->quote($password));
            $admin->exec('GRANT ALL PRIVILEGES ON `'.$name.'`.* TO '.$account);
            $pdo=new PDO('mysql:host=127.0.0.1;port='.$dbPort.';dbname='.$name.';charset=utf8mb4',$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
            $connections[$service]=$pdo;$pdo->exec("SET time_zone='+00:00'");
            foreach(['HOST'=>'127.0.0.1','PORT'=>(string)$dbPort,'NAME'=>$name,'USER'=>$user,'PASSWORD'=>$password,'CHARSET'=>'utf8mb4']as$key=>$value)$env[$prefix.'_DB_'.$key]=$value;
        }
        if($service==='identity')$env+=['AUTH_ENVIRONMENT'=>'staging','AUTH_ALLOW_HTTP_LOGIN_IN_STAGING'=>'true','AUTH_LOGIN_ENABLED'=>'true','AUTH_SESSION_ISSUING_ENABLED'=>'true','AUTH_REFRESH_ENABLED'=>'true','AUTH_REQUIRE_TOKEN_PEPPER'=>'true','AUTH_TOKEN_PEPPER'=>bin2hex(random_bytes(32))];
        if($service==='panel')$env['PANEL_SESSION_ENCRYPTION_KEY']=base64_encode(random_bytes(32));
        $private="<?php\nreturn ".var_export($env,true).";\n";
        file_put_contents($root.'/config/local.env.php',$private,LOCK_EX);
        file_put_contents($storage.'/installed.lock',json_encode(['service'=>$service,'version'=>'0.0.0','ui'=>'0.0.0','test_owner'=>'synthetic']));
        file_put_contents($storage.'/private-sentinel.txt','preserve-owned-test-state');
        file_put_contents($root.'/public/install.php.locked','preserve-test-installer-lock');
        $repairCandidate=($index['installation_repair']??false)===true&&in_array($service,['loans','documents','finance','panel'],true);
        if($repairCandidate)file_put_contents($root.'/config/service-auth.local.php','preserve-private-repair-sentinel');
        copy($archive,$storage.'/update.zip');
        $transaction=ReleaseBuilder::namespace($service).'Platform\\ReleaseTransaction';
        $migration=$service==='panel'?null:static fn():array=>runOwnerMigrations($service,$connections[$service],$root);
        $applied=$transaction::apply($storage.'/update.zip',$root,$storage,$item['sha256'],$migration);
        if($service!=='panel'){
            $migrations=$applied['migrations']??[];
            hostCheck(count($migrations)===$item['migration_count'],$service.' updater executes candidate ZIP migrations on its own empty database');
            hostCheck(runOwnerMigrations($service,$connections[$service],$root)===[],$service.' repeated candidate migrations are a no-op');
            $details[$service]['migrations']=count($migrations);
        }
        hostCheck(($applied['copied']??0)===$item['entries']&&!$transaction::pending($storage),$service.' actual updater transaction completes');
        hostCheck(file_get_contents($root.'/config/local.env.php')===$private&&file_get_contents($storage.'/private-sentinel.txt')==='preserve-owned-test-state'&&file_get_contents($root.'/public/install.php.locked')==='preserve-test-installer-lock',$service.' updater preserves private settings, runtime and installer lock');
        if($repairCandidate)hostCheck(file_get_contents($root.'/config/service-auth.local.php')==='preserve-private-repair-sentinel',$service.' updater preserves private repair override');
        $lock=json_decode((string)file_get_contents($storage.'/installed.lock'),true);
        hostCheck(($lock['version']??null)===$item['version']&&($lock['test_owner']??null)==='synthetic',$service.' installed version metadata is synchronized');
        $manifest=json_decode((string)file_get_contents($root.'/release-manifest.json'),true,512,JSON_THROW_ON_ERROR);$valid=true;
        foreach($manifest['files']as$relative=>$meta){$expected=is_string($meta)?$meta:$meta['sha256'];if(hash_file('sha256',$root.'/'.$relative)!==$expected)$valid=false;}
        hostCheck($valid,$service.' every deployed code file matches its manifest');
        // Rehearse interrupted migration recovery without mutating schema or using a real backup.
        $candidate=file_get_contents($root.'/public/index.php');
        $previous=$candidate."\n// synthetic previous file\n";
        file_put_contents($root.'/public/index.php',$previous);
        copy($archive,$storage.'/update.zip');$rejected=false;
        try{$transaction::apply($storage.'/update.zip',$root,$storage,$item['sha256'],static function():array{throw new RuntimeException('Synthetic migration failure');});}catch(RuntimeException){$rejected=true;}
        hostCheck($rejected&&($transaction::state($storage)['phase']??null)==='database_recovery_required',$service.' failed migration leaves an explicit recovery state');
        $guarded=false;try{$transaction::recover($root,$storage,false);}catch(RuntimeException){$guarded=true;}
        hostCheck($guarded,$service.' recovery requires database restoration confirmation');
        $transaction::recover($root,$storage,true);
        hostCheck(!$transaction::pending($storage)&&file_get_contents($root.'/public/index.php')===$previous,$service.' confirmed recovery restores previous code files');
        // Only the synthetic old-file comment differs; remove it before HTTP checks.
        file_put_contents($root.'/public/index.php',$candidate);
        $details[$service]['version']=$item['version'];$details[$service]['updater']='passed';
        if($repairCandidate){
            // Candidate bytes were verified above. Exercise the same installed repair code
            // with disposable installation material, never the real personalized anchor.
            unlink($root.'/config/service-auth.local.php');$env['NOEEL_SERVICE_SHARED_SECRET']='';
            $blank="<?php\nreturn ".var_export($env,true).";\n";file_put_contents($root.'/config/local.env.php',$blank,LOCK_EX);
            $repairClass=ReleaseBuilder::namespace($service).'Platform\\InstallationRepair';
            $capsule=$repairClass::seal($service,$env,$secret);
            file_put_contents($root.'/src/Platform/installation-repair-envelope.json',json_encode($capsule,JSON_THROW_ON_ERROR));
            $repairFixtures[$service]=['root'=>$root,'private'=>$blank];
            $details[$service]['repair_fixture']='synthetic capsule after candidate file integrity check';
        }
    }
    $cluster->start();
    foreach(ReleaseBuilder::SERVICES as$service){
        foreach(['/health','/healthz']as$path){
            $response=$cluster->request($service,$path);$data=$response['json']['data']??$response['json'];
            hostCheck($response['status']===200&&($data['status']??null)==='ok',$service.' installed '.$path.' is healthy over real HTTP');
            if(isset($data['version']))hostCheck($data['version']===$index['services'][$service]['version'],$service.' '.$path.' reports the installed version');
            $details[$service][substr($path,1)]=$response['status'];
        }
    }
    foreach($repairFixtures as$service=>$fixture){
        $root=$fixture['root'];
        hostCheck(is_file($root.'/config/service-auth.local.php'),$service.' first real HTTP request persists repaired private key');
        hostCheck(file_get_contents($root.'/config/local.env.php')===$fixture['private'],$service.' HTTP repair preserves original blank-key private settings exactly');
        $path=$service==='panel'?'/platform-contract':'/api/v1/meta/platform-contract';
        $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','GET',$path,null,$secret);
        $response=$cluster->request($service,$path,'GET',null,$signed);
        hostCheck($response['status']===200&&($response['json']['data']['service_auth']['configured']??false)===true,$service.($service==='panel'?' public metadata confirms repaired configuration visibility':' repaired configuration accepts valid HMAC on owner API metadata'));
    }
    $auth=$connections['identity'];$userId=bin2hex(random_bytes(13));$password=bin2hex(random_bytes(24));
    $statement=$auth->prepare("INSERT INTO users(id,mobile,display_name,status,password_hash) VALUES(?,?,?,'active',?)");
    $statement->execute([$userId,'09120000000','Synthetic local admin',password_hash($password,PASSWORD_DEFAULT)]);
    $statement=$auth->prepare("INSERT INTO user_roles(user_id,role_id) SELECT ?,id FROM roles WHERE name='super_admin'");$statement->execute([$userId]);
    $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','POST','/api/v1/auth/login',null,$secret);
    $login=$cluster->request('identity','/api/v1/auth/login','POST',['identifier'=>'09120000000','password'=>$password],$signed);
    $token=$login['json']['data']['session']['session_credential']??null;
    hostRequire($login['status']===200&&is_string($token),'Local Identity login failed (HTTP '.$login['status'].')');
    hostCheck(true,'real Identity login issues a session for a generated test account');
    $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','GET','/api/v1/auth/me',null,$secret)+['Authorization'=>'Bearer '.$token];
    $me=$cluster->request('identity','/api/v1/auth/me','GET',null,$signed);
    hostCheck($me['status']===200,'real bearer session is accepted by Identity');
    foreach(['identity','loans','documents','partners','finance']as$owner){
        $version=$index['services'][$owner]['version'];
        $loginPage=$cluster->request($owner,'/update.php');
        hostCheck($loginPage['status']===200&&str_contains($loginPage['body'],$version),$owner.' updater login reports current release over actual HTTP');
        $csrfName=$owner==='identity'?'csrf':'_csrf';
        preg_match('/name="'.preg_quote($csrfName,'/').'" value="([^"]+)"/',$loginPage['body'],$nonce);
        hostRequire(isset($nonce[1]),$owner.' updater login CSRF unavailable');
        $webLogin=$cluster->request($owner,'/update.php','POST',[$csrfName=>$nonce[1],'action'=>'login','identifier'=>'09120000000','password'=>$password],[],true);
        $dashboard=$cluster->request($owner,'/update.php');
        hostCheck(in_array($webLogin['status'],[200,302,303],true)&&$dashboard['status']===200&&!str_contains($dashboard['body'],'type="password"'),$owner.' actual updater dashboard is authenticated');
        preg_match_all('/\b(?:Identity|Loans|Documents|Partners|Finance|Noeel) ([0-9]+\.[0-9]+\.[0-9]+)/',$dashboard['body'],$labels);
        hostCheck($labels[1]!==[]&&array_unique($labels[1])===[$version],$owner.' every displayed updater service version agrees with installed release');
    }
    $merchantIds=[];$merchantTokens=[];
    foreach(['09120000001','09120000002']as$position=>$mobile){
        $merchantIds[$position]=bin2hex(random_bytes(13));$merchantPassword=bin2hex(random_bytes(24));
        $statement=$auth->prepare("INSERT INTO users(id,mobile,display_name,status,password_hash) VALUES(?,?,?,'active',?)");
        $statement->execute([$merchantIds[$position],$mobile,'Synthetic merchant '.($position+1),password_hash($merchantPassword,PASSWORD_DEFAULT)]);
        $statement=$auth->prepare("INSERT INTO user_roles(user_id,role_id) SELECT ?,id FROM roles WHERE name='acceptor'");$statement->execute([$merchantIds[$position]]);
        hostRequire($statement->rowCount()===1,'Expected acceptor role missing');
        $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','POST','/api/v1/auth/login',null,$secret);
        $response=$cluster->request('identity','/api/v1/auth/login','POST',['identifier'=>$mobile,'password'=>$merchantPassword],$signed);
        $merchantTokens[$position]=$response['json']['data']['session']['session_credential']??null;
        hostRequire($response['status']===200&&is_string($merchantTokens[$position]),'Synthetic merchant login failed');
    }
    foreach(['loans'=>'/api/v1/plans','documents'=>'/api/v1/entities/loan_request/'.str_repeat('a',26).'/completion','partners'=>'/api/v1/loan-requests/'.str_repeat('a',26).'/contracts','finance'=>'/api/v1/merchant-settlements']as$service=>$path){
        $anonymous=$cluster->request($service,$path);
        hostCheck($anonymous['status']===401,$service.' rejects unsigned unauthenticated API calls');
    }
    $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','GET','/api/v1/plans',null,$secret)+['Authorization'=>'Bearer '.$token];
    $plans=$cluster->request('loans','/api/v1/plans','GET',null,$signed);
    hostCheck($plans['status']===200,'Loans authorizes a real session through the actual Identity owner');
    $repo=new Babanoell\Loans\Repository\PdoLoanRepository($connections['loans']);
    $planService=new Babanoell\Loans\Service\PlanService($repo,new Babanoell\Loans\Domain\PlanSettingsValidator());
    $plan=$planService->create($userId,['code'=>'HOSTING_FIXTURE','name'=>'Synthetic owner handoff','type'=>'market',
        'settings'=>['min_amount'=>1000000,'max_amount'=>1000000000,'active_installments'=>[6,12],'fixed_monthly_rate'=>3,'prepayment_percent'=>20,
            'supplier_costs_percent'=>1,'intermediary_deductions_percent'=>1,'babanovel_deductions_percent'=>1,'insurance_percent'=>1,'guarantee_check_percent'=>150,
            'acceptor_commission_percent'=>1,'additional_deductions_percent'=>0,'acceptor_deductions_amount'=>0,'vat_percent'=>10],
        'required_documents'=>['national_card'],'rules'=>['contract_mode'=>'physical','requires_identity_verification'=>false,'requires_bank_validation'=>false]]);
    $plan=$planService->status($plan['id'],'active');
    $requests=new Babanoell\Loans\Service\RequestService($repo,new Babanoell\Loans\Service\CalculationService($repo,new Babanoell\Loans\Calculation\CalculatorRegistry()),new Babanoell\Loans\Domain\ScheduleGenerator());
    $loan=$requests->create($merchantIds[0],['plan_id'=>$plan['id'],'submit'=>false,'full_name'=>'Synthetic Applicant','father_name'=>'Synthetic Father','certificate_number'=>'123','national_code'=>'0012345679',
        'mobile_number'=>'09120000000','birth_date'=>'1368/10/11','postal_code'=>'1234567890','residential_address'=>'Synthetic address','work_address'=>'Synthetic work',
        'occupation'=>'freelancer','product_name'=>'Synthetic order','requested_amount'=>100000000,'order_total'=>100000000,
        'order_items'=>[['name'=>'Synthetic item','qty'=>1,'unit_price'=>100000000,'total_price'=>100000000]],'installment_count'=>6,'installment_interval'=>1,'first_due_date'=>'1405/10/01'],
        'hosting-fixture-operation',Babanoell\Loans\Domain\RequestOrigin::MERCHANT);
    $statement=$connections['loans']->prepare("UPDATE loan_requests SET status='docs_verified',row_version=row_version+1 WHERE id=?");$statement->execute([$loan['id']]);
    foreach(['loans'=>'/api/v1/requests/'.$loan['id'],'documents'=>'/api/v1/entities/loan_request/'.$loan['id'].'/completion','partners'=>'/api/v1/loan-requests/'.$loan['id'].'/contracts']as$service=>$path){
        foreach($merchantTokens as$position=>$merchantToken){
            $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','GET',$path,null,$secret)+['Authorization'=>'Bearer '.$merchantToken];
            $response=$cluster->request($service,$path,'GET',null,$signed);
            hostCheck($response['status']===($position===0?200:403),$service.($position===0?' allows the actual merchant owner':' rejects another authenticated merchant'));
        }
    }
    $path='/api/v1/requests/'.$loan['id'].'/readiness';
    $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','GET',$path,null,$secret)+['Authorization'=>'Bearer '.$token];
    $ready=$cluster->request('loans',$path,'GET',null,$signed);$readiness=$ready['json']['data']['readiness']??null;
    hostCheck($ready['status']===200&&is_array($readiness)&&$readiness['ready_for_grant']===false,'readiness uses actual Documents and Partners HTTP owners and blocks incomplete evidence');
    if(is_array($readiness)){
        $steps=array_column($readiness['steps'],'status','code');
        hostCheck(($steps['documents']??null)==='blocked'&&($steps['contracts']??null)==='blocked','owner evidence is incomplete rather than unavailable or fabricated');
    }
    $path='/api/v1/requests/'.$loan['id'].'/grant';
    $signed=Babanoell\Auth\Platform\ServiceAuth::outbound('panel','POST',$path,null,$secret)+['Authorization'=>'Bearer '.$token];
    $grant=$cluster->request('loans',$path,'POST',['ready'=>true,'amount'=>100000000,'granted_at'=>'2026-10-29 12:00:00'], $signed);
    hostCheck($grant['status']===409&&$repo->grantRecord($loan['id'])===null,'actual grant API rejects incomplete owner evidence despite browser ready=true');
    $loginPage=$cluster->request('panel','/login');
    preg_match('/name="_csrf" value="([^"]+)"/',$loginPage['body'],$csrf);
    hostRequire($loginPage['status']===200&&isset($csrf[1]),'Panel login page/CSRF unavailable');
    $panelLogin=$cluster->request('panel','/login','POST',['_csrf'=>$csrf[1],'identifier'=>'09120000000','password'=>$password],[],true);
    hostCheck(in_array($panelLogin['status'],[302,303],true),'Panel web login succeeds through actual Identity with a bound CSRF session');
    $panelDashboard=$cluster->request('panel','/');
    hostCheck($panelDashboard['status']===200,'authenticated Panel dashboard renders through actual service clients');
}catch(Throwable$error){$failures[]=$error->getMessage();fwrite(STDERR,'[FAIL] hosting rehearsal: '.$error->getMessage()."\n");}
finally{if($cluster!==null)$cluster->stop();if($database!==null)$database->close();if($workspace!==null)$workspace->close();}
$report=['generated_at_utc'=>gmdate('c'),'checks'=>$checks,'failures'=>$failures,'services'=>$details,'real_remote_staging'=>false,'provider_calls'=>false];
$reportPath=$options['report']??$project.'/build/test-results/hosting-release.json';
if(!is_dir(dirname($reportPath)))mkdir(dirname($reportPath),0700,true);
file_put_contents($reportPath,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n",LOCK_EX);
echo'Hosting rehearsal: '.$checks.' checks, '.count($failures)." failures\n";exit($failures===[]?0:1);
