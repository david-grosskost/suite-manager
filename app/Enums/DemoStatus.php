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

    /** Until it is gone from its server: the demo is then forgotten. */
    case Deleting = 'deleting';
}
