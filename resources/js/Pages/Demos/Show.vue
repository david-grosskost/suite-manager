<script setup lang="ts">
import { LteCard, LteTabs } from '@adminlte/vue';
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import DeleteDemoModal from '@/Components/DeleteDemoModal.vue';
import DemoDataCard from '@/Components/DemoDataCard.vue';
import DemoExtensionsModal from '@/Components/DemoExtensionsModal.vue';
import DetailField from '@/Components/DetailField.vue';
import ForgetDemoModal from '@/Components/ForgetDemoModal.vue';
import FormTab from '@/Components/FormTab.vue';
import LocalInstallModal from '@/Components/LocalInstallModal.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import demoRoutes from '@/routes/demos';
import { type Demo, type DemoStageStatus, demoStatusTheme } from '@/types/demos';
import type { LocalInstall } from '@/types/clients';
import type { ExtensionOption } from '@/types/extensions';

const props = defineProps<{
    demo: Demo;
    // « Ajouter des extensions »: the catalogue (those it has are shown installed).
    extensionOptions: ExtensionOption[];
    // « Installer en local », for a ready demo (null otherwise).
    localInstall: LocalInstall | null;
}>();

// Received once, when the demo is launched: kept in this page only, so that the
// refreshes below do not erase it. Reloading the page loses it, on purpose.
const page = usePage();
const password = ref(page.flash.prospect_password ?? null);

// A new password asked from this page arrives the same way.
watch(
    () => page.flash.prospect_password,
    (newPassword) => {
        if (newPassword) {
            password.value = newPassword;
        }
    },
);

const demoToDelete = ref<Demo | null>(null);
const demoToForget = ref<Demo | null>(null);

const inProgress = computed(() =>
    ['creating', 'configuring', 'adding_extensions', 'updating', 'deleting'].includes(
        props.demo.status,
    ),
);

// The steps of the creation mean nothing once the deletion is asked.
const isDeletion = computed(
    () => props.demo.status === 'deleting' || props.demo.failure === 'deletion',
);

// After a failed deletion, the same button launches it again.
const deleteLabel = computed(() =>
    props.demo.failure === 'deletion' ? 'demos.delete.retry' : 'demos.delete.action',
);

// No credentials to hand over while the demo failed or goes away.
const hasCredentials = computed(() =>
    ['creating', 'configuring', 'adding_extensions', 'updating', 'ready'].includes(
        props.demo.status,
    ),
);

// The page follows the creation, or the deletion, until its end. A deleted demo
// is no longer found: back to the list.
const { start, stop } = usePoll(
    3000,
    {
        only: ['demo', 'extensionOptions'],
        onHttpException: (response) => {
            if (response.status === 404) {
                router.visit(demoRoutes.index.url());
                return false;
            }
        },
    },
    { autoStart: inProgress.value, mode: 'rest' },
);
watch(inProgress, (isInProgress) => (isInProgress ? start() : stop()));

interface Step {
    key: string;
    status: DemoStageStatus;
    detail: string;
}

function time(date: string): string {
    return new Date(date).toLocaleTimeString('fr-FR');
}

function duration(startedAt: string, completedAt: string): string {
    const seconds = Math.round((Date.parse(completedAt) - Date.parse(startedAt)) / 1000);

    return seconds < 60
        ? trans('demos.duration.seconds', { seconds: String(seconds) })
        : trans('demos.duration.minutes', {
              minutes: String(Math.floor(seconds / 60)),
              seconds: String(seconds % 60),
          });
}

