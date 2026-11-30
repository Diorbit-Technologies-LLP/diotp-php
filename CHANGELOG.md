# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses
[Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-11-30

### Added

- `Client` for the DiOTP API: `sendOtp()`, `verifyOtp()`, `resendOtp()` (a helper over POST /otp/send),
  `me()`, `usage()` and `isTestMode()`.
- `Client::fromEnvironment()` and the `DIOTP_API_KEY` environment variable.
- PSR-18 HTTP with PSR-17 factories; Guzzle 7 by default.
- Typed readonly results: `SendResult`, `VerifyResult`, `Account`, `Usage` and `WebhookEvent`.
- Exceptions under `Diorbit\DiOTP\Exception`, one per error family, with the API error code, HTTP
  status and request id.
- Automatic retries with exponential backoff and full jitter on network errors and 5xx, reusing the
  same Idempotency-Key on a send; verify retries only on network errors, 502, 503 and 504.
- `Webhook::verify()` and `Webhook::verifySignature()` for X-Diorbit-Signature deliveries.

[1.0.0]: https://github.com/Diorbit-Technologies-LLP/diotp-php/releases/tag/v1.0.0
