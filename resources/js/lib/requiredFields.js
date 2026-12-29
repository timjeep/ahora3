import { isPhotosField, photoLimits } from './photos';

function filledText(value) {
    if (typeof value === 'number') {
        return Number.isFinite(value);
    }

    return typeof value === 'string' ? value.trim() !== '' : false;
}

function filledNumber(value) {
    return value !== null && value !== undefined && value !== '' && Number.isFinite(Number(value));
}

function objectValue(value) {
    return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
}

function hasFilledRow(rows, keys) {
    return (rows ?? []).some((row) => keys.some((key) => filledText(row?.[key]) || filledNumber(row?.[key])));
}

export function isRequiredField(block) {
    if (!block || block.type === 'static') {
        return false;
    }

    if (isPhotosField(block.type)) {
        return photoLimits(block.config).min > 0;
    }

    return Boolean(block.config?.required);
}

export function fieldIsFilled(block, value) {
    if (!block || block.type === 'static') {
        return true;
    }

    if (isPhotosField(block.type)) {
        const ids = Array.isArray(value?.media_ids) ? value.media_ids : (value?.media_id ? [value.media_id] : []);

        return ids.length >= photoLimits(block.config).min;
    }

    if (block.type === 'boolean') {
        return value === true || value?.checked === true;
    }

    if (block.type === 'decision') {
        return filledText(value?.option);
    }

    if (block.type === 'select') {
        if (typeof value === 'string') {
            return filledText(value);
        }

        const current = objectValue(value);

        if (block.config?.multiple) {
            return (current.options ?? []).length > 0 || filledText(current.other);
        }

        return filledText(current.option) || filledText(current.other);
    }

    if (block.type === 'table') {
        const rows = Array.isArray(value) ? value : (value?.rows ?? []);

        return rows.some((row) => (row ?? []).some((cell) => filledText(cell) || filledNumber(cell)));
    }

    if (typeof value === 'string' || typeof value === 'number') {
        return filledText(value);
    }

    const current = objectValue(value);

    if (block.type === 'distance') {
        return filledNumber(current.mm);
    }

    if (block.type === 'ohms') {
        return filledNumber(current.milliohms);
    }

    if (block.type === 'pipe') {
        return filledNumber(current.length_mm) && filledNumber(current.diameter_mm);
    }

    if (block.type === 'issues') {
        return hasFilledRow(current.items, ['description']);
    }

    if (block.type === 'grounding') {
        return hasFilledRow(current.points, ['label', 'length_mm']);
    }

    if (block.type === 'electrical') {
        return hasFilledRow(current.runs, ['from', 'to', 'size_mm2']);
    }

    if (block.type === 'deload') {
        return hasFilledRow(current.rows, ['equipment', 'weight_g']);
    }

    if (block.type === 'battery') {
        return (current.strings ?? []).some((string) => filledText(string?.name)
            || filledNumber(string?.batteries?.[0]?.charging)
            || filledNumber(string?.batteries?.[0]?.discharging));
    }

    if (block.type === 'bom') {
        return hasFilledRow(current.lines, ['category', 'item']);
    }

    return filledText(current.text) || filledNumber(current.text);
}

function fieldKey(block, instance) {
    return `${block.id}|${instance?.equipment_type ?? ''}|${instance?.equipment_id ?? ''}`;
}

function hasAnyRowValue(rows) {
    return (rows ?? []).some((row) => Object.values(row ?? {}).some((value) => filledText(value) || filledNumber(value) || (Array.isArray(value) && hasAnyRowValue(value))));
}

export function fieldHasValue(block, value) {
    if (!block || block.type === 'static') {
        return false;
    }

    if (isPhotosField(block.type)) {
        const ids = Array.isArray(value?.media_ids) ? value.media_ids : (value?.media_id ? [value.media_id] : []);

        return ids.length > 0;
    }

    if (block.type === 'boolean') {
        return value === true || value?.checked === true;
    }

    if (block.type === 'pipe') {
        const current = objectValue(value);

        return filledNumber(current.length_mm) || filledNumber(current.diameter_mm);
    }

    if (block.type === 'issues') {
        return hasAnyRowValue(objectValue(value).items);
    }

    if (block.type === 'grounding') {
        return hasAnyRowValue(objectValue(value).points);
    }

    if (block.type === 'electrical') {
        return hasAnyRowValue(objectValue(value).runs);
    }

    if (block.type === 'deload') {
        return hasAnyRowValue(objectValue(value).rows);
    }

    if (block.type === 'battery') {
        return hasAnyRowValue(objectValue(value).strings);
    }

    if (block.type === 'bom') {
        return hasAnyRowValue(objectValue(value).lines);
    }

    return fieldIsFilled(block, value);
}

export function pageRequiredComplete(page, instance, values) {
    return (page?.blocks ?? []).every((block) => {
        if (!isRequiredField(block)) {
            return true;
        }

        return fieldIsFilled(block, values?.[fieldKey(block, instance)]);
    });
}

export function pageHasFillableFields(page) {
    return (page?.blocks ?? []).some((block) => block?.type && block.type !== 'static');
}

export function pageHasStarted(page, instance, values, comments = {}) {
    return (page?.blocks ?? []).some((block) => {
        const key = fieldKey(block, instance);

        return fieldHasValue(block, values?.[key]) || filledText(comments?.[key]);
    });
}

export function pageFillStatus(page, instance, values, comments = {}) {
    const started = pageHasStarted(page, instance, values, comments);

    if (!started) {
        return pageHasFillableFields(page) ? 'not_started' : 'completed';
    }

    return pageRequiredComplete(page, instance, values) ? 'completed' : 'in_progress';
}
