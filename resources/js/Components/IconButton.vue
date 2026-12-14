<script setup lang="ts">
import { Tooltip } from 'bootstrap';
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';

// A small action button showing only an icon: its label (already translated)
// is the tooltip and the name read by screen readers. With href it is a link.
const props = defineProps<{
    icon: string;
    label: string;
    theme?: string;
    href?: string;
}>();

const emit = defineEmits<{
    click: [];
}>();

const element = useTemplateRef<HTMLElement>('element');
let tooltip: Tooltip | null = null;

onMounted(() => {
    if (element.value) {
        tooltip = new Tooltip(element.value, {
            title: props.label,
            trigger: 'hover focus',
            // No fade: Bootstrap would fail at its end when the button is gone
            // by then (click leading to another page, list reloaded).
            animation: false,
        });
    }
});

onBeforeUnmount(() => {
    tooltip?.dispose();
    tooltip = null;
});

function onClick(event: MouseEvent): void {
    // The tooltip would otherwise stay open over a modal or the next page.
    tooltip?.hide();

    if (props.href) {
        event.preventDefault();
    }

    emit('click');
}
</script>

<template>
    <component
        :is="href ? 'a' : 'button'"
        ref="element"
        :href="href"
        :type="href ? undefined : 'button'"
        :class="`btn btn-sm btn-outline-${theme ?? 'secondary'}`"
        :aria-label="label"
        @click="onClick"
    >
        <i :class="`bi ${icon}`" aria-hidden="true"></i>
    </component>
</template>
