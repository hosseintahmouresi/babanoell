<?php
declare(strict_types=1);
namespace Noel\Testing;

use RuntimeException;

/** Actual PHP front controllers on loopback; all roots belong to TestWorkspace. */
final class LocalPhpCluster
{
    private array$ports=[];
    private array$processes=[];

    public function __construct(private readonly string$root)
    {
        foreach([...TestWorkspace::SERVICES,'loans_internal','partners_internal']as$service){
            do{
                $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
                if($socket===false)throw new RuntimeException('Cannot allocate loopback test port');
                $address=stream_socket_get_name($socket,false);fclose($socket);
                $port=(int)substr((string)$address,strrpos((string)$address,':')+1);
            }while(in_array($port,$this->ports,true));
            $this->ports[$service]=$port;
        }
    }

    public function url(string$service,bool$internal=false):string
    {
        $key=$internal&&in_array($service,['loans','partners'],true)?$service.'_internal':$service;
        if(!isset($this->ports[$key]))throw new RuntimeException('Unknown loopback service');
        return'http://127.0.0.1:'.$this->ports[$key];
    }

    public function start():void
    {
        $environment=[];
        foreach(['SystemRoot','WINDIR','PATH','TEMP','TMP']as$key){$value=getenv($key);if($value!==false)$environment[$key]=$value;}
        $extensions=rtrim((string)ini_get('extension_dir'),'/\\');
        if(PHP_OS_FAMILY==='Windows'&&!is_dir($extensions))$extensions=dirname(PHP_BINARY).'/ext';
        $php=[PHP_BINARY,'-n','-d','display_errors=0','-d','log_errors=1'];
        foreach(['pdo','pdo_mysql','openssl','fileinfo','mbstring','zip','curl','soap','sodium','dom','xml','simplexml','iconv','bcmath','gd']as$name){
            $file=$extensions.'/'.(PHP_OS_FAMILY==='Windows'?'php_'.$name.'.dll':$name.'.so');
            if(is_file($file)){$php[]='-d';$php[]='extension='.$file;}
        }
        foreach($this->ports as$key=>$port){
            $service=str_ends_with($key,'_internal')?substr($key,0,-9):$key;
            $serviceRoot=$this->root.'/domains/'.$service.'.noeel.ir/public_html';
            // Independent owner callbacks avoid Windows PHP development server self-deadlocks.
            $router=$this->root.'/http-router-'.$key.'.php';
            $code='<?php $root='.var_export($serviceRoot,true).'; $path=parse_url($_SERVER["REQUEST_URI"]??"/",PHP_URL_PATH)?:"/";'.
                'if(preg_match("#^/(config|src|storage|database|bin|tests)(/|$)#",$path)){http_response_code(403);exit;}'.
                '$public=$root."/public";$real=realpath($public.$path);if($real!==false&&str_starts_with($real,realpath($public).DIRECTORY_SEPARATOR)&&is_file($real))return false;'.
                'require $public."/index.php";';
            file_put_contents($router,$code,LOCK_EX);
            $log=$this->root.'/http-'.$key.'.log';
            $process=proc_open([...$php,'-S','127.0.0.1:'.$port,'-t',$serviceRoot.'/public',$router],
                [0=>['pipe','r'],1=>['file',$log,'a'],2=>['redirect',1]],$pipes,$serviceRoot,$environment,['bypass_shell'=>true]);
            if(!is_resource($process))throw new RuntimeException('Cannot start local PHP service');
            fclose($pipes[0]);$this->processes[$key]=$process;
        }
        foreach($this->ports as$key=>$port){
            $started=microtime(true);
            do{
                $connection=@stream_socket_client('tcp://127.0.0.1:'.$port,$errno,$error,0.2);
                if(is_resource($connection)){fclose($connection);break;}
                if(!proc_get_status($this->processes[$key])['running']||microtime(true)-$started>10)throw new RuntimeException('Local PHP service did not start: '.$key);
                usleep(50000);
            }while(true);
        }
    }

    /** Returns no request headers or credentials; caller controls reporting of response data. */
    public function request(string$service,string$path,string$method='GET',?array$body=null,array$headers=[],bool$form=false):array
    {
        if(!str_starts_with($path,'/')||str_starts_with($path,'//'))throw new RuntimeException('Only local service paths are accepted');
        $ch=curl_init($this->url($service).$path);$lines=['Accept: application/json'];
        if($body!==null)$lines[]=$form?'Content-Type: application/x-www-form-urlencoded':'Content-Type: application/json';
        foreach($headers as$key=>$value)$lines[]=$key.': '.$value;
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$lines,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_COOKIEFILE=>$this->root.'/http-cookies.txt',CURLOPT_COOKIEJAR=>$this->root.'/http-cookies.txt']);
        if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$form?http_build_query($body):json_encode($body,JSON_THROW_ON_ERROR));
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_errno($ch);curl_close($ch);
        return['status'=>$status,'json'=>is_string($raw)?json_decode($raw,true):null,'body'=>is_string($raw)?$raw:'','transport_error'=>$error];
    }

    public function stop():void
    {
        foreach($this->processes as$process){if(is_resource($process)){if(proc_get_status($process)['running'])proc_terminate($process);proc_close($process);}}
        $this->processes=[];
    }
}
