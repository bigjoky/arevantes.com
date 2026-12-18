export const serviceLabels = {
    solar: 'Solar installation',
    ev_charger: 'EV charging point',
    hvac: 'Aircon / clima',
    electrical: 'Electrical installation',
    security: 'Alarm & security system',
} as const;

export type ServiceType = keyof typeof serviceLabels;

/** Áreas de un artículo: las de instalación más la tienda online, que no es un tipo de instalación. */
export const productLineLabels = {
    ...serviceLabels,
    supplies_store: 'Suministros Arevantes store',
} as const;

export type ProductLine = keyof typeof productLineLabels;

const legacyServiceLabels: Record<string, string> = {
    solar_pv: serviceLabels.solar,
};

export function serviceLabel(serviceType: string): string {
    return (
        serviceLabels[serviceType as ServiceType] ??
        legacyServiceLabels[serviceType] ??
        serviceType.replaceAll('_', ' ')
    );
}
