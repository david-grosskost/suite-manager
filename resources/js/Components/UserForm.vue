<script setup lang="ts">
import { LteInput, LteSelect } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';

import type { Option } from '@/types/users';

// Fields shared by the invitation and edit forms of a user.
defineProps<{
    roles: Option[];
    errors: Partial<Record<'name' | 'email' | 'role', string>>;
    roleLocked?: boolean;
}>();

const name = defineModel<string>('name', { required: true });
const email = defineModel<string>('email', { required: true });
const role = defineModel<string>('role', { required: true });
</script>

<template>
    <div>
        <LteInput
            id="name"
            v-model="name"
            :label="trans('users.fields.name')"
            :error="errors.name"
            autocomplete="off"
            required
        />

        <LteInput
            id="email"
            v-model="email"
            type="email"
            :label="trans('users.fields.email')"
            :error="errors.email"
            autocomplete="off"
            required
        />

        <LteSelect
            id="role"
            v-model="role"
            :label="trans('users.fields.role')"
            :options="roles"
            :error="errors.role"
            :disabled="roleLocked"
            :aria-describedby="roleLocked ? 'role-help' : undefined"
        />
        <p v-if="roleLocked" id="role-help" class="form-text mt-n2 mb-3">
            {{ trans('users.edit.own_role') }}
        </p>
    </div>
</template>
