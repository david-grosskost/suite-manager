<?php

namespace App\Enums;

/**
 * How serious an alert is: the label « severity » of Grafana's rules.
 */
enum AlertSeverity: string
{
    case Critical = 'critical';
    case Warning = 'warning';

    public function label(): string
    {
        return __("monitoring.severities.{$this->value}");
    }
}
