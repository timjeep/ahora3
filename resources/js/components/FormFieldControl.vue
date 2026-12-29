<script setup>
import { computed } from 'vue';

import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fieldPlaceholder, selectPrompt } from '@/lib/fieldHints';
import { areaFromSquareMillimetres, areaLabel, areaToSquareMillimetres, lengthFromMillimetres, lengthLabel, lengthToMillimetres } from '@/utils/units';

const props = defineProps({
    block: { type: Object, required: true },
    modelValue: { default: null },
    units: { type: String, default: 'metric' },
});

const emit = defineEmits(['update:modelValue']);

const value = computed(() => (props.modelValue && typeof props.modelValue === 'object' ? props.modelValue : {}));

function patch(next) {
    emit('update:modelValue', { ...value.value, ...next });
}

const scale = computed(() => props.block.config?.scale || 'short');

const distanceText = computed({
    get() {
        return value.value.mm === undefined || value.value.mm === null ? '' : String(lengthFromMillimetres(value.value.mm, scale.value, props.units));
    },
    set(next) {
        patch({ mm: next === '' ? null : lengthToMillimetres(next, scale.value, props.units) });
    },
});

const ohmsText = computed({
    get() {
        return value.value.milliohms === undefined || value.value.milliohms === null ? '' : String(Number(value.value.milliohms) / 1000);
    },
    set(next) {
        patch({ milliohms: next === '' ? null : Number(next) * 1000 });
    },
});

function rows(key) {
    return Array.isArray(value.value[key]) ? value.value[key] : [];
}

function setRows(key, next) {
    patch({ [key]: next });
}

function addRow(key, blank) {
    setRows(key, [...rows(key), blank]);
}

function areaText(mm2) {
    if (mm2 === undefined || mm2 === null || mm2 === '') {
        return '';
    }

    return String(areaFromSquareMillimetres(mm2, props.units));
}

function setRunArea(index, shown) {
    const next = rows('runs').map((run, item) => item === index
        ? { ...run, size_mm2: shown === '' ? null : areaToSquareMillimetres(shown, props.units) }
        : run);
    setRows('runs', next);
}

function lengthText(mm, itemScale) {
    if (mm === undefined || mm === null || mm === '') {
        return '';
    }

    return String(lengthFromMillimetres(mm, itemScale, props.units));
}

function setPointLength(index, shown) {
    const next = rows('points').map((point, item) => item === index
        ? { ...point, length_mm: shown === '' ? null : lengthToMillimetres(shown, 'short', props.units) }
        : point);
    setRows('points', next);
}

function setPipe(field, shown, itemScale) {
    patch({ [field]: shown === '' ? null : lengthToMillimetres(shown, itemScale, props.units) });
}
</script>

