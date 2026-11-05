<?php
declare(strict_types=1);
namespace Noel\Testing;
use PDO;
use RuntimeException;

/** Windows test runtime only: a new datadir, random password and loopback port; no service installation. */
final class DisposableMariaDb
{
    private mixed $process=null;
    private ?PDO $connection=null;
    private bool $closed=false;
    private function __construct(private readonly string $directory,private readonly string $owner,private readonly int $port,private readonly string $password){}

    public static function start(string $binaryDirectory):self
    {
        $bin=realpath($binaryDirectory);
        if($bin===false||!is_file($bin.'/mariadbd.exe')||!is_file($bin.'/mariadb-install-db.exe'))throw new RuntimeException('Pass a complete official MariaDB Windows ZIP bin directory');
        $listener=stream_socket_server('tcp://127.0.0.1:0',$number,$message);
        if($listener===false)throw new RuntimeException('Cannot reserve a local test port');
        $socket=stream_socket_get_name($listener,false);$port=(int)substr($socket,strrpos($socket,':')+1);fclose($listener);
        $owner=bin2hex(random_bytes(12));$directory=rtrim(sys_get_temp_dir(),'/\\').'/noel-mysql-'.$owner;
        if(!mkdir($directory,0700))throw new RuntimeException('Cannot create test database directory');
        file_put_contents($directory.'/.owner',$owner);
        $runtime=new self($directory,$owner,$port,bin2hex(random_bytes(24)));
        try{
            $runtime->initialize($bin);
            return $runtime;
        }catch(\Throwable$error){$runtime->close();throw$error;}
    }

    private function initialize(string $bin):void
    {
        $log=$this->directory.'/runtime.log';
        $initial=$this->spawn([$bin.'/mariadb-install-db.exe','--datadir='.$this->directory.'/data','--password='.$this->password,'--port='.$this->port,'--silent'],$bin,$log);
        $started=microtime(true);
        do{$status=proc_get_status($initial);if(!$status['running'])break;if(microtime(true)-$started>45){proc_terminate($initial);proc_close($initial);throw new RuntimeException('Test database initialization timed out');}usleep(100000);}while(true);
        $exit=$status['exitcode'];$closed=proc_close($initial);if($exit<0)$exit=$closed;
        if($exit!==0)throw new RuntimeException('Test database initialization failed: '.str_replace($this->password,'[redacted]',(string)file_get_contents($log)));
        $this->process=$this->spawn([$bin.'/mariadbd.exe','--no-defaults','--basedir='.dirname($bin),'--datadir='.$this->directory.'/data',
            '--bind-address=127.0.0.1','--port='.$this->port,'--console','--skip-name-resolve','--local-infile=0','--innodb-buffer-pool-size=64M'],$bin,$log);
        $started=microtime(true);
        do{
            try{$pdo=$this->connect();$actual=(string)$pdo->query('SELECT @@datadir')->fetchColumn();
                if(realpath($actual)!==realpath($this->directory.'/data'))throw new RuntimeException('Refusing to use a database outside the owned test directory');
                $this->connection=$pdo;return;
            }catch(\PDOException){usleep(100000);}
            $status=proc_get_status($this->process);
            if(!$status['running'])throw new RuntimeException('Disposable database failed to start: '.(string)file_get_contents($log));
        }while(microtime(true)-$started<35);
        throw new RuntimeException('Disposable database readiness timed out');
    }

    private function spawn(array $command,string $cwd,string $log):mixed
    {
        $environment=[];foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP']as$key){$value=getenv($key);if($value!==false)$environment[$key]=$value;}
        $process=proc_open($command,[0=>['pipe','r'],1=>['file',$log,'a'],2=>['redirect',1]],$pipes,$cwd,$environment,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Cannot start isolated database process');fclose($pipes[0]);return$process;
    }

    private function connect(string $database=''):PDO
    {
        if($database!==''&&!preg_match('/^noel_test_[a-z_]+$/D',$database))throw new RuntimeException('Only test database names are allowed');
        $pdo=new PDO('mysql:host=127.0.0.1;port='.$this->port.($database!==''?';dbname='.$database:'').';charset=utf8mb4','root',$this->password,
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>1]);
        $pdo->exec("SET time_zone='+00:00'");return$pdo;
    }
    public function pdo(string $database=''):PDO{return$database===''?($this->connection??throw new RuntimeException('Database is not ready')):$this->connect($database);}

    public function close():void
    {
        if($this->closed)return;
        if(is_resource($this->process)){
            if($this->connection!==null){try{$this->connection->exec('SHUTDOWN');}catch(\Throwable){}}
            $start=microtime(true);while(proc_get_status($this->process)['running']&&microtime(true)-$start<10)usleep(100000);
            if(proc_get_status($this->process)['running'])proc_terminate($this->process);
            proc_close($this->process);$this->process=null;
        }
        $this->connection=null;
        $temporary=str_replace('\\','/',(string)realpath(sys_get_temp_dir()));$actual=realpath($this->directory);
        if($actual===false||str_replace('\\','/',$actual)!==rtrim($temporary,'/').'/noel-mysql-'.$this->owner
            ||is_link($this->directory)||!is_file($this->directory.'/.owner')||!hash_equals($this->owner,(string)file_get_contents($this->directory.'/.owner')))
            throw new RuntimeException('Refusing to remove an unowned database directory');
        $files=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($files as$file){$file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname());}
        rmdir($this->directory);$this->closed=true;
    }
}
