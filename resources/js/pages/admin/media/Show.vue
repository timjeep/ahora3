<template>
    <AppLayout title="Media">
        <Head :title="media.original_name || 'Media'" />
        <div class="mx-auto flex max-w-4xl flex-col gap-4 p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-xl font-semibold">{{ media.original_name || 'Media' }}</h1>
                <Button type="button" variant="outline" @click="router.visit('/admin/media')">Back</Button>
            </div>

            <Card class="p-4">
                <img
                    v-if="media.preview_url"
                    :src="media.preview_url"
                    :alt="media.original_name || 'Media preview'"
                    class="mb-4 max-h-80 rounded-md"
                />
                <a v-else-if="media.open_url" :href="media.open_url" class="text-sm underline" target="_blank" rel="noopener noreferrer">Open file</a>
                <p v-else class="text-muted-foreground text-sm">File is not on the disk.</p>
                <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground text-xs">Purpose</dt>
                        <dd>{{ media.purpose || 'Not set' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground text-xs">Type</dt>
                        <dd>{{ media.mime || 'Not set' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground text-xs">Contractor</dt>
                        <dd>{{ media.contractor?.name || 'Not set' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground text-xs">Disk</dt>
                        <dd>{{ media.disk }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-muted-foreground text-xs">Path</dt>
                        <dd class="break-all">{{ media.path }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground text-xs">Dimensions</dt>
                        <dd>{{ media.width && media.height ? `${media.width} × ${media.height}` : 'Not available' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground text-xs">Created</dt>
                        <dd>{{ media.created_at || 'Not set' }}</dd>
                    </div>
                </dl>
            </Card>

            <Card class="p-4">
                <CardTitle class="mb-3 text-lg">Scaling</CardTitle>
                <div class="flex flex-col gap-3">
                    <div v-for="scale in media.scales" :key="scale.label" class="flex flex-wrap items-center gap-3 rounded-md border p-3">
                        <img v-if="scale.url && scale.size" :src="scale.url" :alt="scale.label" class="h-16 w-16 rounded-md object-cover" />
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ scale.label }}</div>
                            <div class="text-muted-foreground break-all text-xs">{{ scale.path }}</div>
                            <div class="text-sm">{{ scale.exists ? formatBytes(scale.bytes) : 'Not generated' }}</div>
                        </div>
                        <a v-if="scale.url" :href="scale.url" class="text-sm underline" target="_blank" rel="noopener noreferrer">Open</a>
                    </div>
                </div>
            </Card>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';

import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface MediaScale {
    label: string;
    size: string | null;
    path: string;
    exists: boolean;
    bytes: number | null;
    url: string | null;
}

interface MediaDetails {
    original_name?: string | null;
    purpose?: string | null;
    mime?: string | null;
    contractor?: { name?: string | null } | null;
    disk: string;
    path: string;
    width?: number | null;
    height?: number | null;
    created_at?: string | null;
    preview_url?: string | null;
    open_url?: string | null;
    scales: MediaScale[];
}

defineProps<{
    media: MediaDetails;
}>();

function formatBytes(bytes: number | null): string {
    if (bytes === null) {
        return 'Not generated';
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
</script>
