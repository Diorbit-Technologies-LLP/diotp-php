<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Internal;

use Diorbit\DiOTP\Exception\DiOTPException;

/**
 * Typed reads from a decoded JSON object. Not part of the public API.
 *
 * @internal
 */
final class Payload
{
    /**
     * @param array<mixed> $data
     */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) {
            throw self::invalid($key, 'a string');
        }
        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    public static function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw self::invalid($key, 'a string or null');
        }
        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    public static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (!is_int($value)) {
            throw self::invalid($key, 'an integer');
        }
        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    public static function bool(array $data, string $key): bool
    {
        $value = $data[$key] ?? null;
        if (!is_bool($value)) {
            throw self::invalid($key, 'a boolean');
        }
        return $value;
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function object(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            throw self::invalid($key, 'an object');
        }
        return $value;
    }

    private static function invalid(string $key, string $expected): DiOTPException
    {
        return new DiOTPException(
            sprintf('Unexpected API response: "%s" should be %s', $key, $expected),
            'invalid_response',
        );
    }
}
