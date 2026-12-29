<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

interface Brand {
    name?: string;
    logo?: string | null;
}

const brand = computed(() => usePage().props.brand as Brand | null);
const title = computed(() => brand.value?.name || 'ToweReporT');
</script>

<template>
    <div class="flex aspect-square size-8 items-center justify-center overflow-hidden rounded-md">
        <img v-if="brand?.logo" :src="brand.logo" :alt="title" class="size-8 object-contain" />
        <AppLogoIcon v-else class="size-8" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{ title }}</span>
    </div>
</template>
