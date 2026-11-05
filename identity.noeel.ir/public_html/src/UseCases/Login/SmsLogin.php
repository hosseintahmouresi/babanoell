<?php
declare(strict_types=1);

namespace Babanoell\Auth\UseCases\Login;

use Babanoell\Auth\Audit\AuditContext;
use Babanoell\Auth\Audit\AuditEvent;
use Babanoell\Auth\Audit\AuditEventType;
use Babanoell\Auth\Audit\AuditWriterInterface;
use Babanoell\Auth\RateLimit\RateLimitContext;
use Babanoell\Auth\RateLimit\RateLimiterInterface;
use Babanoell\Auth\Repositories\UserRepositoryInterface;
use PDO;
use Throwable;

/** Signs in an active account through an explicitly verified mobile enrollment. */
final class SmsLogin
{
    public const LIFETIME = 300;
    private const ATTEMPTS = 5;

    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepositoryInterface $users,
        private readonly RateLimiterInterface $limits,
        private readonly SessionIssuerInterface $sessions,
        private readonly AuditWriterInterface $audit,
        private readonly string $secret,
        private readonly \Closure $deliver,
    ) {}

    public function request(string $mobile, string $browser, LoginSecurityContext $context): ?string
    {
        if (!$this->allowed('sms.login.send', $mobile, $context)) return null;
        $id = bin2hex(random_bytes(13));
        $purpose = $this->purpose($browser);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->pdo->beginTransaction();
        try {
            $account = $this->enrolled($mobile);
            if ($account === null) {
                $this->pdo->commit();
                return $id;
            }
            $userId = $account['id'];
            $recent = $this->pdo->prepare("SELECT id,purpose FROM two_factor_challenges WHERE user_id=:user AND delivery_channel='sms' AND purpose LIKE 'sms-login:%' AND verified_at IS NULL AND locked_at IS NULL AND expires_at>UTC_TIMESTAMP(6) AND created_at>DATE_SUB(UTC_TIMESTAMP(6),INTERVAL 60 SECOND) ORDER BY created_at DESC LIMIT 1");
            $recent->execute(['user'=>$userId]);
            $prior = $recent->fetch(PDO::FETCH_ASSOC);
            if (is_array($prior)) {
                $this->pdo->commit();
                return $prior['purpose'] === $purpose ? $prior['id'] : $id;
            }
            $close = $this->pdo->prepare("UPDATE two_factor_challenges SET locked_at=UTC_TIMESTAMP(6) WHERE user_id=:user AND purpose=:purpose AND verified_at IS NULL AND locked_at IS NULL");
            $close->execute(['user'=>$userId,'purpose'=>$purpose]);
            $insert = $this->pdo->prepare("INSERT INTO two_factor_challenges(id,user_id,purpose,challenge_hash,delivery_channel,created_at,expires_at) VALUES(:id,:user,:purpose,:hash,'sms',UTC_TIMESTAMP(6),DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 300 SECOND))");
            $insert->execute(['id'=>$id,'user'=>$userId,'purpose'=>$purpose,'hash'=>$this->codeHash($id, $mobile, $code)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
        try { $sent = ($this->deliver)($mobile, $code, $id); }
        catch (Throwable) { $sent = false; }
        if (!$sent) {
            $this->pdo->prepare('UPDATE two_factor_challenges SET locked_at=UTC_TIMESTAMP(6) WHERE id=:id AND verified_at IS NULL')->execute(['id'=>$id]);
        }
        return $id;
    }

    public function verify(string $id, string $code, string $browser, LoginSecurityContext $context): LoginResult
    {
        if (!$this->allowed('sms.login.verify', $id, $context)) return LoginResult::rateLimited();
        $purpose = $this->purpose($browser);
        $this->pdo->beginTransaction();
        try {
            // Read the owning account first, then take locks in the same order as the issue path.
            $find = $this->pdo->prepare('SELECT u.mobile FROM two_factor_challenges t JOIN users u ON u.id=t.user_id WHERE t.id=:id AND t.purpose=:purpose');
            $find->execute(['id'=>$id,'purpose'=>$purpose]);
            $mobile = $find->fetchColumn();
            $account = is_string($mobile) ? $this->enrolled($mobile) : null;
            if ($account === null) {
                $this->pdo->commit();
                return LoginResult::invalidCredentials();
            }
            $get = $this->pdo->prepare("SELECT attempt_count,challenge_hash FROM two_factor_challenges WHERE id=:id AND user_id=:user AND purpose=:purpose AND delivery_channel='sms' AND verified_at IS NULL AND locked_at IS NULL AND expires_at>UTC_TIMESTAMP(6) FOR UPDATE");
            $get->execute(['id'=>$id,'user'=>$account['id'],'purpose'=>$purpose]);
            $challenge = $get->fetch(PDO::FETCH_ASSOC);
            if (!$challenge || (int) $challenge['attempt_count'] >= self::ATTEMPTS) {
                $this->pdo->commit();
                return LoginResult::invalidCredentials();
            }
            if (!hash_equals($challenge['challenge_hash'], $this->codeHash($id, $mobile, $code))) {
                $attempts = (int) $challenge['attempt_count'] + 1;
                $update = $this->pdo->prepare('UPDATE two_factor_challenges SET attempt_count=:attempts,locked_at=IF(:is_locked=1,UTC_TIMESTAMP(6),NULL) WHERE id=:id');
                $update->execute(['id'=>$id,'attempts'=>$attempts,'is_locked'=>$attempts >= self::ATTEMPTS ? 1 : 0]);
                $this->pdo->commit();
                return LoginResult::invalidCredentials();
            }
            $user = $this->users->findById($account['id']);
            if ($user === null || $user->status !== 'active') {
                $this->pdo->rollBack();
                return LoginResult::invalidCredentials();
            }
            $this->pdo->prepare('UPDATE two_factor_challenges SET verified_at=UTC_TIMESTAMP(6) WHERE id=:id')->execute(['id'=>$id]);
            $session = $this->sessions->issue($user, $context);
            if (!$session->issuedSuccessfully()) {
                $this->pdo->rollBack();
                return LoginResult::unavailable();
            }
            $this->audit->write(new AuditEvent(AuditEventType::LoginSucceeded, 'succeeded', AuditContext::fromRawRequestData(
                actorUserId:$user->id, targetUserId:$user->id, sessionId:$session->sessionId(), ipAddress:$context->clientSource(), userAgent:$context->userAgent(),
            ), ['request_id'=>$context->requestId(),'method'=>'sms']));
            $this->pdo->commit();
            return LoginResult::authenticated(['session'=>array_filter([
                'id'=>$session->sessionId(), 'session_credential'=>$session->sessionCredential(), 'refresh_credential'=>$session->refreshCredential(),
                'access_expires_at'=>$session->accessExpiresAt()?->format(DATE_ATOM), 'refresh_expires_at'=>$session->refreshExpiresAt()?->format(DATE_ATOM),
            ], static fn (mixed $value): bool => $value !== null)]);
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function enrolled(string $mobile): ?array
    {
        $statement = $this->pdo->prepare("SELECT u.id FROM users u JOIN user_external_identities e ON e.user_id=u.id AND e.provider='sms_login' AND e.external_id=u.mobile AND e.last_verified_at IS NOT NULL WHERE u.mobile=:mobile AND u.status='active' AND u.disabled_at IS NULL AND (u.locked_until IS NULL OR u.locked_until<=UTC_TIMESTAMP(6)) FOR UPDATE");
        $statement->execute(['mobile'=>$mobile]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function allowed(string $action, string $subject, LoginSecurityContext $context): bool
    {
        $source = $context->clientSource() ?? 'unspecified';
        return $this->limits->check(RateLimitContext::fromRawValues($action.'.source', $source))->allowed()
            && $this->limits->check(RateLimitContext::fromRawValues($action.'.subject', $subject))->allowed();
    }

    private function purpose(string $browser): string
    {
        return 'sms-login:'.substr(hash('sha256', $browser), 0, 54);
    }

    private function codeHash(string $id, string $mobile, string $code): string
    {
        return hash_hmac('sha256', 'sms-login|'.$id.'|'.$mobile.'|'.$code, $this->secret);
    }
}
