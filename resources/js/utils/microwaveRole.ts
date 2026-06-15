export const MICROWAVE_ROLE_OPTIONS = [
    { id: 'main', name: 'MAIN' },
    { id: 'diversity', name: 'DIV' },
] as const;

export function microwaveRoleLabel(role: string | null | undefined): string {
    if (!role) {
        return '—';
    }

    return MICROWAVE_ROLE_OPTIONS.find((option) => option.id === role)?.name ?? role;
}
