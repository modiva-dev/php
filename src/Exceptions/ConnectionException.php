<?php

declare(strict_types=1);

namespace Modiva\Exceptions;

/** Thrown when the request never reaches the API (DNS, TLS, timeout, …). */
class ConnectionException extends ModivaException
{
}
