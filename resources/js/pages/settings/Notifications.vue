<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import NotificationsController from '@/actions/App/Http/Controllers/Settings/NotificationsController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/notifications';

type NotificationType = {
    label: string;
    description: string;
};

type Props = {
    level: string | null;
    types: Record<string, NotificationType>;
    preferences: Record<string, boolean>;
};

const props = defineProps<Props>();

const title = wTrans('nav.notifications');
const description = wTrans('settings.notifications_description');
const saveLabel = wTrans('button.save');
const emptyLabel = wTrans('settings.notifications_empty');
const contextLabel = computed(() => {
    if (props.level === 'admin') {
        return wTrans('settings.notifications_context_admin').value;
    }
    if (props.level === 'client') {
        return wTrans('settings.notifications_context_client').value;
    }
    if (props.level === 'contractor') {
        return wTrans('settings.notifications_context_contractor').value;
    }

    return '';
});

const form = useForm({
    preferences: { ...props.preferences },
});

const typeEntries = computed(() => Object.entries(props.types));

const toggle = (type: string, checked: boolean | 'indeterminate') => {
    form.preferences[type] = checked === true;
};

const submit = () => {
    form.patch(NotificationsController.update.url());
};

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: wTrans('nav.notifications').value,
                href: edit(),
            },
        ],
    }),
});
</script>

<template>
    <Head :title="title" />

    <h1 class="sr-only">{{ title }}</h1>

    <div class="space-y-6">
        <Heading variant="small" :title="title" :description="description" />

        <p v-if="contextLabel" class="text-sm text-muted-foreground">
            {{ contextLabel }}
        </p>

        <p v-if="typeEntries.length === 0" class="text-sm text-muted-foreground">
            {{ emptyLabel }}
        </p>

        <form v-else class="space-y-6" @submit.prevent="submit">
            <div
                v-for="[type, option] in typeEntries"
                :key="type"
                class="flex items-start gap-3 rounded-lg border border-border p-4"
            >
                <Checkbox
                    :id="type"
                    :model-value="form.preferences[type]"
                    class="mt-1"
                    @update:model-value="toggle(type, $event)"
                />
                <div class="grid gap-1">
                    <Label :for="type" class="font-medium">{{ option.label }}</Label>
                    <p class="text-sm text-muted-foreground">{{ option.description }}</p>
                    <InputError :message="form.errors[`preferences.${type}`]" />
                </div>
            </div>

            <InputError :message="form.errors.preferences" />

            <Button type="submit" :disabled="form.processing" data-test="save-notifications-button">
                {{ saveLabel }}
            </Button>
        </form>
    </div>
</template>
