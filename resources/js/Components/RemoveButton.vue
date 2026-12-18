<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';

import IconButton from '@/Components/IconButton.vue';

// The red button of a list row that deactivates it (can be undone) or deletes
// it (cannot): one icon for each, the same in every list. The page asks to
// confirm on `click` (ConfirmModal).
defineProps<{
    action: 'deactivate' | 'delete';
    /** Replaces "Désactiver" or "Supprimer" when the list has its own word. */
    label?: string;
    /** Why it cannot be used: the button is then disabled, with this as its tooltip. */
    disabledReason?: string | null;
}>();

const emit = defineEmits<{
    click: [];
}>();

const icons = { deactivate: 'bi-slash-circle', delete: 'bi-trash' };
</script>

<template>
    <IconButton
        :icon="icons[action]"
        theme="danger"
        :label="disabledReason ?? label ?? trans(`common.actions.${action}`)"
        :disabled="!!disabledReason"
        @click="emit('click')"
    />
</template>
