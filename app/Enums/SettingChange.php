<?php

namespace App\Enums;

/**
 * What a synchronisation did, or would do in a dry run, to one setting of a
 * repository (the App's Client ID variable, the App's key secret).
 */
enum SettingChange: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
    /** A secret cannot be read back: it is written again each time. */
    case Written = 'written';

    /**
     * Shown in the pages and the command: what was done, or what would be done.
     */
    public function label(bool $planned = false): string
    {
        return __(($planned ? 'repositories.planned.' : 'repositories.changes.').$this->value);
    }
}
