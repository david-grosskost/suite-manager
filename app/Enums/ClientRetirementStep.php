<?php

namespace App\Enums;

/**
 * The steps of « Retirer le client », in order. Each one can run again after
 * a failure without redoing what is done.
 */
enum ClientRetirementStep: string
{
    /** « Retirer le client » (retire.yml) of the client's repository: staging, production, addresses, backups. */
    case Servers = 'servers';

    /** Its deploy key removed from every server (« Autoriser une clé » of the core, mode revoke). */
    case Key = 'key';

    /** Its image on GHCR, deleted, or left to do by hand. */
    case Image = 'image';

    /** Its repository, deleted or archived. */
    case Repository = 'repository';

    /** Its rows in the suite-manager: creation, snapshot, actions, moves. */
    case Traces = 'traces';

    case Done = 'done';

    public function next(): self
    {
        $cases = self::cases();

        return $cases[array_search($this, $cases, true) + 1] ?? self::Done;
    }

    /**
     * The steps shown, Done left out.
     *
     * @return list<self>
     */
    public static function shown(): array
    {
        return [self::Servers, self::Key, self::Image, self::Repository, self::Traces];
    }

    public function label(): string
    {
        return __("clients.retire.steps.{$this->value}");
    }
}
