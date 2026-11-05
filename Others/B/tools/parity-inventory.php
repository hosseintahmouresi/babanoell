<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/parity/ReferenceInventory.php';
$root=dirname(__DIR__);
$target=$root.'/docs/parity/reference-inventory.json';
$inventory=Noel\Parity\ReferenceInventory::build($root);
$encoded=json_encode($inventory,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
if(in_array('--check',$argv,true)){
    if(!is_file($target)||(string)file_get_contents($target)!==$encoded){fwrite(STDERR,"Reference inventory changed; run php tools/parity-inventory.php and review the matrix.\n");exit(1);}
    echo "Reference inventory unchanged.\n";exit(0);
}
if(!is_dir(dirname($target)))mkdir(dirname($target),0700,true);
file_put_contents($target,$encoded,LOCK_EX);
echo 'Reference plugin '.$inventory['baseline']['plugin_version']."\n";
foreach([...array_keys(Noel\Parity\ReferenceInventory::COVERED_CATEGORIES),'form_fields','dynamic_registrations']as$category)
    echo $category.': '.count($inventory[$category])."\n";
