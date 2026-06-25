<?php

declare(strict_types=1);

namespace Modiva\Resources;

use Generator;
use Modiva\Http;

/**
 * Manage connected accounts — the OAuth links between your end users and the
 * 94 integrations Modiva fronts.
 */
final class Connections
{
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * List connected accounts (first page).
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return (array) $this->http->request('GET', '/connections');
    }

    /**
     * Lazily iterate every connection across all pages.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function listAll(): Generator
    {
        yield from Paginator::walk($this->http, '/connections');
    }

    /**
     * Get a single connection by id.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return (array) $this->http->request('GET', '/connections/' . rawurlencode($id));
    }

    /**
     * Disconnect an account.
     *
     * @return array<string, mixed> e.g. ['id' => '...', 'deleted' => true]
     */
    public function delete(string $id): array
    {
        return (array) $this->http->request('DELETE', '/connections/' . rawurlencode($id));
    }

    /**
     * Generate a hosted OAuth connect URL for one of your users. Idempotent.
     *
     * @return array<string, mixed> e.g. ['url' => 'https://...']
     */
    public function createUrl(string $integrationSlug, ?string $redirectUri = null): array
    {
        $body = ['integrationSlug' => $integrationSlug];
        if ($redirectUri !== null) {
            $body['redirectUri'] = $redirectUri;
        }
        return (array) $this->http->request('POST', '/connect/url', body: $body, idempotencyKey: true);
    }
}
