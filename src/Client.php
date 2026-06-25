<?php

declare(strict_types=1);

namespace Modiva;

use GuzzleHttp\ClientInterface;
use Modiva\Resources\Connections;
use Modiva\Resources\Social;
use Modiva\Resources\Tools;

/**
 * The Modiva client — one typed entry point for 94 social & ads integrations.
 *
 * ```php
 * use Modiva\Client;
 *
 * $modiva = new Client(apiKey: 'sk_live_...');   // or rely on MODIVA_API_KEY
 * $connections = $modiva->connections->list();
 * $post = $modiva->social->posts->create([
 *     'connectionId' => $connections[0]['id'],
 *     'text'         => 'Hello from PHP!',
 * ]);
 * ```
 *
 * Configuration falls back to the `MODIVA_API_KEY` and `MODIVA_BASE_URL`
 * environment variables when the constructor arguments are omitted.
 */
final class Client
{
    public const VERSION = '1.0.0';

    public readonly Connections $connections;
    public readonly Social $social;
    public readonly Tools $tools;

    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        float|int|null $timeout = null,
        ?int $maxRetries = null,
        ?ClientInterface $httpClient = null,
    ) {
        $http = new Http([
            'apiKey' => $apiKey,
            'baseUrl' => $baseUrl,
            'timeout' => $timeout,
            'maxRetries' => $maxRetries,
            'httpClient' => $httpClient,
        ]);

        $this->connections = new Connections($http);
        $this->social = new Social($http);
        $this->tools = new Tools($http);
    }
}
