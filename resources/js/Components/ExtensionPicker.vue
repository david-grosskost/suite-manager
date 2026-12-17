<script setup lang="ts">
import { LteInput } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';

import type { KnownExtension } from '@/types/clients';

// The extensions of a client action: the known ones ticked, others typed
// (package names separated by spaces). The server checks the names.
defineProps<{
    known: KnownExtension[];
    errors: Partial<Record<string, string>>;
}>();

const ticked = defineModel<string[]>('ticked', { required: true });
const other = defineModel<string>('other', { required: true });

function toggle(value: string): void {
    ticked.value = ticked.value.includes(value)
        ? ticked.value.filter((name) => name !== value)
        : [...ticked.value, value];
}
</script>

<template>
    <div>
        <p class="fw-semibold mb-2">{{ trans('clients.actions.extensions_known') }}</p>
        <div v-for="extension in known" :key="extension.value" class="form-check mb-2">
            <input
                :id="`extension-${extension.value}`"
                type="checkbox"
                class="form-check-input"
                :checked="ticked.includes(extension.value)"
                @change="toggle(extension.value)"
            />
            <label :for="`extension-${extension.value}`" class="form-check-label">
                {{ extension.label }}
                <code class="small ms-1">{{ extension.value }}</code>
                <span class="d-block text-body-secondary small">{{ extension.description }}</span>
            </label>
        </div>
        <div v-if="errors.extensions" class="text-danger small mb-2">{{ errors.extensions }}</div>

        <LteInput
            id="other_extensions"
            v-model="other"
            :label="trans('clients.fields.other_extensions')"
            :error="errors.other_extensions"
            aria-describedby="other-extensions-help"
            fgroup-class="mb-1"
        />
        <p id="other-extensions-help" class="form-text mb-0">
            {{ trans('clients.actions.extensions_other_help') }}
        </p>
    </div>
</template>
