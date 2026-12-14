<script setup lang="ts">
// A value that is only read, shown like a form field: its label above it.
// Goes in a <dl class="row">, in the columns given by the `class` attribute.
defineProps<{
    label: string;
}>();
</script>

<template>
    <div class="mb-3">
        <dt class="form-label">{{ label }}</dt>
        <dd class="mb-0 text-break">
            <slot />
        </dd>
    </div>
</template>
