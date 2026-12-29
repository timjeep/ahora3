<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

import Button from '@/components/ui/button/Button.vue';
import { jobStatusLabel } from '@/lib/jobStatus';

interface CalendarJob {
    id: string;
    name?: string;
    status?: string;
    job_date?: string | null;
    site?: { name?: string } | null;
}

const props = defineProps<{
    items: CalendarJob[];
    span: 'day' | 'week' | 'month' | 'year';
    anchor: string;
}>();

const emit = defineEmits<{
    'update:span': [span: 'day' | 'week' | 'month' | 'year'];
    'update:anchor': [anchor: string];
    select: [item: CalendarJob];
}>();

const spans = [
    { id: 'day', label: 'Day' },
    { id: 'week', label: 'Week' },
    { id: 'month', label: 'Month' },
    { id: 'year', label: 'Year' },
] as const;

function parse(value: string): Date {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, (month || 1) - 1, day || 1);
}

function iso(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${date.getFullYear()}-${month}-${day}`;
}

const anchorDate = computed(() => parse(props.anchor));

const title = computed(() => {
    const date = anchorDate.value;
    if (props.span === 'day') {
        return date.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
    }
    if (props.span === 'week') {
        const days = weekDates.value;
        const start = parse(days[0]);
        const end = parse(days[6]);
        const sameMonth = start.getMonth() === end.getMonth();
        const startLabel = start.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
        const endLabel = end.toLocaleDateString(undefined, sameMonth
            ? { day: 'numeric', year: 'numeric' }
            : { month: 'short', day: 'numeric', year: 'numeric' });
        return `${startLabel} – ${endLabel}`;
    }
    if (props.span === 'month') {
        return date.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    }
    return String(date.getFullYear());
});

const jobsByDate = computed(() => {
    const grouped = new Map<string, CalendarJob[]>();
    for (const item of props.items) {
        if (!item.job_date) {
            continue;
        }
        const list = grouped.get(item.job_date) ?? [];
        list.push(item);
        grouped.set(item.job_date, list);
    }
    return grouped;
});

const dayJobs = computed(() => jobsByDate.value.get(props.anchor) ?? []);

const weekDates = computed(() => {
    const date = anchorDate.value;
    const start = new Date(date);
    start.setDate(date.getDate() - date.getDay());
    return Array.from({ length: 7 }, (_, index) => {
        const day = new Date(start);
        day.setDate(start.getDate() + index);
        return iso(day);
    });
});

const monthCells = computed(() => {
    const date = anchorDate.value;
    const start = new Date(date.getFullYear(), date.getMonth(), 1);
    const days = new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();
    const cells: Array<{ date: string | null }> = [];
    for (let blank = 0; blank < start.getDay(); blank += 1) {
        cells.push({ date: null });
    }
    for (let day = 1; day <= days; day += 1) {
        cells.push({ date: iso(new Date(date.getFullYear(), date.getMonth(), day)) });
    }
    return cells;
});

const yearMonths = computed(() => {
    const year = anchorDate.value.getFullYear();
    return Array.from({ length: 12 }, (_, month) => {
        const prefix = `${year}-${String(month + 1).padStart(2, '0')}`;
        const count = props.items.filter((item) => item.job_date?.startsWith(prefix)).length;
        return {
            label: new Date(year, month, 1).toLocaleDateString(undefined, { month: 'long' }),
            anchor: `${prefix}-01`,
            count,
        };
    });
});

function shift(direction: number) {
    const date = parse(props.anchor);
    if (props.span === 'day') {
        date.setDate(date.getDate() + direction);
    } else if (props.span === 'week') {
        date.setDate(date.getDate() + (direction * 7));
    } else if (props.span === 'month') {
        date.setMonth(date.getMonth() + direction);
    } else {
        date.setFullYear(date.getFullYear() + direction);
    }
    emit('update:anchor', iso(date));
}

const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
</script>

<template>
    <div class="rounded-md border p-3">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1">
                <Button type="button" variant="outline" class="h-9 w-9 p-0" title="Previous" @click="shift(-1)">
                    <ChevronLeft class="h-4 w-4" />
                </Button>
                <Button type="button" variant="outline" class="h-9 w-9 p-0" title="Next" @click="shift(1)">
                    <ChevronRight class="h-4 w-4" />
                </Button>
                <span class="ml-2 text-sm font-medium">{{ title }}</span>
            </div>
            <div class="flex gap-1">
                <Button
                    v-for="option in spans"
                    :key="option.id"
                    type="button"
                    class="h-9"
                    :variant="span === option.id ? 'default' : 'outline'"
                    @click="emit('update:span', option.id)"
                >
                    {{ option.label }}
                </Button>
            </div>
        </div>

        <div v-if="span === 'day'" class="space-y-2">
            <button
                v-for="job in dayJobs"
                :key="job.id"
                type="button"
                class="w-full rounded-md bg-gray-50 p-2 text-left text-sm hover:bg-gray-100 dark:bg-gray-800 dark:hover:bg-gray-700"
                @click="emit('select', job)"
            >
                <span class="font-medium">{{ job.name || 'Job' }}</span>
                <span class="text-muted-foreground ml-2">{{ job.site?.name }}</span>
                <span class="ml-2">{{ jobStatusLabel(job.status) }}</span>
            </button>
            <p v-if="dayJobs.length === 0" class="text-muted-foreground py-6 text-center text-sm">No jobs on this day.</p>
        </div>

        <div v-else-if="span === 'week'">
            <div class="grid grid-cols-7 gap-1 text-center text-xs font-medium">
                <div v-for="day in weekdays" :key="day" class="py-1">{{ day }}</div>
            </div>
            <div class="grid grid-cols-7 gap-1">
                <div v-for="date in weekDates" :key="date" class="min-h-36 rounded-md border p-1 text-left">
                    <button type="button" class="mb-1 text-xs font-medium" @click="emit('update:anchor', date); emit('update:span', 'day')">
                        {{ Number(date.slice(-2)) }}
                    </button>
                    <button
                        v-for="job in (jobsByDate.get(date) ?? [])"
                        :key="job.id"
                        type="button"
                        class="mb-1 block w-full truncate rounded bg-blue-100 px-1 text-left text-xs text-blue-900 dark:bg-blue-950 dark:text-blue-100"
                        @click.stop="emit('select', job)"
                    >
                        {{ job.name || 'Job' }}
                    </button>
                </div>
            </div>
        </div>

        <div v-else-if="span === 'month'">
            <div class="grid grid-cols-7 gap-1 text-center text-xs font-medium">
                <div v-for="day in weekdays" :key="day" class="py-1">{{ day }}</div>
            </div>
            <div class="grid grid-cols-7 gap-1">
                <div v-for="(cell, index) in monthCells" :key="index" class="min-h-20 rounded-md border p-1 text-left">
                    <button
                        v-if="cell.date"
                        type="button"
                        class="mb-1 text-xs font-medium"
                        @click="emit('update:anchor', cell.date); emit('update:span', 'day')"
                    >
                        {{ Number(cell.date.slice(-2)) }}
                    </button>
                    <button
                        v-for="job in (cell.date ? jobsByDate.get(cell.date) ?? [] : [])"
                        :key="job.id"
                        type="button"
                        class="mb-1 block w-full truncate rounded bg-blue-100 px-1 text-left text-xs text-blue-900 dark:bg-blue-950 dark:text-blue-100"
                        @click.stop="emit('select', job)"
                    >
                        {{ job.name || 'Job' }}
                    </button>
                </div>
            </div>
        </div>

        <div v-else-if="span === 'year'" class="grid gap-2 sm:grid-cols-3">
            <button
                v-for="month in yearMonths"
                :key="month.anchor"
                type="button"
                class="rounded-md border p-3 text-left hover:bg-gray-50 dark:hover:bg-gray-800"
                @click="emit('update:anchor', month.anchor); emit('update:span', 'month')"
            >
                <div class="font-medium">{{ month.label }}</div>
                <div class="text-muted-foreground text-sm">{{ month.count }} {{ month.count === 1 ? 'job' : 'jobs' }}</div>
            </button>
        </div>
    </div>
</template>
