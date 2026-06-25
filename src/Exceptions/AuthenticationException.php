<?php

declare(strict_types=1);

namespace Modiva\Exceptions;

/** Thrown on HTTP 401 (UNAUTHORIZED) — missing or invalid API key. */
class AuthenticationException extends ModivaException
{
}
