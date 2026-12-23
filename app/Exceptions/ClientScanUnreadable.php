<?php

namespace App\Exceptions;

use App\Enums\ClientScanFailure;
use RuntimeException;

/**
 * A scan is over, and its report cannot be used.
 */
final class ClientScanUnreadable extends RuntimeException
{
    public function __construct(public readonly ClientScanFailure $failure)
    {
        parent::__construct($failure->value);
    }
}