<template>
    <Input
        v-if="['text', 'number', 'date', 'time', 'datetime', 'phone', 'email', 'range'].includes(block.type)"
        :model-value="value.text ?? ''"
        :type="block.type === 'number' || block.type === 'range' ? 'number' : block.type === 'datetime' ? 'datetime-local' : block.type === 'date' ? 'date' : block.type === 'time' ? 'time' : block.type === 'email' ? 'email' : block.type === 'phone' ? 'tel' : 'text'"
        :placeholder="fieldPlaceholder(block)"
        @update:model-value="patch({ text: $event })"
    />
    <textarea
        v-else-if="block.type === 'longtext'"
        :value="value.text ?? ''"
        rows="4"
        :placeholder="fieldPlaceholder(block)"
        class="border-input bg-background placeholder:text-muted-foreground mt-1 w-full rounded-md border px-3 py-2 text-sm"
        @input="patch({ text: $event.target.value })"
    />
    <input v-else-if="block.type === 'boolean'" :checked="!!value.checked" type="checkbox" class="mt-2" @change="patch({ checked: $event.target.checked })" />
    <div v-else-if="block.type === 'select'" class="flex flex-col gap-2">
        <div v-if="block.config?.style === 'radio'" class="flex flex-col gap-1">
            <label v-for="option in block.config?.options ?? []" :key="option" class="flex items-center gap-2 text-sm">
                <input
                    :type="block.config?.multiple ? 'checkbox' : 'radio'"
                    :checked="block.config?.multiple ? (value.options ?? []).includes(option) : value.option === option"
                    @change="block.config?.multiple
                        ? patch({ options: $event.target.checked ? [...(value.options ?? []), option] : (value.options ?? []).filter((item) => item !== option) })
                        : patch({ option })"
                />
                {{ option }}
            </label>
        </div>
        <select
            v-else
            :multiple="!!block.config?.multiple"
            class="border-input bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm"
            :value="block.config?.multiple ? (value.options ?? []) : (value.option ?? '')"
            @change="block.config?.multiple
                ? patch({ options: Array.from($event.target.selectedOptions).map((option) => option.value) })
                : patch({ option: $event.target.value })"
        >
            <option v-if="!block.config?.multiple" value="">{{ selectPrompt(block) }}</option>
            <option v-for="option in block.config?.options ?? []" :key="option" :value="option">{{ option }}</option>
        </select>
        <Input v-if="block.config?.allowOther" :model-value="value.other ?? ''" placeholder="Other" @update:model-value="patch({ other: $event })" />
    </div>
    <div v-else-if="block.type === 'distance'">
        <Input v-model="distanceText" type="number" :placeholder="fieldPlaceholder(block)" />
        <p class="text-muted-foreground mt-1 text-xs">{{ lengthLabel(scale, units) }}. Stored in millimetres.</p>
    </div>
    <div v-else-if="block.type === 'ohms'">
        <Input v-model="ohmsText" type="number" :placeholder="fieldPlaceholder(block)" />
        <p class="text-muted-foreground mt-1 text-xs">Ohms. Stored in milliohms.</p>
    </div>
    <div v-else-if="block.type === 'pipe'" class="grid gap-2 sm:grid-cols-2">
        <Input :model-value="lengthText(value.length_mm, 'long')" type="number" :placeholder="`Length (${lengthLabel('long', units)})`" @update:model-value="setPipe('length_mm', $event, 'long')" />
        <Input :model-value="lengthText(value.diameter_mm, 'short')" type="number" :placeholder="`Diameter (${lengthLabel('short', units)})`" @update:model-value="setPipe('diameter_mm', $event, 'short')" />
    </div>
    <div v-else-if="block.type === 'issues'" class="flex flex-col gap-2">
        <div v-for="(item, index) in rows('items')" :key="index" class="grid gap-2 sm:grid-cols-[6rem_1fr]">
            <select class="border-input bg-background rounded-md border px-2 py-2 text-sm" :value="item.severity" @change="setRows('items', rows('items').map((row, itemIndex) => itemIndex === index ? { ...row, severity: $event.target.value } : row))">
                <option value="H">High</option>
                <option value="M">Medium</option>
                <option value="L">Low</option>
            </select>
            <Input :model-value="item.description" placeholder="Description" @update:model-value="setRows('items', rows('items').map((row, itemIndex) => itemIndex === index ? { ...row, description: $event } : row))" />
        </div>
        <button type="button" class="text-left text-sm underline" @click="addRow('items', { severity: 'M', description: '' })">Add issue</button>
    </div>
    <div v-else-if="block.type === 'grounding'" class="flex flex-col gap-2">
        <div v-for="(point, index) in rows('points')" :key="index" class="grid gap-2 sm:grid-cols-2">
            <Input :model-value="point.label" placeholder="Point" @update:model-value="setRows('points', rows('points').map((row, itemIndex) => itemIndex === index ? { ...row, label: $event } : row))" />
            <Input :model-value="lengthText(point.length_mm, 'short')" type="number" :placeholder="lengthLabel('short', units)" @update:model-value="setPointLength(index, $event)" />
        </div>
        <button type="button" class="text-left text-sm underline" @click="addRow('points', { label: '', length_mm: null })">Add point</button>
    </div>
    <div v-else-if="block.type === 'electrical'" class="flex flex-col gap-2">
        <div v-for="(run, index) in rows('runs')" :key="index" class="grid gap-2 sm:grid-cols-3">
            <Input :model-value="run.from" placeholder="From" @update:model-value="setRows('runs', rows('runs').map((row, itemIndex) => itemIndex === index ? { ...row, from: $event } : row))" />
            <Input :model-value="run.to" placeholder="To" @update:model-value="setRows('runs', rows('runs').map((row, itemIndex) => itemIndex === index ? { ...row, to: $event } : row))" />
            <Input :model-value="areaText(run.size_mm2)" type="number" :placeholder="areaLabel(units)" @update:model-value="setRunArea(index, $event)" />
        </div>
        <button type="button" class="text-left text-sm underline" @click="addRow('runs', { from: '', to: '', size_mm2: null })">Add run</button>
    </div>
    <div v-else-if="block.type === 'deload'" class="flex flex-col gap-2">
        <div v-for="(row, index) in rows('rows')" :key="index" class="grid gap-2 sm:grid-cols-2">
            <Input :model-value="row.equipment" placeholder="Equipment" @update:model-value="setRows('rows', rows('rows').map((item, itemIndex) => itemIndex === index ? { ...item, equipment: $event } : item))" />
            <Input :model-value="row.weight_g" type="number" placeholder="Weight (g)" @update:model-value="setRows('rows', rows('rows').map((item, itemIndex) => itemIndex === index ? { ...item, weight_g: $event } : item))" />
        </div>
        <button type="button" class="text-left text-sm underline" @click="addRow('rows', { equipment: '', weight_g: '' })">Add row</button>
    </div>
    <div v-else-if="block.type === 'battery'" class="flex flex-col gap-2">
        <div v-for="(string, index) in rows('strings')" :key="index" class="grid gap-2 sm:grid-cols-3">
            <Input :model-value="string.name" placeholder="String" @update:model-value="setRows('strings', rows('strings').map((item, itemIndex) => itemIndex === index ? { ...item, name: $event } : item))" />
            <Input :model-value="string.batteries?.[0]?.charging" type="number" placeholder="Charging V" @update:model-value="setRows('strings', rows('strings').map((item, itemIndex) => itemIndex === index ? { ...item, batteries: [{ ...(item.batteries?.[0] ?? {}), charging: $event }] } : item))" />
            <Input :model-value="string.batteries?.[0]?.discharging" type="number" placeholder="Discharging V" @update:model-value="setRows('strings', rows('strings').map((item, itemIndex) => itemIndex === index ? { ...item, batteries: [{ ...(item.batteries?.[0] ?? {}), discharging: $event }] } : item))" />
        </div>
        <button type="button" class="text-left text-sm underline" @click="addRow('strings', { name: '', batteries: [{ charging: '', discharging: '' }] })">Add string</button>
    </div>
    <div v-else-if="block.type === 'bom'" class="flex flex-col gap-2">
        <div v-for="(line, index) in rows('lines')" :key="index" class="grid gap-2 sm:grid-cols-3">
            <Input :model-value="line.category" placeholder="Category" @update:model-value="setRows('lines', rows('lines').map((item, itemIndex) => itemIndex === index ? { ...item, category: $event } : item))" />
            <Input :model-value="line.item" placeholder="Item" @update:model-value="setRows('lines', rows('lines').map((item, itemIndex) => itemIndex === index ? { ...item, item: $event } : item))" />
            <Input :model-value="line.quantity" type="number" placeholder="Qty" @update:model-value="setRows('lines', rows('lines').map((item, itemIndex) => itemIndex === index ? { ...item, quantity: $event } : item))" />
        </div>
        <button type="button" class="text-left text-sm underline" @click="addRow('lines', { category: '', item: '', quantity: 1 })">Add line</button>
    </div>
    <p v-else-if="block.type === 'static'" class="text-muted-foreground text-sm">{{ block.label }}</p>
    <p v-else-if="block.type === 'table'" class="text-muted-foreground text-sm">{{ (block.config?.columns ?? []).join(', ') }}</p>
    <Label v-else class="text-muted-foreground text-sm">{{ block.label }}</Label>
</template>
