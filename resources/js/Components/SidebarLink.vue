<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, inject, normalizeClass, type Ref, useAttrs } from 'vue';

// AdminLTE gives a custom link component the address as "to" (router-link
// style); Inertia's Link expects "href".
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    to: string;
}>();

const attrs = useAttrs();
const page = usePage();

// Every address of the menu (AppLayout). AdminLTE lights up each item whose
// address starts the current one: on /demos/create, "Démos" would be lit along
// with "Créer une démo". Only the most precise one stays lit.
const menuHrefs = inject<Ref<string[]>>('menuHrefs');

const linkClass = computed(() => {
    const path = page.url.split('?')[0] ?? '/';
    const hasMorePreciseItem = menuHrefs?.value.some(
        (href) => href.startsWith(`${props.to}/`) && (path === href || path.startsWith(`${href}/`)),
    );
    const classes = normalizeClass(attrs.class).split(' ');

    return hasMorePreciseItem ? classes.filter((name) => name !== 'active') : classes;
});
</script>

<template>
    <Link v-bind="attrs" :href="to" :class="linkClass">
        <slot />
    </Link>
</template>
