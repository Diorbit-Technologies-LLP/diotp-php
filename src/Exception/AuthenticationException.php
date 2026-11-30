<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 401 unauthorized: the Authorization header is missing, or the key is wrong or revoked.
 */
class AuthenticationException extends DiOTPException
{
}
