<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ClipboardList,
    FileText,
    Image as ImageIcon,
    ListTodo,
} from 'lucide-vue-next';
import { computed } from 'vue';

import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes/admin';
import { list as mediaList, show as mediaShow } from '@/routes/admin/media';

interface JobStats {
    total: number;
    created: number;
    in_progress: number;
    completed: number;
    cancelled: number;
    open: number;
}

interface TaskStats {
    total: number;
    not_started: number;
    in_progress: number;
    completed: number;
}

interface RecentReport {
    id: string;
    name: string;
    report_status: string | null;
    report_generated_at: string | null;
}

interface ReportStats {
    generated: number;
    approved: number;
    refused: number;
    awaiting: number;
    generated_today: number;
    generated_last_7_days: number;
    last_generated_at: string | null;
    queued_job_reports: number;
    queued_task_reports: number;
    task_reports_ready: number;
    recent: RecentReport[];
}

interface RecentMediaError {
    id: string;
    media_id: string;
    original_name: string | null;
    version: number;
    updated_at: string | null;
}

interface AwaitingResize {
    id: string;
    media_id: string;
    original_name: string | null;
    version: number;
    status: string | null;
    created_at: string | null;
}

interface MediaStats {
    total: number;
    photos: number;
    reports: number;
    versions: number;
    versions_pending: number;
    versions_ready: number;
    versions_error: number;
    awaiting_resize: number;
    awaiting: AwaitingResize[];
    recent_errors: RecentMediaError[];
}

interface RecentFailure {
    uuid: string;
    name: string;
    queue: string;
    failed_at: string | null;
    error: string;
}

interface QueueStats {
    pending: number;
    failed: number;
    recent_failures: RecentFailure[];
}

interface DashboardStats {
    jobs: JobStats;
    tasks: TaskStats;
    reports: ReportStats;
    media: MediaStats;
    queue: QueueStats;
}

const props = defineProps<{
    stats: DashboardStats;
}>();

usePoll(15000, { only: ['stats'] });

const attentionItems = computed(() => {
    const items: string[] = [];

    if (props.stats.queue.failed > 0) {
        items.push(
            `${props.stats.queue.failed} failed background ${props.stats.queue.failed === 1 ? 'job' : 'jobs'}`,
        );
    }

    if (props.stats.media.versions_error > 0) {
        items.push(
            `${props.stats.media.versions_error} media ${props.stats.media.versions_error === 1 ? 'resize' : 'resizes'} failed`,
        );
    }

    if (props.stats.media.awaiting_resize > 0) {
        items.push(
            `${props.stats.media.awaiting_resize} media ${props.stats.media.awaiting_resize === 1 ? 'version' : 'versions'} waiting to resize`,
        );
    }

    if (props.stats.reports.awaiting > 0) {
        items.push(
            `${props.stats.reports.awaiting} completed ${props.stats.reports.awaiting === 1 ? 'job is' : 'jobs are'} waiting for a report`,
        );
    }

    if (
        props.stats.reports.queued_job_reports +
            props.stats.reports.queued_task_reports >
        0
    ) {
        const queued =
            props.stats.reports.queued_job_reports +
            props.stats.reports.queued_task_reports;
        items.push(
            `${queued} report ${queued === 1 ? 'job is' : 'jobs are'} queued`,
        );
    }

    return items;
});

const reportStatusLabel = (status: string | null): string => {
    if (status === 'generated') {
        return 'Generated';
    }

    if (status === 'approved') {
        return 'Approved';
    }

    if (status === 'refused') {
        return 'Refused';
    }

    return status || 'Not set';
};
</script>

