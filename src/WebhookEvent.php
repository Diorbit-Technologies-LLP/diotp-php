<?php

declare(strict_types=1);

namespace Diorbit\DiOTP;

use Diorbit\DiOTP\Internal\Payload;

/**
 * A verified webhook event: otp.sent, otp.delivered, otp.failed or otp.verified.
 */
final class WebhookEvent
{
    public const OTP_SENT = 'otp.sent';
    public const OTP_DELIVERED = 'otp.delivered';
    public const OTP_FAILED = 'otp.failed';
    public const OTP_VERIFIED = 'otp.verified';

    /**
     * @param string       $event     The event name, for example "otp.delivered".
     * @param string       $createdAt When the event was created, as an ISO 8601 string.
     * @param string|null  $requestId The request_id from the send response.
     * @param string|null  $channel   "sms" or "whatsapp", on otp.sent, otp.delivered and otp.failed.
     * @param string|null  $status    "delivered" or "failed", on delivery receipts.
     * @param array<mixed> $data      The whole decoded payload, including any field added later.
     */
    public function __construct(
        public readonly string $event,
        public readonly string $createdAt,
        public readonly ?string $requestId,
        public readonly ?string $channel,
        public readonly ?string $status,
        public readonly array $data,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Payload::string($data, 'event'),
            Payload::string($data, 'created_at'),
            Payload::optionalString($data, 'request_id'),
            Payload::optionalString($data, 'channel'),
            Payload::optionalString($data, 'status'),
            $data,
        );
    }
}
