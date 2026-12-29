import type { NavItem } from '@/types';

export function routePatterns(item: NavItem): string[] {
    if (!item.routePattern) {
        return [];
    }

    return Array.isArray(item.routePattern) ? item.routePattern : [item.routePattern];
}

export function routePatternMatches(routeName: string, pattern: string): boolean {
    if (pattern.endsWith('.*')) {
        const prefix = pattern.slice(0, -2);

        return routeName === prefix || routeName.startsWith(`${prefix}.`);
    }

    if (routeName === pattern || routeName.startsWith(`${pattern}.`)) {
        return true;
    }

    if (!pattern.includes('.')) {
        return routeName.split('.').includes(pattern);
    }

    return false;
}

export function matchingPatternLength(item: NavItem, routeName: string): number {
    return routePatterns(item).reduce((best, pattern) => {
        if (!routePatternMatches(routeName, pattern)) {
            return best;
        }

        const weight = pattern.endsWith('.*') ? pattern.length - 2 : pattern.length;

        return Math.max(best, weight);
    }, 0);
}

export function flattenNavItems(items: NavItem[]): NavItem[] {
    return items.flatMap((item) => [item, ...flattenNavItems(item.children ?? [])]);
}

/**
 * A nav item is the active route match when one of its patterns matches the
 * current route name and no sibling item has a longer matching pattern.
 * Detail routes such as admin.user.edit stay on the Users item even though
 * the list URL is /admin/users.
 */
export function isActiveNavRoute(item: NavItem, routeName: string, items: NavItem[]): boolean {
    if (routeName === '') {
        return false;
    }

    const weight = matchingPatternLength(item, routeName);

    if (weight === 0) {
        return false;
    }

    return !flattenNavItems(items).some((other) => other !== item && matchingPatternLength(other, routeName) > weight);
}
