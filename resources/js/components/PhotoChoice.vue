<script setup lang="ts">
import { Button } from '@/components/ui/button';

type Choice = {
    id: string;
    url: string;
    label: string;
    current?: boolean;
};

const props = withDefaults(defineProps<{
    title: string;
    items?: Choice[];
    selectable?: boolean;
    hint?: string;
}>(), {
    items: () => [],
    selectable: true,
    hint: '',
});

const emit = defineEmits<{
    close: [];
    select: [id: string];
}>();

function choose(item: Choice): void {
    if (!props.selectable || item.current) {
        return;
    }

    emit('select', item.id);
}
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4">
        <div class="bg-background text-foreground w-full max-w-lg rounded-lg border p-4 shadow-lg">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold">{{ title }}</h2>
                <Button type="button" size="sm" variant="outline" @click="emit('close')">Close</Button>
            </div>
            <p v-if="hint" class="text-muted-foreground mb-3 text-sm">{{ hint }}</p>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <button
                    v-for="item in items"
                    :key="item.id"
                    type="button"
                    class="overflow-hidden rounded-md border text-left"
                    :class="item.current ? 'ring-2 ring-primary' : ''"
                    :disabled="!selectable || item.current"
                    @click="choose(item)"
                >
                    <img :src="item.url" :alt="item.label" class="h-28 w-full object-cover" />
                    <p class="px-2 py-1 text-xs">{{ item.label }}</p>
                </button>
            </div>
        </div>
    </div>
</template>
