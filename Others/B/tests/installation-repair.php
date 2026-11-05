<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once dirname(__DIR__).'/tools/testing/TestWorkspace.php';
require_once dirname(__DIR__).'/tools/testing/ProcessRunner.php';
use Noel\Testing\TestWorkspace;
$checks=0;$failures=0;
function repairCase(string$name,callable$test):void{global$checks,$failures;$checks++;try{$test();echo"[PASS] $name\n";}catch(Throwable$e){$failures++;echo"[FAIL] $name: ".$e->getMessage()."\n";}}
function repairAssert(bool$ok,string$message):void{if(!$ok)throw new RuntimeException($message);}
$project=dirname(__DIR__);$workspace=TestWorkspace::create($project);
try{
foreach(['loans','documents','finance','panel']as$service){
    $root=$workspace->root().'/domains/'.$service.'.noeel.ir/public_html';
    $class='Babanoell\\'.ucfirst($service).'\\Platform\\InstallationRepair';
    $file=$root.'/src/Platform/InstallationRepair.php';
    repairCase($service.' repair implementation exists',static function()use($file):void{repairAssert(is_file($file),'InstallationRepair missing');});
    if(!is_file($file))continue;require_once$file;
    $prefix=strtoupper($service);$anchor=bin2hex(random_bytes(24));$secret=bin2hex(random_bytes(32));
    $local=['SERVICE_NAME'=>$service,'APP_ENV'=>'production','NOEEL_SERVICE_SHARED_SECRET'=>'','UNRELATED'=>'preserve',
        $prefix.'_DB_PASSWORD'=>$anchor,$prefix.'_DB_NAME'=>'synthetic_'.$service,$prefix.'_DB_USER'=>'synthetic_user',
        'PANEL_SESSION_ENCRYPTION_KEY'=>$anchor];
    $main=$root.'/config/local.env.php';$original="<?php\nreturn ".var_export($local,true).";\n";file_put_contents($main,$original);
    $override=$root.'/config/service-auth.local.php';$payload=$root.'/src/Platform/installation-repair-envelope.json';
    $envelope=$class::seal($service,$local,$secret);
    $write=static function(array$value)use($payload):void{file_put_contents($payload,json_encode($value,JSON_THROW_ON_ERROR));};
    repairCase($service.' capsule contains neither plaintext shared key nor anchor',static function()use($envelope,$secret,$anchor):void{$raw=json_encode($envelope,JSON_THROW_ON_ERROR);repairAssert(!str_contains($raw,$secret)&&!str_contains($raw,$anchor),'Plaintext private material exposed');});
    repairCase($service.' effective existing key wins without any private writes',static function()use($class,$root,$service,$local,$override,$secret,$write,$envelope):void{$write($envelope);$r=$class::resolve($root,$service,$local,$secret);repairAssert($r['secret']===$secret&&$r['status']==='existing'&&!file_exists($override),'Existing key changed or file created');});
    repairCase($service.' wrong anchor fails closed',static function()use($class,$root,$service,$local,$override,$write,$envelope,$prefix):void{$write($envelope);$wrong=$local;$wrong[$prefix.'_DB_PASSWORD']=str_repeat('wrong-secret-',4);$wrong['PANEL_SESSION_ENCRYPTION_KEY']=str_repeat('wrong-secret-',4);$r=$class::resolve($root,$service,$wrong);repairAssert($r['secret']===''&&!file_exists($override),'Wrong installation provisioned');});
    repairCase($service.' tampered ciphertext fails closed',static function()use($class,$root,$service,$local,$override,$write,$envelope):void{$bad=$envelope;$bytes=base64_decode($bad['ciphertext'],true);$bytes[0]=chr(ord($bytes[0])^1);$bad['ciphertext']=base64_encode($bytes);$write($bad);$r=$class::resolve($root,$service,$local);repairAssert($r['secret']===''&&!file_exists($override),'Tampered capsule accepted');});
    repairCase($service.' wrong service and malformed capsule fail closed',static function()use($class,$root,$service,$local,$override,$write,$envelope,$payload):void{foreach([['service'=>'identity'],['schema'=>99],['salt'=>'bad'],['nonce'=>'bad'],['ciphertext'=>''],['opslimit'=>999999999]]as$change){$write(array_replace($envelope,$change));$r=$class::resolve($root,$service,$local);repairAssert($r['secret']===''&&!file_exists($override),'Invalid envelope accepted');}file_put_contents($payload,str_repeat('x',9000));$r=$class::resolve($root,$service,$local);repairAssert($r['secret']===''&&!file_exists($override),'Oversized envelope accepted');});
    repairCase($service.' conflicting override remains byte-for-byte untouched',static function()use($class,$root,$service,$local,$override,$write,$envelope):void{$write($envelope);file_put_contents($override,'malformed existing override');$r=$class::resolve($root,$service,$local);repairAssert($r['secret']===''&&file_get_contents($override)==='malformed existing override','Conflicting override replaced');unlink($override);});
    repairCase($service.' missing key repairs once and preserves main settings exactly',static function()use($class,$root,$service,$local,$override,$write,$envelope,$secret,$main,$original):void{$write($envelope);$r=$class::resolve($root,$service,$local);repairAssert($r['secret']===$secret&&$r['status']==='repaired'&&is_file($override),'Missing key not persisted');repairAssert(file_get_contents($main)===$original,'Main private configuration changed');});
    repairCase($service.' persisted override survives removed capsule and changed anchor',static function()use($class,$root,$service,$local,$payload,$secret):void{unlink($payload);$wrong=$local;$wrong['PANEL_SESSION_ENCRYPTION_KEY']='';$wrong[strtoupper($service).'_DB_PASSWORD']='';$r=$class::resolve($root,$service,$wrong);repairAssert($r['secret']===$secret&&$r['status']==='stored','Persisted override depends on original capsule/crypto');});
    repairCase($service.' later explicit host key overrides repaired key',static function()use($class,$root,$service,$local,$override):void{$before=file_get_contents($override);$r=$class::resolve($root,$service,$local,str_repeat('new-explicit-key-',4));repairAssert($r['secret']===str_repeat('new-explicit-key-',4)&&file_get_contents($override)===$before,'Explicit host configuration overwritten');});
    repairCase($service.' env loader reads repaired key without changing unrelated settings',static function()use($root,$service,$secret):void{
        $script=$root.'/tests/repair-loader-probe.php';
        $function='babanoell_'.$service.'_env';$load='babanoell_'.$service.'_load_env';
        $code='<?php if(($argv[1]??"")==="empty-runtime")putenv("NOEEL_SERVICE_SHARED_SECRET="); require '.var_export($root.'/config/env.php',true).'; '.$load.'(); echo json_encode(["secret"=>'.$function.'("NOEEL_SERVICE_SHARED_SECRET",""),"other"=>'.$function.'("UNRELATED",""),"env"=>'.$function.'("APP_ENV","")]);';
        file_put_contents($script,$code);$extension=dirname(PHP_BINARY).'/ext/php_sodium.dll';$cmd=[PHP_BINARY,'-n'];if(is_file($extension))$cmd=[...$cmd,'-d','extension='.$extension];
        $env=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP','TMPDIR']as$key){$v=getenv($key);if($v!==false)$env[$key]=$v;}
        $r=Noel\Testing\ProcessRunner::run([...$cmd,$script],$root,$env,30);$data=json_decode($r['output'],true);
        repairAssert($r['exit_code']===0&&is_array($data)&&$data['secret']===$secret&&$data['other']==='preserve'&&$data['env']==='production','Loader failed or unrelated precedence changed');
    });
    repairCase($service.' fresh loader provisions and preserves runtime precedence',static function()use($root,$service,$secret,$main,$local,$override,$write,$envelope):void{
        $script=$root.'/tests/repair-loader-probe.php';$extension=dirname(PHP_BINARY).'/ext/php_sodium.dll';$cmd=[PHP_BINARY,'-n'];if(is_file($extension))$cmd=[...$cmd,'-d','extension='.$extension];
        $base=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP','TMPDIR']as$key){$v=getenv($key);if($v!==false)$base[$key]=$v;}
        $cases=[['runtime'=>null,'local'=>'','expected'=>$secret,'created'=>true],['runtime'=>'','local'=>'','expected'=>$secret,'created'=>true],['runtime'=>'runtime-key','local'=>'local-key','expected'=>$service==='loans'||$service==='documents'?'local-key':'runtime-key','created'=>false],['runtime'=>'','local'=>'local-key','expected'=>$service==='finance'?$secret:'local-key','created'=>$service==='finance']];
        foreach($cases as$case){if(is_file($override))unlink($override);$settings=$local;$settings['NOEEL_SERVICE_SHARED_SECRET']=$case['local'];file_put_contents($main,"<?php return ".var_export($settings,true).";");$write($envelope);$env=$base;if($case['runtime']!==null)$env['NOEEL_SERVICE_SHARED_SECRET']=$case['runtime'];
            $args=$case['runtime']===''?['empty-runtime']:[];
            $r=Noel\Testing\ProcessRunner::run([...$cmd,$script,...$args],$root,$env,30);$data=json_decode($r['output'],true);
            repairAssert($r['exit_code']===0&&is_array($data)&&$data['secret']===$case['expected']&&is_file($override)===$case['created'],'Fresh loader precedence/provisioning failed');
        }
    });
    repairCase($service.' updater and transaction protect private override',static function()use($root,$service):void{
        $ns='Babanoell\\'.ucfirst($service).'\\';require_once$root.'/src/Update/UpdateTool.php';$tool=$ns.'Update\\UpdateTool';$method=new ReflectionMethod($tool,'protected');repairAssert($method->invoke(new $tool(),'config/service-auth.local.php')===true,'Updater does not protect override');
        require_once$root.'/src/Platform/ReleaseTransaction.php';$transaction=$ns.'Platform\\ReleaseTransaction';$method=new ReflectionMethod($transaction,'destination');$rejected=false;try{$method->invoke(null,$root,'config/service-auth.local.php');}catch(RuntimeException){$rejected=true;}repairAssert($rejected,'Transaction permits overwrite of private override');
    });
    repairCase($service.' saved override loads without Sodium or capsule',static function()use($root,$service,$secret,$class,$local,$main,$override,$write,$envelope,$payload):void{
        if(is_file($override))unlink($override);file_put_contents($main,"<?php return ".var_export($local,true).";");$write($envelope);$class::resolve($root,$service,$local);unlink($payload);
        $env=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP','TMPDIR']as$key){$v=getenv($key);if($v!==false)$env[$key]=$v;}
        $r=Noel\Testing\ProcessRunner::run([PHP_BINARY,'-n',$root.'/tests/repair-loader-probe.php'],$root,$env,30);$data=json_decode($r['output'],true);
        repairAssert($r['exit_code']===0&&is_array($data)&&$data['secret']===$secret,'Stored override needs capsule/Sodium');
        $r=Noel\Testing\ProcessRunner::run([PHP_BINARY,'-n',$override],$root,$env,30);repairAssert($r['exit_code']===0&&$r['output']==='','Direct PHP execution exposes override data');
    });
    if($service!=='panel')repairCase($service.' updater SSO and user portal use repaired effective key',static function()use($root,$secret):void{
        $script=$root.'/tests/repair-sso-probe.php';
        $code='<?php require '.var_export($root.'/src/Sso/UpdaterBridge.php',true).';require '.var_export($root.'/src/Sso/UserPortal.php',true).'; $u=new ReflectionMethod("NoelUpdaterSso","secret");$p=new ReflectionMethod("NoelUserPortal","secret");echo json_encode([$u->invoke(null,'.var_export($root,true).'),$p->invoke(null,'.var_export($root,true).')]);';
        file_put_contents($script,$code);$env=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP','TMPDIR']as$key){$v=getenv($key);if($v!==false)$env[$key]=$v;}
        $r=Noel\Testing\ProcessRunner::run([PHP_BINARY,'-n',$script],$root,$env,30);$data=json_decode($r['output'],true);
        repairAssert($r['exit_code']===0&&$data===[$secret,$secret],'SSO bypasses repaired configuration');
    });
    repairCase($service.' missing Sodium and disabled hardlinks do not persist private data',static function()use($root,$service,$override,$write,$envelope,$main,$local):void{
        if(is_file($override))unlink($override);file_put_contents($main,"<?php return ".var_export($local,true).";");$write($envelope);
        $probe=$root.'/tests/repair-failure-probe.php';$class='Babanoell\\'.ucfirst($service).'\\Platform\\InstallationRepair';
        file_put_contents($probe,'<?php require '.var_export($root.'/src/Platform/InstallationRepair.php',true).';$r='.$class.'::resolve('.var_export($root,true).','.var_export($service,true).',require '.var_export($main,true).');echo json_encode(["status"=>$r["status"],"empty"=>$r["secret"]===""]);');
        $env=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP','TMPDIR']as$key){$v=getenv($key);if($v!==false)$env[$key]=$v;}
        $r=Noel\Testing\ProcessRunner::run([PHP_BINARY,'-n',$probe],$root,$env,30);$data=json_decode($r['output'],true);
        repairAssert($r['exit_code']===0&&$data===['status'=>'crypto_unavailable','empty'=>true]&&!file_exists($override),'Missing crypto changed configuration');
        $ext=dirname(PHP_BINARY).'/ext/php_sodium.dll';$command=[PHP_BINARY,'-n'];if(is_file($ext))$command=[...$command,'-d','extension='.$ext];else$command=[...$command,'-d','extension=sodium'];
        $r=Noel\Testing\ProcessRunner::run([...$command,'-d','disable_functions=link',$probe],$root,$env,30);$data=json_decode($r['output'],true);
        repairAssert($r['exit_code']===0&&$data===['status'=>'write_unavailable','empty'=>true]&&!file_exists($override),'Failed publication changed configuration');
        repairAssert((glob($root.'/config/.service-auth-repair-*.tmp')?:[])===[],'Private temporary data left behind');
        $lock=$root.'/config/.service-auth-repair.lock';if(is_file($lock))unlink($lock);mkdir($lock);
        $r=Noel\Testing\ProcessRunner::run([...$command,$probe],$root,$env,30);$data=json_decode($r['output'],true);rmdir($lock);
        repairAssert($r['exit_code']===0&&$data===['status'=>'write_unavailable','empty'=>true]&&!file_exists($override),'Unavailable write-lock changed configuration');
    });
    repairCase($service.' simultaneous first requests publish one complete private override',static function()use($root,$service,$class,$override,$secret,$local):void{
        $probe=$root.'/tests/repair-failure-probe.php';$extension=dirname(PHP_BINARY).'/ext/php_sodium.dll';$command=[PHP_BINARY,'-n'];if(is_file($extension))$command=[...$command,'-d','extension='.$extension];else$command=[...$command,'-d','extension=sodium'];
        $env=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP','TMPDIR']as$key){$v=getenv($key);if($v!==false)$env[$key]=$v;}
        $children=[];$outputs=[];
        try{
            for($i=0;$i<3;$i++){$pipes=[];$process=proc_open([...$command,$probe],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,$env);repairAssert(is_resource($process),'Concurrent PHP process failed');fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$children[]=['process'=>$process,'out'=>$pipes[1],'err'=>$pipes[2],'output'=>''];}
            $deadline=microtime(true)+30;
            do{$running=false;foreach($children as&$child){$child['output'].=stream_get_contents($child['out']);$state=proc_get_status($child['process']);$running=$running||$state['running'];}unset($child);if($running)usleep(10000);}while($running&&microtime(true)<$deadline);
            repairAssert(!$running,'Concurrent repair timed out');
            foreach($children as$child){$outputs[]=json_decode($child['output'].stream_get_contents($child['out']),true);}
        }finally{foreach($children as$child){if(proc_get_status($child['process'])['running'])proc_terminate($child['process']);fclose($child['out']);fclose($child['err']);proc_close($child['process']);}}
        $statuses=array_column($outputs,'status');sort($statuses);
        repairAssert($statuses===['repaired','stored','stored'],'Concurrent requests did not converge on one publication');
        repairAssert(array_column($outputs,'empty')===[false,false,false],'A worker returned an empty effective key');
        $r=$class::resolve($root,$service,$local);repairAssert($r['secret']===$secret&&$r['status']==='stored','Published override is incomplete or inconsistent');
        if(PHP_OS_FAMILY!=='Windows')repairAssert((fileperms($override)&0777)===0600,'Private override permissions not0600');
    });
}
repairCase('nested sanitized snapshots exclude repair overrides and temporary variants',static function()use($workspace):void{
    foreach(['loans','documents','finance','panel']as$service){$config=$workspace->root().'/domains/'.$service.'.noeel.ir/public_html/config';file_put_contents($config.'/service-auth.local.php','private-sentinel');file_put_contents($config.'/.service-auth-repair-test.tmp','private-sentinel');}
    $nested=TestWorkspace::create($workspace->root());try{foreach(['loans','documents','finance','panel']as$service){$config=$nested->root().'/domains/'.$service.'.noeel.ir/public_html/config';repairAssert(!file_exists($config.'/service-auth.local.php')&&!file_exists($config.'/.service-auth-repair-test.tmp'),'Private repair file copied into snapshot');}}finally{$nested->close();}
});
repairCase('generic release builder rejects populated personalized capsules',static function()use($project,$workspace):void{
    file_put_contents($workspace->root().'/domains/loans.noeel.ir/public_html/src/Platform/installation-repair-envelope.json','{"schema":1}');
    require_once$project.'/tools/releasing/ReleaseBuilder.php';$output=$workspace->root().'/blocked-generic-build';$rejected=false;try{Noel\Releasing\ReleaseBuilder::buildSet($workspace->root(),$output);}catch(RuntimeException$e){$rejected=str_contains($e->getMessage(),'personalized');}repairAssert($rejected&&!is_dir($output),'Generic build accepted personalized capsule');
});
}finally{$workspace->close();}
echo"Installation repair: $checks checks, $failures failed\n";exit($failures===0?0:1);
