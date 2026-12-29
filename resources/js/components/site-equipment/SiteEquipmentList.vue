<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, CirclePlus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import DataDisplay from '@/components/DataDisplay.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import { EQUIPMENT_STATUS_OPTIONS, statusLabel } from '@/utils/equipmentStatus';
import { generationLabel } from '@/utils/radioBand';
import { microwaveRoleLabel } from '@/utils/microwaveRole';
import { hasPermission } from '@/utils/permissions';

type EquipmentItem = {
    id: string;
    identifier?: string | null;
    sector?: string | number | null;
    model?: string | null;
    technology?: string | null;
    generation?: string | null;
    edt?: number | null;
    role?: string | null;
    role_label?: string;
    height?: number | null;
    azimuth?: number | null;
    status?: number;
    status_label?: string;
    antenna_order?: number;
    microwave_order?: number;
    fwa_order?: number;
};

const props = withDefaults(
    defineProps<{
        title: string;
        siteId: string;
        dataUrl: string;
        newUrl: string;
        viewUrl: (id: string) => string;
        reorderUrl?: (id: string) => string;
        orderKey?: 'antenna_order' | 'microwave_order' | 'fwa_order';
        sortBy?: string;
        layout?: 'standard' | 'identifier' | 'band';
        enableReorder?: boolean;
        showModelInsteadOfSector?: boolean;
        showMicrowaveRole?: boolean;
        showEdt?: boolean;
        statusOptions?: ReadonlyArray<{ id: number; name: string }>;
        perPage?: number;
        emptyMessage?: string;
    }>(),
    {
        reorderUrl: undefined,
        orderKey: undefined,
        sortBy: undefined,
        layout: 'standard',
        enableReorder: true,
        showModelInsteadOfSector: false,
        showMicrowaveRole: false,
        showEdt: false,
        statusOptions: () => EQUIPMENT_STATUS_OPTIONS,
        perPage: 20,
        emptyMessage: undefined,
    },
);

const canEdit = computed(() => hasPermission('site.edit'));
const dataRef = ref<{ refresh: () => void } | null>(null);
const currentPage = ref(1);

const resolvedSortBy = computed(() => {
    if (props.sortBy) {
        return props.sortBy;
    }

    if (props.enableReorder && props.orderKey) {
        return props.orderKey;
    }

    return 'identifier';
});

const ajaxParams = computed(() => ({
    page: currentPage.value,
    perPage: props.perPage,
    sortBy: resolvedSortBy.value,
    sortOrder: 'asc',
}));

const emptyLabel = computed(
    () => props.emptyMessage ?? `No ${props.title.toLowerCase()} for this site.`,
);

const itemStatus = (item: EquipmentItem) =>
    item.status_label ?? statusLabel(item.status, props.statusOptions);

const itemRole = (item: EquipmentItem) =>
    item.role_label ?? microwaveRoleLabel(item.role);

const refresh = () => dataRef.value?.refresh();

const handleItemClick = (item: EquipmentItem) => {
    router.visit(props.viewUrl(item.id));
};

const reorder = (item: EquipmentItem, direction: 'up' | 'down') => {
    if (!props.enableReorder || !props.orderKey || !props.reorderUrl) {
        return;
    }

    const current = item[props.orderKey] ?? 0;
    const order = direction === 'up' ? Math.max(0, current - 1) : current + 1;

    router.post(props.reorderUrl(item.id), { order }, {
        preserveScroll: true,
        onSuccess: () => refresh(),
    });
};
</script>

<template>
    <Card class="w-full p-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <CardTitle>{{ title }}</CardTitle>
            <Button v-if="canEdit" type="button" variant="add" size="sm" as-child>
                <Link :href="newUrl">
                    <CirclePlus class="mr-1 h-4 w-4" />Add
                </Link>
            </Button>
        </div>

        <DataDisplay
            ref="dataRef"
            mode="list"
            :pagination="{ enabled: true, perPage, currentPage }"
            :infinite-scroll="{ enabled: false }"
            :empty-message="emptyLabel"
            :ajax="{
                enabled: true,
                url: dataUrl,
                method: 'GET',
                params: ajaxParams,
            }"
            class="w-full"
            @item-click="handleItemClick"
            @page-change="(page: number) => { currentPage = page; }"
        >
            <template #list-item="{ item }: { item: EquipmentItem }">
                <div class="flex items-center gap-2 bg-gray-50 p-1 dark:bg-gray-800">
                    <div class="min-w-0 flex-1 text-sm">
                        <div v-if="layout === 'identifier'" class="flex flex-wrap gap-x-4 gap-y-1">
                            <span><span class="font-medium">ID:</span> {{ item.identifier || '—' }}</span>
                        </div>
                        <div v-else-if="layout === 'band'" class="flex flex-wrap gap-x-4 gap-y-1">
                            <span v-if="item.identifier"><span class="font-medium">ID:</span> {{ item.identifier }}</span>
                            <span><span class="font-medium">Band:</span> {{ item.technology || '—' }}</span>
                            <span><span class="font-medium">Generation:</span> {{ generationLabel(item.generation) }}</span>
                            <span v-if="showEdt"><span class="font-medium">EDT:</span> {{ item.edt ?? '—' }}</span>
                            <span><span class="font-medium">Status:</span> {{ itemStatus(item) }}</span>
                        </div>
                        <div v-else class="flex flex-wrap gap-x-4 gap-y-1">
                            <span><span class="font-medium">ID:</span> {{ item.identifier || '—' }}</span>
                            <span v-if="showMicrowaveRole">
                                <span class="font-medium">Role:</span> {{ itemRole(item) }}
                            </span>
                            <span v-if="showModelInsteadOfSector">
                                <span class="font-medium">Model:</span> {{ item.model || '—' }}
                            </span>
                            <span v-else-if="!showMicrowaveRole">
                                <span class="font-medium">Sector:</span> {{ item.sector ?? '—' }}
                            </span>
                            <span><span class="font-medium">Height:</span> {{ item.height ?? '—' }}</span>
                            <span><span class="font-medium">Azimuth:</span> {{ item.azimuth ?? '—' }}</span>
                            <span><span class="font-medium">Status:</span> {{ itemStatus(item) }}</span>
                        </div>
                    </div>
                    <div v-if="canEdit && enableReorder" class="flex shrink-0 gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            class="h-8 w-8"
                            title="Move up"
                            @click.stop="reorder(item, 'up')"
                        >
                            <ArrowUp class="h-4 w-4" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            class="h-8 w-8"
                            title="Move down"
                            @click.stop="reorder(item, 'down')"
                        >
                            <ArrowDown class="h-4 w-4" />
                        </Button>
                    </div>
                </div>
            </template>
        </DataDisplay>
    </Card>
</template>
