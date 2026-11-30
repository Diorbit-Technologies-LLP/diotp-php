<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 403 trial_restricted: in test mode codes go only to the number verified at sign-up. Also a TrialException.
 */
class TrialRestrictedException extends PermissionException implements TrialException
{
}
