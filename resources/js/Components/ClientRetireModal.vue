<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import clientRoutes from '@/routes/clients';
import type { ClientRetireTargets } from '@/types/clients';

// « Retirer le client »: everything it removes, server by server, the two boxes
// (backups, repository), and the client's slug typed again. Irreversible.
const props = defineProps<{ targets: ClientRetireTargets }>();
const open = defineModel<boolean>({ required: true });

const form = useForm<{ confirm: string; forget_backups: boolean; delete_repository: boolean }>({
    confirm: '',
    forget_backups: true,
    delete_repository: true,
});

const canSubmit = computed(() => form.confirm.trim() === props.targets.slug);
const none = computed(() => trans('clients.retire.none'));

function close(): void {
    if (!form.processing) {
        form.reset();
        form.clearErrors();
        open.value = false;
    }
}

function submit(): void {
    form.post(clientRoutes.retire.store.url(props.targets.slug), {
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
        :title="trans('clients.retire.title', { name: targets.name })"
        :static-backdrop="form.processing"
        size="lg"
        centered
        @update:model-value="close"
    >
        <form id="client-retire-form" @submit.prevent="submit">
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
                <strong>{{ trans('clients.retire.irreversible') }}</strong>
            </div>

            <h3 class="h6">{{ trans('clients.retire.erased') }}</h3>
            <ul class="mb-3">
                <li>
                    {{ trans('clients.retire.items.staging', { server: targets.staging ?? none }) }}
                </li>
                <li>
                    {{
                        trans('clients.retire.items.production', {
                            server: targets.production ?? none,
                        })
                    }}
                </li>
                <li>{{ trans('clients.retire.items.moved') }}</li>
                <li v-if="form.forget_backups && targets.standby">
                    {{ trans('clients.retire.items.standby', { server: targets.standby }) }}
                </li>
                <li v-if="form.forget_backups">{{ trans('clients.retire.items.backups') }}</li>
                <li>
                    {{
                        trans('clients.retire.items.key', {
                            servers: targets.key_servers.join(', ') || none,
                        })
                    }}
                </li>
                <li>{{ trans('clients.retire.items.image', { image: targets.image }) }}</li>
                <li>
                    {{
                        trans(
                            form.delete_repository
                                ? 'clients.retire.items.repository'
                                : 'clients.retire.items.repository_archived',
                            { repository: targets.repository },
                        )
                    }}
                </li>
                <li>{{ trans('clients.retire.items.traces') }}</li>
            </ul>
            <p class="text-body-secondary small">{{ trans('clients.retire.kept') }}</p>

            <div class="form-check mb-2">
                <input
                    id="retire-backups"
                    v-model="form.forget_backups"
                    class="form-check-input"
                    type="checkbox"
                    aria-describedby="retire-backups-help"
                />
                <label class="form-check-label" for="retire-backups">
                    {{ trans('clients.retire.forget_backups') }}
                </label>
                <p id="retire-backups-help" class="form-text mt-0">
                    {{ trans('clients.retire.forget_backups_help') }}
                </p>
            </div>
            <div class="form-check mb-3">
                <input
                    id="retire-repository"
                    v-model="form.delete_repository"
                    class="form-check-input"
                    type="checkbox"
                    aria-describedby="retire-repository-help"
                />
                <label class="form-check-label" for="retire-repository">
                    {{ trans('clients.retire.delete_repository') }}
                </label>
                <p id="retire-repository-help" class="form-text mt-0">
                    {{ trans('clients.retire.delete_repository_help') }}
                </p>
            </div>

            <label for="retire-confirm" class="form-label">
                {{ trans('clients.retire.confirm', { slug: targets.slug }) }}
            </label>
            <input
                id="retire-confirm"
                v-model="form.confirm"
                type="text"
                class="form-control"
                :class="{ 'is-invalid': form.errors.confirm }"
                autocomplete="off"
            />
            <div v-if="form.errors.confirm" class="invalid-feedback">
                {{ form.errors.confirm }}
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
                form="client-retire-form"
                class="btn btn-danger"
                :disabled="!canSubmit || form.processing"
            >
                <span
                    v-if="form.processing"
                    class="spinner-border spinner-border-sm me-1"
                    aria-hidden="true"
                ></span>
                {{ trans('clients.retire.submit') }}
            </button>
        </template>
    </LteModal>
</template>
