<script setup lang="ts">
import { Tooltip } from 'bootstrap';
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';

// A small action button showing only an icon: its label (already translated)
// is the tooltip and the name read by screen readers. With href it is a link.
// Disabled, it is grey whatever its theme and sits in a focusable span that
// carries the tooltip (a disabled button gets no mouse events): the label then
// says why it is disabled.
const props = defineProps<{
    icon: string;
    label: string;
    theme?: string;
    href?: string;
    disabled?: boolean;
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
    <span v-if="disabled" ref="element" class="d-inline-block" tabindex="0" :aria-label="label">
        <button
            type="button"
            class="btn btn-sm btn-outline-secondary pe-none"
            disabled
            aria-hidden="true"
        >
            <i :class="`bi ${icon}`" aria-hidden="true"></i>
        </button>
    </span>
    <component
        :is="href ? 'a' : 'button'"
        v-else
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
