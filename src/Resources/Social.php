<?php

declare(strict_types=1);

namespace Modiva\Resources;

use Generator;
use Modiva\Http;

/**
 * Posts — publish or schedule content on any connected social account.
 */
final class Posts
{
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * Publish now, or schedule when `scheduledAt` is set. Idempotent.
     *
     * @param array{
     *     connectionId: string,
     *     text?: string,
     *     link?: string,
     *     mediaUrls?: array<int, string>,
     *     scheduledAt?: string|null,
     *     options?: array<string, mixed>
     * } $params
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return (array) $this->http->request('POST', '/social/posts', body: $params, idempotencyKey: true);
    }

    /** @return array<int, array<string, mixed>> */
    public function list(): array
    {
        return (array) $this->http->request('GET', '/social/posts');
    }

    /** @return Generator<int, array<string, mixed>> */
    public function listAll(): Generator
    {
        yield from Paginator::walk($this->http, '/social/posts');
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        return (array) $this->http->request('GET', '/social/posts/' . rawurlencode($id));
    }

    /** @return array<string, mixed> */
    public function delete(string $id): array
    {
        return (array) $this->http->request('DELETE', '/social/posts/' . rawurlencode($id));
    }
}

/**
 * Comments — read and reply to comments on a connected account.
 */
final class Comments
{
    public function __construct(private readonly Http $http)
    {
    }

    /** @return array<string, mixed> ToolResult */
    public function list(string $integrationSlug, ?string $connectionId = null): array
    {
        return (array) $this->http->request('GET', '/social/comments', [
            'integrationSlug' => $integrationSlug,
            'connectionId' => $connectionId,
        ]);
    }

    /**
     * @return array<string, mixed> ToolResult
     */
    public function reply(string $commentId, string $text, ?string $cid = null): array
    {
        $body = ['text' => $text];
        if ($cid !== null) {
            $body['cid'] = $cid;
        }
        return (array) $this->http->request(
            'POST',
            '/social/comments/' . rawurlencode($commentId) . '/reply',
            body: $body,
        );
    }
}

/**
 * Messages — read direct-message threads and send replies.
 */
final class Messages
{
    public function __construct(private readonly Http $http)
    {
    }

    /** @return array<string, mixed> ToolResult */
    public function list(string $integrationSlug, ?string $connectionId = null): array
    {
        return (array) $this->http->request('GET', '/social/messages', [
            'integrationSlug' => $integrationSlug,
            'connectionId' => $connectionId,
        ]);
    }

    /** @return array<string, mixed> ToolResult */
    public function send(
        string $threadId,
        string $text,
        string $integrationSlug,
        ?string $connectionId = null,
    ): array {
        $body = [
            'threadId' => $threadId,
            'text' => $text,
            'integrationSlug' => $integrationSlug,
        ];
        if ($connectionId !== null) {
            $body['connectionId'] = $connectionId;
        }
        return (array) $this->http->request('POST', '/social/messages', body: $body);
    }
}

/**
 * Analytics — account-level metrics for a connected integration.
 */
final class Analytics
{
    public function __construct(private readonly Http $http)
    {
    }

    /** @return array<string, mixed> ToolResult */
    public function account(string $integrationSlug, ?string $connectionId = null): array
    {
        return (array) $this->http->request('GET', '/social/analytics', [
            'integrationSlug' => $integrationSlug,
            'connectionId' => $connectionId,
        ]);
    }
}

/**
 * Grouping facade exposing the social sub-resources:
 * `$modiva->social->posts`, `->comments`, `->messages`, `->analytics`.
 */
final class Social
{
    public readonly Posts $posts;
    public readonly Comments $comments;
    public readonly Messages $messages;
    public readonly Analytics $analytics;

    public function __construct(Http $http)
    {
        $this->posts = new Posts($http);
        $this->comments = new Comments($http);
        $this->messages = new Messages($http);
        $this->analytics = new Analytics($http);
    }
}
