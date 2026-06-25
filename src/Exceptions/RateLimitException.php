<?php

declare(strict_types=1);

namespace Modiva\Exceptions;

use Throwable;

/** Thrown on HTTP 429 (RATE_LIMITED) after retries are exhausted. */
class RateLimitException extends ModivaException
{
    /**
     * @param array<string, mixed>|null $details
     */
    public function __construct(
        string $message,
        ?int $status = null,
        ?string $errorCode = null,
        ?array $details = null,
        ?string $requestId = null,
        private readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $errorCode, $details, $requestId, $previous);
    }

    /** Seconds to wait before retrying, parsed from the Retry-After header. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
