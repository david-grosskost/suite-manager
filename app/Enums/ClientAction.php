<?php

namespace App\Enums;

/**
 * What the suite-manager launches on a client's repository: one workflow
 * each, with the permission it needs.
 */
enum ClientAction: string
{
    /** deploy.yml, from a tag, to production or staging. */
    case Deploy = 'deploy';

    /** staging.yml, from main: the staging, with a copy of the production or not. */
    case Staging = 'staging';

    /** extensions.yml, from main: extensions installed on production or staging. */
    case Extensions = 'extensions';

    /** move.yml, from main: production or staging moved to another server (MoveClient launches it). */
    case Move = 'move';

    /** retire.yml, from main: the client removed from the servers (RetireClient launches it). */
    case Retire = 'retire';

    /**
     * The workflow's file name in .github/workflows.
     */
    public function workflow(): string
    {
        return match ($this) {
            self::Deploy => 'deploy.yml',
            self::Staging => 'staging.yml',
            self::Extensions => 'extensions.yml',
            self::Move => 'move.yml',
            self::Retire => 'retire.yml',
        };
    }

    /**
     * The action whose workflow is at this path (.github/workflows/…), if any.
     */
    public static function fromWorkflowPath(string $path): ?self
    {
        foreach (self::cases() as $action) {
            if (basename($path) === $action->workflow()) {
                return $action;
            }
        }

        return null;
    }

    public function permission(): PermissionName
    {
        return match ($this) {
            self::Deploy => PermissionName::DeployClients,
            self::Staging => PermissionName::RefreshClientStaging,
            self::Extensions => PermissionName::InstallClientExtensions,
            self::Move => PermissionName::MoveClients,
            self::Retire => PermissionName::RetireClients,
        };
    }

    /**
     * The action's name shown to people.
     */
    public function label(): string
    {
        return __("clients.actions.{$this->value}.label");
    }
}
