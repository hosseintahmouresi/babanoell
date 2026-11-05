<?php
declare(strict_types=1);

use Babanoell\Loans\App\Config;
use Babanoell\Loans\Http\HttpResponse;
use Babanoell\Loans\Http\HttpTransportInterface;
use Babanoell\Loans\Http\IdentityClient;
use Babanoell\Loans\Http\Request;
use Babanoell\Loans\Platform\ServiceAuth;
use Babanoell\Loans\Security\AssignmentDirectoryUnavailable;
use Babanoell\Loans\Security\AssignmentExpertValidator;
use Babanoell\Loans\Security\Authenticator;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (str_starts_with($class, $prefix)) {
        require $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    }
});

function check(bool $passed, string $description): void
{
    if (!$passed) throw new RuntimeException($description);
}

function rejects(callable $run, string $expected): void
{
    try {
        $run();
    } catch (Throwable $error) {
        check($error instanceof $expected, 'Expected '.$expected.', got '.get_class($error));
        return;
    }
    throw new RuntimeException('Expected '.$expected);
}

final class AssignmentTransport implements HttpTransportInterface
{
    public HttpResponse|Throwable $response;
    public array $calls = [];

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        if ($this->response instanceof Throwable) throw $this->response;
        return $this->response;
    }
}

function directory(array $items, int $total): HttpResponse
{
    return new HttpResponse(200, ['data'=>['items'=>$items,'total'=>$total,'page'=>1,'per_page'=>20]]);
}

$id = str_repeat('a', 26);
$other = str_repeat('b', 26);
$bearer = 'synthetic-actor';
$secret = str_repeat('k', 32);
$transport = new AssignmentTransport();
$config = new Config('loans', 'test', 'localhost', 3306, 'test', 'test', '', 'utf8mb4', 'https://identity.example.test', serviceAuthSecret: $secret);
$validator = new AssignmentExpertValidator(new IdentityClient($config, $transport));
$transport->response = directory([['id'=>$id,'display_name'=>'کارشناس نمونه']], 1);
foreach ([AssignmentExpertValidator::BANK, AssignmentExpertValidator::OPERATIONS] as $role) {
    check($validator->validate($role, ' '.$id.' ', $bearer) === $id, 'Confirmed target accepted');
    $call = $transport->calls[array_key_last($transport->calls)];
    $path = '/api/v1/assignment-experts';
    check($call['method'] === 'GET' && $call['url'] === 'https://identity.example.test'.$path.'?role='.$role.'&id='.$id && $call['body'] === null, 'Owner lookup contract');
    $headers = $call['headers'];
    check(($headers['Authorization'] ?? null) === 'Bearer '.$bearer, 'Uses actor bearer');
    check(ServiceAuth::verify($headers['X-Noel-Service'], $headers['X-Noel-Timestamp'], $headers['X-Noel-Signature'], 'GET', $path, null, $secret, 'required')['authenticated'], 'Uses Loans service authentication');
}

foreach ([null, '', '   '] as $blank) {
    check($validator->validate(AssignmentExpertValidator::BANK, $blank, $bearer, true) === '', 'Existing unassignment support');
    rejects(static fn () => $validator->validate(AssignmentExpertValidator::BANK, $blank, $bearer), InvalidArgumentException::class);
}
foreach ([false, [], 1, str_repeat('A', 26), $id."\nmore", $id."\0"] as $invalid) {
    rejects(static fn () => $validator->validate(AssignmentExpertValidator::BANK, $invalid, $bearer, true), InvalidArgumentException::class);
}
rejects(static fn () => $validator->validate('admin', $id, $bearer), InvalidArgumentException::class);
rejects(static fn () => $validator->validate(AssignmentExpertValidator::BANK, $id, ''), AssignmentDirectoryUnavailable::class);
check(count($transport->calls) === 2, 'Rejects invalid input locally and skips the directory for unassignment');

$transport->response = directory([], 0);
rejects(static fn () => $validator->validate(AssignmentExpertValidator::BANK, $id, $bearer), InvalidArgumentException::class);
foreach ([
    new HttpResponse(0, null, '', 'timeout'),
    new HttpResponse(503, ['error'=>['message'=>'private upstream detail']]),
    new HttpResponse(403, []),
    new HttpResponse(200, null),
    new HttpResponse(200, ['data'=>['items'=>[],'total'=>0,'page'=>2,'per_page'=>20]]),
    directory([['id'=>$other,'display_name'=>'دیگر']], 1),
    directory([['id'=>$id]], 1),
    directory([['id'=>$id,'display_name'=>'A'],['id'=>$other,'display_name'=>'B']], 2),
    directory([], 1),
    new RuntimeException('transport failure'),
] as $invalidResponse) {
    $transport->response = $invalidResponse;
    rejects(static fn () => $validator->validate(AssignmentExpertValidator::OPERATIONS, $id, $bearer), AssignmentDirectoryUnavailable::class);
}

$auth = new Authenticator(new IdentityClient($config, $transport));
$request = new Request('POST', '/api/v1/requests', ['authorization'=>'Bearer '.$bearer]);
foreach ([0=>503, 502=>503, 503=>503, 401=>401] as $upstreamStatus=>$expectedStatus) {
    $transport->response = new HttpResponse($upstreamStatus, null);
    $result = $auth->authenticate($request);
    check($result['principal'] === null && $result['error']['status'] === $expectedStatus, 'Actor authentication status mapping');
}

echo "Assignment eligibility tests passed.\n";
