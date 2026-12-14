<?php

namespace App\Enums;

use App\Http\Integrations\GitHub\Data\WorkflowJob;

/**
 * Where a stage of a demo's creation stands.
 */
enum DemoStageStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';

    /**
     * The state of the GitHub job behind the stage.
     */
    public static function ofJob(WorkflowJob $job): self
    {
        return match (true) {
            $job->status === 'in_progress' => self::Running,
            $job->status !== 'completed', $job->conclusion === 'skipped' => self::Pending,
            $job->conclusion === 'success' => self::Done,
            default => self::Failed,
        };
    }
}
