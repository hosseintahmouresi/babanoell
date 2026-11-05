<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/testing/TestWorkspace.php';
require_once __DIR__.'/releasing/ReleaseBuilder.php';
$root=dirname(__DIR__);$output=$root.'/build/releases/hosting-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3));
foreach(array_slice($argv,1)as$argument){
    if(str_starts_with($argument,'--out='))$output=substr($argument,6);
    elseif($argument==='--help'){echo"php tools/release.php [--out=new-directory]\nRequires PHP zip; excludes installed settings/runtime and validates all seven updaters.\n";exit;}
    else{fwrite(STDERR,"Unknown option\n");exit(2);}
}
$snapshot=null;
try{
    $snapshot=Noel\Testing\TestWorkspace::create($root);
    $index=Noel\Releasing\ReleaseBuilder::buildSet($snapshot->root(),$output);
    foreach($index['services']as$service=>$item)echo$service.' '.$item['version'].': '.$item['entries']." entries; updater validation passed\n";
    echo'Release directory: '.$output."\n";
}catch(Throwable$error){fwrite(STDERR,'[FAIL] '.$error->getMessage()."\n");exit(1);}
finally{if($snapshot!==null)$snapshot->close();}
