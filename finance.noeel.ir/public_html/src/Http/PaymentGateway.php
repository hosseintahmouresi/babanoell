<?php
declare(strict_types=1);
namespace Babanoell\Finance\Http;

/** Only the integrations service talks to the online gateway. */
interface PaymentGateway
{
    /** @param array<string,mixed> $payload */
    public function zarinpalRequest(array $payload, string $idempotencyKey): HttpResponse;

    /** @param array<string,mixed> $payload */
    public function zarinpalVerify(array $payload): HttpResponse;
}
