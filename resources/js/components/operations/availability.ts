export function availabilityLabel(status: string) {
    return (
        {
            available: 'Disponible',
            free: 'Sin choques conocidos',
            warning: 'Disponible con avisos',
            unknown: 'Faltan datos para confirmarlo',
        }[status] ?? 'No disponible'
    );
}
