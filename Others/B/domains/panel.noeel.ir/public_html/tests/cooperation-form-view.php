<?php
declare(strict_types=1);
$root=dirname(__DIR__);spl_autoload_register(static function(string$c)use($root):void{$p='Babanoell\\Panel\\';if(str_starts_with($c,$p)){$f=$root.'/src/'.str_replace('\\','/',substr($c,strlen($p))).'.php';if(is_file($f))require$f;}});
use Babanoell\Panel\Partners\CooperationFormView as View;
if(!class_exists(View::class)){fwrite(STDERR,"[FAIL] dynamic cooperation form renderer is missing\n");exit(1);}
$d=['revision'=>2,'catalog'=>['store_owner_name'=>['label'=>'نام مالک','type'=>'text','form'=>'individual'],'company_name'=>['label'=>'شرکت','type'=>'text','form'=>'legal'],'website'=>['label'=>'سایت','type'=>'text','form'=>'both'],'activity_field'=>['label'=>'فعالیت','type'=>'select','form'=>'both','options_key'=>'activity_field_options']],'fields'=>['store_owner_name'=>['visible'=>true,'required'=>true],'company_name'=>['visible'=>true,'required'=>true],'website'=>['visible'=>false,'required'=>false],'activity_field'=>['visible'=>true,'required'=>true]],'options'=>['activity_field_options'=>['اول','دوم'],'how_heard_options'=>['آشنا']]];
$count=0;$failed=0;$check=static function(bool$ok,string$m)use(&$count,&$failed):void{$count++;echo($ok?'[PASS] ':'[FAIL] ').$m."\n";if(!$ok)$failed++;};
$check(View::valid($d),'complete bounded definition is accepted');$html=View::fields($d,'individual',['store_owner_name'=>'<script>bad</script>','activity_field'=>'دوم'],['store_owner_name'=>'خطا']);
$check(str_contains($html,'name="store_owner_name"')&&!str_contains($html,'name="company_name"'),'request type controls visible inputs');
$check(!str_contains($html,'name="website"'),'hidden input is not emitted');
$check(str_contains($html,'required')&&str_contains($html,'aria-invalid="true"'),'required and field error are accessible');
$check(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'posted value is escaped');
$check(str_contains($html,'value="دوم" selected'),'selected option survives validation error');
$settings=View::settings($d);$check(str_contains($settings,'modes[website]')&&str_contains($settings,'options[activity_field_options]'),'editor controls field mode and options');
$bad=$d;$bad['catalog']['website']['type']='script';$check(!View::valid($bad),'untrusted field renderer type is rejected');
echo'Cooperation form view: '.$count.' checks, '.$failed." failed\n";exit($failed?1:0);
