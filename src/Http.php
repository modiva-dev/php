<?php

declare(strict_types=1);

namespace Modiva;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Modiva\Exceptions\AuthenticationException;
use Modiva\Exceptions\BadRequestException;
use Modiva\Exceptions\ConflictException;
use Modiva\Exceptions\ConnectionException;
use Modiva\Exceptions\ModivaException;
use Modiva\Exceptions\NotFoundException;
use Modiva\Exceptions\PermissionException;
use Modiva\Exceptions\RateLimitException;
use Modiva\Exceptions\ServerException;
use Psr\Http\Message\ResponseInterface;

/**
 * Thin transport layer over Guzzle: builds requests, applies bearer auth,
 * retries 429/5xx with exponential backoff, and maps error envelopes onto
 * typed exceptions. Not part of the public API surface — use {@see Client}.
 *
 * @internal
 */
final class Http
{
    private const RETRYABLE_METHODS = ['GET', 'DELETE'];

    private readonly string $apiKey;
    private readonly string $baseUrl;
    private readonly float $timeout;
    private readonly int $maxRetries;
    private readonly ClientInterface $guzzle;

    /**
     * @param array{
     *     apiKey?: string|null,
     *     baseUrl?: string|null,
     *     timeout?: float|int|null,
     *     maxRetries?: int|null,
     *     httpClient?: ClientInterface|null
     * } $options
     */
    public function __construct(array $options = [])
    {
        $apiKey = $options['apiKey'] ?? getenv('MODIVA_API_KEY') ?: null;
        if (!is_string($apiKey) || $apiKey === '') {
            throw new ModivaException(
                'Missing Modiva API key. Pass apiKey to the client or set the MODIVA_API_KEY env var.'
            );
        }
        $this->apiKey = $apiKey;

        $base = $options['baseUrl'] ?? (getenv('MODIVA_BASE_URL') ?: null) ?? 'https://api.modiva.ai';
        $this->baseUrl = rtrim((string) $base, '/') . '/api/v1';

        $this->timeout = (float) ($options['timeout'] ?? 30.0);
        $this->maxRetries = (int) ($options['maxRetries'] ?? 2);

        $this->guzzle = $options['httpClient'] ?? new GuzzleClient([
            'timeout' => $this->timeout,
            'http_errors' => false,
        ]);
    }

    /**
     * Perform a request and return the decoded `data` field of the envelope.
     *
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|null  $body
     * @return mixed
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        bool|string $idempotencyKey = false,
    ): mixed {
        return $this->requestEnvelope($method, $path, $query, $body, $idempotencyKey)['data'] ?? null;
    }

    /**
     * Perform a request and return the full `{ data, meta? }` envelope. Used by
     * the auto-pager, which needs the pagination meta.
     *
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|null  $body
     * @return array{data: mixed, meta?: array<string, mixed>}
     */
    public function requestEnvelope(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        bool|string $idempotencyKey = false,
    ): array {
        $method = strtoupper($method);
        $uri = $this->baseUrl . $path . $this->buildQuery($query);

        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => 'modiva-php/' . Client::VERSION,
        ];

        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = json_encode($body, JSON_THROW_ON_ERROR);
        }

        if ($idempotencyKey !== false) {
            $headers['Idempotency-Key'] = is_string($idempotencyKey) ? $idempotencyKey : self::uuid4();
        }

        $retryable = in_array($method, self::RETRYABLE_METHODS, true)
            || ($method === 'POST' && $idempotencyKey !== false);

        $request = new Request($method, $uri, $headers, $payload);

        $attempt = 0;
        while (true) {
            try {
                $response = $this->guzzle->send($request, ['timeout' => $this->timeout]);
            } catch (ConnectException $e) {
                if ($retryable && $attempt < $this->maxRetries) {
                    $attempt++;
                    $this->sleep($this->backoffMs($attempt));
                    continue;
                }
                throw new ConnectionException(
                    sprintf('Request to %s %s failed: %s', $method, $path, $e->getMessage()),
                    previous: $e,
                );
            }

            $status = $response->getStatusCode();
            $requestId = $response->getHeaderLine('x-request-id') ?: null;

            if ($status >= 200 && $status < 300) {
                return $this->decodeEnvelope($response);
            }

            $retryAfter = $this->parseRetryAfter($response->getHeaderLine('retry-after'));
            if ($retryable && $this->shouldRetryStatus($status) && $attempt < $this->maxRetries) {
                $attempt++;
                $this->sleep($this->backoffMs($attempt, $retryAfter));
                continue;
            }

            throw $this->errorFromResponse($status, $response, $requestId, $retryAfter);
        }
    }

    /** @return array{data: mixed, meta?: array<string, mixed>} */
    private function decodeEnvelope(ResponseInterface $response): array
    {
        if ($response->getStatusCode() === 204) {
            return ['data' => null];
        }
        $raw = (string) $response->getBody();
        if ($raw === '') {
            return ['data' => null];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['data' => $decoded];
        }
        return $decoded;
    }

    private function errorFromResponse(
        int $status,
        ResponseInterface $response,
        ?string $requestId,
        ?int $retryAfter,
    ): ModivaException {
        $body = json_decode((string) $response->getBody(), true);
        $error = is_array($body) && isset($body['error']) && is_array($body['error']) ? $body['error'] : [];

        $code = isset($error['code']) && is_string($error['code']) ? $error['code'] : null;
        $message = isset($error['message']) && is_string($error['message'])
            ? $error['message']
            : 'HTTP ' . $status;
        $details = isset($error['details']) && is_array($error['details']) ? $error['details'] : null;

        return match (true) {
            $status === 400 => new BadRequestException($message, $status, $code, $details, $requestId),
            $status === 401 => new AuthenticationException($message, $status, $code, $details, $requestId),
            $status === 403 => new PermissionException($message, $status, $code, $details, $requestId),
            $status === 404 => new NotFoundException($message, $status, $code, $details, $requestId),
            $status === 409 => new ConflictException($message, $status, $code, $details, $requestId),
            $status === 429 => new RateLimitException($message, $status, $code, $details, $requestId, $retryAfter),
            $status >= 500 => new ServerException($message, $status, $code, $details, $requestId),
            default => new ModivaException($message, $status, $code, $details, $requestId),
        };
    }

    /** @param array<string, scalar|null> $query */
    private function buildQuery(array $query): string
    {
        $filtered = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            $filtered[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }
        return $filtered === [] ? '' : '?' . http_build_query($filtered);
    }

    private function shouldRetryStatus(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    private function parseRetryAfter(string $header): ?int
    {
        if ($header === '' || !is_numeric($header)) {
            return null;
        }
        return (int) $header;
    }

    /** Backoff in milliseconds: honor Retry-After, else exponential + jitter. */
    private function backoffMs(int $attempt, ?int $retryAfterSeconds = null): int
    {
        if ($retryAfterSeconds !== null) {
            return $retryAfterSeconds * 1000;
        }
        $base = min(1000 * (2 ** ($attempt - 1)), 8000);
        return $base + random_int(0, 250);
    }

    private function sleep(int $milliseconds): void
    {
        // Suppressed during tests via a mocked client (no retries hit a real timer
        // unless a 429/5xx is queued, which the suite keeps tiny).
        usleep($milliseconds * 1000);
    }

    /** RFC 4122 version-4 UUID, used as a default Idempotency-Key. */
    public static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
