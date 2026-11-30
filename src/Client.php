<?php

declare(strict_types=1);

namespace Diorbit\DiOTP;

use Diorbit\DiOTP\Exception\ConfigurationException;
use Diorbit\DiOTP\Exception\DiOTPException;
use Diorbit\DiOTP\Exception\NetworkException;
use Diorbit\DiOTP\Exception\WebhookSignatureException;
use Diorbit\DiOTP\Internal\ErrorFactory;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * The DiOTP API client.
 *
 * Keep your API key on the server. It is read from the $apiKey argument or the DIOTP_API_KEY
 * environment variable, and is never included in exceptions, var_dump() or print_r() output.
 *
 * HTTP goes through any PSR-18 client. Without one, a Guzzle client is created with the given
 * timeout. When you pass your own client, configure its timeout on that client.
 */
final class Client
{
    public const VERSION = '1.0.0';
    public const DEFAULT_BASE_URL = 'https://api-diotp.diorbit.com/v1';
    public const DEFAULT_TIMEOUT = 10.0;
    public const DEFAULT_MAX_RETRIES = 2;
    public const ENV_API_KEY = 'DIOTP_API_KEY';

    /** Backoff: full jitter over min(cap, base * factor^attempt) seconds. */
    private const BACKOFF_BASE = 0.5;
    private const BACKOFF_FACTOR = 2.0;
    private const BACKOFF_CAP = 8.0;

    /** Verify is counted by the server on every attempt, so it is retried only on these statuses. */
    private const VERIFY_RETRY_STATUSES = [502, 503, 504];

    private readonly string $apiKey;
    private readonly string $baseUrl;
    private readonly ClientInterface $httpClient;
    private readonly RequestFactoryInterface $requestFactory;
    private readonly StreamFactoryInterface $streamFactory;
    /** @var \Closure(float): void */
    private readonly \Closure $sleeper;

