<?php

namespace App\Support\Servers;

/**
 * What is installed on a server: its demos (whatever their state), the
 * clients' stagings and productions. A server holding anything cannot be
 * deleted; neither can one when the clients could not be read in GitHub
 * (a production there could not be seen).
 */
final readonly class ServerInstallations
{
    /**
     * @param  list<Installation>  $demos
     * @param  list<Installation>  $stagings
     * @param  list<Installation>  $productions
     * @param  string|null  $clientsUnreadable  why the clients could not be read in GitHub
     */
    public function __construct(
        public array $demos = [],
        public array $stagings = [],
        public array $productions = [],
        public ?string $clientsUnreadable = null,
    ) {}

    public function count(): int
    {
        return count($this->demos) + count($this->stagings) + count($this->productions);
    }

    /**
     * Whether the server can be deleted: nothing installed, as far as GitHub tells.
     */
    public function isEmpty(): bool
    {
        return $this->count() === 0 && $this->clientsUnreadable === null;
    }

    /**
     * Why the server cannot be deleted: « 2 démos et 1 production installées »;
     * null when it can.
     */
    public function blockReason(): ?string
    {
        $parts = array_values(array_filter([
            $this->part('demos', count($this->demos)),
            $this->part('stagings', count($this->stagings)),
            $this->part('productions', count($this->productions)),
        ]));

        if ($parts !== []) {
            $last = array_pop($parts);
            $list = $parts === [] ? $last : implode(', ', $parts).' '.__('servers.installations.and').' '.$last;

            return trans_choice('servers.installations.installed', $this->count(), ['list' => $list]);
        }

        return $this->unreadableMessage();
    }

    /**
     * The installations for the server's page, by block.
     *
     * @return array{demos: list<array{name: string, url: string, state: string, href: string}>, stagings: list<array{name: string, url: string, state: string, href: string}>, productions: list<array{name: string, url: string, state: string, href: string}>, count: int, error: string|null}
     */
    public function toArray(): array
    {
        return [
            'demos' => self::rows($this->demos),
            'stagings' => self::rows($this->stagings),
            'productions' => self::rows($this->productions),
            'count' => $this->count(),
            'error' => $this->unreadableMessage(),
        ];
    }

    /**
     * @param  list<Installation>  $installations
     * @return list<array{name: string, url: string, state: string, href: string}>
     */
    private static function rows(array $installations): array
    {
        return array_map(fn (Installation $installation): array => $installation->toArray(), $installations);
    }

    private function unreadableMessage(): ?string
    {
        if ($this->clientsUnreadable === null) {
            return null;
        }

        $message = __('servers.installations.unreadable', ['reason' => $this->clientsUnreadable]);

        return is_string($message) ? $message : null;
    }

    private function part(string $kind, int $count): ?string
    {
        return $count > 0 ? trans_choice("servers.installations.counts.{$kind}", $count) : null;
    }
}
