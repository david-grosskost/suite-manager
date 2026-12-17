<?php

namespace App\Console\Commands;

use App\Actions\Servers\CheckServerReachability;
use App\Models\Server;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Checks that every server in service answers on its SSH port: a silent one
 * is no longer offered for a new demo. Run every 5 minutes by the scheduler
 * in production.
 */
#[Signature('servers:check-reachability')]
#[Description('Check that the servers in service answer on their SSH port')]
final class CheckServerReachabilityCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CheckServerReachability $checkReachability): int
    {
        $answers = Server::query()
            ->whereNull('retired_at')
            ->orderBy('name')
            ->get()
            ->map(fn (Server $server): array => ['server' => $server, 'answer' => $checkReachability->handle($server)])
            ->all();

        if ($answers !== []) {
            $this->table(
                [__('servers.reachability.server'), __('servers.fields.host'), __('servers.reachability.answer')],
                array_map(fn (array $checked): array => [
                    $checked['server']->name,
                    $checked['server']->host,
                    __("servers.reachability.answers.{$checked['answer']->value}"),
                ], $answers),
            );
        }

        $this->components->info(__('servers.reachability.summary', [
            'count' => count($answers),
            'silent' => count(array_filter($answers, fn (array $checked): bool => ! $checked['answer']->answered())),
        ]));

        return self::SUCCESS;
    }
}
