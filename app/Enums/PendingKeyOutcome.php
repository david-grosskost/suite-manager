<?php

namespace App\Enums;

/**
 * What SettlePendingKey found: in every case, the pending key may be erased.
 */
enum PendingKeyOutcome: string
{
    /** No key was waiting. */
    case None = 'none';

    /** Its authorization never succeeded: DEPLOY_SSH_KEY keeps the old key. */
    case NotAuthorized = 'not_authorized';

    /** The servers accept it: now in DEPLOY_SSH_KEY. */
    case Written = 'written';

    /** A later move already put a newer key in DEPLOY_SSH_KEY: left as it is. */
    case Superseded = 'superseded';

    public function wasAuthorized(): bool
    {
        return $this === self::Written || $this === self::Superseded;
    }
}
