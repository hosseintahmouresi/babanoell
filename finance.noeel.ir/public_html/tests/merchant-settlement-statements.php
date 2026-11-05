<?php
declare(strict_types=1);

use Babanoell\Finance\App\Config;
use Babanoell\Finance\Http\{HttpResponse, HttpTransportInterface, LoansClient, PartnersClient};
use Babanoell\Finance\Repository\PdoFinanceRepository;
use Babanoell\Finance\Security\Principal;
use Babanoell\Finance\Service\{MerchantCycleException, MerchantSettlementStatements};

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Finance\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
    if (is_file($file)) require $file;
});
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function rejected(int $status, callable $call): void {
    try { $call(); }
    catch (MerchantCycleException $error) { check($error->httpStatus === $status, 'Wrong error status'); return; }
    throw new RuntimeException('Expected rejection');
}
final class StatementTransport implements HttpTransportInterface
{
    public array $responses = [];
    public array $seen = [];
    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        check($method === 'GET' && $body === null && ($headers['Authorization'] ?? '') === 'Bearer fixture-actor', 'Must forward actor bearer for read');
        $path = parse_url($url, PHP_URL_PATH);
        $this->seen[] = $path;
        return $this->responses[$path] ?? new HttpResponse(404, null);
    }
}
$pdo = new PDO('sqlite::memory:', options:[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE settlement_cycles(id TEXT,cycle_no TEXT,merchant_id TEXT,status TEXT,settlement_date TEXT,merchant_total TEXT,description TEXT,total_amount TEXT,created_by_user_id TEXT)');
$pdo->exec('CREATE TABLE settlement_cycle_items(cycle_id TEXT,request_id TEXT,merchant_amount TEXT,leasing_amount TEXT)');
$id = str_repeat('a',26); $otherCycle = str_repeat('b',26); $open = str_repeat('c',26); $merchant = str_repeat('d',26); $other = str_repeat('e',26);
$request = str_repeat('1',26); $otherRequest = str_repeat('2',26); $deniedRequest = str_repeat('3',26);
$cycleInsert = $pdo->prepare('INSERT INTO settlement_cycles VALUES(?,?,?,?,?,?,?,?,?)');
foreach ([[$id,'OWN',$merchant,'closed'],[$otherCycle,'OTHER',$other,'closed'],[$open,'DRAFT',$merchant,'open']] as $row) {
    $cycleInsert->execute([...$row,'2026-11-27','1200.25','شرح','2000','operator-id']);
}
$itemInsert = $pdo->prepare('INSERT INTO settlement_cycle_items VALUES(?,?,?,?)');
foreach ([$request, $otherRequest, $deniedRequest] as $item) $itemInsert->execute([$id,$item,'1200.25','800']);
$config = new Config('finance', 'test', 'localhost', 3306, 'fixture', 'fixture', '', 'utf8mb4',
    'http://identity.test', 'http://loans.test', 'http://partners.test', 'http://documents.test');
$transport = new StatementTransport();
$service = new MerchantSettlementStatements(new PdoFinanceRepository($pdo), new PartnersClient($config,$transport), new LoansClient($config,$transport));
$memberPath = '/api/v1/me/merchant';
$actor = new Principal('fixture','Fixture',['acceptor'],[]);
$transport->responses[$memberPath] = new HttpResponse(200, ['data'=>['merchant'=>['id'=>$merchant,'name'=>'پذیرندهٔ نمونه','status'=>'active','financial_settings'=>['iban'=>'PRIVATE']]]]);
$transport->responses['/api/v1/requests/'.$request] = new HttpResponse(200, ['data'=>['request'=>['id'=>$request,'merchant_id'=>$merchant,'request_no'=>'APP-01','full_name'=>'PRIVATE','national_code'=>'PRIVATE','facility_amount'=>'1500.25','wallet_charge'=>'7.00']]]);
$transport->responses['/api/v1/requests/'.$otherRequest] = new HttpResponse(200, ['data'=>['request'=>['id'=>$otherRequest,'merchant_id'=>$other,'request_no'=>'MUST-NOT-LEAK']]]);
$listed = $service->list($actor,'fixture-actor',1);
check(array_column($listed['items'], 'id') === [$id] && $listed['total'] === 1, 'List must show only own closed cycles');
$detail = $service->detail($actor,'fixture-actor',$id,1);
check(array_column($detail['items'],'request_no') === ['APP-01'] && $detail['items'][0]['merchant_amount'] === '1200.25', 'Only display case details verified by Loans with exact merchant amounts');
$json = json_encode([$listed,$detail], JSON_THROW_ON_ERROR);
foreach (['PRIVATE','national_code','operator-id','leasing_amount','MUST-NOT-LEAK','total_amount'] as $secret) check(!str_contains($json,$secret),'Unexpected private field');
rejected(404, fn()=>$service->detail($actor,'fixture-actor',$otherCycle,1));
rejected(404, fn()=>$service->detail($actor,'fixture-actor',$open,1));
$seen = count($transport->seen);
rejected(403, fn()=>$service->list(new Principal('fixture','Fixture',['finance_expert'],['finance.cycles.read']),'fixture-actor',1));
check(count($transport->seen) === $seen, 'Reject unauthorized role before dependency lookup');
rejected(403, fn()=>$service->list(new Principal('fixture','Fixture',['acceptor'],[],['grants'=>[['scope_type'=>'merchant','scope_id'=>$merchant,'effect'=>'deny']]]),'fixture-actor',1));
$transport->responses[$memberPath] = new HttpResponse(200, ['data'=>['merchant'=>['id'=>$merchant,'status'=>'inactive']]]);
rejected(403, fn()=>$service->list($actor,'fixture-actor',1));
$transport->responses[$memberPath] = new HttpResponse(200, ['data'=>['merchant'=>null]]);
rejected(403, fn()=>$service->detail($actor,'fixture-actor',$id,1));
$transport->responses[$memberPath] = new HttpResponse(503, null);
rejected(503, fn()=>$service->list($actor,'fixture-actor',1));
$source = file_get_contents($root.'/public/index.php');
$login = strpos($source, '(new Authenticator($identityClient))->authenticate($request)');
$route = strpos($source, '/api/v1/me/settlement-cycles');
check($login !== false && $route !== false && $login < $route && str_contains(substr($source,$route,1030),"header('Allow: GET')"), 'Route must follow actor authentication and stay GET only');
echo "[PASS] Merchant statement scoping, actor bearer, closed cycles, and safe case details.\n";
