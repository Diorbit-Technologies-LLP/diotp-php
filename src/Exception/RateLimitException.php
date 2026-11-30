<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 429: resend_cooldown, phone_hourly_limit, phone_daily_limit, api_key_minute_limit, rate_limited
 * or too_many_attempts. Never retried automatically.
 *
 * getRetryAfter() is the Retry-After response header in seconds, or null when the API did not send
 * one (it does not today).
 */
class RateLimitException extends DiOTPException
{
    public function __construct(
        string $message,
        string $errorCode = 'rate_limited',
        ?int $status = 429,
        ?string $requestId = null,
        private readonly ?int $retryAfter = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $errorCode, $status, $requestId, $previous);
    }

    /** Seconds to wait, from the Retry-After header, or null when the response had none. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
