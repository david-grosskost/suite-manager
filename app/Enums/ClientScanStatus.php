<?php

namespace App\Enums;

/**
 * Where the scan of a client's image stands, then its verdict.
 */
enum ClientScanStatus: string
{
    case Running = 'running';

    /** No critical vulnerability with a fix in the system. */
    case Clean = 'clean';

    case Critical = 'critical';

    /** The run ended without a usable report: nothing is known, good or bad. */
    case Failed = 'failed';

    /** Cancelled in GitHub, or not followed to its end. */
    case Lost = 'lost';

    /**
     * The verdicts that say something about the image.
     *
     * @return list<self>
     */
    public static function valid(): array
    {
        return [self::Clean, self::Critical];
    }

    public function label(): string
    {
        return __("clients.scans.status.{$this->value}");
    }
}
