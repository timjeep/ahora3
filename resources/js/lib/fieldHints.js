const placeholderTypes = new Set([
    'text',
    'longtext',
    'number',
    'phone',
    'email',
    'range',
    'distance',
    'ohms',
]);

export function supportsPlaceholder(type, config = {}) {
    if (placeholderTypes.has(type)) {
        return true;
    }

    if (type !== 'select') {
        return false;
    }

    return (config?.style ?? 'select') !== 'radio' && !config?.multiple;
}

export function fieldPlaceholder(block) {
    if (!supportsPlaceholder(block?.type, block?.config)) {
        return '';
    }

    const custom = String(block?.config?.placeholder ?? '').trim();

    return custom || String(block?.label ?? '').trim();
}

export function selectPrompt(block) {
    return fieldPlaceholder(block) || 'Select';
}

export function fieldDescription(block) {
    return String(block?.config?.description ?? '').trim();
}

export function fieldTooltip(block) {
    return String(block?.config?.tooltip ?? '').trim();
}
