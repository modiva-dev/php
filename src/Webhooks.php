<?php

declare(strict_types=1);

namespace Modiva;

use Modiva\Exceptions\ModivaException;

/**
 * Stateless helpers to verify inbound Modiva webhook deliveries.
 *
 * The signature header is `t=<unixSeconds>,v1=<hex>`. The signed string is
 * `"{t}.{rawBody}"`, HMAC-SHA256'd with your endpoint secret. Deliveries older
 * than the tolerance window are rejected (replay protection) and digests are
 * compared in constant time.
 */
final class Webhooks
{
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    /**
     * Verify a delivery. Pass the RAW request body exactly as received — do not
     * re-serialize it. Returns false on any mismatch, malformed header, or a
     * timestamp outside the tolerance window.
     */
    public static function verify(
        string $rawBody,
        ?string $signatureHeader,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
    ): bool {
        if ($signatureHeader === null || $signatureHeader === '') {
            return false;
        }

        $parsed = self::parseSignatureHeader($signatureHeader);
        if ($parsed === null) {
            return false;
        }
        [$timestamp, $signature] = $parsed;

        if (abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Verify a delivery and decode it into an associative array, throwing on an
     * invalid signature — the convenient one-call path for webhook handlers.
     *
     * @return array<string, mixed>
     */
    public static function constructEvent(
        string $rawBody,
        ?string $signatureHeader,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
    ): array {
        if (!self::verify($rawBody, $signatureHeader, $secret, $toleranceSeconds)) {
            throw new ModivaException('Invalid Modiva webhook signature.');
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            throw new ModivaException('Webhook payload is not valid JSON.');
        }

        return $event;
    }

    /**
     * @return array{0: int, 1: string}|null [timestamp, signature]
     */
    private static function parseSignatureHeader(string $header): ?array
    {
        $timestamp = null;
        $signature = null;

        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            [$key, $value] = $pair;
            $key = trim($key);
            $value = trim($value);
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signature = $value;
            }
        }

        if ($timestamp === null || $signature === null || !is_numeric($timestamp) || $signature === '') {
            return null;
        }

        return [(int) $timestamp, $signature];
    }
}
