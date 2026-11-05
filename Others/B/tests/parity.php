<?php
declare(strict_types=1);

$implementation = dirname(__DIR__) . '/tools/parity/ReferenceInventory.php';
if (!is_file($implementation)) {
    fwrite(STDERR, "[FAIL] Reference inventory extractor is not implemented\n"); exit(1);
}
require_once $implementation;
require_once dirname(__DIR__).'/tools/parity/FeatureCatalog.php';
use Noel\Parity\ReferenceInventory;

$checks=0;$failures=0;
function parityCheck(bool $condition,string $message='Unexpected parity result'):void { if(!$condition)throw new RuntimeException($message); }
function parityCase(string $name,callable $test):void {
    global $checks,$failures;$checks++;
    try{$test();echo "[PASS] $name\n";}catch(Throwable $error){$failures++;echo "[FAIL] $name: {$error->getMessage()}\n";}
}
parityCase('token extraction ignores comments and records real WordPress entry points',static function():void{
    $code= <<<'PHP'
<?php
// add_shortcode('not_real', 'ignored');
$example = "add_action('wp_ajax_not_real', 'ignored')";
add_shortcode('example_form', 'render_form');
add_action('wp_ajax_example_save', 'save_example');
add_action('wp_ajax_nopriv_example_save', 'save_example');
add_action('admin_post_example_export', 'export_example');
add_menu_page('Title', 'Menu', 'manage_options', 'example-page', 'render_page');
get_option('example_settings', 'never-record-this-default');
$value = $settings['fixed_monthly_rate'];
add_action('wp_ajax_' . $action, 'dynamic_handler');
PHP;
    $result=ReferenceInventory::scan($code,'plugin/includes/admin-pages/installment-plans.php');
    parityCheck(array_column($result['shortcodes'],'name')===['example_form']);
    parityCheck(array_column($result['ajax_actions'],'name')===['example_save','example_save']);
    parityCheck($result['ajax_actions'][0]['anonymous']===false && $result['ajax_actions'][1]['anonymous']===true);
    parityCheck($result['admin_actions'][0]['name']==='example_export');
    parityCheck($result['admin_pages'][0]['name']==='example-page');
    parityCheck($result['options'][0]['name']==='example_settings');
    parityCheck($result['plan_settings'][0]['name']==='fixed_monthly_rate');
    parityCheck(count($result['dynamic_registrations'])===1);
    parityCheck(!str_contains(json_encode($result),'never-record-this-default'),'default value leaked into inventory');
});

$root=dirname(__DIR__);
parityCase('tracked inventory exactly matches the current reference plugin',static function()use($root):void{
    $file=$root.'/docs/parity/reference-inventory.json';
    parityCheck(is_file($file),'reference-inventory.json is missing');
    $actual=ReferenceInventory::build($root);
    $tracked=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    parityCheck($actual===$tracked,'Reference plugin changed; regenerate and review the parity inventory');
});
parityCase('matrix has unique IDs, existing evidence, acceptance criteria and full reference coverage',static function()use($root):void{
    $path=$root.'/docs/parity/feature-matrix.json';
    parityCheck(is_file($path),'feature-matrix.json is missing');
    $matrix=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $inventory=ReferenceInventory::build($root);$covered=[];$ids=[];
    parityCheck($matrix===Noel\Parity\FeatureCatalog::build($inventory),'Generated matrix is stale; run php tools/parity-build.php');
    foreach($matrix['features'] as$feature){
        parityCheck(preg_match('/^[A-Z]+-\d{3}$/D',$feature['id'])===1,'invalid ID');
        parityCheck(!isset($ids[$feature['id']]),'duplicate ID '.$feature['id']);$ids[$feature['id']]=true;
        parityCheck(in_array($feature['status'],['implemented_unverified','partial','gap','verified_local','platform_replacement'],true),'invalid status');
        parityCheck(in_array($feature['priority'],['P0','P1','P2'],true),'invalid priority');
        parityCheck(trim($feature['acceptance'])!=='' && $feature['roles']!==[],'missing acceptance/role');
        foreach(['legacy_evidence','current_evidence']as$kind)foreach($feature[$kind]as$evidence){
            parityCheck(!str_contains($evidence,'..') && is_file($root.'/'.$evidence),'missing evidence '.$evidence);
        }
        parityCheck($feature['legacy_evidence']!==[],'missing legacy evidence');
        foreach($feature['reference_ids']as$reference)$covered[$reference]=true;
    }
    foreach($matrix['reference_exclusions'] as$excluded){parityCheck(trim($excluded['reason'])!=='','exclusion needs a reason');foreach($excluded['reference_ids']as$reference)$covered[$reference]=true;}
    $expected=[];
    foreach(ReferenceInventory::COVERED_CATEGORIES as$category=>$prefix)foreach($inventory[$category]as$item)$expected[$prefix.':'.$item['name']]=true;
    $missing=array_diff_key($expected,$covered);$unknown=array_diff_key($covered,$expected);
    parityCheck($missing===[],'unmapped references: '.implode(', ',array_keys($missing)));
    parityCheck($unknown===[],'unknown references: '.implode(', ',array_keys($unknown)));
    parityCheck($ids!==[],'matrix is empty');
});
echo "Parity: $checks checks, $failures failed\n";
exit($failures===0?0:1);
