export const number = (value: number, digits = 0) =>
    new Intl.NumberFormat('es-ES', { maximumFractionDigits: digits }).format(
        value,
    );
export const day = (value: string | null) =>
    value ? value.slice(0, 10).split('-').reverse().join('/') : '—';
export const euros = (value: number) =>
    new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR',
        maximumFractionDigits: 0,
    }).format(value);
