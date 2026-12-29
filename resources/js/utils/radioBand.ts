export const GENERATION_OPTIONS = [
    { id: '2g', name: '2G' },
    { id: '3g', name: '3G' },
    { id: '4g', name: '4G' },
    { id: '5g', name: '5G' },
] as const;

export function generationLabel(generation: string | null | undefined): string {
    if (!generation) {
        return '—';
    }

    return GENERATION_OPTIONS.find((option) => option.id === generation)?.name ?? generation;
}
