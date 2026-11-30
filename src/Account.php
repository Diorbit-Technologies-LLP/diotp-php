<?php

declare(strict_types=1);

namespace Diorbit\DiOTP;

use Diorbit\DiOTP\Internal\Payload;

/**
 * The response of GET /me: the account and the API key this client uses.
 */
final class Account
{
    public const STATUS_TRIAL = 'trial';
    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_LIVE = 'live';
    public const STATUS_SUSPENDED = 'suspended';

    /**
     * @param string $clientStatus One of trial, pending_review, live or suspended.
     * @param string $keyLastFour  The last four characters of the API key.
     */
    public function __construct(
        public readonly int $clientId,
        public readonly string $clientName,
        public readonly string $clientStatus,
        public readonly int $keyId,
        public readonly string $keyName,
        public readonly string $keyLastFour,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $client = Payload::object($data, 'client');
        $key = Payload::object($data, 'key');
        return new self(
            Payload::int($client, 'id'),
            Payload::string($client, 'name'),
            Payload::string($client, 'status'),
            Payload::int($key, 'id'),
            Payload::string($key, 'name'),
            Payload::string($key, 'last_four'),
        );
    }

    /**
     * True for trial and pending_review: codes go only to the number verified at sign-up.
     *
     * A live account switched to test mode in the dashboard still reports "live" here.
     */
    public function isTestMode(): bool
    {
        return in_array($this->clientStatus, [self::STATUS_TRIAL, self::STATUS_PENDING_REVIEW], true);
    }
}
