<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 422 invalid_request or template_not_available: fix the request; retrying it unchanged
 * will not help. Unknown 400 codes map here too.
 */
class ValidationException extends DiOTPException
{
}
