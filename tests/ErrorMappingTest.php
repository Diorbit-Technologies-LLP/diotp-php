<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Tests;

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
use Diorbit\DiOTP\Exception\TrialException;
use Diorbit\DiOTP\Exception\TrialRestrictedException;
use Diorbit\DiOTP\Exception\TrialUsedUpException;
use Diorbit\DiOTP\Exception\ValidationException;
use Diorbit\DiOTP\Internal\ErrorFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

final class ErrorMappingTest extends TestCase
{
    /**
     * Every status and code from the API error reference.
     *
     * @return array<string, array{int, string, class-string<DiOTPException>}>
     */
    public static function documentedErrors(): array
    {
        return [
            'invalid_code' => [400, 'invalid_code', InvalidCodeException::class],
            'unauthorized' => [401, 'unauthorized', AuthenticationException::class],
            'trial_used_up' => [402, 'trial_used_up', TrialUsedUpException::class],
            'insufficient_balance' => [402, 'insufficient_balance', InsufficientBalanceException::class],
            'trial_restricted' => [403, 'trial_restricted', TrialRestrictedException::class],
            'account_suspended' => [403, 'account_suspended', PermissionException::class],
            'not_found' => [404, 'not_found', NotFoundException::class],
            'already_verified' => [409, 'already_verified', ConflictException::class],
            'not_pending' => [409, 'not_pending', ConflictException::class],
            'idempotency_key_reused' => [409, 'idempotency_key_reused', ConflictException::class],
            'channel_not_enabled' => [409, 'channel_not_enabled', ConflictException::class],
            'expired' => [410, 'expired', ExpiredException::class],
            'invalid_request' => [422, 'invalid_request', ValidationException::class],
            'template_not_available' => [422, 'template_not_available', ValidationException::class],
            'resend_cooldown' => [429, 'resend_cooldown', RateLimitException::class],
            'phone_hourly_limit' => [429, 'phone_hourly_limit', RateLimitException::class],
            'phone_daily_limit' => [429, 'phone_daily_limit', RateLimitException::class],
            'api_key_minute_limit' => [429, 'api_key_minute_limit', RateLimitException::class],
            'rate_limited' => [429, 'rate_limited', RateLimitException::class],
            'too_many_attempts' => [429, 'too_many_attempts', RateLimitException::class],
            'test_limit' => [429, 'test_limit', TestLimitException::class],
            'sending_unavailable' => [503, 'sending_unavailable', ServerException::class],
        ];
    }

    /**
     * @param class-string<DiOTPException> $class
     */
    #[DataProvider('documentedErrors')]
    public function testDocumentedErrorsMapToTheirClass(int $status, string $code, string $class): void
    {
        $this->http->pushError($status, $code, 'a sentence for people');

        try {
            $this->client(maxRetries: 0)->me();
            self::fail('Expected an exception');
        } catch (DiOTPException $e) {
            self::assertSame($class, $e::class);
            self::assertSame($code, $e->getErrorCode());
            self::assertSame($status, $e->getStatus());
            self::assertSame($status, $e->getCode());
            self::assertSame('a sentence for people', $e->getMessage());
            self::assertSame('req_err_1', $e->getRequestId());
        }
    }

    /**
     * @return array<array{int, string, class-string<DiOTPException>}>
     */
    public static function unknownErrors(): array
    {
        return [
            '400' => [400, 'bad_request', ValidationException::class],
            '401' => [401, 'key_revoked', AuthenticationException::class],
            '402' => [402, 'payment_needed', InsufficientBalanceException::class],
            '403' => [403, 'forbidden_thing', PermissionException::class],
            '404' => [404, 'gone_missing', NotFoundException::class],
            '409' => [409, 'conflict', ConflictException::class],
            '410' => [410, 'gone', ExpiredException::class],
            '422' => [422, 'new_validation', ValidationException::class],
            '429' => [429, 'new_limit', RateLimitException::class],
            '500' => [500, 'internal', ServerException::class],
            '418' => [418, 'teapot', DiOTPException::class],
        ];
    }

