export type OrderTemplate = {
    id: number;
    name: string;
    kind: string;
    service_type: string | null;
    title: string;
    estimated_duration_minutes: number;
    skills: string[];
    tasks_count: number;
    evidence_count: number;
    documents_count: number;
};
export type Decision = { status: string; issues: string[] };

/** The one the server would use by itself; templates come in its order of preference. */
export function proposedTemplate(
    templates: OrderTemplate[],
    serviceType: string | undefined,
    kind: string,
): OrderTemplate | undefined {
    return serviceType
        ? templates.find(
              (item) => item.service_type === serviceType && item.kind === kind,
          )
        : undefined;
}

/** Why the order cannot be created yet, or null when it can. */
export function readyProblem(order: {
    installation: boolean;
    start: string;
    end: string;
    technicianId: string;
    technician?: Decision;
    vehicleId: string;
    vehicleRequired: boolean;
    vehicle?: Decision;
    crew?: boolean;
    crewBlocked?: boolean;
    checked: boolean;
}): string | null {
    const dated = !!order.start && !!order.end;

    if (!order.installation) {
        return 'Elige primero la instalación.';
    }

    if (!!order.start !== !!order.end) {
        return 'Indica el inicio y el fin, o deja los dos vacíos.';
    }

    if (order.vehicleRequired && !order.vehicleId) {
        return 'Elige el vehículo que necesita este trabajo.';
    }

    if (order.vehicleId && !dated) {
        return 'Indica la fecha para comprobar el vehículo.';
    }

    if (
        dated &&
        !order.checked &&
        (order.technicianId || order.vehicleId || order.crew)
    ) {
        return 'Falta comprobar la disponibilidad.';
    }

    if (dated && order.technician?.status === 'unavailable') {
        return 'La persona elegida no está disponible en esa fecha.';
    }

    if (dated && order.crewBlocked) {
        return 'Hay personas del equipo que no están disponibles en esa fecha.';
    }

    if (order.vehicleId && order.vehicle?.status !== 'available') {
        return 'El vehículo elegido no está disponible en esa fecha.';
    }

    return null;
}
