<?php

namespace App\Enums;

/**
 * The steps of a client's move to other servers, in order. Each one can be
 * run again after a failure without redoing what is done; Production and
 * Staging pass at once when that instance does not move.
 */
enum ClientMoveStep: string
{
    /** The client's deploy key, authorized on the new servers (« Autoriser une clé » of the core). */
    case Key = 'key';

    /** Their host keys, added to DEPLOY_KNOWN_HOSTS. */
    case KnownHosts = 'known_hosts';

    /** « Déménager » of the production, then its DEPLOY_HOST. */
    case Production = 'production';

    /** « Déménager » of the staging, then its DEPLOY_HOST. */
    case Staging = 'staging';

    case Done = 'done';

    public function next(): self
    {
        $cases = self::cases();

        return $cases[array_search($this, $cases, true) + 1] ?? self::Done;
    }

    public function label(): string
    {
        return __("clients.move.steps.{$this->value}");
    }
}