// The request, the stages of the workflow, then the demo itself.
const steps = computed<Step[]>(() => {
    const { demo } = props;
    const launchedAt = demo.failure === 'launch' ? null : demo.launched_at;

    return [
        {
            key: 'request',
            status: launchedAt ? 'done' : 'failed',
            detail: launchedAt ? time(launchedAt) : trans('demos.stage_status.failed'),
        },
        ...demo.stages.map((stage) => ({
            key: stage.name,
            status: stage.status,
            detail:
                stage.status === 'done' && stage.started_at && stage.completed_at
                    ? duration(stage.started_at, stage.completed_at)
                    : trans(`demos.stage_status.${stage.status}`),
        })),
        { key: 'ready', status: demo.status === 'ready' ? 'done' : 'pending', detail: '' },
    ];
});

const stepIcons: Record<DemoStageStatus, string> = {
    pending: 'bi-circle text-body-tertiary',
    running: '',
    done: 'bi-check-circle-fill text-success',
    failed: 'bi-x-circle-fill text-danger',
};

const copied = ref(false);

async function copyPassword(): Promise<void> {
    if (password.value) {
        await navigator.clipboard.writeText(password.value);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    }
}

// The mailbox's password is asked for each time it is shown or copied (each
// time is written in the log), and forgotten once hidden.
const mailboxPassword = ref<string | null>(null);
const mailboxBusy = ref(false);
const mailboxError = ref(false);
const mailboxCopied = ref(false);

