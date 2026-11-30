<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * A webhook failed verification: missing headers, a bad signature, a timestamp outside the
 * tolerance or a body that is not a JSON event.
 */
class WebhookSignatureException extends DiOTPException
{
}
