<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 410 expired: more than five minutes passed since the code was sent. Send a new code.
 */
class ExpiredException extends DiOTPException
{
}
