# Changelog

All notable changes to `modiva/sdk` are documented here. This project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html) and the format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.0.0] - 2026-06-25

### Added

- Initial release of the official PHP SDK for the Modiva API.
- `Modiva\Client` with `connections`, `social` (`posts`, `comments`,
  `messages`, `analytics`), and `tools` resources.
- Bearer auth with `MODIVA_API_KEY` / `MODIVA_BASE_URL` environment fallback.
- Typed exception hierarchy under `Modiva\Exceptions` (`ModivaException` base
  plus one subclass per error code), carrying status, code, details and
  request id.
- Automatic retries on `429`/`5xx` with exponential backoff that honors
  `Retry-After`, plus `Idempotency-Key` headers on create calls.
- Auto-pager generators (`listAll()`) for paginated list endpoints.
- `Modiva\Webhooks::verify()` and `constructEvent()` with constant-time
  signature comparison and replay protection.
