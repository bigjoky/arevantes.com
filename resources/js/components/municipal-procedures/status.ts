export const statusLabels: Record<string, string> = {
    draft: 'Borrador',
    ready: 'Listo para presentar',
    submitted: 'Presentado',
    requirement: 'Requerimiento',
    granted: 'Concedido',
    denied: 'Denegado',
    archived: 'Archivado',
};

export const statusVariant: Record<
    string,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    draft: 'outline',
    ready: 'secondary',
    submitted: 'secondary',
    requirement: 'destructive',
    granted: 'default',
    denied: 'destructive',
    archived: 'outline',
};
