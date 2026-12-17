<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Deferred, Head, Link, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, watch } from 'vue';

import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { Client, ClientRelease, ClientRunLine, FromGitHub } from '@/types/clients';

const props = defineProps<{
    client: Client;
    following: boolean;
    can: { deploy: boolean; staging: boolean; extensions: boolean };
    releases?: FromGitHub<ClientRelease>;
    runs?: FromGitHub<ClientRunLine>;
}>();

// While a run launched here, or seen in GitHub, is not over, the runs are read
// again every 10 seconds (approvals included: they show as soon as given).
const inProgress = computed(
    () => props.following || (props.runs?.items.some((run) => run.in_progress) ?? false),
);
const { start, stop } = usePoll(
    10000,
    { only: ['runs', 'following'] },
    { autoStart: inProgress.value, mode: 'rest' },
);
watch(inProgress, (isInProgress) => (isInProgress ? start() : stop()));

const statusTheme: Record<ClientRunLine['status'], string> = {
    queued: 'secondary',
    waiting: 'warning',
    in_progress: 'info',
    success: 'success',
    failure: 'danger',
    cancelled: 'secondary',
    lost: 'secondary',
};

function dateTime(date: string | null): string {
    return date === null
        ? ''
        : new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}

function hostOf(url: string): string {
    return url.replace(/^https?:\/\//, '');
}
</script>

<template>
    <div>
        <Head :title="client.slug" />

        <PageContent
            :title="client.slug"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: client.slug },
            ]"
        >
            <template #actions>
                <div class="d-flex flex-wrap gap-2">
                    <Link
                        v-if="can.deploy"
                        :href="clientRoutes.deploy.create.url(client.slug)"
                        class="btn btn-primary"
                    >
                        <i class="bi bi-rocket-takeoff me-1" aria-hidden="true"></i>
                        {{ trans('clients.actions.deploy.label') }}
                    </Link>
                    <Link
                        v-if="can.staging"
                        :href="clientRoutes.staging.create.url(client.slug)"
                        class="btn btn-outline-primary"
                    >
                        <i class="bi bi-cone-striped me-1" aria-hidden="true"></i>
                        {{ trans('clients.actions.staging.label') }}
                    </Link>
                    <Link
                        v-if="can.extensions"
                        :href="clientRoutes.extensions.create.url(client.slug)"
                        class="btn btn-outline-primary"
                    >
                        <i class="bi bi-puzzle me-1" aria-hidden="true"></i>
                        {{ trans('clients.actions.extensions.label') }}
                    </Link>
                </div>
            </template>

            <div class="row">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.show.production')"
                        icon="bi-briefcase"
                        class="h-100"
                    >
                        <p v-if="client.error" class="text-danger">{{ client.error }}</p>
                        <dl class="row mb-0">
                            <dt class="col-sm-5">{{ trans('clients.fields.production') }}</dt>
                            <dd class="col-sm-7">
                                <a
                                    v-if="client.production_url"
                                    :href="client.production_url"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    {{ hostOf(client.production_url) }}
                                </a>
                                <span v-else>–</span>
                            </dd>

                            <dt class="col-sm-5">{{ trans('clients.fields.server') }}</dt>
                            <dd class="col-sm-7">
                                <template v-if="client.server">{{ client.server.name }}</template>
                                <template v-else-if="client.deploy_host">
                                    {{ client.deploy_host }}
                                    <span class="d-block text-body-secondary small">
                                        {{ trans('clients.state.unknown_server') }}
                                    </span>
                                </template>
                                <span v-else>–</span>
                            </dd>

                            <dt class="col-sm-5">{{ trans('clients.fields.deployed') }}</dt>
                            <dd class="col-sm-7">
                                <template v-if="client.deployed">
                                    <strong>{{ client.deployed.version }}</strong>
                                    <span class="text-body-secondary small ms-1">
                                        {{ dateTime(client.deployed.at) }}
                                    </span>
                                </template>
                                <span v-else class="badge text-bg-secondary">
                                    {{ trans('clients.state.never_deployed') }}
                                </span>
                            </dd>

                            <dt class="col-sm-5">{{ trans('clients.fields.release') }}</dt>
                            <dd class="col-sm-7">
                                <template v-if="client.release">
                                    {{ client.release.tag }}
                                    <span
                                        v-if="client.release.newer"
                                        class="badge text-bg-warning ms-1"
                                        :title="trans('clients.state.newer_title')"
                                    >
                                        {{ trans('clients.state.newer') }}
                                    </span>
                                </template>
                                <span v-else>{{ trans('clients.state.no_release') }}</span>
                            </dd>

                            <dt class="col-sm-5">{{ trans('clients.fields.repository') }}</dt>
                            <dd class="col-sm-7 mb-0">
                                <a :href="client.html_url" target="_blank" rel="noopener">
                                    <i class="bi bi-github me-1" aria-hidden="true"></i
                                    >{{ client.repository }}
                                </a>
                            </dd>
                        </dl>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard :title="trans('clients.show.releases')" icon="bi-tag" class="h-100">
                        <Deferred data="releases">
                            <template #fallback>
                                <div class="placeholder-glow" aria-hidden="true">
                                    <span
                                        v-for="line in 3"
                                        :key="line"
                                        class="placeholder col-12 mb-2"
                                    ></span>
                                </div>
                            </template>

                            <p v-if="releases?.error" class="text-danger mb-0">
                                {{ releases.error }}
                            </p>
                            <p v-else-if="releases?.items.length === 0" class="mb-0">
                                {{ trans('clients.show.releases_none') }}
                            </p>
                            <ul v-else class="list-unstyled mb-0">
                                <li
                                    v-for="release in releases?.items"
                                    :key="release.tag"
                                    class="mb-1"
                                >
                                    <a
                                        :href="release.html_url"
                                        target="_blank"
                                        rel="noopener"
                                        :aria-label="
                                            trans('clients.show.release_notes', {
                                                tag: release.tag,
                                            })
                                        "
                                    >
                                        {{ release.tag }}
                                    </a>
                                    <span class="text-body-secondary small ms-1">
                                        {{ dateTime(release.published_at) }}
                                    </span>
                                </li>
                            </ul>
                        </Deferred>
                    </LteCard>
                </div>

                <div class="col-12">
                    <LteCard :title="trans('clients.show.runs')" icon="bi-clock-history">
                        <Deferred data="runs">
                            <template #fallback>
                                <div class="placeholder-glow" aria-hidden="true">
                                    <span
                                        v-for="line in 4"
                                        :key="line"
                                        class="placeholder col-12 mb-2"
                                    ></span>
                                </div>
                            </template>

                            <p v-if="runs?.error" class="text-danger mb-0">{{ runs.error }}</p>
                            <p v-else-if="runs?.items.length === 0" class="mb-0">
                                {{ trans('clients.show.runs_none') }}
                            </p>
                            <div v-else class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col">
                                                {{ trans('clients.fields.action') }}
                                            </th>
                                            <th scope="col">
                                                {{ trans('clients.fields.version') }}
                                            </th>
                                            <th scope="col">
                                                {{ trans('clients.fields.status') }}
                                            </th>
                                            <th scope="col">
                                                {{ trans('clients.fields.launched_by') }}
                                            </th>
                                            <th scope="col">{{ trans('clients.fields.date') }}</th>
                                            <th scope="col">
                                                <span class="visually-hidden">GitHub</span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="run in runs?.items" :key="run.id">
                                            <td>
                                                {{ run.action_label }}
                                                <span
                                                    v-if="run.environment"
                                                    class="d-block text-body-secondary small"
                                                >
                                                    {{
                                                        trans(
                                                            `clients.environments.${run.environment}`,
                                                        )
                                                    }}
                                                </span>
                                            </td>
                                            <td>
                                                <template v-if="run.version">{{
                                                    run.version
                                                }}</template>
                                                <code v-else-if="run.extensions" class="small">
                                                    {{ run.extensions }}
                                                </code>
                                                <span v-else>–</span>
                                            </td>
                                            <td>
                                                <a
                                                    v-if="run.status === 'waiting'"
                                                    :href="run.html_url"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="badge text-bg-warning text-decoration-none"
                                                >
                                                    <i
                                                        class="bi bi-hourglass-split me-1"
                                                        aria-hidden="true"
                                                    ></i>
                                                    {{ trans('clients.show.waiting') }}
                                                </a>
                                                <span
                                                    v-else
                                                    :class="`badge text-bg-${statusTheme[run.status]}`"
                                                >
                                                    {{ run.status_label }}
                                                </span>
                                            </td>
                                            <td>
                                                {{
                                                    run.launched_by ??
                                                    trans('clients.show.from_github')
                                                }}
                                            </td>
                                            <td class="text-nowrap">
                                                {{ dateTime(run.created_at) }}
                                            </td>
                                            <td class="text-end">
                                                <a
                                                    :href="run.html_url"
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
                        </Deferred>
                    </LteCard>
                </div>
            </div>
        </PageContent>
    </div>
</template>
