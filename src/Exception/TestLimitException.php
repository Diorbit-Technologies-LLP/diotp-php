<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Exception;

/**
 * 429 test_limit: a live account switched to test mode used its daily free test messages. Also a
 * TrialException.
 */
class TestLimitException extends RateLimitException implements TrialException
{
}
