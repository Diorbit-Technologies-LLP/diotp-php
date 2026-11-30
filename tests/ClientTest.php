<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Tests;

use Diorbit\DiOTP\Account;
use Diorbit\DiOTP\Client;
use Diorbit\DiOTP\Exception\ConfigurationException;
use Diorbit\DiOTP\Exception\DiOTPException;
use Diorbit\DiOTP\Usage;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;

final class ClientTest extends TestCase
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    protected function tearDown(): void
    {
        putenv('DIOTP_API_KEY');
        unset($_ENV['DIOTP_API_KEY'], $_SERVER['DIOTP_API_KEY']);
    }

    public function testSendOtpPostsTheBodyAndHeaders(): void
    {
        $this->http->pushJson(200, [
            'request_id' => 'req_123',
            'channel' => 'sms',
            'expires_at' => '2026-11-30T10:05:00+00:00',
        ]);

        $result = $this->client()->sendOtp(to: '9876543210');

        $request = $this->http->last();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api-diotp.diorbit.com/v1/otp/send', (string) $request->getUri());
        self::assertSame('Bearer ' . self::KEY, $request->getHeaderLine('Authorization'));
        self::assertSame('diotp-php/1.0.0', $request->getHeaderLine('User-Agent'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertMatchesRegularExpression(self::UUID_V4, $request->getHeaderLine('Idempotency-Key'));
        self::assertSame(
            ['to' => '9876543210', 'country_code' => 91, 'channel' => 'sms', 'purpose' => 'login'],
            $this->http->lastJson(),
        );

        self::assertSame('req_123', $result->requestId);
        self::assertSame('sms', $result->channel);
        self::assertSame('2026-11-30T10:05:00+00:00', $result->expiresAt);
        self::assertSame($request->getHeaderLine('Idempotency-Key'), $result->idempotencyKey);
    }

    public function testSendOtpPassesEveryOptionAndACallerKey(): void
    {
        $this->http->pushJson(200, ['request_id' => 'r', 'channel' => 'whatsapp', 'expires_at' => 'x']);

        $this->client()->sendOtp(
            to: '15551234567',
            countryCode: 1,
            channel: 'whatsapp',
            purpose: 'signup',
            template: '1107161234567890123',
            idempotencyKey: 'my-key-1',
        );

        self::assertSame('my-key-1', $this->http->last()->getHeaderLine('Idempotency-Key'));
        self::assertSame([
            'to' => '15551234567',
            'country_code' => 1,
            'channel' => 'whatsapp',
            'purpose' => 'signup',
            'template' => '1107161234567890123',
        ], $this->http->lastJson());
    }

    public function testEachSendGetsANewIdempotencyKey(): void
    {
        $ok = ['request_id' => 'r', 'channel' => 'sms', 'expires_at' => 'x'];
        $this->http->pushJson(200, $ok)->pushJson(200, $ok);
        $client = $this->client();

        $client->sendOtp('9876543210');
        $client->sendOtp('9876543210');

        self::assertNotSame(
            $this->http->requests[0]->getHeaderLine('Idempotency-Key'),
            $this->http->requests[1]->getHeaderLine('Idempotency-Key'),
        );
    }

    public function testResendOtpSendsWithANewKey(): void
    {
        $this->http->pushJson(200, ['request_id' => 'r2', 'channel' => 'sms', 'expires_at' => 'x']);

        $result = $this->client()->resendOtp('9876543210', purpose: 'login');

        self::assertSame('https://api-diotp.diorbit.com/v1/otp/send', (string) $this->http->last()->getUri());
        self::assertMatchesRegularExpression(self::UUID_V4, $this->http->last()->getHeaderLine('Idempotency-Key'));
        self::assertSame('r2', $result->requestId);
    }

    public function testVerifyOtp(): void
    {
        $this->http->pushJson(200, [
            'request_id' => 'req_123',
            'verified' => true,
            'verified_at' => '2026-11-30T10:01:00+00:00',
        ]);

        $result = $this->client()->verifyOtp(requestId: 'req_123', code: '482913');

        self::assertSame('https://api-diotp.diorbit.com/v1/otp/verify', (string) $this->http->last()->getUri());
        self::assertSame(['request_id' => 'req_123', 'code' => '482913'], $this->http->lastJson());
        self::assertFalse($this->http->last()->hasHeader('Idempotency-Key'));
        self::assertSame('req_123', $result->requestId);
        self::assertTrue($result->verified);
        self::assertSame('2026-11-30T10:01:00+00:00', $result->verifiedAt);
    }

    public function testMe(): void
    {
        $this->http->pushJson(200, [
            'client' => ['id' => 7, 'name' => 'Acme', 'status' => 'live'],
            'key' => ['id' => 3, 'name' => 'Production', 'last_four' => 'abcd'],
        ]);

        $account = $this->client()->me();

        self::assertSame('GET', $this->http->last()->getMethod());
        self::assertSame('https://api-diotp.diorbit.com/v1/me', (string) $this->http->last()->getUri());
        self::assertSame('', (string) $this->http->last()->getBody());
        self::assertEquals(new Account(7, 'Acme', 'live', 3, 'Production', 'abcd'), $account);
        self::assertFalse($account->isTestMode());
    }

    public function testUsageForAPeriodKeepsAmountAsAString(): void
    {
        $this->http->pushJson(200, [
            'period' => '2026-11',
            'attempts' => 120,
            'accepted' => 118,
            'billable_units' => 118,
            'amount' => '29.50',
        ]);

        $usage = $this->client()->usage('2026-11');

        self::assertSame(
            'https://api-diotp.diorbit.com/v1/usage?period=2026-11',
            (string) $this->http->last()->getUri(),
        );
        self::assertEquals(new Usage('2026-11', 120, 118, 118, '29.50'), $usage);
    }

    public function testUsageWithoutAPeriod(): void
    {
        $this->http->pushJson(200, [
            'period' => '2026-11',
            'attempts' => 0,
            'accepted' => 0,
            'billable_units' => 0,
            'amount' => '0',
        ]);

        $this->client()->usage();

        self::assertSame('https://api-diotp.diorbit.com/v1/usage', (string) $this->http->last()->getUri());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function statuses(): array
    {
        return [
            'trial' => ['trial', true],
            'pending_review' => ['pending_review', true],
            'live' => ['live', false],
            'suspended' => ['suspended', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statuses')]
    public function testIsTestMode(string $status, bool $expected): void
    {
        $this->http->pushJson(200, [
            'client' => ['id' => 1, 'name' => 'Acme', 'status' => $status],
            'key' => ['id' => 1, 'name' => 'k', 'last_four' => 'abcd'],
        ]);

        self::assertSame($expected, $this->client()->isTestMode());
    }

    public function testCustomBaseUrlAndFactories(): void
    {
        $this->http->pushJson(200, [
            'client' => ['id' => 1, 'name' => 'Acme', 'status' => 'trial'],
            'key' => ['id' => 1, 'name' => 'k', 'last_four' => 'abcd'],
        ]);
        $factory = new HttpFactory();
        $client = new Client(
            self::KEY,
            baseUrl: 'http://localhost:8000/v1/',
            httpClient: $this->http,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        $client->me();

        self::assertSame('http://localhost:8000/v1/me', (string) $this->http->last()->getUri());
    }

    public function testMissingApiKeyThrowsConfigurationException(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('DIOTP_API_KEY');
        new Client();
    }

    public function testBlankApiKeyThrowsConfigurationException(): void
    {
        $this->expectException(ConfigurationException::class);
        new Client('   ');
    }

    public function testApiKeyFromEnvironmentVariable(): void
    {
        putenv('DIOTP_API_KEY=dio_env_key_9999');
        $this->http->pushJson(200, [
            'client' => ['id' => 1, 'name' => 'Acme', 'status' => 'trial'],
            'key' => ['id' => 1, 'name' => 'k', 'last_four' => '9999'],
        ]);

        (new Client(httpClient: $this->http))->me();

        self::assertSame('Bearer dio_env_key_9999', $this->http->last()->getHeaderLine('Authorization'));
    }

    public function testApiKeyFromEnvSuperglobal(): void
    {
        $_ENV['DIOTP_API_KEY'] = 'dio_superglobal_5555';

        $client = new Client(httpClient: $this->http);

        self::assertSame('dio_...5555', $client->maskedApiKey());
    }

    public function testFromEnvironment(): void
    {
        putenv('DIOTP_API_KEY=dio_env_key_7777');
        $this->http->pushJson(200, ['request_id' => 'r', 'channel' => 'sms', 'expires_at' => 'x']);

        Client::fromEnvironment(httpClient: $this->http, maxRetries: 0)->sendOtp('9876543210');

        self::assertSame('Bearer dio_env_key_7777', $this->http->last()->getHeaderLine('Authorization'));
    }

    public function testFromEnvironmentWithoutTheVariable(): void
    {
        $this->expectException(ConfigurationException::class);
        Client::fromEnvironment();
    }

    public function testNegativeMaxRetriesIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new Client(self::KEY, maxRetries: -1);
    }

    public function testNonPositiveTimeoutIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new Client(self::KEY, timeout: 0);
    }

    public function testDefaultClientBuildsWithoutAnInjectedHttpClient(): void
    {
        $client = new Client(self::KEY, timeout: 2.5);

        self::assertSame('dio_...abcd', $client->maskedApiKey());
    }

    public function testKeyIsMaskedInDebugOutputAndString(): void
    {
        $client = $this->client();

        $dump = print_r($client, true);
        ob_start();
        var_dump($client);
        $dump .= (string) ob_get_clean();
        $dump .= (string) $client;

        self::assertStringNotContainsString(self::KEY, $dump);
        self::assertStringNotContainsString('secretkey', $dump);
        self::assertStringContainsString('dio_...abcd', $dump);
        self::assertSame(
            ['apiKey' => 'dio_...abcd', 'baseUrl' => Client::DEFAULT_BASE_URL, 'maxRetries' => 2],
            $client->__debugInfo(),
        );
    }

    public function testKeyIsNeverInErrorMessages(): void
    {
        $this->http->pushError(401, 'unauthorized', 'invalid api key');

        try {
            $this->client()->me();
            self::fail('Expected an exception');
        } catch (DiOTPException $e) {
            self::assertStringNotContainsString(self::KEY, $e->getMessage());
            self::assertStringNotContainsString(self::KEY, (string) $e);
        }
    }

    public function testNonJsonSuccessBodyThrows(): void
    {
        $this->http->push(new Response(200, ['X-Request-Id' => 'rid_9'], 'not json'));

        try {
            $this->client()->me();
            self::fail('Expected an exception');
        } catch (DiOTPException $e) {
            self::assertSame('invalid_response', $e->getErrorCode());
            self::assertSame('rid_9', $e->getRequestId());
        }
    }

    public function testMalformedSuccessBodyThrows(): void
    {
        $this->http->pushJson(200, ['client' => 'nope']);

        $this->expectException(DiOTPException::class);
        $this->expectExceptionMessage('"client" should be an object');
        $this->client()->me();
    }

    public function testUuid4Format(): void
    {
        $seen = [];
        for ($i = 0; $i < 50; $i++) {
            $uuid = Client::uuid4();
            self::assertMatchesRegularExpression(self::UUID_V4, $uuid);
            $seen[$uuid] = true;
        }
        self::assertCount(50, $seen);
    }
}
