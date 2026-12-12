<script setup lang="ts">
import { LteCard, LteInput, LteInputSwitch } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import LogoField from '@/Components/LogoField.vue';
import { home } from '@/routes';
import demoRoutes from '@/routes/demos';
import type { DemoExtensionOption, DemoFormFields, DemoServerOption } from '@/types/demos';

const props = defineProps<{
    domain: string;
    servers: DemoServerOption[];
    extensions: DemoExtensionOption[];
}>();

const form = useForm<DemoFormFields>({
    client_name: '',
    logo: null,
    prospect_first_name: '',
    prospect_last_name: '',
    prospect_email: '',
    server_id: props.servers[0]?.id,
    extensions: [],
    demo_data: true,
});

// The address, shown while typing: same rule as Demo::slugFor(), which decides.
const address = computed(() => {
    const slug = form.client_name
        .toLowerCase()
        .replaceAll('œ', 'oe')
        .replaceAll('æ', 'ae')
        .replaceAll('ß', 'ss')
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .replace(/^demo-/, '');

    return slug === '' ? null : `demo-${slug}.${props.domain}`;
});

// An extension needed by a chosen one is installed with it.
function isRequired(extension: DemoExtensionOption): boolean {
    return props.extensions.some(
        (other) => other.requires === extension.value && form.extensions.includes(other.value),
    );
}

function toggle(extension: DemoExtensionOption): void {
    form.extensions = form.extensions.includes(extension.value)
        ? form.extensions.filter((value) => value !== extension.value)
        : [...form.extensions, extension.value];
}

function submit(): void {
    form.post(demoRoutes.store.url(), { preserveScroll: 'errors' });
}
</script>

<template>
    <div>
        <Head :title="trans('demos.create.title')" />

        <FormLayout
            :title="trans('demos.create.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('demos.index.title'), href: demoRoutes.index.url() },
                { label: trans('demos.create.title') },
            ]"
            :submit-label="trans('demos.create.submit')"
            submit-icon="bi-rocket-takeoff"
            :cancel-href="demoRoutes.index.url()"
            :processing="form.processing || servers.length === 0"
            @submit="submit"
        >
            <template #intro>{{ trans('demos.create.intro') }}</template>

            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard :title="trans('demos.create.client')" icon="bi-building" class="h-100">
                        <LteInput
                            id="client_name"
                            v-model="form.client_name"
                            :label="trans('demos.fields.client_name')"
                            :error="form.errors.client_name"
                            autocomplete="off"
                            aria-describedby="client-name-help"
                            fgroup-class="mb-1"
                            required
                        />
                        <p id="client-name-help" class="form-text mt-0 mb-3 text-break">
                            <template v-if="address">
                                {{ trans('demos.create.address') }} <strong>{{ address }}</strong>
                            </template>
                            <template v-else>{{ trans('demos.create.address_empty') }}</template>
                        </p>

                        <LogoField
                            id="logo"
                            v-model="form.logo"
                            :label="trans('demos.fields.logo')"
                            :help="trans('demos.create.logo_help')"
                            :error="form.errors.logo"
                        />
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard :title="trans('demos.create.prospect')" icon="bi-person" class="h-100">
                        <div class="row">
                            <div class="col-md-6">
                                <LteInput
                                    id="prospect_first_name"
                                    v-model="form.prospect_first_name"
                                    :label="trans('demos.fields.prospect_first_name')"
                                    :error="form.errors.prospect_first_name"
                                    autocomplete="off"
                                />
                            </div>
                            <div class="col-md-6">
                                <LteInput
                                    id="prospect_last_name"
                                    v-model="form.prospect_last_name"
                                    :label="trans('demos.fields.prospect_last_name')"
                                    :error="form.errors.prospect_last_name"
                                    autocomplete="off"
                                    required
                                />
                            </div>
                        </div>
                        <LteInput
                            id="prospect_email"
                            v-model="form.prospect_email"
                            type="email"
                            :label="trans('demos.fields.prospect_email')"
                            :error="form.errors.prospect_email"
                            autocomplete="off"
                            aria-describedby="prospect-help"
                            fgroup-class="mb-1"
                            required
                        />
                        <p id="prospect-help" class="form-text mt-0 mb-0">
                            {{ trans('demos.create.prospect_help') }}
                        </p>
                    </LteCard>
                </div>

                <div class="col-12">
                    <LteCard :title="trans('demos.fields.extensions')" icon="bi-puzzle">
                        <p class="form-text mt-0">{{ trans('demos.create.extensions_help') }}</p>
                        <div class="row g-2">
                            <div
                                v-for="extension in extensions"
                                :key="extension.value"
                                class="col-md-6 col-xl-4"
                            >
                                <div class="border rounded p-2 h-100">
                                    <div class="form-check mb-0">
                                        <input
                                            :id="`extension-${extension.value}`"
                                            type="checkbox"
                                            class="form-check-input"
                                            :checked="
                                                form.extensions.includes(extension.value) ||
                                                isRequired(extension)
                                            "
                                            :disabled="isRequired(extension)"
                                            @change="toggle(extension)"
                                        />
                                        <label
                                            :for="`extension-${extension.value}`"
                                            class="form-check-label w-100"
                                        >
                                            <strong>{{ extension.label }}</strong>
                                            <span class="d-block form-text mt-0">
                                                {{ extension.description }}
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-if="form.errors.extensions" class="invalid-feedback d-block">
                            {{ form.errors.extensions }}
                        </div>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard
                        :title="trans('demos.fields.server')"
                        icon="bi-hdd-stack"
                        class="h-100"
                    >
                        <div v-if="servers.length === 0" class="alert alert-warning mb-0">
                            {{ trans('demos.create.no_server') }}
                        </div>
                        <fieldset v-else class="border-0 p-0 m-0">
                            <legend class="visually-hidden">
                                {{ trans('demos.fields.server') }}
                            </legend>
                            <div v-for="server in servers" :key="server.id" class="form-check mb-2">
                                <input
                                    :id="`server-${server.id}`"
                                    v-model="form.server_id"
                                    type="radio"
                                    name="server_id"
                                    class="form-check-input"
                                    :value="server.id"
                                />
                                <label :for="`server-${server.id}`" class="form-check-label">
                                    {{ server.name }}
                                    <span class="text-body-secondary">({{ server.provider }})</span>
                                </label>
                            </div>
                            <div v-if="form.errors.server_id" class="invalid-feedback d-block">
                                {{ form.errors.server_id }}
                            </div>
                            <p class="form-text mb-0">{{ trans('demos.create.server_help') }}</p>
                        </fieldset>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard :title="trans('demos.create.data')" icon="bi-database" class="h-100">
                        <LteInputSwitch
                            id="demo_data"
                            v-model="form.demo_data"
                            :label="trans('demos.fields.demo_data')"
                        />
                        <p class="form-text mb-0">{{ trans('demos.create.demo_data_help') }}</p>
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>
    </div>
</template>
