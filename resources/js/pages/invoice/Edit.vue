<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps({
    invoice: { type: Object, default: null },
    clients: { type: Array, default: () => [] },
    quotes: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: true },
});

const form = useForm({
    number: props.invoice?.number ?? '',
    client_id: props.invoice?.client_id ?? '',
    quote_id: props.invoice?.quote_id ?? '',
    status: props.invoice?.status ?? 'draft',
    amount: props.invoice?.amount ?? 0,
    notes: props.invoice?.notes ?? '',
});

function submit() {
    form.put(`/invoice/${props.invoice.id}`);
}
</script>

<template>
    <AppLayout title="Invoice">
        <Head title="Invoice" />
        <form class="mx-auto flex max-w-xl flex-col gap-4 p-6" @submit.prevent="submit">
            <h1 class="text-xl font-semibold">{{ invoice.number }}</h1>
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
                <Label for="quote">Quote</Label>
                <select id="quote" v-model="form.quote_id" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                    <option value="">None</option>
                    <option v-for="quote in quotes" :key="quote.id" :value="quote.id">{{ quote.number }}</option>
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
