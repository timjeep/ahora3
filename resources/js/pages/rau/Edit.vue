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
import AppLayout from '@/layouts/AppLayout.vue';
import microwaveRoutes from '@/routes/microwave';
import rauRoutes from '@/routes/rau';

const props = defineProps({
    site: { type: Object, required: true },
    microwave: { type: Object, required: true },
    rau: { type: Object, default: null },
});

const form = useForm({
    identifier: '',
});

onMounted(() => {
    if (!props.rau) {
        return;
    }

    Object.assign(form, {
        identifier: props.rau.identifier ?? '',
    });
});

const isEdit = computed(() => Boolean(props.rau?.id));

const submit = () => {
    if (isEdit.value) {
        form.put(rauRoutes.update.url([props.site.id, props.microwave.id, props.rau.id]));
        return;
    }

    form.post(rauRoutes.create.url([props.site.id, props.microwave.id]));
};

const showConfirmDelete = ref(false);
const deleteRau = () => {
    router.delete(rauRoutes.delete.url([props.site.id, props.microwave.id, props.rau.id]));
};
</script>

<template>
    <AppLayout :title="isEdit ? 'Edit RAU' : 'New RAU'">
        <div class="p-4 pb-28">
            <form class="mx-auto max-w-3xl p-4" @submit.prevent="submit">
                <Card class="w-full p-4">
                    <CardTitle class="mb-4">{{ isEdit ? 'Edit RAU' : 'New RAU' }}</CardTitle>
                    <CardContent class="grid gap-4 p-0">
                        <div>
                            <InputLabel for="identifier">Identifier</InputLabel>
                            <TextInput id="identifier" v-model="form.identifier" class="mt-1 block w-full" required maxlength="20" />
                            <InputError class="mt-2" :message="form.errors.identifier" />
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
                        <Link :href="isEdit ? rauRoutes.view.url([site.id, microwave.id, rau.id]) : microwaveRoutes.view.url([site.id, microwave.id])">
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
            item_type="rau"
            :item_id="rau?.id"
            :name="rau?.identifier"
            @delete="deleteRau"
            @close="showConfirmDelete = false"
        />
    </AppLayout>
</template>
