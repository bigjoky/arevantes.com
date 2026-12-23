export const statuses: Record<string, string> = {
    pending: 'Pendientes',
    approved: 'Aprobados',
    rejected: 'Rechazados',
    cancelled: 'Cancelados',
};

export const concepts: Record<string, string> = {
    fuel: 'Combustible',
    material: 'Material',
    meals: 'Comidas',
    parking_toll: 'Aparcamiento y peajes',
    lodging: 'Alojamiento',
    other: 'Otros',
};

export const paidWith: Record<string, string> = {
    company_card: 'Tarjeta de empresa',
    own_money: 'Dinero propio',
    company_account: 'Cuenta de empresa',
};

export const money = (value: string | number) =>
    new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR',
    }).format(Number(value));

export const shortDate = (value: string) =>
    new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString('es-ES');
