<?php

namespace App\Support\GitHub;

use Saloon\Exceptions\Request\RequestException;
use Throwable;

/**
 * Why something failed on GitHub, in words that can be shown and logged: the
 * status and GitHub's own message, never a request body (it may hold an
 * encrypted secret) nor a token.
 */
final class GitHubFailure
{
    public static function reason(Throwable $exception): string
    {
        if ($exception instanceof RequestException) {
            $message = $exception->getResponse()->json('message');

            return __('repositories.errors.github', [
                'status' => $exception->getStatus(),
                'message' => is_string($message) ? $message : ($exception->getStatusMessage() ?? ''),
            ]);
        }

        return __('repositories.errors.other', ['message' => $exception->getMessage()]);
    }
}
