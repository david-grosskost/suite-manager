<?php

namespace App\Enums;

/**
 * The two tabs of the hosting providers list: active and deactivated ones.
 */
enum HostingProviderStatus: string
{
    case Active = 'active';
    case Deactivated = 'deactivated';
}
