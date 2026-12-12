<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

// AdminLTE gives a custom link component the address as "to" (router-link
// style); Inertia's Link expects "href".
defineProps<{
    to: string;
}>();
</script>

<template>
    <Link :href="to">
        <slot />
    </Link>
</template>
