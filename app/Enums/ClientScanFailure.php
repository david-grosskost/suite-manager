<?php

namespace App\Enums;

/**
 * Why a scan has no result.
 */
enum ClientScanFailure: string
{
    /** The run left no report. */
    case Missing = 'missing';

    /** Not a report, too big, or the one of another client or version. */
    case Invalid = 'invalid';

    /** The scanner stopped (its database not downloaded…): « critical » with nothing found. */
    case Broken = 'broken';

    public function label(): string
    {
        return __("clients.scans.failures.{$this->value}");
    }
}
