<?php
declare(strict_types=1);

use Babanoell\Auth\App\App;
use Babanoell\Auth\App\Config;
use Babanoell\Auth\App\Container;
use Babanoell\Auth\App\Routes;
use Babanoell\Auth\Http\Request;
use Babanoell\Auth\Http\Response;
use Babanoell\Auth\Platform\RequestContext;
use Babanoell\Auth\Platform\ServiceAuth;
use Babanoell\Auth\Security\HmacTokenHasher;
use Babanoell\Auth\Security\PhpPasswordHasher;

if (PHP_SAPI !== 'cli') exit(1);
spl_autoload_register(static function (string $class): void {
    $prefix = 'Babanoell\\Auth\\';
    if (!str_starts_with($class, $prefix)) return;
    $path = dirname(__DIR__).'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require $path;
});

function expect(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected '.json_encode($expected).' but got '.json_encode($actual));
    }
}

$pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('UTC_TIMESTAMP', static fn (int $precision): string => gmdate('Y-m-d H:i:s').'.000000', 1);
$pdo->exec(<<<'SQL'
CREATE TABLE users (id TEXT PRIMARY KEY, display_name TEXT, status TEXT, disabled_at TEXT, email TEXT, mobile TEXT);
CREATE TABLE roles (id TEXT PRIMARY KEY, name TEXT, label TEXT, description TEXT, is_system INTEGER);
CREATE TABLE user_roles (user_id TEXT, role_id TEXT, expires_at TEXT);
CREATE TABLE permissions (id TEXT PRIMARY KEY, name TEXT);
CREATE TABLE role_permissions (role_id TEXT, permission_id TEXT);
CREATE TABLE sessions (id TEXT PRIMARY KEY, user_id TEXT, refresh_token_hash TEXT, token_family_id TEXT, access_token_hash TEXT, access_expires_at TEXT, refresh_expires_at TEXT, revoked_at TEXT);
SQL);

$tokenHasher = new HmacTokenHasher('local-fixture-pepper');
$secret = str_repeat('s', 32);
$id = static fn (int $number): string => sprintf('%026x', $number);
$expiry = gmdate('Y-m-d H:i:s', time() + 3600);
$expired = gmdate('Y-m-d H:i:s', time() - 3600);
$addRole = $pdo->prepare('INSERT INTO roles VALUES (?, ?, ?, NULL, 0)');
foreach (['bank_expert','operations_expert','operator','workflow','admin','super_admin','ordinary'] as $role) {
    $addRole->execute([$role, $role, $role]);
}
$pdo->exec("INSERT INTO permissions VALUES ('assign', 'loans.requests.assign_bank'), ('workflow', 'loans.requests.workflow_admin');");
$pdo->exec("INSERT INTO role_permissions VALUES ('operator', 'assign'), ('workflow', 'workflow');");
$addUser = $pdo->prepare('INSERT INTO users VALUES (?, ?, ?, ?, ?, ?)');
$addMembership = $pdo->prepare('INSERT INTO user_roles VALUES (?, ?, ?)');
$addSession = $pdo->prepare('INSERT INTO sessions VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
foreach (['operator','workflow','admin','super_admin','ordinary','disabled','revoked','expired'] as $i=>$actor) {
    $userId = $id(100 + $i);
    $addUser->execute([$userId, $actor, 'active', $actor === 'disabled' ? $expired : null, null, null]);
    $addMembership->execute([$userId, in_array($actor, ['disabled','revoked','expired'], true) ? 'operator' : $actor, null]);
    $addSession->execute([$userId,$userId,'refresh','family',$tokenHasher->hash($actor),$actor === 'expired' ? $expired : $expiry,$expiry,$actor === 'revoked' ? $expired : null]);
}
foreach ([
    [$id(1),'Expert %_ A','active',null,'bank_expert',null],
    [$id(2),'Expert B','active',null,'bank_expert',$expiry],
    [$id(3),'Expert C','inactive',null,'bank_expert',null],
    [$id(4),'Expert D','active',$expired,'bank_expert',null],
    [$id(5),'Expert E','active',null,'bank_expert',$expired],
    [$id(6),'Expert F','active',null,'operations_expert',null],
    [$id(7),null,'active',null,'operations_expert',null],
    [$id(8),'Expert B','active',null,'bank_expert',null],
] as [$expertId,$name,$status,$disabledAt,$role,$roleExpiresAt]) {
    $addUser->execute([$expertId,$name,$status,$disabledAt,'fixture@example.test','contact-fixture']);
    $addMembership->execute([$expertId,$role,$roleExpiresAt]);
}

function buildApp(PDO $pdo, HmacTokenHasher $hasher, string $secret, string $mode = 'optional'): App
{
    return App::createFromContainer(new Container(
        new Config('identity', 'test', ['service_auth_secret'=>$secret,'service_auth_mode'=>$mode]),
        passwordHasher: new PhpPasswordHasher(PASSWORD_BCRYPT),
        tokenHasher: $hasher,
        pdo: $pdo,
    ));
}

function requestDirectory(App $app, array $query = [], ?string $bearer = 'operator', ?string $caller = 'panel', string $secret = '', string $method = 'GET'): Response
{
    RequestContext::set('assignment_fixture_req');
    $path = Routes::ASSIGNMENT_EXPERTS_PATH;
    $headers = $caller === null ? [] : ServiceAuth::outbound($caller, $method, $path.'?'.http_build_query($query), null, $secret);
    if ($bearer !== null) $headers['Authorization'] = 'Bearer '.$bearer;
    return $app->handle(new Request($method, $path, array_change_key_case($headers, CASE_LOWER), '', $query));
}

function dataOf(Response $response): array
{
    expect(200, $response->statusCode());
    return json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR)['data'];
}

