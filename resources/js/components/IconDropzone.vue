<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: File, default: null },
    currentUrl: { type: String, default: '' },
    prompt: { type: String, default: 'Drag an image here, or click to browse.' },
    hint: { type: String, default: 'PNG, JPG, or WebP. Maximum 2 MB.' },
    removeLabel: { type: String, default: 'Remove' },
    alt: { type: String, default: 'Image preview' },
    previewClass: { type: String, default: 'h-16 w-16' },
});

const emit = defineEmits(['update:modelValue', 'remove']);

const dragging = ref(false);
const localError = ref('');
const objectUrl = ref('');
const input = ref(null);
const accepted = ['image/png', 'image/jpeg', 'image/webp'];

watch(() => props.modelValue, (file) => {
    if (objectUrl.value) {
        URL.revokeObjectURL(objectUrl.value);
        objectUrl.value = '';
    }
    if (file instanceof File) {
        objectUrl.value = URL.createObjectURL(file);
    }
});

onBeforeUnmount(() => {
    if (objectUrl.value) {
        URL.revokeObjectURL(objectUrl.value);
    }
});

const preview = computed(() => objectUrl.value || props.currentUrl || '');

function take(file) {
    localError.value = '';
    if (!file) {
        return;
    }
    if (!accepted.includes(file.type)) {
        localError.value = 'Use a PNG, JPG, or WebP image.';
        return;
    }
    emit('update:modelValue', file);
}

function onDrop(event) {
    dragging.value = false;
    take(event.dataTransfer?.files?.[0]);
}

function onBrowse(event) {
    take(event.target.files?.[0]);
    event.target.value = '';
}

function remove() {
    localError.value = '';
    emit('update:modelValue', null);
    emit('remove');
}
</script>

<template>
    <div>
        <button
            type="button"
            class="flex w-full flex-col items-center justify-center gap-3 rounded-lg border border-dashed px-4 py-6 text-center transition-colors"
            :class="dragging ? 'border-primary bg-primary/5' : 'border-input bg-muted/30'"
            @click="input?.click()"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <div class="flex items-center justify-center overflow-hidden rounded-md bg-white" :class="previewClass">
                <img v-if="preview" :src="preview" :alt="alt" class="h-full w-full object-contain" />
            </div>
            <span class="text-sm">{{ prompt }}</span>
            <span class="text-muted-foreground text-xs">{{ hint }}</span>
        </button>
        <input ref="input" type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onBrowse" />
        <p v-if="localError" class="text-destructive mt-2 text-sm">{{ localError }}</p>
        <button v-if="preview" type="button" class="text-muted-foreground mt-2 text-sm underline" @click="remove">{{ removeLabel }}</button>
    </div>
</template>
