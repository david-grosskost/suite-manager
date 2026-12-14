<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import IconButton from '@/Components/IconButton.vue';

// The "edit" button of a list row: opens the edit form.
defineProps<{
    href: string;
}>();
</script>

<template>
    <IconButton
        icon="bi-pencil"
        theme="primary"
        :label="trans('common.actions.edit')"
        :href="href"
        @click="router.visit(href)"
    />
</template>
