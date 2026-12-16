<?php

namespace App\Enums;

/**
 * Where a demo stands.
 */
enum DemoStatus: string
{
    case Creating = 'creating';
    case Ready = 'ready';
    case Failed = 'failed';

    /** Configured again by configure-demo.yml (a new password for the prospect): ready again after. */
    case Configuring = 'configuring';

    /** Its address no longer answers: deleted elsewhere than in the suite-manager. */
    case Missing = 'missing';

    /** Until it is gone from its server: the demo is then forgotten. */
    case Deleting = 'deleting';

    /**
     * The states in which a GitHub run is at work on the demo.
     *
     * @return list<self>
     */
    public static function inProgress(): array
    {
        return [self::Creating, self::Configuring, self::Deleting];
    }
}
