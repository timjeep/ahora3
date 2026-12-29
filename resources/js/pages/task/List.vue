<template>
    <AppLayout title="Tasks">
        <template v-if="canAdd" #header>
            <Button type="button" variant="add" size="sm" @click="addTask"><CirclePlus class="mr-1" />New task</Button>
        </template>
        <div class="w-full px-4 py-6 sm:px-6 lg:px-8">
            <Card class="mb-6 p-4">
                <CardTitle class="text-lg mb-4">Filters & Settings</CardTitle>
                <div class="flex flex-wrap gap-4">
                    <div>
                        <Label class="block mb-1">Name</Label>
                        <TextInput v-model="filterForm.name" type="text" placeholder="Name or form" />
                    </div>
                    <div>
                        <Label class="block mb-1">Status</Label>
                        <SelectDropdown v-model="filterForm.status" dataType="assoc" :data="statuses" allow-empty empty-label="All" class="min-w-36" />
                    </div>
                    <div>
                        <Label class="block mb-1">Task type</Label>
                        <SelectDropdown v-model="filterForm.task_type" dataType="assoc" :data="taskTypes" allow-empty empty-label="All" class="min-w-44" />
                    </div>
                    <div class="ml-auto flex items-end space-x-2">
                        <div>
                            <Label class="block mb-1">per Page</Label>
                            <SelectDropdown v-model="filterForm.perPage" :data="perPageOptions" dataType="object" keyIndex="id" valueIndex="id" labelIndex="name" />
                        </div>
                        <div>
                            <Label class="block mb-1">Sort by</Label>
                            <SelectDropdown v-model="filterForm.sortBy" :data="sortByOptions" dataType="object" keyIndex="id" valueIndex="id" labelIndex="name" />
                        </div>
                        <div>
                            <Label class="block mb-1">Dir</Label>
                            <Button type="button" variant="outline" class="h-9" :title="filterForm.sortOrder === 'asc' ? 'Ascending' : 'Descending'" @click="toggleSortOrder">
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
                ref="dataRef"
                :mode="filterForm.listMode"
                :pagination="{ enabled: true, perPage: filterForm.perPage, currentPage }"
                :infinite-scroll="{ enabled: false }"
                :loading="loading"
                empty-message="No tasks yet."
                :ajax="{ enabled: true, url: '/task/data', method: 'GET', params: ajaxParams }"
                class="w-full"
                @page-change="refresh"
                @item-click="openTask"
                @mode-change="(mode: string) => { filterForm.listMode = mode; }"
                @data-error="(error: unknown) => console.error('DataDisplay error:', error)"
            >
                <template #list-item="{ item }: { item: TaskListItem }">
                    <div class="w-full bg-gray-50 p-1 dark:bg-gray-800">
                        <div class="flex items-center">
                            <ClipboardList class="mr-2 h-8 w-8 rounded-lg bg-gray-100 p-1 dark:bg-gray-900" />
                            <div class="flex-1 text-sm text-gray-700 dark:text-gray-300">
                                <div><span class="font-medium">Name:</span> {{ item.name || 'Not Set' }}</div>
                            </div>
                            <div class="flex-1 text-sm text-gray-700 dark:text-gray-300">
                                <div><span class="font-medium">Form:</span> {{ item.form?.name || 'Not Set' }}</div>
                            </div>
                            <div class="flex-1 text-sm text-gray-700 dark:text-gray-300">
                                <div><span class="font-medium">Type:</span> {{ typeLabel(item) }}</div>
                            </div>
                            <div class="flex-1 text-sm text-gray-700 dark:text-gray-300">
                                <div><span class="font-medium">Status:</span> {{ statusLabel(item) }}</div>
                            </div>
                        </div>
                    </div>
                </template>
                <template #tile-item="{ item }: { item: TaskListItem }">
                    <div class="h-full rounded-lg bg-gray-50 p-1 shadow-md dark:bg-gray-800">
                        <div class="text-center text-lg font-medium">{{ item.name || 'Unknown' }}</div>
                        <div class="flex justify-center">
                            <ClipboardList class="h-32 w-32 rounded-lg bg-gray-100 p-2 dark:bg-gray-900" />
                        </div>
                        <div class="mt-1 truncate text-center text-sm">{{ item.form?.name || 'No form' }}</div>
                        <div class="truncate text-center text-sm">{{ typeLabel(item) }}</div>
                        <div class="text-center text-sm">{{ statusLabel(item) }}</div>
                    </div>
                </template>
            </DataDisplay>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CirclePlus, ClipboardList, FunnelX, MoveDown, MoveUp } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import DataDisplay from '@/components/DataDisplay.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { hasPermission } from '@/utils/permissions';

const props = defineProps<{
    taskTypes?: Record<string, string>;
    statuses?: Record<string, string>;
}>();

const taskTypes = computed(() => props.taskTypes ?? {});
const statuses = computed(() => props.statuses ?? {});

interface TaskListItem {
    id: string;
    name?: string;
    task_type?: string | null;
    form?: { name?: string; status?: string } | null;
}

interface DataDisplayInstance {
    refresh: () => void;
}

const savedPreferences = JSON.parse(localStorage.getItem('task-preferences') || '{}');
const filterForm = useForm({
    name: savedPreferences.name || '',
    status: savedPreferences.status || '',
    task_type: savedPreferences.task_type || '',
    listMode: savedPreferences.listMode || 'list',
    sortBy: savedPreferences.sortBy || 'name',
    sortOrder: savedPreferences.sortOrder || 'asc',
    perPage: savedPreferences.perPage || 20,
});
const ajaxParams = computed(() => {
    const { listMode, ...params } = filterForm.data();
    return params;
});
const canAdd = computed(() => hasPermission('form.edit'));
const perPageOptions = [
    { id: '10', name: '10' },
    { id: '20', name: '20' },
    { id: '50', name: '50' },
    { id: '100', name: '100' },
];
const sortByOptions = [
    { id: 'name', name: 'Name' },
    { id: 'updated_at', name: 'Updated' },
];
const loading = ref(false);
const currentPage = ref(1);
const dataRef = ref<DataDisplayInstance | null>(null);

const refresh = () => dataRef.value?.refresh();
const statusLabel = (item: TaskListItem): string => {
    const status = item.form?.status;
    if (!status) {
        return 'Not set';
    }

    return statuses.value[status] ?? status;
};
const typeLabel = (item: TaskListItem): string => {
    if (!item.task_type) {
        return 'None';
    }

    return taskTypes.value[item.task_type] ?? item.task_type;
};
const openTask = (item: TaskListItem) => router.visit(`/task/${item.id}`);
const addTask = () => router.visit('/task/new');
const toggleSortOrder = () => {
    filterForm.sortOrder = filterForm.sortOrder === 'asc' ? 'desc' : 'asc';
    refresh();
};
const clearFilters = () => {
    filterForm.name = '';
    filterForm.status = '';
    filterForm.task_type = '';
};

watch([
    () => filterForm.name,
    () => filterForm.status,
    () => filterForm.task_type,
    () => filterForm.sortBy,
    () => filterForm.sortOrder,
    () => filterForm.perPage,
], () => {
    currentPage.value = 1;
    refresh();
});
watch(currentPage, () => refresh());
watch(filterForm, (form) => {
    localStorage.setItem('task-preferences', JSON.stringify({
        name: form.name,
        status: form.status,
        task_type: form.task_type,
        listMode: form.listMode,
        sortBy: form.sortBy,
        sortOrder: form.sortOrder,
        perPage: form.perPage,
    }));
}, { deep: true });
</script>
