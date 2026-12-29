<template>
    <AppLayout title="Invoices">
        <div class="w-full px-4 py-6 sm:px-6 lg:px-8">
            <Card class="mb-6 p-4">
                <CardTitle class="text-lg mb-4">Filters & Settings</CardTitle>
                <div class="flex flex-wrap gap-4">
                    <div>
                        <Label class="block mb-1">Name</Label>
                        <TextInput v-model="filterForm.name" type="text" placeholder="Number or client" />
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
                ref="dataInvoiceRef"
                :mode="filterForm.listMode"
                :pagination="{ enabled: true, perPage: filterForm.perPage, currentPage: currentPage }"
                :infinite-scroll="{ enabled: false }"
                :loading="loading"
                empty-message="No invoices yet."
                :ajax="{
                    enabled: true,
                    url: '/invoice/data',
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
                <template #list-item="{ item }: { item: InvoiceListItem }">
                    <div class="p-1 w-full bg-gray-50 dark:bg-gray-800">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center justify-center mr-2">
                                <Receipt class="w-8 h-8 p-1 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                            </div>
                            <div class="flex-1 space-y-1">
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Number:</span>
                                        <span>{{ item.number || 'Not Set' }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Client:</span>
                                        <span>{{ item.client?.name || 'Not Set' }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex-1 space-y-1">
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Amount:</span>
                                        <span>{{ item.amount ?? '—' }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Status:</span>
                                        <span>{{ item.status || 'Not Set' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <template #tile-item="{ item }: { item: InvoiceListItem }">
                    <div class="rounded-lg shadow-md p-1 hover:shadow-lg transition-shadow bg-gray-50 dark:bg-gray-800 h-full">
                        <div class="flex items-center justify-center text-sm text-gray-700 dark:text-gray-300">
                            <span class="text-lg font-medium text-center">{{ item.number || 'Unknown' }}</span>
                        </div>
                        <div class="flex items-center justify-center">
                            <Receipt class="w-32 h-32 p-2 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                        </div>
                        <div class="mt-1 space-y-1 text-center text-sm text-gray-700 dark:text-gray-300">
                            <div class="truncate">{{ item.client?.name || 'No client' }}</div>
                            <div>{{ item.status || 'Not Set' }}</div>
                        </div>
                    </div>
                </template>
            </DataDisplay>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { FunnelX, MoveDown, MoveUp, Receipt } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import DataDisplay from '@/components/DataDisplay.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface InvoiceListItem {
    id: string;
    number?: string;
    amount?: string | number;
    status?: string;
    client?: { name?: string } | null;
}

interface DataDisplayInstance {
    refresh: () => void;
}

const savedPreferences = JSON.parse(localStorage.getItem('invoice-preferences') || '{}');

const filterForm = useForm({
    name: savedPreferences.name || '',
    listMode: savedPreferences.listMode || 'list',
    sortBy: savedPreferences.sortBy || 'number',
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
    { id: 'number', name: 'Number' },
    { id: 'amount', name: 'Amount' },
    { id: 'status', name: 'Status' },
];

const loading = ref(false);
const currentPage = ref(1);
const dataInvoiceRef = ref<DataDisplayInstance | null>(null);

const loadInvoices = () => {
    dataInvoiceRef.value?.refresh();
};

const handlePageChange = () => {
    loadInvoices();
};

const handleItemClick = (item: InvoiceListItem) => {
    router.visit(`/invoice/${item.id}`);
};

const handleModeChange = (mode: string) => {
    filterForm.listMode = mode;
};

const handleDataError = (error: unknown) => {
    console.error('DataDisplay error:', error);
};

const handleRefresh = () => {};

const toggleSortOrder = () => {
    filterForm.sortOrder = filterForm.sortOrder === 'asc' ? 'desc' : 'asc';
    loadInvoices();
};

const clearFilters = () => {
    filterForm.name = '';
};

watch([() => filterForm.name, () => filterForm.sortBy, () => filterForm.sortOrder, () => filterForm.perPage], () => {
    currentPage.value = 1;
    dataInvoiceRef.value?.refresh();
});

watch(currentPage, () => {
    dataInvoiceRef.value?.refresh();
});

watch(filterForm, (newForm) => {
    localStorage.setItem('invoice-preferences', JSON.stringify({
        name: newForm.name,
        listMode: newForm.listMode,
        sortBy: newForm.sortBy,
        sortOrder: newForm.sortOrder,
        perPage: newForm.perPage,
    }));
}, { deep: true });
</script>
