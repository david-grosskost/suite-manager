<?php

namespace App\Jobs;

use App\Actions\Clients\Creation\AuthorizeClientKey;
use App\Actions\Clients\Creation\ConfigureClientRepository;
use App\Actions\Clients\Creation\CreateClientRepository;
use App\Actions\Clients\Creation\InitializeClient;
use App\Actions\Clients\Creation\PromoteClient;
use App\Actions\Clients\Creation\ReleaseClient;
use App\Enums\ClientRunStatus;
use App\Enums\ClientStep;
use App\Enums\ClientStepStatus;
use App\Exceptions\ClientStepFailed;
use App\Models\Client;
use App\Support\GitHub\GitHubFailure;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;
use Throwable;

/**
 * Runs the steps of a client's creation from its current one, as far as the
 * suite-manager knows how (ClientStep::isImplemented). A step that waits on
 * GitHub (a run, an approval, checks) sends the job back to the queue, to
 * read it again later. A step that fails is tried again by the queue, unless
 * a person must act first (ClientStepFailed); « Relancer » starts it again
 * later. Each step redoes nothing that is done.
 */
final class PrepareClient implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Seconds between two readings of a run, of checks.
     */
    public const int INTERVAL = 15;

    /**
     * Seconds between two readings while GitHub waits for an approval.
     */
    public const int WAITING_INTERVAL = 60;

    /**
     * Errors, not waits: a step that waits comes back as often as needed.
     */
    public int $maxExceptions = 3;

    /**
     * Seconds before the second and third tries.
     *
     * @var list<int>
     */
    public array $backoff = [30, 120];

    public bool $deleteWhenMissingModels = true;

    /**
     * Never two at once for the same client, while it waits too.
     */
    public int $uniqueFor = 86400;

    public function __construct(public readonly Client $client) {}

    /**
     * An approval may wait a working day; beyond, « Relancer » takes it up.
     */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours(24);
    }

    public function uniqueId(): string
    {
        return (string) $this->client->id;
    }

    public function handle(
        CreateClientRepository $createRepository,
        ConfigureClientRepository $configureRepository,
        AuthorizeClientKey $authorizeKey,
        InitializeClient $initialize,
        ReleaseClient $release,
        PromoteClient $promote,
    ): void {
        $client = $this->client->refresh();

        while ($client->step->isImplemented()) {
            $step = $client->step;
            $client->markRunning($step);

            try {
                $done = match ($step) {
                    ClientStep::Repository => tap(true, fn () => $createRepository->handle($client)),
                    ClientStep::Settings => tap(true, fn () => $configureRepository->handle($client)),
                    ClientStep::Key => $authorizeKey->handle($client),
                    ClientStep::Init => $initialize->handle($client),
                    ClientStep::Release => $release->handle($client),
                    ClientStep::Promote => $promote->handle($client),
                    ClientStep::Done => throw new LogicException('A client in production has no step left.'),
                };
            } catch (ClientStepFailed $exception) {
                $client->markFailed($step, $exception->getMessage());

                return;
            } catch (Throwable $exception) {
                $client->markFailed($step, GitHubFailure::reason($exception));

                throw $exception;
            }

            if (! $done) {
                $this->release($client->run_status === ClientRunStatus::Waiting ? self::WAITING_INTERVAL : self::INTERVAL);

                return;
            }

            $client->markDone($step);
        }
    }

    /**
     * Waited too long, or failed too often: the step stays in failure, to
     * « Relancer ».
     */
    public function failed(?Throwable $exception): void
    {
        $client = $this->client->fresh();

        if ($client !== null && $client->isInCreation() && $client->stepStatus($client->step) === ClientStepStatus::Running) {
            $client->markFailed($client->step, __('clients.creation.errors.lost'));
        }
    }
}
