<?php

namespace App\Enums;

/**
 * Who rents the server to us.
 */
enum ServerProvider: string
{
    case Ovh = 'ovh';
    case Hostinger = 'hostinger';
    case Other = 'other';

    /**
     * The provider's name shown in the pages.
     */
    public function label(): string
    {
        return __('servers.providers.'.$this->value);
    }
}
