import type { CustomerType } from '@/types/store';

const euros = new Intl.NumberFormat('es-ES', {
    style: 'currency',
    currency: 'EUR',
});

export function money(value: number): string {
    return euros.format(value);
}

export function taxNote(type: CustomerType): string {
    return type === 'business' ? 'sin IVA' : 'IVA incluido';
}

/** Estado del pedido tal como lo ve el comprador. */
export const orderStatus: Record<string, string> = {
    'payment-received': 'En preparación',
    'ready-for-pickup': 'Listo para recoger',
    dispatched: 'Enviado o recogido',
    refunded: 'Devuelto',
};
