<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Head, router, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import ConfigurationTabs from '@/Components/ConfigurationTabs.vue';
import PageContent from '@/Components/PageContent.vue';
import { configuration, home } from '@/routes';
import autoMergeRoutes from '@/routes/auto-merge';
import type { AutoMergeDecision } from '@/types/auto-merge';

const props = defineProps<{
    decisions: AutoMergeDecision[];
    running: boolean;
}>();

// Follows a check until its end: its decisions come with each reading.
const { start, stop } = usePoll(
    3000,
    { only: ['decisions', 'running'] },
    { autoStart: props.running },
);
watch(
    () => props.running,
    (isRunning) => (isRunning ? start() : stop()),
);

const sending = ref(false);
const busy = computed(() => props.running || sending.value);

function check(): void {
    router.post(
        autoMergeRoutes.check.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
        },
    );
}

function dateTime(date: string): string {
    return new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}
</script>

<template>
    <div>
        <Head :title="trans('auto_merge.index.title')" />

        <PageContent
            :title="trans('common.configuration.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('common.configuration.title'), href: configuration.url() },
                { label: trans('auto_merge.index.title') },
            ]"
        >
            <template #actions>
                <button type="button" class="btn btn-primary" :disabled="busy" @click="check">
                    <span
                        v-if="busy"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-search me-1" aria-hidden="true"></i>
                    {{ busy ? trans('auto_merge.index.running') : trans('auto_merge.index.check') }}
                </button>
            </template>

            <ConfigurationTabs active="auto_merge">
                <p class="text-body-secondary">{{ trans('auto_merge.index.intro') }}</p>

                <LteCard :title="trans('auto_merge.index.decisions')" icon="bi-sign-merge-right">
                    <p v-if="decisions.length === 0" class="mb-0">
                        {{ trans('auto_merge.index.none') }}
                    </p>
                    <div v-else class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ trans('auto_merge.fields.date') }}</th>
                                    <th scope="col">{{ trans('auto_merge.fields.repository') }}</th>
                                    <th scope="col">
                                        {{ trans('auto_merge.fields.pull_request') }}
                                    </th>
                                    <th scope="col">{{ trans('auto_merge.fields.outcome') }}</th>
                                    <th scope="col">{{ trans('auto_merge.fields.detail') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="decision in decisions" :key="decision.id">
                                    <td class="text-nowrap">{{ dateTime(decision.created_at) }}</td>
                                    <td>{{ decision.repository }}</td>
                                    <td>
                                        <a
                                            v-if="decision.pull_number > 0"
                                            :href="decision.html_url"
                                            target="_blank"
                                            rel="noopener"
                                            :aria-label="
                                                trans('auto_merge.index.open', {
                                                    number: String(decision.pull_number),
                                                })
                                            "
                                        >
                                            #{{ decision.pull_number }}
                                        </a>
                                        {{ decision.title }}
                                    </td>
                                    <td>
                                        <span
                                            class="badge"
                                            :class="
                                                decision.merged
                                                    ? 'text-bg-success'
                                                    : decision.outcome === 'error'
                                                      ? 'text-bg-danger'
                                                      : 'text-bg-secondary'
                                            "
                                        >
                                            {{ decision.outcome_label }}
                                        </span>
                                    </td>
                                    <td class="small text-body-secondary">{{ decision.detail }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </LteCard>
            </ConfigurationTabs>
        </PageContent>
    </div>
</template>
