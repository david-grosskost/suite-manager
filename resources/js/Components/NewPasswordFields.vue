<script setup lang="ts">
import { LteInput } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';

// The new password and its confirmation (reset and invitation pages).
defineProps<{
    error?: string;
}>();

const password = defineModel<string>('password', { required: true });
const confirmation = defineModel<string>('confirmation', { required: true });
</script>

<template>
    <div>
        <LteInput
            id="password"
            v-model="password"
            type="password"
            :label="trans('authentication.fields.password')"
            :error="error"
            autocomplete="new-password"
            aria-describedby="password-help"
            autofocus
            required
        />
        <p id="password-help" class="form-text mt-n2 mb-3">
            {{ trans('authentication.password_help') }}
        </p>

        <LteInput
            id="password_confirmation"
            v-model="confirmation"
            type="password"
            :label="trans('authentication.fields.password_confirmation')"
            autocomplete="new-password"
            required
        />
    </div>
</template>
