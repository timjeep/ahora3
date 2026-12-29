<script setup>
import draggable from 'vuedraggable';

import { reportFieldDragOptions, startReportFieldDrag, stopReportFieldDrag } from '@/lib/reportDrag';

defineProps({
    fields: { type: Array, required: true },
    sectionId: { type: String, required: true },
    canEdit: { type: Boolean, default: true },
    selectedId: { type: String, default: null },
});

const emit = defineEmits(['select']);
</script>

<template>
    <div class="relative">
        <draggable
            v-bind="reportFieldDragOptions"
            :list="fields"
            :group="{ name: `report-fields-${sectionId}`, pull: true, put: true }"
            :sort="true"
            :disabled="!canEdit"
            :animation="150"
            direction="vertical"
            :empty-insert-threshold="0"
            item-key="id"
            class="flex min-h-24 flex-col gap-2"
            @start="startReportFieldDrag"
            @end="stopReportFieldDrag"
        >
            <template #item="{ element }">
                <button
                    type="button"
                    class="cursor-grab rounded-md border bg-background px-3 py-2 text-left text-sm"
                    :class="selectedId === element.id && 'border-primary'"
                    :aria-label="element.label"
                    @click="emit('select', element.id)"
                >
                    {{ element.label }}
                </button>
            </template>
        </draggable>
        <p
            v-if="fields.length === 0"
            class="text-muted-foreground pointer-events-none absolute inset-0 flex items-center px-3 text-sm"
        >
            Drag a field here to leave it off the report.
        </p>
    </div>
</template>
