<script setup>
import { Head, router } from '@inertiajs/vue3';
import { Navigation } from 'lucide-vue-next';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { jobStatusLabel } from '@/lib/jobStatus';

const props = defineProps({
    job: { type: Object, required: true },
    site: { type: Object, default: null },
    client: { type: Object, default: null },
    tasks: { type: Array, default: () => [] },
    directionsUrl: { type: String, default: null },
});

function siteLabel() {
    if (!props.site) {
        return '—';
    }

    return props.site.identifier ? `${props.site.identifier} ${props.site.name}` : props.site.name;
}

function openTask(task) {
    router.visit(`/job/${props.job.id}/fill?task=${task.id}`);
}

function statusLabel(status) {
    if (status === 'in_progress') {
        return 'In progress';
    }

    if (status === 'completed') {
        return 'Completed';
    }

    return 'Not started';
}
</script>

<template>
    <AppLayout title="Job">
        <Head :title="job.name" />
        <div class="mx-auto flex max-w-3xl flex-col gap-4 p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">{{ job.name }}</h1>
                    <p class="text-muted-foreground mt-1 text-sm">{{ jobStatusLabel(job.status) }}</p>
                </div>
                <Button v-if="directionsUrl" variant="outline" as-child>
                    <a :href="directionsUrl" target="_blank" rel="noopener noreferrer">
                        <Navigation class="mr-1 h-4 w-4" />Directions
                    </a>
                </Button>
            </div>
            <Card>
                <CardHeader>
                    <CardTitle>Job summary</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <p class="text-muted-foreground text-sm">Site</p>
                        <p>{{ siteLabel() }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground text-sm">Client</p>
                        <p>{{ client?.name || '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground text-sm">Date</p>
                        <p>{{ job.assigned_on || '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground text-sm">PO number</p>
                        <p>{{ job.po_number || '—' }}</p>
                    </div>
                    <div v-if="job.scope" class="sm:col-span-2">
                        <p class="text-muted-foreground text-sm">Scope</p>
                        <p class="whitespace-pre-wrap">{{ job.scope }}</p>
                    </div>
                    <div v-if="job.notes" class="sm:col-span-2">
                        <p class="text-muted-foreground text-sm">Notes</p>
                        <p class="whitespace-pre-wrap">{{ job.notes }}</p>
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Tasks</CardTitle>
                </CardHeader>
                <CardContent class="flex flex-col gap-2">
                    <p v-if="tasks.length === 0" class="text-muted-foreground text-sm">This job has no tasks.</p>
                    <Button
                        v-for="task in tasks"
                        :key="task.id"
                        type="button"
                        variant="outline"
                        class="justify-between"
                        @click="openTask(task)"
                    >
                        <span>{{ task.name }}</span>
                        <span class="text-muted-foreground text-xs capitalize">{{ statusLabel(task.status) }}</span>
                    </Button>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
