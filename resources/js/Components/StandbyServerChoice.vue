<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { watch } from 'vue';

import hostingRoutes from '@/routes/hosting';
import type { StandbyLink } from '@/types/hosting';
import type { ProviderOption } from '@/types/servers';

// The standby server of one server: the button shows once another one is
// picked. Recorded only: nothing changes on the servers.
const props = defineProps<{ link: StandbyLink; servers: ProviderOption[] }>();

const form = useForm({ standby_server_id: props.link.chosen?.id ?? null });

// What the server recorded, after a visit.
watch(
    () => props.link.chosen?.id ?? null,
    (chosen) => {
        form.defaults({ standby_server_id: chosen });
        form.reset();
    },
);

function save(): void {
    form.put(hostingRoutes.standby.url(props.link.server.id), { preserveScroll: true });
}
</script>

<template>
    <form class="d-flex flex-wrap gap-2" @submit.prevent="save">
        <!-- Native select: « Aucun » is null, which LteSelect does not take. -->
        <select
            :id="`standby-${link.server.id}`"
            v-model="form.standby_server_id"
            class="form-select w-auto"
            :class="{ 'is-invalid': form.errors.standby_server_id }"
            :aria-label="trans('hosting.links.choose', { server: link.server.name })"
        >
            <option :value="null">{{ trans('hosting.links.none') }}</option>
            <option
                v-for="other in servers.filter((option) => option.value !== link.server.id)"
                :key="other.value"
                :value="other.value"
            >
                {{ other.label }}
            </option>
        </select>
        <button
            v-if="form.isDirty"
            type="submit"
            class="btn btn-primary"
            :disabled="form.processing"
        >
            {{ trans('hosting.links.save') }}
        </button>
        <div v-if="form.errors.standby_server_id" class="invalid-feedback d-block">
            {{ form.errors.standby_server_id }}
        </div>
    </form>
</template>
