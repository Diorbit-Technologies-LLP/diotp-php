<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Tests;

use Diorbit\DiOTP\Client;
use Diorbit\DiOTP\Exception\InvalidCodeException;
use Diorbit\DiOTP\Exception\NetworkException;
use Diorbit\DiOTP\Exception\ServerException;
use Diorbit\DiOTP\Exception\ValidationException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientExceptionInterface;

final class RetryTest extends TestCase
{
    private const SENT = ['request_id' => 'req_1', 'channel' => 'sms', 'expires_at' => 'x'];
    private const VERIFIED = ['request_id' => 'req_1', 'verified' => true, 'verified_at' => 'y'];

    public function testNetworkErrorIsRetriedThenSucceeds(): void
    {
        $this->http->push(self::connectError())->pushJson(200, self::SENT);

        $result = $this->client()->sendOtp('9876543210');

        self::assertSame('req_1', $result->requestId);
        self::assertCount(2, $this->http->requests);
        self::assertCount(1, $this->sleeps);
    }

    public function testServerErrorIsRetriedThenSucceeds(): void
    {
        $this->http->pushError(500, 'internal')->pushError(503, 'sending_unavailable')->pushJson(200, self::SENT);

        $this->client()->sendOtp('9876543210');

        self::assertCount(3, $this->http->requests);
        self::assertCount(2, $this->sleeps);
    }

    public function testTheSameIdempotencyKeyIsReusedOnEveryRetry(): void
    {
        $this->http->push(self::connectError())->pushError(503, 'sending_unavailable')->pushJson(200, self::SENT);

        $result = $this->client()->sendOtp('9876543210');

        $keys = array_map(fn ($r) => $r->getHeaderLine('Idempotency-Key'), $this->http->requests);
        self::assertCount(3, $keys);
        self::assertCount(1, array_unique($keys));
        self::assertSame($keys[0], $result->idempotencyKey);
        foreach ($this->http->requests as $request) {
            self::assertSame(
                ['to' => '9876543210', 'country_code' => 91, 'channel' => 'sms', 'purpose' => 'login'],
                json_decode((string) $request->getBody(), true),
            );
        }
    }

    public function testRetriesAreExhaustedThenTheLastErrorIsThrown(): void
    {
        $this->http
            ->pushError(503, 'sending_unavailable')
            ->pushError(503, 'sending_unavailable')
            ->pushError(503, 'sending_unavailable', 'last one');

        try {
            $this->client()->sendOtp('9876543210');
            self::fail('Expected an exception');
        } catch (ServerException $e) {
            self::assertSame('last one', $e->getMessage());
        }
        self::assertCount(3, $this->http->requests, 'one try plus maxRetries=2');
    }

    public function testNetworkErrorsExhaustedThrowNetworkException(): void
    {
        $this->http->push(self::connectError(), self::connectError(), self::connectError());

        try {
            $this->client()->me();
            self::fail('Expected an exception');
        } catch (NetworkException $e) {
            self::assertSame('network_error', $e->getErrorCode());
            self::assertNull($e->getStatus());
            self::assertInstanceOf(ClientExceptionInterface::class, $e->getPrevious());
            self::assertStringContainsString('Connection refused', $e->getMessage());
        }
        self::assertCount(3, $this->http->requests);
    }

    public function testAnyPsr18ClientExceptionCountsAsANetworkError(): void
    {
        $reset = new RequestException('Connection reset by peer', new Request('GET', 'https://example.test'));
        $this->http->push($reset);

        $this->expectException(NetworkException::class);
        $this->client(maxRetries: 0)->me();
    }

    public function testZeroMaxRetriesDisablesRetries(): void
    {
        $this->http->pushError(503, 'sending_unavailable');

        $this->expectException(ServerException::class);
        try {
            $this->client(maxRetries: 0)->sendOtp('9876543210');
        } finally {
            self::assertCount(1, $this->http->requests);
            self::assertSame([], $this->sleeps);
        }
    }

