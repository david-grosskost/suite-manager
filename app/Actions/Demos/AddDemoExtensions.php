<?php

namespace App\Actions\Demos;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Models\Extension;
use App\Models\User;
use RuntimeException;
use Saloon\Exceptions\SaloonException;

/**
 * Adds extensions to a ready demo, and nothing else (« Ajouter des
 * extensions »): add-demo-extensions.yml runs server.sh extensions on its
 * server, with no password, no logo, no data. The chosen extensions come
 * with those they need; those it has already are left out. They join the
 * demo's list once the run succeeded (RefreshDemoProgress); a failure keeps
 * them, to launch again.
 */
final class AddDemoExtensions
{
    public const string WORKFLOW = 'add-demo-extensions.yml';

    public function __construct(private readonly LaunchWorkflow $launchWorkflow) {}

    /**
     * False when GitHub refused the request, or nothing is left to add: the
     * demo is untouched.
     *
     * @param  list<string>  $slugs
     */
    public function handle(Demo $demo, array $slugs, User $requester): bool
    {
        /** @var list<string> $installed */
        $installed = $demo->extensions()->pluck('slug')->all();
        $extensions = array_values(array_diff(Extension::withRequirements($slugs), $installed));

        if ($extensions === []) {
            return false;
        }

        try {
            $run = $this->launchWorkflow->handle(
                Repository::ofPlatform(config()->string('demos.repository')),
                self::WORKFLOW,
                inputs: [
                    'client' => $demo->slug,
                    'extensions' => implode(' ', $extensions),
                    'server_host' => $demo->server->host,
                    'server_host_key' => $demo->server->ssh_host_key,
                ],
            );
        } catch (SaloonException|RuntimeException $exception) {
            report($exception);

            return false;
        }

        $demo->update([
            'status' => DemoStatus::AddingExtensions,
            'failure' => null,
            'pending_extensions' => $extensions,
            'extensions_requested_by' => $requester->id,
            'run_id' => $run->id,
            'run_url' => $run->htmlUrl,
        ]);

        FollowDemo::dispatch($demo, $run->id)->delay(FollowDemo::INTERVAL);

        return true;
    }
}
