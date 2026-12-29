<template>
    <AppLayout title="Sites">
        <template #header>
            <Button type="button" @click="addSite" variant="add" size="sm"><CirclePlus class="mr-1" />Add Site</Button>
        </template>
        <div class="w-full px-4 py-6 sm:px-6 lg:px-8">
            <Card class="mb-6 p-4">
                <CardTitle class="text-lg mb-4">Filters & Settings</CardTitle>
                <div class="flex flex-wrap gap-4">
                    <div class="flex flex-wrap items-end gap-4">
                        <div>
                            <Label class="block mb-1">Name</Label>
                            <TextInput
                                v-model="filterForm.name"
                                type="text"
                                placeholder="Name or identifier"
                            />
                        </div>
                        <div class="w-56">
                            <Label class="block mb-1">Client</Label>
                            <SmartSelect
                                v-model="filterForm.client_id"
                                placeholder="Owner or co-owner"
                                dataType="model"
                                endpoint="/site/clients"
                                queryParam="search"
                                :minChars="0"
                                :multiple="false"
                                labelIndex="name"
                                valueIndex="id"
                                class="mt-0 block w-full"
                            />
                        </div>
                        <div>
                            <Label class="block mb-1">Island</Label>
                            <TextInput
                                v-model="filterForm.island"
                                type="text"
                                placeholder="Island"
                            />
                        </div>
                        <div class="w-48">
                            <Label class="block mb-1">Country</Label>
                            <SmartSelect
                                v-model="filterForm.country_code"
                                placeholder="Country"
                                dataType="model"
                                :endpoint="select.country.url()"
                                queryParam="search"
                                :minChars="0"
                                :multiple="false"
                                labelIndex="name"
                                valueIndex="code"
                                class="mt-0 block w-full"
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

            <!-- Site Data -->
            <DataDisplay
                ref="dataSiteRef"
                :mode="filterForm.siteMode"
                :view-modes="{
                    list: { enabled: true, label: 'List', icon: List },
                    tiles: { enabled: true, label: 'Tiles', icon: Grid3X3 },
                    map: { enabled: true, label: 'Map', icon: Map },
                }"
                :pagination="{ enabled: filterForm.siteMode !== 'map', perPage: filterForm.perPage, currentPage: currentPage }"
                :infinite-scroll="{ enabled: false }"
                :loading="loading"
                :ajax="{
                    enabled: true,
                    url: siteRoutes.data.url(),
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
                <template #map-view="{ items }: { items: SiteListItem[] }">
                    <SiteMap :sites="items" @select="handleItemClick" />
                </template>
                <!-- List Item Template -->
                <template #list-item="{ item }: { item: SiteListItem }">
                    <div class="p-1 w-full bg-gray-50 dark:bg-gray-800">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center justify-center mr-2">
                                <img v-if="item.avatar" :src="item.avatar" class="w-8 h-8 p-1 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                                <MapPinned v-else class="w-8 h-8 p-1 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                            </div>
                            <!-- Left Column: Status & Details -->
                            <div class="flex-1 space-y-1">
                                <!-- Site Details -->
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Name:</span>
                                        <span>{{ item.name || 'Not Set' }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Identifier:</span>
                                        <span>{{ item.identifier || 'Unknown' }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Client Owner:</span>
                                        <span>{{ siteOwnerClient(item)?.name || 'Not Set' }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex-1 space-y-1">
                                <!-- Site Details -->
                                <div class="space-y-0 text-sm text-gray-700 dark:text-gray-300">
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Country:</span>
                                        <span>{{ item.country?.name || 'Unknown' }}</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <span class="font-medium">Island:</span>
                                        <span>{{ item.island || 'Not Set' }}</span>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </template>

                <!-- Tile Item Template -->
                <template #tile-item="{ item }: { item: SiteListItem }">
                    <div class="rounded-lg shadow-md p-1 hover:shadow-lg transition-shadow bg-gray-50 dark:bg-gray-800 h-full">
                        <!-- Site Details -->
                        <div class="flex items-center justify-center w-full min-w-0 px-1 text-sm text-gray-700 dark:text-gray-300">
                            <div class="flex w-full min-w-0 max-w-full flex-col items-stretch gap-0.5">
                                <span
                                    class="block w-full min-w-0 truncate text-center text-lg font-medium"
                                    :title="item.name || 'Unknown'"
                                >{{ item.name || 'Unknown' }}</span>
                                <span
                                    class="block w-full min-w-0 truncate text-center text-lg font-medium"
                                    :title="item.identifier || 'Unknown'"
                                >{{ item.identifier || 'Unknown' }}</span>
                            </div>
                        </div>
                        <div class="flex items-center justify-center">
                            <img v-if="item.avatar" :src="item.avatar" class="w-32 h-32 p-2 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                            <MapPinned v-else class="w-32 h-32 p-2 bg-gray-100 dark:bg-gray-900 rounded-lg" />
                        </div>
                        <div class="flex items-center justify-center space-y-0 text-sm text-gray-700 dark:text-gray-300 mt-1 min-w-0">
                            <div class="flex items-center space-x-2 min-w-0 max-w-full">
                                <span class="truncate" :title="item.island || 'Unknown'">{{ item.island || 'Unknown' }}</span>
                            </div>
                        </div>
                     </div>
                </template>
            </DataDisplay>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { router, useForm, usePage, Head } from '@inertiajs/vue3';
import { CirclePlus, FunnelX, Grid3X3, List, Map, MapPinned, MoveDown, MoveUp, Send } from "lucide-vue-next";
import { ref, onMounted, watch, computed } from 'vue';

import DataDisplay from '@/components/DataDisplay.vue';
import SiteMap from '@/components/SiteMap.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import SmartSelect from '@/components/ui/select/SmartSelect.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import select from '@/routes/select';
import siteRoutes from '@/routes/site';


// Type for DataDisplay component instance
interface DataDisplayInstance {
    refresh: () => void;
}

const props = defineProps({
});

const page = usePage();

const OWNER_MAIN = 1;

type SiteClient = {
    name?: string;
    pivot?: { owner?: number };
};

type SiteListItem = {
    id: string;
    name?: string;
    identifier?: string;
    latitude?: number | null;
    longitude?: number | null;
    location?: { latitude?: number; longitude?: number; coordinates?: number[] } | null;
    clients?: SiteClient[];
    avatar?: string;
    email?: string;
    lastlogin_at?: string;
    role_assignments?: Array<{
        role_id: string;
        roleable_id: string;
        role?: { name?: string };
        roleable?: { name?: string };
    }>;
};

function siteOwnerClient(site: SiteListItem): SiteClient | null {
    return site.clients?.find((client) => Number(client.pivot?.owner) === OWNER_MAIN) ?? null;
}

// Load saved preferences from localStorage
const savedPreferences = JSON.parse(localStorage.getItem('site-preferences') || '{}');

const filterForm = useForm({
    name: savedPreferences.name || '',
    client_id: savedPreferences.client_id || null,
    country_code: savedPreferences.country_code || null,
    island: savedPreferences.island || '',
    siteMode: savedPreferences.siteMode || 'list',
    sortBy: savedPreferences.sortBy || 'name',
    sortOrder: savedPreferences.sortOrder || 'asc',
    perPage: savedPreferences.perPage || 20,
});

const ajaxParams = computed(() => {
    const { siteMode, ...params } = filterForm.data();
    if (siteMode === 'map') {
        params.map = 1;
    }

    return params;
});

const perPageOptions = [
    { id: '10', name: '10' },
    { id: '20', name: '20' },
    { id: '50', name: '50' },
    { id: '100', name: '100' }
];
// Site data state
//const sites = ref([]);
const loading = ref(false);
const error = ref(null);
const totalItems = ref(0);
const currentPage = ref(1);

// Select dropdown data
const sortByOptions = [
    { id: 'name', name: 'Name' },
    { id: 'email', name: 'Email' },
];

// Debug log to see what's loaded
//console.log('Initial siteMode:', filterForm.siteMode, 'from localStorage:', localStorage.getItem('site-mode'));

const dataSiteRef = ref<DataDisplayInstance | null>(null);

// Load site data
const loadSites = async () => {
    if (dataSiteRef.value) {
        dataSiteRef.value.refresh();
    }
};

// Handle page change
const handlePageChange = (pageNum: number) => {
    loadSites();
};

// Handle item click
const handleItemClick = (item: SiteListItem) => {
    router.visit(siteRoutes.view.url([item.id]));
};

// Handle mode change
const handleModeChange = (mode: string) => {
    filterForm.siteMode = mode;
};

// Handle data error
const handleDataError = (error: unknown) => {
    console.error('DataDisplay error:', error);
};

// Handle refresh
const handleRefresh = () => {
//    loadSites();
};

// Toggle sort order
const toggleSortOrder = () => {
    filterForm.sortOrder = filterForm.sortOrder === 'asc' ? 'desc' : 'asc';
    loadSites();
};

const clearFilters = () => {
    filterForm.name = '';
    filterForm.client_id = null;
    filterForm.country_code = null;
    filterForm.island = '';
};

// Add site function
const addSite = () => {
    router.visit(siteRoutes.new.url());
};

// Invite site function
const inviteSite = () => {
    router.visit(invitation.new.url());
};

// Edit site function
const editSite = (item: SiteListItem) => {
    router.visit(siteRoutes.edit.url([item.id]));
};

// Watch for site filter changes (exclude siteMode to avoid reload on list/tile toggle)
watch([() => filterForm.name, () => filterForm.client_id, () => filterForm.country_code, () => filterForm.island, () => filterForm.sortBy, () => filterForm.sortOrder, () => filterForm.perPage], () => {
    currentPage.value = 1;
    console.log('watch filterForm.data(): ', filterForm.data());
    if (dataSiteRef.value) {
        console.log('watch dataSiteRef.value.refresh(): ');
        dataSiteRef.value.refresh();
    }
});

// Watch for page changes
watch(currentPage, (newPage) => {
    console.log('watch currentPage: ', newPage);
    if (dataSiteRef.value) {
        dataSiteRef.value.refresh();
    }
});

// Watch for filterForm changes to persist to localStorage
watch(filterForm, (newForm) => {
    const preferences = {
        name: newForm.name,
        client_id: newForm.client_id,
        country_code: newForm.country_code,
        island: newForm.island,
        siteMode: newForm.siteMode,
        sortBy: newForm.sortBy,
        sortOrder: newForm.sortOrder,
        perPage: newForm.perPage,
    };
    localStorage.setItem('site-preferences', JSON.stringify(preferences));
}, { deep: true });
</script>