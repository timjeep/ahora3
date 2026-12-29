<script setup>
import { useForm, Link, router } from '@inertiajs/vue3';
import { Save, SkipBack, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

import DeleteModal from '@/components/DeleteModal.vue';
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { EQUIPMENT_STATUS_OPTIONS } from '@/utils/equipmentStatus';
import { GENERATION_OPTIONS } from '@/utils/radioBand';

const props = defineProps({
    site: { type: Object, required: true },
    antenna: { type: Object, required: true },
    port: { type: Object, default: null },
});

const form = useForm({
    identifier: '',
    technology: '',
    generation: null,
    edt: 0,
    status: 3,
});

onMounted(() => {
    if (!props.port) {
        return;
    }

    Object.assign(form, {
        identifier: props.port.identifier ?? '',
        technology: props.port.technology ?? '',
        generation: props.port.generation ?? null,
        edt: props.port.edt ?? 0,
        status: props.port.status ?? 3,
    });
});

const isEdit = computed(() => Boolean(props.port?.id));
const antennaUrl = computed(() => `/site/${props.site.id}/antenna/${props.antenna.id}`);

const submit = () => {
    if (isEdit.value) {
        form.put(`/site/${props.site.id}/antenna/${props.antenna.id}/port/${props.port.id}`);
        return;
    }

    form.post(`/site/${props.site.id}/antenna/${props.antenna.id}/port`);
};

const showConfirmDelete = ref(false);
const deletePort = () => {
    router.delete(`/site/${props.site.id}/antenna/${props.antenna.id}/port/${props.port.id}`);
};
</script>

<template>
    <AppLayout :title="isEdit ? 'Edit Port' : 'New Port'">
        <div class="p-4 pb-28">
            <form class="mx-auto max-w-3xl p-4" @submit.prevent="submit">
                <Card class="w-full p-4">
                    <CardTitle class="mb-4">{{ isEdit ? 'Edit Port' : 'New Port' }}</CardTitle>
                    <CardContent class="grid gap-4 p-0 sm:grid-cols-2">
                        <div>
                            <InputLabel for="identifier">Identifier</InputLabel>
                            <TextInput id="identifier" v-model="form.identifier" class="mt-1 block w-full" required maxlength="64" />
                            <InputError class="mt-2" :message="form.errors.identifier" />
                        </div>
                        <div>
                            <InputLabel for="technology">Band</InputLabel>
                            <TextInput id="technology" v-model="form.technology" class="mt-1 block w-full" maxlength="64" placeholder="B5_850" />
                            <InputError class="mt-2" :message="form.errors.technology" />
                        </div>
                        <div>
                            <InputLabel for="generation">Generation</InputLabel>
                            <SelectDropdown
                                id="generation"
                                v-model="form.generation"
                                :data="GENERATION_OPTIONS"
                                dataType="object"
                                keyIndex="id"
                                valueIndex="id"
                                labelIndex="name"
                                class="mt-1 block w-full"
                                placeholder="Generation"
                                allow-empty
                                empty-label="None"
                            />
                            <InputError class="mt-2" :message="form.errors.generation" />
                        </div>
                        <div>
                            <InputLabel for="edt">EDT</InputLabel>
                            <TextInput id="edt" v-model="form.edt" type="number" min="0" step="1" class="mt-1 block w-full" required />
                            <InputError class="mt-2" :message="form.errors.edt" />
                        </div>
                        <div>
                            <InputLabel for="status">Status</InputLabel>
                            <SelectDropdown
                                id="status"
                                v-model="form.status"
                                :data="EQUIPMENT_STATUS_OPTIONS"
                                dataType="object"
                                keyIndex="id"
                                valueIndex="id"
                                labelIndex="name"
                                class="mt-1 block w-full"
                            />
                            <InputError class="mt-2" :message="form.errors.status" />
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
                        <Link :href="isEdit ? `/site/${site.id}/antenna/${antenna.id}/port/${port.id}` : antennaUrl">
                            <SkipBack class="mr-1" />{{ isEdit ? 'Cancel' : 'Back' }}
                        </Link>
                    </Button>
                    <Button v-if="isEdit" type="button" variant="destructive" @click="showConfirmDelete = true">
                        <Trash2 class="mr-1" />Delete
                    </Button>
                </div>
            </div>
        </div>

        <DeleteModal :show="showConfirmDelete" item_type="port" :item_id="port?.id" :name="port?.identifier" @delete="deletePort" @close="showConfirmDelete = false" />
    </AppLayout>
</template>
