import { router, useHttp } from '@inertiajs/react';
import { TriangleAlert, Upload } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { day, number } from './format';

type Range = { from: string; to: string };
type Preview = {
    from: string | null;
    to: string | null;
    days: number;
    kwh: number;
    export_kwh: number | null;
    self_consumption_kwh: number | null;
    estimated_hours: number;
    max_hour_kwh: number;
    periods: (Range & { days: number; kwh: number })[];
    gaps: (Range & { days: number })[];
    gap_count: number;
    missing_days: number;
    conflict_days: number;
    duplicates: number;
    invalid_rows: number;
    outside_holder_days: number;
    unfinished_days: number;
    already_recorded_days: number;
    replaceable: (Range & { kwh: number })[];
    warnings: string[];
    token: string;
};
type ImportForm = { file: File | null; replace: boolean };

const warningLabels: Record<string, string> = {
    no_cups:
        'El fichero no indica el CUPS. Comprueba que es de este suministro.',
    no_unit: 'El fichero no indica la unidad. Se ha leído como kWh.',
    over_power:
        'Hay horas con más consumo del que permite la potencia. Puede que el fichero esté en Wh o que se haya modificado con una hoja de cálculo.',
    self_consumption_not_recorded:
        'El fichero trae excedentes o autoconsumo y la ficha no indica que haya autoconsumo. Revisa ese dato.',
};

