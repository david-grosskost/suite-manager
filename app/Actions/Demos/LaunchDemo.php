<?php

namespace App\Actions\Demos;

use App\Actions\GitHub\LaunchWorkflow;
use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Jobs\FollowDemo;
use App\Models\Demo;
use App\Support\MailpitPassword;
use App\Support\SuiteCrmPassword;
use Illuminate\Support\Str;
use RuntimeException;
use Saloon\Exceptions\SaloonException;

/**
 * Asks GitHub to create the demo, then follows it in the background. Safe to
 * run again after a failure: the workflow picks up the same demo.
 */
final class LaunchDemo
{
    public function __construct(private readonly LaunchWorkflow $launchWorkflow) {}

    /**
     * Returns the prospect's single-use password, to show once: only its hash
     * leaves the suite-manager, and it is recorded nowhere. Null when GitHub
     * refused the request (the demo is then marked as failed).
     *
     * The mailbox's password is chosen here once, kept encrypted, and only its
     * bcrypt hash is sent: a retry sends the same password again.
     */
    public function handle(Demo $demo): ?string
    {
        $password = Str::password(16, symbols: false);

        if ($demo->mailpit_password === null) {
            $demo->update(['mailpit_password' => MailpitPassword::generate()]);
        }

        try {
            $run = $this->launchWorkflow->handle(
                Repository::ofPlatform(config()->string('demos.repository')),
                'create-demo.yml',
                inputs: $this->inputs($demo, SuiteCrmPassword::hash($password), MailpitPassword::hash((string) $demo->mailpit_password)),
            );
        } catch (SaloonException|RuntimeException $exception) {
            report($exception);

            $demo->update(['status' => DemoStatus::Failed, 'failure' => DemoFailure::Launch, 'stages' => null]);

            return null;
        }

        $demo->update([
            'status' => DemoStatus::Creating,
            'failure' => null,
            'run_id' => $run->id,
            'run_url' => $run->htmlUrl,
            'stages' => null,
            'launched_at' => now(),
            // The latest release: recorded once the demo is ready (RecordDemoVersions).
            'core_version' => null,
        ]);

        FollowDemo::dispatch($demo, $run->id)->delay(FollowDemo::INTERVAL);

        return $password;
    }

    /**
     * The inputs of create-demo.yml. The slug is sent rather than the client's
     * name, so that the address is the one shown here.
     *
     * @return array<string, string>
     */
    private function inputs(Demo $demo, string $passwordHash, string $mailpitPasswordHash): array
    {
        return [
            'client' => $demo->slug,
            'extensions' => $demo->extensionList(),
            'prospect_first_name' => (string) $demo->prospect_first_name,
            'prospect_last_name' => $demo->prospect_last_name,
            'prospect_email' => $demo->prospect_email,
            'prospect_password_hash' => $passwordHash,
            'mailpit_password_hash' => $mailpitPasswordHash,
            'logo_url' => (string) $demo->logo_url,
            'demo_data' => $demo->demo_data ? 'true' : 'false',
            'server_host' => $demo->server->host,
            'server_host_key' => $demo->server->ssh_host_key,
        ];
    }
}
