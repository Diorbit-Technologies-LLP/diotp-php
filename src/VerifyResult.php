<?php

declare(strict_types=1);

namespace Diorbit\DiOTP;

use Diorbit\DiOTP\Internal\Payload;

/**
 * The 200 response of POST /otp/verify. A wrong, expired or used code throws instead, so a returned
 * VerifyResult always has $verified === true.
 */
final class VerifyResult
{
    /**
     * @param string $verifiedAt When the code was verified, as an ISO 8601 string.
     */
    public function __construct(
        public readonly string $requestId,
        public readonly bool $verified,
        public readonly string $verifiedAt,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Payload::string($data, 'request_id'),
            Payload::bool($data, 'verified'),
            Payload::string($data, 'verified_at'),
        );
    }
}
