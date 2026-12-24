<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Head, Link } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed } from 'vue';

import PageContent from '@/Components/PageContent.vue';
import StandbyServerChoice from '@/Components/StandbyServerChoice.vue';
import StandbySetupCard from '@/Components/StandbySetupCard.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import monitoringRoutes from '@/routes/monitoring';
import serverRoutes from '@/routes/servers';
import type { HostingMonitoring, StandbyLink, StandbyLinkState } from '@/types/hosting';
import type { ProviderOption } from '@/types/servers';

const props = defineProps<{
    links: StandbyLink[];
    servers: ProviderOption[];
    /** Null without monitoring.view. */
    monitoring: HostingMonitoring | null;
}>();

// An icon and a text always go with the colour.
const looks: Record<StandbyLinkState, { theme: string; icon: string }> = {
    'in-place': { theme: 'success', icon: 'bi-check-circle-fill' },
    'to-do': { theme: 'warning', icon: 'bi-tools' },
    none: { theme: 'danger', icon: 'bi-exclamation-triangle-fill' },
    unknown: { theme: 'secondary', icon: 'bi-question-circle-fill' },
};

const toSetUp = computed(() => props.links.filter((link) => link.steps.length > 0));

const exceptions = computed(() =>
    props.links.flatMap((link) => link.exceptions.map((exception) => ({ ...exception, link }))),
);

// Why nothing can be checked on the servers, if so.
const blind = computed(() => {
    if (!props.monitoring || (props.monitoring.configured && props.monitoring.current)) {
        return null;
    }

    return props.monitoring.configured ? 'blind_outdated' : 'blind_not_configured';
});
</script>

<template>
    <div>
        <Head :title="trans('hosting.title')" />

        <PageContent
            :title="trans('hosting.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('hosting.title') },
            ]"
        >
            <div v-if="blind" class="alert alert-info" role="status">
                {{ trans(`hosting.links.${blind}`) }}
            </div>

            <LteCard :title="trans('hosting.links.title')" icon="bi-shield-check" class="mb-3">
                <p class="mb-1">{{ trans('hosting.links.intro') }}</p>
                <p class="mb-1">
                    <strong>{{ trans('hosting.links.only_recorded') }}</strong>
                </p>
                <p>{{ trans('hosting.links.old_copies') }}</p>

                <p v-if="links.length === 0" class="mb-0">{{ trans('hosting.links.empty') }}</p>
                <div v-else class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('hosting.links.server') }}</th>
                                <th scope="col">{{ trans('hosting.links.chosen') }}</th>
                                <th scope="col">{{ trans('hosting.links.used') }}</th>
                                <th scope="col">{{ trans('hosting.links.state') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="link in links" :key="link.server.id">
                                <td>
                                    <Link :href="serverRoutes.edit.url(link.server.id)">
                                        {{ link.server.name }}
                                    </Link>
                                    <div class="small text-body-secondary">
                                        {{
                                            transChoice(
                                                'hosting.links.productions',
                                                link.productions,
                                            )
                                        }}
                                    </div>
                                </td>
                                <td><StandbyServerChoice :link="link" :servers="servers" /></td>
                                <td>
                                    {{
                                        link.used ??
                                        trans(
                                            `hosting.links.${link.state === 'unknown' ? 'unknown' : 'none'}`,
                                        )
                                    }}
                                    <div v-if="link.used_detail" class="small text-body-secondary">
                                        {{ link.used_detail }}
                                    </div>
                                </td>
                                <td>
                                    <span :class="`badge text-bg-${looks[link.state].theme}`">
                                        <i
                                            :class="`bi ${looks[link.state].icon} me-1`"
                                            aria-hidden="true"
                                        ></i>
                                        {{ link.label }}
                                    </span>
                                    <div v-if="link.unprotected" class="small text-danger mt-1">
                                        {{ trans('hosting.links.unprotected') }}
                                    </div>
                                    <div v-else-if="!link.chosen" class="small mt-1">
                                        {{ trans('hosting.links.choose_used') }}
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </LteCard>

            <StandbySetupCard v-for="link in toSetUp" :key="link.server.id" :link="link" />

            <LteCard
                :title="trans('hosting.exceptions.title')"
                icon="bi-signpost-split"
                class="mb-3"
            >
                <p v-if="exceptions.length === 0" class="mb-0">
                    {{
                        trans(
                            `hosting.exceptions.${links.some((link) => link.state === 'unknown') ? 'unknown' : 'none'}`,
                        )
                    }}
                </p>
                <template v-else>
                    <p>{{ trans('hosting.exceptions.intro') }}</p>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ trans('hosting.exceptions.client') }}</th>
                                    <th scope="col">{{ trans('hosting.exceptions.server') }}</th>
                                    <th scope="col">{{ trans('hosting.exceptions.expected') }}</th>
                                    <th scope="col">{{ trans('hosting.exceptions.kept_on') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="exception in exceptions"
                                    :key="`${exception.link.server.id}-${exception.slug}`"
                                >
                                    <td>
                                        <Link
                                            v-if="
                                                exception.known && $page.props.auth.can.view_clients
                                            "
                                            :href="clientRoutes.show.url(exception.slug)"
                                        >
                                            {{ exception.name }}
                                        </Link>
                                        <template v-else>{{ exception.name }}</template>
                                    </td>
                                    <td>{{ exception.link.server.name }}</td>
                                    <td>{{ exception.link.used }}</td>
                                    <td>{{ exception.kept_on }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </LteCard>

            <LteCard
                v-if="monitoring"
                :title="trans('hosting.monitoring.title')"
                icon="bi-activity"
            >
                <p v-if="!monitoring.configured" class="mb-0">
                    {{ trans('hosting.monitoring.not_configured') }}
                </p>
                <template v-else>
                    <p v-if="monitoring.grafana_url">
                        <strong>{{ trans('hosting.monitoring.grafana') }}</strong>
                        {{ ' ' }}
                        <a :href="monitoring.grafana_url" target="_blank" rel="noopener">{{
                            monitoring.grafana_url
                        }}</a>
                    </p>
                    <p v-if="!monitoring.current">{{ trans('hosting.monitoring.outdated') }}</p>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ trans('hosting.monitoring.server') }}</th>
                                    <th scope="col">{{ trans('hosting.monitoring.measures') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="server in monitoring.servers" :key="server.name">
                                    <td>{{ server.name }}</td>
                                    <td>
                                        {{ trans(`hosting.monitoring.${server.measures}`) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <Link :href="monitoringRoutes.index.url()">
                        {{ trans('hosting.monitoring.details') }}
                    </Link>
                </template>
            </LteCard>
        </PageContent>
    </div>
</template>
