<?php

declare(strict_types=1);

namespace Diorbit\DiOTP;

use Diorbit\DiOTP\Internal\Payload;

/**
 * The response of GET /usage for one month.
 */
final class Usage
{
    /**
     * @param string $period The month, as YYYY-MM.
     * @param string $amount The amount for the month as a decimal string, for example "12.50". Kept as
     *                       a string so no precision is lost; use bcmath or a money library for sums.
     */
    public function __construct(
        public readonly string $period,
        public readonly int $attempts,
        public readonly int $accepted,
        public readonly int $billableUnits,
        public readonly string $amount,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Payload::string($data, 'period'),
            Payload::int($data, 'attempts'),
            Payload::int($data, 'accepted'),
            Payload::int($data, 'billable_units'),
            Payload::string($data, 'amount'),
        );
    }
}
