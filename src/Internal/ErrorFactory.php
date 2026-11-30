<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Internal;

use Diorbit\DiOTP\Exception\AuthenticationException;
use Diorbit\DiOTP\Exception\ConflictException;
use Diorbit\DiOTP\Exception\DiOTPException;
use Diorbit\DiOTP\Exception\ExpiredException;
use Diorbit\DiOTP\Exception\InsufficientBalanceException;
use Diorbit\DiOTP\Exception\InvalidCodeException;
use Diorbit\DiOTP\Exception\NotFoundException;
use Diorbit\DiOTP\Exception\PermissionException;
use Diorbit\DiOTP\Exception\RateLimitException;
use Diorbit\DiOTP\Exception\ServerException;
use Diorbit\DiOTP\Exception\TestLimitException;
use Diorbit\DiOTP\Exception\TrialRestrictedException;
use Diorbit\DiOTP\Exception\TrialUsedUpException;
use Diorbit\DiOTP\Exception\ValidationException;
use Psr\Http\Message\ResponseInterface;

/**
 * Turns an error response into the matching exception. Not part of the public API.
 *
 * Known codes map to their own class. Unknown codes map by HTTP status to the closest class and
 * keep the raw code.
 *
 * @internal
 */
final class ErrorFactory
{
    /** @var array<string, class-string<DiOTPException>> */
    private const BY_CODE = [
        'trial_used_up' => TrialUsedUpException::class,
        'trial_restricted' => TrialRestrictedException::class,
        'test_limit' => TestLimitException::class,
        'insufficient_balance' => InsufficientBalanceException::class,
        'invalid_code' => InvalidCodeException::class,
    ];

    /** @var array<int, class-string<DiOTPException>> */
    private const BY_STATUS = [
        400 => ValidationException::class,
        401 => AuthenticationException::class,
        402 => InsufficientBalanceException::class,
        403 => PermissionException::class,
        404 => NotFoundException::class,
        409 => ConflictException::class,
        410 => ExpiredException::class,
        422 => ValidationException::class,
        429 => RateLimitException::class,
    ];

    public static function fromResponse(ResponseInterface $response, ?int $now = null): DiOTPException
    {
        $status = $response->getStatusCode();
        $code = 'http_error';
        $message = sprintf('DiOTP API returned HTTP %d', $status);
        $requestId = null;

        $decoded = json_decode((string) $response->getBody(), true);
        if (is_array($decoded) && is_array($decoded['error'] ?? null)) {
            $error = $decoded['error'];
            if (is_string($error['code'] ?? null) && $error['code'] !== '') {
                $code = $error['code'];
            }
            if (is_string($error['message'] ?? null) && $error['message'] !== '') {
                $message = $error['message'];
            }
            if (is_string($error['request_id'] ?? null) && $error['request_id'] !== '') {
                $requestId = $error['request_id'];
            }
        }
        $requestId ??= self::header($response, 'X-Request-Id');

        $class = self::BY_CODE[$code] ?? self::BY_STATUS[$status] ?? null;
        if ($class === null) {
            $class = $status >= 500 ? ServerException::class : DiOTPException::class;
        }

        if (is_a($class, RateLimitException::class, true)) {
            $retryAfter = self::retryAfter(self::header($response, 'Retry-After'), $now ?? time());
            return new $class($message, $code, $status, $requestId, $retryAfter);
        }
        return new $class($message, $code, $status, $requestId);
    }

    /**
     * Retry-After as delay-seconds or an HTTP-date, in whole seconds; null when absent or unreadable.
     */
    public static function retryAfter(?string $value, int $now): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        if (ctype_digit($value)) {
            return (int) $value;
        }
        $date = \DateTimeImmutable::createFromFormat(\DateTimeInterface::RFC7231, $value);
        if ($date === false) {
            return null;
        }
        return max(0, $date->getTimestamp() - $now);
    }

    private static function header(ResponseInterface $response, string $name): ?string
    {
        $value = $response->getHeaderLine($name);
        return $value === '' ? null : $value;
    }
}
