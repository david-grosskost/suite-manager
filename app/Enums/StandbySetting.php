<?php

namespace App\Enums;

/**
 * How often a client's production is copied to its standby server: the values
 * of the variable STANDBY_SETTING that deploy.yml (devkit) accepts, in the
 * order of the list.
 */
enum StandbySetting: string
{
    /** The .env of the client's repository, else the setting of the server. */
    case Default = 'default';
    case QuarterHour = '15';
    case HalfHour = '30';
    case Hour = '60';
    case TwoHours = '120';
    case FourHours = '240';
    case TwelveHours = '720';
    case Day = '1440';
    /** No copy. */
    case Off = 'off';

    public function label(): string
    {
        return __("clients.standby.settings.{$this->value}");
    }

    /**
     * Minutes between two copies; null: the server decides, or no copy.
     */
    public function minutes(): ?int
    {
        return ctype_digit($this->value) ? (int) $this->value : null;
    }

    /**
     * How often a server says it copies, in the same words as the list.
     */
    public static function intervalLabel(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);

        return self::tryFrom((string) $minutes)?->label() ?? __('clients.standby.every_minutes', ['minutes' => $minutes]);
    }
}
