<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * Thrown at construction when the client is misconfigured, for example when no API key
 * is given and DIOTP_API_KEY is not set.
 */
class ConfigurationException extends DiOTPException
{
}
