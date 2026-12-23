<?php

namespace App\Http\Middleware;

use App\Support\Monitoring\MonitoringSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets Grafana's calls in: they carry the secret of the .env (Authorization:
 * Bearer …), compared in constant time. No secret in the .env: nobody gets in.
 */
final class VerifyGrafanaSecret
{
    public function __construct(private readonly MonitoringSettings $settings) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = $this->settings->webhookSecret();

        abort_unless($secret !== null && hash_equals($secret, (string) $request->bearerToken()), 401);

        return $next($request);
    }
}
