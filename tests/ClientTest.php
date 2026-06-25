<?php

declare(strict_types=1);

namespace Modiva\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Modiva\Client;
use Modiva\Exceptions\NotFoundException;
use Modiva\Webhooks;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $history = [];

    /**
     * @param array<int, Response> $responses
     */
    private function makeClient(array $responses): Client
    {
        $this->history = [];
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));
        $guzzle = new GuzzleClient(['handler' => $stack, 'http_errors' => false]);

        return new Client(apiKey: 'sk_test_123', httpClient: $guzzle);
    }

    private function lastRequest(): Request
    {
        /** @var Request $request */
        $request = $this->history[array_key_last($this->history)]['request'];
        return $request;
    }

    public function testSendsBearerTokenAndVersionedPath(): void
    {
        $client = $this->makeClient([
            new Response(200, [], json_encode(['data' => [['id' => 'c_1']]])),
        ]);

        $result = $client->connections->list();

        $request = $this->lastRequest();
        self::assertSame('Bearer sk_test_123', $request->getHeaderLine('Authorization'));
        self::assertStringEndsWith('/api/v1/connections', (string) $request->getUri());
        self::assertSame([['id' => 'c_1']], $result);
    }

    public function testCreateSendsIdempotencyKey(): void
    {
        $client = $this->makeClient([
            new Response(200, [], json_encode(['data' => ['id' => 'p_1', 'status' => 'published']])),
        ]);

        $client->social->posts->create(['connectionId' => 'c_1', 'text' => 'hi']);

        $request = $this->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertNotSame('', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(
            ['connectionId' => 'c_1', 'text' => 'hi'],
            json_decode((string) $request->getBody(), true),
        );
    }

    public function testGetSendsNoIdempotencyKey(): void
    {
        $client = $this->makeClient([
            new Response(200, [], json_encode(['data' => []])),
        ]);

        $client->connections->list();

        self::assertSame('', $this->lastRequest()->getHeaderLine('Idempotency-Key'));
    }

    public function testNotFoundMapsToNotFoundException(): void
    {
        $client = $this->makeClient([
            new Response(
                404,
                ['x-request-id' => 'req_abc'],
                json_encode(['error' => ['code' => 'NOT_FOUND', 'message' => 'No such connection']]),
            ),
        ]);

        try {
            $client->connections->get('missing');
            self::fail('Expected NotFoundException');
        } catch (NotFoundException $e) {
            self::assertSame(404, $e->getStatus());
            self::assertSame('NOT_FOUND', $e->getErrorCode());
            self::assertSame('No such connection', $e->getMessage());
            self::assertSame('req_abc', $e->getRequestId());
            self::assertTrue($e->isNotFound());
        }
    }

    public function testRetriesOn429ThenSucceeds(): void
    {
        $client = $this->makeClient([
            new Response(429, ['retry-after' => '0'], json_encode(['error' => ['code' => 'RATE_LIMITED']])),
            new Response(200, [], json_encode(['data' => [['id' => 'c_ok']]])),
        ]);

        $result = $client->connections->list();

        self::assertSame([['id' => 'c_ok']], $result);
        self::assertCount(2, $this->history, 'Should have retried once');
    }

    public function testWebhookVerifyValidSignature(): void
    {
        $secret = 'whsec_test';
        $body = '{"id":"evt_1","type":"post.published"}';
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $header = "t={$timestamp},v1={$signature}";

        self::assertTrue(Webhooks::verify($body, $header, $secret));

        $event = Webhooks::constructEvent($body, $header, $secret);
        self::assertSame('evt_1', $event['id']);
        self::assertSame('post.published', $event['type']);
    }

    public function testWebhookVerifyRejectsTamperedBody(): void
    {
        $secret = 'whsec_test';
        $body = '{"id":"evt_1"}';
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $header = "t={$timestamp},v1={$signature}";

        self::assertFalse(Webhooks::verify('{"id":"evt_TAMPERED"}', $header, $secret));
    }

    public function testWebhookVerifyRejectsOldTimestamp(): void
    {
        $secret = 'whsec_test';
        $body = '{"id":"evt_1"}';
        $timestamp = time() - 600; // 10 minutes ago, beyond the 300s default tolerance
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $header = "t={$timestamp},v1={$signature}";

        self::assertFalse(Webhooks::verify($body, $header, $secret));
    }

    public function testWebhookVerifyRejectsMalformedHeader(): void
    {
        self::assertFalse(Webhooks::verify('{}', null, 'secret'));
        self::assertFalse(Webhooks::verify('{}', 'garbage', 'secret'));
    }
}
