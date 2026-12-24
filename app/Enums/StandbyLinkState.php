<?php

namespace App\Enums;

/**
 * Where the link between a server and its standby server stands: what was
 * chosen in the suite-manager, against what the server really does.
 */
enum StandbyLinkState: string
{
    /** The server copies its productions where it was chosen. */
    case InPlace = 'in-place';

    /** It copies elsewhere, or nothing yet: to be done by hand on the servers. */
    case ToDo = 'to-do';

    /** None chosen, none used: losing the server loses its productions. */
    case None = 'none';

    /** The monitoring is not installed on it, or silent. */
    case Unknown = 'unknown';

    public function label(): string
    {
        return __("hosting.states.{$this->value}");
    }
}
