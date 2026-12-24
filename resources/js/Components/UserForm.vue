<script setup lang="ts">
import { LteCard, LteInput, LteSelect } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import FormTab from '@/Components/FormTab.vue';
import type { RoleOption } from '@/types/users';

// "Informations générales" tab shared by the invitation and edit forms of a user
// (inside FormLayout).
const props = defineProps<{
    roles: RoleOption[];
    errors: Partial<Record<'first_name' | 'last_name' | 'email' | 'role', string>>;
    roleLocked?: boolean;
}>();

const firstName = defineModel<string>('firstName', { required: true });
const lastName = defineModel<string>('lastName', { required: true });
const email = defineModel<string>('email', { required: true });
const role = defineModel<string>('role', { required: true });

const roleDescription = computed(
    () => props.roles.find((option) => option.value === role.value)?.description,
);
</script>

<template>
    <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
        <div class="col-lg-6">
            <LteCard :title="trans('users.form.identity')" icon="bi-person" class="h-100">
                <div class="row">
                    <div class="col-md-6">
                        <LteInput
                            id="first_name"
                            v-model="firstName"
                            :label="trans('users.fields.first_name')"
                            :error="errors.first_name"
                            autocomplete="off"
                            required
                        />
                    </div>
                    <div class="col-md-6">
                        <LteInput
                            id="last_name"
                            v-model="lastName"
                            :label="trans('users.fields.last_name')"
                            :error="errors.last_name"
                            autocomplete="off"
                            required
                        />
                    </div>
                </div>

                <LteInput
                    id="email"
                    v-model="email"
                    type="email"
                    :label="trans('users.fields.email')"
                    :error="errors.email"
                    autocomplete="off"
                    fgroup-class="mb-0"
                    required
                />
            </LteCard>
        </div>

        <div class="col-lg-6">
            <LteCard :title="trans('users.form.access')" icon="bi-shield-lock" class="h-100">
                <LteSelect
                    id="role"
                    v-model="role"
                    :label="trans('users.fields.role')"
                    :options="roles"
                    :error="errors.role"
                    :disabled="roleLocked"
                    :aria-describedby="
                        roleLocked ? 'role-description role-help' : 'role-description'
                    "
                />
                <p id="role-description" class="form-text mt-n2 mb-0" aria-live="polite">
                    {{ roleDescription }}
                </p>
                <p v-if="roleLocked" id="role-help" class="form-text mb-0">
                    {{ trans('users.edit.own_role') }}
                </p>
            </LteCard>
        </div>
    </FormTab>
</template>