    /**
     * @param string|null $apiKey Your API key. Defaults to the DIOTP_API_KEY environment variable.
     * @param string $baseUrl The API base URL.
     * @param float $timeout Request timeout in seconds for the default Guzzle client.
     * @param int $maxRetries Automatic retries on network errors and 5xx; 0 disables retries.
     * @param ClientInterface|null $httpClient Any PSR-18 client. Defaults to Guzzle.
     * @param RequestFactoryInterface|null $requestFactory Any PSR-17 request factory. Defaults to Guzzle's.
     * @param StreamFactoryInterface|null $streamFactory Any PSR-17 stream factory. Defaults to Guzzle's.
     * @param callable(float): void|null $sleeper Called with the backoff delay in seconds. Defaults to usleep().
     *
     * @throws ConfigurationException When no API key is given or set, or an option is out of range.
     */
    public function __construct(
        #[\SensitiveParameter] ?string $apiKey = null,
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = self::DEFAULT_TIMEOUT,
        private readonly int $maxRetries = self::DEFAULT_MAX_RETRIES,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?callable $sleeper = null,
    ) {
        $apiKey ??= self::envApiKey();
        if ($apiKey === null || trim($apiKey) === '') {
            throw new ConfigurationException(
                'No DiOTP API key: pass $apiKey or set the DIOTP_API_KEY environment variable',
                'missing_api_key',
            );
        }
        if ($maxRetries < 0) {
            throw new ConfigurationException('maxRetries must be 0 or more', 'invalid_config');
        }
        if ($timeout <= 0) {
            throw new ConfigurationException('timeout must be greater than 0', 'invalid_config');
        }
        $this->apiKey = trim($apiKey);
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->httpClient = $httpClient ?? new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => $timeout]);
        $factory = new HttpFactory();
        $this->requestFactory = $requestFactory ?? $factory;
        $this->streamFactory = $streamFactory ?? $factory;
        $this->sleeper = $sleeper !== null
            ? \Closure::fromCallable($sleeper)
            : static function (float $seconds): void {
                usleep((int) round($seconds * 1_000_000));
            };
    }

    /**
     * Builds a client whose API key comes from the DIOTP_API_KEY environment variable.
     *
     * Takes the same named options as the constructor, apart from $apiKey.
     *
     * @throws ConfigurationException When DIOTP_API_KEY is not set.
     */
    public static function fromEnvironment(
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = self::DEFAULT_TIMEOUT,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?callable $sleeper = null,
    ): self {
        $apiKey = self::envApiKey();
        if ($apiKey === null || trim($apiKey) === '') {
            throw new ConfigurationException('The DIOTP_API_KEY environment variable is not set', 'missing_api_key');
        }
        return new self(
            $apiKey,
            $baseUrl,
            $timeout,
            $maxRetries,
            $httpClient,
            $requestFactory,
            $streamFactory,
            $sleeper,
        );
    }

    /**
     * Sends a one-time code. POST /otp/send.
     *
     * An Idempotency-Key (UUID v4) is generated unless you pass one, and the same key is reused on
     * every automatic retry of this call, so a retry never sends or bills twice.
     *
     * @param string $to The mobile number, 6 to 15 digits, without the country code.
     * @param int $countryCode The country calling code; 91 for India.
     * @param string $channel "sms" or "whatsapp".
     * @param string $purpose A label for the code, for example "login".
     * @param string|null $template A template id from the Templates page; null uses the account default.
     * @param string|null $idempotencyKey Your own key, one per user action.
     *
     * @throws DiOTPException
     */
    public function sendOtp(
        string $to,
        int $countryCode = 91,
        string $channel = 'sms',
        string $purpose = 'login',
        ?string $template = null,
        ?string $idempotencyKey = null,
    ): SendResult {
        $body = [
            'to' => $to,
            'country_code' => $countryCode,
            'channel' => $channel,
            'purpose' => $purpose,
        ];
        if ($template !== null) {
            $body['template'] = $template;
        }
        $key = $idempotencyKey ?? self::uuid4();
        $data = $this->request('POST', '/otp/send', $body, ['Idempotency-Key' => $key]);
        return SendResult::fromArray($data, $key);
    }

    /**
     * Sends a NEW code to the same number. A helper over POST /otp/send: there is no resend endpoint.
     *
     * Each call uses a new Idempotency-Key, so it is a real new send. The API allows one code to the
     * same number every 30 seconds: call this sooner and it throws RateLimitException with the code
     * "resend_cooldown". Show a resend timer in your app. Use the request_id of the newest result
     * to verify.
     *
     * @throws DiOTPException
     */
    public function resendOtp(
        string $to,
        int $countryCode = 91,
        string $channel = 'sms',
        string $purpose = 'login',
        ?string $template = null,
    ): SendResult {
        return $this->sendOtp($to, $countryCode, $channel, $purpose, $template, self::uuid4());
    }

    /**
     * Checks a code. POST /otp/verify.
     *
     * Returns only when the code matched. A wrong code throws InvalidCodeException, an expired one
     * ExpiredException, and so on. The server counts every verify attempt (five per request), so
     * verify is retried only on network errors and 502, 503 and 504, never on other statuses.
     *
     * @param string $requestId The request_id from sendOtp().
     * @param string $code The code the user typed, 4 to 10 characters.
     *
     * @throws DiOTPException
     */
    public function verifyOtp(string $requestId, string $code): VerifyResult
    {
        $data = $this->request('POST', '/otp/verify', ['request_id' => $requestId, 'code' => $code]);
        return VerifyResult::fromArray($data);
    }

    /**
     * The account and API key this client uses. GET /me.
     *
     * @throws DiOTPException
     */
    public function me(): Account
    {
        return Account::fromArray($this->request('GET', '/me'));
    }

    /**
     * Usage for one month. GET /usage.
     *
     * @param string|null $period The month as YYYY-MM; null for the current month (UTC).
     *
     * @throws DiOTPException
     */
    public function usage(?string $period = null): Usage
    {
        $path = $period === null ? '/usage' : '/usage?' . http_build_query(['period' => $period]);
        return Usage::fromArray($this->request('GET', $path));
    }

    /**
     * True when the account is in test mode: GET /me reports trial or pending_review.
     *
     * In test mode codes go only to the number verified at sign-up. A live account switched to test
     * mode in the dashboard still reports live, so this returns false for it.
     *
     * @throws DiOTPException
     */
    public function isTestMode(): bool
    {
        return $this->me()->isTestMode();
    }

    /**
     * Verifies a webhook delivery and returns the event. See Webhook::verify().
     *
     * @param array<string, string|array<string>> $headers
     *
     * @throws WebhookSignatureException
     */
    public static function verifyWebhook(
        string $rawBody,
        array $headers,
        #[\SensitiveParameter] string $secret,
        int $toleranceSeconds = Webhook::DEFAULT_TOLERANCE,
    ): WebhookEvent {
        return Webhook::verify($rawBody, $headers, $secret, $toleranceSeconds);
    }

    /**
     * Shows the key masked as dio_...last4 in var_dump() and print_r().
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => $this->maskedApiKey(),
            'baseUrl' => $this->baseUrl,
            'maxRetries' => $this->maxRetries,
        ];
    }

    public function __toString(): string
    {
        return sprintf('Diorbit\DiOTP\Client(apiKey=%s, baseUrl=%s)', $this->maskedApiKey(), $this->baseUrl);
    }

    /** The API key as dio_...last4, safe to log. */
    public function maskedApiKey(): string
    {
        return 'dio_...' . substr($this->apiKey, -4);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    private function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $isVerify = $path === '/otp/verify';
        $attempt = 0;
        while (true) {
            try {
                $response = $this->httpClient->sendRequest($this->buildRequest($method, $path, $body, $headers));
            } catch (ClientExceptionInterface $e) {
                if ($attempt < $this->maxRetries) {
                    $this->backoff($attempt++);
                    continue;
                }
                throw new NetworkException(
                    'Could not reach the DiOTP API: ' . $e->getMessage(),
                    'network_error',
                    null,
                    null,
                    $e,
                );
            }

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return $this->decode($response);
            }
            if ($attempt < $this->maxRetries && $this->isRetryable($status, $isVerify)) {
                $this->backoff($attempt++);
                continue;
            }
            throw ErrorFactory::fromResponse($response);
        }
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     */
    private function buildRequest(
        string $method,
        string $path,
        ?array $body,
        array $headers,
    ): RequestInterface {
        $request = $this->requestFactory->createRequest($method, $this->baseUrl . $path)
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', 'diotp-php/' . self::VERSION);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }
        return $request;
    }

    /**
     * @return array<mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data)) {
            $requestId = $response->getHeaderLine('X-Request-Id');
            throw new DiOTPException(
                'Unexpected API response: the body is not a JSON object',
                'invalid_response',
                $response->getStatusCode(),
                $requestId === '' ? null : $requestId,
            );
        }
        return $data;
    }

    private function isRetryable(int $status, bool $isVerify): bool
    {
        if ($isVerify) {
            return in_array($status, self::VERIFY_RETRY_STATUSES, true);
        }
        return $status >= 500 && $status <= 599;
    }

    private function backoff(int $attempt): void
    {
        $ceiling = min(self::BACKOFF_CAP, self::BACKOFF_BASE * (self::BACKOFF_FACTOR ** $attempt));
        $delay = $ceiling * (random_int(0, 1_000_000) / 1_000_000);
        ($this->sleeper)($delay);
    }

    private static function envApiKey(): ?string
    {
        $value = getenv(self::ENV_API_KEY);
        if (is_string($value) && $value !== '') {
            return $value;
        }
        foreach ([$_ENV, $_SERVER] as $source) {
            if (isset($source[self::ENV_API_KEY]) && is_string($source[self::ENV_API_KEY])) {
                return $source[self::ENV_API_KEY];
            }
        }
        return null;
    }

    /** A random UUID v4 from random_bytes(). */
    public static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
