<?php
declare(strict_types=1);

use Babanoell\Auth\Audit\PdoAuditWriter;
use Babanoell\Auth\Database\MigrationRunner;
use Babanoell\Auth\RateLimit\{RateLimitContext,RateLimitDecision,RateLimiterInterface};
use Babanoell\Auth\Repositories\Pdo\{PdoSessionRepository,PdoUserRepository};
use Babanoell\Auth\Security\HmacTokenHasher;
use Babanoell\Auth\UseCases\Login\{DatabaseSessionIssuer,LoginSecurityContext,SmsLogin};

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Auth\\';
    if (str_starts_with($class, $prefix)) require $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
});
$dsn = (string) getenv('BABANOELL_TEST_MARIADB_DSN');
if (preg_match('/^mysql:host=127\.0\.0\.1;port=\d{4,5};dbname=babanoell_fixture_bulk_[a-f0-9]{12};charset=utf8mb4$/D', $dsn) !== 1) exit(2);
$pdo = new PDO($dsn, (string) getenv('BABANOELL_TEST_MARIADB_USER'), (string) getenv('BABANOELL_TEST_MARIADB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn() !== 0) exit(2);
(new MigrationRunner($pdo, $root.'/database/migrations'))->up();
$insert = $pdo->prepare("INSERT INTO users(id,mobile,display_name,status) VALUES (?,?,?,'active')");
$user = str_repeat('d', 26);
$mobile = '09120000001';
$insert->execute([$user,$mobile,'متقاضی آزمایشی']);
$insert->execute([str_repeat('e',26),'09120000002','حساب بدون شماره تأییدشده']);
$pdo->prepare("INSERT INTO user_external_identities(id,user_id,provider,external_id,last_verified_at) VALUES (?,?,'sms_login',?,UTC_TIMESTAMP(6))")
    ->execute([str_repeat('f',26),$user,$mobile]);
$limits = new class implements RateLimiterInterface {
    public function check(RateLimitContext $context): RateLimitDecision { return RateLimitDecision::allow(5); }
};
$deliveries = [];
$service = new SmsLogin($pdo, new PdoUserRepository($pdo), $limits,
    new DatabaseSessionIssuer(new PdoSessionRepository($pdo), new HmacTokenHasher(bin2hex(random_bytes(32))), sessionIssuingEnabled:true, tokenPepperReady:true),
    new PdoAuditWriter($pdo), bin2hex(random_bytes(32)), static function (string $to, string $code, string $id) use (&$deliveries): bool {
        $deliveries[] = compact('to','code','id');
        return true;
    });
$context = new LoginSecurityContext('127.0.0.1', 'fixture');
$browser = str_repeat('a',64);
$other = str_repeat('b',64);
$check = static function (bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); };
$check(is_string($service->request('09120000002',$browser,$context)) && $deliveries===[], 'Unverified number must not receive a code.');
$challenge = $service->request($mobile,$browser,$context);
$check($service->request($mobile,$browser,$context)===$challenge && count($deliveries)===1 && $deliveries[0]['to']===$mobile, 'Within cooldown the same browser must not send twice.');
$code = $deliveries[0]['code'];
$wrong = $code==='000000' ? '000001' : '000000';
$check($service->verify($challenge,$wrong,$browser,$context)->statusCode()===401, 'Wrong code must fail.');
$check($service->verify($challenge,$code,$other,$context)->statusCode()===401, 'Wrong browser must fail.');
$result=$service->verify($challenge,$code,$browser,$context);
$check($result->active() && is_string($result->data()['session']['session_credential'] ?? null), 'A matching fresh code should issue a session.');
$check($service->verify($challenge,$code,$browser,$context)->statusCode()===401, 'A consumed code must not issue another session.');
$check((int)$pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn()===1, 'Expected exactly one issued session.');
$expired=$service->request($mobile,$browser,$context);
$pdo->prepare('UPDATE two_factor_challenges SET expires_at=DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 1 MINUTE) WHERE id=?')->execute([$expired]);
$check($service->verify($expired,$deliveries[1]['code'],$browser,$context)->statusCode()===401, 'Expired code must fail.');
$pdo->prepare("UPDATE users SET status='disabled',disabled_at=UTC_TIMESTAMP(6) WHERE id=?")->execute([$user]);
$before=count($deliveries);
$service->request($mobile,$browser,$context);
$check(count($deliveries)===$before, 'A disabled account must not receive a code.');
echo "PASS: verified number, guest privacy, resend cooldown, browser binding, expiry, real session issuance and single use.\n";
