<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { Save, SkipBack } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import SmartSelect from '@/components/ui/select/SmartSelect.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { jobStatusLabel } from '@/lib/jobStatus';

const props = defineProps({
    job: { type: Object, default: null },
    tasks: { type: Array, default: () => [] },
    sites: { type: Array, default: () => [] },
    clients: { type: Array, default: () => [] },
    vehicles: { type: Array, default: () => [] },
    crew: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: true },
    canFill: { type: Boolean, default: false },
});

const attached = props.job?.task_templates?.map((task) => task.id) ?? [];

const form = useForm({
    name: props.job?.name ?? '',
    task_template_ids: attached.length ? attached : (props.job?.task_template_id ? [props.job.task_template_id] : []),
    assigned_on: String(props.job?.assigned_on ?? '').slice(0, 10),
    site_id: props.job?.site_id || null,
    client_id: props.job?.client_id || null,
    vehicle_id: props.job?.vehicle_id || null,
    po_number: props.job?.po_number ?? '',
    scope: props.job?.scope ?? '',
    notes: props.job?.notes ?? '',
    assignee_ids: props.job?.assignees?.map((user) => user.id) ?? [],
    status: props.job?.status ?? 'created',
});

const taskToAdd = ref(null);

const siteOptions = computed(() => props.sites.map((site) => ({
    id: site.id,
    name: site.identifier ? `${site.identifier} ${site.name}` : site.name,
})));

const vehicleOptions = computed(() => props.vehicles.map((vehicle) => ({
    id: vehicle.id,
    name: vehicle.name || vehicle.licence || 'Vehicle',
})));

const availableTasks = computed(() => props.tasks.filter((task) => !form.task_template_ids.includes(task.id)));

function taskName(id) {
    return props.tasks.find((task) => task.id === id)?.name
        ?? props.job?.task_templates?.find((task) => task.id === id)?.name
        ?? 'Task';
}

function addTask(id) {
    const taskId = id ?? taskToAdd.value;
    if (!taskId || form.task_template_ids.includes(taskId)) {
        taskToAdd.value = null;
        return;
    }
    form.task_template_ids = [...form.task_template_ids, taskId];
    taskToAdd.value = null;
}

function removeTask(index) {
    form.task_template_ids = form.task_template_ids.filter((_, item) => item !== index);
}

function moveTask(index, direction) {
    const next = index + direction;
    if (next < 0 || next >= form.task_template_ids.length) {
        return;
    }
    const ids = [...form.task_template_ids];
    const [task] = ids.splice(index, 1);
    ids.splice(next, 0, task);
    form.task_template_ids = ids;
}

function submit() {
    if (props.job?.id) {
        form.put(`/job/${props.job.id}`);
    } else {
        form.post('/job');
    }
}

function setStatus(status) {
    router.post(`/job/${props.job.id}/status`, { status });
}
</script>

