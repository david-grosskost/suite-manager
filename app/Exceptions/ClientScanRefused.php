<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A client whose image cannot be scanned now; the message says why, in words
 * for the page.
 */
final class ClientScanRefused extends RuntimeException {}
