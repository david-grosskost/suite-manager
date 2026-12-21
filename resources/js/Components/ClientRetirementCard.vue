<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import clientRoutes from '@/routes/clients';
import type { ClientRetirement, ClientRetirementStepStatus } from '@/types/clients';

// A client's retirement: its steps, why it stopped (« Relancer »), and what is
// left to do by hand.
defineProps<{ retirement: ClientRetirement }>();

const statusTheme: Record<ClientRetirementStepStatus, string> = {
    done: 'success',
    running: 'info',
    waiting: 'warning',
    failed: 'danger',
    pending: 'secondary',
    skipped: 'light',
    manual: 'warning',
};

const sending = ref(false);

function retry(id: number): void {
    router.post(
        clientRoutes.retirements.retry.url(id),
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
        },
    );
}

function dateTime(date: string): string {
    return new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}
</script>

<template>
    <LteCard :title="trans('clients.retire.card')" icon="bi-trash3">
        <p class="text-body-secondary small">
            {{
                trans('clients.retire.launched', {
                    name: retirement.launched_by,
                    date: dateTime(retirement.created_at),
                })
            }}
        </p>

        <ol class="list-unstyled mb-3">
            <li
                v-for="step in retirement.steps"
                :key="step.step"
                class="d-flex justify-content-between gap-2 mb-2"
            >
                <span>
                    {{ step.label }}
                    <span v-if="step.note" class="d-block form-text mt-0">{{ step.note }}</span>
                </span>
                <a
                    v-if="step.status === 'waiting' && retirement.run_url"
                    :href="retirement.run_url"
                    target="_blank"
                    rel="noopener"
                    class="badge text-bg-warning text-decoration-none align-self-start"
                >
                    <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
                    {{ trans('clients.retire.step_status.waiting') }}
                </a>
                <span v-else :class="`badge text-bg-${statusTheme[step.status]} align-self-start`">
                    {{ trans(`clients.retire.step_status.${step.status}`) }}
                </span>
            </li>
        </ol>

        <div v-if="retirement.state === 'failed'" class="mb-3">
            <p class="text-danger mb-2">{{ retirement.failure }}</p>
            <div class="d-flex flex-wrap gap-2">
                <button
                    v-if="retirement.can_retry"
                    type="button"
                    class="btn btn-outline-primary"
                    :disabled="sending"
                    @click="retry(retirement.id)"
                >
                    <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
                    {{ trans('clients.retire.retry') }}
                </button>
                <a
                    v-if="retirement.run_url"
                    :href="retirement.run_url"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-outline-secondary"
                >
                    <i class="bi bi-github me-1" aria-hidden="true"></i>
                    {{ trans('clients.retire.run_open') }}
                </a>
                <a
                    :href="retirement.doc_url"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-outline-secondary"
                >
                    {{ trans('clients.retire.doc') }}
                </a>
            </div>
        </div>

        <div v-if="retirement.manual.length" class="alert alert-warning mb-0">
            <strong>{{ trans('clients.retire.manual_title') }}</strong>
            <ul class="mb-0">
                <li v-for="item in retirement.manual" :key="item.key">
                    {{ item.text }}
                    <a :href="item.url" target="_blank" rel="noopener">{{ item.url }}</a>
                </li>
            </ul>
        </div>
    </LteCard>
</template>
