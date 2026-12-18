<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a request is valid but conflicts with the current state
 * (for example: timing in while already on duty, or timing out with no open session).
 */
class ConflictException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
