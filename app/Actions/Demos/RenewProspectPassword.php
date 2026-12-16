<?php

namespace App\Actions\Demos;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Support\SuiteCrmPassword;
use Illuminate\Support\Str;
use RuntimeException;
use Saloon\Exceptions\SaloonException;

/**
 * Gives the prospect of a ready demo a new single-use password: configure-demo.yml
 * runs the demo's configuration again (nothing is deployed), with the demo's
 * own inputs. Followed in the background like a creation.
 */
final class RenewProspectPassword
{
    public function __construct(private readonly LaunchWorkflow $launchWorkflow) {}

    /**
     * Returns the new password, to show once: only its hash leaves the
     * suite-manager. Null when GitHub refused the request: the demo is untouched.
     */
    public function handle(Demo $demo): ?string
    {
        $password = Str::password(16, symbols: false);

        try {
            $run = $this->launchWorkflow->handle(
                Repository::ofPlatform(config()->string('demos.repository')),
                'configure-demo.yml',
                inputs: [
                    'client' => $demo->slug,
                    'extensions' => $demo->extensionList(),
                    'prospect_first_name' => (string) $demo->prospect_first_name,
                    'prospect_last_name' => $demo->prospect_last_name,
                    'prospect_email' => $demo->prospect_email,
                    'prospect_password_hash' => SuiteCrmPassword::hash($password),
                    'logo_url' => (string) $demo->logo_url,
                    'server_host' => $demo->server->host,
                    'server_host_key' => $demo->server->ssh_host_key,
                ],
            );
        } catch (SaloonException|RuntimeException $exception) {
            report($exception);

            return null;
        }

        $demo->update([
            'status' => DemoStatus::Configuring,
            'failure' => null,
            'run_id' => $run->id,
            'run_url' => $run->htmlUrl,
            'launched_at' => now(),
        ]);

        FollowDemo::dispatch($demo, $run->id)->delay(FollowDemo::INTERVAL);

        return $password;
    }
}
