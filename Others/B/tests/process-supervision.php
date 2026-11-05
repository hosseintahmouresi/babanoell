<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
if(PHP_OS_FAMILY!=='Windows'){echo"[SKIP] Windows process-tree timeout regression requires Windows\n";exit;}
require_once dirname(__DIR__).'/tools/testing/TestWorkspace.php';
require_once dirname(__DIR__).'/tools/testing/ProcessRunner.php';
$workspace=Noel\Testing\TestWorkspace::create(dirname(__DIR__));$root=$workspace->root();$childPid=0;
try{
    $child= <<<'PHP'
<?php
$socket=stream_socket_server('tcp://127.0.0.1:0');
file_put_contents(__DIR__.'/supervision-child.json',json_encode(['pid'=>getmypid(),'address'=>stream_socket_get_name($socket,false)]));
while(true)usleep(100000);
PHP;
    file_put_contents($root.'/child.php',$child);
    $parent= <<<'PHP'
<?php
$process=proc_open([PHP_BINARY,'-n',__DIR__.'/child.php'],[0=>['pipe','r'],1=>['file',__DIR__.'/child.log','a'],2=>['redirect',1]],$pipes,__DIR__,null,['bypass_shell'=>true]);
fclose($pipes[0]);while(true)usleep(100000);
PHP;
    file_put_contents($root.'/parent.php',$parent);
    $environment=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP']as$key){$value=getenv($key);if($value!==false)$environment[$key]=$value;}
    $result=Noel\Testing\ProcessRunner::run([PHP_BINARY,'-n',$root.'/parent.php'],$root,$environment,2);
    if($result['exit_code']!==124)throw new RuntimeException('Timeout was not reported');
    echo"[PASS] timeout is reported explicitly\n";
    $info=json_decode((string)file_get_contents($root.'/supervision-child.json'),true,512,JSON_THROW_ON_ERROR);$childPid=(int)$info['pid'];
    $socket=@stream_socket_client('tcp://'.$info['address'],$errno,$error,0.2);
    if(is_resource($socket)){fclose($socket);throw new RuntimeException('Timed-out test left its owned grandchild alive');}
    $childPid=0;
    echo"[PASS] timed-out test leaves no listening grandchild process\nProcess supervision: 2 checks, 0 failed\n";
}catch(Throwable$error){fwrite(STDERR,'[FAIL] '.$error->getMessage()."\n");exit(1);}
finally{
    // Cleanup for the RED regression run too; PID was emitted by our owned fixture.
    if($childPid>0&&PHP_OS_FAMILY==='Windows'){
        $cleanup=proc_open(['taskkill.exe','/PID',(string)$childPid,'/T','/F'],[0=>['pipe','r'],1=>['file',$root.'/cleanup.log','a'],2=>['redirect',1]],$pipes,null,null,['bypass_shell'=>true]);
        if(is_resource($cleanup)){fclose($pipes[0]);proc_close($cleanup);}
    }
    $workspace->close();
}
