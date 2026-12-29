<script setup>
import draggable from 'vuedraggable';
import { nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { isPhotosField, photoLimits } from '@/lib/photos';
import { reportDrag, reportFieldDragOptions, startReportFieldDrag, stopReportFieldDrag } from '@/lib/reportDrag';
import { fieldWidth, fitRow } from '@/lib/reportRows';
import { reportFlowAlignClass, reportPhotoSlotStyle, reportValueAlignClass, sharedPhotoRuns } from '@/lib/reportStyle';

const props = defineProps({
    rows: { type: Array, required: true },
    sectionId: { type: String, required: true },
    canEdit: { type: Boolean, default: true },
    selectedId: { type: String, default: null },
});

const emit = defineEmits(['select']);

const gaps = reactive({});
const emptyDrop = ref([]);
let stopResize = () => {};

watch(
    () => props.rows.map((row) => row.id).join('|'),
    () => {
        props.rows.forEach((row) => {
            if (!gaps[row.id]) {
                gaps[row.id] = [];
            }
        });
    },
    { immediate: true },
);

function runsFor(row) {
    return sharedPhotoRuns(row.blocks);
}

function hidesOwnTiles(row, block) {
    return runsFor(row).some((run) => run.blocks.some((item) => item.id === block.id));
}

function runTiles(run) {
    return run.blocks.flatMap((block) => {
        const count = Math.min(8, Math.max(1, photoLimits(block.config).max));

        return Array.from({ length: count }, (_, index) => ({ key: `${block.id}-${index}` }));
    });
}

function pruneRows() {
    for (let index = props.rows.length - 1; index >= 0; index -= 1) {
        if (props.rows[index].blocks.length === 0) {
            props.rows.splice(index, 1);
        }
    }
}

function ensureReportStyle(block) {
    if (!block.reportStyle) {
        block.reportStyle = {};
    }
}

function fitRows() {
    props.rows.forEach((row) => fitRow(row.blocks));
}

function materializeGaps() {
    const nextRows = [];

    props.rows.forEach((row) => {
        nextRows.push(row);
        const pending = gaps[row.id] ?? [];

        if (pending.length === 0) {
            return;
        }

        const rowId = crypto.randomUUID();
        pending.forEach((block) => {
            ensureReportStyle(block);
            block.reportStyle.row = rowId;
            block.reportStyle.width = fieldWidth(block.reportStyle.width);
        });
        fitRow(pending);
        nextRows.push({
            id: rowId,
            blocks: pending.splice(0, pending.length),
        });
    });

    if (emptyDrop.value.length > 0) {
        const rowId = crypto.randomUUID();
        emptyDrop.value.forEach((block) => {
            ensureReportStyle(block);
            block.reportStyle.row = rowId;
        });
        nextRows.push({
            id: rowId,
            blocks: emptyDrop.value.splice(0, emptyDrop.value.length),
        });
    }

    props.rows.splice(0, props.rows.length, ...nextRows);
}

function settleDrag() {
    materializeGaps();
    pruneRows();
    fitRows();
}

function onDragStart() {
    startReportFieldDrag();
}

function onDragEnd() {
    stopReportFieldDrag();
}

function onRowChange(row, event) {
    if (event.added) {
        ensureReportStyle(event.added.element);
    }
}

function onEmptyChange(event) {
    if (event.added?.element) {
        ensureReportStyle(event.added.element);
    }
}

function onGapChange(_row, event) {
    if (event.added?.element) {
        ensureReportStyle(event.added.element);
    }
}

watch(
    () => reportDrag.active,
    (active, wasActive) => {
        if (wasActive && !active) {
            nextTick(() => settleDrag());
        }
    },
);

function startResize(row, index, event) {
    if (!props.canEdit) {
        return;
    }
    const rowEl = event.currentTarget.closest('[data-report-row]');
    const rowWidth = rowEl?.getBoundingClientRect().width || 1;
    const pair = index < row.blocks.length - 1;
    const left = row.blocks[index];
    const right = pair ? row.blocks[index + 1] : null;
    const startX = event.clientX;
    const startLeft = fieldWidth(left.reportStyle.width);
    const startRight = right ? fieldWidth(right.reportStyle.width) : 0;
    const others = row.blocks.reduce((total, block, blockIndex) => {
        if (blockIndex === index || (pair && blockIndex === index + 1)) {
            return total;
        }

        return total + fieldWidth(block.reportStyle.width);
    }, 0);
    const minimum = 12;

    function move(moveEvent) {
        const delta = Math.round(((moveEvent.clientX - startX) / rowWidth) * 100);
        if (pair) {
            const total = startLeft + startRight;
            const next = Math.max(minimum, Math.min(total - minimum, startLeft + delta));
            left.reportStyle.width = next;
            right.reportStyle.width = total - next;

            return;
        }
        const max = Math.max(minimum, 100 - others);
        left.reportStyle.width = Math.max(minimum, Math.min(max, startLeft + delta));
    }

    function stop() {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', stop);
        stopResize = () => {};
    }

    stopResize = stop;
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', stop);
}

onBeforeUnmount(() => stopResize());
</script>

<template>
    <div class="flex flex-col">
        <template v-for="row in rows" :key="row.id">
            <div data-report-row class="bg-muted/30 rounded-md border border-dashed p-1" style="container-type: inline-size">
                <draggable
                    v-bind="reportFieldDragOptions"
                    :list="row.blocks"
                    :group="{ name: `report-fields-${sectionId}`, pull: true, put: true }"
                    :sort="true"
                    :disabled="!canEdit"
                    :animation="150"
                    direction="horizontal"
                    :empty-insert-threshold="0"
                    filter=".resize-handle"
                    :prevent-on-filter="false"
                    item-key="id"
                    class="flex min-h-16 w-full items-stretch"
                    @start="onDragStart"
                    @end="onDragEnd"
                    @change="onRowChange(row, $event)"
                >
                    <template #item="{ element, index }">
                        <div class="relative min-w-0 px-1" :style="{ width: `${fieldWidth(element.reportStyle?.width)}%` }">
                            <div
                                class="h-full cursor-grab rounded-md border bg-background px-3 py-2"
                                role="button"
                                :aria-label="element.label"
                                :class="[
                                    selectedId === element.id && 'border-primary',
                                    element.reportStyle?.textSize === 'lg' ? 'text-lg' : element.reportStyle?.textSize === 'sm' ? 'text-sm' : 'text-base',
                                    element.reportStyle?.tone === 'accent' ? 'border-l-4 border-l-primary' : '',
                                    element.reportStyle?.tone === 'muted' ? 'text-muted-foreground' : '',
                                ]"
                                @click="emit('select', element.id)"
                            >
                                <div :class="element.reportStyle?.label === 'left' ? 'flex items-baseline gap-2' : 'flex flex-col'">
                                    <span v-if="element.reportStyle?.label !== 'none'" class="text-muted-foreground text-xs">{{ element.label }}</span>
                                    <span class="block min-w-0 flex-1 truncate" :class="reportValueAlignClass(element.reportStyle?.align)">{{ element.reportStyle?.label === 'none' ? element.label : 'Value' }}</span>
                                </div>
                                <div
                                    v-if="isPhotosField(element.type) && !hidesOwnTiles(row, element)"
                                    class="mt-2 flex flex-wrap items-start gap-2"
                                    :class="element.reportStyle?.photoLayout === 'flow' ? reportFlowAlignClass(element.reportStyle?.align) : ''"
                                    style="container-type: inline-size"
                                >
                                    <div
                                        v-for="tile in Math.min(8, Math.max(1, photoLimits(element.config).max))"
                                        :key="tile"
                                        class="bg-muted min-w-0 rounded"
                                        :class="element.reportStyle?.photoLayout === 'grid' ? 'overflow-hidden' : ''"
                                        :style="reportPhotoSlotStyle(element.reportStyle?.photoColumns, null, element.reportStyle?.photoRatio)"
                                    />
                                </div>
                            </div>
                            <div
                                v-if="canEdit"
                                class="resize-handle absolute inset-y-2 right-0 z-20 w-3 translate-x-1/2 cursor-col-resize touch-none"
                                role="separator"
                                aria-orientation="vertical"
                                :aria-label="`Resize ${element.label}`"
                                @pointerdown.stop="startResize(row, index, $event)"
                            >
                                <span class="bg-muted-foreground/80 pointer-events-none absolute inset-y-1 left-1/2 w-1 -translate-x-1/2 rounded-full" />
                            </div>
                        </div>
                    </template>
                </draggable>
                <div
                    v-for="run in runsFor(row)"
                    :key="run.id"
                    class="mt-1 flex flex-wrap items-start gap-2"
                    :class="run.layout === 'flow' ? reportFlowAlignClass(run.align) : ''"
                    :style="{ width: `${run.width}%`, marginLeft: `${run.offset}%`, containerType: 'inline-size' }"
                >
                    <div
                        v-for="tile in runTiles(run)"
                        :key="tile.key"
                        class="bg-muted min-w-0 rounded"
                        :style="reportPhotoSlotStyle(run.columns, null, run.ratio)"
                    />
                </div>
            </div>
            <draggable
                v-bind="reportFieldDragOptions"
                :list="gaps[row.id]"
                :group="{ name: `report-fields-${sectionId}`, pull: true, put: true }"
                :sort="false"
                :disabled="!canEdit"
                direction="vertical"
                :empty-insert-threshold="8"
                item-key="id"
                class="rounded-md"
                :class="reportDrag.active ? 'border-primary/40 my-1 flex min-h-16 items-stretch border border-dashed p-1' : 'h-3'"
                @start="onDragStart"
                @end="onDragEnd"
                @change="onGapChange(row, $event)"
            >
                <template #item="{ element }">
                    <div class="bg-background min-w-0 flex-1 rounded-md border px-3 py-2 text-sm">
                        {{ element.label }}
                    </div>
                </template>
            </draggable>
        </template>
        <div v-if="rows.length === 0" class="relative">
            <draggable
                v-bind="reportFieldDragOptions"
                :list="emptyDrop"
                :group="{ name: `report-fields-${sectionId}`, pull: true, put: true }"
                :sort="false"
                :disabled="!canEdit"
                direction="vertical"
                item-key="id"
                class="flex min-h-16 items-stretch rounded-md border border-dashed p-1"
                @start="onDragStart"
                @end="onDragEnd"
                @change="onEmptyChange"
            >
                <template #item="{ element }">
                    <div class="bg-background min-w-0 flex-1 rounded-md border px-3 py-2 text-sm">
                        {{ element.label }}
                    </div>
                </template>
            </draggable>
            <p
                v-if="emptyDrop.length === 0"
                class="text-muted-foreground pointer-events-none absolute inset-0 flex items-center px-3 text-sm"
            >
                Drag a field here.
            </p>
        </div>
    </div>
</template>
