<?php

declare(strict_types=1);

/**
 * Publish a post with the Modiva PHP SDK.
 *
 * Run from the SDK root:
 *   MODIVA_API_KEY=sk_live_... php examples/publish_post.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Modiva\Client;
use Modiva\Exceptions\ModivaException;
use Modiva\Exceptions\RateLimitException;

// Reads MODIVA_API_KEY (and optionally MODIVA_BASE_URL) from the environment.
$modiva = new Client();

try {
    // 1. Find a connected account to post from.
    $connections = $modiva->connections->list();
    if ($connections === []) {
        // No account connected yet — generate a hosted OAuth URL to send a user to.
        $link = $modiva->connections->createUrl('instagram', 'https://yourapp.com/callback');
        echo "No connections yet. Connect one here: {$link['url']}\n";
        exit(0);
    }

    $connectionId = $connections[0]['id'];

    // 2. Publish (omit scheduledAt to publish immediately).
    $post = $modiva->social->posts->create([
        'connectionId' => $connectionId,
        'text' => 'Shipping with the Modiva PHP SDK 🚀',
        'mediaUrls' => ['https://example.com/launch.png'],
    ]);

    echo "Created post {$post['id']} (status: {$post['status']})\n";

    // 3. Iterate every post across all pages with the auto-pager.
    foreach ($modiva->social->posts->listAll() as $existing) {
        echo " - {$existing['id']}: {$existing['status']}\n";
    }
} catch (RateLimitException $e) {
    echo "Rate limited. Retry after {$e->getRetryAfter()}s\n";
} catch (ModivaException $e) {
    // Every SDK error extends ModivaException.
    fwrite(STDERR, sprintf(
        "Modiva error [%s] %s (request %s)\n",
        $e->getErrorCode() ?? 'unknown',
        $e->getMessage(),
        $e->getRequestId() ?? 'n/a',
    ));
    exit(1);
}
