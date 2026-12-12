<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import DeleteDemoModal from '@/Components/DeleteDemoModal.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import demoRoutes from '@/routes/demos';
import { type Demo, type DemoStageStatus, demoStatusTheme } from '@/types/demos';

const props = defineProps<{
    demo: Demo;
}>();

// Received once, when the demo is launched: kept in this page only, so that the
// refreshes below do not erase it. Reloading the page loses it, on purpose.
const password = ref(usePage().flash.prospect_password ?? null);

const demoToDelete = ref<Demo | null>(null);

const inProgress = computed(() => ['creating', 'deleting'].includes(props.demo.status));

// The steps of the creation mean nothing once the deletion is asked.
const isDeletion = computed(
    () => props.demo.status === 'deleting' || props.demo.failure === 'deletion',
);

// The page follows the creation, or the deletion, until its end. A deleted demo
// is no longer found: back to the list.
const { start, stop } = usePoll(
    3000,
    {
        only: ['demo'],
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

const retrying = ref(false);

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

const createdAt = computed(() =>
    new Date(props.demo.created_at).toLocaleString('fr-FR', {
        dateStyle: 'short',
        timeStyle: 'short',
    }),
);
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
                <button
                    v-if="demo.can.delete"
                    type="button"
                    class="btn btn-outline-danger"
                    @click="demoToDelete = demo"
                >
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>
                    {{ trans('demos.delete.action') }}
                </button>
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
                    v-if="isDeletion && demo.run_url"
                    :href="demo.run_url"
                    target="_blank"
                    rel="noopener"
                    class="alert-link ms-1"
                >
                    {{ trans('demos.show.run') }}
                </a>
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

            <div class="row g-3">
                <div v-if="!isDeletion" class="col-lg-7">
                    <LteCard :title="trans('demos.show.progress')" icon="bi-list-check">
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
                                <div :class="{ 'text-body-secondary': step.status === 'pending' }">
                                    <strong>{{ trans(`demos.stages.${step.key}`) }}</strong>
                                    <div v-if="step.detail" class="small text-body-secondary">
                                        {{ step.detail }}
                                    </div>
                                </div>
                            </li>
                        </ol>

                        <p v-if="demo.status === 'creating'" class="form-text mb-0">
                            {{ trans('demos.show.background') }}
                        </p>
                        <a v-if="demo.run_url" :href="demo.run_url" target="_blank" rel="noopener">
                            {{ trans('demos.show.run') }}
                        </a>
                    </LteCard>

                    <LteCard
                        v-if="demo.status === 'creating' || demo.status === 'ready'"
                        :title="trans('demos.show.credentials')"
                        icon="bi-key"
                        theme="success"
                        variant="outline"
                        class="mt-3"
                    >
                        <p v-if="demo.status === 'creating'">
                            {{ trans('demos.show.credentials_pending') }}
                        </p>
                        <dl class="row mb-0">
                            <dt class="col-sm-5">{{ trans('demos.show.address') }}</dt>
                            <dd class="col-sm-7 text-break">https://{{ demo.host }}</dd>
                            <dt class="col-sm-5">{{ trans('demos.show.login') }}</dt>
                            <dd class="col-sm-7 text-break">{{ demo.prospect.login }}</dd>
                            <dt class="col-sm-5">{{ trans('demos.show.password') }}</dt>
                            <dd class="col-sm-7">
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
                                            trans(copied ? 'demos.show.copied' : 'demos.show.copy')
                                        }}
                                    </button>
                                </span>
                                <span v-else class="text-body-secondary">
                                    {{ trans('demos.show.password_gone') }}
                                </span>
                            </dd>
                        </dl>
                        <div v-if="password" class="alert alert-warning mb-0 mt-2">
                            {{ trans('demos.show.password_once') }}
                        </div>
                    </LteCard>
                </div>

                <div class="col-lg-5">
                    <LteCard :title="trans('demos.show.details')" icon="bi-info-circle">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">{{ trans('demos.fields.server') }}</dt>
                            <dd class="col-sm-8">{{ demo.server }}</dd>
                            <dt class="col-sm-4">{{ trans('demos.show.prospect') }}</dt>
                            <dd class="col-sm-8 text-break">
                                {{ demo.prospect.name }}<br />{{ demo.prospect.email }}
                            </dd>
                            <dt class="col-sm-4">{{ trans('demos.fields.extensions') }}</dt>
                            <dd class="col-sm-8">
                                {{ demo.extensions.join(', ') || trans('demos.show.no_extension') }}
                            </dd>
                            <dt class="col-sm-4">{{ trans('demos.show.logo') }}</dt>
                            <dd class="col-sm-8">
                                {{
                                    demo.has_logo
                                        ? trans('demos.show.logo_client')
                                        : trans('demos.show.logo_default')
                                }}
                            </dd>
                            <dt class="col-sm-4">{{ trans('demos.show.created_by') }}</dt>
                            <dd class="col-sm-8">{{ demo.created_by }}</dd>
                            <dt class="col-sm-4">{{ trans('demos.show.created_at') }}</dt>
                            <dd class="col-sm-8 mb-0">{{ createdAt }}</dd>
                        </dl>
                    </LteCard>
                </div>
            </div>
        </PageContent>

        <DeleteDemoModal v-model="demoToDelete" />
    </div>
</template>

<style scoped>
.step-icon {
    width: 1.25rem;
    text-align: center;
}
</style>
