<?php

namespace App\Enums;

/**
 * Why the creation, or the deletion, of a demo failed.
 */
enum DemoFailure: string
{
    /** GitHub did not accept the request: nothing was started. */
    case Launch = 'launch';

    /** The creation ran and failed, or was cancelled. */
    case Workflow = 'workflow';

    /** The creation could not be followed to its end. */
    case Lost = 'lost';

    /**
     * A new configuration (new password for the prospect) did not succeed:
     * the demo is still there, the prospect's password is unknown.
     */
    case Configuration = 'configuration';

    /**
     * Adding extensions did not succeed: the demo is still there, with the
     * extensions it had; those asked for are kept to launch again.
     */
    case Extensions = 'extensions';

    /**
     * The update did not succeed: the workflow put the demo back as it was,
     * in its former version.
     */
    case Update = 'update';

    /** The deletion did not succeed: what is left of the demo is unknown. */
    case Deletion = 'deletion';
}
