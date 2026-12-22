<?php

namespace App\Enums;

/**
 * Where a client's retirement stands as a whole.
 */
enum ClientRetirementState: string
{
    /** At work, or waiting on GitHub (a run, an approval). */
    case Running = 'running';

    /** Stopped on a step: « Relancer » (retryable), or an administrator. */
    case Failed = 'failed';

    /** The client is gone: the row stays as its trace. */
    case Done = 'done';

    /** Given up before anything was removed: the client goes on as before. */
    case Abandoned = 'abandoned';
}
