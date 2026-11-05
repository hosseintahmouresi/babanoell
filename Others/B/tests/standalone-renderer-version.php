<?php
declare(strict_types=1);
$project=dirname(__DIR__);$owner=bin2hex(random_bytes(10));$temp=sys_get_temp_dir().'/noel-renderer-version-'.$owner;
mkdir($temp,0700);file_put_contents($temp.'/.owner',$owner);$checks=0;$failed=0;
$check=static function(bool$ok,string$message)use(&$checks,&$failed):void{$checks++;echo($ok?'[PASS] ':'[FAIL] ').$message."\n";if(!$ok)$failed++;};
try{
    foreach(['loans'=>'Loans','finance'=>'Finance','partners'=>'Partners']as$service=>$label){
        $root=$project.'/domains/'.$service.'.noeel.ir/public_html';$fixture=$temp.'/'.$service;
        foreach(['config','src/View','src/Support','src/Platform']as$d)mkdir($fixture.'/'.$d,0700,true);
        foreach(['View/Renderer.php','Support/PersianDateTime.php','Platform/Ui.php']as$f)copy($root.'/src/'.$f,$fixture.'/src/'.$f);
        file_put_contents($fixture.'/config/version.php',"<?php return ['version'=>'3.99.77','ui'=>'1.88.0'];");
        require$fixture.'/src/Support/PersianDateTime.php';require$fixture.'/src/Platform/Ui.php';require$fixture.'/src/View/Renderer.php';
        $class='Babanoell\\'.$label.'\\View\\Renderer';$html=$class::page('Synthetic version check','<p>fixture</p>');
        $check(str_contains($html,$label.' 3.99.77'),$label.' standalone footer shows installed service metadata');
        $check(str_contains($html,'UI 1.88.0'),$label.' standalone footer shows installed UI metadata');
        preg_match_all('/(?:href|src)="([^\"]*ui-asset\.php[^\"]*)"/',$html,$matches);
        $check(count($matches[1])>=3&&count(array_filter($matches[1],static fn(string$u):bool=>str_contains($u,'&amp;v=3.99.77')))===count($matches[1]),$label.' all standalone assets use current release cache key');
        $check(!preg_match('/'.$label.' (2\.7\.1|1\.3\.0|1\.1\.1)/',$html),$label.' historical service version is absent');
    }
}finally{
    if(realpath($temp)!==false&&str_replace('\\','/',realpath($temp))===str_replace('\\','/',realpath(sys_get_temp_dir())).'/noel-renderer-version-'.$owner&&hash_equals($owner,(string)file_get_contents($temp.'/.owner'))){$files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($files as$f){$f->isDir()&&!$f->isLink()?rmdir($f->getPathname()):unlink($f->getPathname());}rmdir($temp);}else throw new RuntimeException('Refusing unowned renderer fixture cleanup');
}
echo'Renderer versions: '.$checks.' checks, '.$failed." failed\n";exit($failed?1:0);
