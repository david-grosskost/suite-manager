<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { router, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';

import clientRoutes from '@/routes/clients';
import type { ClientScanStatus, ClientSecurityDetails } from '@/types/clients';

// The « Sécurité » tab: the last valid scan of the image in production, what
// to do about it, and the latest scans. Vulnerabilities are described by
// texts from outside: always shown as text, never as HTML.
const props = defineProps<{
    slug: string;
    security: ClientSecurityDetails;
    deployedVersion: string | null;
    canScan: boolean;
}>();

// A scan at work is read again until it is over.
const { start, stop } = usePoll(
    10000,
    { only: ['security'] },
    { autoStart: props.security.scanning, mode: 'rest' },
);
watch(
    () => props.security.scanning,
    (isScanning) => (isScanning ? start() : stop()),
);

const sending = ref(false);

function scan(): void {
    router.post(
        clientRoutes.scan.store.url(props.slug),
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
        },
    );
}

const statusTheme: Record<ClientScanStatus, string> = {
    running: 'info',
    clean: 'success',
    critical: 'danger',
    failed: 'secondary',
    lost: 'secondary',
};

function dateTime(date: string | null): string {
    return date === null
        ? ''
        : new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}
</script>

<template>
    <div class="col-12 d-grid gap-3">
        <LteCard :title="trans('clients.scans.result')" icon="bi-shield-check">
            <template v-if="canScan" #tools>
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="sending || security.scanning || security.refusal !== null"
                    @click="scan"
                >
                    <span
                        v-if="security.scanning"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-search me-1" aria-hidden="true"></i>
                    {{
                        trans(
                            security.scanning
                                ? 'clients.scans.status.running'
                                : 'clients.scans.scan',
                        )
                    }}
                </button>
            </template>

            <p v-if="security.refusal" class="text-body-secondary">{{ security.refusal }}</p>
            <div v-if="security.scanning" class="alert alert-info" role="status">
                {{ trans('clients.scans.scanning') }}
            </div>
            <div v-if="security.failure" class="alert alert-secondary">
                {{
                    trans('clients.scans.last_failed', {
                        date: dateTime(security.failure.at),
                        reason: security.failure.reason,
                    })
                }}
            </div>

            <p v-if="!security.result" class="mb-0">{{ trans('clients.scans.no_result') }}</p>
            <template v-else>
                <div v-if="security.result.outdated" class="alert alert-warning">
                    {{
                        trans('clients.scans.outdated', {
                            scanned: security.result.version,
                            deployed: deployedVersion ?? '',
                        })
                    }}
                </div>
                <div v-if="security.result.old" class="alert alert-warning">
                    {{ trans('clients.scans.old') }}
                </div>

                <p>
                    <span
                        :class="`badge text-bg-${security.result.critical.length ? 'danger' : 'success'} me-2`"
                    >
                        <i
                            :class="`bi ${security.result.critical.length ? 'bi-shield-exclamation' : 'bi-shield-check'} me-1`"
                            aria-hidden="true"
                        ></i>
                        {{
                            trans(
                                security.result.critical.length
                                    ? 'clients.scans.status.critical'
                                    : 'clients.scans.status.clean',
                            )
                        }}
                    </span>
                    {{
                        trans('clients.scans.scanned', {
                            version: security.result.version,
                            date: dateTime(security.result.scanned_at),
                        })
                    }}
                </p>

                <div v-if="security.result.critical.length" class="alert alert-danger">
                    <strong>{{ trans('clients.scans.todo_title') }}</strong>
                    {{ trans('clients.scans.todo') }}
                </div>

                <div class="table-responsive">
                    <table class="table table-sm w-auto">
                        <caption>
                            {{
                                trans('clients.scans.totals_help')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('clients.scans.fields.where') }}</th>
                                <th scope="col" class="text-end">
                                    {{ trans('clients.scans.fields.critical') }}
                                </th>
                                <th scope="col" class="text-end">
                                    {{ trans('clients.scans.fields.high') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="where in ['os', 'libraries'] as const" :key="where">
                                <th scope="row" class="fw-normal">
                                    {{ trans(`clients.scans.where.${where}`) }}
                                </th>
                                <td class="text-end">{{ security.result[where].critical }}</td>
                                <td class="text-end">{{ security.result[where].high }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="form-text">{{ trans('clients.scans.libraries_help') }}</p>

                <div v-if="security.result.critical.length" class="table-responsive">
                    <h3 class="h6">{{ trans('clients.scans.critical_list') }}</h3>
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('clients.scans.fields.id') }}</th>
                                <th scope="col">{{ trans('clients.scans.fields.package') }}</th>
                                <th scope="col">{{ trans('clients.scans.fields.installed') }}</th>
                                <th scope="col">{{ trans('clients.scans.fields.fixed') }}</th>
                                <th scope="col">{{ trans('clients.scans.fields.title') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(flaw, index) in security.result.critical" :key="index">
                                <td class="text-nowrap">
                                    <a
                                        v-if="flaw.url"
                                        :href="flaw.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        >{{ flaw.id }}</a
                                    >
                                    <template v-else>{{ flaw.id }}</template>
                                </td>
                                <td>{{ flaw.package }}</td>
                                <td>{{ flaw.installed }}</td>
                                <td>{{ flaw.fixed }}</td>
                                <td>{{ flaw.title }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </LteCard>

        <LteCard :title="trans('clients.scans.history')" icon="bi-clock-history">
            <p v-if="security.history.length === 0" class="mb-0">
                {{ trans('clients.scans.light.never') }}
            </p>
            <div v-else class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">{{ trans('clients.fields.date') }}</th>
                            <th scope="col">{{ trans('clients.fields.version') }}</th>
                            <th scope="col">{{ trans('clients.scans.fields.verdict') }}</th>
                            <th scope="col">{{ trans('clients.scans.fields.launched_by') }}</th>
                            <th scope="col"><span class="visually-hidden">GitHub</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="line in security.history" :key="line.id">
                            <td class="text-nowrap">{{ dateTime(line.created_at) }}</td>
                            <td>{{ line.version }}</td>
                            <td>
                                <span :class="`badge text-bg-${statusTheme[line.status]}`">
                                    {{ line.status_label }}
                                </span>
                                <span v-if="line.reason" class="d-block form-text mt-0">
                                    {{ line.reason }}
                                </span>
                            </td>
                            <td>{{ line.launched_by ?? trans('clients.scans.automatic') }}</td>
                            <td class="text-end">
                                <a
                                    v-if="line.html_url"
                                    :href="line.html_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-outline-secondary btn-sm"
                                    :aria-label="trans('clients.show.run_open')"
                                    :title="trans('clients.show.run_open')"
                                >
                                    <i class="bi bi-github" aria-hidden="true"></i>
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </LteCard>
    </div>
</template>
