<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import clientRoutes from '@/routes/clients';
import type { ClientMoveOptions } from '@/types/clients';

// « Modifier l'emplacement sur les serveurs »: the servers of the production and
// of the staging, the standby server of the production's (read only), what
// changes, and the client's slug typed again when the production moves.
const props = defineProps<{ options: ClientMoveOptions }>();
const open = defineModel<boolean>({ required: true });

const form = useForm<{
    production_server_id: number | null;
    staging_server_id: number | null;
    confirm: string;
}>({
    production_server_id: props.options.current.production_id,
    staging_server_id: props.options.current.staging_id,
    confirm: '',
});

const productionMoves = computed(
    () =>
        form.production_server_id !== null &&
        form.production_server_id !== props.options.current.production_id,
);
const stagingMoves = computed(
    () =>
        props.options.staging !== null &&
        form.staging_server_id !== null &&
        form.staging_server_id !== props.options.current.staging_id,
);
const standby = computed(
    () =>
        props.options.production.find((server) => server.id === form.production_server_id)?.standby,
);
const canSubmit = computed(
    () =>
        (productionMoves.value || stagingMoves.value) &&
        (!productionMoves.value || form.confirm.trim() === props.options.slug),
);

function label(server: { id: number; name: string }, currentId: number | null): string {
    return server.id === currentId
        ? trans('clients.move.current', { name: server.name })
        : server.name;
}

function close(): void {
    if (!form.processing) {
        form.reset();
        form.clearErrors();
        open.value = false;
    }
}

function submit(): void {
    form.post(clientRoutes.move.store.url(props.options.slug), {
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
}
</script>

<template>
    <LteModal
        :model-value="open"
        :title="trans('clients.move.title')"
        :static-backdrop="form.processing"
        size="lg"
        centered
        @update:model-value="close"
    >
        <form id="client-move-form" @submit.prevent="submit">
            <div class="mb-3">
                <label for="move-production" class="form-label">
                    {{ trans('clients.move.production_server') }}
                </label>
                <!-- Native select: « current, unknown » is null, which LteSelect does not take. -->
                <select
                    id="move-production"
                    v-model="form.production_server_id"
                    class="form-select"
                    :class="{ 'is-invalid': form.errors.production_server_id }"
                >
                    <option v-if="options.current.production_id === null" :value="null">
                        {{
                            trans('clients.move.unknown_current', {
                                host: options.current.production_host ?? '–',
                            })
                        }}
                    </option>
                    <option
                        v-for="server in options.production"
                        :key="server.id"
                        :value="server.id"
                    >
                        {{ label(server, options.current.production_id) }}
                    </option>
                </select>
                <div v-if="form.errors.production_server_id" class="invalid-feedback">
                    {{ form.errors.production_server_id }}
                </div>
            </div>

            <div class="mb-3">
                <label for="move-staging" class="form-label">
                    {{ trans('clients.move.staging_server') }}
                </label>
                <select
                    id="move-staging"
                    v-model="form.staging_server_id"
                    class="form-select"
                    :class="{ 'is-invalid': form.errors.staging_server_id }"
                    :disabled="options.staging === null"
                    aria-describedby="move-staging-help"
                >
                    <option v-if="options.staging === null" :value="null">
                        {{ trans('clients.move.no_staging') }}
                    </option>
                    <template v-else>
                        <option v-if="options.current.staging_id === null" :value="null">
                            {{
                                trans('clients.move.unknown_current', {
                                    host: options.current.staging_host ?? '–',
                                })
                            }}
                        </option>
                        <option
                            v-for="server in options.staging"
                            :key="server.id"
                            :value="server.id"
                        >
                            {{ label(server, options.current.staging_id) }}
                        </option>
                    </template>
                </select>
                <div v-if="form.errors.staging_server_id" class="invalid-feedback">
                    {{ form.errors.staging_server_id }}
                </div>
                <p v-if="options.staging === null" id="move-staging-help" class="form-text mb-0">
                    {{ trans('clients.move.no_staging_help') }}
                </p>
            </div>

            <div class="mb-3">
                <label for="move-standby" class="form-label">
                    {{ trans('clients.move.standby_server') }}
                </label>
                <input
                    id="move-standby"
                    type="text"
                    class="form-control"
                    :value="standby ?? trans('clients.move.standby_none')"
                    readonly
                    aria-describedby="move-standby-help"
                />
                <p id="move-standby-help" class="form-text mb-0">
                    {{ trans('clients.move.standby_help') }}
                </p>
            </div>

            <div v-if="productionMoves || stagingMoves" class="alert alert-warning">
                <p v-if="productionMoves" class="mb-2">
                    {{ trans('clients.move.production_text') }}
                </p>
                <p v-if="stagingMoves" class="mb-2">{{ trans('clients.move.staging_text') }}</p>
                <p class="mb-0">{{ trans('clients.move.key_text') }}</p>
            </div>
            <p v-else class="text-body-secondary">{{ trans('clients.move.nothing') }}</p>

            <div v-if="productionMoves">
                <label for="move-confirm" class="form-label">
                    {{ trans('clients.move.confirm', { slug: options.slug }) }}
                </label>
                <input
                    id="move-confirm"
                    v-model="form.confirm"
                    type="text"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.confirm }"
                    autocomplete="off"
                />
                <div v-if="form.errors.confirm" class="invalid-feedback">
                    {{ form.errors.confirm }}
                </div>
            </div>
        </form>

        <template #footer>
            <button
                type="button"
                class="btn btn-secondary"
                :disabled="form.processing"
                @click="close"
            >
                {{ trans('common.form.cancel') }}
            </button>
            <button
                type="submit"
                form="client-move-form"
                class="btn btn-danger"
                :disabled="!canSubmit || form.processing"
            >
                <span
                    v-if="form.processing"
                    class="spinner-border spinner-border-sm me-1"
                    aria-hidden="true"
                ></span>
                {{ trans('common.form.confirm') }}
            </button>
        </template>
    </LteModal>
</template>
