/** Lado mayor que se envía. El servidor rechaza fotos mucho mayores: no caben en su memoria. */
export const MAX_PHOTO_SIDE = 2400;

export function fitWithin(width: number, height: number, side: number) {
    const scale = Math.min(1, side / Math.max(width, height));

    return {
        width: Math.max(1, Math.round(width * scale)),
        height: Math.max(1, Math.round(height * scale)),
    };
}

/**
 * Reduce en el navegador una foto grande, ya girada como se ve y sobre blanco.
 * Las que ya caben se devuelven tal cual. Falla si el navegador no puede abrirla.
 */
export async function shrinkPhoto(file: File): Promise<File> {
    const url = URL.createObjectURL(file);

    try {
        const image = new Image();
        image.src = url;
        await image.decode();
        const { naturalWidth, naturalHeight } = image;
        const size = fitWithin(naturalWidth, naturalHeight, MAX_PHOTO_SIDE);

        if (size.width === naturalWidth && size.height === naturalHeight) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = size.width;
        canvas.height = size.height;
        const context = canvas.getContext('2d');

        if (!context) {
            throw new Error('Canvas is not available.');
        }

        context.fillStyle = '#fff';
        context.fillRect(0, 0, size.width, size.height);
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, 0, 0, size.width, size.height);
        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', 0.92),
        );

        if (!blob) {
            throw new Error('The photo could not be encoded.');
        }

        return new File([blob], file.name.replace(/\.[^.]*$/, '') + '.jpg', {
            type: 'image/jpeg',
        });
    } finally {
        URL.revokeObjectURL(url);
    }
}
