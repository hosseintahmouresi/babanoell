<?php
declare(strict_types=1);
$file=dirname(__DIR__).'/src/Domain/ContractDocumentOwner.php';
if(!is_file($file)){fwrite(STDERR,"[FAIL] signed contract storage lacks a validated owner fallback for unregistered applicants\n");exit(1);}require_once$file;
use Babanoell\Documents\Domain\ContractDocumentOwner;
$signer=str_repeat('a',26);$creator=str_repeat('b',26);$checks=0;$failed=0;
$check=static function(bool$ok,string$message)use(&$checks,&$failed):void{$checks++;echo($ok?'[PASS] ':'[FAIL] ').$message."\n";if(!$ok)$failed++;};
$check(ContractDocumentOwner::resolve(['signer_user_id'=>$signer,'created_by_user_id'=>$creator])===$signer,'registered signer remains document owner');
foreach([null,'']as$value)$check(ContractDocumentOwner::resolve(['signer_user_id'=>$value,'created_by_user_id'=>$creator])===$creator,'unregistered signer uses actual contract creator as private document owner');
$check(ContractDocumentOwner::resolve(['created_by_user_id'=>$creator])===$creator,'missing signer can use authenticated contract creator');
foreach([['signer_user_id'=>'bad','created_by_user_id'=>$creator],[],['created_by_user_id'=>'bad'],['created_by_user_id'=>str_repeat('0',26)]]as$contract){$blocked=false;try{ContractDocumentOwner::resolve($contract);}catch(RuntimeException){$blocked=true;}$check($blocked,'invalid or invented owner cannot be silently stored');}
echo'Contract document owner: '.$checks.' checks, '.$failed." failed\n";exit($failed?1:0);
