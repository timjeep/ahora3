export const EQUIPMENT_STATUS_OPTIONS = [
    { id: 1, name: 'Inactive' },
    { id: 2, name: 'Active' },
    { id: 3, name: 'Tech Added' },
] as const;

export const MICROWAVE_STATUS_OPTIONS = [
    ...EQUIPMENT_STATUS_OPTIONS,
    { id: 4, name: 'Not Present' },
] as const;

export function statusLabel(
    status: number | null | undefined,
    options: ReadonlyArray<{ id: number; name: string }> = EQUIPMENT_STATUS_OPTIONS,
): string {
    if (status === null || status === undefined) {
        return '—';
    }

    return options.find((option) => option.id === status)?.name ?? 'Unknown';
}
