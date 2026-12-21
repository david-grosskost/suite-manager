<?php

namespace App\Enums;

/**
 * Where a client's move stands as a whole.
 */
enum ClientMoveState: string
{
    /** At work, or waiting on GitHub (a run, an approval). */
    case Running = 'running';

    /** Stopped on a step: « Relancer », or an administrator (retryable). */
    case Failed = 'failed';

    case Done = 'done';
}
