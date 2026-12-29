<script setup>
import { ChevronLeft, ChevronRight, ClipboardCheck, ClipboardList, ClipboardPenLine } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

import JobFormPages from '@/components/JobFormPages.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { pageFillStatus, pageRequiredComplete } from '@/lib/requiredFields';

const props = defineProps({
    sections: { type: Array, default: () => [] },
    values: { type: Object, required: true },
    comments: { type: Object, required: true },
    units: { type: String, default: 'metric' },
    preview: { type: Boolean, default: false },
    hint: { type: String, default: '' },
    emptyMessage: { type: String, default: 'This form has no pages to preview.' },
    photos: { type: Object, default: () => ({}) },
    deletedPhotos: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['upload', 'change', 'remove', 'restore', 'edit', 'versions', 'removed', 'complete']);

const previewInstance = { equipment_type: null, equipment_id: null, label: '' };
const currentKey = ref(null);
const cardRef = ref(null);

function instancesFor(section) {
    if (!Object.prototype.hasOwnProperty.call(section, 'instances')) {
        return [previewInstance];
    }

    return section.instances ?? [];
}

function decisionKey(block, instance) {
    return `${block.id}|${instance.equipment_type ?? ''}|${instance.equipment_id ?? ''}`;
}

function collectSteps(section, instance, pages, steps) {
    (pages ?? []).forEach((item) => {
        steps.push({
            key: `${section.id}|${instance.equipment_id ?? ''}|${item.id}`,
            section,
            instance,
            page: item,
            empty: false,
        });
        (item.blocks ?? []).forEach((block) => {
            if (block.type !== 'decision') {
                return;
            }

            const selected = props.values[decisionKey(block, instance)]?.option;
            const option = (block.config?.options ?? []).find((entry) => entry.value === selected);

            if (option) {
                collectSteps(section, instance, option.pages ?? [], steps);
            }
        });
    });
}

const steps = computed(() => {
    const collected = [];
    props.sections.forEach((section) => {
        const instances = instancesFor(section);

        if (instances.length === 0) {
            collected.push({
                key: `${section.id}|empty`,
                section,
                instance: previewInstance,
                page: { id: 'empty', title: '', blocks: [] },
                empty: true,
            });

            return;
        }

        instances.forEach((instance) => collectSteps(section, instance, section.pages, collected));
    });

    return collected;
});

const currentIndex = computed(() => {
    const index = steps.value.findIndex((step) => step.key === currentKey.value);

    return index >= 0 ? index : 0;
});

const currentStep = computed(() => steps.value[currentIndex.value] ?? null);

const isLastStep = computed(() => currentIndex.value >= steps.value.length - 1);

function stepComplete(step) {
    if (!step || step.empty) {
        return true;
    }

    return pageRequiredComplete(step.page, step.instance, props.values);
}

function stepStatus(step) {
    if (!step || step.empty) {
        return 'completed';
    }

    return pageFillStatus(step.page, step.instance, props.values, props.comments);
}

function statusIcon(step) {
    const status = stepStatus(step);

    if (status === 'completed') {
        return ClipboardCheck;
    }

    if (status === 'in_progress') {
        return ClipboardPenLine;
    }

    return ClipboardList;
}

function statusLabel(step) {
    const status = stepStatus(step);

    if (status === 'completed') {
        return 'Completed';
    }

    if (status === 'in_progress') {
        return 'In progress';
    }

    return 'Not started';
}

function statusIconClass(step, selected = false) {
    const status = stepStatus(step);

    if (status === 'completed') {
        return 'text-green-500';
    }

    if (status === 'in_progress') {
        return 'text-red-500';
    }

    if (selected) {
        return 'text-primary-foreground';
    }

    return 'text-foreground dark:text-white';
}

const formComplete = computed(() => steps.value.every((step) => stepComplete(step)));

const showCompleted = computed(() => !props.preview && isLastStep.value);

function stepLabel(step, index) {
    const title = (step.page.title ?? '').trim();
    const position = steps.value
        .slice(0, index + 1)
        .filter((item) => item.section.id === step.section.id && item.instance.equipment_id === step.instance.equipment_id).length;
    const kind = step.section.kind.charAt(0).toUpperCase() + step.section.kind.slice(1);
    const instanceLabel = (step.instance.label ?? '').trim();
    const manyInstances = instancesFor(step.section).length > 1;
    const prefix = manyInstances && instanceLabel !== '' ? instanceLabel : (props.sections.length > 1 ? kind : '');
    const fallback = prefix !== '' ? `${prefix} ${position}` : `Page ${position}`;

    if (step.empty) {
        return instanceLabel !== '' ? instanceLabel : kind;
    }

    if (title === '') {
        return fallback;
    }

    return prefix !== '' ? `${prefix}: ${title}` : title;
}

function showStep(index) {
    const step = steps.value[index];

    if (!step || step.key === currentKey.value) {
        return;
    }

    currentKey.value = step.key;
    nextTick(() => cardRef.value?.scrollIntoView({ block: 'start', behavior: 'smooth' }));
}

watch(steps, (next, previous) => {
    if (!currentKey.value || next.some((step) => step.key === currentKey.value)) {
        return;
    }

    const oldIndex = (previous ?? []).findIndex((step) => step.key === currentKey.value);
    const index = oldIndex >= 0 ? Math.min(oldIndex, next.length - 1) : 0;
    currentKey.value = next[index]?.key ?? null;
});
</script>

<template>
    <div class="flex w-full flex-col gap-4">
        <p v-if="hint" class="text-muted-foreground text-sm">{{ hint }}</p>
        <template v-if="currentStep">
            <div v-if="steps.length > 1" class="flex flex-wrap gap-2">
                <Button
                    v-for="(step, index) in steps"
                    :key="step.key"
                    type="button"
                    size="sm"
                    :variant="index === currentIndex ? 'default' : 'outline'"
                    class="gap-1.5"
                    @click="showStep(index)"
                >
                    {{ stepLabel(step, index) }}
                    <component
                        :is="statusIcon(step)"
                        v-if="!preview"
                        class="size-4"
                        :class="statusIconClass(step, index === currentIndex)"
                        :aria-label="statusLabel(step)"
                    />
                </Button>
            </div>
            <div ref="cardRef">
                <Card>
                    <CardHeader class="flex flex-row items-start justify-between gap-3 space-y-0">
                        <div>
                            <CardTitle class="capitalize">{{ currentStep.section.kind }}</CardTitle>
                            <p v-if="currentStep.instance.equipment_id && currentStep.instance.label" class="text-muted-foreground mt-1 text-sm">
                                {{ currentStep.instance.label }}
                            </p>
                            <p v-if="currentStep.page.title" class="text-muted-foreground mt-1 text-sm">{{ currentStep.page.title }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <component
                                :is="statusIcon(currentStep)"
                                v-if="!preview"
                                class="size-5"
                                :class="statusIconClass(currentStep)"
                                :aria-label="statusLabel(currentStep)"
                            />
                            <p class="text-muted-foreground text-sm">Page {{ currentIndex + 1 }} of {{ steps.length }}</p>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <p v-if="currentStep.empty" class="text-muted-foreground text-sm">
                            No {{ currentStep.section.kind }} equipment on this site.
                        </p>
                        <JobFormPages
                            v-else
                            :pages="[{ ...currentStep.page, title: '' }]"
                            :instance="currentStep.instance"
                            :values="values"
                            :comments="comments"
                            :units="units"
                            :inline-decisions="false"
                            :preview="preview"
                            :photos="photos"
                            :deleted-photos="deletedPhotos"
                            @upload="emit('upload', $event)"
                            @change="emit('change', $event)"
                            @remove="emit('remove', $event)"
                            @restore="emit('restore', $event)"
                            @edit="emit('edit', $event)"
                            @versions="emit('versions', $event)"
                            @removed="emit('removed', $event)"
                        />
                    </CardContent>
                </Card>
            </div>
            <div class="flex items-center justify-between gap-3">
                <Button type="button" variant="outline" :disabled="currentIndex === 0" @click="showStep(currentIndex - 1)">
                    <ChevronLeft /> Previous
                </Button>
                <p class="text-muted-foreground text-sm">Page {{ currentIndex + 1 }} of {{ steps.length }}</p>
                <TooltipProvider v-if="showCompleted" :delay-duration="200">
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <span class="inline-flex" :title="formComplete ? undefined : 'Complete the missing fields first.'">
                                <Button type="button" :disabled="!formComplete" @click="emit('complete')">
                                    Completed
                                </Button>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent v-if="!formComplete">Complete the missing fields first.</TooltipContent>
                    </Tooltip>
                </TooltipProvider>
                <Button v-else type="button" variant="outline" :disabled="isLastStep" @click="showStep(currentIndex + 1)">
                    Next <ChevronRight />
                </Button>
            </div>
        </template>
        <p v-else class="text-muted-foreground text-sm">{{ emptyMessage }}</p>
    </div>
</template>
