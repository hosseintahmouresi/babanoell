<?php
declare(strict_types=1);
// This is a policy test: loading the application bootstrap would open a database.
spl_autoload_register(static function(string $class):void{
    $prefix='Babanoell\\Loans\\';
    if(!str_starts_with($class,$prefix))return;
    $file=dirname(__DIR__).'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
    if(is_file($file))require $file;
});
use Babanoell\Loans\Security\Principal; use Babanoell\Loans\Security\RequestAccessPolicy;
$p=new Principal('aaaaaaaaaaaaaaaaaaaaaaaaaa','x',['bank_expert'],['loans.requests.read','loans.requests.update','loans.requests.transition'],[]);$policy=new RequestAccessPolicy($p);if(!$policy->canRead(['assigned_bank_user_id'=>'aaaaaaaaaaaaaaaaaaaaaaaaaa']))throw new RuntimeException('assigned access failed');if($policy->canRead(['assigned_bank_user_id'=>'bbbbbbbbbbbbbbbbbbbbbbbbbb']))throw new RuntimeException('cross record access leak');echo "access-control-contract: ok\n";
