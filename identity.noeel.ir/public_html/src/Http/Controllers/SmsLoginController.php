<?php
declare(strict_types=1);

namespace Babanoell\Auth\Http\Controllers;

use Babanoell\Auth\Http\JsonResponse;
use Babanoell\Auth\Http\Request;
use Babanoell\Auth\Http\ResponseMapper;
use Babanoell\Auth\Platform\PayloadAuth;
use Babanoell\Auth\Platform\RequestContext;
use Babanoell\Auth\Platform\ProxyContext;
use Babanoell\Auth\UseCases\Login\LoginSecurityContext;
use Babanoell\Auth\UseCases\Login\SmsLogin;
use InvalidArgumentException;

final class SmsLoginController
{
    public function __construct(private readonly ?SmsLogin $sms, private readonly string $secret) {}

    public function handle(Request $request, string $action): JsonResponse
    {
        if (strlen($this->secret) < 32 || RequestContext::callerService() !== 'panel'
            || !PayloadAuth::verify($request->header('X-Noel-Payload-Signature'), 'panel', (string) $request->header('X-Noel-Timestamp'),
                RequestContext::id(), $request->method(), $request->path(), $request->rawBody(), $this->secret)) {
            return ResponseMapper::error(403, 'service_access_denied', 'دسترسی سرویس مجاز نیست.');
        }
        if ($action === 'status') return new JsonResponse(200, ['data'=>['enabled'=>$this->sms !== null]]);
        if ($this->sms === null) return ResponseMapper::error(503, 'sms_login_unavailable', 'ورود با کد پویا در دسترس نیست.');
        if (strlen($request->rawBody()) > 2000) return ResponseMapper::error(413, 'invalid_input', 'حجم فرم بیش از حد مجاز است.');
        try { $input = $request->json(); }
        catch (InvalidArgumentException) { return ResponseMapper::malformedJson(); }
        $browser = $input['browser'] ?? null;
        if (!is_string($browser) || preg_match('/^[a-f0-9]{64}$/D', $browser) !== 1) {
            return ResponseMapper::error(422, 'invalid_input', 'فرم ورود معتبر نیست.');
        }
        $source = $request->header('X-Forwarded-For');
        $ip = is_string($source) && filter_var($source, FILTER_VALIDATE_IP) ? $source : ProxyContext::clientIp($_SERVER);
        $context = new LoginSecurityContext($ip, $request->header('User-Agent'), RequestContext::id());
        if ($action === 'start') {
            $mobile = $input['mobile'] ?? null;
            if (!is_string($mobile) || preg_match('/^09\d{9}$/D', $mobile) !== 1) return ResponseMapper::error(422, 'invalid_mobile', 'شماره همراه معتبر نیست.');
            $challenge = $this->sms->request($mobile, $browser, $context);
            if ($challenge === null) return ResponseMapper::error(429, 'rate_limited', 'تعداد درخواست‌ها بیش از حد مجاز است.');
            return new JsonResponse(202, ['data'=>['challenge_id'=>$challenge,'expires_in'=>SmsLogin::LIFETIME]]);
        }
        $id = $input['challenge_id'] ?? null;
        $code = $input['code'] ?? null;
        if (!is_string($id) || preg_match('/^[a-f0-9]{26}$/D', $id) !== 1 || !is_string($code) || preg_match('/^\d{6}$/D', $code) !== 1) {
            return ResponseMapper::error(422, 'invalid_input', 'کد شش‌رقمی معتبر وارد کنید.');
        }
        $result = $this->sms->verify($id, $code, $browser, $context);
        return new JsonResponse($result->statusCode(), $result->toPayload());
    }
}
