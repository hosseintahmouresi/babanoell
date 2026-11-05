<?php
declare(strict_types=1);

namespace Noel\Parity;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/** Reads PHP tokens only; the WordPress plugin is never loaded or executed. */
final class ReferenceInventory
{
    public const COVERED_CATEGORIES = ['shortcodes'=>'shortcode','ajax_actions'=>'ajax','admin_actions'=>'admin_action',
        'admin_pages'=>'admin_page','options'=>'option','plan_settings'=>'plan_setting','configuration_keys'=>'config_key'];

    public static function build(string $project): array
    {
        $relative = 'plugin/my-loan-request-plugin';
        $directory = $project . '/' . $relative;
        if (!is_dir($directory)) throw new RuntimeException('Reference plugin directory missing');
        $main = (string) file_get_contents($directory . '/my-loan-request-plugin.php');
        if (!preg_match('/^Version:\s*([^\r\n]+)/m', $main, $version)) throw new RuntimeException('Plugin version missing');
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink() || !$file->isFile() || !in_array(strtolower($file->getExtension()), ['php','js','css','html'], true)) continue;
            $name = str_replace('\\','/',substr($file->getPathname(),strlen($project)+1));
            if (preg_match('~/(?:tests|vendor|node_modules|storage)/~', $name)) continue;
            $files[$name] = ['sha256'=>hash_file('sha256',$file->getPathname()),'bytes'=>$file->getSize()];
        }
        ksort($files,SORT_STRING);
        $result = array_fill_keys([...array_keys(self::COVERED_CATEGORIES),'form_fields','dynamic_registrations'], []);
        foreach ($files as $name=>$_) {
            if (!str_ends_with($name,'.php')) continue;
            $scanned=self::scan((string)file_get_contents($project.'/'.$name),$name);
            foreach($scanned as$category=>$items)foreach($items as$item){
                if($category==='dynamic_registrations'){$result[$category][]=$item;continue;}
                $key=$item['name'];
                $result[$category][$key]??=['name'=>$key,'sources'=>[]];
                $source=['file'=>$item['file'],'line'=>$item['line']];
                if(!in_array($source,$result[$category][$key]['sources'],true))$result[$category][$key]['sources'][]=$source;
                foreach(['anonymous','operation','capability']as$extra)if(isset($item[$extra])){
                    $result[$category][$key][$extra]??=[];
                    if(!in_array($item[$extra],$result[$category][$key][$extra],true))$result[$category][$key][$extra][]=$item[$extra];
                }
            }
        }
        foreach($result as$category=>&$items){
            if($category==='dynamic_registrations')continue;
            ksort($items,SORT_STRING);$items=array_values($items);
        }
        unset($items);
        return ['schema_version'=>1,'baseline'=>['plugin_version'=>trim($version[1]),
            'main_sha256'=>hash('sha256',$main),'source_sha256'=>hash('sha256',json_encode($files,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),
            'source_files'=>$files],'extraction_limits'=>[
                'Only literal registration names are resolved; dynamic calls are listed separately for explicit review.',
                'Form fields are literal HTML-name candidates, not a claim that every field is visible or configurable.',
                'Only setting names and source locations are retained, never option default values or provider credentials.',
            ]] + $result;
    }

    public static function scan(string $code,string $file): array
    {
        $result=array_fill_keys([...array_keys(self::COVERED_CATEGORIES),'form_fields','dynamic_registrations'],[]);
        $tokens=token_get_all($code);
        foreach($tokens as$index=>$token){
            if(!is_array($token))continue;
            if($token[0]===T_VARIABLE && in_array($token[1],['$settings','$plan_settings','$legacySettings'],true)){
                $open=self::next($tokens,$index+1);$key=self::next($tokens,$open+1);$close=self::next($tokens,$key+1);
                if(($tokens[$open]??null)==='[' && ($tokens[$close]??null)===']'){
                    $literal=self::literal([$tokens[$key]??null]);
                    if($literal!==null){
                        $setting=['name'=>$literal,'file'=>$file,'line'=>$token[2]];
                        $result['configuration_keys'][]=$setting;
                        if($token[1]==='$plan_settings'||preg_match('~/(?:installment-plans|loan-calculations|loan-calculator|loan-request-form|applicant-loan-request-form|occupation-documents|loan-contract-signing)\.php$~',$file))
                            $result['plan_settings'][]=$setting;
                    }
                }
            }
            if(!in_array($token[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true))continue;
            $function=strtolower(ltrim($token[1],'\\'));
            if(!in_array($function,['add_shortcode','add_action','add_menu_page','add_submenu_page','get_option','update_option','add_option','delete_option','register_setting'],true))continue;
            $previous=self::previous($tokens,$index-1);
            if(is_array($previous)&&in_array($previous[0],[T_FUNCTION,T_OBJECT_OPERATOR,T_DOUBLE_COLON],true))continue;
            $open=self::next($tokens,$index+1);
            if(($tokens[$open]??null)!=='(')continue;
            $arguments=self::arguments($tokens,$open);
            $position=match($function){'add_menu_page'=>3,'add_submenu_page'=>4,'register_setting'=>1,default=>0};
            $name=self::literal($arguments[$position]??[]);
            if($name===null){
                if(in_array($function,['add_shortcode','add_action','add_menu_page','add_submenu_page','register_setting'],true))
                    $result['dynamic_registrations'][]=['function'=>$function,'file'=>$file,'line'=>$token[2]];
                continue;
            }
            $item=['name'=>$name,'file'=>$file,'line'=>$token[2]];
            if($function==='add_shortcode')$result['shortcodes'][]=$item;
            elseif($function==='add_action'){
                if(preg_match('/^wp_ajax_(nopriv_)?(.+)$/D',$name,$match))
                    $result['ajax_actions'][]=['name'=>$match[2],'file'=>$file,'line'=>$token[2],'anonymous'=>($match[1]??'')!==''];
                elseif(preg_match('/^admin_post_(nopriv_)?(.+)$/D',$name,$match))
                    $result['admin_actions'][]=['name'=>$match[2],'file'=>$file,'line'=>$token[2],'anonymous'=>($match[1]??'')!==''];
            }elseif(in_array($function,['add_menu_page','add_submenu_page'],true)){
                $item['capability']=self::literal($arguments[$function==='add_menu_page'?2:3]??[])??'dynamic';
                $result['admin_pages'][]=$item;
            }else{$item['operation']=$function;$result['options'][]=$item;}
        }
        if(preg_match_all('/\bname\s*=\s*[\x27\"]([A-Za-z_][A-Za-z0-9_\[\]-]*)[\x27\"]/',$code,$fields,PREG_OFFSET_CAPTURE)){
            foreach($fields[1]as[$name,$offset]){
                $line=substr_count(substr($code,0,$offset),"\n")+1;
                $result['form_fields'][]=['name'=>$name,'file'=>$file,'line'=>$line];
                if(preg_match('/^(?:settings|plan_settings)\[([A-Za-z0-9_]+)\]/',$name,$setting))
                    $result['plan_settings'][]=['name'=>$setting[1],'file'=>$file,'line'=>$line];
                if(str_ends_with($file,'/admin-pages/installment-plans.php')&&preg_match('/^(?:market|leasing)_([A-Za-z0-9_]+)$/',$name,$setting))
                    $result['plan_settings'][]=['name'=>$setting[1],'file'=>$file,'line'=>$line];
            }
        }
        return $result;
    }

    private static function next(array $tokens,int $index): int
    {
        while(isset($tokens[$index])&&is_array($tokens[$index])&&in_array($tokens[$index][0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))$index++;
        return $index;
    }

    private static function previous(array $tokens,int $index): mixed
    {
        while($index>=0&&is_array($tokens[$index])&&in_array($tokens[$index][0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))$index--;
        return $tokens[$index]??null;
    }

    private static function literal(array $tokens): ?string
    {
        $tokens=array_values(array_filter($tokens,static fn($token)=>!is_array($token)||!in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)));
        if(count($tokens)!==1||!is_array($tokens[0])||$tokens[0][0]!==T_CONSTANT_ENCAPSED_STRING)return null;
        $text=$tokens[0][1];$value=substr($text,1,-1);
        return $text[0]==="'"?str_replace(["\\'","\\\\"],["'","\\"],$value):stripcslashes($value);
    }

    private static function arguments(array $tokens,int $open): array
    {
        $arguments=[];$current=[];$depth=0;
        for($index=$open+1;isset($tokens[$index]);$index++){
            $token=$tokens[$index];
            if(is_string($token)){
                if($token===')'&&$depth===0){$arguments[]=$current;break;}
                if($token===','&&$depth===0){$arguments[]=$current;$current=[];continue;}
                if(in_array($token,['(','[','{'],true))$depth++;
                elseif(in_array($token,[')',']','}'],true))$depth--;
            }
            $current[]=$token;
        }
        return $arguments;
    }
}
