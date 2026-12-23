import { trans, transChoice } from 'laravel-vue-i18n';

// The measures of the monitoring, written in French; « – » without one.

export function percentage(ratio: number | null): string {
    return ratio === null
        ? '–'
        : ratio.toLocaleString('fr-FR', { style: 'percent', maximumFractionDigits: 0 });
}

export function milliseconds(duration: number | null): string {
    return duration === null
        ? '–'
        : trans('monitoring.sites.milliseconds', { count: duration.toLocaleString('fr-FR') });
}

export function certificate(days: number | null): string {
    if (days === null) {
        return '–';
    }

    return days < 0
        ? trans('monitoring.sites.certificate_expired')
        : transChoice('monitoring.sites.certificate_days', days, { count: String(days) });
}
