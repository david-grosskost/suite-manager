<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An action is already running on this client and environment: another one
 * would run over it.
 */
final class ClientBusy extends RuntimeException {}
