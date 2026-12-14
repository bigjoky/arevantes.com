export type ProcedureDeadline = {
    date: string;
    days: number;
    label: string;
    severity: 'critical' | 'warning' | 'neutral';
};

/** Fechas del expediente (AAAA-MM-DD) en formato dd/mm/aaaa, sin desfase horario. */
export const formatDay = (value: string) =>
    value.slice(0, 10).split('-').reverse().join('/');

const tones: Record<ProcedureDeadline['severity'], string> = {
    critical: 'text-destructive',
    warning: 'text-amber-700',
    neutral: 'text-muted-foreground',
};

export function DeadlineText({ deadline }: { deadline: ProcedureDeadline }) {
    return (
        <div className={'text-xs ' + tones[deadline.severity]}>
            <span className="font-medium">{formatDay(deadline.date)}</span>
            {' · '}
            {deadline.days < 0 ? (
                <span>Vencido</span>
            ) : deadline.days === 0 ? (
                <span>Hoy</span>
            ) : (
                <>
                    <span>Días restantes:</span> {deadline.days}
                </>
            )}
            <div>{deadline.label}</div>
        </div>
    );
}
