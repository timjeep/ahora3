const MM_PER_INCH = 25.4;
const MM_PER_FOOT = 304.8;
const MM_PER_METRE = 1000;
const MM2_PER_IN2 = 645.16;

export function lengthToMillimetres(value: number | string, scale: string, system: string): number {
    const amount = Number(value);
    if (scale === 'long') {
        return system === 'sae' ? Math.round(amount * MM_PER_FOOT * 10) / 10 : amount * MM_PER_METRE;
    }

    return system === 'sae' ? Math.round(amount * MM_PER_INCH * 10) / 10 : amount;
}

export function lengthFromMillimetres(millimetres: number | string, scale: string, system: string): number {
    const amount = Number(millimetres);
    if (scale === 'long') {
        return system === 'sae'
            ? Math.round((amount / MM_PER_FOOT) * 100) / 100
            : Math.round((amount / MM_PER_METRE) * 1000) / 1000;
    }

    return system === 'sae' ? Math.round((amount / MM_PER_INCH) * 100) / 100 : amount;
}

export function areaToSquareMillimetres(value: number | string, system: string): number {
    const amount = Number(value);

    return system === 'sae' ? Math.round(amount * MM2_PER_IN2 * 10) / 10 : amount;
}

export function areaFromSquareMillimetres(squareMillimetres: number | string, system: string): number {
    const amount = Number(squareMillimetres);

    return system === 'sae' ? Math.round((amount / MM2_PER_IN2) * 1000) / 1000 : amount;
}

export function lengthLabel(scale: string, system: string): string {
    if (scale === 'long') {
        return system === 'sae' ? 'ft' : 'm';
    }

    return system === 'sae' ? 'in' : 'mm';
}

export function areaLabel(system: string): string {
    return system === 'sae' ? 'in2' : 'mm2';
}
