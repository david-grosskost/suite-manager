<?php

namespace App\Support\Clients;

use App\Http\Integrations\GitHub\Data\WorkflowJob;
use App\Http\Integrations\GitHub\Data\WorkflowStep;

/**
 * Reads, in the jobs of a failed run of « Déménager » (move.yml of the
 * devkit), whether nothing changed for the client: then « Relancer » is
 * safe. The names are the devkit's steps (v0.42.0).
 *
 * A production: nothing changed while the address did not start switching
 * (step « Point the address to … ») and, if the cut began (« Cut … »), the
 * old instance was started again (« Put everything back » succeeded). A
 * staging: nothing changed while it was not deleted on the old server
 * (« Delete … »); once it was, or when only the copy of the production
 * failed, an administrator takes it up.
 */
final class MoveRunOutcome
{
    /**
     * @param  list<WorkflowJob>  $jobs
     */
    public static function nothingChanged(array $jobs, string $environment): bool
    {
        $job = self::job($jobs, $environment);

        // Never started (refused approval, cancelled while waiting).
        if ($job === null || $job->steps === []) {
            return true;
        }

        if ($job->conclusion === 'success') {
            return false;
        }

        if ($environment === 'staging') {
            return ! self::ran(self::step($job, 'Delete '));
        }

        $back = self::step($job, 'Put everything back');

        return ! self::ran(self::step($job, 'Point the address to'))
            && (! self::ran(self::step($job, 'Cut ')) || $back?->conclusion === 'success');
    }

    /**
     * The job of the environment: « production » or « staging », called as
     * « <caller job> / production ».
     *
     * @param  list<WorkflowJob>  $jobs
     */
    private static function job(array $jobs, string $environment): ?WorkflowJob
    {
        foreach ($jobs as $job) {
            if (preg_match('#(^|/ )'.preg_quote($environment, '#').'$#', $job->name) === 1) {
                return $job;
            }
        }

        return null;
    }

    private static function step(WorkflowJob $job, string $prefix): ?WorkflowStep
    {
        foreach ($job->steps as $step) {
            if (str_starts_with($step->name, $prefix)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Whether the step began: a skipped step, or one never reached, did not.
     */
    private static function ran(?WorkflowStep $step): bool
    {
        return $step !== null && $step->status !== 'queued' && $step->status !== 'pending'
            && $step->conclusion !== 'skipped' && ($step->conclusion !== null || $step->status === 'in_progress');
    }
}
