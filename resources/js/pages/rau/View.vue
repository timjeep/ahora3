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
import microwaveRoutes from '@/routes/microwave';
import rauRoutes from '@/routes/rau';
import { hasPermission } from '@/utils/permissions';

const props = defineProps({
    site: { type: Object, required: true },
    microwave: { type: Object, required: true },
    rau: { type: Object, required: true },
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
    <AppLayout :title="`RAU ${rau.identifier || rau.id}`">
        <div class="p-4 pb-28">
            <div class="mx-auto max-w-3xl p-4">
                <Card class="w-full p-4">
                    <CardTitle class="mb-4">RAU</CardTitle>
                    <CardContent class="grid gap-3 p-0 sm:grid-cols-2">
                        <div>
                            <InputLabel>Identifier</InputLabel>
                            <p class="mt-1 text-sm">{{ display(rau.identifier) }}</p>
                        </div>
                        <div>
                            <InputLabel>Microwave</InputLabel>
                            <p class="mt-1 text-sm">{{ display(microwave.identifier) }}</p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div class="fixed bottom-0 right-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                <div class="flex justify-center py-3">
                    <Button v-if="canEdit" class="mr-2" type="button" variant="success" as-child>
                        <Link :href="rauRoutes.edit.url([site.id, microwave.id, rau.id])">
                            <Pencil class="mr-1" />Edit
                        </Link>
                    </Button>
                    <Button type="button" variant="neutral" as-child>
                        <Link :href="microwaveRoutes.view.url([site.id, microwave.id])">
                            <SkipBack class="mr-1" />Back to microwave
                        </Link>
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
