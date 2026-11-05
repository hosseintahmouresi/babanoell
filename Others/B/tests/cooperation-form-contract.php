<?php
declare(strict_types=1);
$root=dirname(__DIR__);
spl_autoload_register(static function(string$c)use($root):void{foreach(['Partners'=>'partners','Documents'=>'documents','Panel'=>'panel']as$namespace=>$service){$p='Babanoell\\'.$namespace.'\\';if(str_starts_with($c,$p)){$f=$root.'/domains/'.$service.'.noeel.ir/public_html/src/'.str_replace('\\','/',substr($c,strlen($p))).'.php';if(is_file($f))require$f;return;}}});
use Babanoell\Partners\Domain\CooperationFormDefinition as Owner;
use Babanoell\Documents\Domain\CooperationDocumentPolicy as Files;
use Babanoell\Panel\Partners\CooperationFormView as View;
$checks=0;$failed=0;$check=static function(bool$ok,string$m)use(&$checks,&$failed):void{$checks++;echo($ok?'[PASS] ':'[FAIL] ').$m."\n";if(!$ok)$failed++;};
$base=Owner::defaults();$base['revision']=1;
foreach(['individual','legal']as$type){$rules=[];foreach(Owner::catalog()as$key=>$f)if($f['type']==='file')$rules[$key]=['visible'=>true,'required'=>true];$d=Owner::configure($base,['fields'=>$rules]);$request=['request_type'=>$type,'data'=>['_form'=>$d]];$policy=Owner::documentPolicy($request);$rows=Files::fromOwner($request+['document_policy'=>$policy]);$check(count($rows)===count($policy),'all '.$type.' owner document types are accepted by Documents');}
foreach(Owner::catalog()as$key=>$f){if(in_array($key,['store_owner_name','company_name'],true))continue;$type=$f['form']==='legal'?'legal':'individual';$d=Owner::configure($base,['fields'=>[$key=>['visible'=>false,'required'=>false]]]);$d['revision']=2;$d['catalog']=Owner::catalog();$html=View::fields($d,$type,[]);$check(!str_contains($html,'name="'.$key.'"'),'hidden '.$key.' is absent from Panel input');
    if($f['type']!=='file'){$required=Owner::configure($base,['fields'=>[$key=>['visible'=>true,'required'=>true]]]);$error=false;try{Owner::validate($type,['full_name'=>'Synthetic'],$required);}catch(\Babanoell\Partners\Domain\CooperationFormValidationException$e){$error=isset($e->errors[$key]);}$check($error,'required '.$key.' is enforced by owner API policy');}
}
echo'Cooperation contracts: '.$checks.' checks, '.$failed." failed\n";exit($failed?1:0);
