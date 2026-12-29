<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    label: string;
    selected: string | null;
    choices: Array<{ value: string; label: string; icon?: Component }>;
    icon?: Component;
}>();

const emit = defineEmits<{
    select: [value: string];
}>();
</script>

<template>
    <div class="space-y-2">
        <p class="text-sm font-medium">{{ label }}</p>
        <div
            class="inline-flex flex-wrap gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800"
            role="group"
            :aria-label="label"
        >
            <button
                v-for="choice in choices"
                :key="choice.value"
                type="button"
                :aria-pressed="selected === choice.value"
                :class="[
                    'flex items-center rounded-md px-3.5 py-1.5 text-sm transition-colors',
                    selected === choice.value
                        ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                        : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                ]"
                @click="emit('select', choice.value)"
            >
                <component :is="choice.icon ?? icon" v-if="choice.icon || icon" class="-ml-1 h-4 w-4" />
                <span :class="choice.icon || icon ? 'ml-1.5' : ''">{{ choice.label }}</span>
            </button>
        </div>
    </div>
</template>