async function fetchMailboxPassword(): Promise<string | null> {
    mailboxBusy.value = true;
    mailboxError.value = false;

    try {
        const response = await fetch(demoRoutes.mailboxPassword.url(props.demo.id), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        // Session over: the reload leads to the sign-in page.
        if (response.status === 401 || response.status === 419) {
            window.location.reload();
            return null;
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        return ((await response.json()) as { password: string }).password;
    } catch {
        mailboxError.value = true;
        return null;
    } finally {
        mailboxBusy.value = false;
    }
}

async function toggleMailboxPassword(): Promise<void> {
    mailboxPassword.value = mailboxPassword.value === null ? await fetchMailboxPassword() : null;
}

async function copyMailboxPassword(): Promise<void> {
    const value = await fetchMailboxPassword();

    if (value !== null) {
        await navigator.clipboard.writeText(value);
        mailboxCopied.value = true;
        setTimeout(() => (mailboxCopied.value = false), 2000);
    }
}

// A new single-use password for the prospect, confirmed first.
const confirmingRenewal = ref(false);
const renewing = ref(false);

function renewPassword(): void {
    router.post(
        demoRoutes.prospectPassword.url(props.demo.id),
        {},
        {
            onStart: () => (renewing.value = true),
            onFinish: () => {
                renewing.value = false;
                confirmingRenewal.value = false;
            },
        },
    );
}

// « Mettre à jour » to the latest version of the core, confirmed first.
const confirmingUpdate = ref(false);
const updating = ref(false);

function update(): void {
    router.post(
        demoRoutes.update.url(props.demo.id),
        {},
        {
            onStart: () => (updating.value = true),
            onFinish: () => {
                updating.value = false;
                confirmingUpdate.value = false;
            },
        },
    );
}

const retrying = ref(false);

const addingExtensions = ref(false);
const installingLocally = ref(false);
const retryingExtensions = ref(false);

function retryExtensions(): void {
    router.post(
        demoRoutes.extensions.retry.url(props.demo.id),
        {},
        {
            onStart: () => (retryingExtensions.value = true),
            onFinish: () => (retryingExtensions.value = false),
        },
    );
}

function retry(): void {
    router.post(
        demoRoutes.retry.url(props.demo.id),
        {},
        {
            onStart: () => (retrying.value = true),
            onFinish: () => (retrying.value = false),
        },
    );
}
</script>

<template>
    <div>
        <Head :title="demo.client_name" />

        <PageContent
            :title="demo.client_name"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('demos.index.title'), href: demoRoutes.index.url() },
                { label: demo.client_name },
            ]"
        >
            <template #actions>
                <Link :href="demoRoutes.index.url()" class="btn btn-outline-secondary">
                    {{ trans('common.form.back') }}
                </Link>
                <button
                    v-if="demo.can.delete"
                    type="button"
                    class="btn btn-outline-danger"
                    @click="demoToDelete = demo"
                >
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>
                    {{ trans(deleteLabel) }}
                </button>
                <button
                    v-if="demo.can.forget"
                    type="button"
                    class="btn btn-outline-danger"
                    @click="demoToForget = demo"
                >
                    <i class="bi bi-x-lg me-1" aria-hidden="true"></i>
                    {{ trans('demos.show.forget') }}
                </button>
                <button
                    v-if="demo.can.local_install"
                    type="button"
                    class="btn btn-outline-secondary"
                    @click="installingLocally = true"
                >
                    <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                    {{ trans('local_install.button') }}
                </button>
                <Link
                    v-if="demo.can.promote"
                    :href="clientRoutes.create.url(demo.id)"
                    class="btn btn-success"
                >
                    <i class="bi bi-rocket-takeoff me-1" aria-hidden="true"></i>
                    {{ trans('clients.creation.title') }}
                </Link>
                <button
                    v-if="demo.can.retry"
                    type="button"
                    class="btn btn-primary"
                    :disabled="retrying"
                    @click="retry"
                >
                    <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
                    {{ trans('demos.show.retry') }}
                </button>
                <button
                    v-if="demo.can.update && demo.available_version"
                    type="button"
                    class="btn btn-outline-primary"
                    @click="confirmingUpdate = true"
                >
                    <i class="bi bi-arrow-up-circle me-1" aria-hidden="true"></i>
                    {{ trans('demos.update.action', { version: demo.available_version }) }}
                </button>
                <a
                    v-if="demo.status === 'ready'"
                    :href="`https://${demo.host}`"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-primary"
                >
                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>
                    {{ trans('demos.show.open') }}
                </a>
            </template>

            <div v-if="demo.failure" class="alert alert-danger" role="alert">
                {{ trans(`demos.failure.${demo.failure}`) }}
                <a
                    v-if="
                        (isDeletion || ['extensions', 'update'].includes(demo.failure)) &&
                        demo.run_url
                    "
                    :href="demo.run_url"
                    target="_blank"
                    rel="noopener"
                    class="alert-link ms-1"
                >
                    {{ trans('demos.show.run') }}
                </a>
            </div>

            <div v-if="demo.promoted_at" class="alert alert-success" role="status">
                <i class="bi bi-stars me-1" aria-hidden="true"></i>
                {{
                    trans('demos.show.promoted', {
                        date: new Date(demo.promoted_at).toLocaleDateString('fr-FR'),
                    })
                }}
            </div>

            <div v-if="demo.status === 'configuring'" class="alert alert-info" role="status">
                <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                {{ trans('demos.show.configuring') }}
            </div>

            <div v-if="demo.status === 'adding_extensions'" class="alert alert-info" role="status">
                <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                {{ trans('demos.extensions.in_progress') }}
                <a
                    v-if="demo.run_url"
                    :href="demo.run_url"
                    target="_blank"
                    rel="noopener"
                    class="alert-link ms-1"
                >
                    {{ trans('demos.show.run') }}
                </a>
            </div>

            <div v-if="demo.status === 'updating'" class="alert alert-info" role="status">
                <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                {{ trans('demos.update.in_progress', { version: demo.pending_version ?? '' }) }}
                <a
                    v-if="demo.run_url"
                    :href="demo.run_url"
                    target="_blank"
                    rel="noopener"
                    class="alert-link ms-1"
                >
                    {{ trans('demos.show.run') }}
                </a>
            </div>

            <div v-if="demo.status === 'missing'" class="alert alert-warning" role="status">
                {{ trans('demos.show.missing') }}
            </div>

            <div v-if="demo.status === 'deleting'" class="alert alert-secondary" role="status">
                <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                {{ trans('demos.delete.in_progress') }}
                <a
                    v-if="isDeletion && demo.run_url"
                    :href="demo.run_url"
                    target="_blank"
                    rel="noopener"
                    class="alert-link ms-1"
                >
                    {{ trans('demos.show.run') }}
                </a>
            </div>

            <LteTabs class="framed-tabs">
                <FormTab
                    id="general"
                    :title="trans('common.form.general_tab')"
                    icon="bi-info-circle"
                >
                    <div
                        class="d-flex flex-column gap-3"
                        :class="isDeletion ? 'col-12' : 'col-lg-6'"
                    >
                        <LteCard :title="trans('demos.show.demo')" icon="bi-window">
                            <p v-if="demo.status === 'creating'">
                                {{ trans('demos.show.credentials_pending') }}
                            </p>
                            <dl class="row mb-0">
                                <DetailField class="col-12" :label="trans('demos.show.address')">
                                    <a
                                        v-if="demo.status === 'ready'"
                                        :href="`https://${demo.host}`"
                                        target="_blank"
                                        rel="noopener"
                                        >https://{{ demo.host }}</a
                                    >
                                    <template v-else>https://{{ demo.host }}</template>
                                </DetailField>
                                <template v-if="hasCredentials">
                                    <DetailField
                                        class="col-md-6"
                                        :label="trans('demos.show.login')"
                                    >
                                        {{ demo.prospect.login }}
                                    </DetailField>
                                    <DetailField
                                        class="col-md-6"
                                        :label="trans('demos.show.password')"
                                    >
                                        <span
                                            v-if="password"
                                            class="d-inline-flex align-items-center flex-wrap gap-2"
                                        >
                                            <code class="fs-6">{{ password }}</code>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary"
                                                @click="copyPassword"
                                            >
                                                {{
                                                    trans(
                                                        copied
                                                            ? 'demos.show.copied'
                                                            : 'demos.show.copy',
                                                    )
                                                }}
                                            </button>
                                        </span>
                                        <button
                                            v-else-if="demo.can.renew_prospect_password"
                                            type="button"
                                            class="btn btn-sm btn-outline-primary"
                                            @click="confirmingRenewal = true"
                                        >
                                            <i class="bi bi-key me-1" aria-hidden="true"></i>
                                            {{ trans('demos.show.renew_password') }}
                                        </button>
                                        <span v-else class="text-body-secondary">
                                            {{ trans('demos.show.password_gone') }}
                                        </span>
                                    </DetailField>
                                </template>
                            </dl>
                            <div v-if="password" class="alert alert-warning mb-0">
                                {{ trans('demos.show.password_once') }}
                            </div>
                        </LteCard>

                        <LteCard
                            :title="trans('demos.show.contact')"
                            icon="bi-person"
                            class="flex-grow-1"
                        >
                            {{ demo.prospect.name }}<br />{{ demo.prospect.email }}
                        </LteCard>
                    </div>

                    <div v-if="!isDeletion" class="col-lg-6">
                        <LteCard
                            :title="trans('demos.show.installation')"
                            icon="bi-list-check"
                            class="h-100"
                        >
                            <template #tools>
                                <span
                                    :class="`badge text-bg-${demoStatusTheme[demo.status]}`"
                                    role="status"
                                >
                                    {{ trans(`demos.status.${demo.status}`) }}
                                </span>
                            </template>

                            <ol class="list-unstyled mb-0">
                                <li v-for="step in steps" :key="step.key" class="d-flex gap-3 mb-3">
                                    <span class="step-icon">
                                        <span
                                            v-if="step.status === 'running'"
                                            class="spinner-border spinner-border-sm text-primary"
                                            aria-hidden="true"
                                        ></span>
                                        <i
                                            v-else
                                            :class="`bi ${stepIcons[step.status]}`"
                                            aria-hidden="true"
                                        ></i>
                                    </span>
                                    <div
                                        :class="{
                                            'text-body-secondary': step.status === 'pending',
                                        }"
                                    >
                                        <strong>{{ trans(`demos.stages.${step.key}`) }}</strong>
                                        <div v-if="step.detail" class="small text-body-secondary">
                                            {{ step.detail }}
                                        </div>
                                    </div>
                                </li>
                            </ol>

                            <p v-if="demo.status === 'creating'" class="form-text">
                                {{ trans('demos.show.background') }}
                            </p>
                            <a
                                v-if="demo.run_url"
                                :href="demo.run_url"
                                target="_blank"
                                rel="noopener"
                            >
                                {{ trans('demos.show.run') }}
                            </a>
                        </LteCard>
                    </div>

                    <div v-if="demo.status === 'ready'" class="col-lg-6">
                        <LteCard
                            :title="trans('demos.show.mailbox')"
                            icon="bi-envelope"
                            class="h-100"
                        >
                            <template #tools>
                                <a
                                    :href="demo.mailbox.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-outline-primary"
                                >
                                    <i class="bi bi-envelope-open me-1" aria-hidden="true"></i>
                                    {{ trans('demos.show.mailbox_open') }}
                                </a>
                            </template>

                            <p class="text-body-secondary">
                                {{ trans('demos.show.mailbox_intro') }}
                            </p>
                            <dl class="row mb-n3">
                                <DetailField
                                    class="col-12"
                                    :label="trans('demos.show.mailbox_address')"
                                >
                                    <a :href="demo.mailbox.url" target="_blank" rel="noopener">{{
                                        demo.mailbox.url
                                    }}</a>
                                </DetailField>
                                <DetailField
                                    class="col-md-4"
                                    :label="trans('demos.show.mailbox_login')"
                                >
                                    <code class="fs-6">{{ demo.mailbox.login }}</code>
                                </DetailField>
                                <DetailField
                                    class="col-md-8"
                                    :label="trans('demos.show.mailbox_password')"
                                >
                                    <span
                                        v-if="demo.mailbox.password_known"
                                        class="d-inline-flex align-items-center flex-wrap gap-2"
                                    >
                                        <code class="fs-6">{{
                                            mailboxPassword ?? '••••-••••-••••-••••'
                                        }}</code>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary"
                                            :disabled="mailboxBusy"
                                            @click="toggleMailboxPassword"
                                        >
                                            <i
                                                :class="`bi ${mailboxPassword === null ? 'bi-eye' : 'bi-eye-slash'} me-1`"
                                                aria-hidden="true"
                                            ></i>
                                            {{
                                                trans(
                                                    mailboxPassword === null
                                                        ? 'demos.show.mailbox_show'
                                                        : 'demos.show.mailbox_hide',
                                                )
                                            }}
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary"
                                            :disabled="mailboxBusy"
                                            @click="copyMailboxPassword"
                                        >
                                            <i class="bi bi-clipboard me-1" aria-hidden="true"></i>
                                            {{
                                                trans(
                                                    mailboxCopied
                                                        ? 'demos.show.mailbox_copied'
                                                        : 'demos.show.mailbox_copy',
                                                )
                                            }}
                                        </button>
                                    </span>
                                    <span v-else class="text-body-secondary">
                                        {{ trans('demos.show.mailbox_password_on_server') }}
                                    </span>
                                    <div v-if="mailboxError" class="text-danger small mt-1">
                                        {{ trans('demos.show.mailbox_error') }}
                                    </div>
                                </DetailField>
                            </dl>
                        </LteCard>
                    </div>
                </FormTab>

                <FormTab id="technical" :title="trans('common.form.technical_tab')" icon="bi-gear">
                    <!-- Hosting and data on the left, extensions on the right (as in the form). -->
                    <div class="col-lg-6 d-flex flex-column gap-3">
                        <LteCard :title="trans('demos.show.hosting')" icon="bi-hdd-stack">
                            <dl class="row mb-n3">
                                <DetailField class="col-12" :label="trans('demos.fields.server')">
                                    {{ demo.server }}
                                </DetailField>
                                <DetailField
                                    class="col-12"
                                    :label="trans('demos.update.version')"
                                >
                                    <template v-if="demo.core_version">
                                        v{{ demo.core_version }}
                                        <span
                                            v-if="demo.available_version"
                                            class="badge text-bg-info ms-1"
                                        >
                                            {{
                                                trans('demos.update.available_to', {
                                                    version: demo.available_version,
                                                })
                                            }}
                                        </span>
                                    </template>
                                    <span v-else class="text-body-secondary">
                                        {{ trans('demos.update.version_unknown') }}
                                    </span>
                                </DetailField>
                            </dl>
                        </LteCard>

                        <DemoDataCard
                            :model-value="demo.demo_data"
                            :database-url="
                                demo.can.open_database ? demoRoutes.database.url(demo.id) : null
                            "
                            class="flex-grow-1"
                        />
                    </div>

                    <div class="col-lg-6">
                        <LteCard
                            :title="trans('demos.show.extensions')"
                            icon="bi-puzzle"
                            class="h-100"
                        >
                            <template v-if="demo.can.add_extensions" #tools>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary"
                                    @click="addingExtensions = true"
                                >
                                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                                    {{ trans('demos.extensions.add') }}
                                </button>
                            </template>

                            <ul v-if="demo.extensions.length" class="mb-0 ps-3">
                                <li v-for="extension in demo.extensions" :key="extension">
                                    {{ extension }}
                                </li>
                            </ul>
                            <template v-else>{{ trans('demos.show.no_extension') }}</template>

                            <div v-if="demo.pending_extensions.length" class="mt-3">
                                <p class="fw-semibold mb-1">
                                    {{
                                        trans(
                                            demo.status === 'adding_extensions'
                                                ? 'demos.extensions.pending'
                                                : 'demos.extensions.to_retry',
                                        )
                                    }}
                                </p>
                                <ul class="mb-2 ps-3 text-body-secondary">
                                    <li
                                        v-for="extension in demo.pending_extensions"
                                        :key="extension"
                                    >
                                        {{ extension }}
                                    </li>
                                </ul>
                                <button
                                    v-if="demo.can.retry_extensions"
                                    type="button"
                                    class="btn btn-sm btn-primary"
                                    :disabled="retryingExtensions"
                                    @click="retryExtensions"
                                >
                                    <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
                                    {{ trans('demos.extensions.retry') }}
                                </button>
                            </div>
                        </LteCard>
                    </div>
                </FormTab>
            </LteTabs>
        </PageContent>

        <DeleteDemoModal v-model="demoToDelete" />
        <ForgetDemoModal v-model="demoToForget" />
        <LocalInstallModal
            v-if="demo.can.local_install"
            v-model="installingLocally"
            kind="demo"
            :name="demo.client_name"
            :install="localInstall"
        />
        <DemoExtensionsModal
            v-if="demo.can.add_extensions"
            v-model="addingExtensions"
            :demo="demo"
            :extensions="extensionOptions"
        />
        <ConfirmModal
            :open="confirmingRenewal"
            :title="trans('demos.show.renew_password_question', { name: demo.client_name })"
            :text="trans('demos.show.renew_password_consequence')"
            :processing="renewing"
            @close="confirmingRenewal = false"
            @confirm="renewPassword"
        />
        <ConfirmModal
            :open="confirmingUpdate"
            :title="
                trans('demos.update.question', {
                    name: demo.client_name,
                    version: demo.available_version ?? '',
                })
            "
            :text="trans('demos.update.consequence')"
            :processing="updating"
            @close="confirmingUpdate = false"
            @confirm="update"
        />
    </div>
</template>

<style scoped>
.step-icon {
    width: 1.25rem;
    text-align: center;
}
</style>
