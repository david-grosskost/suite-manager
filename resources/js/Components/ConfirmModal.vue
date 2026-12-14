<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';

// Asks to confirm an action: an icon, a short question, one sentence about the
// consequence and two buttons. The page closes it, on `close` or once done.
defineProps<{
    open: boolean;
    title: string;
    text: string;
    /** The action is running: the modal stays open, its buttons disabled. */
    processing?: boolean;
}>();

const emit = defineEmits<{
    close: [];
    confirm: [];
}>();
</script>

<template>
    <LteModal
        :model-value="open"
        :title="title"
        :static-backdrop="processing"
        centered
        @update:model-value="emit('close')"
    >
        <!-- Replaces the title bar; the title still names the dialog (aria-label). -->
        <template #header>
            <i
                class="confirm-modal-icon bi bi-exclamation-circle text-danger"
                aria-hidden="true"
            ></i>
        </template>

        <div class="text-center px-2 pb-3">
            <h2 class="h4 mb-2 text-break">{{ title }}</h2>
            <p class="mb-4 text-body-secondary text-break">{{ text }}</p>

            <!-- Cancel first: it gets the focus when the modal opens. -->
            <div class="d-flex justify-content-center gap-2">
                <button
                    type="button"
                    class="btn btn-secondary"
                    :disabled="processing"
                    @click="emit('close')"
                >
                    {{ trans('common.form.cancel') }}
                </button>
                <button
                    type="button"
                    class="btn btn-danger"
                    :disabled="processing"
                    @click="emit('confirm')"
                >
                    <span
                        v-if="processing"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    {{ trans('common.form.confirm') }}
                </button>
            </div>
        </div>
    </LteModal>
</template>

<!-- Not scoped: the dialog and its header belong to LteModal. -->
<style>
.modal-dialog:has(.confirm-modal-icon) {
    --bs-modal-width: 26rem;
}

.modal-header:has(.confirm-modal-icon) {
    justify-content: center;
    padding-bottom: 0;
    border-bottom: 0;
}

.confirm-modal-icon {
    font-size: 4.5rem;
    line-height: 1;
}
</style>
