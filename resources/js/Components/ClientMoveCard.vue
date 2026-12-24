<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import clientRoutes from '@/routes/clients';
import type { ClientMove, ClientMoveStepStatus } from '@/types/clients';

// The latest move of a client: its steps, why it stopped (« Relancer » only when
// nothing changed for the client), then what is left to do on the old server.
defineProps<{ move: ClientMove; canMove: boolean }>();

const statusTheme: Record<ClientMoveStepStatus, string> = {
    done: 'success',
    running: 'info',
    waiting: 'warning',
    failed: 'danger',
    pending: 'secondary',
    skipped: 'light',
};

const sending = ref(false);
const abandoning = ref(false);

function post(url: string): void {
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => {
                sending.value = false;
                abandoning.value = false;
            },
        },
    );
}

function dateTime(date: string): string {
    return new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}
</script>

<template>
    <LteCard :title="trans('clients.move.card')" icon="bi-truck" class="h-100">
        <p class="text-body-secondary small">
            {{
                trans('clients.move.launched', {
                    name: move.launched_by,
                    date: dateTime(move.created_at),
                })
            }}
        </p>
        <ul class="list-unstyled small mb-3">
            <li v-if="move.production">
                {{ trans('clients.move.production_server') }} :
                {{
                    trans('clients.move.from_to', {
                        from: move.production.from ?? '–',
                        to: move.production.to,
                    })
                }}
            </li>
            <li v-if="move.staging">
                {{ trans('clients.move.staging_server') }} :
                {{
                    trans('clients.move.from_to', {
                        from: move.staging.from ?? '–',
                        to: move.staging.to,
                    })
                }}
            </li>
        </ul>

        <ol class="list-unstyled mb-3">
            <li
                v-for="step in move.steps"
                :key="step.step"
                class="d-flex justify-content-between gap-2 mb-1"
            >
                <span :class="{ 'text-body-secondary': step.status === 'skipped' }">{{
                    step.label
                }}</span>
                <a
                    v-if="step.status === 'waiting' && move.run_url"
                    :href="move.run_url"
                    target="_blank"
                    rel="noopener"
                    class="badge text-bg-warning text-decoration-none"
                >
                    <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
                    {{ trans('clients.move.step_status.waiting') }}
                </a>
                <span v-else :class="`badge text-bg-${statusTheme[step.status]}`">
                    {{ trans(`clients.move.step_status.${step.status}`) }}
                </span>
            </li>
        </ol>

        <p v-if="move.state === 'done'" class="text-success mb-2">
            {{ trans('clients.move.done') }}
        </p>

        <div v-if="move.state === 'failed'" class="mb-2">
            <p class="text-danger mb-2">{{ move.failure }}</p>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <button
                    v-if="move.can_retry && canMove"
                    type="button"
                    class="btn btn-outline-primary"
                    :disabled="sending"
                    @click="post(clientRoutes.move.retry.url(move.id))"
                >
                    <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
                    {{ trans('clients.move.retry') }}
                </button>
                <template v-else-if="!move.can_retry">
                    <span class="badge text-bg-danger">{{ trans('clients.move.admin') }}</span>
                    <span class="small">
                        {{ trans('clients.move.admin_help') }}
                        <a :href="move.doc_url" target="_blank" rel="noopener">{{
                            trans('clients.move.doc')
                        }}</a>
                    </span>
                </template>
                <button
                    v-if="move.can_abandon"
                    type="button"
                    class="btn btn-outline-danger"
                    :disabled="sending"
                    @click="abandoning = true"
                >
                    <i class="bi bi-x-octagon me-1" aria-hidden="true"></i>
                    {{ trans('clients.move.abandon') }}
                </button>
                <a
                    v-if="move.run_url"
                    :href="move.run_url"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-outline-secondary"
                >
                    <i class="bi bi-github me-1" aria-hidden="true"></i>
                    {{ trans('clients.move.run_open') }}
                </a>
            </div>
        </div>

        <div v-if="move.state === 'abandoned'" class="mb-3">
            <p class="mb-2">
                <span class="badge text-bg-secondary">{{ trans('clients.move.abandoned') }}</span>
            </p>
            <p v-if="move.failure" class="small text-body-secondary mb-2">{{ move.failure }}</p>
            <div v-if="move.leftovers.length" class="alert alert-warning small mb-2">
                <strong>{{ trans('clients.move.leftovers_title') }}</strong>
                <ul class="mb-0">
                    <li v-for="leftover in move.leftovers" :key="leftover">{{ leftover }}</li>
                </ul>
            </div>
            <p v-else class="small mb-2">{{ trans('clients.move.leftovers_none') }}</p>
            <a :href="move.doc_url" target="_blank" rel="noopener" class="small">{{
                trans('clients.move.doc')
            }}</a>
            <a
                v-if="move.run_url"
                :href="move.run_url"
                target="_blank"
                rel="noopener"
                class="small ms-3"
                >{{ trans('clients.move.run_open') }}</a
            >
        </div>

        <div v-if="move.cleanup" class="border-top pt-3">
            <h3 class="h6">{{ trans('clients.move.cleanup_title') }}</h3>
            <p class="small mb-1">
                {{ trans('clients.move.cleanup_text', { host: move.cleanup.host }) }}
            </p>
            <pre
                class="bg-body-tertiary p-2 small mb-1"
            ><code>{{ move.cleanup.commands.join('\n') }}</code></pre>
            <p class="form-text">
                {{ trans('clients.move.cleanup_script', { version: move.cleanup.devkit }) }}
            </p>
            <button
                v-if="canMove"
                type="button"
                class="btn btn-outline-secondary btn-sm"
                :disabled="sending"
                @click="post(clientRoutes.move.cleaned.url(move.id))"
            >
                <i class="bi bi-check2 me-1" aria-hidden="true"></i>
                {{ trans('clients.move.cleanup_done') }}
            </button>
        </div>

        <ConfirmModal
            :open="abandoning"
            :title="trans('clients.move.abandon_title')"
            :text="trans('clients.move.abandon_text')"
            :processing="sending"
            @close="abandoning = false"
            @confirm="post(clientRoutes.move.abandon.url(move.id))"
        />
    </LteCard>
</template>
