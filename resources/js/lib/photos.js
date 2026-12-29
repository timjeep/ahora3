export function isPhotosField(type) {
    return type === 'photos' || type === 'photo' || type === 'photo_set';
}

export function photoLimits(config = {}) {
    const minMissing = config.min === undefined || config.min === null || config.min === '';
    const maxMissing = config.max === undefined || config.max === null || config.max === '';
    let min = minMissing ? (config.required === false ? 0 : 1) : Math.trunc(Number(config.min));
    let max = maxMissing ? 1 : Math.trunc(Number(config.max));

    if (!Number.isFinite(min)) {
        min = 1;
    }

    if (!Number.isFinite(max)) {
        max = 1;
    }

    min = Math.max(0, min);
    max = Math.max(1, max);

    if (min > max) {
        max = min;
    }

    return { min, max };
}

export function photoOrientation(config = {}) {
    return config.orientation === 'portrait' ? 'portrait' : 'landscape';
}

export function photoAspect(orientation = 'landscape') {
    return orientation === 'portrait' ? 3 / 4 : 16 / 9;
}

export function photoTileClass(orientation = 'landscape') {
    return orientation === 'portrait' ? 'h-36 w-28' : 'h-28 w-36';
}

export function photoGuideClass(orientation = 'landscape') {
    return orientation === 'portrait'
        ? 'top-1/2 left-0 aspect-square w-full -translate-y-1/2'
        : 'top-0 left-1/2 aspect-square h-full -translate-x-1/2';
}

export function coverCrop(width, height, aspect) {
    const source = width / height;
    let sx = 0;
    let sy = 0;
    let sw = width;
    let sh = height;

    if (source > aspect) {
        sw = height * aspect;
        sx = (width - sw) / 2;
    } else if (source < aspect) {
        sh = width / aspect;
        sy = (height - sh) / 2;
    }

    return { sx, sy, sw, sh };
}

export async function orientPhotoFile(file, orientation = 'landscape') {
    const bitmap = await createImageBitmap(file);
    const crop = coverCrop(bitmap.width, bitmap.height, photoAspect(orientation));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(crop.sw));
    canvas.height = Math.max(1, Math.round(crop.sh));
    canvas.getContext('2d')?.drawImage(bitmap, crop.sx, crop.sy, crop.sw, crop.sh, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    const blob = await new Promise((resolve, reject) => {
        canvas.toBlob((next) => {
            if (!next) {
                reject(new Error('Could not orient the photo.'));

                return;
            }

            resolve(next);
        }, file.type || 'image/jpeg', 0.92);
    });

    return new File([blob], file.name || `photo-${Date.now()}.jpg`, { type: blob.type });
}

export function photoRequirement(config = {}) {
    const { min, max } = photoLimits(config);

    if (min === 0 && max === 1) {
        return 'Up to 1 photo';
    }

    if (min === 0) {
        return `Up to ${max} photos`;
    }

    if (min === max) {
        return min === 1 ? '1 photo required' : `${min} photos required`;
    }

    return `${min} to ${max} photos`;
}
