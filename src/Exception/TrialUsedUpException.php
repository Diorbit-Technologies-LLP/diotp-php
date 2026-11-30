<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 402 trial_used_up: the free test messages are used up. Ask to go live from the dashboard. Also a
 * TrialException.
 */
class TrialUsedUpException extends DiOTPException implements TrialException
{
}
