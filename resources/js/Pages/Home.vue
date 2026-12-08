<script setup lang="ts">
import { LteAppContent, LteCard } from '@adminlte/vue';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
</script>

<template>
    <Head :title="trans('home.title')" />

    <LteAppContent :title="trans('home.title')">
        <LteCard :title="trans('home.welcome.title')" theme="primary" variant="outline">
            <p class="mb-0">{{ trans('home.welcome.text') }}</p>
        </LteCard>
    </LteAppContent>
</template>
