<script setup>
import { router } from '@inertiajs/vue3';
import { Pencil, SkipBack } from 'lucide-vue-next';
import { computed } from 'vue';

import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import InputLabel from '@/components/ui/label/Label.vue';

const props = defineProps({
    organization: { type: Object, required: true },
    logoUrl: { type: String, default: '' },
    iconUrl: { type: String, default: '' },
    canEdit: { type: Boolean, default: false },
    editUrl: { type: String, required: true },
    backUrl: { type: String, required: true },
});

const schemeColor = computed(() => {
    const color = props.organization?.background_color;
    if (typeof color === 'string' && /^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(color)) {
        return color;
    }

    return '';
});

function display(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return value;
}
</script>

<template>
    <div class="p-4 pb-28">
        <div class="mx-auto max-w-7xl p-4">
            <Card class="mb-4 w-full p-4">
                <CardTitle>Organization</CardTitle>
                <CardContent class="space-y-4 p-0 pt-4">
                    <div class="grid gap-3 md:grid-cols-2">
                        <div>
                            <InputLabel>Name</InputLabel>
                            <p class="mt-1 text-sm">{{ display(organization.name) }}</p>
                        </div>
                        <div>
                            <InputLabel>Email</InputLabel>
                            <p class="mt-1 text-sm">{{ display(organization.email) }}</p>
                        </div>
                        <div>
                            <InputLabel>Telephone</InputLabel>
                            <p class="mt-1 text-sm">{{ display(organization.telephone) }}</p>
                        </div>
                        <div>
                            <InputLabel>Country</InputLabel>
                            <p class="mt-1 text-sm">{{ display(organization.country) }}</p>
                        </div>
                        <div>
                            <InputLabel>Units</InputLabel>
                            <p class="mt-1 text-sm">{{ display(organization.units) }}</p>
                        </div>
                        <div>
                            <InputLabel>Report dates</InputLabel>
                            <p class="mt-1 text-sm">{{ display(organization.date_format) }}</p>
                        </div>
                        <div>
                            <InputLabel>Currency</InputLabel>
                            <p class="mt-1 text-sm">{{ display(organization.currency) }}</p>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card class="mb-4 w-full p-4">
                <CardTitle>Branding</CardTitle>
                <CardContent class="p-0 pt-4">
                    <div class="grid gap-6 md:grid-cols-2">
                        <div>
                            <InputLabel>Logo</InputLabel>
                            <div class="mt-2 flex aspect-[4/1] w-full items-center justify-center overflow-hidden rounded-md bg-white">
                                <img v-if="logoUrl" :src="logoUrl" alt="Logo" class="h-full w-full object-contain" />
                                <p v-else class="text-muted-foreground px-3 text-center text-sm">No logo yet. Preferred size 800 × 200.</p>
                            </div>
                        </div>
                        <div>
                            <InputLabel>Icon</InputLabel>
                            <div class="mt-2 flex aspect-square size-16 items-center justify-center overflow-hidden rounded-md bg-white">
                                <img v-if="iconUrl" :src="iconUrl" alt="Icon" class="h-full w-full object-contain" />
                            </div>
                            <p v-if="!iconUrl" class="text-muted-foreground mt-2 text-sm">No icon yet. Preferred size 512 × 512.</p>
                        </div>
                        <div class="md:col-span-2">
                            <InputLabel>Color scheme</InputLabel>
                            <div class="mt-2 flex items-center gap-3">
                                <span v-if="schemeColor" class="border-input size-9 rounded-md border" :style="{ backgroundColor: schemeColor }" />
                                <p class="text-sm">{{ display(organization.background_color) }}</p>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <div class="fixed bottom-0 right-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
            <div class="flex justify-center py-3">
                <Button v-if="canEdit" class="mr-2" type="button" variant="success" @click="router.visit(editUrl)">
                    <Pencil class="mr-1" />Edit
                </Button>
                <Button type="button" variant="neutral" @click="router.visit(backUrl)">
                    <SkipBack class="mr-1" />Back
                </Button>
            </div>
        </div>
    </div>
</template>
