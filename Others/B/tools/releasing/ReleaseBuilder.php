<?php
declare(strict_types=1);
namespace Noel\Releasing;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/** Builds updater archives from a sanitized TestWorkspace, never installed state. */
final class ReleaseBuilder
{
    public const SERVICES=['identity','integrations','loans','partners','documents','finance','panel'];

    public static function namespace(string$service):string
    {
        if(!in_array($service,self::SERVICES,true))throw new RuntimeException('Unknown release service');
        return 'Babanoell\\'.($service==='identity'?'Auth':ucfirst($service)).'\\';
    }

    public static function registerAutoload(string$snapshot):void
    {
        spl_autoload_register(static function(string$class)use($snapshot):void{
            foreach(self::SERVICES as$service){
                $prefix=self::namespace($service);
                if(!str_starts_with($class,$prefix))continue;
                $file=$snapshot.'/domains/'.$service.'.noeel.ir/public_html/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
                if(is_file($file))require_once$file;
                return;
            }
        });
    }

    /** @return array<string,string> relative path => local code path */
    public static function selectFiles(string$source,string$service):array
    {
        self::namespace($service);
        $version=require$source.'/config/version.php';$files=[];
        $rootAllowed=['.htaccess','bootstrap.php','router.php','README.md','README-FA.md','composer.json','RELEASE-'.$version['version'].'.md'];
        $configAllowed=['config/env.php','config/database.php','config/security.php','config/version.php','config/local.env.example.php','config/.env.example'];
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source,FilesystemIterator::SKIP_DOTS))as$file){
            if(!$file->isFile()||$file->isLink())continue;
            $relative=str_replace('\\','/',substr($file->getPathname(),strlen($source)+1));
            if(in_array($relative,['public/install.php','public/install.php.locked'],true))continue;
            $parts=explode('/',$relative);$top=$parts[0];
            if(count($parts)===1){if(!in_array($relative,$rootAllowed,true))continue;}
            elseif($top==='config'){if(!in_array($relative,$configAllowed,true))continue;}
            elseif(!in_array($top,['src','public','database','bin'],true))continue;
            if(preg_match('/(?:^|\/)(?:vendor|backups?|\.git)(?:\/|$)|\.(?:bak|backup|log|zip|pem|key)$/i',$relative))continue;
            $base=basename($relative);$extension=strtolower(pathinfo($relative,PATHINFO_EXTENSION));
            if($extension==='sql'){
                if($service!=='integrations'||!preg_match('~^database/migrations/[0-9]{12}_[a-z0-9_]+\.sql$~D',$relative))continue;
            }elseif(!in_array($base,['.htaccess','.env.example','.gitkeep'],true)&&!in_array($extension,['php','css','js','png','jpg','jpeg','svg','webp','gif','ico','woff','woff2','md','txt','html','json'],true)){
                throw new RuntimeException('Unreviewed release file type: '.$service.'/'.$relative);
            }
            $files[$relative]=$file->getPathname();
        }
        ksort($files);return$files;
    }

    public static function validate(string$service,string$zip):array
    {
        $class=self::namespace($service).'Update\\UpdateTool';
        return$service==='identity'?$class::readArchive($zip):(new $class())->plan($zip);
    }

    public static function buildSet(string$snapshot,string$output,bool$installationRepair=false):array
    {
        foreach(['loans','documents','finance','panel']as$service){
            $capsule=$snapshot.'/domains/'.$service.'.noeel.ir/public_html/src/Platform/installation-repair-envelope.json';
            if(is_file($capsule)&&trim((string)file_get_contents($capsule))!=='[]'&&!$installationRepair)throw new RuntimeException('Refusing personalized capsule in generic release');
        }
        if(file_exists($output)||is_link($output))throw new RuntimeException('Release output already exists; use a new release directory');
        if(!mkdir($output,0700,true))throw new RuntimeException('Cannot create release directory');
        self::registerAutoload($snapshot);
        $index=['schema_version'=>1,'created_at_utc'=>gmdate('c'),'type'=>'updater_candidate','remote_staging_verified'=>false,'installation_repair'=>$installationRepair,
            'deployment_order'=>self::SERVICES,'services'=>[]];$checksums=[];
        foreach(self::SERVICES as$service){
            $source=$snapshot.'/domains/'.$service.'.noeel.ir/public_html';
            $version=require$source.'/config/version.php';
            if(($version['service']??null)!==$service||!preg_match('/^\d+\.\d+\.\d+$/D',(string)($version['version']??'')))throw new RuntimeException('Invalid source version');
            $files=self::selectFiles($source,$service);$entries=[];$migrations=[];
            foreach($files as$relative=>$path){
                $hash=hash_file('sha256',$path);
                if($hash===false)throw new RuntimeException('Cannot hash source');
                $entries[$relative]=$service==='integrations'?$hash:['sha256'=>$hash,'bytes'=>filesize($path)];
                if(str_starts_with($relative,'database/migrations/')&&in_array(pathinfo($relative,PATHINFO_EXTENSION),['php','sql'],true))$migrations[]=$relative;
            }
            $manifest=['service'=>$service,'version'=>$version['version'],'phase'=>$version['phase'],'api_version'=>'v1','database_migration_required'=>$migrations!==[],
                'created_at_utc'=>$index['created_at_utc'],'excluded_runtime'=>['config/local.env.php','storage/','vendor/','public/install.php','public/install.php.locked'],
                'migration_policy'=>'Run pending migrations included in this archive; skip versions already recorded by the owner database.','files'=>$entries];
            $raw=json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
            $name='noel-'.$service.'-'.$version['version'].'.zip';$zip=new ZipArchive();
            if($zip->open($output.'/'.$name,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('Cannot create service ZIP');
            foreach($files as$relative=>$path)if(!$zip->addFile($path,$service.'/'.$relative))throw new RuntimeException('Cannot add code file');
            if(!$zip->addFromString($service.'/release-manifest.json',$raw)||!$zip->close())throw new RuntimeException('Cannot finish service ZIP');
            $plan=self::validate($service,$output.'/'.$name);
            $protected=$plan['protected_entries']??($plan['protected']??0);
            if($protected!==0&&$protected!==[])throw new RuntimeException('Protected files in release plan');
            if(count($plan['files'])!==count($files)+1)throw new RuntimeException('Updater plan differs from release inventory');
            $sha=hash_file('sha256',$output.'/'.$name);
            $index['services'][$service]=['version'=>$version['version'],'ui'=>$version['ui'],'file'=>$name,'sha256'=>$sha,'bytes'=>filesize($output.'/'.$name),
                'entries'=>count($plan['files']),'migration_count'=>count($migrations),'migrations'=>$migrations,'updater_validation'=>'passed'];
            $checksums[]=$sha.'  '.$name;
        }
        file_put_contents($output.'/SHA256SUMS.txt',implode("\n",$checksums)."\n",LOCK_EX);
        file_put_contents($output.'/release-index.json',json_encode($index,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n",LOCK_EX);
        return$index;
    }
}
