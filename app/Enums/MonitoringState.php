<?php

namespace App\Enums;

/**
 * The light of a server or a client. Unknown whenever the monitoring says
 * nothing recent of it: never shown as well by default.
 */
enum MonitoringState: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Problem = 'problem';
    case Unknown = 'unknown';

    public function label(): string
    {
        return __("monitoring.states.{$this->value}");
    }
}
