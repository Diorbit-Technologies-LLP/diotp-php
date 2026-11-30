<?php

declare(strict_types=1);

namespace Diorbit\DiOTP\Tests;

use Diorbit\DiOTP\Client;
use Diorbit\DiOTP\Exception\WebhookSignatureException;
use Diorbit\DiOTP\Webhook;
use Diorbit\DiOTP\WebhookEvent;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_test_secret_value';
    private const NOW = 1_800_000_000;
    private const BODY = '{"event": "otp.delivered", "created_at": "2027-01-15T08:00:00+00:00", '
        . '"request_id": "req_123", "channel": "sms", "status": "delivered"}';

    private static function signature(string $body = self::BODY, int $timestamp = self::NOW): string
    {
        // Mirrors services/webhooks.py: hmac.new(secret, f"{timestamp}.{body}", sha256).hexdigest()
        return hash_hmac('sha256', $timestamp . '.' . $body, self::SECRET);
    }

    public function testValidDeliveryFromHeaders(): void
    {
        $event = Webhook::verify(self::BODY, [
            'X-Diorbit-Signature' => self::signature(),
            'X-Diorbit-Timestamp' => (string) self::NOW,
        ], self::SECRET, now: self::NOW);

        self::assertSame(WebhookEvent::OTP_DELIVERED, $event->event);
        self::assertSame('2027-01-15T08:00:00+00:00', $event->createdAt);
        self::assertSame('req_123', $event->requestId);
        self::assertSame('sms', $event->channel);
        self::assertSame('delivered', $event->status);
        self::assertSame('otp.delivered', $event->data['event']);
    }

    public function testHeaderNamesAreCaseInsensitiveAndMayBePsr7Lists(): void
    {
        $event = Webhook::verify(self::BODY, [
            'x-diorbit-signature' => [self::signature()],
            'X-DIORBIT-TIMESTAMP' => [(string) self::NOW],
        ], self::SECRET, now: self::NOW);

        self::assertSame('req_123', $event->requestId);
    }

    public function testServerSuperglobalHeaders(): void
    {
        $event = Webhook::verify(self::BODY, [
            'HTTP_X_DIORBIT_SIGNATURE' => self::signature(),
            'HTTP_X_DIORBIT_TIMESTAMP' => (string) self::NOW,
            'REQUEST_METHOD' => 'POST',
        ], self::SECRET, now: self::NOW);

        self::assertSame('otp.delivered', $event->event);
    }

    public function testVerifySignatureWithExplicitValues(): void
    {
        $body = '{"event":"otp.verified","created_at":"2027-01-15T08:00:00+00:00","request_id":"req_9"}';

        $event = Webhook::verifySignature(
            $body,
            strtoupper(self::signature($body)),
            (string) self::NOW,
            self::SECRET,
            now: self::NOW,
        );

        self::assertSame('otp.verified', $event->event);
        self::assertNull($event->channel);
        self::assertNull($event->status);
    }

    public function testClientShortcutVerifiesWithTheCurrentTime(): void
    {
        $now = time();
        $event = Client::verifyWebhook(self::BODY, [
            'X-Diorbit-Signature' => self::signature(self::BODY, $now),
            'X-Diorbit-Timestamp' => (string) $now,
        ], self::SECRET);

        self::assertSame('req_123', $event->requestId);
    }

    public function testSignHelperMatchesTheGatewayFormat(): void
    {
        self::assertSame(self::signature(), Webhook::sign(self::SECRET, (string) self::NOW, self::BODY));
    }

    public function testInvalidSignature(): void
    {
        $this->expectFailure('invalid_signature', fn () => Webhook::verify(self::BODY, [
            'X-Diorbit-Signature' => str_repeat('0', 64),
            'X-Diorbit-Timestamp' => (string) self::NOW,
        ], self::SECRET, now: self::NOW));
    }

    public function testTamperedBody(): void
    {
        $this->expectFailure('invalid_signature', fn () => Webhook::verify(
            str_replace('delivered', 'failed', self::BODY),
            ['X-Diorbit-Signature' => self::signature(), 'X-Diorbit-Timestamp' => (string) self::NOW],
            self::SECRET,
            now: self::NOW,
        ));
    }

    public function testWrongSecret(): void
    {
        $this->expectFailure('invalid_signature', fn () => Webhook::verify(self::BODY, [
            'X-Diorbit-Signature' => self::signature(),
            'X-Diorbit-Timestamp' => (string) self::NOW,
        ], 'whsec_other', now: self::NOW));
    }

    public function testStaleTimestamp(): void
    {
        $old = self::NOW - 301;
        $this->expectFailure('timestamp_out_of_tolerance', fn () => Webhook::verify(self::BODY, [
            'X-Diorbit-Signature' => self::signature(self::BODY, $old),
            'X-Diorbit-Timestamp' => (string) $old,
        ], self::SECRET, now: self::NOW));
    }

    public function testFutureTimestampOutsideTolerance(): void
    {
        $future = self::NOW + 301;
        $this->expectFailure('timestamp_out_of_tolerance', fn () => Webhook::verifySignature(
            self::BODY,
            self::signature(self::BODY, $future),
            (string) $future,
            self::SECRET,
            now: self::NOW,
        ));
    }

    public function testCustomTolerance(): void
    {
        $old = self::NOW - 1000;

        $event = Webhook::verifySignature(
            self::BODY,
            self::signature(self::BODY, $old),
            (string) $old,
            self::SECRET,
            toleranceSeconds: 1200,
            now: self::NOW,
        );
        self::assertSame('otp.delivered', $event->event);

        $this->expectFailure('timestamp_out_of_tolerance', fn () => Webhook::verifySignature(
            self::BODY,
            self::signature(self::BODY, $old),
            (string) $old,
            self::SECRET,
            toleranceSeconds: 60,
            now: self::NOW,
        ));
    }

    public function testMissingHeaders(): void
    {
        $this->expectFailure('missing_signature', fn () => Webhook::verify(self::BODY, [
            'X-Diorbit-Timestamp' => (string) self::NOW,
        ], self::SECRET, now: self::NOW));
    }

    public function testNonNumericTimestamp(): void
    {
        $this->expectFailure('invalid_timestamp', fn () => Webhook::verifySignature(
            self::BODY,
            self::signature(),
            'yesterday',
            self::SECRET,
            now: self::NOW,
        ));
    }

    public function testEmptySecret(): void
    {
        $this->expectFailure('missing_secret', fn () => Webhook::verifySignature(
            self::BODY,
            self::signature(),
            (string) self::NOW,
            '',
            now: self::NOW,
        ));
    }

    public function testSignedBodyThatIsNotAnEvent(): void
    {
        $body = '{"hello":"world"}';
        $this->expectFailure('invalid_payload', fn () => Webhook::verifySignature(
            $body,
            self::signature($body),
            (string) self::NOW,
            self::SECRET,
            now: self::NOW,
        ));
    }

    public function testSignedEventWithAWronglyTypedField(): void
    {
        $body = '{"event":"otp.sent","created_at":"2027-01-15T08:00:00+00:00","request_id":42}';
        $this->expectFailure('invalid_payload', fn () => Webhook::verifySignature(
            $body,
            self::signature($body),
            (string) self::NOW,
            self::SECRET,
            now: self::NOW,
        ));
    }

    private function expectFailure(string $code, callable $verify): void
    {
        try {
            $verify();
            self::fail('Expected WebhookSignatureException');
        } catch (WebhookSignatureException $e) {
            self::assertSame($code, $e->getErrorCode());
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
        }
    }
}
