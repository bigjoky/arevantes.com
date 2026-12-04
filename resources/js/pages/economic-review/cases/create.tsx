import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { money } from '../form';
import type { Movement } from '../form';
import { Shell, Errors, field, panel, casesBase } from './shared';
import type { CaseOptions } from './shared';
export default function Create(
    p: CaseOptions & {
        movements: Movement[];
        selected: number | null;
        actor: number;
    },
) {
    const f = useForm({
        action_key: crypto.randomUUID(),
        kind: 'other',
        movement_ids: p.selected ? [p.selected] : ([] as number[]),
        responsible_id: p.actor,
        description: '',
        available_documents: '',
        pending_documents: '',
    });
    function submit(e: FormEvent) {
        e.preventDefault();
        f.post(casesBase);
    }

    return (
        <Shell title="Abrir expediente">
            <form onSubmit={submit} className={`${panel} max-w-4xl`}>
                <Errors errors={f.errors} />
                <p>
                    Relaciona operaciones existentes. Sus registros e importes
                    originales se conservan.
                </p>
                <label className="block">
                    Tipo de incidencia
                    <select
                        className={field}
                        value={f.data.kind}
                        onChange={(e) => f.setData('kind', e.target.value)}
                    >
                        {Object.entries(p.kinds).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="block">
                    Responsable
                    <select
                        className={field}
                        value={f.data.responsible_id}
                        onChange={(e) =>
                            f.setData('responsible_id', Number(e.target.value))
                        }
                    >
                        {p.owners.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.name}
                            </option>
                        ))}
                    </select>
                </label>
                <fieldset className="max-h-80 space-y-2 overflow-y-auto rounded border p-3">
                    <legend>
                        Movimientos afectados (últimos 200, más el seleccionado)
                    </legend>
                    {p.movements.map((m) => (
                        <label
                            className="flex items-start gap-3 rounded border p-3"
                            key={m.id}
                        >
                            <input
                                type="checkbox"
                                checked={f.data.movement_ids.includes(m.id)}
                                onChange={(e) =>
                                    f.setData(
                                        'movement_ids',
                                        e.target.checked
                                            ? [...f.data.movement_ids, m.id]
                                            : f.data.movement_ids.filter(
                                                  (id) => id !== m.id,
                                              ),
                                    )
                                }
                            />
                            <span className="min-w-0 break-words">
                                #{m.id} · {m.concept}
                                <span className="block text-sm">
                                    {m.effective_date} ·{' '}
                                    {m.type === 'in' ? 'Entrada' : 'Salida'} ·{' '}
                                    {money(m.amount)} · {m.third_party}
                                </span>
                            </span>
                        </label>
                    ))}
                </fieldset>
                <p>
                    Volumen asociado:{' '}
                    {money(
                        p.movements
                            .filter((m) => f.data.movement_ids.includes(m.id))
                            .reduce((n, m) => n + Number(m.amount), 0),
                    )}{' '}
                    EUR. No es un saldo contable.
                </p>
                {(
                    [
                        'description',
                        'available_documents',
                        'pending_documents',
                    ] as const
                ).map((k, i) => (
                    <label className="block" key={k}>
                        {
                            [
                                'Descripción del problema',
                                'Documentación disponible',
                                'Documentación pendiente',
                            ][i]
                        }
                        <textarea
                            required={i === 0}
                            minLength={i === 0 ? 10 : undefined}
                            className={field}
                            value={f.data[k]}
                            onChange={(e) => f.setData(k, e.target.value)}
                        />
                    </label>
                ))}
                <button
                    disabled={f.processing}
                    className="rounded bg-primary px-4 py-2 text-primary-foreground"
                >
                    Abrir expediente
                </button>
            </form>
        </Shell>
    );
}
