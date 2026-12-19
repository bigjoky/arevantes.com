import { PiggyBank } from 'lucide-react';

type Estimated = { status: 'estimated'; notes: string[] };

export type ProcedureSavings = {
    type: 'icio' | 'ibi';
    source: string;
    bonus_percent: number;
} & (
    | { status: 'missing'; missing: string[] }
    | { status: 'blocked'; reasons: string[] }
    | (Estimated & {
          type: 'icio';
          tax_rate: number;
          base: number;
          quota: number;
          saving: number;
          payable: number;
      })
    | (Estimated & {
          type: 'ibi';
          cap_percent: number;
          annual_quota: number;
          annual_saving: number;
          capped: boolean;
          years: { year: number; saving: number }[];
          lost_years: number[];
          saving: number;
      })
);

const euros = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between gap-3 border-b py-1 last:border-0">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium tabular-nums">{value}</dd>
        </div>
    );
}

/** Ahorro estimado de la bonificación con las reglas de la ordenanza. */
export function ProcedureSavingsPanel({
    savings,
}: {
    savings: ProcedureSavings;
}) {
    return (
        <div className="space-y-2 rounded-md border p-3 text-sm">
            <h3 className="flex items-center gap-1.5 font-semibold">
                <PiggyBank className="size-4" />
                Ahorro estimado para el titular
            </h3>
            {savings.status === 'missing' && (
                <p className="text-muted-foreground">
                    Sin estimación: falta {savings.missing.join(', ')}.
                </p>
            )}
            {savings.status === 'blocked' && (
                <p className="text-destructive">
                    La bonificación no procede tal como está el trámite:{' '}
                    {savings.reasons.join('; ')}.
                </p>
            )}
            {savings.status === 'estimated' && savings.type === 'icio' && (
                <dl className="text-sm">
                    <Row
                        label="Base estimada (presupuesto sin IVA)"
                        value={euros(savings.base)}
                    />
                    <Row
                        label={
                            'Cuota del ICIO (' +
                            savings.tax_rate.toLocaleString('es-ES') +
                            ' %)'
                        }
                        value={euros(savings.quota)}
                    />
                    <Row
                        label={
                            'Ahorro con la bonificación (' +
                            savings.bonus_percent +
                            ' %)'
                        }
                        value={euros(savings.saving)}
                    />
                    <Row
                        label="Cuota a pagar con la bonificación"
                        value={euros(savings.payable)}
                    />
                </dl>
            )}
            {savings.status === 'estimated' && savings.type === 'ibi' && (
                <dl className="text-sm">
                    <Row
                        label="Cuota íntegra anual del IBI"
                        value={euros(savings.annual_quota)}
                    />
                    <Row
                        label={
                            'Ahorro anual (' +
                            savings.bonus_percent +
                            ' %' +
                            (savings.capped
                                ? ', limitado al ' +
                                  savings.cap_percent +
                                  ' % del coste'
                                : '') +
                            ')'
                        }
                        value={euros(savings.annual_saving)}
                    />
                    {savings.years.map((year) => (
                        <Row
                            key={year.year}
                            label={'Ejercicio ' + year.year}
                            value={euros(year.saving)}
                        />
                    ))}
                    <Row
                        label="Ahorro total estimado"
                        value={euros(savings.saving)}
                    />
                </dl>
            )}
            {savings.status === 'estimated' &&
                savings.notes.map((note) => (
                    <p key={note} className="text-xs text-muted-foreground">
                        {note}
                    </p>
                ))}
            <p className="text-xs text-muted-foreground">
                Estimación según {savings.source}. El importe definitivo lo fija
                el Ayuntamiento al liquidar y resolver.
            </p>
        </div>
    );
}
