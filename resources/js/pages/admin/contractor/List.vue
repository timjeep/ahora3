<template>
    <AppLayout title="Contractors">
        <template #header>
            <Button type="button" variant="add" size="sm" @click="addContractor"><CirclePlus class="mr-1" />New contractor</Button>
        </template>
        <div class="w-full px-4 py-6 sm:px-6 lg:px-8">
            <Card class="mb-6 p-4">
                <CardTitle class="text-lg mb-4">Filters & Settings</CardTitle>
                <div class="flex flex-wrap gap-4">
                    <div>
                        <Label class="block mb-1">Name</Label>
                        <TextInput v-model="filterForm.name" type="text" placeholder="Name" />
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
                empty-message="No contractors yet."
                :ajax="{ enabled: true, url: '/admin/contractor/data', method: 'GET', params: ajaxParams }"
                class="w-full"
                @page-change="refresh"
                @item-click="openContractor"
                @mode-change="(mode: string) => { filterForm.listMode = mode; }"
                @data-error="(error: unknown) => console.error('DataDisplay error:', error)"
            >
                <template #list-item="{ item }: { item: ContractorListItem }">
                    <div class="flex w-full items-center bg-gray-50 p-1 dark:bg-gray-800">
                        <HardHat class="mr-2 h-8 w-8 rounded-lg bg-gray-100 p-1 dark:bg-gray-900" />
                        <div class="flex-1 text-sm text-gray-700 dark:text-gray-300">
                            <div><span class="font-medium">Name:</span> {{ item.name || 'Not Set' }}</div>
                        </div>
                        <div class="flex-1 text-sm text-gray-700 dark:text-gray-300">
                            <div><span class="font-medium">Domain:</span> {{ item.domain || 'Not Set' }}</div>
                        </div>
                        <div class="flex-1 text-sm text-gray-700 dark:text-gray-300">
                            <div><span class="font-medium">Active:</span> {{ item.active ? 'Yes' : 'No' }}</div>
                        </div>
                        <Button type="button" variant="outline" size="sm" @click.stop="enterContractor(item)">Open</Button>
                    </div>
                </template>
                <template #tile-item="{ item }: { item: ContractorListItem }">
                    <div class="flex h-full flex-col rounded-lg bg-gray-50 p-1 shadow-md dark:bg-gray-800">
                        <div class="text-center text-lg font-medium">{{ item.name || 'Unknown' }}</div>
                        <div class="flex justify-center">
                            <HardHat class="h-32 w-32 rounded-lg bg-gray-100 p-2 dark:bg-gray-900" />
                        </div>
                        <div class="mt-1 text-center text-sm">{{ item.domain || 'No domain' }}</div>
                        <div class="mt-1 text-center text-sm">{{ item.active ? 'Active' : 'Inactive' }}</div>
                        <Button type="button" variant="outline" size="sm" class="mt-2" @click.stop="enterContractor(item)">Open</Button>
                    </div>
                </template>
            </DataDisplay>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CirclePlus, FunnelX, HardHat, MoveDown, MoveUp } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import DataDisplay from '@/components/DataDisplay.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface ContractorListItem {
    id: string;
    name?: string;
    domain?: string | null;
    active?: boolean;
}

interface DataDisplayInstance {
    refresh: () => void;
}

const savedPreferences = JSON.parse(localStorage.getItem('admin-contractor-preferences') || '{}');
const filterForm = useForm({
    name: savedPreferences.name || '',
    listMode: savedPreferences.listMode || 'list',
    sortBy: savedPreferences.sortBy || 'name',
    sortOrder: savedPreferences.sortOrder || 'asc',
    perPage: savedPreferences.perPage || 20,
});
const ajaxParams = computed(() => {
    const { listMode, ...params } = filterForm.data();
    return params;
});
const perPageOptions = [
    { id: '10', name: '10' },
    { id: '20', name: '20' },
    { id: '50', name: '50' },
    { id: '100', name: '100' },
];
const sortByOptions = [
    { id: 'name', name: 'Name' },
    { id: 'domain', name: 'Domain' },
    { id: 'active', name: 'Active' },
    { id: 'updated_at', name: 'Updated' },
];
const loading = ref(false);
const currentPage = ref(1);
const dataRef = ref<DataDisplayInstance | null>(null);

const refresh = () => dataRef.value?.refresh();
const openContractor = (item: ContractorListItem) => router.visit(`/admin/contractor/edit/${item.id}`);
const enterContractor = (item: ContractorListItem) => router.visit(`/admin/contractor/goto/${item.id}`);
const addContractor = () => router.visit('/admin/contractor/new');
const toggleSortOrder = () => {
    filterForm.sortOrder = filterForm.sortOrder === 'asc' ? 'desc' : 'asc';
    refresh();
};
const clearFilters = () => {
    filterForm.name = '';
};

watch([() => filterForm.name, () => filterForm.sortBy, () => filterForm.sortOrder, () => filterForm.perPage], () => {
    currentPage.value = 1;
    refresh();
});
watch(currentPage, () => refresh());
watch(filterForm, (form) => {
    localStorage.setItem('admin-contractor-preferences', JSON.stringify({
        name: form.name,
        listMode: form.listMode,
        sortBy: form.sortBy,
        sortOrder: form.sortOrder,
        perPage: form.perPage,
    }));
}, { deep: true });
</script>
