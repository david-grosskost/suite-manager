<?php

namespace App\Enums;

/**
 * The steps that turn a ready demo into a client's production, in order. Each
 * one can be run again after a failure without redoing what is done.
 */
enum ClientStep: string
{
    /** Create suitecrm-client-<slug> from the template. */
    case Repository = 'repository';
    /** Its rules, environments, variables and secrets. */
    case Settings = 'settings';
    /** Its deploy key, authorized on the servers. */
    case Key = 'key';
    /** « Initialiser le client » and its pull request. */
    case Init = 'init';
    /** Its first release, 1.0.0: its delivery. */
    case Release = 'release';
    /** « Passer en prod ». */
    case Promote = 'promote';
    /** The client's production runs. */
    case Done = 'done';

    /**
     * The steps to go through, Done excluded.
     *
     * @return list<self>
     */
    public static function path(): array
    {
        return [self::Repository, self::Settings, self::Key, self::Init, self::Release, self::Promote];
    }

    /**
     * Whether there is something to run: every step but Done.
     */
    public function isImplemented(): bool
    {
        return $this !== self::Done;
    }

    public function next(): self
    {
        $cases = self::cases();

        return $cases[array_search($this, $cases, true) + 1] ?? self::Done;
    }

    public function label(): string
    {
        return __("clients.creation.steps.{$this->value}");
    }
}
