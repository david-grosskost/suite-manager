<?php

namespace App\Actions\Demos;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use RuntimeException;
use Saloon\Exceptions\SaloonException;

/**
 * Asks GitHub to delete the demo and its data, then follows it in the
 * background: the demo leaves the list once it is gone from its server. A demo
 * already deleted elsewhere succeeds too.
 */
final class DeleteDemo
{
    public function __construct(private readonly LaunchWorkflow $launchWorkflow) {}

    /**
     * @return bool false when GitHub refused the request: the demo is untouched
     */
    public function handle(Demo $demo): bool
    {
        try {
            $run = $this->launchWorkflow->handle(
                Repository::ofPlatform(config()->string('demos.repository')),
                'delete-demo.yml',
                inputs: [
                    'client' => $demo->slug,
                    // Typed again by a person on GitHub; here, the person has
                    // confirmed in the page.
                    'confirm' => $demo->name(),
                    'server_host' => $demo->server->host,
                    'server_host_key' => $demo->server->ssh_host_key,
                ],
            );
        } catch (SaloonException|RuntimeException $exception) {
            report($exception);

            return false;
        }

        $demo->update([
            'status' => DemoStatus::Deleting,
            'failure' => null,
            'run_id' => $run->id,
            'run_url' => $run->htmlUrl,
        ]);

        FollowDemo::dispatch($demo, $run->id)->delay(FollowDemo::INTERVAL);

        return true;
    }
}
