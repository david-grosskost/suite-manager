<?php

namespace App\Actions\Demos;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Models\User;
use RuntimeException;
use Saloon\Exceptions\SaloonException;

/**
 * Updates a ready demo to the latest version of the core (« Mettre à jour »):
 * update-demo.yml keeps its data, its accounts, its logo, its extensions and
 * its mailbox, and puts it back as it was if anything fails. The new version
 * is recorded once the run succeeded (RefreshDemoProgress).
 */
final class UpdateDemo
{
    public const string WORKFLOW = 'update-demo.yml';

    public function __construct(
        private readonly LaunchWorkflow $launchWorkflow,
        private readonly LatestCoreVersion $latestVersion,
    ) {}

    /**
     * False when GitHub refused the request, or no newer version is known: the
     * demo is untouched.
     */
    public function handle(Demo $demo, User $requester): bool
    {
        $version = $demo->availableVersion($this->latestVersion->handle());

        if ($version === null) {
            return false;
        }

        try {
            $run = $this->launchWorkflow->handle(
                Repository::ofPlatform(config()->string('demos.repository')),
                self::WORKFLOW,
                inputs: [
                    'client' => $demo->slug,
                    // The one shown on the button, even if another comes out meanwhile.
                    'version' => $version,
                    'server_host' => $demo->server->host,
                    'server_host_key' => $demo->server->ssh_host_key,
                ],
            );
        } catch (SaloonException|RuntimeException $exception) {
            report($exception);

            return false;
        }

        $demo->update([
            'status' => DemoStatus::Updating,
            'failure' => null,
            'pending_version' => $version,
            'update_requested_by' => $requester->id,
            'run_id' => $run->id,
            'run_url' => $run->htmlUrl,
        ]);

        FollowDemo::dispatch($demo, $run->id)->delay(FollowDemo::INTERVAL);

        return true;
    }
}
