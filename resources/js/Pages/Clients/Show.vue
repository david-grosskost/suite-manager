<script setup lang="ts">
import { LteCard, LteTabs } from '@adminlte/vue';
import { Deferred, Head, Link, router, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import ClientBackupsTab from '@/Components/ClientBackupsTab.vue';
import ClientMoveCard from '@/Components/ClientMoveCard.vue';
import ClientMoveModal from '@/Components/ClientMoveModal.vue';
import ClientRetireModal from '@/Components/ClientRetireModal.vue';
import ClientStandbyCard from '@/Components/ClientStandbyCard.vue';
import ClientSecurityTab from '@/Components/ClientSecurityTab.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import FormTab from '@/Components/FormTab.vue';
import LocalInstallModal from '@/Components/LocalInstallModal.vue';
import MonitoringClientCard from '@/Components/MonitoringClientCard.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type {
    Client,
    ClientMailSettings,
    ClientMove,
    ClientMoveOptions,
    ClientPromotion,
    ClientRelease,
    ClientRetireTargets,
    ClientRunLine,
    ClientSecurityDetails,
    ClientStandby,
    FromGitHub,
    LocalInstall,
} from '@/types/clients';
import type { ClientBackups, SiteLight } from '@/types/monitoring';

const props = defineProps<{
    client: Client;
    following: boolean;
    can: {
        deploy: boolean;
        staging: boolean;
        extensions: boolean;
        mail: boolean;
        standby: boolean;
        move: boolean;
        local_install: boolean;
        retire: boolean;
        scan: boolean;
    };
    security: ClientSecurityDetails;
    // Null without monitoring.view.
    monitoring: SiteLight | null;
    backups: ClientBackups | null;
    // « Retirer le client » (null without clients.retire), and one under way.
    retireTargets: ClientRetireTargets | null;
    retirementId: number | null;
    // « Installer en local » (null without local-install, or when it could not be prepared).
    localInstall: LocalInstall | null;
    // The latest move, and what a new one offers (null without clients.move).
    move: ClientMove | null;
    moveOptions: ClientMoveOptions | null;
    promotion: ClientPromotion | null;
    // Read from GitHub after the page (items: [] when it could not be).
    mail?: { items: ClientMailSettings | []; error: string | null } | null;
    standby?: { items: ClientStandby | []; error: string | null } | null;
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
    { only: ['runs', 'following', 'move', 'client'] },
    { autoStart: inProgress.value, mode: 'rest' },
);
watch(inProgress, (isInProgress) => {
    if (isInProgress) {
        start();
    } else {
        stop();

        // A deployment that ends may have applied the standby setting.
        if (props.backups) {
            router.reload({ only: ['standby', 'backups'] });
        }
    }
});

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

const moving = ref(false);
const installingLocally = ref(false);
const retiring = ref(false);

const mailSettings = computed<ClientMailSettings | null>(() =>
    props.mail && !Array.isArray(props.mail.items) ? props.mail.items : null,
);

// « Déployer la version en prod » after a change of the e-mail server or of the
// standby copy: the version deployed again (lot 2's action), else the latest release.
const redeployTag = computed(
    () => props.client.deployed?.version ?? props.client.release?.tag ?? null,
);
const confirmingRedeploy = ref(false);
const redeployFor = ref<'mail' | 'standby'>('mail');
const redeploying = ref(false);

function askRedeploy(setting: 'mail' | 'standby'): void {
    redeployFor.value = setting;
    confirmingRedeploy.value = true;
}

function redeploy(): void {
    if (redeployTag.value === null) {
        return;
    }

    router.post(
        clientRoutes.deploy.store.url(props.client.slug),
        { tag: redeployTag.value, environment: 'production' },
        {
            onStart: () => (redeploying.value = true),
            onFinish: () => {
                redeploying.value = false;
                confirmingRedeploy.value = false;
            },
        },
    );
}

// A version not yet in production (same rule as the list).
const availableTag = computed(() => {
    const release = props.client.release;

    return release !== null && (release.newer || props.client.deployed === null)
        ? release.tag
        : null;
});

