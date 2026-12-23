<?php

namespace App\Support\Monitoring;

use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Throwable;

/**
 * Why Grafana could not be read, in words that can be shown: never the token,
 * nor an address or an answer copied from the exception.
 */
final class GrafanaFailure
{
    public static function reason(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof RequestException && in_array($exception->getStatus(), [401, 403], true) => __('monitoring.failures.refused', ['status' => $exception->getStatus()]),
            $exception instanceof RequestException => __('monitoring.failures.status', ['status' => $exception->getStatus()]),
            $exception instanceof FatalRequestException => __('monitoring.failures.silent'),
            default => __('monitoring.failures.unreadable'),
        };
    }
}
