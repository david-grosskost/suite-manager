<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import demoRoutes from '@/routes/demos';
import type { Demo } from '@/types/demos';

// Confirms the deletion of a demo: open while a demo is given. The answer leads
// to the list, where the demo stays until it is gone from its server.
const demo = defineModel<Demo | null>({ required: true });

const deleting = ref(false);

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
    <ConfirmModal
        :open="demo !== null"
        :title="trans('demos.delete.question', { name: demo?.client_name ?? '' })"
        :text="trans('demos.delete.consequence', { host: demo?.host ?? '' })"
        :processing="deleting"
        @close="demo = null"
        @confirm="confirm"
    />
</template>