export function CurveImportDialog({ base }: { base: string }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Upload /> <span>Importar CSV</span>
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Importar consumo por horas</DialogTitle>
                    <DialogDescription>
                        Usa el CSV horario que el cliente descarga de su
                        distribuidora o de Datadis. No se guarda nada hasta que
                        lo confirmes.
                    </DialogDescription>
                </DialogHeader>
                <CurveImport base={base} close={() => setOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}

function CurveImport({ base, close }: { base: string; close: () => void }) {
    const id = useId();
    const latest = useRef(0);
    const http = useHttp<ImportForm, Preview>({ file: null, replace: false });
    const [selection, setSelection] = useState<ImportForm>({
        file: null,
        replace: false,
    });
    const [preview, setPreview] = useState<Preview | null>(null);
    const [error, setError] = useState<string>();
    const [saving, setSaving] = useState(false);

    const load = async (next: ImportForm) => {
        const request = ++latest.current;
        setSelection(next);
        setPreview(null);
        setError(undefined);

        if (!next.file) {
            return;
        }

        http.transform(() => next);

        try {
            const result = await http.post(`${base}/imports/preview`, {
                onError: (errors) => {
                    if (request === latest.current) {
                        setError(Object.values(errors).flat().join(' '));
                    }
                },
            });

            // Si se eligió otro fichero mientras tanto, esta respuesta ya no vale.
            if (request === latest.current && result) {
                setPreview(result);
            }
        } catch {
            if (request === latest.current) {
                setError(
                    (current) =>
                        current ??
                        'No se ha podido leer el fichero. Inténtalo de nuevo.',
                );
            }
        }
    };
    const save = () => {
        if (!preview || !selection.file) {
            return;
        }

        router.post(
            `${base}/imports`,
            { ...selection, token: preview.token },
            {
                preserveScroll: true,
                forceFormData: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: close,
                onError: (errors) => {
                    setPreview(null);
                    setError(Object.values(errors).join(' '));
                },
            },
        );
    };

    return (
        <div className="grid gap-4 text-sm">
            <div className="grid gap-2">
                <Label htmlFor={id}>Fichero CSV</Label>
                <Input
                    id={id}
                    type="file"
                    accept=".csv"
                    disabled={saving}
                    onChange={(event) =>
                        load({
                            file: event.target.files?.[0] ?? null,
                            replace: false,
                        })
                    }
                />
                <InputError message={error} />
            </div>
            <div aria-live="polite">
                {selection.file && !preview && !error && (
                    <p className="text-muted-foreground">Leyendo el fichero…</p>
                )}
                {preview && (
                    <PreviewDetails
                        preview={preview}
                        replace={selection.replace}
                        onReplace={(replace) => load({ ...selection, replace })}
                    />
                )}
            </div>
            <DialogFooter>
                <Button type="button" variant="outline" onClick={close}>
                    Cancelar
                </Button>
                <Button
                    type="button"
                    disabled={!preview || preview.days === 0 || saving}
                    onClick={save}
                >
                    {saving ? 'Guardando…' : 'Guardar consumos'}
                </Button>
            </DialogFooter>
        </div>
    );
}

function PreviewDetails({
    preview,
    replace,
    onReplace,
}: {
    preview: Preview;
    replace: boolean;
    onReplace: (replace: boolean) => void;
}) {
    const skipped = [
        [preview.missing_days, 'Días sin todas sus horas'],
        [preview.conflict_days, 'De ellos, con lecturas contradictorias'],
        [preview.already_recorded_days, 'Días que ya tienen consumo'],
        [preview.outside_holder_days, 'Días de otro titular'],
        [preview.unfinished_days, 'Días sin terminar o futuros'],
        [preview.duplicates, 'Horas repetidas'],
        [preview.invalid_rows, 'Filas que no se entienden'],
    ].filter(([count]) => Number(count) > 0) as [number, string][];

    return (
        <div className="space-y-4">
            {preview.days > 0 ? (
                <dl className="grid gap-3 sm:grid-cols-3">
                    <Figure label="Se guardará">
                        <strong className="text-base">
                            {number(preview.kwh, 1)} kWh
                        </strong>
                    </Figure>
                    <Figure label="Periodo">
                        {day(preview.from)} – {day(preview.to)}
                    </Figure>
                    <Figure label="Días completos">
                        {number(preview.days)}
                    </Figure>
                    <Figure label="Hora de más consumo">
                        {number(preview.max_hour_kwh, 3)} kWh
                    </Figure>
                    <Figure label="Horas estimadas">
                        {number(preview.estimated_hours)}
                    </Figure>
                    {preview.export_kwh !== null && (
                        <Figure label="Excedentes">
                            {number(preview.export_kwh, 1)} kWh
                        </Figure>
                    )}
                    {preview.self_consumption_kwh !== null && (
                        <Figure label="Autoconsumo">
                            {number(preview.self_consumption_kwh, 1)} kWh
                        </Figure>
                    )}
                </dl>
            ) : (
                <p role="status" className="font-medium">
                    No hay días completos nuevos que guardar.
                </p>
            )}

            {preview.warnings.length > 0 && (
                <div
                    role="alert"
                    className="flex gap-2 rounded-md border border-amber-500/50 bg-amber-500/10 p-3"
                >
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                    <ul className="space-y-1">
                        {preview.warnings.map((key) => (
                            <li key={key}>{warningLabels[key]}</li>
                        ))}
                    </ul>
                </div>
            )}

            {preview.replaceable.length > 0 && (
                <label className="flex cursor-pointer items-start gap-2 rounded-md border p-3">
                    <input
                        type="checkbox"
                        className="mt-0.5 size-4"
                        checked={replace}
                        onChange={(event) => onReplace(event.target.checked)}
                    />
                    <span>
                        <span className="block">
                            Sustituir los consumos escritos a mano que el
                            fichero cubre por completo:
                        </span>
                        {preview.replaceable.map((row) => (
                            <span
                                key={row.from}
                                className="block text-xs text-muted-foreground"
                            >
                                {day(row.from)} – {day(row.to)} ·{' '}
                                {number(row.kwh, 3)} kWh
                            </span>
                        ))}
                    </span>
                </label>
            )}

            {skipped.length > 0 && (
                <div>
                    <h5 className="font-medium">No se guardará</h5>
                    <ul className="mt-1 divide-y">
                        {skipped.map(([count, label]) => (
                            <li
                                key={label}
                                className="flex justify-between gap-3 py-1.5"
                            >
                                <span>{label}</span>
                                <span>{number(count)}</span>
                            </li>
                        ))}
                    </ul>
                    {preview.gaps.length > 0 && (
                        <p className="mt-2 text-xs text-muted-foreground">
                            <span>Huecos: </span>
                            <span>
                                {preview.gaps
                                    .map((gap) =>
                                        gap.days === 1
                                            ? day(gap.from)
                                            : `${day(gap.from)} – ${day(gap.to)}`,
                                    )
                                    .join('; ')}
                                {preview.gap_count > preview.gaps.length
                                    ? '; …'
                                    : ''}
                            </span>
                        </p>
                    )}
                </div>
            )}

            {preview.periods.length > 0 && (
                <details className="rounded-md border p-3">
                    <summary className="cursor-pointer font-medium">
                        Consumo por meses
                    </summary>
                    <ul className="mt-2 divide-y">
                        {preview.periods.map((row) => (
                            <li
                                key={row.from}
                                className="flex justify-between gap-3 py-1.5"
                            >
                                <span>
                                    {day(row.from)} – {day(row.to)}
                                </span>
                                <span>{number(row.kwh, 1)} kWh</span>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </div>
    );
}

function Figure({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-1">{children}</dd>
        </div>
    );
}
