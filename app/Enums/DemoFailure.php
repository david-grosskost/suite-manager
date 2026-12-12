<?php

namespace App\Enums;

/**
 * Why the creation of a demo failed.
 */
enum DemoFailure: string
{
    /** GitHub did not accept the request: nothing was started. */
    case Launch = 'launch';

    /** The workflow ran and failed, or was cancelled. */
    case Workflow = 'workflow';

    /** The workflow could not be followed to its end. */
    case Lost = 'lost';
}
