<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An expected business failure whose message is safe to show the client, e.g.
 * "Insufficient wallet balance". Rendered by bootstrap/app.php with the given status.
 */
class ApiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, ?Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }
}
