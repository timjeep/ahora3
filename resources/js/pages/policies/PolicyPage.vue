<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
    body: { type: String, required: true },
});
</script>

<template>
    <Head :title="title" />
    <main class="mx-auto flex max-w-2xl flex-col gap-4 p-8">
        <Link href="/" class="text-sm underline">Home</Link>
        <h1 class="text-2xl font-semibold">{{ title }}</h1>
        <p class="text-sm leading-6">{{ body }}</p>
    </main>
</template>