<template>
    <AppLayout
        title="Dashboard"
        :breadcrumbs="[{ title: 'Dashboard', href: dashboard.url() }]"
    >
        <Head title="Dashboard" />

        <div class="flex w-full flex-col gap-4 px-4 py-6 sm:px-6 lg:px-8">
            <div>
                <h1 class="text-xl font-semibold">Operations overview</h1>
                <p class="text-sm text-muted-foreground">
                    Jobs, tasks, media processing, and report generation.
                </p>
            </div>

            <Card
                v-if="attentionItems.length"
                class="border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/40"
            >
                <div class="flex items-start gap-3">
                    <AlertTriangle
                        class="mt-0.5 h-5 w-5 text-amber-700 dark:text-amber-400"
                    />
                    <div>
                        <CardTitle class="text-base">Needs attention</CardTitle>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                            <li v-for="item in attentionItems" :key="item">
                                {{ item }}
                            </li>
                        </ul>
                    </div>
                </div>
            </Card>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Card class="gap-3 p-4">
                    <div
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <ClipboardList class="h-4 w-4" />
                        Open jobs
                    </div>
                    <div class="text-3xl font-semibold">
                        {{ stats.jobs.open }}
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ stats.jobs.total }} total ·
                        {{ stats.jobs.in_progress }} in progress
                    </p>
                </Card>
                <Card class="gap-3 p-4">
                    <div
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <ListTodo class="h-4 w-4" />
                        Tasks in progress
                    </div>
                    <div class="text-3xl font-semibold">
                        {{ stats.tasks.in_progress }}
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ stats.tasks.total }} total ·
                        {{ stats.tasks.completed }} completed
                    </p>
                </Card>
                <Card class="gap-3 p-4">
                    <div
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <ImageIcon class="h-4 w-4" />
                        Awaiting resize
                    </div>
                    <div class="text-3xl font-semibold">
                        {{ stats.media.awaiting_resize }}
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ stats.media.total }} media ·
                        {{ stats.media.versions_error }} failed
                    </p>
                </Card>
                <Card
                    class="gap-3 p-4"
                    :class="
                        stats.queue.failed > 0
                            ? 'border-red-300 dark:border-red-800'
                            : ''
                    "
                >
                    <div
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <AlertTriangle class="h-4 w-4" />
                        Failed jobs
                    </div>
                    <div class="text-3xl font-semibold">
                        {{ stats.queue.failed }}
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ stats.queue.pending }} queued in the background
                    </p>
                </Card>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card class="p-4">
                    <CardTitle class="mb-4 text-lg">Jobs</CardTitle>
                    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Created
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.jobs.created }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                In progress
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.jobs.in_progress }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Completed
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.jobs.completed }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Cancelled
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.jobs.cancelled }}
                            </dd>
                        </div>
                    </dl>
                </Card>

                <Card class="p-4">
                    <CardTitle class="mb-4 text-lg">Tasks</CardTitle>
                    <dl class="grid grid-cols-3 gap-3">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Not started
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.tasks.not_started }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                In progress
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.tasks.in_progress }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Completed
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.tasks.completed }}
                            </dd>
                        </div>
                    </dl>
                </Card>

                <Card class="p-4">
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <CardTitle class="text-lg">Media and resizes</CardTitle>
                        <Link :href="mediaList.url()" class="text-sm underline"
                            >View media</Link
                        >
                    </div>
                    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Photos
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.media.photos }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Report files
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.media.reports }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Ready</dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.media.versions_ready }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Pending
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.media.versions_pending }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Failed resizes
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.media.versions_error }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Versions
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.media.versions }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="stats.media.awaiting.length"
                        class="mt-4 flex flex-col gap-2"
                    >
                        <div class="text-sm font-medium">Waiting to resize</div>
                        <Link
                            v-for="item in stats.media.awaiting"
                            :key="item.id"
                            :href="mediaShow.url(item.media_id)"
                            class="rounded-md border p-2 text-sm hover:bg-muted/50"
                        >
                            <div class="font-medium">
                                {{ item.original_name || 'Untitled media' }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Version {{ item.version }} ·
                                {{ item.status || 'pending' }} ·
                                {{ item.created_at || 'Unknown time' }}
                            </div>
                        </Link>
                    </div>
                    <div
                        v-if="stats.media.recent_errors.length"
                        class="mt-4 flex flex-col gap-2"
                    >
                        <div class="text-sm font-medium">
                            Recent resize failures
                        </div>
                        <Link
                            v-for="error in stats.media.recent_errors"
                            :key="error.id"
                            :href="mediaShow.url(error.media_id)"
                            class="rounded-md border p-2 text-sm hover:bg-muted/50"
                        >
                            <div class="font-medium">
                                {{ error.original_name || 'Untitled media' }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Version {{ error.version }} ·
                                {{ error.updated_at || 'Unknown time' }}
                            </div>
                        </Link>
                    </div>
                </Card>

                <Card class="p-4">
                    <div class="mb-4 flex items-center gap-2">
                        <FileText class="h-4 w-4" />
                        <CardTitle class="text-lg">Reports</CardTitle>
                    </div>
                    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Generated
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.reports.generated }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Approved
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.reports.approved }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Refused
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.reports.refused }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Awaiting
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.reports.awaiting }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Today</dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.reports.generated_today }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Last 7 days
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.reports.generated_last_7_days }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Queued
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{
                                    stats.reports.queued_job_reports +
                                    stats.reports.queued_task_reports
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Task PDFs
                            </dt>
                            <dd class="text-xl font-semibold">
                                {{ stats.reports.task_reports_ready }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-3 text-sm text-muted-foreground">
                        Last generated:
                        {{ stats.reports.last_generated_at || 'None yet' }}
                    </p>
                    <div
                        v-if="stats.reports.recent.length"
                        class="mt-4 flex flex-col gap-2"
                    >
                        <div class="text-sm font-medium">Recent reports</div>
                        <div
                            v-for="report in stats.reports.recent"
                            :key="report.id"
                            class="rounded-md border p-2 text-sm"
                        >
                            <div class="font-medium">{{ report.name }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ reportStatusLabel(report.report_status) }} ·
                                {{
                                    report.report_generated_at || 'Unknown time'
                                }}
                            </div>
                        </div>
                    </div>
                </Card>
            </div>

            <Card class="p-4">
                <CardTitle class="mb-4 text-lg"
                    >Failed background jobs</CardTitle
                >
                <p
                    v-if="!stats.queue.recent_failures.length"
                    class="text-sm text-muted-foreground"
                >
                    No failed background jobs.
                </p>
                <div v-else class="flex flex-col gap-2">
                    <div
                        v-for="failure in stats.queue.recent_failures"
                        :key="failure.uuid"
                        class="rounded-md border p-3 text-sm"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="font-medium">{{ failure.name }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ failure.failed_at || 'Unknown time' }}
                            </div>
                        </div>
                        <div class="mt-1 text-xs text-muted-foreground">
                            Queue: {{ failure.queue }}
                        </div>
                        <div class="mt-1 break-all">{{ failure.error }}</div>
                    </div>
                </div>
            </Card>
        </div>
    </AppLayout>
</template>
