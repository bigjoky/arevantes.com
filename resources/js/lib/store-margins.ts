/**
 * Precio sin IVA de `units` unidades: coste × (1 + margen %). Mismo redondeo que
 * StoreMargins::cents en el servidor, que es quien guarda el precio.
 */
export function priceWithMargin(
    cost: number | null,
    margin: number | string | null | undefined,
    units = 1,
): number | null {
    if (cost === null || cost <= 0 || margin === null || margin === undefined) {
        return null;
    }

    const value = Number(margin);

    if (margin === '' || !Number.isFinite(value) || !(units > 0)) {
        return null;
    }

    const basisPoints = 10000 + Math.round(value * 100);

    return (
        Math.floor(
            (Math.round(cost * 100) * units * basisPoints) / 10000 + 0.5,
        ) / 100
    );
}

export const euros = (value: number | null) =>
    value === null
        ? '—'
        : value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

export const percent = (value: number) =>
    `${value.toLocaleString('es-ES', { maximumFractionDigits: 2 })} %`;

export const marginSources: Record<string, string> = {
    product: 'propio',
    brand: 'de la marca',
    general: 'general',
};

export type PackPriceMode = 'automatic' | 'margin' | 'manual';

/** Un pack usa su precio a mano, después su margen y, sin nada propio, el de la unidad. */
export function packPriceMode(price: string, margin: string): PackPriceMode {
    if (price !== '') {
        return 'manual';
    }

    return margin === '' ? 'automatic' : 'margin';
}
