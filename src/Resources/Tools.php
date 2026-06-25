<?php

declare(strict_types=1);

namespace Modiva\Resources;

use Modiva\Http;

/**
 * Generic access to the full per-integration tool surface (100+ tools across
 * every connected integration) without hand-typing each one.
 */
final class Tools
{
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * List every tool available to your connected integrations.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return (array) $this->http->request('GET', '/tools');
    }

    /**
     * Execute a tool against a connected integration. Idempotent.
     *
     * @param array<string, mixed> $params Arbitrary tool input.
     * @return array<string, mixed> ToolResult
     */
    public function execute(
        string $integration,
        string $tool,
        ?string $connectionId = null,
        array $params = [],
    ): array {
        $body = [];
        if ($connectionId !== null) {
            $body['connectionId'] = $connectionId;
        }
        if ($params !== []) {
            $body['params'] = $params;
        }
        return (array) $this->http->request(
            'POST',
            '/tools/' . rawurlencode($integration) . '/' . rawurlencode($tool),
            body: $body,
            idempotencyKey: true,
        );
    }
}
