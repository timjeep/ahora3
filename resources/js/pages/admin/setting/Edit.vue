<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ref, watch } from 'vue';

const props = defineProps({
    setting: { type: Object, default: null },
    types: { type: Array, default: () => [] },
    models: { type: Array, default: () => [] },
});

const form = useForm({
    key: props.setting?.key ?? '',
    type: props.setting?.type ?? 'text',
    value: props.setting?.type === 'boolean' ? Boolean(props.setting?.value) : (props.setting?.value ?? ''),
    model: props.setting?.model ?? '',
    model_id: props.setting?.model_id ?? '',
});

const modelOptions = ref([]);
const loadingOptions = ref(false);

async function loadModelOptions(model) {
    modelOptions.value = [];
    if (!model) {
        return;
    }

    loadingOptions.value = true;
    try {
        const response = await fetch(`/admin/setting/options?model=${encodeURIComponent(model)}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        modelOptions.value = response.ok ? await response.json() : [];
    } finally {
        loadingOptions.value = false;
    }
}

watch(
    () => form.type,
    (type, previous) => {
        if (previous === undefined || type === previous) {
            return;
        }

        form.clearErrors();
        form.model = '';
        form.model_id = '';
        modelOptions.value = [];
        form.value = type === 'boolean' ? false : '';
    },
);

watch(
    () => form.model,
    (model, previous) => {
        if (previous !== undefined && model !== previous) {
            form.model_id = '';
        }

        loadModelOptions(model);
    },
    { immediate: true },
);

function submit() {
    if (props.setting?.id) {
        form.put(`/admin/setting/${props.setting.id}`);
    } else {
        form.post('/admin/setting');
    }
}
</script>

<template>
    <AppLayout title="Setting">
        <Head title="Setting" />
        <form class="mx-auto flex max-w-xl flex-col gap-4 p-6" @submit.prevent="submit">
            <h1 class="text-xl font-semibold">{{ setting ? setting.key : 'New setting' }}</h1>
            <div>
                <Label for="key">Key</Label>
                <Input id="key" v-model="form.key" class="mt-1" />
                <p v-if="form.errors.key" class="text-destructive mt-1 text-sm">{{ form.errors.key }}</p>
            </div>
            <div>
                <Label for="type">Type</Label>
                <SelectDropdown id="type" v-model="form.type" class="mt-1" dataType="object" keyIndex="value" valueIndex="value" labelIndex="name" :data="types" />
                <p v-if="form.errors.type" class="text-destructive mt-1 text-sm">{{ form.errors.type }}</p>
            </div>
            <div v-if="form.type === 'text'">
                <Label for="value">Value</Label>
                <textarea id="value" v-model="form.value" class="border-input bg-background mt-1 min-h-24 w-full rounded-md border px-3 py-2 text-sm" />
                <p v-if="form.errors.value" class="text-destructive mt-1 text-sm">{{ form.errors.value }}</p>
            </div>
            <div v-else-if="form.type === 'integer'">
                <Label for="value">Value</Label>
                <Input id="value" v-model="form.value" type="number" step="1" class="mt-1" />
                <p v-if="form.errors.value" class="text-destructive mt-1 text-sm">{{ form.errors.value }}</p>
            </div>
            <div v-else-if="form.type === 'decimal'">
                <Label for="value">Value</Label>
                <Input id="value" v-model="form.value" type="number" step="any" class="mt-1" />
                <p v-if="form.errors.value" class="text-destructive mt-1 text-sm">{{ form.errors.value }}</p>
            </div>
            <div v-else-if="form.type === 'boolean'" class="flex items-center gap-2">
                <input id="value" v-model="form.value" type="checkbox" class="border-input size-4 rounded" />
                <Label for="value">Enabled</Label>
                <p v-if="form.errors.value" class="text-destructive text-sm">{{ form.errors.value }}</p>
            </div>
            <template v-else-if="form.type === 'model'">
                <div>
                    <Label for="model">Model</Label>
                    <SelectDropdown id="model" v-model="form.model" class="mt-1" dataType="object" keyIndex="value" valueIndex="value" labelIndex="name" :data="models" placeholder="Choose a model" />
                    <p v-if="form.errors.model" class="text-destructive mt-1 text-sm">{{ form.errors.model }}</p>
                </div>
                <div v-if="form.model">
                    <Label for="model_id">Record</Label>
                    <SelectDropdown id="model_id" v-model="form.model_id" class="mt-1" :data="modelOptions" :disabled="loadingOptions" placeholder="Choose a record" />
                    <p v-if="loadingOptions" class="text-muted-foreground mt-1 text-sm">Loading records…</p>
                    <p v-if="form.errors.model_id" class="text-destructive mt-1 text-sm">{{ form.errors.model_id }}</p>
                </div>
            </template>
            <Button type="submit" :disabled="form.processing">Save</Button>
        </form>
    </AppLayout>
</template>
