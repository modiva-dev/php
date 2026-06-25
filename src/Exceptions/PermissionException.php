<?php

declare(strict_types=1);

namespace Modiva\Exceptions;

/** Thrown on HTTP 403 (FORBIDDEN) — the key lacks access to the resource. */
class PermissionException extends ModivaException
{
}
