
type NotificationLike = {
    notification?: {
        data?: {
            web?: {
                url?: string;
            };
            building_id?: string;
            intent?: string;
            target?: {
                type?: string;
                id?: string;
                entity_type?: string;
                entity_id?: string;
            };
        };
    };
};

export const resolveNotificationUrl = (notification: NotificationLike): string | null => {
    const webUrl = notification?.notification?.data?.web?.url;
    if (webUrl) {
        return webUrl;
    }

    const directUrl = (notification?.notification?.data as { url?: string } | undefined)?.url;
    if (directUrl) {
        return directUrl;
    }

    const target = notification?.notification?.data?.target;
    if (!target?.type) {
        return null;
    }

    // Backward-compatible fallback for notifications created
    // before `data.web.url` was added.
    if (target.type === 'connection_request') {
        return null;// connectionRoutes.request.list.url();
    }

    if (target.type === 'connection' && target.entity_type) {
        const entityRoutes = connectionRoutes[target.entity_type];
        if (!entityRoutes) {
            return null;
        }

        if (target.entity_id && entityRoutes.view) {
            return entityRoutes.view.url({ connectionId: target.entity_id });
        }

        if (entityRoutes.list) {
            return entityRoutes.list.url();
        }
    }

    if (target.type === 'survey_request' && target.id) {
        const intent = notification?.notification?.data?.intent;
        if (intent === 'pay') {

            return null;
        }
        return null;// surveyRequestRoutes.view.url([target.id]);
    }

    return null;
};
