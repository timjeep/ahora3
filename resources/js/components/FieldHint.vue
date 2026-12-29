<script setup>
import { CircleHelp } from 'lucide-vue-next';
import { computed } from 'vue';

import { Label } from '@/components/ui/label';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { fieldDescription, fieldTooltip } from '@/lib/fieldHints';
import { isRequiredField } from '@/lib/requiredFields';

const props = defineProps({
    block: { type: Object, required: true },
    plain: { type: Boolean, default: false },
});

const description = computed(() => fieldDescription(props.block));
const tooltip = computed(() => fieldTooltip(props.block));
const required = computed(() => isRequiredField(props.block));
</script>

<template>
    <div>
        <div class="flex items-center gap-1.5">
            <p v-if="plain" class="text-sm">{{ block.label }}</p>
            <Label v-else>
                {{ block.label }}<span v-if="required"> *</span>
            </Label>
            <span v-if="required" class="text-muted-foreground text-xs">Required</span>
            <TooltipProvider v-if="tooltip" :delay-duration="200">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button type="button" class="text-muted-foreground hover:text-foreground inline-flex" :aria-label="tooltip">
                            <CircleHelp class="size-3.5" />
                        </button>
                    </TooltipTrigger>
                    <TooltipContent class="max-w-64">{{ tooltip }}</TooltipContent>
                </Tooltip>
            </TooltipProvider>
        </div>
        <p v-if="description" class="text-muted-foreground mt-1 text-sm">{{ description }}</p>
    </div>
</template>
