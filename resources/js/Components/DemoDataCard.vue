<script setup lang="ts">
import { LteCard, LteInputSwitch } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';

// « Données » card of a demo. In the creation form (editable): the switch
// loading the demonstration data. On a demo's page: whether it was created with
// them, and « Ouvrir la base » in the header for the people allowed to.
defineProps<{
    editable?: boolean;
    /** The demo's phpMyAdmin (demos.database), null without the right. */
    databaseUrl?: string | null;
}>();

const demoData = defineModel<boolean>({ required: true });
</script>

<template>
    <LteCard :title="trans('demos.data.title')" icon="bi-database">
        <template v-if="databaseUrl" #tools>
            <a
                :href="databaseUrl"
                class="btn btn-outline-secondary"
                target="_blank"
                rel="noopener noreferrer"
            >
                <i class="bi bi-database me-1" aria-hidden="true"></i>
                {{ trans('demos.show.open_database') }}
            </a>
        </template>

        <template v-if="editable">
            <LteInputSwitch
                id="demo_data"
                v-model="demoData"
                :label="trans('demos.fields.demo_data')"
                fgroup-class="mb-1"
            />
            <p class="form-text mt-0 mb-0">{{ trans('demos.create.demo_data_help') }}</p>
        </template>
        <template v-else>
            <p :class="databaseUrl ? 'mb-2' : 'mb-0'">
                <i
                    :class="`bi ${demoData ? 'bi-check-circle-fill text-success' : 'bi-dash-circle text-body-secondary'} me-1`"
                    aria-hidden="true"
                ></i>
                {{ trans(demoData ? 'demos.data.with' : 'demos.data.without') }}
            </p>
            <p v-if="databaseUrl" class="form-text mb-0">
                {{ trans('demos.show.open_database_help') }}
            </p>
        </template>
    </LteCard>
</template>
