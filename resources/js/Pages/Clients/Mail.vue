<script setup lang="ts">
import { LteCard, LteInput, LteSelect } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { ClientFormClient, ClientMailSecurity, ClientMailSettings } from '@/types/clients';

const props = defineProps<{
    client: ClientFormClient;
    settings: ClientMailSettings;
    loadError: string | null;
}>();

// The password is never sent to the page: empty, the one set stays.
const form = useForm<{
    host: string;
    port: number;
    security: ClientMailSecurity;
    user: string;
    from_address: string;
    from_name: string;
    password: string;
}>({
    host: props.settings.host ?? '',
    port: props.settings.port,
    security: props.settings.security,
    user: props.settings.user ?? '',
    from_address: props.settings.from_address ?? '',
    from_name: props.settings.from_name ?? '',
    password: '',
});

const securities: ClientMailSecurity[] = ['tls', 'ssl', 'none'];
const securityOptions = computed(() =>
    securities.map((value) => ({ value, label: trans(`clients.mail.security.${value}`) })),
);

const passwordState = computed(() =>
    props.settings.password_set_at === null
        ? trans('clients.mail.password_none')
        : trans('clients.mail.password_set', {
              date: new Date(props.settings.password_set_at).toLocaleString('fr-FR', {
                  dateStyle: 'short',
                  timeStyle: 'short',
              }),
          }),
);

function submit(): void {
    form.put(clientRoutes.mail.update.url(props.client.slug), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('clients.mail.title')" />

        <FormLayout
            :title="trans('clients.mail.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: client.slug, href: clientRoutes.show.url(client.slug) },
                { label: trans('clients.mail.title') },
            ]"
            :submit-label="trans('clients.mail.submit')"
            submit-icon="bi-envelope-check"
            :cancel-href="clientRoutes.show.url(client.slug)"
            :processing="form.processing || loadError !== null"
            @submit="submit"
        >
            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard :title="trans('clients.mail.title')" icon="bi-envelope">
                        <p class="text-body-secondary">{{ trans('clients.mail.help') }}</p>
                        <p v-if="loadError" class="text-danger">{{ loadError }}</p>
                        <LteInput
                            id="host"
                            v-model="form.host"
                            :label="trans('clients.mail.fields.host')"
                            :error="form.errors.host"
                            autocomplete="off"
                            required
                        />
                        <LteInput
                            id="port"
                            v-model="form.port"
                            type="number"
                            :label="trans('clients.mail.fields.port')"
                            :error="form.errors.port"
                            required
                        />
                        <LteSelect
                            id="security"
                            v-model="form.security"
                            :label="trans('clients.mail.fields.security')"
                            :options="securityOptions"
                            :error="form.errors.security"
                        />
                        <LteInput
                            id="user"
                            v-model="form.user"
                            :label="trans('clients.mail.fields.user')"
                            :error="form.errors.user"
                            autocomplete="off"
                        />
                        <LteInput
                            id="password"
                            v-model="form.password"
                            type="password"
                            :label="trans('clients.mail.fields.password')"
                            :error="form.errors.password"
                            autocomplete="new-password"
                        />
                        <p class="form-text">
                            {{ passwordState }}. {{ trans('clients.mail.password_help') }}
                        </p>
                        <LteInput
                            id="from_address"
                            v-model="form.from_address"
                            type="email"
                            :label="trans('clients.mail.fields.from_address')"
                            :error="form.errors.from_address"
                            required
                        />
                        <LteInput
                            id="from_name"
                            v-model="form.from_name"
                            :label="trans('clients.mail.fields.from_name')"
                            :error="form.errors.from_name"
                        />
                        <p class="form-text mb-0">{{ trans('clients.mail.next_deploy') }}</p>
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>
    </div>
</template>
