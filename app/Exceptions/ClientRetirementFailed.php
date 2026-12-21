<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A step of a client's retirement stopped. Its message, in French, says why;
 * retryable tells whether « Relancer » may take it up.
 */
final class ClientRetirementFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true)
    {
        parent::__construct($message);
    }
}
