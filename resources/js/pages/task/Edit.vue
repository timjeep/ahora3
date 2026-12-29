<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps({
    task: { type: Object, default: null },
    forms: { type: Array, default: () => [] },
    kinds: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: true },
});

const form = useForm({
    name: props.task?.name ?? '',
    form_id: props.task?.form_id ?? '',
    section_kinds: props.task?.section_kinds ?? [],
});

const availableKinds = computed(() => {
    const selected = props.forms.find((item) => item.id === form.form_id);
    const defined = selected?.definition?.sections?.map((section) => section.kind) ?? props.kinds;

    return [...new Set(defined)];
});

function toggle(kind) {
    if (form.section_kinds.includes(kind)) {
        form.section_kinds = form.section_kinds.filter((item) => item !== kind);
    } else {
        form.section_kinds = [...form.section_kinds, kind];
    }
}

function submit() {
    if (props.task?.id) {
        form.put(`/task/${props.task.id}`);
    } else {
        form.post('/task');
    }
}
</script>

<template>
    <AppLayout :title="task ? 'Edit task' : 'New task'">
        <Head :title="task ? 'Edit task' : 'New task'" />
        <form class="mx-auto flex max-w-xl flex-col gap-4 p-6" @submit.prevent="submit">
            <h1 class="text-xl font-semibold">{{ task ? 'Edit task' : 'New task' }}</h1>
            <div>
                <Label for="name">Name</Label>
                <Input id="name" v-model="form.name" :disabled="!canEdit" />
            </div>
            <div>
                <Label for="form_id">Published form</Label>
                <select id="form_id" v-model="form.form_id" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                    <option value="">Select a form</option>
                    <option v-for="item in forms" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <p v-if="form.errors.form_id" class="text-destructive text-sm">{{ form.errors.form_id }}</p>
            </div>
            <div>
                <Label>Sections used on the job</Label>
                <label v-for="kind in availableKinds" :key="kind" class="mt-2 flex items-center gap-2 text-sm capitalize">
                    <input type="checkbox" :checked="form.section_kinds.includes(kind)" :disabled="!canEdit" @change="toggle(kind)" />
                    {{ kind }}
                </label>
                <p v-if="form.errors.section_kinds" class="text-destructive text-sm">{{ form.errors.section_kinds }}</p>
            </div>
            <Button v-if="canEdit" type="submit" :disabled="form.processing">Save</Button>
        </form>
    </AppLayout>
</template>
