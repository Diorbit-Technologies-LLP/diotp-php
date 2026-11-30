<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Tests;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client that replays queued responses or exceptions and records every request.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface|\Throwable> */
    private array $queue = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    public function push(ResponseInterface|\Throwable ...$items): self
    {
        foreach ($items as $item) {
            $this->queue[] = $item;
        }
        return $this;
    }

    /**
     * @param array<mixed> $body
     * @param array<string, string> $headers
     */
    public function pushJson(int $status, array $body, array $headers = []): self
    {
        return $this->push(new Response(
            $status,
            ['Content-Type' => 'application/json'] + $headers,
            json_encode($body, JSON_THROW_ON_ERROR),
        ));
    }

    /**
     * @param array<string, string> $headers
     */
    public function pushError(int $status, string $code, string $message = 'error', array $headers = []): self
    {
        return $this->pushJson(
            $status,
            ['error' => ['code' => $code, 'message' => $message, 'request_id' => 'req_err_1']],
            $headers,
        );
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('No response queued');
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }

    public function last(): RequestInterface
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('No request sent');
        }
        return $last;
    }

    /**
     * @return array<mixed>
     */
    public function lastJson(): array
    {
        $data = json_decode((string) $this->last()->getBody(), true);
        if (!is_array($data)) {
            throw new \LogicException('Request body is not JSON');
        }
        return $data;
    }
}
