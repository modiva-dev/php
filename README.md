# Modiva PHP SDK

Official PHP SDK for the [Modiva](https://modiva.ai) API — one typed client for
94 social & ads integrations, with auth, retries, pagination, idempotency and
the full tool surface already handled.

Requires **PHP 8.1+**.

## Installation

```bash
composer require modiva/sdk
```

## Authentication

Create a client with an API key (an MCP key or an OAuth 2.1 access token — the
SDK does not care which):

```php
use Modiva\Client;

$modiva = new Client(apiKey: 'sk_live_...');
```

Or omit the argument and let it read the environment:

| Setting   | Env var           | Default                   |
|-----------|-------------------|---------------------------|
| API key   | `MODIVA_API_KEY`  | —                         |
| Base URL  | `MODIVA_BASE_URL` | `https://api.modiva.ai`   |

```php
$modiva = new Client(); // reads MODIVA_API_KEY / MODIVA_BASE_URL
```

You can also tune the transport:

```php
$modiva = new Client(
    apiKey: 'sk_live_...',
    timeout: 30,      // seconds
    maxRetries: 2,    // retries on 429 / 5xx
);
```

Every request is sent to the versioned prefix `/api/v1` with an
`Authorization: Bearer <key>` header.

## Quickstart

```php
use Modiva\Client;

$modiva = new Client();

// Connections — the OAuth links between your users and the integrations.
$connections = $modiva->connections->list();
$connection  = $modiva->connections->get($connections[0]['id']);
$link        = $modiva->connections->createUrl('instagram', 'https://app.example.com/cb');
$modiva->connections->delete($connection['id']);

// Social — publish, schedule, reply, DM, read analytics.
$post = $modiva->social->posts->create([
    'connectionId' => $connection['id'],
    'text'         => 'Hello from PHP!',
    'mediaUrls'    => ['https://example.com/img.png'],
    // 'scheduledAt' => '2026-07-01T09:00:00Z', // schedule instead of publishing now
]);

$modiva->social->comments->list('instagram', $connection['id']);
$modiva->social->comments->reply('comment_123', 'Thanks for the kind words!');
$modiva->social->messages->list('instagram', $connection['id']);
$modiva->social->messages->send('thread_1', 'Hi there', 'instagram', $connection['id']);
$modiva->social->analytics->account('instagram', $connection['id']);

// Tools — the full per-integration tool surface (100+ tools).
$tools  = $modiva->tools->list();
$result = $modiva->tools->execute('instagram', 'get_media_insights', $connection['id'], [
    'mediaId' => 'media_42',
]);
```

### Pagination

List methods return the first page as a plain array. To walk every page lazily,
use the matching `listAll()` auto-pager, which returns a `Generator`:

```php
foreach ($modiva->social->posts->listAll() as $post) {
    echo $post['id'], PHP_EOL;
}

foreach ($modiva->connections->listAll() as $connection) {
    // ...
}
```

The pager increments `page` until `page >= totalPages`; endpoints that return a
bare `{ data }` with no `meta` simply yield a single page.

### Idempotency & retries

Create calls (`posts->create`, `connections->createUrl`, `tools->execute`) send
a generated `Idempotency-Key` header, so retries are safe. The client
automatically retries `429` and `5xx` responses up to `maxRetries` (default 2)
with exponential backoff, honoring the `Retry-After` header.

## Errors

Every failure throws a typed exception under `Modiva\Exceptions`, all extending
the base `ModivaException`:

| HTTP  | Exception                  |
|-------|----------------------------|
| 400   | `BadRequestException`      |
| 401   | `AuthenticationException`  |
| 403   | `PermissionException`      |
| 404   | `NotFoundException`        |
| 409   | `ConflictException`        |
| 429   | `RateLimitException`       |
| 5xx   | `ServerException`          |
| —     | `ConnectionException` (transport failure) |

Each exception carries the HTTP `status`, the API `code`, structured `details`,
and the `requestId` (from the `x-request-id` header):

```php
use Modiva\Exceptions\ModivaException;
use Modiva\Exceptions\NotFoundException;
use Modiva\Exceptions\RateLimitException;

try {
    $modiva->connections->get('does-not-exist');
} catch (NotFoundException $e) {
    // handle a missing resource
} catch (RateLimitException $e) {
    sleep($e->getRetryAfter() ?? 1);
} catch (ModivaException $e) {
    error_log(sprintf(
        '[%s] %s (status %d, request %s)',
        $e->getErrorCode() ?? 'unknown',
        $e->getMessage(),
        $e->getStatus() ?? 0,
        $e->getRequestId() ?? 'n/a',
    ));
}
```

## Webhooks

Verify inbound deliveries with the stateless `Modiva\Webhooks` helpers. Pass the
**raw** request body exactly as received — do not re-serialize it. The signature
header is `t=<unixSeconds>,v1=<hex>`; the signed string is `"{t}.{rawBody}"`
HMAC-SHA256'd with your endpoint secret. Deliveries older than the tolerance
window (default 5 minutes) are rejected, and digests are compared in constant
time.

```php
use Modiva\Webhooks;

$payload   = file_get_contents('php://input');
$signature = $_SERVER['HTTP_MODIVA_SIGNATURE'] ?? null;
$secret    = getenv('MODIVA_WEBHOOK_SECRET');

if (!Webhooks::verify($payload, $signature, $secret)) {
    http_response_code(400);
    exit;
}

// Or verify + decode in one call (throws ModivaException on a bad signature):
$event = Webhooks::constructEvent($payload, $signature, $secret);

switch ($event['type']) {
    case 'post.published':
        // ...
        break;
    case 'connection.revoked':
        // ...
        break;
}
```

## Development

```bash
composer install
vendor/bin/phpunit
```

## License

[MIT](LICENSE) © 2026 Modiva
