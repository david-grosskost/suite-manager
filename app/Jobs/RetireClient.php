<?php

namespace App\Jobs;

use App\Actions\Clients\Retire\DeleteClientImage;
use App\Actions\Clients\Retire\EraseClientTraces;
use App\Actions\Clients\Retire\RemoveClientRepository;
use App\Actions\Clients\Retire\RetireFromServers;
use App\Actions\Clients\Retire\RevokeClientKey;
use App\Enums\ClientRetirementStep;
use App\Enums\ClientRunStatus;
use App\Exceptions\ClientRetirementFailed;
use App\Models\ClientRetirement;
use App\Support\GitHub\GitHubFailure;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs the steps of « Retirer le client » from its current one: the servers
 * (retire.yml), the key, the image, the repository, then the rows here. A
 * step that waits on GitHub (a run, an approval) sends the job back to the
 * queue. A step that stops is left to « Relancer », which follows the same
 * run rather than launch a second one.
 */
final class RetireClient implements ShouldBeUnique, ShouldQueue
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

    public function __construct(public readonly ClientRetirement $retirement) {}

    /**
     * An approval may wait a working day; beyond, « Relancer » takes it up.
     */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours(24);
    }

    public function uniqueId(): string
    {
        return (string) $this->retirement->id;
    }

    public function handle(
        RetireFromServers $servers,
        RevokeClientKey $key,
        DeleteClientImage $image,
        RemoveClientRepository $repository,
        EraseClientTraces $traces,
    ): void {
        $retirement = $this->retirement->refresh();

        while ($retirement->isRunning() && $retirement->step !== ClientRetirementStep::Done) {
            try {
                $done = match ($retirement->step) {
                    ClientRetirementStep::Servers => $servers->handle($retirement),
                    ClientRetirementStep::Key => $key->handle($retirement),
                    ClientRetirementStep::Image => $image->handle($retirement),
                    ClientRetirementStep::Repository => $repository->handle($retirement),
                    ClientRetirementStep::Traces => $traces->handle($retirement),
                };
            } catch (ClientRetirementFailed $exception) {
                $retirement->markFailed($exception->getMessage(), $exception->retryable);

                return;
            }

            if (! $done) {
                $this->release($retirement->run_status === ClientRunStatus::Waiting ? self::WAITING_INTERVAL : self::INTERVAL);

                return;
            }

            $retirement->advance();
        }
    }

    /**
     * Waited too long, or GitHub failed too often: « Relancer » takes the
     * step up again, following its run if it has one.
     */
    public function failed(?Throwable $exception): void
    {
        $retirement = $this->retirement->fresh();

        if ($retirement !== null && $retirement->isRunning()) {
            $retirement->markFailed(
                $exception === null ? __('clients.retire.errors.lost') : __('clients.retire.errors.github', ['reason' => GitHubFailure::reason($exception)]),
                retryable: true,
            );
        }
    }
}
