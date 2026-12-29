<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps({
    quote: { type: Object, default: null },
    clients: { type: Array, default: () => [] },
    sites: { type: Array, default: () => [] },
    jobs: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: true },
});

const form = useForm({
    number: props.quote?.number ?? '',
    client_id: props.quote?.client_id ?? '',
    site_id: props.quote?.site_id ?? '',
    field_job_id: props.quote?.field_job_id ?? '',
    status: props.quote?.status ?? 'draft',
    amount: props.quote?.amount ?? 0,
    notes: props.quote?.notes ?? '',
});

function submit() {
    if (props.quote?.id) {
        form.put(`/quote/${props.quote.id}`);
    } else {
        form.post('/quote');
    }
}
</script>

<template>
    <AppLayout title="Quote">
        <Head title="Quote" />
        <form class="mx-auto flex max-w-xl flex-col gap-4 p-6" @submit.prevent="submit">
            <h1 class="text-xl font-semibold">{{ quote ? quote.number : 'New quote' }}</h1>
            <div>
                <Label for="number">Number</Label>
                <Input id="number" v-model="form.number" :disabled="!canEdit" />
            </div>
            <div>
                <Label for="amount">Amount</Label>
                <Input id="amount" v-model="form.amount" type="number" step="0.01" :disabled="!canEdit" />
            </div>
            <div>
                <Label for="status">Status</Label>
                <select id="status" v-model="form.status" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                    <option v-for="status in statuses" :key="status" :value="status">{{ status }}</option>
                </select>
            </div>
            <div>
                <Label for="client">Client</Label>
                <select id="client" v-model="form.client_id" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                    <option value="">None</option>
                    <option v-for="client in clients" :key="client.id" :value="client.id">{{ client.name }}</option>
                </select>
            </div>
            <div>
                <Label for="site">Site</Label>
                <select id="site" v-model="form.site_id" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                    <option value="">None</option>
                    <option v-for="site in sites" :key="site.id" :value="site.id">{{ site.name }}</option>
                </select>
            </div>
            <div>
                <Label for="job">Job</Label>
                <select id="job" v-model="form.field_job_id" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                    <option value="">None</option>
                    <option v-for="job in jobs" :key="job.id" :value="job.id">{{ job.name }}</option>
                </select>
            </div>
            <div>
                <Label for="notes">Notes</Label>
                <textarea id="notes" v-model="form.notes" class="border-input bg-background min-h-24 w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit" />
            </div>
            <Button v-if="canEdit" type="submit" :disabled="form.processing">Save</Button>
        </form>
    </AppLayout>
</template>
