<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

export interface Breadcrumb {
    label: string;
    href?: string;
}

// Content area of every page (AdminLTE app-content markup): the title with the
// breadcrumb under it on the left, the page-wide buttons on the right at the
// title's level (actions slot).
defineProps<{
    title: string;
    breadcrumbs?: Breadcrumb[];
}>();
</script>

<template>
    <div>
        <div class="app-content-header">
            <div class="container-fluid">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h3 class="mb-0">{{ title }}</h3>
                        <nav v-if="breadcrumbs?.length" aria-label="breadcrumb">
                            <ol class="breadcrumb small mb-0 mt-1">
                                <li
                                    v-for="(crumb, index) in breadcrumbs"
                                    :key="index"
                                    class="breadcrumb-item"
                                    :class="{ active: index === breadcrumbs.length - 1 }"
                                    :aria-current="
                                        index === breadcrumbs.length - 1 ? 'page' : undefined
                                    "
                                >
                                    <Link v-if="crumb.href" :href="crumb.href">
                                        {{ crumb.label }}
                                    </Link>
                                    <template v-else>{{ crumb.label }}</template>
                                </li>
                            </ol>
                        </nav>
                    </div>
                    <div v-if="$slots.actions" class="d-flex flex-wrap gap-2">
                        <slot name="actions" />
                    </div>
                </div>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">
                <slot />
            </div>
        </div>
    </div>
</template>
