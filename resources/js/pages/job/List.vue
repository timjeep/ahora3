<template>
    <AppLayout :title="mine ? 'My Jobs' : 'Jobs'">
        <template v-if="canAdd" #header>
            <Button type="button" variant="add" size="sm" @click="addJob"><CirclePlus class="mr-1" />Add Job</Button>
        </template>
        <div class="w-full px-4 py-6 sm:px-6 lg:px-8">
            <Card class="mb-6 p-4">
                <CardTitle class="text-lg mb-4">Filters & Settings</CardTitle>
                <div class="flex flex-wrap gap-4">
                    <div>
                        <Label class="block mb-1">Name</Label>
                        <TextInput v-model="filterForm.name" type="text" placeholder="Name or site" />
                    </div>
                    <div>
                        <Label class="block mb-1">From</Label>
                        <TextInput v-model="filterForm.from" type="date" />
                    </div>
                    <div>
                        <Label class="block mb-1">To</Label>
                        <TextInput v-model="filterForm.to" type="date" />
                    </div>

                    <div class="ml-auto flex items-end space-x-2">
                        <div>
                            <Label class="block mb-1">per Page</Label>
                            <SelectDropdown
                                v-model="filterForm.perPage"
                                :data="perPageOptions"
                                dataType="object"
                                keyIndex="id"
                                valueIndex="id"
                                labelIndex="name"
                            />
                        </div>
                        <div>
                            <Label class="block mb-1">Sort by</Label>
                            <SelectDropdown
                                v-model="filterForm.sortBy"
                                :data="sortByOptions"
                                dataType="object"
                                keyIndex="id"
                                valueIndex="id"
                                labelIndex="name"
                            />
                        </div>
                        <div>
                            <Label class="block mb-1">Dir</Label>
                            <Button
                                type="button"
                                variant="outline"
                                class="h-9"
                                :title="filterForm.sortOrder === 'asc' ? 'Ascending' : 'Descending'"
                                @click="toggleSortOrder"
                            >
                                <MoveUp v-if="filterForm.sortOrder === 'asc'" />
                                <MoveDown v-else />
                            </Button>
                        </div>
                        <div>
                            <Label class="block mb-1">Clr</Label>
                            <Button type="button" variant="outline" class="h-9" title="Clear filters" @click="clearFilters">
                                <FunnelX />
                            </Button>
                        </div>
                    </div>
                </div>
            </Card>

            <DataDisplay
                ref="dataJobRef"
                :mode="filterForm.listMode"
                :view-modes="{
                    list: { enabled: true, label: 'List', icon: List },
                    tiles: { enabled: true, label: 'Tiles', icon: Grid3X3 },
                    calendar: { enabled: true, label: 'Calendar', icon: Calendar },
                }"
                :pagination="{ enabled: true, perPage: filterForm.perPage, currentPage: currentPage }"
                :infinite-scroll="{ enabled: false }"
                :loading="loading"
                :empty-message="mine ? 'No jobs assigned to you.' : 'No jobs yet.'"
                :ajax="{
                    enabled: true,
                    url: '/job/data',
                    method: 'GET',
                    params: ajaxParams,
                }"
                class="w-full"
                @page-change="handlePageChange"
                @item-click="handleItemClick"
                @mode-change="handleModeChange"
                @data-error="handleDataError"
                @refresh="handleRefresh"
            >
                <template #calendar-view="{ items }: { items: JobListItem[] }">
                    <JobCalendar
                        :items="items"
                        :span="calendarSpan"
                        :anchor="calendarAnchor"
                        @update:span="setCalendarSpan"
                        @update:anchor="setCalendarAnchor"
                        @select="handleItemClick"
                    />
                </template>
                <template #list-item="{ item }: { item: JobListItem }">
                    <div class="p-1 w-full bg-gray-50 dark:bg-gray-800">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center justify-center mr-2">
                                <Toolbox class="w-8 h-8 p-1 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                            </div>
                            <div class="flex-1 space-y-1">
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Name:</span>
                                        <span>{{ item.name || 'Not Set' }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Site:</span>
                                        <span>{{ item.site?.name || 'Not Set' }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex-1 space-y-1">
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Status:</span>
                                        <span>{{ jobStatusLabel(item.status) }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Report:</span>
                                        <span>{{ item.report_status || '—' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <template #tile-item="{ item }: { item: JobListItem }">
                    <div class="rounded-lg shadow-md p-1 hover:shadow-lg transition-shadow bg-gray-50 dark:bg-gray-800 h-full">
                        <div class="flex items-center justify-center text-sm text-gray-700 dark:text-gray-300">
                            <span class="text-lg font-medium text-center">{{ item.name || 'Unknown' }}</span>
                        </div>
                        <div class="flex items-center justify-center">
                            <Toolbox class="w-32 h-32 p-2 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                        </div>
                        <div class="mt-1 space-y-1 text-center text-sm text-gray-700 dark:text-gray-300">
                            <div class="truncate">{{ item.site?.name || 'No site' }}</div>
                            <div>{{ jobStatusLabel(item.status) }}</div>
                        </div>
                    </div>
                </template>
            </DataDisplay>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Calendar, CirclePlus, FunnelX, Grid3X3, List, MoveDown, MoveUp, Toolbox } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import JobCalendar from '@/components/JobCalendar.vue';
import DataDisplay from '@/components/DataDisplay.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { jobStatusLabel } from '@/lib/jobStatus';
import { hasPermission } from '@/utils/permissions';

interface JobListItem {
    id: string;
    name?: string;
    status?: string;
    report_status?: string | null;
    job_date?: string | null;
    site?: { name?: string } | null;
}

interface DataDisplayInstance {
    refresh: () => void;
}

const props = defineProps({
    mine: { type: Boolean, default: false },
});

const preferenceKey = props.mine ? 'my-job-preferences' : 'job-preferences';
const savedPreferences = JSON.parse(localStorage.getItem(preferenceKey) || '{}');

const filterForm = useForm({
    name: savedPreferences.name || '',
    from: savedPreferences.from || '',
    to: savedPreferences.to || '',
    listMode: savedPreferences.listMode || 'list',
    sortBy: savedPreferences.sortBy || 'name',
    sortOrder: savedPreferences.sortOrder || 'asc',
    perPage: savedPreferences.perPage || 20,
    mine: props.mine ? 1 : 0,
});

const calendarSpan = ref<'day' | 'week' | 'month' | 'year'>(savedPreferences.calendarSpan || 'month');
const calendarAnchor = ref(savedPreferences.calendarAnchor || todayIso());

const ajaxParams = computed(() => {
    const { listMode, ...params } = filterForm.data();
    if (!props.mine) {
        delete params.mine;
    }
    if (listMode === 'calendar') {
        params.calendar = 1;
    }

    return params;
});

const canAdd = computed(() => !props.mine && hasPermission('job.edit'));

const perPageOptions = [
    { id: '10', name: '10' },
    { id: '20', name: '20' },
    { id: '50', name: '50' },
    { id: '100', name: '100' },
];

const sortByOptions = [
    { id: 'name', name: 'Name' },
    { id: 'status', name: 'Status' },
    { id: 'report_status', name: 'Report' },
    { id: 'created_at', name: 'Date' },
];

const loading = ref(false);
const currentPage = ref(1);
const dataJobRef = ref<DataDisplayInstance | null>(null);

const loadJobs = () => {
    dataJobRef.value?.refresh();
};

const handlePageChange = () => {
    loadJobs();
};

const handleItemClick = (item: JobListItem) => {
    router.visit(props.mine ? `/job/${item.id}/work` : `/job/${item.id}`);
};

const handleModeChange = (mode: string) => {
    filterForm.listMode = mode;
    if (mode === 'calendar' && (!filterForm.from || !filterForm.to)) {
        applyCalendarRange();
    }
};

const handleDataError = (error: unknown) => {
    console.error('DataDisplay error:', error);
};

const handleRefresh = () => {};

const toggleSortOrder = () => {
    filterForm.sortOrder = filterForm.sortOrder === 'asc' ? 'desc' : 'asc';
    loadJobs();
};

const clearFilters = () => {
    filterForm.name = '';
    filterForm.from = '';
    filterForm.to = '';
    if (filterForm.listMode === 'calendar') {
        applyCalendarRange();
    }
};

function todayIso(): string {
    const date = new Date();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${date.getFullYear()}-${month}-${day}`;
}

function rangeFor(span: 'day' | 'week' | 'month' | 'year', anchor: string): { from: string; to: string } {
    const [year, month, day] = anchor.split('-').map(Number);
    const pad = (value: number) => String(value).padStart(2, '0');
    const asIso = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    if (span === 'day') {
        return { from: anchor, to: anchor };
    }
    if (span === 'week') {
        const start = new Date(year, month - 1, day);
        start.setDate(start.getDate() - start.getDay());
        const end = new Date(start);
        end.setDate(start.getDate() + 6);
        return { from: asIso(start), to: asIso(end) };
    }
    if (span === 'month') {
        const last = new Date(year, month, 0).getDate();
        return { from: `${year}-${pad(month)}-01`, to: `${year}-${pad(month)}-${pad(last)}` };
    }
    return { from: `${year}-01-01`, to: `${year}-12-31` };
}

function applyCalendarRange() {
    const range = rangeFor(calendarSpan.value, calendarAnchor.value);
    filterForm.from = range.from;
    filterForm.to = range.to;
}

function setCalendarSpan(span: 'day' | 'week' | 'month' | 'year') {
    calendarSpan.value = span;
    applyCalendarRange();
}

function setCalendarAnchor(anchor: string) {
    calendarAnchor.value = anchor;
    applyCalendarRange();
}

if (filterForm.listMode === 'calendar' && (!filterForm.from || !filterForm.to)) {
    applyCalendarRange();
}

const addJob = () => {
    router.visit('/job/new');
};

watch([() => filterForm.name, () => filterForm.from, () => filterForm.to, () => filterForm.sortBy, () => filterForm.sortOrder, () => filterForm.perPage], () => {
    currentPage.value = 1;
    dataJobRef.value?.refresh();
});

watch(currentPage, () => {
    dataJobRef.value?.refresh();
});

watch(filterForm, (newForm) => {
    localStorage.setItem(preferenceKey, JSON.stringify({
        name: newForm.name,
        from: newForm.from,
        to: newForm.to,
        listMode: newForm.listMode,
        calendarSpan: calendarSpan.value,
        calendarAnchor: calendarAnchor.value,
        sortBy: newForm.sortBy,
        sortOrder: newForm.sortOrder,
        perPage: newForm.perPage,
    }));
}, { deep: true });
</script>
