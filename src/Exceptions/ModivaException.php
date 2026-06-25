<?php

declare(strict_types=1);

namespace Modiva\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base class for every error surfaced by the Modiva SDK.
 *
 * Carries the HTTP status, the machine-readable error `code`, any structured
 * `details` returned by the API, and the `requestId` taken from the
 * `x-request-id` response header (useful when contacting support).
 */
class ModivaException extends RuntimeException
{
    /**
     * @param array<string, mixed>|null $details
     */
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $errorCode = null,
        public readonly ?array $details = null,
        public readonly ?string $requestId = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    /** The machine-readable error code from the API envelope (e.g. NOT_FOUND). */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed>|null */
    public function getDetails(): ?array
    {
        return $this->details;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    public function isRateLimited(): bool
    {
        return $this->status === 429;
    }

    public function isAuthError(): bool
    {
        return $this->status === 401;
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}
