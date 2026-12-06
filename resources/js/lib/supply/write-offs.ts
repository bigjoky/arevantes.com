export type WriteOffStatus = 'quarantined' | 'written_off' | 'released';

export type WriteOffOptions = {
    reasons: string[];
    parties: string[];
    claimParties: string[];
    claimStatuses: string[];
};

export const writeOffStatusLabels: Record<string, string> = {
    quarantined: 'En cuarentena',
    written_off: 'Dada de baja',
    released: 'Recuperada',
};

export const writeOffReasonLabels: Record<string, string> = {
    breakage: 'Rotura',
    defect: 'Defecto',
    loss: 'Pérdida',
    theft: 'Robo',
    obsolescence: 'Obsolescencia',
    other: 'Otro motivo',
};

export const writeOffPartyLabels: Record<string, string> = {
    internal: 'Interno',
    carrier: 'Transportista',
    supplier: 'Proveedor',
    customer: 'Cliente',
    third_party: 'Tercero',
    unknown: 'Desconocido',
};

export const claimPartyLabels: Record<string, string> = {
    supplier: 'Proveedor',
    carrier: 'Transportista',
    insurer: 'Aseguradora',
    other: 'Otro',
};

export const claimStatusLabels: Record<string, string> = {
    open: 'Abierta',
    accepted: 'Aceptada',
    rejected: 'Rechazada',
};

export const attachmentKindLabels: Record<string, string> = {
    evidence: 'Evidencia',
    disposal_certificate: 'Certificado de gestión de residuo',
    claim: 'Documentación de reclamación',
};