$app = buildApp($pdo, $tokenHasher, $secret);
$bank = ['role'=>'bank_expert'];
$operations = ['role'=>'operations_expert'];
$call = static fn (array $query, ?string $bearer = 'operator', ?string $caller = 'panel'): Response => requestDirectory($app, $query, $bearer, $caller, $secret);
$bankItems = [
    ['id'=>$id(1),'display_name'=>'Expert %_ A'],
    ['id'=>$id(2),'display_name'=>'Expert B'],
    ['id'=>$id(8),'display_name'=>'Expert B'],
];
expect(['items'=>$bankItems,'total'=>3,'page'=>1,'per_page'=>100], dataOf($call($bank)));
expect('no-store', $call($bank)->headers()['Cache-Control']);
expect($bankItems, dataOf($call($bank, 'operator', 'loans'))['items']);
expect([$bankItems[0]], dataOf($call($bank + ['q'=>'%_']))['items']);
expect([], dataOf($call($bank + ['q'=>'fixture@example.test']))['items']);
expect([], dataOf($call($bank + ['q'=>'contact-fixture']))['items']);
expect(['items'=>[$bankItems[2]],'total'=>3,'page'=>3,'per_page'=>1], dataOf($call($bank + ['q'=>'Expert','page'=>'3','per_page'=>'1'])));
expect(100, dataOf($call($bank + ['per_page'=>'200']))['per_page']);
expect(['items'=>[],'total'=>3,'page'=>PHP_INT_MAX,'per_page'=>100], dataOf($call($bank + ['page'=>(string) PHP_INT_MAX])));
expect([$bankItems[1]], dataOf($call($bank + ['id'=>$id(2)]))['items']);
foreach ([3,4,5,6,999] as $ineligible) expect([], dataOf($call($bank + ['id'=>$id($ineligible)]))['items']);
expect([], dataOf($call($bank + ['id'=>$id(2),'q'=>'%_']))['items']);
expect(['id'=>$id(7),'display_name'=>''], dataOf($call($operations + ['id'=>$id(7)],'workflow'))['items'][0]);
expect(200, $call($bank, 'admin')->statusCode());
expect(403, $call($operations, 'admin')->statusCode());
expect(403, $call($operations, 'operator')->statusCode());
expect(200, $call($operations, 'super_admin')->statusCode());
expect(200, $call($bank, 'workflow')->statusCode());
expect(403, $call($bank + ['id'=>$id(1)], 'ordinary')->statusCode());
foreach ([null,'disabled','revoked','expired','unrecognized'] as $badBearer) expect(401, $call($bank, $badBearer)->statusCode());
expect(403, $call($bank, 'operator', 'finance')->statusCode());
expect(401, $call($bank, 'operator', null)->statusCode());
expect(null, RequestContext::callerService());
expect(401, requestDirectory($app, $bank, caller:'loans')->statusCode());
expect(401, requestDirectory($app, $bank, caller:'loans', secret:str_repeat('x', 32))->statusCode());
expect(405, requestDirectory($app, $bank, secret:$secret, method:'POST')->statusCode());
expect(401, requestDirectory(buildApp($pdo, $tokenHasher, $secret, 'disabled'), $bank, caller:null)->statusCode());
expect(200, requestDirectory(buildApp($pdo, $tokenHasher, '', 'optional'), $bank, caller:null)->statusCode());
foreach ([[],['role'=>'admin'],['role'=>['bank_expert']],$bank+['id'=>'xyz'],$bank+['q'=>['Expert']],$bank+['q'=>str_repeat('x',481)],$bank+['page'=>'0'],$bank+['per_page'=>['1']]] as $badQuery) {
    expect(422, $call($badQuery)->statusCode());
}
$pdo->exec('ALTER TABLE users RENAME COLUMN display_name TO unavailable_name');
expect(503, $call($bank)->statusCode());

echo "Assignment expert directory integration checks passed.\n";
