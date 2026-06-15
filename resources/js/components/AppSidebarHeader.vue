<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import NotificationBell from '@/components/NotificationBell.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
        title?: string;
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
            <template v-if="title">
                <h1 class="text-2xl font-bold">{{ title }}</h1>
            </template>
        </div>
        <div class="ml-auto flex items-center gap-2">
            <slot name="header" />
            <NotificationBell v-if="user" />
        </div>
    </header>
</template>
