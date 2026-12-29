<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

defineProps({
    quotes: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: false },
});
</script>

<template>
    <AppLayout title="Quotes">
        <Head title="Quotes" />
        <div class="flex flex-col gap-4 p-6">
            <div class="flex items-center justify-between">
                <h1 class="text-xl font-semibold">Quotes</h1>
                <Button v-if="canEdit" type="button" @click="router.visit('/quote/new')">New quote</Button>
            </div>
            <div class="overflow-hidden rounded-md border">
                <table class="w-full text-sm">
                    <thead class="bg-muted text-left">
                        <tr>
                            <th class="px-3 py-2">Number</th>
                            <th class="px-3 py-2">Client</th>
                            <th class="px-3 py-2">Amount</th>
                            <th class="px-3 py-2">Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="quote in quotes" :key="quote.id" class="border-t">
                            <td class="px-3 py-2">{{ quote.number }}</td>
                            <td class="px-3 py-2">{{ quote.client?.name }}</td>
                            <td class="px-3 py-2">{{ quote.amount }}</td>
                            <td class="px-3 py-2">{{ quote.status }}</td>
                            <td class="px-3 py-2 text-right">
                                <Button variant="outline" size="sm" type="button" @click="router.visit(`/quote/${quote.id}`)">Open</Button>
                            </td>
                        </tr>
                        <tr v-if="quotes.length === 0">
                            <td colspan="5" class="text-muted-foreground px-3 py-6">No quotes yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
