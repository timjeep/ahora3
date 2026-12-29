<script setup>
import { useForm, Link, router } from '@inertiajs/vue3';
import { Save, SkipBack, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

import DeleteModal from '@/components/DeleteModal.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import microwaveRoutes from '@/routes/microwave';
import siteRoutes from '@/routes/site';
import { MICROWAVE_STATUS_OPTIONS } from '@/utils/equipmentStatus';
import { MICROWAVE_ROLE_OPTIONS } from '@/utils/microwaveRole';

const props = defineProps({
    site: { type: Object, required: true },
    microwave: { type: Object, default: null },
});

const form = useForm({
    identifier: '',
    model: '',
    role: null,
    height: '',
    azimuth: '',
    status: 3,
});

onMounted(() => {
    if (!props.microwave) {
        return;
    }

    Object.assign(form, {
        identifier: props.microwave.identifier ?? '',
        model: props.microwave.model ?? '',
        role: props.microwave.role ?? null,
        height: props.microwave.height ?? '',
        azimuth: props.microwave.azimuth ?? '',
        status: props.microwave.status ?? 3,
    });
});

const isEdit = computed(() => Boolean(props.microwave?.id));

const submit = () => {
    if (isEdit.value) {
        form.put(microwaveRoutes.update.url([props.site.id, props.microwave.id]));
        return;
    }

    form.post(microwaveRoutes.create.url(props.site.id));
};

const showConfirmDelete = ref(false);
const deleteMicrowave = () => {
    router.delete(microwaveRoutes.delete.url([props.site.id, props.microwave.id]));
};
</script>

<template>
    <AppLayout :title="isEdit ? 'Edit Microwave' : 'New Microwave'">
        <div class="p-4 pb-28">
            <form class="mx-auto max-w-3xl p-4" @submit.prevent="submit">
                <Card class="w-full p-4">
                    <CardTitle class="mb-4">{{ isEdit ? 'Edit Microwave' : 'New Microwave' }}</CardTitle>
                    <CardContent class="grid gap-4 p-0 sm:grid-cols-2">
                        <div>
                            <InputLabel for="identifier">Identifier</InputLabel>
                            <TextInput id="identifier" v-model="form.identifier" class="mt-1 block w-full" />
                            <InputError class="mt-2" :message="form.errors.identifier" />
                        </div>
                        <div>
                            <InputLabel for="status">Status</InputLabel>
                            <SelectDropdown
                                id="status"
                                v-model="form.status"
                                :data="[...MICROWAVE_STATUS_OPTIONS]"
                                dataType="object"
                                keyIndex="id"
                                valueIndex="id"
                                labelIndex="name"
                                class="mt-1 block w-full"
                            />
                            <InputError class="mt-2" :message="form.errors.status" />
                        </div>
                        <div>
                            <InputLabel for="model">Model</InputLabel>
                            <TextInput id="model" v-model="form.model" class="mt-1 block w-full" />
                            <InputError class="mt-2" :message="form.errors.model" />
                        </div>
                        <div>
                            <InputLabel for="role">Role</InputLabel>
                            <SelectDropdown
                                id="role"
                                v-model="form.role"
                                :data="[...MICROWAVE_ROLE_OPTIONS]"
                                dataType="object"
                                keyIndex="id"
                                valueIndex="id"
                                labelIndex="name"
                                class="mt-1 block w-full"
                            />
                            <InputError class="mt-2" :message="form.errors.role" />
                        </div>
                        <div>
                            <InputLabel for="height">Height</InputLabel>
                            <TextInput id="height" v-model="form.height" type="number" class="mt-1 block w-full" />
                            <InputError class="mt-2" :message="form.errors.height" />
                        </div>
                        <div>
                            <InputLabel for="azimuth">Azimuth</InputLabel>
                            <TextInput id="azimuth" v-model="form.azimuth" type="number" class="mt-1 block w-full" />
                            <InputError class="mt-2" :message="form.errors.azimuth" />
                        </div>
                    </CardContent>
                </Card>
            </form>

            <div class="fixed bottom-0 right-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                <div class="flex justify-center py-3">
                    <Button class="mr-2" type="button" variant="success" @click="submit">
                        <Save class="mr-1" />{{ isEdit ? 'Update' : 'Create' }}
                    </Button>
                    <Button class="mr-2" type="button" variant="neutral" as-child>
                        <Link :href="isEdit ? microwaveRoutes.view.url([site.id, microwave.id]) : siteRoutes.view.url(site.id)">
                            <SkipBack class="mr-1" />{{ isEdit ? 'Cancel' : 'Back' }}
                        </Link>
                    </Button>
                    <Button v-if="isEdit" type="button" variant="destructive" @click="showConfirmDelete = true">
                        <Trash2 class="mr-1" />Delete
                    </Button>
                </div>
            </div>
        </div>

        <DeleteModal
            :show="showConfirmDelete"
            item_type="microwave"
            :item_id="microwave?.id"
            :name="microwave?.identifier"
            @delete="deleteMicrowave"
            @close="showConfirmDelete = false"
        />
    </AppLayout>
</template>
