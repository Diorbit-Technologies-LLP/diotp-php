<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 403: the account may not do this, for example account_suspended. See TrialRestrictedException for
 * 403 trial_restricted.
 */
class PermissionException extends DiOTPException
{
}
