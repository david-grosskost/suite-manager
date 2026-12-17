<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Deferred, Head, router, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import ConfigurationTabs from '@/Components/ConfigurationTabs.vue';
import PageContent from '@/Components/PageContent.vue';
import { configuration, home } from '@/routes';
import repositoryRoutes from '@/routes/repositories';
import type { LastSync, RepositorySettings } from '@/types/repositories';

const props = defineProps<{
    variable: string;
    secret: string;
    signonVariable: string;
    lastSync: LastSync | null;
    repositories?: { items: RepositorySettings[]; error: string | null };
}>();

const running = computed(() => props.lastSync?.running === true);

// Follows a synchronisation until its end, then reads the settings again.
const { start, stop } = usePoll(3000, { only: ['lastSync'] }, { autoStart: running.value });
watch(running, (isRunning, wasRunning) => {
    if (isRunning) {
        start();
    } else {
        stop();
        if (wasRunning) {
            router.reload({ only: ['repositories'] });
        }
    }
});

const sending = ref(false);

function synchronise(): void {
    router.post(
        repositoryRoutes.sync.url(),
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
        <Head :title="trans('repositories.index.title')" />

        <PageContent
            :title="trans('common.configuration.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('common.configuration.title'), href: configuration.url() },
                { label: trans('repositories.index.title') },
            ]"
        >
            <template #actions>
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="running || sending"
                    @click="synchronise"
                >
                    <span
                        v-if="running || sending"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                    {{ trans('repositories.index.sync') }}
                </button>
            </template>

            <ConfigurationTabs active="repositories">
                <p class="text-body-secondary">
                    {{
                        trans('repositories.index.intro', {
                            variable,
                            secret,
                            signon_variable: signonVariable,
                        })
                    }}
                </p>

                <div class="row">
                    <div class="col-12">
                        <LteCard
                            :title="trans('repositories.last_sync.title')"
                            icon="bi-clock-history"
                        >
                            <p v-if="lastSync === null" class="mb-0">
                                {{ trans('repositories.last_sync.never') }}
                            </p>
                            <template v-else>
                                <p v-if="lastSync.running" class="mb-0">
                                    {{
                                        trans('repositories.last_sync.running', {
                                            date: dateTime(lastSync.started_at),
                                        })
                                    }}
                                </p>
                                <p
                                    v-else-if="lastSync.status === 'failed'"
                                    class="mb-0 text-danger"
                                >
                                    {{
                                        trans('repositories.last_sync.failed', {
                                            date: dateTime(
                                                lastSync.finished_at ?? lastSync.started_at,
                                            ),
                                            reason: lastSync.error ?? '',
                                        })
                                    }}
                                </p>
                                <template v-else>
                                    <p :class="{ 'text-danger': lastSync.failures > 0 }">
                                        {{
                                            trans('repositories.last_sync.done', {
                                                date: dateTime(
                                                    lastSync.finished_at ?? lastSync.started_at,
                                                ),
                                                count: String(lastSync.results.length),
                                                failures: String(lastSync.failures),
                                            })
                                        }}
                                    </p>
                                    <div
                                        v-if="lastSync.results.length > 0"
                                        class="table-responsive"
                                    >
                                        <table class="table table-sm align-middle mb-0">
                                            <thead>
                                                <tr>
                                                    <th scope="col">
                                                        {{
                                                            trans('repositories.fields.repository')
                                                        }}
                                                    </th>
                                                    <th scope="col">
                                                        {{ trans('repositories.fields.variable') }}
                                                    </th>
                                                    <th scope="col">
                                                        {{ trans('repositories.fields.secret') }}
                                                    </th>
                                                    <th scope="col">
                                                        {{
                                                            trans('repositories.fields.signon_key')
                                                        }}
                                                    </th>
                                                    <th scope="col">
                                                        {{ trans('repositories.fields.result') }}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr
                                                    v-for="result in lastSync.results"
                                                    :key="result.repository"
                                                >
                                                    <td>{{ result.repository }}</td>
                                                    <td>{{ result.variable ?? '–' }}</td>
                                                    <td>{{ result.secret ?? '–' }}</td>
                                                    <td>{{ result.signon_key ?? '–' }}</td>
                                                    <td>
                                                        <span
                                                            v-if="result.error"
                                                            class="text-danger"
                                                        >
                                                            {{ result.error }}
                                                        </span>
                                                        <span v-else class="badge text-bg-success">
                                                            {{ trans('repositories.results.done') }}
                                                        </span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </template>
                            </template>
                        </LteCard>
                    </div>

                    <div class="col-12">
                        <LteCard :title="trans('repositories.index.repositories')" icon="bi-github">
                            <Deferred data="repositories">
                                <template #fallback>
                                    <div class="placeholder-glow" aria-hidden="true">
                                        <span
                                            v-for="line in 4"
                                            :key="line"
                                            class="placeholder col-12 mb-2"
                                        ></span>
                                    </div>
                                </template>

                                <p v-if="repositories?.error" class="text-danger mb-0">
                                    {{ repositories.error }}
                                </p>
                                <p v-else-if="repositories?.items.length === 0" class="mb-0">
                                    {{ trans('repositories.index.none') }}
                                </p>
                                <div v-else class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th scope="col">
                                                    {{ trans('repositories.fields.repository') }}
                                                </th>
                                                <th scope="col">
                                                    {{ trans('repositories.fields.variable') }}
                                                    <code class="small">{{ variable }}</code>
                                                </th>
                                                <th scope="col">
                                                    {{ trans('repositories.fields.secret') }}
                                                    <code class="small">{{ secret }}</code>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="repository in repositories?.items"
                                                :key="repository.name"
                                            >
                                                <td>
                                                    <a
                                                        :href="repository.html_url"
                                                        target="_blank"
                                                        rel="noopener"
                                                        :aria-label="
                                                            trans('repositories.index.open', {
                                                                name: repository.name,
                                                            })
                                                        "
                                                    >
                                                        {{ repository.name }}
                                                    </a>
                                                </td>
                                                <td
                                                    v-if="repository.error"
                                                    colspan="2"
                                                    class="text-danger"
                                                >
                                                    {{ repository.error }}
                                                </td>
                                                <template v-else>
                                                    <td>
                                                        <span
                                                            v-if="repository.variable.up_to_date"
                                                            class="badge text-bg-success"
                                                        >
                                                            {{
                                                                trans(
                                                                    'repositories.state.variable_up_to_date',
                                                                )
                                                            }}
                                                        </span>
                                                        <span
                                                            v-else-if="repository.variable.present"
                                                            class="badge text-bg-warning"
                                                        >
                                                            {{
                                                                trans(
                                                                    'repositories.state.variable_outdated',
                                                                )
                                                            }}
                                                        </span>
                                                        <span v-else class="badge text-bg-danger">
                                                            {{
                                                                trans('repositories.state.missing')
                                                            }}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span
                                                            v-if="repository.secret.updated_at"
                                                            class="badge text-bg-success"
                                                        >
                                                            {{
                                                                trans(
                                                                    'repositories.state.secret_written',
                                                                    {
                                                                        date: dateTime(
                                                                            repository.secret
                                                                                .updated_at,
                                                                        ),
                                                                    },
                                                                )
                                                            }}
                                                        </span>
                                                        <span v-else class="badge text-bg-danger">
                                                            {{
                                                                trans(
                                                                    'repositories.state.secret_missing',
                                                                )
                                                            }}
                                                        </span>
                                                    </td>
                                                </template>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </Deferred>
                        </LteCard>
                    </div>
                </div>
            </ConfigurationTabs>
        </PageContent>
    </div>
</template>
