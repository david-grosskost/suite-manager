<script setup lang="ts">
import { LteTab } from '@adminlte/vue';

// One tab of a FormLayout; its sub-cards (LteCard in col-*) sit side by side.
defineProps<{
    id: string;
    title: string;
    icon?: string;
}>();
</script>

<template>
    <LteTab :id="id" :title="title" :icon="icon">
        <div class="row g-3">
            <slot />
        </div>
    </LteTab>
</template>
