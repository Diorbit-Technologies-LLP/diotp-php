<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Tests;

use Diorbit\DiOTP\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const KEY = 'dio_live_secretkey1234abcd';

    protected FakeHttpClient $http;

    /** @var list<float> */
    protected array $sleeps = [];

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
        $this->sleeps = [];
    }

    protected function client(int $maxRetries = 2): Client
    {
        return new Client(
            apiKey: self::KEY,
            maxRetries: $maxRetries,
            httpClient: $this->http,
            sleeper: function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        );
    }

    protected static function connectError(): ConnectException
    {
        return new ConnectException('Connection refused', new Request('GET', 'https://example.test'));
    }
}
