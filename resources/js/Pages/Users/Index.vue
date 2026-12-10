<script setup lang="ts">
import { LteCard, LteModal } from '@adminlte/vue';
import type { ColumnOptions } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import DataTable from '@/Components/DataTable.vue';
import IconButton from '@/Components/IconButton.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import userRoutes from '@/routes/users';
import type { User } from '@/types/users';

const props = defineProps<{
    users: User[];
}>();

// Active accounts by default (invitations waiting included); deactivated ones
// on demand. Filtered here: DataTables redraws when the rows change.
type StatusFilter = 'active' | 'deactivated';
const statusFilter = ref<StatusFilter>('active');

const counts = computed(() => ({
    active: props.users.filter((user) => user.is_active).length,
    deactivated: props.users.filter((user) => !user.is_active).length,
}));

const shownUsers = computed(() =>
    props.users.filter((user) => user.is_active === (statusFilter.value === 'active')),
);

const page = usePage();
const currentEmail = computed(() => page.props.auth.user?.email);

function statusOf(user: User): { label: string; theme: string } {
    if (!user.is_active) {
        return { label: trans('users.status.deactivated'), theme: 'secondary' };
    }

    if (user.has_pending_invitation) {
        return { label: trans('users.status.invited'), theme: 'warning' };
    }

    return { label: trans('users.status.active'), theme: 'success' };
}

function fullName(user: User): string {
    return `${user.last_name} ${user.first_name}`;
}

// Plain text for sorting and searching; badges and buttons come from the
// slots of the same name (rendered by Vue, so escaped).
const columns: ColumnOptions[] = [
    {
        // Last name then first name, sorted that way; the role badge is
        // shown with them and found by the search too.
        title: trans('users.fields.name'),
        data: (user: User, type: string) =>
            type === 'filter' ? `${fullName(user)} ${user.role?.label ?? ''}` : fullName(user),
        render: { display: '#name' },
    },
    { title: trans('users.fields.email'), data: 'email', render: DataTablesCore.render.text() },
    {
        title: trans('users.fields.status'),
        data: (user: User) => statusOf(user).label,
        render: { display: '#status' },
    },
    {
        title: trans('users.fields.last_login_at'),
        data: { _: 'last_login_at', sort: 'last_login_timestamp' },
        defaultContent: trans('users.index.never'),
    },
    {
        title: trans('users.index.actions'),
        data: null,
        orderable: false,
        searchable: false,
        className: 'text-end text-nowrap',
        render: { display: '#actions' },
    },
];

function visit(url: string): void {
    router.visit(url);
}

function post(url: string): void {
    router.post(url, {}, { preserveScroll: true });
}

// Deactivation is confirmed in a modal first.
const userToDeactivate = ref<User | null>(null);
const confirmOpen = computed({
    get: () => userToDeactivate.value !== null,
    set: (open: boolean) => {
        if (!open) {
            userToDeactivate.value = null;
        }
    },
});

function confirmDeactivation(): void {
    if (userToDeactivate.value) {
        post(userRoutes.deactivate.url(userToDeactivate.value.id));
        userToDeactivate.value = null;
    }
}
</script>

<template>
    <div>
        <Head :title="trans('users.index.title')" />

        <PageContent
            :title="trans('users.index.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('users.index.title') },
            ]"
        >
            <LteCard theme="primary" variant="outline">
                <template #header>
                    <div
                        class="d-flex flex-wrap gap-2 justify-content-between align-items-center w-100"
                    >
                        <div
                            class="btn-group"
                            role="group"
                            :aria-label="trans('users.filter.label')"
                        >
                            <template
                                v-for="status in ['active', 'deactivated'] as const"
                                :key="status"
                            >
                                <input
                                    :id="`filter-${status}`"
                                    v-model="statusFilter"
                                    type="radio"
                                    class="btn-check"
                                    name="status-filter"
                                    :value="status"
                                    autocomplete="off"
                                />
                                <label class="btn btn-outline-secondary" :for="`filter-${status}`">
                                    {{ trans(`users.filter.${status}`) }}
                                    <span
                                        class="badge rounded-pill bg-body-secondary text-body-emphasis ms-1"
                                        >{{ counts[status] }}</span
                                    >
                                </label>
                            </template>
                        </div>
                        <Link :href="userRoutes.create.url()" class="btn btn-primary">
                            <i class="bi bi-person-plus me-1" aria-hidden="true"></i>
                            {{ trans('users.index.create') }}
                        </Link>
                    </div>
                </template>

                <DataTable :data="shownUsers" :columns="columns">
                    <template #name="{ rowData }: { rowData: User }">
                        {{ fullName(rowData) }}
                        <span
                            v-if="rowData.email === currentEmail"
                            class="text-body-secondary small"
                        >
                            ({{ trans('users.index.you') }})
                        </span>
                        <span
                            v-if="rowData.role"
                            class="badge rounded-pill text-bg-light border ms-1"
                        >
                            {{ rowData.role.label }}
                        </span>
                    </template>

                    <template #status="{ rowData }: { rowData: User }">
                        <span :class="`badge text-bg-${statusOf(rowData).theme}`">
                            {{ statusOf(rowData).label }}
                        </span>
                    </template>

                    <template #actions="{ rowData }: { rowData: User }">
                        <div class="d-inline-flex gap-1">
                            <IconButton
                                v-if="rowData.can.update"
                                icon="bi-pencil"
                                theme="primary"
                                :label="trans('users.actions.edit')"
                                :href="userRoutes.edit.url(rowData.id)"
                                @click="visit(userRoutes.edit.url(rowData.id))"
                            />
                            <IconButton
                                v-if="rowData.can.resend_invitation"
                                icon="bi-envelope-arrow-up"
                                :label="trans('users.actions.resend_invitation')"
                                @click="post(userRoutes.invitation.resend.url(rowData.id))"
                            />
                            <IconButton
                                v-if="rowData.can.deactivate"
                                icon="bi-person-slash"
                                theme="danger"
                                :label="trans('users.actions.deactivate')"
                                @click="userToDeactivate = rowData"
                            />
                            <IconButton
                                v-if="rowData.can.reactivate"
                                icon="bi-person-check"
                                theme="success"
                                :label="trans('users.actions.reactivate')"
                                @click="post(userRoutes.reactivate.url(rowData.id))"
                            />
                        </div>
                    </template>
                </DataTable>
            </LteCard>
        </PageContent>

        <LteModal
            v-model="confirmOpen"
            :title="trans('users.actions.deactivate')"
            theme="danger"
            centered
        >
            <p class="mb-0">
                {{
                    trans('users.actions.confirm_deactivate', {
                        name: userToDeactivate?.name ?? '',
                    })
                }}
            </p>
            <template #footer="{ close }">
                <button type="button" class="btn btn-outline-secondary" @click="close">
                    {{ trans('users.actions.cancel') }}
                </button>
                <button type="button" class="btn btn-danger" @click="confirmDeactivation">
                    {{ trans('users.actions.deactivate') }}
                </button>
            </template>
        </LteModal>
    </div>
</template>
