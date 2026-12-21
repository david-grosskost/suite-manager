<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A step of a client's move stopped. Its message, in French, says why;
 * retryable tells whether « Relancer » is safe (nothing changed for the
 * client), or whether an administrator must take it up.
 */
final class ClientMoveFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
