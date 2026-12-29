<template>
    <AppLayout title="Clients">
        <template #header>
            <Button type="button" @click="addClient" variant="add" size="sm"><CirclePlus class="mr-1" />Add Client</Button>
        </template>
        <div class="w-full px-4 py-6 sm:px-6 lg:px-8">
            <Card class="mb-6 p-4">
                <CardTitle class="text-lg mb-4">Filters & Settings</CardTitle>
                <div class="flex flex-wrap gap-4">
                    <div class="flex flex-wrap gap-4">
                        <div>
                            <Label class="block mb-1">Name</Label>
                            <TextInput
                                v-model="filterForm.name"
                                type="text"
                                placeholder="Name"
                            />
                        </div>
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
                                @click="toggleSortOrder"
                                variant="outline"
                                :title="filterForm.sortOrder === 'asc' ? 'Ascending' : 'Descending'"
                                class="h-9"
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
                ref="dataClientRef"
                :mode="filterForm.clientMode"
                :pagination="{ enabled: true, perPage: filterForm.perPage, currentPage: currentPage }"
                :infinite-scroll="{ enabled: false }"
                :loading="loading"
                :ajax="{
                    enabled: true,
                    url: '/contractor/client/data',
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
                <template #list-item="{ item }: { item: ClientListItem }">
                    <div class="p-1 w-full bg-gray-50 dark:bg-gray-800">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center justify-center mr-2">
                                <KeyRound class="w-8 h-8 p-1 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                            </div>
                            <div class="flex-1 space-y-1">
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Name:</span>
                                        <span>{{ item.name || 'Not Set' }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Email:</span>
                                        <span>{{ item.email || 'Not Set' }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex-1 space-y-1">
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Telephone:</span>
                                        <span>{{ item.telephone || 'Not Set' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <template #tile-item="{ item }: { item: ClientListItem }">
                    <div class="rounded-lg shadow-md p-1 hover:shadow-lg transition-shadow bg-gray-50 dark:bg-gray-800 h-full">
                        <div class="flex items-center justify-center space-y-0 text-sm text-gray-700 dark:text-gray-300">
                            <div class="flex items-center space-x-2">
                                <span class="text-lg font-medium text-center">{{ item.name || 'Unknown' }}</span>
                            </div>
                        </div>
                        <div class="flex items-center justify-center">
                            <KeyRound class="w-32 h-32 p-2 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                        </div>
                        <div class="flex items-center justify-center space-y-0 text-sm text-gray-700 dark:text-gray-300 mt-1 min-w-0">
                            <div class="flex items-center space-x-2 min-w-0 max-w-full">
                                <span class="truncate" :title="item.email || 'Unknown'">{{ item.email || 'Unknown' }}</span>
                            </div>
                        </div>
                    </div>
                </template>
            </DataDisplay>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CirclePlus, KeyRound, MoveUp, MoveDown, FunnelX } from "lucide-vue-next";
import { ref, watch, computed } from 'vue';

import DataDisplay from '@/components/DataDisplay.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface ClientListItem {
    id: string;
    name?: string;
    email?: string;
    telephone?: string;
}

interface DataDisplayInstance {
    refresh: () => void;
}

const savedPreferences = JSON.parse(localStorage.getItem('client-preferences') || '{}');

const filterForm = useForm({
    name: savedPreferences.name || '',
    clientMode: savedPreferences.clientMode || 'list',
    sortBy: savedPreferences.sortBy || 'name',
    sortOrder: savedPreferences.sortOrder || 'asc',
    perPage: savedPreferences.perPage || 20,
});

const ajaxParams = computed(() => {
    const { clientMode, ...params } = filterForm.data();
    return params;
});

const perPageOptions = [
    { id: '10', name: '10' },
    { id: '20', name: '20' },
    { id: '50', name: '50' },
    { id: '100', name: '100' }
];

const loading = ref(false);
const currentPage = ref(1);

const sortByOptions = [
    { id: 'name', name: 'Name' },
    { id: 'email', name: 'Email' },
    { id: 'telephone', name: 'Telephone' },
];

const dataClientRef = ref<DataDisplayInstance | null>(null);

const loadClients = async () => {
    if (dataClientRef.value) {
        dataClientRef.value.refresh();
    }
};

const handlePageChange = () => {
    loadClients();
};

const handleItemClick = (item: ClientListItem) => {
    router.visit(`/contractor/client/${item.id}`);
};

const handleModeChange = (mode: string) => {
    filterForm.clientMode = mode;
};

const handleDataError = (error: unknown) => {
    console.error('DataDisplay error:', error);
};

const handleRefresh = () => {
};

const toggleSortOrder = () => {
    filterForm.sortOrder = filterForm.sortOrder === 'asc' ? 'desc' : 'asc';
    loadClients();
};

const clearFilters = () => {
    filterForm.name = '';
};

const addClient = () => {
    router.visit('/contractor/client/new');
};

watch([() => filterForm.name, () => filterForm.sortBy, () => filterForm.sortOrder, () => filterForm.perPage], () => {
    currentPage.value = 1;
    if (dataClientRef.value) {
        dataClientRef.value.refresh();
    }
});

watch(currentPage, () => {
    if (dataClientRef.value) {
        dataClientRef.value.refresh();
    }
});

watch(filterForm, (newForm) => {
    const preferences = {
        name: newForm.name,
        clientMode: newForm.clientMode,
        sortBy: newForm.sortBy,
        sortOrder: newForm.sortOrder,
        perPage: newForm.perPage,
    };
    localStorage.setItem('client-preferences', JSON.stringify(preferences));
}, { deep: true });
</script>
