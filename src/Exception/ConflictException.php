<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 409: already_verified, not_pending, idempotency_key_reused or channel_not_enabled.
 */
class ConflictException extends DiOTPException
{
}
