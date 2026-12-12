<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import demoRoutes from '@/routes/demos';
import type { Demo } from '@/types/demos';

// Confirms the deletion of a demo: open while a demo is given. The answer leads
// to the list, where the demo stays until it is gone from its server.
const demo = defineModel<Demo | null>({ required: true });

const deleting = ref(false);

const open = computed({
    get: () => demo.value !== null,
    set: (isOpen: boolean) => {
        if (!isOpen) {
            demo.value = null;
        }
    },
});

function confirm(): void {
    if (!demo.value) {
        return;
    }

    router.delete(demoRoutes.destroy.url(demo.value.id), {
        onStart: () => (deleting.value = true),
        onFinish: () => {
            deleting.value = false;
            demo.value = null;
        },
    });
}
</script>

<template>
    <LteModal v-model="open" :title="trans('demos.delete.title')" theme="danger" centered>
        <p>
            {{ trans('demos.delete.question', { name: demo?.client_name ?? '' }) }}
        </p>
        <p class="mb-0 text-body-secondary text-break">
            {{ trans('demos.delete.consequence', { host: demo?.host ?? '' }) }}
        </p>
        <template #footer="{ close }">
            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="deleting"
                @click="close"
            >
                {{ trans('common.form.cancel') }}
            </button>
            <button type="button" class="btn btn-danger" :disabled="deleting" @click="confirm">
                <span
                    v-if="deleting"
                    class="spinner-border spinner-border-sm me-1"
                    aria-hidden="true"
                ></span>
                <i v-else class="bi bi-trash me-1" aria-hidden="true"></i>
                {{ trans('demos.delete.submit') }}
            </button>
        </template>
    </LteModal>
</template>
