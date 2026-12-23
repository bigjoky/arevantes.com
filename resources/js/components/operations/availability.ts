export function availabilityLabel(status: string) {
    return (
        {
            available: 'Disponible',
            warning: 'Disponible con avisos',
            unknown: 'Faltan datos para confirmarlo',
        }[status] ?? 'No disponible'
    );
}
