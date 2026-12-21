<?php

namespace App\Support\Clients;

use App\Models\Server;

/**
 * The lines of a DEPLOY_KNOWN_HOSTS variable, « <host> <key type> <key> »,
 * by host (lower case). A line the suite-manager adds for a server is also
 * the sign that the client's deploy key is authorized there: it writes both
 * together, at the creation of a client and at its moves.
 */
final readonly class KnownHosts
{
    /**
     * @param  array<string, string>  $lines  host => its line
     */
    private function __construct(private array $lines) {}

    public static function parse(string $value): self
    {
        $lines = [];

        foreach (preg_split('/\R/', $value) ?: [] as $line) {
            $line = trim($line);
            $host = strtok($line, ' ');

            if ($line !== '' && $host !== false) {
                $lines[mb_strtolower($host)] = $line;
            }
        }

        return new self($lines);
    }

    /**
     * The known_hosts line of a recorded server.
     */
    public static function lineOf(Server $server): string
    {
        return "{$server->host} ".trim($server->ssh_host_key);
    }

    public function has(Server $server): bool
    {
        return isset($this->lines[mb_strtolower($server->host)]);
    }

    /**
     * With these servers' lines added (or replaced).
     *
     * @param  list<Server>  $servers
     */
    public function with(array $servers): self
    {
        $lines = $this->lines;

        foreach ($servers as $server) {
            $lines[mb_strtolower($server->host)] = self::lineOf($server);
        }

        return new self($lines);
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        return array_values($this->lines);
    }

    public function toString(): string
    {
        return implode("\n", $this->lines);
    }
}
