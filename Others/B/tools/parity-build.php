<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/parity/ReferenceInventory.php';
require_once __DIR__.'/parity/FeatureCatalog.php';
$root=dirname(__DIR__);
$inventory=Noel\Parity\ReferenceInventory::build($root);
$matrix=Noel\Parity\FeatureCatalog::build($inventory);
$directory=$root.'/docs/parity';
if(!is_dir($directory))mkdir($directory,0700,true);
file_put_contents($directory.'/feature-matrix.json',json_encode($matrix,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
$lines=['# ماتریس برابری قابلیت‌های نوئل با افزونه مرجع','',
    'نسخه مرجع: **'.$matrix['baseline_version'].'**. این سند از کاتالوگ بررسی‌شده و فهرست قابل بازتولید کد ساخته شده است؛ «موجود در کد» به معنی پذیرش عملیاتی نیست.','',
    'وضعیت‌ها:'];
foreach($matrix['status_legend']as$key=>$description)$lines[]='- `'.$key.'`: '.$description;
$lines[]='';$counts=array_count_values(array_column($matrix['features'],'status'));
$lines[]='تعداد قابلیت‌ها: **'.count($matrix['features']).'**. شمارش وضعیت‌ها: '.implode('، ',array_map(static fn($key,$value)=>$key.' = '.$value,array_keys($counts),$counts)).'.';
$lines[]='';$lines[]='P0: صحت و امنیت مسیر اصلی و داده مالی؛ P1: برابری کاربردی و تکمیل محصول؛ P2: بهبود قابل برنامه‌ریزی.';
$area='';
foreach($matrix['features']as$feature){
    if($area!==$feature['area']){$area=$feature['area'];$lines[]='';$lines[]='## '.$area;$lines[]='';}
    $lines[]='### '.$feature['id'].' — '.$feature['capability'];$lines[]='';
    $lines[]='**وضعیت:** `'.$feature['status'].'` · **اولویت:** '.$feature['priority'].' · **نقش:** '.implode('، ',$feature['roles']);$lines[]='';
    $lines[]='**معیار پذیرش:** '.$feature['acceptance'];$lines[]='';
    foreach(['legacy_evidence'=>'شاهد افزونه','current_evidence'=>'شاهد سامانه مستقل']as$key=>$label){
        $links=array_map(static fn($file)=>'['.$file.'](../../'.$file.')',$feature[$key]);
        $lines[]='**'.$label.':** '.($links!==[]?implode('، ',$links):'معادل کامل پیدا نشده است.');$lines[]='';
    }
    if($feature['reference_ids']!==[]){$lines[]='**شناسه‌های مرجع:** '.implode('، ',array_map(static fn($id)=>'`'.$id.'`',$feature['reference_ids']));$lines[]='';}
}
$lines[]='## موارد فنی که عیناً منتقل نمی‌شوند';$lines[]='';
foreach($matrix['reference_exclusions']as$item){$lines[]='- '.$item['reason'].' شناسه‌ها: '.implode('، ',array_map(static fn($id)=>'`'.$id.'`',$item['reference_ids']));}
$lines[]='';$lines[]='فهرست تمام فیلدهای HTML کاندید، نام hookها و محل دقیق کد در [فهرست مرجع](reference-inventory.json) و داده قابل پردازش ماتریس در [feature-matrix.json](feature-matrix.json) است. فیلدهای HTML شامل فیلدهای فنی مانند nonce نیز هستند و به‌تنهایی گزینه محصول محسوب نمی‌شوند.';
file_put_contents($directory.'/feature-matrix.fa.md',implode("\n",$lines)."\n");
echo count($matrix['features'])." reviewed capabilities generated.\n";