    /**
     * @param class-string<DiOTPException> $class
     */
    #[DataProvider('unknownErrors')]
    public function testUnknownCodesMapByStatusAndKeepTheRawCode(int $status, string $code, string $class): void
    {
        $this->http->pushError($status, $code);

        try {
            $this->client(maxRetries: 0)->me();
            self::fail('Expected an exception');
        } catch (DiOTPException $e) {
            self::assertSame($class, $e::class);
            self::assertSame($code, $e->getErrorCode());
        }
    }

    public function testTestModeErrorsShareTheTrialInterface(): void
    {
        foreach ([[402, 'trial_used_up'], [403, 'trial_restricted'], [429, 'test_limit']] as [$status, $code]) {
            $this->http->pushError($status, $code);
            try {
                $this->client(maxRetries: 0)->sendOtp('9876543210');
                self::fail('Expected an exception');
            } catch (TrialException $e) {
                self::assertInstanceOf(DiOTPException::class, $e);
            }
        }
        self::assertContains(PermissionException::class, class_parents(TrialRestrictedException::class));
        self::assertContains(RateLimitException::class, class_parents(TestLimitException::class));
        self::assertContains(ValidationException::class, class_parents(InvalidCodeException::class));
    }

    public function testRequestIdFallsBackToTheHeader(): void
    {
        $this->http->pushJson(404, ['error' => ['code' => 'not_found', 'message' => 'unknown request_id']], [
            'X-Request-Id' => 'hdr_rid_1',
        ]);

        try {
            $this->client()->verifyOtp('nope', '1234');
            self::fail('Expected an exception');
        } catch (NotFoundException $e) {
            self::assertSame('hdr_rid_1', $e->getRequestId());
        }
    }

    public function testNonJsonErrorBody(): void
    {
        $this->http->push(new Response(502, ['X-Request-Id' => 'edge_1'], '<html>Bad gateway</html>'));

        try {
            $this->client(maxRetries: 0)->me();
            self::fail('Expected an exception');
        } catch (ServerException $e) {
            self::assertSame('http_error', $e->getErrorCode());
            self::assertSame(502, $e->getStatus());
            self::assertSame('DiOTP API returned HTTP 502', $e->getMessage());
            self::assertSame('edge_1', $e->getRequestId());
        }
    }

    public function testRetryAfterIsNullWhenTheHeaderIsAbsent(): void
    {
        $this->http->pushError(429, 'resend_cooldown');

        try {
            $this->client()->sendOtp('9876543210');
            self::fail('Expected an exception');
        } catch (RateLimitException $e) {
            self::assertNull($e->getRetryAfter());
        }
        self::assertCount(1, $this->http->requests, '429 is never retried');
    }

    public function testRetryAfterSecondsFromTheHeader(): void
    {
        $this->http->pushError(429, 'rate_limited', 'slow down', ['Retry-After' => '17']);

        try {
            $this->client()->sendOtp('9876543210');
            self::fail('Expected an exception');
        } catch (RateLimitException $e) {
            self::assertSame(17, $e->getRetryAfter());
        }
    }

    public function testRetryAfterParsing(): void
    {
        $now = 1_800_000_000;
        $date = gmdate('D, d M Y H:i:s', $now + 42) . ' GMT';

        self::assertSame(42, ErrorFactory::retryAfter($date, $now));
        self::assertSame(0, ErrorFactory::retryAfter(gmdate('D, d M Y H:i:s', $now - 5) . ' GMT', $now));
        self::assertSame(5, ErrorFactory::retryAfter(' 5 ', $now));
        self::assertNull(ErrorFactory::retryAfter(null, $now));
        self::assertNull(ErrorFactory::retryAfter('', $now));
        self::assertNull(ErrorFactory::retryAfter('soon', $now));
    }

    public function testRetryAfterHttpDateThroughTheFactory(): void
    {
        $now = 1_800_000_000;
        $response = new Response(429, ['Retry-After' => gmdate('D, d M Y H:i:s', $now + 30) . ' GMT'], json_encode(
            ['error' => ['code' => 'test_limit', 'message' => 'm', 'request_id' => 'r']],
            JSON_THROW_ON_ERROR,
        ));

        $e = ErrorFactory::fromResponse($response, $now);

        self::assertInstanceOf(TestLimitException::class, $e);
        self::assertSame(30, $e->getRetryAfter());
    }
}
