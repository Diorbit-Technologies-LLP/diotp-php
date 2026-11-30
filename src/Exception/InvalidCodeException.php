<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 400 invalid_code: the code does not match. Each wrong try uses one of the five attempts on the request.
 */
class InvalidCodeException extends ValidationException
{
}
