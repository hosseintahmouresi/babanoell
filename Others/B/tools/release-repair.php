<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/testing/TestWorkspace.php';
require_once __DIR__.'/releasing/ReleaseBuilder.php';
$project=dirname(__DIR__);$output=null;$preflight=false;
foreach(array_slice($argv,1)as$argument){
    if(str_starts_with($argument,'--out='))$output=substr($argument,6);
    elseif($argument==='--preflight')$preflight=true;
    else{fwrite(STDERR,"Usage: php tools/release-repair.php --preflight | --out=new-directory\n");exit(2);}
}
if(!$preflight&&$output===null){fwrite(STDERR,"Explicit output directory required\n");exit(2);}
$workspace=null;
try{
    $identity=require$project.'/domains/identity.noeel.ir/public_html/config/local.env.php';
    $secret=$identity['NOEEL_SERVICE_SHARED_SECRET']??null;
    if(!is_string($secret)||strlen(trim($secret))<32)throw new RuntimeException('Existing Identity key is not suitable');
    $capsules=[];$settings=[];
    foreach(['identity','partners','integrations','loans','documents','finance','panel']as$service){
        $local=require$project.'/domains/'.$service.'.noeel.ir/public_html/config/local.env.php';
        if(!is_array($local))throw new RuntimeException('Invalid local configuration: '.$service);
        $current=(string)($local['NOEEL_SERVICE_SHARED_SECRET']??'');
        if($current!==''&&!hash_equals($secret,$current))throw new RuntimeException('Different nonempty shared key: '.$service);
        if(!in_array($service,['loans','documents','finance','panel'],true))continue;
        $class='Babanoell\\'.ucfirst($service).'\\Platform\\InstallationRepair';
        require_once$project.'/domains/'.$service.'.noeel.ir/public_html/src/Platform/InstallationRepair.php';
        $capsules[$service]=$class::seal($service,$local,$secret);$settings[$service]=$local;
        echo$service.": supplied installation material accepted; encrypted capsule generated in memory\n";
    }
    if($preflight)exit(0);
    $workspace=Noel\Testing\TestWorkspace::create($project);
    foreach($capsules as$service=>$capsule){
        $raw=json_encode($capsule,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        $relative='/src/Platform/installation-repair-envelope.json';
        $target=$workspace->root().'/domains/'.$service.'.noeel.ir/public_html'.$relative;
        file_put_contents($target,$raw,LOCK_EX);
        $probe=$workspace->root().'/repair-self-test/'.$service;
        mkdir($probe.'/config',0700,true);mkdir($probe.'/src/Platform',0700,true);
        file_put_contents($probe.$relative,$raw,LOCK_EX);
        $class='Babanoell\\'.ucfirst($service).'\\Platform\\InstallationRepair';
        $result=$class::resolve($probe,$service,$settings[$service]);
        if($result['status']!=='repaired'||!hash_equals($secret,$result['secret']))throw new RuntimeException('Installation capsule self-test failed: '.$service);
        echo$service.": exact supplied installation capsule self-test passed\n";
    }
    $index=Noel\Releasing\ReleaseBuilder::buildSet($workspace->root(),(string)$output,true);
    // Scan every decompressed entry, not just compressed archive bytes.
    $private=[$secret];foreach($settings as$service=>$local){$key=$service==='panel'?'PANEL_SESSION_ENCRYPTION_KEY':strtoupper($service).'_DB_PASSWORD';$private[]=(string)$local[$key];}
    foreach($index['services']as$service=>$item){
        $zip=new ZipArchive();if($zip->open($output.'/'.$item['file'])!==true)throw new RuntimeException('Cannot inspect final archive');
        try{for($i=0;$i<$zip->numFiles;$i++){$bytes=$zip->getFromIndex($i);if(!is_string($bytes))throw new RuntimeException('Unreadable archive entry');foreach($private as$value)if($value!==''&&str_contains($bytes,$value))throw new RuntimeException('Private material detected in archive: '.$service);}}
        finally{$zip->close();}
        echo$service.' '.$item['version'].': updater validated; plaintext private-material scan passed; '.$item['entries']." entries\n";
    }
    echo'Repair release directory: '.$output."\n";
}catch(Throwable$error){fwrite(STDERR,'[FAIL] '.$error->getMessage()."\n");exit(1);}
finally{if($workspace!==null)$workspace->close();}
