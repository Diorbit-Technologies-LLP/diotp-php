<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 5xx, for example 503 sending_unavailable. Retried automatically before it is thrown.
 */
class ServerException extends DiOTPException
{
}
