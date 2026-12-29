export async function pngBlob(file) {
    const bitmap = await createImageBitmap(file);
    const canvas = document.createElement('canvas');
    canvas.width = bitmap.width;
    canvas.height = bitmap.height;
    canvas.getContext('2d')?.drawImage(bitmap, 0, 0);
    bitmap.close();

    return await new Promise((resolve, reject) => {
        canvas.toBlob((blob) => {
            if (!blob) {
                reject(new Error('Could not prepare the photo.'));

                return;
            }

            resolve(blob);
        }, 'image/png');
    });
}

function uploadHeaders(headers = {}) {
    const next = { 'Content-Type': 'image/png' };
    Object.entries(headers).forEach(([name, value]) => {
        if (name.toLowerCase() === 'host') {
            return;
        }

        next[name] = Array.isArray(value) ? value.join(', ') : value;
    });

    return next;
}

export async function putPhoto(url, blob, headers = {}) {
    const response = await fetch(url, {
        method: 'PUT',
        body: blob,
        credentials: 'omit',
        headers: uploadHeaders(headers),
    });

    if (!response.ok) {
        throw new Error('The photo upload failed.');
    }

    return response;
}
