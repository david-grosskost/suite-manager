<?php

namespace App\Support;

use App\Models\Demo;
use App\Support\Clients\ClientState;

/**
 * « Installer en local »: the command a person copies into Git Bash on their
 * own computer, to get a client's production, or a demo, with its data (make
 * app@install DATA=prod or DATA=demo of the devkit). The suite-manager runs
 * nothing there: the copy itself is a GitHub workflow, recorded in Actions.
 * Every value put in the command is checked first: it is pasted in a shell.
 */
final class LocalInstall
{
    /**
     * Where the projects live, resolved by the shell the command is pasted in:
     * each computer has its own folder (SUITECRM_PROJECTS), ~/projects by default.
     */
    public const string PROJECTS_DIR = '${SUITECRM_PROJECTS:-$HOME/projects}';

    private const string NAME = '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';

    private const string TAG = '/^v?\d+\.\d+\.\d+$/';

    private const string HOST = '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/';

    private const string HOST_KEY = '/^(ssh-ed25519|ecdsa-sha2-nistp(256|384|521)|ssh-rsa) [A-Za-z0-9+\/]+={0,3}$/';

    /**
     * A client: its repository, on the version deployed in production (the
     * local code is the production's), then a copy of the production. Null
     * when a value could not go in a command.
     *
     * @return array{repository: string, version: string|null, command: string, uninstall: string}|null
     */
    public static function forClient(ClientState $client): ?array
    {
        $version = $client->deployedVersion !== null && preg_match(self::TAG, $client->deployedVersion) === 1
            ? $client->deployedVersion
            : null;

        // Unknown version: main, which the copy's workflow runs from anyway.
        $checkout = $version === null
            ? 'git checkout main && git pull --ff-only'
            : "git fetch --tags && git checkout {$version}";

        return self::command($client->repository, $checkout, 'make app@install DATA=prod', $version);
    }

    /**
     * A demo: the core, then a copy of the demo from its server.
     *
     * @return array{repository: string, version: string|null, command: string, uninstall: string}|null
     */
    public static function forDemo(Demo $demo): ?array
    {
        $host = $demo->server->host;
        $hostKey = $demo->server->ssh_host_key;

        if (preg_match(self::NAME, $demo->slug) !== 1 || preg_match(self::HOST, $host) !== 1 || preg_match(self::HOST_KEY, $hostKey) !== 1) {
            return null;
        }

        return self::command(
            config()->string('demos.repository'),
            'git checkout main && git pull --ff-only',
            "make app@install DATA=demo DEMO={$demo->slug} DEMO_HOST={$host} DEMO_HOST_KEY=\"{$hostKey}\"",
            null,
        );
    }

    /**
     * Clone the repository with gh when it is not there yet, go to the right
     * version, then install. A folder of that name that is not a Git repository
     * is left as it is: gh refuses to clone over it, and the command stops.
     *
     * @return array{repository: string, version: string|null, command: string, uninstall: string}|null
     */
    private static function command(string $repository, string $checkout, string $install, ?string $version): ?array
    {
        $owner = config()->string('services.github.owner');

        if (preg_match(self::NAME, $owner) !== 1 || preg_match(self::NAME, $repository) !== 1) {
            return null;
        }

        $projects = self::PROJECTS_DIR;

        return [
            'repository' => "{$owner}/{$repository}",
            'version' => $version,
            'command' => "mkdir -p \"{$projects}\" && cd \"{$projects}\""
                ." && { [ -d {$repository}/.git ] || gh repo clone {$owner}/{$repository}; }"
                ." && cd {$repository} && {$checkout} && {$install}",
            'uninstall' => "cd \"{$projects}/{$repository}\" && make app@uninstall",
        ];
    }
}
