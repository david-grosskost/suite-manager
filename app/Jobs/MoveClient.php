<?php

namespace App\Jobs;

use App\Actions\Clients\Move\AddMoveKnownHosts;
use App\Actions\Clients\Move\AuthorizeMoveKey;
use App\Actions\Clients\Move\MoveClientEnvironment;
use App\Enums\ClientMoveStep;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientMoveFailed;
use App\Models\ClientMove;
use App\Support\GitHub\GitHubFailure;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs the steps of a client's move from its current one: the key on the new
 * servers, their host keys, then the production, then the staging. A step
 * that waits on GitHub (a run, an approval) sends the job back to the queue.
 * A step that stops says whether « Relancer » is safe (ClientMoveFailed);
 * an error of GitHub is tried again by the queue, then left to « Relancer »,
 * which follows the same run rather than launch a second one.
 */
final class MoveClient implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Seconds between two readings of a run.
     */
    public const int INTERVAL = 15;

    /**
     * Seconds between two readings while GitHub waits for an approval.
     */
    public const int WAITING_INTERVAL = 60;

    public int $maxExceptions = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120];

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 86400;

    public function __construct(public readonly ClientMove $move) {}

    /**
     * An approval may wait a working day; beyond, « Relancer » takes it up.
     */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours(24);
    }

    public function uniqueId(): string
    {
        return (string) $this->move->id;
    }

    public function handle(AuthorizeMoveKey $authorizeKey, AddMoveKnownHosts $addKnownHosts, MoveClientEnvironment $moveEnvironment): void
    {
        $move = $this->move->refresh();

        while ($move->isRunning() && $move->step !== ClientMoveStep::Done) {
            try {
                $done = match ($move->step) {
                    ClientMoveStep::Key => $authorizeKey->handle($move),
                    ClientMoveStep::KnownHosts => tap(true, fn () => $addKnownHosts->handle($move)),
                    ClientMoveStep::Production => $moveEnvironment->handle($move, 'production'),
                    ClientMoveStep::Staging => $moveEnvironment->handle($move, 'staging'),
                };
            } catch (ClientMoveFailed $exception) {
                $move->markFailed($exception->getMessage(), $exception->retryable);

                return;
            }

            if (! $done) {
                $this->release($move->run_status === ClientRunStatus::Waiting ? self::WAITING_INTERVAL : self::INTERVAL);

                return;
            }

            $move->advance();
        }
    }

    /**
     * Waited too long, or GitHub failed too often: « Relancer » takes the
     * step up again, following its run if it has one.
     */
    public function failed(?Throwable $exception): void
    {
        $move = $this->move->fresh();

        if ($move !== null && $move->isRunning()) {
            $move->markFailed(
                $exception === null ? __('clients.move.errors.lost') : __('clients.move.errors.github', ['reason' => GitHubFailure::reason($exception)]),
                retryable: true,
            );
        }
    }
}
