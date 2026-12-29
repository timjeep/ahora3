<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { isActiveNavRoute } from '@/lib/navActive';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const props = defineProps<{
    items: NavItem[];
    title: string;
}>();

const page = usePage();
const { currentUrl } = useCurrentUrl();
const openGroups = ref<Record<string, boolean>>({});
const currentRouteName = computed(() => {
    const name = page.props.routeName;

    return typeof name === 'string' ? name : '';
});

function collectHrefs(items: NavItem[]): string[] {
    return items.flatMap((item) => [toUrl(item.href), ...collectHrefs(item.children ?? [])]);
}

function urlIsCurrent(item: NavItem): boolean {
    const path = toUrl(item.href);
    const current = currentUrl.value;

    if (current === path) {
        return true;
    }

    const prefix = path.endsWith('/') ? path : `${path}/`;
    if (!current.startsWith(prefix)) {
        return false;
    }

    return !collectHrefs(props.items).some((other) => {
        if (other === path || other.length <= path.length) {
            return false;
        }

        const otherPrefix = other.endsWith('/') ? other : `${other}/`;

        return current === other || current.startsWith(otherPrefix);
    });
}

function childIsCurrent(item: NavItem): boolean {
    if (isActiveNavRoute(item, currentRouteName.value, props.items)) {
        return true;
    }

    return urlIsCurrent(item);
}

function groupHasCurrentChild(item: NavItem): boolean {
    return (item.children ?? []).some((child) => childIsCurrent(child));
}

watch(
    () => [page.url, currentRouteName.value, props.items] as const,
    () => {
        for (const item of props.items) {
            if (item.children?.length && groupHasCurrentChild(item)) {
                openGroups.value[item.title] = true;
            }
        }
    },
    { immediate: true },
);
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>{{ title }}</SidebarGroupLabel>
        <SidebarMenu>
            <template v-for="item in items" :key="item.title">
                <Collapsible
                    v-if="item.children?.length"
                    v-model:open="openGroups[item.title]"
                    as-child
                    class="group/collapsible"
                >
                    <SidebarMenuItem>
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton :tooltip="item.title" :is-active="groupHasCurrentChild(item)">
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                                <ChevronRight class="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem v-for="child in item.children" :key="child.title">
                                    <SidebarMenuSubButton as-child :is-active="childIsCurrent(child)">
                                        <Link :href="child.href">
                                            <component :is="child.icon" v-if="child.icon" />
                                            <span>{{ child.title }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>
                <SidebarMenuItem v-else>
                    <SidebarMenuButton
                        as-child
                        :is-active="childIsCurrent(item)"
                        :tooltip="item.title"
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
