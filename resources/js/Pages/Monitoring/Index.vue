<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import BackupLight from '@/Components/BackupLight.vue';
import MonitoringLight from '@/Components/MonitoringLight.vue';
import PageContent from '@/Components/PageContent.vue';
import { certificate, milliseconds, percentage } from '@/monitoring';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import monitoringRoutes from '@/routes/monitoring';
import serverRoutes from '@/routes/servers';
import type { MonitoringAlert, ServerLight, SiteLight } from '@/types/monitoring';

defineProps<{
    // Grafana's address and token are in the .env.
    configured: boolean;
    // Read less than five minutes ago, and Grafana answered last time.
    current: boolean;
    readAt: string | null;
    failure: string | null;
    grafanaUrl: string | null;
    servers: ServerLight[];
    sites: SiteLight[];
    alerts: MonitoringAlert[];
}>();

// The scheduler reads Grafana every minute: the page follows.
usePoll(60000);

const refreshing = ref(false);

function refresh(): void {
    router.post(
        monitoringRoutes.refresh.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (refreshing.value = true),
            onFinish: () => (refreshing.value = false),
        },
    );
}

function dateTime(date: string): string {
    return new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}
</script>

<template>
    <div>
        <Head :title="trans('monitoring.title')" />

        <PageContent
            :title="trans('monitoring.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('monitoring.title') },
            ]"
        >
            <template v-if="configured" #actions>
                <a
                    v-if="grafanaUrl"
                    :href="grafanaUrl"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-outline-secondary"
                    :title="trans('monitoring.open_grafana_title')"
                >
                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>
                    {{ trans('monitoring.open_grafana') }}
                </a>
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <span
                        v-if="refreshing"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                    {{ trans(refreshing ? 'monitoring.refreshing' : 'monitoring.refresh') }}
                </button>
            </template>

            <div v-if="!configured" class="alert alert-info" role="status">
                <h2 class="h6">{{ trans('monitoring.not_configured.title') }}</h2>
                <p class="mb-0">{{ trans('monitoring.not_configured.text') }}</p>
            </div>

            <template v-else>
                <p class="text-body-secondary mb-1">{{ trans('monitoring.intro') }}</p>
                <p class="small text-body-secondary" role="status">
                    {{
                        readAt
                            ? trans('monitoring.read_at', { date: dateTime(readAt) })
                            : trans('monitoring.never_read')
                    }}
                </p>

                <div v-if="!current" class="alert alert-warning" role="status">
                    <h2 class="h6">
                        <i class="bi bi-question-circle-fill me-1" aria-hidden="true"></i>
                        {{ trans('monitoring.outdated.title') }}
                    </h2>
                    <p class="mb-0">
                        <template v-if="failure">
                            {{ trans('monitoring.outdated.failure', { reason: failure }) }}
                        </template>
                        <template v-else>
                            {{ trans(`monitoring.outdated.${readAt ? 'old' : 'none'}`) }}
                        </template>
                        <template v-if="readAt">
                            {{ ' ' }}{{ trans('monitoring.outdated.values') }}
                        </template>
                    </p>
                </div>

                <LteCard
                    :title="trans('monitoring.alerts.title')"
                    icon="bi-bell"
                    class="mb-3"
                    body-class="p-0"
                >
                    <p v-if="alerts.length === 0" class="p-3 mb-0">
                        {{ trans(`monitoring.alerts.${current ? 'none' : 'none_unknown'}`) }}
                    </p>
                    <div v-else class="table-responsive">
                        <table class="table mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ trans('monitoring.alerts.severity') }}</th>
                                    <th scope="col">{{ trans('monitoring.alerts.alert') }}</th>
                                    <th scope="col">{{ trans('monitoring.alerts.since') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="alert in alerts" :key="alert.id">
                                    <td>
                                        <MonitoringLight
                                            :state="
                                                alert.severity === 'critical'
                                                    ? 'problem'
                                                    : 'warning'
                                            "
                                            :label="alert.severity_label"
                                        />
                                    </td>
                                    <td>
                                        <strong>{{ alert.summary }}</strong>
                                        <div
                                            v-if="alert.description"
                                            class="small text-body-secondary"
                                        >
                                            {{
                                                trans('monitoring.alerts.advice', {
                                                    text: alert.description,
                                                })
                                            }}
                                        </div>
                                    </td>
                                    <td class="text-nowrap">{{ dateTime(alert.started_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </LteCard>

                <LteCard
                    :title="trans('monitoring.servers.title')"
                    icon="bi-hdd-stack"
                    class="mb-3"
                    body-class="p-0"
                >
                    <p v-if="servers.length === 0" class="p-3 mb-0">
                        {{ trans('monitoring.servers.none') }}
                    </p>
                    <div v-else class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ trans('monitoring.servers.server') }}</th>
                                    <th scope="col">{{ trans('monitoring.servers.state') }}</th>
                                    <th scope="col">{{ trans('monitoring.servers.cpu') }}</th>
                                    <th scope="col">{{ trans('monitoring.servers.memory') }}</th>
                                    <th scope="col">{{ trans('monitoring.servers.disk') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="server in servers" :key="server.host">
                                    <td>
                                        <Link
                                            v-if="
                                                server.server_id !== null &&
                                                $page.props.auth.can.manage_servers
                                            "
                                            :href="serverRoutes.edit.url(server.server_id)"
                                        >
                                            {{ server.name }}
                                        </Link>
                                        <template v-else>{{ server.name }}</template>
                                        <div
                                            v-if="server.server_id === null"
                                            class="small text-body-secondary"
                                        >
                                            {{ trans('monitoring.servers.unknown_server') }}
                                        </div>
                                    </td>
                                    <td>
                                        <MonitoringLight
                                            :state="server.state"
                                            :label="server.label"
                                        />
                                    </td>
                                    <td>{{ percentage(server.cpu) }}</td>
                                    <td>{{ percentage(server.memory) }}</td>
                                    <td>{{ percentage(server.disk) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </LteCard>

                <LteCard
                    :title="trans('monitoring.sites.title')"
                    icon="bi-globe"
                    class="mb-3"
                    body-class="p-0"
                >
                    <p v-if="sites.length === 0" class="p-3 mb-0">
                        {{ trans('monitoring.sites.none') }}
                    </p>
                    <div v-else class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ trans('monitoring.sites.site') }}</th>
                                    <th scope="col">{{ trans('monitoring.sites.state') }}</th>
                                    <th scope="col">{{ trans('monitoring.sites.address') }}</th>
                                    <th scope="col">{{ trans('monitoring.sites.duration') }}</th>
                                    <th scope="col">
                                        {{ trans('monitoring.sites.certificate') }}
                                    </th>
                                    <th scope="col">{{ trans('monitoring.sites.backup') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="site in sites"
                                    :key="`${site.client_slug ?? site.name} ${site.address} ${site.server}`"
                                >
                                    <td>
                                        <Link
                                            v-if="
                                                site.client_slug !== null &&
                                                $page.props.auth.can.view_clients
                                            "
                                            :href="clientRoutes.show.url(site.client_slug)"
                                        >
                                            {{ site.name }}
                                        </Link>
                                        <template v-else>{{ site.name }}</template>
                                        <div
                                            v-if="
                                                site.client_slug === null &&
                                                site.name !== site.address
                                            "
                                            class="small text-body-secondary"
                                        >
                                            {{ trans('monitoring.sites.unknown_client') }}
                                        </div>
                                    </td>
                                    <td>
                                        <MonitoringLight :state="site.state" :label="site.label" />
                                    </td>
                                    <td>
                                        <a
                                            v-if="site.address"
                                            :href="`https://${site.address}`"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            {{ site.address }}
                                        </a>
                                        <span v-else>–</span>
                                    </td>
                                    <td>{{ milliseconds(site.duration_ms) }}</td>
                                    <td>{{ certificate(site.certificate_days) }}</td>
                                    <td>
                                        <BackupLight
                                            v-if="site.backup"
                                            :state="site.backup.state"
                                            :label="site.backup.label"
                                        />
                                        <span v-else>–</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </LteCard>
            </template>
        </PageContent>
    </div>
</template>
