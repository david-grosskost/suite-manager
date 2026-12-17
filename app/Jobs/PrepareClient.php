<?php

namespace App\Jobs;

use App\Actions\Clients\Creation\ConfigureClientRepository;
use App\Actions\Clients\Creation\CreateClientRepository;
use App\Enums\ClientStep;
use App\Exceptions\ClientStepFailed;
use App\Models\Client;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;
use Throwable;

/**
 * Runs the steps of a client's creation from its current one, as far as the
 * suite-manager knows how (ClientStep::isImplemented). A step that fails is
 * tried again by the queue, unless a person must act first
 * (ClientStepFailed); « Relancer » starts it again later. Each step redoes
 * nothing that is done.
 */
final class PrepareClient implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Seconds before the second and third tries.
     *
     * @var list<int>
     */
    public array $backoff = [30, 120];

    public bool $deleteWhenMissingModels = true;

    /**
     * Never two at once for the same client.
     */
    public int $uniqueFor = 900;

    public function __construct(public readonly Client $client) {}

    public function uniqueId(): string
    {
        return (string) $this->client->id;
    }

    public function handle(CreateClientRepository $createRepository, ConfigureClientRepository $configureRepository): void
    {
        $client = $this->client->refresh();

        while ($client->step->isImplemented()) {
            $step = $client->step;
            $client->markRunning($step);

            try {
                match ($step) {
                    ClientStep::Repository => $createRepository->handle($client),
                    ClientStep::Settings => $configureRepository->handle($client),
                    default => throw new LogicException("Step {$step->value} is not implemented."),
                };
            } catch (ClientStepFailed $exception) {
                $client->markFailed($step, $exception->getMessage());

                return;
            } catch (Throwable $exception) {
                $client->markFailed($step, GitHubFailure::reason($exception));

                throw $exception;
            }

            $client->markDone($step);
        }
    }
}
