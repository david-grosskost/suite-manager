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

// The backups are made on the servers' nights: always the hour of Paris.
export function parisDateTime(date: string): string {
    return new Date(date).toLocaleString('fr-FR', {
        dateStyle: 'short',
        timeStyle: 'short',
        timeZone: 'Europe/Paris',
    });
}

export function bytes(size: number | null): string {
    if (size === null) {
        return '–';
    }

    const units = ['o', 'Ko', 'Mo', 'Go', 'To'];
    const power = size < 1 ? 0 : Math.min(Math.floor(Math.log2(size) / 10), units.length - 1);

    return `${(size / 1024 ** power).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} ${units[power]}`;
}
