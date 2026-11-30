<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * Base class for every error the SDK throws.
 *
 * getErrorCode() is the API's error.code (for example "resend_cooldown"), getStatus() the HTTP status
 * (null when there was no response) and getRequestId() the request_id to quote to support. The
 * inherited getCode() returns the HTTP status as an integer, or 0.
 */
class DiOTPException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $errorCode = 'error',
        private readonly ?int $status = null,
        private readonly ?string $requestId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }

    /** The API's error.code, for example "invalid_code". Branch on this, not on the message. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** The HTTP status, or null when no response was received. */
    public function getStatus(): ?int
    {
        return $this->status;
    }

    /** The error envelope's request_id, falling back to the X-Request-Id response header. */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }
}
