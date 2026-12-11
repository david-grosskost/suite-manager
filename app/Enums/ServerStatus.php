<?php

namespace App\Enums;

/**
 * The two tabs of the servers list: servers in service and retired ones.
 */
enum ServerStatus: string
{
    case Active = 'active';
    case Retired = 'retired';
}
