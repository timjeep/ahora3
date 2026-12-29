<script setup>
import { Link } from '@inertiajs/vue3';
import { Pencil, SkipBack } from 'lucide-vue-next';
import { computed } from 'vue';

import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { hasPermission } from '@/utils/permissions';
import { generationLabel } from '@/utils/radioBand';

const props = defineProps({
    site: { type: Object, required: true },
    antenna: { type: Object, required: true },
    port: { type: Object, required: true },
});

const canEdit = computed(() => hasPermission('site.edit'));

const display = (value) => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return value;
};
</script>

<template>
    <AppLayout :title="`Port ${port.identifier || port.id}`">
        <div class="p-4 pb-28">
            <div class="mx-auto max-w-3xl p-4">
                <Card class="w-full p-4">
                    <CardTitle class="mb-4">Port</CardTitle>
                    <CardContent class="grid gap-3 p-0 sm:grid-cols-2">
                        <div>
                            <InputLabel>Identifier</InputLabel>
                            <p class="mt-1 text-sm">{{ display(port.identifier) }}</p>
                        </div>
                        <div>
                            <InputLabel>Band</InputLabel>
                            <p class="mt-1 text-sm">{{ display(port.technology) }}</p>
                        </div>
                        <div>
                            <InputLabel>Generation</InputLabel>
                            <p class="mt-1 text-sm">{{ generationLabel(port.generation) }}</p>
                        </div>
                        <div>
                            <InputLabel>EDT</InputLabel>
                            <p class="mt-1 text-sm">{{ display(port.edt) }}</p>
                        </div>
                        <div>
                            <InputLabel>Status</InputLabel>
                            <p class="mt-1 text-sm">{{ display(port.status_label) }}</p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div class="fixed bottom-0 right-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                <div class="flex justify-center py-3">
                    <Button v-if="canEdit" class="mr-2" type="button" variant="success" as-child>
                        <Link :href="`/site/${site.id}/antenna/${antenna.id}/port/${port.id}/edit`">
                            <Pencil class="mr-1" />Edit
                        </Link>
                    </Button>
                    <Button type="button" variant="neutral" as-child>
                        <Link :href="`/site/${site.id}/antenna/${antenna.id}`">
                            <SkipBack class="mr-1" />Back
                        </Link>
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
