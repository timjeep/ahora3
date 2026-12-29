<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import BrandTheme from '@/components/BrandTheme.vue';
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
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
        :style="brand?.background_color ? { backgroundColor: 'var(--brand-background)' } : undefined"
    >
        <BrandTheme />
        <div class="w-full max-w-sm">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        class="flex flex-col items-center gap-2 font-medium"
                    >
                        <div
                            class="mb-1 flex h-9 w-9 items-center justify-center rounded-md"
                        >
                            <img v-if="brand?.logo" :src="brand.logo" :alt="brand.name || 'Logo'" class="size-9 object-contain" />
                            <AppLogoIcon
                                v-else
                                class="size-9 fill-current text-[var(--foreground)] dark:text-white"
                            />
                        </div>
                        <span v-if="brand?.name" class="text-sm font-medium">{{ brand.name }}</span>
                        <span class="sr-only">{{ title }}</span>
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-medium">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
