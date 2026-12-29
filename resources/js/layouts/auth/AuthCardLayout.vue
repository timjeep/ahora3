<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import BrandTheme from '@/components/BrandTheme.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { home } from '@/routes';

interface Brand {
    name?: string;
    logo?: string | null;
    background_color?: string | null;
}

defineProps<{
    title?: string;
    description?: string;
}>();

const brand = computed(() => usePage().props.brand as Brand | null);
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-muted p-6 md:p-10"
        :style="brand?.background_color ? { backgroundColor: 'var(--brand-background)' } : undefined"
    >
        <BrandTheme />
        <div class="flex w-full max-w-md flex-col gap-6">
            <Link
                :href="home()"
                class="flex items-center gap-2 self-center font-medium"
            >
                <div class="flex h-9 w-9 items-center justify-center">
                    <img v-if="brand?.logo" :src="brand.logo" :alt="brand.name || 'Logo'" class="h-9 w-9 object-contain" />
                    <AppLogoIcon
                        v-else
                        class="size-9 fill-current text-black dark:text-white"
                    />
                </div>
                <span v-if="brand?.name">{{ brand.name }}</span>
            </Link>

            <div class="flex flex-col gap-6">
                <Card class="rounded-xl">
                    <CardHeader class="px-10 pt-8 pb-0 text-center">
                        <CardTitle class="text-xl">{{ title }}</CardTitle>
                        <CardDescription>
                            {{ description }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="px-10 py-8">
                        <slot />
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
