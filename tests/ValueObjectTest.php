<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Tests;

use Diorbit\DiOTP\Account;
use Diorbit\DiOTP\Exception\DiOTPException;
use Diorbit\DiOTP\SendResult;
use Diorbit\DiOTP\Usage;
use Diorbit\DiOTP\VerifyResult;
use PHPUnit\Framework\Attributes\DataProvider;

final class ValueObjectTest extends TestCase
{
    /**
     * @return array<string, array{callable(): object, string}>
     */
    public static function malformed(): array
    {
        return [
            'send without request_id' => [
                fn () => SendResult::fromArray(['channel' => 'sms', 'expires_at' => 'x'], 'k'),
                '"request_id" should be a string',
            ],
            'verified not a boolean' => [
                fn () => VerifyResult::fromArray(['request_id' => 'r', 'verified' => 'yes', 'verified_at' => 'y']),
                '"verified" should be a boolean',
            ],
            'client id not an integer' => [
                fn () => Account::fromArray([
                    'client' => ['id' => '7', 'name' => 'Acme', 'status' => 'live'],
                    'key' => ['id' => 1, 'name' => 'k', 'last_four' => 'abcd'],
                ]),
                '"id" should be an integer',
            ],
            'amount as a float' => [
                fn () => Usage::fromArray([
                    'period' => '2026-11',
                    'attempts' => 1,
                    'accepted' => 1,
                    'billable_units' => 1,
                    'amount' => 0.25,
                ]),
                '"amount" should be a string',
            ],
        ];
    }

    #[DataProvider('malformed')]
    public function testMalformedResponsesThrowInvalidResponse(callable $build, string $message): void
    {
        try {
            $build();
            self::fail('Expected an exception');
        } catch (DiOTPException $e) {
            self::assertSame('invalid_response', $e->getErrorCode());
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    public function testAccountTestModeStatuses(): void
    {
        self::assertTrue((new Account(1, 'a', Account::STATUS_TRIAL, 1, 'k', 'abcd'))->isTestMode());
        self::assertTrue((new Account(1, 'a', Account::STATUS_PENDING_REVIEW, 1, 'k', 'abcd'))->isTestMode());
        self::assertFalse((new Account(1, 'a', Account::STATUS_LIVE, 1, 'k', 'abcd'))->isTestMode());
        self::assertFalse((new Account(1, 'a', Account::STATUS_SUSPENDED, 1, 'k', 'abcd'))->isTestMode());
    }
}