function hostOf(url: string): string {
    return url.replace(/^https?:\/\//, '');
}
</script>

<template>
    <div>
        <Head :title="client.name" />

        <PageContent
            :title="client.name"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: client.name },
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
                    <button
                        v-if="can.local_install"
                        type="button"
                        class="btn btn-outline-secondary"
                        @click="installingLocally = true"
                    >
                        <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                        {{ trans('local_install.button') }}
                    </button>
                    <button
                        v-if="can.retire && retireTargets && !retirementId"
                        type="button"
                        class="btn btn-danger"
                        @click="retiring = true"
                    >
                        <i class="bi bi-trash3 me-1" aria-hidden="true"></i>
                        {{ trans('clients.retire.button') }}
                    </button>
                </div>
            </template>

            <div
                v-if="retirementId"
                class="alert alert-danger d-flex flex-wrap gap-2 align-items-center"
            >
                <span>{{ trans('clients.retire.under_way') }}</span>
                <Link
                    v-if="can.retire"
                    :href="clientRoutes.retirements.show.url(retirementId)"
                    class="btn btn-sm btn-outline-danger"
                >
                    {{ trans('clients.retire.follow') }}
                </Link>
            </div>

            <LteCard
                v-if="promotion"
                :title="trans('clients.creation.done.title')"
                icon="bi-stars"
                class="mb-3"
            >
                <p>
                    {{
                        trans('clients.creation.done.text', {
                            name: client.name,
                            date: dateTime(promotion.at),
                        })
                    }}
                    <a
                        v-if="client.production_url"
                        :href="client.production_url"
                        target="_blank"
                        rel="noopener"
                    >
                        {{ hostOf(client.production_url) }}
                    </a>
                </p>
                <template v-if="promotion.server && promotion.path">
                    <p class="mb-1">
                        {{ trans('clients.creation.done.admin', { server: promotion.server }) }}
                    </p>
                    <pre
                        class="bg-body-tertiary p-2 small"
                    ><code>sudo grep ADMIN_PASSWORD {{ promotion.path }}</code></pre>
                </template>
                <p class="mb-1">
                    {{ trans(`clients.creation.done.${can.mail ? 'mail' : 'support'}`) }}
                </p>
                <p v-if="promotion.demo" class="mb-0 text-body-secondary">
                    {{ trans('clients.creation.done.demo', { demo: promotion.demo }) }}
                </p>
            </LteCard>

            <LteTabs class="framed-tabs">
                <FormTab
                    id="general"
                    :title="trans('common.form.general_tab')"
                    icon="bi-info-circle"
                >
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

                                <dt class="col-sm-5">{{ trans('clients.fields.version') }}</dt>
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
                                    <span
                                        v-if="availableTag"
                                        class="d-block small fst-italic"
                                        :title="trans('clients.state.available_title')"
                                    >
                                        {{
                                            trans('clients.state.available', { tag: availableTag })
                                        }}
                                    </span>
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
                        <LteCard
                            :title="trans('clients.show.hosting')"
                            icon="bi-hdd-network"
                            class="h-100"
                        >
                            <template v-if="can.move && moveOptions" #tools>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm"
                                    :disabled="following"
                                    @click="moving = true"
                                >
                                    <i class="bi bi-truck me-1" aria-hidden="true"></i>
                                    {{ trans('clients.move.button') }}
                                </button>
                            </template>
                            <dl class="row mb-0">
                                <dt class="col-sm-5">
                                    {{ trans('clients.show.production_server') }}
                                </dt>
                                <dd class="col-sm-7">
                                    <template v-if="client.server">{{
                                        client.server.name
                                    }}</template>
                                    <template v-else-if="client.deploy_host">
                                        {{ client.deploy_host }}
                                        <span class="d-block text-body-secondary small">
                                            {{ trans('clients.state.unknown_server') }}
                                        </span>
                                    </template>
                                    <span v-else>–</span>
                                </dd>

                                <dt class="col-sm-5">{{ trans('clients.show.standby_server') }}</dt>
                                <dd class="col-sm-7">
                                    <template v-if="client.standby_server">
                                        {{ client.standby_server.name }}
                                    </template>
                                    <span v-else class="text-body-secondary">
                                        {{ trans('clients.show.standby_none') }}
                                    </span>
                                </dd>

                                <dt class="col-sm-5">{{ trans('clients.show.staging_server') }}</dt>
                                <dd class="col-sm-7 mb-0">
                                    <template v-if="client.staging?.server">
                                        {{ client.staging.server.name }}
                                    </template>
                                    <template v-else-if="client.staging">
                                        {{ client.staging.host }}
                                        <span class="d-block text-body-secondary small">
                                            {{ trans('clients.state.unknown_server') }}
                                        </span>
                                    </template>
                                    <span v-else class="text-body-secondary">
                                        {{ trans('clients.show.no_staging') }}
                                    </span>
                                </dd>
                            </dl>
                        </LteCard>
                    </div>

                    <div v-if="monitoring" class="col-lg-6">
                        <MonitoringClientCard :light="monitoring" />
                    </div>

                    <div v-if="move" class="col-lg-6">
                        <ClientMoveCard :move="move" :can-move="can.move" />
                    </div>

                    <div v-if="can.mail" class="col-lg-6">
                        <LteCard
                            :title="trans('clients.mail.title')"
                            icon="bi-envelope"
                            class="h-100"
                        >
                            <Deferred data="mail">
                                <template #fallback>
                                    <p class="placeholder-glow mb-0">
                                        <span class="placeholder col-8"></span>
                                    </p>
                                </template>
                                <p v-if="mail?.error" class="text-danger">{{ mail.error }}</p>
                                <p v-else-if="!mailSettings?.host">
                                    {{ trans('clients.mail.none') }}
                                </p>
                                <dl v-else class="row mb-2">
                                    <dt class="col-sm-5">
                                        {{ trans('clients.mail.fields.host') }}
                                    </dt>
                                    <dd class="col-sm-7">
                                        {{ mailSettings.host }}:{{ mailSettings.port }} ({{
                                            trans(`clients.mail.security.${mailSettings.security}`)
                                        }})
                                    </dd>
                                    <dt class="col-sm-5">
                                        {{ trans('clients.mail.fields.user') }}
                                    </dt>
                                    <dd class="col-sm-7">{{ mailSettings.user ?? '–' }}</dd>
                                    <dt class="col-sm-5">
                                        {{ trans('clients.mail.fields.from_address') }}
                                    </dt>
                                    <dd class="col-sm-7">
                                        {{ mailSettings.from_name ?? '' }}
                                        &lt;{{ mailSettings.from_address }}&gt;
                                    </dd>
                                    <dt class="col-sm-5">
                                        {{ trans('clients.mail.fields.password') }}
                                    </dt>
                                    <dd class="col-sm-7">
                                        {{
                                            mailSettings.password_set_at
                                                ? trans('clients.mail.password_set', {
                                                      date: dateTime(mailSettings.password_set_at),
                                                  })
                                                : trans('clients.mail.password_none')
                                        }}
                                    </dd>
                                </dl>
                                <p class="form-text">{{ trans('clients.mail.next_deploy') }}</p>
                                <div class="d-flex flex-wrap gap-2">
                                    <Link
                                        :href="clientRoutes.mail.edit.url(client.slug)"
                                        class="btn btn-outline-primary"
                                    >
                                        <i class="bi bi-pencil me-1" aria-hidden="true"></i>
                                        {{ trans('clients.mail.edit') }}
                                    </Link>
                                    <button
                                        v-if="can.deploy && redeployTag"
                                        type="button"
                                        class="btn btn-outline-secondary"
                                        @click="askRedeploy('mail')"
                                    >
                                        <i class="bi bi-rocket-takeoff me-1" aria-hidden="true"></i>
                                        {{ trans('clients.mail.deploy') }}
                                    </button>
                                </div>
                            </Deferred>
                        </LteCard>
                    </div>
                </FormTab>

                <FormTab
                    v-if="backups"
                    id="backups"
                    :title="trans('monitoring.backups.title')"
                    icon="bi-archive"
                >
                    <ClientBackupsTab :backups="backups">
                        <template #setting>
                            <ClientStandbyCard
                                :slug="client.slug"
                                :applied="backups.standby_applied"
                                :standby="standby"
                                :can-edit="can.standby"
                                :can-redeploy="can.deploy && redeployTag !== null"
                                @redeploy="askRedeploy('standby')"
                            />
                        </template>
                    </ClientBackupsTab>
                </FormTab>

                <FormTab id="security" :title="trans('clients.scans.tab')" icon="bi-shield-check">
                    <ClientSecurityTab
                        :slug="client.slug"
                        :security="security"
                        :deployed-version="client.deployed?.version ?? null"
                        :can-scan="can.scan"
                    />
                </FormTab>

                <FormTab
                    id="history"
                    :title="trans('clients.show.history_tab')"
                    icon="bi-clock-history"
                >
                    <div class="col-lg-8">
                        <LteCard
                            :title="trans('clients.show.runs')"
                            icon="bi-clock-history"
                            class="h-100"
                        >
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
                                                <th scope="col">
                                                    {{ trans('clients.fields.date') }}
                                                </th>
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
                                                        <i
                                                            class="bi bi-github"
                                                            aria-hidden="true"
                                                        ></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </Deferred>
                        </LteCard>
                    </div>
                    <div class="col-lg-4">
                        <LteCard
                            :title="trans('clients.show.releases')"
                            icon="bi-tag"
                            class="h-100"
                        >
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
                </FormTab>
            </LteTabs>
        </PageContent>

        <ClientMoveModal v-if="can.move && moveOptions" v-model="moving" :options="moveOptions" />
        <ClientRetireModal
            v-if="can.retire && retireTargets"
            v-model="retiring"
            :targets="retireTargets"
        />
        <LocalInstallModal
            v-if="can.local_install"
            v-model="installingLocally"
            kind="client"
            :name="client.name"
            :install="localInstall"
        />

        <ConfirmModal
            :open="confirmingRedeploy"
            :title="trans('clients.mail.deploy_confirm_title', { tag: redeployTag ?? '' })"
            :text="trans(`clients.${redeployFor}.deploy_confirm_text`)"
            :processing="redeploying"
            @close="confirmingRedeploy = false"
            @confirm="redeploy"
        />
    </div>
</template>
