<?php

namespace App\Enums;

/**
 * The light of a client's nightly backup, or of its standby copy. Unknown
 * whenever nothing recent is known of it: never « à jour » by default.
 */
enum BackupState: string
{
    case Ok = 'ok';
    /** No backup yet, and none is due: a production that has just arrived. */
    case Pending = 'pending';
    case Late = 'late';
    case Missing = 'missing';
    case Unknown = 'unknown';
    /** No copy, on purpose. */
    case Disabled = 'disabled';

    public function label(): string
    {
        return __("monitoring.backups.states.{$this->value}");
    }

    /**
     * The more serious of the two.
     */
    public function worst(self $other): self
    {
        return $this->gravity() >= $other->gravity() ? $this : $other;
    }

    private function gravity(): int
    {
        return match ($this) {
            self::Missing => 5,
            self::Late => 4,
            self::Unknown => 3,
            self::Pending => 2,
            self::Ok => 1,
            self::Disabled => 0,
        };
    }
}
