<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once dirname(__DIR__).'/tools/testing/TestWorkspace.php';
$helper=dirname(__DIR__).'/tools/releasing/ReleaseBuilder.php';
if(!is_file($helper)){fwrite(STDERR,"[FAIL] Repeatable updater release builder is missing\n");exit(1);}
require_once $helper;
use Noel\Releasing\ReleaseBuilder;
use Noel\Testing\TestWorkspace;
$snapshot=TestWorkspace::create(dirname(__DIR__));$checks=0;
function releaseCheck(bool$condition,string$message):void{global$checks;if(!$condition)throw new RuntimeException($message);$checks++;echo"[PASS] $message\n";}
try{
    $loan=$snapshot->root().'/domains/loans.noeel.ir/public_html';
    file_put_contents($loan.'/config/local.env.php','PRIVATE_SENTINEL');
    mkdir($loan.'/storage');file_put_contents($loan.'/storage/private.php','PRIVATE_SENTINEL');
    file_put_contents($loan.'/public/debug.php.bak','PRIVATE_SENTINEL');
    $files=ReleaseBuilder::selectFiles($loan,'loans');
    releaseCheck(!isset($files['config/local.env.php'])&&!isset($files['storage/private.php'])&&!isset($files['public/debug.php.bak']),'private settings, runtime and backups are excluded');
    releaseCheck(!isset($files['public/install.php'])&&!isset($files['tests/run.php']),'installer and tests are absent from updater packages');
    releaseCheck(isset($files['src/Storage/PrivateStorage.php'])||count(array_filter(array_keys($files),static fn($p)=>str_starts_with($p,'src/'))) > 0,'application source directories remain included');
    $documents=ReleaseBuilder::selectFiles($snapshot->root().'/domains/documents.noeel.ir/public_html','documents');
    releaseCheck(isset($documents['composer.json']),'Documents dependency declaration accompanies the updater package');
    $output=$snapshot->root().'/release-fixture';
    $index=ReleaseBuilder::buildSet($snapshot->root(),$output);
    releaseCheck(count($index['services'])===7,'all seven service archives pass their own updater validation');
    foreach($index['services']as$service=>$item){
        $zip=new ZipArchive();$zip->open($output.'/'.$item['file']);
        $manifest=json_decode((string)$zip->getFromName($service.'/release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
        $zip->close();
        releaseCheck(hash_file('sha256',$output.'/'.$item['file'])===$item['sha256'],$service.' archive hash matches index');
        if($service==='integrations')releaseCheck(is_string(reset($manifest['files'])),'Integrations manifest uses required string hashes');
        releaseCheck($item['migration_count']===count($item['migrations']),$service.' migration inventory is explicit');
        releaseCheck($manifest['database_migration_required']===($item['migration_count']>0),$service.' manifest declares included migrations without guessing the installed database');
        $tampered=$output.'/tampered-'.$service.'.zip';copy($output.'/'.$item['file'],$tampered);
        $zip=new ZipArchive();$zip->open($tampered);$entry=$service.'/public/index.php';
        $zip->addFromString($entry,(string)$zip->getFromName($entry)."\n// tampered fixture\n");$zip->close();
        $rejected=false;try{ReleaseBuilder::validate($service,$tampered);}catch(RuntimeException){$rejected=true;}
        releaseCheck($rejected,$service.' updater rejects code changed after manifest creation');
    }
    $blocked=false;try{ReleaseBuilder::buildSet($snapshot->root(),$output);}catch(RuntimeException){$blocked=true;}
    releaseCheck($blocked,'delivered output is never silently overwritten');
    releaseCheck(is_file($output.'/SHA256SUMS.txt')&&is_file($output.'/release-index.json'),'checksums and release index are generated');
    echo"Release tooling: $checks checks, 0 failed\n";
}catch(Throwable$error){fwrite(STDERR,'[FAIL] '.$error->getMessage()."\n");exit(1);}
finally{$snapshot->close();}
