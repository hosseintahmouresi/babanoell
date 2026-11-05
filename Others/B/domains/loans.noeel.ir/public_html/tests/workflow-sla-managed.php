<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$owner=bin2hex(random_bytes(12));$temporary=sys_get_temp_dir().'/noel-sla-managed-'.$owner;
mkdir($temporary.'/bin',0700,true);mkdir($temporary.'/storage',0700,true);mkdir($temporary.'/src/Platform',0700,true);
file_put_contents($temporary.'/.owner',$owner);
copy(dirname(__DIR__).'/bin/workflow-sla-managed.php',$temporary.'/bin/workflow-sla-managed.php');
copy(dirname(__DIR__).'/src/Platform/ReleaseTransaction.php',$temporary.'/src/Platform/ReleaseTransaction.php');
file_put_contents($temporary.'/bin/workflow-sla.php','<?php // synthetic existing job');
$bootstrap=<<<'PHP'
<?php
namespace { final class SyntheticSlaPdo { public function exec($sql) { file_put_contents(__DIR__.'/storage/timezone.sql',$sql); return 0; } } $pdo=new SyntheticSlaPdo(); }
namespace Babanoell\Loans\Workflow { final class TaskRepository { public function __construct($pdo){} public function runSlaSweep($actor) { $directory=__DIR__.'/storage'; if(is_file($directory.'/fail-run.flag'))throw new \RuntimeException('Synthetic failure'); $count=(int)@file_get_contents($directory.'/counter');file_put_contents($directory.'/counter',(string)($count+1));file_put_contents($directory.'/execution.json',json_encode(['actor'=>$actor,'timezone'=>date_default_timezone_get()]));return ['warnings'=>0,'escalations'=>0]; } } }
PHP;
file_put_contents($temporary.'/bootstrap.php',$bootstrap);
$checks=0;$failed=0;
function managedAssert(bool$ok,string$message):void{if(!$ok)throw new RuntimeException($message);}
function managedCase(string$name,callable$test):void{global$checks,$failed;$checks++;try{$test();echo"[PASS] $name\n";}catch(Throwable$e){$failed++;echo"[FAIL] $name: ".$e->getMessage()."\n";}}
function managedRun(string$root,array$args=[]):array{
    $pipes=[];$process=proc_open([PHP_BINARY,'-n',$root.'/bin/workflow-sla-managed.php',...$args],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);
    if(!is_resource($process))throw new RuntimeException('Cannot start scheduler fixture');fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$output='';$deadline=microtime(true)+15;$exit=null;
    try{do{$output.=stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);$status=proc_get_status($process);if(!$status['running']){$exit=$status['exitcode'];break;}usleep(10000);}while(microtime(true)<$deadline);if($exit===null){proc_terminate($process);throw new RuntimeException('Scheduler fixture timed out');}$output.=stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);}
    finally{fclose($pipes[1]);fclose($pipes[2]);$closed=proc_close($process);}
    return ['exit'=>$exit>=0?$exit:$closed,'output'=>$output];
}
try{
    managedCase('check mode reports UTC and paths without executing workflow',static function()use($temporary):void{$r=managedRun($temporary,['--check']);$d=json_decode($r['output'],true);managedAssert($r['exit']===0&&$d['bootstrap']&&$d['job']&&$d['storage_writable']&&$d['timezone']==='UTC','Readiness check incorrect');managedAssert(!is_file($temporary.'/storage/counter'),'Check mode changed workflow');});
    managedCase('pending update prevents workflow execution',static function()use($temporary):void{file_put_contents($temporary.'/storage/update-state.json','{"phase":"migrating"}');$r=managedRun($temporary);managedAssert($r['exit']===0&&!is_file($temporary.'/storage/counter'),'Maintenance guard bypassed');unlink($temporary.'/storage/update-state.json');});
    managedCase('normal execution uses existing actor UTC session and private structured log',static function()use($temporary):void{$r=managedRun($temporary);$execution=json_decode((string)file_get_contents($temporary.'/storage/execution.json'),true);$log=json_decode(trim((string)file_get_contents($temporary.'/storage/workflow-sla.log')),true);managedAssert($r['exit']===0&&file_get_contents($temporary.'/storage/counter')==='1','Workflow did not run exactly once');managedAssert($execution===['actor'=>'system:cron','timezone'=>'UTC'],'Actor or timezone changed');managedAssert(file_get_contents($temporary.'/storage/timezone.sql')==="SET time_zone = '+00:00'"&&$log['ok']===true&&$log['result']===['warnings'=>0,'escalations'=>0],'Session or logging incorrect');if(PHP_OS_FAMILY!=='Windows')managedAssert((fileperms($temporary.'/storage/workflow-sla.log')&0777)===0600,'Log permissions incorrect');});
    foreach(['workflow-sla.lock'=>'another job','update.lock'=>'active updater']as$file=>$label)managedCase($label.' blocks competing scheduler without writes',static function()use($temporary,$file):void{$lock=fopen($temporary.'/storage/'.$file,'c+b');flock($lock,LOCK_EX);try{$r=managedRun($temporary);managedAssert($r['exit']===0&&file_get_contents($temporary.'/storage/counter')==='1','Competing scheduler executed');}finally{flock($lock,LOCK_UN);fclose($lock);}});
    managedCase('later runs release all locks and log sanitized workflow failure',static function()use($temporary):void{file_put_contents($temporary.'/storage/fail-run.flag','1');$r=managedRun($temporary);$lines=file($temporary.'/storage/workflow-sla.log',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);$log=json_decode(end($lines),true);managedAssert($r['exit']===1&&$log['ok']===false&&$log['error_type']==='RuntimeException'&&!array_key_exists('message',$log),'Failure was not sanitized or a lock leaked');managedAssert(file_get_contents($temporary.'/storage/counter')==='1','Failed fixture performed business write');});
}finally{
    $actual=realpath($temporary);$expected=str_replace('\\','/',rtrim((string)realpath(sys_get_temp_dir()),'/\\')).'/noel-sla-managed-'.$owner;
    if($actual===false||str_replace('\\','/',$actual)!==$expected||is_link($temporary)||file_get_contents($temporary.'/.owner')!==$owner)throw new RuntimeException('Refusing unsafe scheduler test cleanup');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($iterator as$item){if($item->isDir()&&!$item->isLink())rmdir($item->getPathname());else unlink($item->getPathname());}rmdir($temporary);
}
echo"Managed SLA scheduler: $checks checks, $failed failed\n";exit($failed===0?0:1);
