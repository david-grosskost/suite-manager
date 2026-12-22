<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A pending deploy key must not be erased yet: the servers accept it, or may
 * still do, and it is not in DEPLOY_SSH_KEY. Its message, in French, says why.
 */
final class PendingKeyKept extends RuntimeException {}
