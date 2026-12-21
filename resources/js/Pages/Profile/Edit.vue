<script setup lang="ts">
import { LteCard, LteInput } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import NewPasswordFields from '@/Components/NewPasswordFields.vue';
import PushNotificationsCard from '@/Components/PushNotificationsCard.vue';
import { home } from '@/routes';
import profileRoutes from '@/routes/profile';
import type { User } from '@/types/users';

const props = defineProps<{
    user: User;
    push: { public_key: string | null; subscriptions: number };
}>();

// The names: saved by the page's button.
const form = useForm({
    first_name: props.user.first_name,
    last_name: props.user.last_name,
});

function submit(): void {
    form.put(profileRoutes.update.url(), { preserveScroll: true });
}

// The password: its own card and button (inside the page's form, so Enter in
// its fields is caught here rather than saving the names).
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function changePassword(): void {
    passwordForm.put(profileRoutes.password.update.url(), {
        preserveScroll: true,
        onFinish: () => passwordForm.reset(),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('profile.title')" />

        <FormLayout
            :title="trans('profile.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('profile.title') },
            ]"
            :submit-label="trans('profile.submit')"
            submit-icon="bi-check-lg"
            :cancel-href="home.url()"
            :processing="form.processing"
            @submit="submit"
        >
            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('profile.cards.identity')"
                        icon="bi-person"
                        class="h-100"
                    >
                        <div class="row">
                            <div class="col-md-6">
                                <LteInput
                                    id="first_name"
                                    v-model="form.first_name"
                                    :label="trans('users.fields.first_name')"
                                    :error="form.errors.first_name"
                                    autocomplete="given-name"
                                    required
                                />
                            </div>
                            <div class="col-md-6">
                                <LteInput
                                    id="last_name"
                                    v-model="form.last_name"
                                    :label="trans('users.fields.last_name')"
                                    :error="form.errors.last_name"
                                    autocomplete="family-name"
                                    fgroup-class="mb-0"
                                    required
                                />
                            </div>
                        </div>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard
                        :title="trans('profile.cards.access')"
                        icon="bi-shield-lock"
                        class="h-100"
                    >
                        <div class="row">
                            <div class="col-md-6">
                                <LteInput
                                    id="email"
                                    :model-value="user.email"
                                    type="email"
                                    :label="trans('users.fields.email')"
                                    aria-describedby="access-help"
                                    disabled
                                />
                            </div>
                            <div class="col-md-6">
                                <LteInput
                                    id="role"
                                    :model-value="user.role?.label ?? ''"
                                    :label="trans('users.fields.role')"
                                    aria-describedby="access-help"
                                    disabled
                                />
                            </div>
                        </div>
                        <p id="access-help" class="form-text mt-n2 mb-0">
                            {{ trans('profile.access_help') }}
                        </p>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard :title="trans('profile.cards.password')" icon="bi-key">
                        <template #tools>
                            <button
                                type="button"
                                class="btn btn-outline-primary"
                                :disabled="passwordForm.processing"
                                @click="changePassword"
                            >
                                {{ trans('profile.password.submit') }}
                            </button>
                        </template>

                        <div @keydown.enter.prevent="changePassword">
                            <LteInput
                                id="current_password"
                                v-model="passwordForm.current_password"
                                type="password"
                                :label="trans('profile.password.current')"
                                :error="passwordForm.errors.current_password"
                                autocomplete="current-password"
                                required
                            />

                            <NewPasswordFields
                                v-model:password="passwordForm.password"
                                v-model:confirmation="passwordForm.password_confirmation"
                                :error="passwordForm.errors.password"
                                :label="trans('profile.password.new')"
                                no-autofocus
                            />
                        </div>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <PushNotificationsCard
                        :public-key="push.public_key"
                        :subscriptions="push.subscriptions"
                    />
                </div>
            </FormTab>
        </FormLayout>
    </div>
</template>
