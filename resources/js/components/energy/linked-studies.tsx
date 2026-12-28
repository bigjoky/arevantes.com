import { ScenarioFigures } from './energy-studies';
import type { Scenario } from './energy-studies';
import { number } from './format';

export type LinkedStudy = {
    id: number;
    approved: boolean;
    kwp: number;
    battery_kwh: number | null;
    taxes_included: boolean;
    extension: boolean;
    scenarios: { solar: Scenario; battery?: Scenario };
};

/** Estudios de ahorro del presupuesto. Solo para el equipo: el PDF del cliente no los lleva. */
export function LinkedStudies({ studies }: { studies: LinkedStudy[] }) {
    return studies.length === 0 ? null : (
        <section className="space-y-3 border-t pt-5 text-sm">
            <div>
                <h2 className="font-semibold">Estudio de ahorro</h2>
                <p className="text-muted-foreground">
                    Solo para uso interno. No aparece en el PDF del cliente.
                </p>
            </div>
            {studies.map((study) => (
                <div key={study.id} className="space-y-2">
                    <p className="font-medium">
                        {number(study.kwp, 2)} kWp
                        {study.battery_kwh !== null &&
                            ` + ${number(study.battery_kwh, 2)} kWh`}
                    </p>
                    {!study.approved && (
                        <p role="alert" className="text-destructive">
                            Ingeniería cambió el cálculo después de aprobarlo.
                            Haz un estudio nuevo.
                        </p>
                    )}
                    <ScenarioFigures
                        scenarios={study.scenarios}
                        extension={study.extension}
                    />
                    <p className="text-xs text-muted-foreground">
                        {study.taxes_included
                            ? 'Importes con impuestos incluidos.'
                            : 'Importes sin impuestos.'}
                    </p>
                </div>
            ))}
        </section>
    );
}