<template>
    <AppLayout title="Job">
        <Head :title="job?.name || 'Job'" />
        <form class="flex w-full flex-col gap-4 px-4 pt-6 pb-24 sm:px-6 lg:px-8" @submit.prevent="submit">
            <div class="flex flex-col gap-1">
                <div class="flex items-center justify-between gap-2">
                    <h1 class="text-xl font-semibold">{{ job ? job.name : 'New job' }}</h1>
                    <div v-if="job" class="flex gap-2">
                        <Button v-if="canFill" variant="outline" size="sm" type="button" @click="router.visit(`/job/${job.id}/fill`)">Fill</Button>
                        <Button variant="outline" size="sm" type="button" @click="router.visit(`/job/${job.id}/report`)">Report</Button>
                    </div>
                </div>
                <p class="text-muted-foreground text-sm"><span class="text-destructive">*</span> Required</p>
            </div>
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-6">
                    <Label for="name"><span>Name<span class="text-destructive" aria-hidden="true"> *</span><span class="sr-only">required</span></span></Label>
                    <Input id="name" v-model="form.name" required :disabled="!canEdit" :aria-invalid="form.errors.name ? true : undefined" :aria-describedby="form.errors.name ? 'name-error' : undefined" />
                    <p v-if="form.errors.name" id="name-error" class="text-destructive text-sm">{{ form.errors.name }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-3">
                    <Label for="assigned_on"><span>Date<span class="text-destructive" aria-hidden="true"> *</span><span class="sr-only">required</span></span></Label>
                    <Input id="assigned_on" v-model="form.assigned_on" type="date" class="w-full max-w-48" required :disabled="!canEdit" :aria-invalid="form.errors.assigned_on ? true : undefined" :aria-describedby="form.errors.assigned_on ? 'assigned-on-error' : undefined" />
                    <p v-if="form.errors.assigned_on" id="assigned-on-error" class="text-destructive text-sm">{{ form.errors.assigned_on }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-3">
                    <Label for="po_number">PO number</Label>
                    <Input id="po_number" v-model="form.po_number" :disabled="!canEdit" />
                    <p v-if="form.errors.po_number" class="text-destructive text-sm">{{ form.errors.po_number }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-5">
                    <Label for="client"><span>Client<span class="text-destructive" aria-hidden="true"> *</span><span class="sr-only">required</span></span></Label>
                    <SmartSelect
                        id="client"
                        v-model="form.client_id"
                        dataType="model"
                        labelIndex="name"
                        valueIndex="id"
                        :data="clients"
                        :disabled="!canEdit"
                        :minChars="0"
                        aria-required="true"
                        :aria-invalid="form.errors.client_id ? true : undefined"
                        :aria-describedby="form.errors.client_id ? 'client-error' : undefined"
                        placeholder="Select a client"
                    />
                    <p v-if="form.errors.client_id" id="client-error" class="text-destructive text-sm">{{ form.errors.client_id }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-7">
                    <Label for="site"><span>Site<span class="text-destructive" aria-hidden="true"> *</span><span class="sr-only">required</span></span></Label>
                    <SmartSelect
                        id="site"
                        v-model="form.site_id"
                        dataType="model"
                        labelIndex="name"
                        valueIndex="id"
                        :data="siteOptions"
                        :disabled="!canEdit"
                        :minChars="0"
                        aria-required="true"
                        :aria-invalid="form.errors.site_id ? true : undefined"
                        :aria-describedby="form.errors.site_id ? 'site-error' : undefined"
                        placeholder="Select a site"
                    />
                    <p v-if="form.errors.site_id" id="site-error" class="text-destructive text-sm">{{ form.errors.site_id }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-2 lg:col-span-12" role="group" aria-labelledby="tasks-label" aria-required="true" :aria-invalid="form.errors.task_template_ids ? true : undefined" :aria-describedby="form.errors.task_template_ids ? 'tasks-error' : undefined">
                    <Label id="tasks-label"><span>Tasks<span class="text-destructive" aria-hidden="true"> *</span><span class="sr-only">required</span></span></Label>
                    <div v-for="(id, index) in form.task_template_ids" :key="`${id}-${index}`" class="flex flex-wrap items-center gap-2">
                        <span class="min-w-0 flex-1 text-sm">{{ index + 1 }}. {{ taskName(id) }}</span>
                        <Button type="button" variant="outline" size="sm" :disabled="!canEdit || index === 0" @click="moveTask(index, -1)">Up</Button>
                        <Button type="button" variant="outline" size="sm" :disabled="!canEdit || index === form.task_template_ids.length - 1" @click="moveTask(index, 1)">Down</Button>
                        <Button type="button" variant="outline" size="sm" :disabled="!canEdit" @click="removeTask(index)">Remove</Button>
                    </div>
                    <SmartSelect
                        v-if="canEdit"
                        id="task"
                        v-model="taskToAdd"
                        dataType="model"
                        labelIndex="name"
                        valueIndex="id"
                        :data="availableTasks"
                        :minChars="0"
                        placeholder="Add a task"
                        @change="addTask"
                    />
                    <p v-if="form.errors.task_template_ids" id="tasks-error" class="text-destructive text-sm">{{ form.errors.task_template_ids }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-8">
                    <Label for="crew"><span>Crew<span class="text-destructive" aria-hidden="true"> *</span><span class="sr-only">required</span></span></Label>
                    <SmartSelect
                        id="crew"
                        v-model="form.assignee_ids"
                        dataType="model"
                        labelIndex="name"
                        valueIndex="id"
                        :data="crew"
                        :multiple="true"
                        :disabled="!canEdit"
                        :minChars="0"
                        aria-required="true"
                        :aria-invalid="form.errors.assignee_ids ? true : undefined"
                        :aria-describedby="form.errors.assignee_ids ? 'crew-error' : undefined"
                        placeholder="Select crew"
                    />
                    <p v-if="form.errors.assignee_ids" id="crew-error" class="text-destructive text-sm">{{ form.errors.assignee_ids }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-4">
                    <Label for="vehicle">Vehicle</Label>
                    <SmartSelect
                        id="vehicle"
                        v-model="form.vehicle_id"
                        dataType="model"
                        labelIndex="name"
                        valueIndex="id"
                        :data="vehicleOptions"
                        :disabled="!canEdit"
                        :minChars="0"
                        placeholder="None"
                    />
                    <p v-if="form.errors.vehicle_id" class="text-destructive text-sm">{{ form.errors.vehicle_id }}</p>
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-6">
                    <Label for="scope">Scope</Label>
                    <textarea id="scope" v-model="form.scope" rows="3" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit" />
                </div>
                <div class="flex min-w-0 flex-col gap-1 lg:col-span-6">
                    <Label for="notes">Notes</Label>
                    <textarea id="notes" v-model="form.notes" rows="3" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit" />
                </div>
                <div v-if="job && canEdit" class="flex flex-col gap-2 lg:col-span-12">
                    <Label>Status</Label>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="status in statuses"
                            :key="status"
                            type="button"
                            size="sm"
                            :variant="form.status === status ? 'default' : 'outline'"
                            @click="form.status = status"
                        >
                            {{ jobStatusLabel(status) }}
                        </Button>
                    </div>
                </div>
                <div v-else-if="job" class="flex flex-wrap items-center gap-2 lg:col-span-12">
                    <span class="text-sm">{{ jobStatusLabel(job.status) }}</span>
                    <Button v-if="canFill && job.status === 'created'" type="button" size="sm" variant="outline" @click="setStatus('in_progress')">Start</Button>
                </div>
            </div>
            <div class="fixed right-0 bottom-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                <div class="flex justify-center py-3">
                    <Button v-if="canEdit" class="mr-2" type="submit" variant="save" :disabled="form.processing">
                        <Save class="mr-1" />{{ job ? 'Update' : 'Save' }}
                    </Button>
                    <Button class="mr-2" type="button" variant="cancel" @click="router.visit('/jobs')">
                        <SkipBack class="mr-1" />{{ canEdit ? 'Cancel' : 'Back' }}
                    </Button>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
