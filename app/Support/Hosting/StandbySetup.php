<?php

namespace App\Support\Hosting;

use App\Models\Server;
use App\Support\KebabCase;

/**
 * What a person does to link a server to its standby server: the commands of
 * docs/secours.md (« Mise en place ») in the server repository, filled in. The
 * suite-manager runs none of them. The password of the copies goes from one
 * server to the other by hand and is never shown here.
 */
final readonly class StandbySetup
{
    public function __construct(
        private Server $server,
        private Server $standby,
    ) {}

    /**
     * The name the server gives itself (hostname -s): the first part of its
     * address, else its name in the suite-manager.
     */
    public function sender(): string
    {
        return filter_var($this->server->host, FILTER_VALIDATE_IP) !== false
            ? KebabCase::from($this->server->name)
            : explode('.', mb_strtolower($this->server->host))[0];
    }

    /**
     * @return list<array{key: string, server: string, setting: string|null, commands: list<string>}>
     */
    public function steps(): array
    {
        return [
            [
                'key' => 'prepare',
                'server' => $this->server->name,
                'setting' => "STANDBY_HOST={$this->standby->host}",
                'commands' => [self::command('init')],
            ],
            [
                'key' => 'authorize',
                'server' => $this->standby->name,
                'setting' => null,
                'commands' => [self::command("authorize FROM={$this->sender()}")],
            ],
            [
                'key' => 'copy',
                'server' => $this->server->name,
                'setting' => null,
                'commands' => [self::command('init'), self::command('run'), self::command('schedule')],
            ],
            [
                'key' => 'alert',
                'server' => $this->server->name,
                'setting' => null,
                'commands' => [self::command('alert')],
            ],
        ];
    }

    /**
     * Complete: it can be pasted from any folder.
     */
    private static function command(string $command): string
    {
        return "cd /srv/server && make standby@{$command}";
    }
}
