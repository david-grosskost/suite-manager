<?php

namespace App\Enums;

use App\Http\Integrations\GitHub\Data\WorkflowRun;

/**
 * Where a run launched on a client's repository stands, from GitHub's status
 * and conclusion.
 */
enum ClientRunStatus: string
{
    case Queued = 'queued';

    /** A job waits for the approval of its environment (production), in GitHub. */
    case Waiting = 'waiting';

    case InProgress = 'in_progress';
    case Success = 'success';
    case Failure = 'failure';
    case Cancelled = 'cancelled';

    /** Not followed to its end (GitHub silent too long): see the run in GitHub. */
    case Lost = 'lost';

    public static function fromRun(string $status, ?string $conclusion): self
    {
        return match ($status) {
            'completed' => match ($conclusion) {
                'success' => self::Success,
                'cancelled', 'skipped' => self::Cancelled,
                default => self::Failure,
            },
            'waiting' => self::Waiting,
            'in_progress' => self::InProgress,
            default => self::Queued,
        };
    }

    public static function of(WorkflowRun $run): self
    {
        return self::fromRun($run->status, $run->conclusion);
    }

    public function isInProgress(): bool
    {
        return in_array($this, self::inProgress(), true);
    }

    /**
     * @return list<self>
     */
    public static function inProgress(): array
    {
        return [self::Queued, self::Waiting, self::InProgress];
    }

    /**
     * The state's name shown to people.
     */
    public function label(): string
    {
        return __("clients.runs.status.{$this->value}");
    }
}
