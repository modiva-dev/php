<?php

declare(strict_types=1);

namespace Modiva\Exceptions;

/** Thrown on HTTP 5xx (INTERNAL_ERROR) — a problem on Modiva's side. */
class ServerException extends ModivaException
{
}
