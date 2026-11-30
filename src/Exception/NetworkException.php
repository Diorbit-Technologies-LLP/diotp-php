<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * No response was received: timeout, DNS failure, refused or reset connection.
 *
 * Any PSR-18 ClientExceptionInterface (including NetworkExceptionInterface) is wrapped as the
 * previous exception. Retried automatically before it is thrown.
 */
class NetworkException extends DiOTPException
{
}
