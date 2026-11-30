<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * Marker interface for the errors only test mode (sandbox) produces:
 * TrialRestrictedException (403 trial_restricted), TrialUsedUpException (402 trial_used_up)
 * and TestLimitException (429 test_limit).
 *
 * Each of those classes also extends its status class (PermissionException, DiOTPException and
 * RateLimitException), so `catch (TrialException $e)` and `catch (RateLimitException $e)` both work.
 */
interface TrialException extends \Throwable
{
}
