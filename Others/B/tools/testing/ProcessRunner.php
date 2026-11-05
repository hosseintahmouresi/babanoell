<?php
declare(strict_types=1);
namespace Noel\Testing;
use RuntimeException;

final class ProcessRunner
{
    public static function run(array$command,string$cwd,array$environment,int$timeout=90):array
    {
        $start=microtime(true);$log=tempnam(sys_get_temp_dir(),'noel-test-log-');
        if($log===false)throw new RuntimeException('Cannot create test process log');
        try{
            $process=proc_open($command,[0=>['pipe','r'],1=>['file',$log,'w'],2=>['redirect',1]],$pipes,$cwd,$environment,['bypass_shell'=>true]);
            if(!is_resource($process))throw new RuntimeException('Cannot start PHP test process');
            fclose($pipes[0]);
            do{
                $status=proc_get_status($process);
                if(!$status['running'])break;
                if(microtime(true)-$start>$timeout){
                    // Keep the parent handle alive while terminating exactly its owned tree.
                    if(PHP_OS_FAMILY==='Windows'){
                        $pid=(int)($status['pid']??0);
                        if($pid<1)throw new RuntimeException('Cannot identify owned timed-out process');
                        $systemRoot=getenv('SystemRoot')?:'C:/Windows';
                        $killer=proc_open([rtrim($systemRoot,'/\\').'/System32/taskkill.exe','/PID',(string)$pid,'/T','/F'],
                            [0=>['pipe','r'],1=>['file',$log,'a'],2=>['redirect',1]],$killerPipes,null,null,['bypass_shell'=>true]);
                        if(!is_resource($killer))throw new RuntimeException('Cannot stop owned process tree');
                        fclose($killerPipes[0]);$killed=proc_close($killer);
                        if($killed!==0&&proc_get_status($process)['running'])throw new RuntimeException('Owned process tree did not terminate');
                    }else{proc_terminate($process);}
                    proc_close($process);
                    return['exit_code'=>124,'output'=>'Test exceeded '.$timeout.' seconds.','duration_ms'=>(int)round((microtime(true)-$start)*1000)];
                }
                usleep(50000);
            }while(true);
            $exit=$status['exitcode'];$closed=proc_close($process);if($exit<0)$exit=$closed;
            return['exit_code'=>$exit,'output'=>(string)file_get_contents($log),'duration_ms'=>(int)round((microtime(true)-$start)*1000)];
        }finally{if(is_file($log))unlink($log);}
    }
}
