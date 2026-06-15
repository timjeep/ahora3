import { usePage } from '@inertiajs/vue3';

const ROLE_PREFIXES = ['admin', 'contractor', 'client'];

function getPrefixedPermission(permission, mode) {
    if (!mode || typeof mode !== 'string') {
        return null;
    }

    return `${mode}.${permission}`;
}

function stripKnownPrefix(permission) {
    if (typeof permission !== 'string') {
        return permission;
    }

    const firstDotIndex = permission.indexOf('.');
    if (firstDotIndex === -1) {
        return permission;
    }

    const prefix = permission.slice(0, firstDotIndex);
    if (!ROLE_PREFIXES.includes(prefix)) {
        return permission;
    }

    return permission.slice(firstDotIndex + 1);
}

function hasKnownPrefix(permission) {
    if (typeof permission !== 'string') {
        return false;
    }

    return ROLE_PREFIXES.some((prefix) => permission.startsWith(`${prefix}.`));
}

/**
 * Check if the current user has a specific permission
 * @param {string} permission - The permission to check
 * @param {string|null} mode - Optional role mode (admin, contractor, client)
 * @returns {boolean} True if user has the permission, false otherwise
 */
export function hasPermission(permission, mode = null) {
    const page = usePage();
    const permissions = page.props.auth?.permissions ?? [];

    if (isSuperAdmin()) {
        return true;
    }

    if (!permission || typeof permission !== 'string') {
        return false;
    }

    const resolvedMode = mode ?? page.props.menu?.mode ?? null;
    const candidates = new Set([permission]);

    if (hasKnownPrefix(permission)) {
        candidates.add(stripKnownPrefix(permission));
    } else {
        const prefixed = getPrefixedPermission(permission, resolvedMode);
        if (prefixed) {
            candidates.add(prefixed);
        }
    }

    return Array.from(candidates).some((candidate) => permissions.includes(candidate));
}

/**
 * Check if the current user is a super admin
 * @returns {boolean} True if user is a super admin, false otherwise
 */
export function isSuperAdmin() {
    const page = usePage();
    return page.props.auth?.user?.super_role === 'super-admin';
}