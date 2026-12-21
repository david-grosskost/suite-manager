<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * GitHub refused one of the settings of the salesperson's account. GitHub
 * writes them one by one: those already written stay, the others are not.
 */
final class SalesAccountNotSaved extends RuntimeException
{
    /**
     * @param  list<string>  $saved  names of the settings written before the failure
     * @param  list<string>  $notSaved  names of the settings not written
     */
    public function __construct(
        public readonly array $saved,
        public readonly array $notSaved,
        Throwable $previous,
    ) {
        parent::__construct('GitHub refused the salesperson account: '.implode(', ', $notSaved).' not written.', previous: $previous);
    }
}
