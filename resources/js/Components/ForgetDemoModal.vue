<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import demoRoutes from '@/routes/demos';
import type { Demo } from '@/types/demos';

// Confirms taking a missing demo off the list: open while a demo is given. No
// workflow runs, the demo is already gone from its server.
const demo = defineModel<Demo | null>({ required: true });

const forgetting = ref(false);

function confirm(): void {
    if (!demo.value) {
        return;
    }

    router.delete(demoRoutes.forget.url(demo.value.id), {
        onStart: () => (forgetting.value = true),
        onFinish: () => {
            forgetting.value = false;
            demo.value = null;
        },
    });
}
</script>

<template>
    <ConfirmModal
        :open="demo !== null"
        :title="trans('demos.show.forget_question', { name: demo?.client_name ?? '' })"
        :text="trans('demos.show.forget_consequence')"
        :processing="forgetting"
        @close="demo = null"
        @confirm="confirm"
    />
</template>