    public function testMaxRetriesIsConfigurable(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->http->pushError(500, 'internal');
        }
        $this->http->pushJson(200, self::SENT);

        $this->client(maxRetries: 5)->sendOtp('9876543210');

        self::assertCount(6, $this->http->requests);
    }

    /**
     * @return array<array{int, string}>
     */
    public static function clientErrors(): array
    {
        return [
            '400' => [400, 'invalid_code'],
            '401' => [401, 'unauthorized'],
            '402' => [402, 'insufficient_balance'],
            '403' => [403, 'trial_restricted'],
            '404' => [404, 'not_found'],
            '409' => [409, 'idempotency_key_reused'],
            '410' => [410, 'expired'],
            '422' => [422, 'invalid_request'],
            '429' => [429, 'rate_limited'],
        ];
    }

    #[DataProvider('clientErrors')]
    public function testClientErrorsAreNeverRetried(int $status, string $code): void
    {
        $this->http->pushError($status, $code);

        try {
            $this->client()->sendOtp('9876543210');
            self::fail('Expected an exception');
        } catch (\Diorbit\DiOTP\Exception\DiOTPException $e) {
            self::assertSame($code, $e->getErrorCode());
        }
        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * @return array<array{int}>
     */
    public static function verifyRetryable(): array
    {
        return ['502' => [502], '503' => [503], '504' => [504]];
    }

    #[DataProvider('verifyRetryable')]
    public function testVerifyIsRetriedOn502To504(int $status): void
    {
        $this->http->pushError($status, 'upstream')->pushJson(200, self::VERIFIED);

        $this->client()->verifyOtp('req_1', '123456');

        self::assertCount(2, $this->http->requests);
    }

    public function testVerifyIsNotRetriedOn500(): void
    {
        $this->http->pushError(500, 'internal');

        $this->expectException(ServerException::class);
        try {
            $this->client()->verifyOtp('req_1', '123456');
        } finally {
            self::assertCount(1, $this->http->requests);
        }
    }

    public function testVerifyIsRetriedOnNetworkErrors(): void
    {
        $this->http->push(self::connectError())->pushJson(200, self::VERIFIED);

        self::assertTrue($this->client()->verifyOtp('req_1', '123456')->verified);
        self::assertCount(2, $this->http->requests);
    }

    public function testVerifyIsNotRetriedOnAWrongCode(): void
    {
        $this->http->pushError(400, 'invalid_code');

        $this->expectException(InvalidCodeException::class);
        try {
            $this->client()->verifyOtp('req_1', '000000');
        } finally {
            self::assertCount(1, $this->http->requests);
        }
    }

    public function testValidationIsNotRetried(): void
    {
        $this->http->pushError(422, 'invalid_request');

        $this->expectException(ValidationException::class);
        $this->client()->usage('bad');
    }

    public function testBackoffUsesFullJitterUnderTheExponentialCeiling(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->http->pushError(503, 'sending_unavailable');
        }
        $this->http->pushJson(200, self::SENT);

        $this->client(maxRetries: 6)->sendOtp('9876543210');

        self::assertCount(6, $this->sleeps);
        $ceilings = [0.5, 1.0, 2.0, 4.0, 8.0, 8.0];
        foreach ($this->sleeps as $i => $delay) {
            self::assertGreaterThanOrEqual(0.0, $delay);
            self::assertLessThanOrEqual($ceilings[$i], $delay);
        }
    }

    public function testDefaultSleeperActuallyWaits(): void
    {
        // Real usleep(): the jittered delay for the first retry is at most 0.5 seconds.
        $this->http->pushError(503, 'sending_unavailable')->pushJson(200, self::SENT);
        $client = new Client(apiKey: self::KEY, maxRetries: 1, httpClient: $this->http);

        $client->sendOtp('9876543210');

        self::assertCount(2, $this->http->requests);
    }
}
