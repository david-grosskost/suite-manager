<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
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

defineProps<{
    counts: Record<StatusFilter, number>;
}>();

// Active accounts by default (invitations waiting included); deactivated ones
// on demand. The server filters: the tab is a parameter of the list.
type StatusFilter = 'active' | 'deactivated';
const statusFilter = ref<StatusFilter>('active');
const listParams = computed(() => ({ status: statusFilter.value }));

const table = ref<{ reload: (resetPaging?: boolean) => void } | null>(null);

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

// `name`: the column's name for sorting on the server (UserListRequest). The
// search runs on the server too, over names, e-mail address and role.
// Badges and buttons come from the slots of the same name (rendered by Vue,
// so escaped); typed-in text goes through DataTablesCore.render.text().
const columns: ColumnOptions[] = [
    {
        // Last name then first name, sorted that way, with the role badge.
        title: trans('users.fields.name'),
        name: 'name',
        data: 'last_name',
        render: { display: '#name' },
    },
    {
        title: trans('users.fields.email'),
        name: 'email',
        data: 'email',
        render: DataTablesCore.render.text(),
    },
    {
        title: trans('users.fields.status'),
        data: 'is_active',
        orderable: false,
        render: { display: '#status' },
    },
    {
        title: trans('users.fields.last_login_at'),
        name: 'last_login_at',
        data: 'last_login_at',
        defaultContent: trans('users.index.never'),
    },
    {
        title: trans('users.index.actions'),
        data: null,
        orderable: false,
        className: 'text-end text-nowrap',
        render: { display: '#actions' },
    },
];

function visit(url: string): void {
    router.visit(url);
}

// The page's counts come back with the answer; the rows are asked again.
function post(url: string): void {
    router.post(url, {}, { preserveScroll: true, onSuccess: () => table.value?.reload() });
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
            <template #actions>
                <Link :href="userRoutes.create.url()" class="btn btn-primary">
                    <i class="bi bi-person-plus me-1" aria-hidden="true"></i>
                    {{ trans('users.index.create') }}
                </Link>
            </template>

            <div class="framed-tabs">
                <ul class="nav nav-tabs" role="tablist" :aria-label="trans('users.filter.label')">
                    <li
                        v-for="status in ['active', 'deactivated'] as const"
                        :key="status"
                        class="nav-item"
                        role="presentation"
                    >
                        <button
                            type="button"
                            class="nav-link"
                            :class="{ active: statusFilter === status }"
                            role="tab"
                            :aria-selected="statusFilter === status"
                            @click="statusFilter = status"
                        >
                            {{ trans(`users.filter.${status}`) }} ({{ counts[status] }})
                        </button>
                    </li>
                </ul>

                <div class="tab-content" role="tabpanel">
                    <DataTable
                        ref="table"
                        :url="userRoutes.data.url()"
                        :columns="columns"
                        :params="listParams"
                        :options="{ order: [[0, 'asc']] }"
                    >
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
                </div>
            </div>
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
