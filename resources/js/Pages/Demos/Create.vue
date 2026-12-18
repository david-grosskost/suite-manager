<script setup lang="ts">
import { LteCard, LteInput, LteInputSwitch } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import LogoField from '@/Components/LogoField.vue';
import { home } from '@/routes';
import demoRoutes from '@/routes/demos';
import type { DemoExtensionOption, DemoFormFields, DemoServerOption } from '@/types/demos';

const props = defineProps<{
    domain: string;
    acceptsLogo: boolean;
    servers: DemoServerOption[];
    extensions: DemoExtensionOption[];
}>();

const form = useForm<DemoFormFields>({
    client_name: '',
    logo: null,
    prospect_first_name: '',
    prospect_last_name: '',
    prospect_email: '',
    server_id: props.servers.find((server) => !server.unreachable)?.id,
    extensions: props.extensions
        .filter((extension) => extension.default)
        .map((extension) => extension.value),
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

// "depuis 14:05", or with the day when it is not today.
function since(date: string | null): string {
    if (date === null) {
        return '';
    }

    const moment = new Date(date);
    const time = moment.toLocaleTimeString('fr-FR', { timeStyle: 'short' });

    return moment.toDateString() === new Date().toDateString()
        ? time
        : `${moment.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' })} ${time}`;
}

// An extension needed by a chosen one is installed with it.
function isRequired(extension: DemoExtensionOption): boolean {
    return props.extensions.some(
        (other) =>
            other.requires.includes(extension.value) && form.extensions.includes(other.value),
    );
}

function toggle(extension: DemoExtensionOption): void {
    form.extensions = form.extensions.includes(extension.value)
        ? form.extensions.filter((value) => value !== extension.value)
        : [...form.extensions, extension.value];
}

// A refused field must be seen: open the first tab that has one.
const tab = ref('general');
const generalFields = [
    'client_name',
    'prospect_first_name',
    'prospect_last_name',
    'prospect_email',
];

function submit(): void {
    form.post(demoRoutes.store.url(), {
        preserveScroll: 'errors',
        onError: (errors) => {
            tab.value = generalFields.some((field) => field in errors) ? 'general' : 'technical';
        },
    });
}
</script>

<template>
    <div>
        <Head :title="trans('demos.create.title')" />

        <FormLayout
            v-model:tab="tab"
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
                <div v-if="servers.length === 0" class="col-12">
                    <div class="alert alert-warning mb-0" role="alert">
                        {{ trans('demos.create.no_server') }}
                    </div>
                </div>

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
                        <p id="client-name-help" class="form-text mt-0 mb-0 text-break">
                            <template v-if="address">
                                {{ trans('demos.create.address') }} <strong>{{ address }}</strong>
                            </template>
                            <template v-else>{{ trans('demos.create.address_empty') }}</template>
                        </p>

                        <LogoField
                            v-if="acceptsLogo"
                            id="logo"
                            v-model="form.logo"
                            class="mt-3"
                            :label="trans('demos.fields.logo')"
                            :help="trans('demos.create.logo_help')"
                            :error="form.errors.logo"
                        />
                        <div v-else class="mt-3">
                            <div class="form-label">{{ trans('demos.fields.logo') }}</div>
                            <p class="form-text mt-0 mb-0">
                                {{ trans('demos.create.logo_local') }}
                            </p>
                        </div>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard :title="trans('demos.show.contact')" icon="bi-person" class="h-100">
                        <div class="row">
                            <div class="col-md-6">
                                <LteInput
                                    id="prospect_first_name"
                                    v-model="form.prospect_first_name"
                                    :label="trans('demos.fields.prospect_first_name')"
                                    :error="form.errors.prospect_first_name"
                                    autocomplete="off"
                                    required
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
            </FormTab>

            <FormTab id="technical" :title="trans('common.form.technical_tab')" icon="bi-gear">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('demos.show.configuration')"
                        icon="bi-sliders"
                        class="h-100"
                    >
                        <fieldset v-if="servers.length > 0" class="border-0 p-0 mx-0 mt-0 mb-3">
                            <legend class="form-label fs-6 fw-normal float-none px-0">
                                {{ trans('demos.fields.server') }}
                            </legend>
                            <div v-for="server in servers" :key="server.id" class="form-check">
                                <input
                                    :id="`server-${server.id}`"
                                    v-model="form.server_id"
                                    type="radio"
                                    name="server_id"
                                    class="form-check-input"
                                    :value="server.id"
                                    :disabled="server.unreachable"
                                />
                                <label :for="`server-${server.id}`" class="form-check-label">
                                    {{ server.name }}
                                    <span class="text-body-secondary">({{ server.provider }})</span>
                                    <span v-if="server.unreachable" class="text-danger">
                                        {{
                                            trans('demos.create.server_unreachable', {
                                                time: since(server.unreachable_since),
                                            })
                                        }}
                                    </span>
                                </label>
                            </div>
                            <div v-if="form.errors.server_id" class="invalid-feedback d-block">
                                {{ form.errors.server_id }}
                            </div>
                            <p class="form-text mb-0">{{ trans('demos.create.server_help') }}</p>
                        </fieldset>

                        <LteInputSwitch
                            id="demo_data"
                            v-model="form.demo_data"
                            :label="trans('demos.fields.demo_data')"
                            fgroup-class="mb-1"
                        />
                        <p class="form-text mt-0 mb-0">
                            {{ trans('demos.create.demo_data_help') }}
                        </p>
                    </LteCard>
                </div>

                <div class="col-lg-6">
                    <LteCard
                        :title="trans('demos.fields.extensions')"
                        icon="bi-puzzle"
                        class="h-100"
                    >
                        <p class="form-text mt-0">{{ trans('demos.create.extensions_help') }}</p>
                        <div
                            v-for="extension in extensions"
                            :key="extension.value"
                            class="form-check mb-2"
                        >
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
                                {{ extension.label }}
                                <span class="d-block form-text mt-0">
                                    {{ extension.description }}
                                </span>
                            </label>
                        </div>
                        <div v-if="form.errors.extensions" class="invalid-feedback d-block">
                            {{ form.errors.extensions }}
                        </div>
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>
    </div>
</template>
