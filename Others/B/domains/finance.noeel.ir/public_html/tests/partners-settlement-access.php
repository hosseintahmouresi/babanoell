<?php
declare(strict_types=1);
$root=dirname(__DIR__);spl_autoload_register(static function(string$c)use($root):void{$p='Babanoell\\Finance\\';if(str_starts_with($c,$p)){$f=$root.'/src/'.str_replace('\\','/',substr($c,strlen($p))).'.php';if(is_file($f))require$f;}});
use Babanoell\Finance\App\Config;use Babanoell\Finance\Http\{PartnersClient,HttpTransportInterface,HttpResponse};
$config=new Config('finance','testing','',3306,'','','','utf8mb4','http://identity.invalid','http://loans.invalid','http://partners.invalid','http://documents.invalid');
$transport=new class implements HttpTransportInterface{public array$calls=[];public array$responses=[];public function request(string$m,string$u,array$h=[],?string$b=null,int$t=6):HttpResponse{$this->calls[]=['url'=>$u,'headers'=>$h];return array_shift($this->responses)??new HttpResponse(500,null);}};
$client=new PartnersClient($config,$transport);$id=str_repeat('a',26);$count=0;$failed=0;
$check=static function(bool$ok,string$message)use(&$count,&$failed):void{$count++;echo($ok?'[PASS] ':'[FAIL] ').$message."\n";if(!$ok)$failed++;};
$transport->responses=[new HttpResponse(403,['error'=>['code'=>'merchant_access_denied']]),new HttpResponse(200,['data'=>['merchant'=>['id'=>$id]]])];$r=$client->merchant($id,'synthetic-session');
$check($r->status===200,'financial role can validate active merchant using authorized directory');
$check(count($transport->calls)===2&&str_ends_with($transport->calls[1]['url'],'/api/v1/directory/merchants/'.$id),'private denial falls back only to existing public merchant directory');
$check(($transport->calls[1]['headers']['Authorization']??null)==='Bearer synthetic-session','directory request retains actual actor session');
foreach([200,404,503]as$status){$transport->calls=[];$transport->responses=[new HttpResponse($status,[])];$r=$client->merchant($id,'synthetic-session');$check($r->status===$status&&count($transport->calls)===1,'HTTP '.$status.' is preserved without masking or extra lookup');}
$transport->calls=[];$transport->responses=[new HttpResponse(403,[]),new HttpResponse(403,[])];$r=$client->merchant($id,'synthetic-session');$check($r->status===403,'directory denial is still denied');
echo'Settlement merchant access: '.$count.' checks, '.$failed." failed\n";exit($failed?1:0);
