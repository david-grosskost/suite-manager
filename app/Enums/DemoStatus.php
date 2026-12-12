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
}
