<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';

import type { ClientEnvironment } from '@/types/clients';

// Production or staging, as radio buttons.
defineProps<{
    error?: string;
}>();

const environment = defineModel<ClientEnvironment>({ required: true });
const environments: ClientEnvironment[] = ['production', 'staging'];
</script>

<template>
    <fieldset class="mb-3">
        <legend class="form-label fs-6 fw-semibold">
            {{ trans('clients.fields.environment') }}
        </legend>
        <div v-for="choice in environments" :key="choice" class="form-check">
            <input
                :id="`environment-${choice}`"
                v-model="environment"
                type="radio"
                name="environment"
                class="form-check-input"
                :value="choice"
            />
            <label :for="`environment-${choice}`" class="form-check-label">
                {{ trans(`clients.environments.${choice}`) }}
            </label>
        </div>
        <div v-if="error" class="text-danger small">{{ error }}</div>
    </fieldset>
</template>
