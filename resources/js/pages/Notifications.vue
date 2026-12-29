<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { resolveNotificationUrl } from '@/lib/notifications';
import { edit } from '@/routes/notifications';
import { dismiss, markAllRead, markRead } from '@/routes/notifications';

type UserNotification = {
    id: string;
    is_read: boolean;
    age?: string;
    notification: {
        title: string;
        message: string;
        type: string;
        data?: {
            url?: string;
            web?: { url?: string };
        };
    };
};

type Props = {
    notifications: UserNotification[];
    unread_count: number;
};

defineProps<Props>();

const openNotification = (notification: UserNotification) => {
    if (!notification.is_read) {
        router.post(markRead.url({ id: notification.id }), {}, { preserveScroll: true });
    }

    const url = resolveNotificationUrl(notification) ?? notification.notification.data?.url;
    if (url) {
        router.visit(url);
    }
};
</script>

<template>
    <AppLayout title="Notifications">
        <Head title="Notifications" />

        <div class="w-full px-4 py-6 sm:px-6 lg:px-8">
            <div class="mb-6 flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">Notifications</h1>
                    <p class="text-sm text-muted-foreground">
                        {{ unread_count }} unread
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button
                        v-if="unread_count > 0"
                        type="button"
                        variant="outline"
                        @click="router.post(markAllRead.url())"
                    >
                        Mark all read
                    </Button>
                    <Button type="button" variant="outline" as-child>
                        <Link :href="edit()">Settings</Link>
                    </Button>
                </div>
            </div>

            <div v-if="notifications.length === 0" class="rounded-lg border border-border p-8 text-center text-muted-foreground">
                No notifications
            </div>

            <div v-else class="divide-y divide-border rounded-lg border border-border">
                <button
                    v-for="notification in notifications"
                    :key="notification.id"
                    type="button"
                    class="flex w-full items-start justify-between gap-4 px-4 py-3 text-left hover:bg-accent"
                    :class="{ 'bg-blue-50 dark:bg-blue-950/30': !notification.is_read }"
                    @click="openNotification(notification)"
                >
                    <div>
                        <p class="font-medium">{{ notification.notification.title }}</p>
                        <p class="text-sm text-muted-foreground">{{ notification.notification.message }}</p>
                    </div>
                    <span
                        class="text-xs text-muted-foreground"
                        @click.stop="router.post(dismiss.url({ id: notification.id }))"
                    >
                        Dismiss
                    </span>
                </button>
            </div>
        </div>
    </AppLayout>
</template>
