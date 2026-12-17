<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A step of a client's creation cannot go on without a person: a value is
 * missing (the OVH key, a server's host key…). Its message, in French, says
 * what to do; the step is not tried again on its own.
 */
final class ClientStepFailed extends RuntimeException {}
