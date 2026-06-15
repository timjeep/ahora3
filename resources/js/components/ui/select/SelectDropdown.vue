<script setup lang="ts">
    import { computed } from 'vue';
    import { cn } from '@/lib/utils';
    import { useVModel } from '@vueuse/core';
    import { trans } from 'laravel-vue-i18n';
    import type { HTMLAttributes } from 'vue';

    type DataItem = Record<string, unknown>;
    type DataProp = DataItem[] | Record<string, string>;

    const props = withDefaults(
        defineProps<{
            defaultValue?: string | number | null;
            modelValue?: string | number | null;
            keyIndex?: string;
            valueIndex?: string;
            labelIndex?: string;
            /** Translation key prefix for labels (e.g. 'status' → trans('status.' + label)) */
            labelTranslation?: string;
            /** Add an empty option at the top (value="") */
            allowEmpty?: boolean;
            /** Label for the empty option when allowEmpty is true */
            emptyLabel?: string;
            dataType?: string;
            data: DataProp;
            placeholder?: string;
            class?: HTMLAttributes['class'];
        }>(),
        {
            keyIndex: 'id',
            valueIndex: 'id',
            labelIndex: 'name',
            dataType: 'model',
        }
    );

    function formatLabel(value: unknown): string {
        const label = String(value ?? '');
        if (props.labelTranslation) {
            const translated = trans(`${props.labelTranslation}.${label}`);
            return translated !== `${props.labelTranslation}.${label}` ? translated : label;
        }
        return label;
    }

    const dataArray = computed<DataItem[]>(() =>
        Array.isArray(props.data) ? props.data : []
    );

    const emits = defineEmits<{
        (e: 'update:modelValue', payload: string | number | null): void;
    }>();

    const modelValue = useVModel(props, 'modelValue', emits, {
        passive: true,
        defaultValue: props.defaultValue,
    });
    </script>
    
    <template>
        <select 
            ref="input"
            data-slot="select"
            :value="modelValue || ''"
            @change="(e) => { const v = (e.target as HTMLSelectElement).value; $emit('update:modelValue', v === '' ? null : v); }"
            :class="
                cn(
                    'text-foreground placeholder:text-muted-foreground selection:bg-primary selection:text-primary-foreground dark:bg-input/30 border-input h-9 w-full min-w-0 rounded-md border bg-transparent px-3 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
                    'focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]',
                    'aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive',
                    props.class,
                )
            "	>
            <option v-if="placeholder" value="" disabled>{{ placeholder }}</option>
            <option v-else-if="allowEmpty" value="">{{ emptyLabel ?? '' }}</option>
            <option v-if="dataType=='list'" :key="index" :value="label" v-for="(label,index) in data">{{ formatLabel(label) }}</option>
            <option v-if="dataType=='array'" :key="index" :value="index" v-for="(label,index) in data">{{ formatLabel(label) }}</option>
            <option v-if="dataType=='assoc'" :key="key" :value="key" v-for="(label, key) in data">{{ formatLabel(props.labelTranslation ? key : label) }}</option>
            <option v-if="dataType=='model'" :key="String((item as DataItem).id)" :value="(item as DataItem)['id']" v-for="item in dataArray">{{ formatLabel((item as DataItem)[labelIndex]) }}</option>
            <option v-if="dataType=='object'" :key="String((item as DataItem)[keyIndex])" :value="(item as DataItem)[valueIndex]" v-for="item in dataArray">{{ formatLabel((item as DataItem)[labelIndex]) }}</option>
        </select>
    </template>

    <style scoped>
    [data-slot='select'] {
        color-scheme: light dark;
    }

    [data-slot='select'] option,
    [data-slot='select'] optgroup {
        background-color: var(--popover);
        color: var(--popover-foreground);
    }

    [data-slot='select'] option:checked {
        background-color: var(--accent);
        color: var(--accent-foreground);
    }
    </style>