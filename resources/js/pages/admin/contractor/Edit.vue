<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { Save, SkipBack, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import BrandUploads from '@/components/BrandUploads.vue';
import DeleteModal from '@/components/DeleteModal.vue';
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import Toggle from '@/components/ui/checkbox/Toggle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps({
    contractor: { type: Object, default: null },
    units: { type: Object, default: () => ({}) },
    currencies: { type: Array, default: () => [] },
});

const form = useForm({
    name: props.contractor?.name ?? '',
    email: props.contractor?.email ?? '',
    telephone: props.contractor?.telephone ?? '',
    domain: props.contractor?.domain ?? '',
    domain2: props.contractor?.domain2 ?? '',
    active: props.contractor?.active ?? true,
    units: props.contractor?.units ?? 'metric',
    currency_id: props.contractor?.currency_id ?? '',
    background_color: props.contractor?.background_color ?? '',
    logo: null,
    icon: null,
    remove_logo: false,
    remove_icon: false,
});

const showConfirmDelete = ref(false);

const colorPicker = computed(() => (/^#[0-9a-fA-F]{6}$/.test(form.background_color) ? form.background_color : '#112233'));

function submit() {
    if (props.contractor?.id) {
        form.put(`/admin/contractor/${props.contractor.id}`);
        return;
    }

    form.post('/admin/contractor/create');
}

function cancel() {
    router.visit('/admin/contractors');
}

function destroy() {
    form.delete(`/admin/contractor/${props.contractor.id}`);
}
</script>

<template>
    <AppLayout :title="contractor?.id ? 'Edit Contractor' : 'Create Contractor'">
        <div class="p-4 pb-28">
            <form @submit.prevent="submit">
                <div class="mx-auto max-w-7xl p-4">
                    <Card class="mb-4 w-full p-4">
                        <CardTitle>{{ contractor?.id ? `Edit Contractor (${contractor.name})` : 'Create Contractor' }}</CardTitle>
                        <CardContent class="space-y-4 p-0 pt-4">
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="name">Name</InputLabel>
                                    <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required placeholder="Contractor name" />
                                    <InputError class="mt-2" :message="form.errors.name" />
                                </div>
                                <div>
                                    <InputLabel for="email">Email</InputLabel>
                                    <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" placeholder="Email" />
                                    <InputError class="mt-2" :message="form.errors.email" />
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="telephone">Telephone</InputLabel>
                                    <TextInput id="telephone" v-model="form.telephone" type="text" class="mt-1 block w-full" placeholder="Telephone" />
                                    <InputError class="mt-2" :message="form.errors.telephone" />
                                </div>
                                <div>
                                    <InputLabel for="units">Units</InputLabel>
                                    <SelectDropdown id="units" v-model="form.units" dataType="assoc" :data="units" class="mt-1 block w-full" placeholder="Units" />
                                    <InputError class="mt-2" :message="form.errors.units" />
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="currency_id">Currency</InputLabel>
                                    <SelectDropdown id="currency_id" v-model="form.currency_id" class="mt-1" :data="currencies" allow-empty empty-label="No currency" />
                                    <InputError class="mt-2" :message="form.errors.currency_id" />
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="domain">Domain</InputLabel>
                                    <TextInput id="domain" v-model="form.domain" type="text" class="mt-1 block w-full" placeholder="example.com" />
                                    <InputError class="mt-2" :message="form.errors.domain" />
                                </div>
                                <div>
                                    <InputLabel for="domain2">Secondary domain</InputLabel>
                                    <TextInput id="domain2" v-model="form.domain2" type="text" class="mt-1 block w-full" placeholder="Secondary domain" />
                                    <InputError class="mt-2" :message="form.errors.domain2" />
                                </div>
                            </div>
                            <div>
                                <InputLabel for="active" class="flex items-center">
                                    <Toggle id="active" v-model="form.active" class="mr-2" />
                                    <span>Active</span>
                                </InputLabel>
                                <InputError class="mt-2" :message="form.errors.active" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card class="mb-4 w-full p-4">
                        <CardTitle>Branding</CardTitle>
                        <CardContent class="space-y-4 p-0 pt-4">
                            <BrandUploads
                                :logo="form.logo"
                                :icon="form.icon"
                                :remove-logo="form.remove_logo"
                                :remove-icon="form.remove_icon"
                                :logo-url="contractor?.logo_url || ''"
                                :icon-url="contractor?.icon_url || ''"
                                :logo-error="form.errors.logo"
                                :icon-error="form.errors.icon"
                                @update:logo="form.logo = $event"
                                @update:icon="form.icon = $event"
                                @update:remove-logo="form.remove_logo = $event"
                                @update:remove-icon="form.remove_icon = $event"
                            />
                            <div class="md:w-1/2">
                                <InputLabel for="background_color">Color scheme</InputLabel>
                                <div class="mt-1 flex items-center gap-3">
                                    <input id="background_color" :value="colorPicker" type="color" class="border-input h-9 w-14 cursor-pointer rounded-md border bg-transparent p-1" @input="form.background_color = $event.target.value" />
                                    <TextInput v-model="form.background_color" type="text" class="block w-full" placeholder="#112233" />
                                </div>
                                <p class="text-muted-foreground mt-1 text-xs">Saved for later use, such as reports.</p>
                                <InputError class="mt-2" :message="form.errors.background_color" />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div class="fixed bottom-0 right-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                    <div class="flex justify-center py-3">
                        <Button class="mr-2" type="submit" variant="success" :disabled="form.processing">
                            <Save class="mr-1" />
                            <span v-if="contractor?.id">Update</span>
                            <span v-else>Create</span>
                        </Button>
                        <Button class="mr-2" type="button" variant="neutral" @click="cancel">
                            <SkipBack class="mr-1" />{{ contractor?.id ? 'Cancel' : 'Back' }}
                        </Button>
                        <Button v-if="contractor?.id" type="button" variant="destructive" @click="showConfirmDelete = true">
                            <Trash2 class="mr-1" />Delete
                        </Button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
    <DeleteModal :show="showConfirmDelete" item_type="contractor" :item_id="contractor?.id" :name="contractor?.name" @delete="destroy" @close="showConfirmDelete = false" />
</template>
