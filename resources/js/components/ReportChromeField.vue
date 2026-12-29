<script setup>
import { computed, ref } from 'vue';

import ReportChromeEditor from '@/components/ReportChromeEditor.vue';
import Label from '@/components/ui/label/Label.vue';
import { reportTokenButtons } from '@/lib/reportChrome';

const props = defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    modelValue: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    logos: { type: Object, default: () => ({}) },
    tall: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);
const tokens = computed(() => reportTokenButtons(props.logos));
const editor = ref(null);

function insert(token) {
    if (props.disabled) {
        return;
    }

    editor.value?.insertToken(token);
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <Label :for="id" class="leading-normal">{{ label }}</Label>
        <div class="flex flex-wrap gap-2">
            <button
                v-for="item in tokens"
                :key="item.id"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs"
                :disabled="disabled"
                @mousedown.prevent
                @click="insert(item.id)"
            >
                <img v-if="item.image" :src="item.image" alt="" class="h-4 max-w-8 object-contain" />
                {{ item.label }}
            </button>
        </div>
        <ReportChromeEditor
            :id="id"
            ref="editor"
            :label="label"
            :model-value="modelValue"
            :disabled="disabled"
            :tall="tall"
            @update:model-value="emit('update:modelValue', $event)"
        />
    </div>
</template>
