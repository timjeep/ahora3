type Scope = { roleable_type: string; roleable_id: string } | null;

type Plan = {
    mode: string;
    roleableType: string;
    roleableId: string;
};

const CLIENT = 'App\\Models\\Client';
const CONTRACTOR = 'App\\Models\\Contractor';
const SURVEYOR = 'App\\Models\\Surveyor';
const SUPPLIER = 'App\\Models\\Supplier';

/**
 * If the notification payload targets another org/role than the current UI scope, return a switch plan.
 * Mirrors mobile behavior: filter list server-side; switch only when opening from another context (if exposed).
 */
export function orgSwitchPlan(
    item: { notification: { data?: Record<string, unknown> } },
    scope: Scope,
): Plan | null {
    if (!scope) {
        return null;
    }

    const data = item.notification.data ?? {};
    const candidates: { roleableType: string; roleableId: string; mode: string }[] = [];

    if (typeof data.client_id === 'string' && data.client_id.length > 0) {
        candidates.push({ roleableType: CLIENT, roleableId: data.client_id, mode: 'client' });
    }
    if (typeof data.contractor_id === 'string' && data.contractor_id.length > 0) {
        candidates.push({ roleableType: CONTRACTOR, roleableId: data.contractor_id, mode: 'contractor' });
    }
    if (typeof data.surveyor_id === 'string' && data.surveyor_id.length > 0) {
        candidates.push({ roleableType: SURVEYOR, roleableId: data.surveyor_id, mode: 'surveyor' });
    }
    if (typeof data.supplier_id === 'string' && data.supplier_id.length > 0) {
        candidates.push({ roleableType: SUPPLIER, roleableId: data.supplier_id, mode: 'supplier' });
    }

    if (candidates.length === 0) {
        return null;
    }

    const forCurrentType = candidates.find((c) => c.roleableType === scope.roleable_type);
    if (forCurrentType) {
        if (forCurrentType.roleableId === scope.roleable_id) {
            return null;
        }

        return {
            mode: forCurrentType.mode,
            roleableType: forCurrentType.roleableType,
            roleableId: forCurrentType.roleableId,
        };
    }

    const fallback = candidates[0];

    return {
        mode: fallback.mode,
        roleableType: fallback.roleableType,
        roleableId: fallback.roleableId,
    };
}
