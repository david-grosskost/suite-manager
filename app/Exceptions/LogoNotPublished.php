<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The client's logo could not be sent to the assets repository.
 */
final class LogoNotPublished extends RuntimeException {}
