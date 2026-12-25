# Changelog

All notable changes to this package are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and [Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-25

### Added

- Laravel service provider, manager, facade and publishable configuration.
- `Webhook-Signature` verification (timestamp tolerance, multiple `v1`, constant-time HMAC).
- Default `POST /webhooks/incoming` route and `webhookery.verify` middleware.
- `WebhookReceived` event with delivery id, raw body, decoded payload and headers.
- Cache-based idempotency on `Webhook-Id`, released when a listener throws.
- Feature and unit tests for signature, endpoint, retries and custom routes.
