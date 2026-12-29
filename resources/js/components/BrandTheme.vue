<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, watchEffect } from 'vue';

interface Brand {
    name?: string;
    logo?: string | null;
    favicon?: string | null;
    background_color?: string | null;
}

const brand = computed(() => usePage().props.brand as Brand | null);

watchEffect(() => {
    const color = brand.value?.background_color;
    if (color) {
        document.documentElement.style.setProperty('--brand-background', color);
        document.documentElement.style.backgroundColor = color;
    } else {
        document.documentElement.style.removeProperty('--brand-background');
        document.documentElement.style.backgroundColor = '';
    }
});
</script>

<template>
    <Head v-if="brand?.favicon">
        <link rel="icon" :href="brand.favicon" head-key="favicon" />
    </Head>
</template>
