<?php

namespace App\Http\Requests\Monitoring;

use App\Support\Monitoring\AlertReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A call of Grafana (its webhook contact point): the alerts of one group.
 * Whoever sends it has the secret (VerifyGrafanaSecret).
 */
final class GrafanaCallRequest extends FormRequest
{
    public const int MAX_ALERTS = 100;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'alerts' => ['required', 'array', 'list', 'max:'.self::MAX_ALERTS],
            'alerts.*' => ['required', 'array'],
            'alerts.*.status' => ['required', 'string', 'in:firing,resolved'],
            'alerts.*.fingerprint' => ['required', 'string', 'regex:/^[0-9a-f]{1,64}$/'],
            'alerts.*.startsAt' => ['required', 'string', 'date'],
            'alerts.*.endsAt' => ['nullable', 'string', 'max:40'],
            'alerts.*.labels' => ['required', 'array'],
            'alerts.*.labels.alertname' => ['required', 'string'],
            'alerts.*.annotations' => ['nullable', 'array'],
        ];
    }

    /**
     * The alerts of the call. One without a severity we know (a rule added by
     * hand in Grafana) is left out.
     *
     * @return list<AlertReport>
     */
    public function reports(): array
    {
        /** @var list<array<mixed>> $alerts */
        $alerts = $this->input('alerts');

        return array_values(array_filter(array_map(AlertReport::fromGrafana(...), $alerts)));
    }
}
