<?php
declare(strict_types=1);
$root=dirname(__DIR__);spl_autoload_register(static function(string$c)use($root):void{$p='Babanoell\\Documents\\';if(str_starts_with($c,$p)){$f=$root.'/src/'.str_replace('\\','/',substr($c,strlen($p))).'.php';if(is_file($f))require$f;}});
use Babanoell\Documents\Domain\{CooperationDocumentPolicy as Policy,ApiException};
if(!class_exists(Policy::class)){fwrite(STDERR,"[FAIL] authoritative cooperation document policy is missing\n");exit(1);}
$checks=0;$failed=0;$test=static function(bool$ok,string$m)use(&$checks,&$failed):void{$checks++;echo($ok?'[PASS] ':'[FAIL] ').$m."\n";if(!$ok)$failed++;};
$legacy=Policy::fromOwner(['data'=>[]]);$test(count($legacy)===3&&!array_filter($legacy,fn($f)=>$f['required']),'legacy requirements are not invented');
$owner=['data'=>['_form'=>['revision'=>2]],'document_policy'=>[['code'=>'cooperation_identity','visible'=>true,'required'=>true]]];$rows=Policy::fromOwner($owner);$test($rows[0]['required'],'owner required flag survives');
foreach([['data'=>['_form'=>[]]],['document_policy'=>[]],['document_policy'=>[['code'=>'invoice','visible'=>true,'required'=>true]]],['document_policy'=>[['code'=>'cooperation_identity','visible'=>false,'required'=>true]]]]as$bad){$blocked=false;try{Policy::fromOwner($bad);}catch(ApiException$e){$blocked=$e->status===503;}$test($blocked,'malformed owner evidence fails closed');}
echo'Cooperation documents: '.$checks.' checks, '.$failed." failed\n";exit($failed?1:0);
