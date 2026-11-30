<?php

declare(strict_types=1);

namespace Diorbit\DiOTP;

use Diorbit\DiOTP\Exception\DiOTPException;
use Diorbit\DiOTP\Exception\WebhookSignatureException;

/**
 * Verifies DiOTP webhook deliveries.
 *
 * Each delivery carries X-Diorbit-Timestamp (Unix seconds) and X-Diorbit-Signature, the lowercase hex
 * HMAC-SHA256 of "{timestamp}.{raw body}" keyed with your endpoint's signing secret (whsec_...).
 * Always verify the raw request body exactly as received, before decoding it.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'X-Diorbit-Signature';
    public const TIMESTAMP_HEADER = 'X-Diorbit-Timestamp';
    public const EVENT_HEADER = 'X-Diorbit-Event';
    public const DEFAULT_TOLERANCE = 300;

    /**
     * Verifies a delivery from its headers and returns the event.
     *
     * $headers may be PSR-7 style (name => list of values), plain (name => value) or $_SERVER
     * (HTTP_X_DIORBIT_SIGNATURE => value). Header names are matched case-insensitively.
     *
     * @param array<string, string|array<string>> $headers
     * @param int|null $now The current Unix time; defaults to time(). For tests.
     *
     * @throws WebhookSignatureException
     */
    public static function verify(
        string $rawBody,
        array $headers,
        #[\SensitiveParameter] string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): WebhookEvent {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = strtolower(str_replace('_', '-', (string) $name));
            if (str_starts_with($key, 'http-')) {
                $key = substr($key, 5);
            }
            $first = is_array($value) ? reset($value) : $value;
            if (is_string($first)) {
                $normalized[$key] = $first;
            }
        }
        $signature = $normalized[strtolower(self::SIGNATURE_HEADER)] ?? null;
        $timestamp = $normalized[strtolower(self::TIMESTAMP_HEADER)] ?? null;
        if ($signature === null || $timestamp === null) {
            throw new WebhookSignatureException(
                'Missing X-Diorbit-Signature or X-Diorbit-Timestamp header',
                'missing_signature',
            );
        }
        return self::verifySignature($rawBody, $signature, $timestamp, $secret, $toleranceSeconds, $now);
    }

    /**
     * Verifies a delivery from the signature and timestamp header values and returns the event.
     *
     * @param int|null $now The current Unix time; defaults to time(). For tests.
     *
     * @throws WebhookSignatureException
     */
    public static function verifySignature(
        string $rawBody,
        string $signature,
        string $timestamp,
        #[\SensitiveParameter] string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): WebhookEvent {
        if ($secret === '') {
            throw new WebhookSignatureException('The webhook signing secret is empty', 'missing_secret');
        }
        $timestamp = trim($timestamp);
        if (!ctype_digit($timestamp)) {
            throw new WebhookSignatureException('X-Diorbit-Timestamp is not a Unix timestamp', 'invalid_timestamp');
        }
        if (abs(($now ?? time()) - (int) $timestamp) > $toleranceSeconds) {
            throw new WebhookSignatureException(
                'X-Diorbit-Timestamp is outside the allowed tolerance',
                'timestamp_out_of_tolerance',
            );
        }
        $expected = self::sign($secret, $timestamp, $rawBody);
        if (!hash_equals($expected, strtolower(trim($signature)))) {
            throw new WebhookSignatureException('The webhook signature does not match', 'invalid_signature');
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data) || !is_string($data['event'] ?? null) || !is_string($data['created_at'] ?? null)) {
            throw new WebhookSignatureException('The webhook body is not a DiOTP event', 'invalid_payload');
        }
        try {
            return WebhookEvent::fromArray($data);
        } catch (DiOTPException $e) {
            throw new WebhookSignatureException(
                'The webhook body is not a DiOTP event',
                'invalid_payload',
                null,
                null,
                $e,
            );
        }
    }

    /**
     * The signature DiOTP sends: lowercase hex HMAC-SHA256 of "{timestamp}.{raw body}".
     */
    public static function sign(#[\SensitiveParameter] string $secret, string $timestamp, string $rawBody): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
    }
}
