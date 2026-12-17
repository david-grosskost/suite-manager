<?php

namespace App\Enums;

/**
 * Where one step of a client's creation stands.
 */
enum ClientStepStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return __("clients.creation.status.{$this->value}");
    }
}
