<script setup lang="ts">
import { LteCard, LteInput } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import ConfigurationTabs from '@/Components/ConfigurationTabs.vue';
import NewPasswordFields from '@/Components/NewPasswordFields.vue';
import PageContent from '@/Components/PageContent.vue';
import { configuration, home } from '@/routes';
import salesAccountRoutes from '@/routes/sales-account';
import type { SalesAccount } from '@/types/sales-account';

const props = defineProps<{
    account: SalesAccount;
    loadError: string | null;
}>();

// The password is never sent to the page, and forgotten after each sending:
// empty, the one set in GitHub stays.
const form = useForm({
    first_name: props.account.first_name ?? '',
    last_name: props.account.last_name ?? '',
    email: props.account.email ?? '',
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.put(salesAccountRoutes.update.url(), {
        preserveScroll: true,
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('sales_account.title')" />

        <form novalidate @submit.prevent="submit">
            <PageContent
                :title="trans('common.configuration.title')"
                :breadcrumbs="[
                    { label: trans('common.menu.home'), href: home.url() },
                    { label: trans('common.configuration.title'), href: configuration.url() },
                    { label: trans('sales_account.title') },
                ]"
            >
                <template #actions>
                    <button
                        type="submit"
                        class="btn btn-primary"
                        :disabled="form.processing || loadError !== null"
                    >
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i>
                        {{ trans('sales_account.submit') }}
                    </button>
                </template>

                <ConfigurationTabs active="sales_account">
                    <p v-if="loadError" class="text-danger">{{ loadError }}</p>

                    <div class="row">
                        <div class="col-lg-6">
                            <LteCard :title="trans('sales_account.card')" icon="bi-person-badge">
                                <div class="row">
                                    <div class="col-md-6">
                                        <LteInput
                                            id="first_name"
                                            v-model="form.first_name"
                                            :label="trans('sales_account.fields.first_name')"
                                            :error="form.errors.first_name"
                                            autocomplete="off"
                                            required
                                        />
                                    </div>
                                    <div class="col-md-6">
                                        <LteInput
                                            id="last_name"
                                            v-model="form.last_name"
                                            :label="trans('sales_account.fields.last_name')"
                                            :error="form.errors.last_name"
                                            autocomplete="off"
                                            required
                                        />
                                    </div>
                                </div>

                                <LteInput
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    :label="trans('sales_account.fields.email')"
                                    :error="form.errors.email"
                                    autocomplete="off"
                                    required
                                />

                                <p class="mb-2">
                                    <span
                                        class="badge"
                                        :class="
                                            account.password_set
                                                ? 'text-bg-success'
                                                : 'text-bg-secondary'
                                        "
                                    >
                                        {{
                                            trans(
                                                account.password_set
                                                    ? 'sales_account.password_set'
                                                    : 'sales_account.password_none',
                                            )
                                        }}
                                    </span>
                                </p>

                                <NewPasswordFields
                                    v-model:password="form.password"
                                    v-model:confirmation="form.password_confirmation"
                                    :error="form.errors.password"
                                    :label="trans('sales_account.fields.password')"
                                    :optional="account.password_set"
                                    no-autofocus
                                />
                                <p class="form-text">{{ trans('sales_account.password_help') }}</p>
                                <p class="form-text mb-0">
                                    {{ trans('sales_account.next_demos') }}
                                </p>
                            </LteCard>
                        </div>
                    </div>
                </ConfigurationTabs>
            </PageContent>
        </form>
    </div>
</template>
