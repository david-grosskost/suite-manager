<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import ClientRetireModal from '@/Components/ClientRetireModal.vue';
import DetailField from '@/Components/DetailField.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import demoRoutes from '@/routes/demos';
import type { ClientCreation, ClientRetireTargets, ClientStepStatus } from '@/types/clients';

const props = defineProps<{
    client: ClientCreation;
    // « Retirer le client »: a creation that stopped can be retired.
    canRetire: boolean;
    retireTargets: ClientRetireTargets | null;
    retirementId: number | null;
}>();
const retiring = ref(false);

// The page follows the steps while the suite-manager is at work.
const working = computed(() => props.client.working);
const { start, stop } = usePoll(
    3000,
    { only: ['client'] },
    { autoStart: working.value, mode: 'rest' },
);
watch(working, (isWorking) => (isWorking ? start() : stop()));

const stepIcons: Record<ClientStepStatus, string> = {
    pending: 'bi-circle text-body-tertiary',
    running: '',
    done: 'bi-check-circle-fill text-success',
    failed: 'bi-x-circle-fill text-danger',
};

const retrying = ref(false);

function retry(): void {
    router.post(
        clientRoutes.retry.url(props.client.id),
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
                <Link :href="clientRoutes.index.url()" class="btn btn-outline-secondary">
                    {{ trans('common.form.back') }}
                </Link>
                <Link
                    v-if="retirementId && retireTargets"
                    :href="clientRoutes.retirements.show.url(retirementId)"
                    class="btn btn-outline-danger ms-2"
                >
                    {{ trans('clients.retire.follow') }}
                </Link>
                <button
                    v-else-if="canRetire && retireTargets"
                    type="button"
                    class="btn btn-danger ms-2"
                    @click="retiring = true"
                >
                    <i class="bi bi-trash3 me-1" aria-hidden="true"></i>
                    {{ trans('clients.retire.button') }}
                </button>
                <button
                    v-if="client.can.retry"
                    type="button"
                    class="btn btn-primary"
                    :disabled="retrying"
                    @click="retry"
                >
                    <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
                    {{ trans('clients.creation.retry') }}
                </button>
            </template>

            <div class="row g-3">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.creation.client')"
                        icon="bi-building"
                        class="h-100"
                    >
                        <DetailField :label="trans('clients.creation.fields.repository')">
                            <a
                                v-if="client.html_url"
                                :href="client.html_url"
                                target="_blank"
                                rel="noopener"
                            >
                                {{ client.repository }}
                            </a>
                            <template v-else>{{ client.repository }}</template>
                        </DetailField>
                        <DetailField :label="trans('clients.creation.fields.demo')">
                            <Link v-if="client.demo" :href="demoRoutes.show.url(client.demo.id)">
                                {{ client.demo.name }}
                            </Link>
                            <template v-else>–</template>
                        </DetailField>
                        <DetailField :label="trans('clients.creation.fields.production_server')">
                            {{ client.production_server }}
                        </DetailField>
                        <DetailField :label="trans('clients.creation.fields.staging_server')">
                            {{ client.staging_server }}
                        </DetailField>
                        <DetailField
                            v-if="client.deploy_public_key"
                            :label="trans('clients.creation.public_key')"
                        >
                            <code class="text-break small">{{ client.deploy_public_key }}</code>
                        </DetailField>
                        <DetailField :label="trans('clients.fields.launched_by')">
                            {{ client.launched_by }}
                        </DetailField>
                    </LteCard>
                </div>
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.creation.progress')"
                        icon="bi-list-check"
                        class="h-100"
                    >
                        <ol class="list-unstyled mb-0">
                            <li
                                v-for="step in client.steps"
                                :key="step.step"
                                class="d-flex gap-3 mb-3"
                            >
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
                                    <strong>{{ step.label }}</strong>
                                    <div class="small text-body-secondary">
                                        {{
                                            step.implemented || step.status !== 'pending'
                                                ? step.status_label
                                                : trans('clients.creation.later')
                                        }}
                                    </div>
                                    <div
                                        v-if="step.status === 'failed' && client.failure"
                                        class="small text-danger"
                                        role="alert"
                                    >
                                        {{ client.failure }}
                                    </div>
                                    <template v-if="step.step === client.step">
                                        <div v-if="client.promote_stage" class="small">
                                            {{ client.promote_stage }}
                                        </div>
                                        <div
                                            v-if="client.waiting_approval && !client.failed"
                                            class="small text-warning-emphasis"
                                        >
                                            <i
                                                class="bi bi-hourglass-split me-1"
                                                aria-hidden="true"
                                            ></i>
                                            {{ trans('clients.creation.waiting_approval') }}
                                        </div>
                                        <div
                                            v-if="client.admin_needed"
                                            class="badge text-bg-warning"
                                        >
                                            {{ trans('clients.creation.admin_needed') }}
                                        </div>
                                        <a
                                            v-if="client.run_url"
                                            :href="client.run_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="small d-block"
                                        >
                                            {{ trans('clients.creation.run') }}
                                        </a>
                                        <template v-if="client.pull_request_url">
                                            <div
                                                v-if="!client.failed && !client.run_url"
                                                class="small text-body-secondary"
                                            >
                                                {{ trans('clients.creation.checks_running') }}
                                            </div>
                                            <a
                                                :href="client.pull_request_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="small d-block"
                                            >
                                                {{
                                                    trans(
                                                        `clients.creation.pull_request_${step.step}`,
                                                    )
                                                }}
                                            </a>
                                        </template>
                                    </template>
                                </div>
                            </li>
                        </ol>
                        <p v-if="client.working" class="form-text">
                            {{ trans('clients.creation.background') }}
                        </p>
                    </LteCard>
                </div>
            </div>
        </PageContent>
        <ClientRetireModal
            v-if="canRetire && retireTargets"
            v-model="retiring"
            :targets="retireTargets"
        />
    </div>
</template>

<style scoped>
.step-icon {
    width: 1.25rem;
    text-align: center;
}
</style>
