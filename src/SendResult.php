<?php

declare(strict_types=1);

namespace Diorbit\DiOTP;

use Diorbit\DiOTP\Internal\Payload;

/**
 * The 200 response of POST /otp/send. Keep $requestId to verify the code.
 */
final class SendResult
{
    /**
     * @param string $requestId The id to pass to verifyOtp().
     * @param string $channel   "sms" or "whatsapp".
     * @param string $expiresAt When the code expires, as an ISO 8601 string.
     * @param string $idempotencyKey The Idempotency-Key the SDK sent with this request.
     */
    public function __construct(
        public readonly string $requestId,
        public readonly string $channel,
        public readonly string $expiresAt,
        public readonly string $idempotencyKey,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, string $idempotencyKey): self
    {
        return new self(
            Payload::string($data, 'request_id'),
            Payload::string($data, 'channel'),
            Payload::string($data, 'expires_at'),
            $idempotencyKey,
        );
    }
}
