<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Save, SkipBack, Trash2 } from 'lucide-vue-next';
import { ref, watch } from 'vue';

import DeleteModal from '@/components/DeleteModal.vue';
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import currencyRoutes from '@/routes/admin/currency';

const props = defineProps<{
    currency: {
        id: string;
        name: string;
        symbol: string;
    } | null;
}>();

const form = useForm({
    id: props.currency?.id ?? null,
    name: props.currency?.name ?? '',
    symbol: props.currency?.symbol ?? '',
});

const showConfirmDelete = ref(false);

watch(() => props.currency, (currency) => {
    form.id = currency?.id ?? null;
    form.name = currency?.name ?? '';
    form.symbol = currency?.symbol ?? '';
    form.clearErrors();
});

function submitForm(): void {
    if (props.currency?.id) {
        form.put(currencyRoutes.update.url(props.currency.id));

        return;
    }

    form.post(currencyRoutes.create.url());
}

function deleteCurrency(): void {
    if (!props.currency?.id) {
        return;
    }

    form.delete(currencyRoutes.delete.url(props.currency.id));
}
</script>

<template>
    <AppLayout :title="currency?.id ? 'Edit Currency' : 'New Currency'">
        <div class="p-4 pb-28">
            <form id="currencyForm" @submit.prevent="submitForm">
                <div class="flex flex-wrap justify-between">
                    <Card class="mx-auto mt-2 w-full p-4 md:w-2/3 lg:w-1/2">
                        <CardTitle class="text-center">Currency</CardTitle>

                        <div v-if="form.id" class="mr-2 pt-2">
                            <InputLabel for="id">ID</InputLabel>
                            <TextInput id="id" v-model="form.id" type="text" class="mt-1 block w-full" placeholder="ID" readonly="true" />
                        </div>

                        <div class="mr-2 pt-2">
                            <InputLabel for="name">Name</InputLabel>
                            <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required placeholder="USD" autocomplete="off" />
                            <InputError class="mt-2" :message="form.errors.name" />
                        </div>

                        <div class="mr-2 pt-2">
                            <InputLabel for="symbol">Symbol</InputLabel>
                            <TextInput id="symbol" v-model="form.symbol" type="text" class="mt-1 block w-full" required placeholder="$" autocomplete="off" />
                            <InputError class="mt-2" :message="form.errors.symbol" />
                        </div>
                    </Card>
                </div>

                <div class="fixed right-0 bottom-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                    <div class="flex justify-center px-4 py-3">
                        <Button class="mr-2" type="submit" variant="success" :disabled="form.processing">
                            <Save class="mr-1" />
                            <span v-if="form.id">Update</span>
                            <span v-else>Create</span>
                        </Button>
                        <Button class="mr-2" type="button" variant="neutral" @click="router.visit(currencyRoutes.list.url())">
                            <SkipBack class="mr-1" />{{ form.id ? 'Cancel' : 'Back' }}
                        </Button>
                        <Button v-if="currency" type="button" variant="destructive" @click="showConfirmDelete = true">
                            <Trash2 class="mr-1" />Delete
                        </Button>
                    </div>
                </div>
            </form>
        </div>
        <DeleteModal :show="showConfirmDelete" item_type="currency" :item_id="currency?.id" :name="currency?.name" @delete="deleteCurrency" @close="showConfirmDelete = false" />
    </AppLayout>
</template>
