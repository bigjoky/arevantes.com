import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { OrderTimer } from '@/components/operations/mobile-execution';
import { Card, date, Pagination } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { translate } from '@/i18n';

/** Someone of the team without an account; their last cost is only told to whoever sees costs. */
type Outsider = {
    key: string;
    name: string;
    hourly_cost?: number | null;
    cost_by_invoice?: boolean;
};
export type HoursData = {
    content: {
        data: {
            id: number;
            started_at: string;
            ended_at: string | null;
            duration_minutes: number | null;
            travel_km: string | null;
            notes: string | null;
            cost?: number;
            cost_by_invoice?: boolean;
            name: string | null;
        }[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    hoursTotal: { minutes: number; travel_km: number; cost?: number };
    timeUsers: { id: number; name: string }[];
    timeOutsiders: Outsider[];
    otherTimer: { id: number; number: string } | null;
    timeDefaults: { hourly_cost: number; mileage_rate: number } | null;
};

const duration = (minutes: number) =>
    `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
const km = (value: number) => `${value.toLocaleString('es-ES')} km`;
const euros = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

export function OrderHours({
    orderId,
    data,
    canManage,
    running,
    canStart,
}: {
    orderId: number;
    data: HoursData;
    canManage: boolean;
    running: { id: number; started_at: string } | null;
    canStart: boolean;
}) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<number | null>(null);

    return (
        <Card title="Horas y desplazamientos">
            <p>
                {[
                    duration(data.hoursTotal.minutes),
                    km(data.hoursTotal.travel_km),
                    data.hoursTotal.cost === undefined
                        ? null
                        : euros(data.hoursTotal.cost),
                ]
                    .filter(Boolean)
                    .join(' · ')}
            </p>
            {data.otherTimer && (
                <p className="ops-warning">
                    <span>
                        Tienes un temporizador en marcha en otra orden:{' '}
                        <Link
                            href={`/work-orders/${data.otherTimer.id}?tab=hours`}
                        >
                            {data.otherTimer.number}
                        </Link>
                    </span>
                </p>
            )}
            <OrderTimer
                orderId={orderId}
                running={running}
                canStart={canStart}
            />
            {data.content.data.map((entry) => (
                <div className="ops-backlog" key={entry.id}>
                    <span>
                        <span translate="no">{entry.name}</span>
                        <small>
                            {date(entry.started_at)} ·{' '}
                            {entry.ended_at
                                ? duration(entry.duration_minutes ?? 0)
                                : 'En curso'}{' '}
                            · {km(Number(entry.travel_km ?? 0))}
                            {entry.cost !== undefined &&
                                !entry.cost_by_invoice &&
                                ` · ${euros(entry.cost)}`}
                            {entry.cost_by_invoice && (
                                <>
                                    {' · '}
                                    <span>Coste en factura</span>
                                </>
                            )}
                        </small>
                        {entry.notes && <small>{entry.notes}</small>}
                    </span>
                    {canManage &&
                        entry.ended_at &&
                        (deleting === entry.id ? (
                            <Button
                                size="sm"
                                variant="destructive"
                                onClick={() =>
                                    router.delete(`/time-entries/${entry.id}`, {
                                        preserveScroll: true,
                                        onSuccess: () => setDeleting(null),
                                    })
                                }
                            >
                                Confirmar borrado
                            </Button>
                        ) : (
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => setDeleting(entry.id)}
                            >
                                Borrar
                            </Button>
                        ))}
                </div>
            ))}
            {!data.content.total && (
                <p className="ops-empty">Todavía no hay horas registradas.</p>
            )}
            {data.content.last_page > 1 && <Pagination page={data.content} />}
            {canManage &&
                (adding ? (
                    <ManualTime
                        orderId={orderId}
                        users={data.timeUsers}
                        outsiders={data.timeOutsiders}
                        defaults={data.timeDefaults}
                        onClose={() => setAdding(false)}
                    />
                ) : (
                    <Button variant="outline" onClick={() => setAdding(true)}>
                        Añadir horas a mano
                    </Button>
                ))}
        </Card>
    );
}

function ManualTime({
    orderId,
    users,
    outsiders,
    defaults,
    onClose,
}: {
    orderId: number;
    users: { id: number; name: string }[];
    outsiders: Outsider[];
    defaults: HoursData['timeDefaults'];
    onClose: () => void;
}) {
    const form = useForm({
        worker:
            users.length === 1 && !outsiders.length
                ? `user:${users[0].id}`
                : '',
        cost_by_invoice: false,
        started_at: '',
        ended_at: '',
        travel_km: '0',
        notes: '',
        hourly_cost: String(defaults?.hourly_cost ?? ''),
        mileage_rate: String(defaults?.mileage_rate ?? ''),
    });
    const { locale } = useLocale();
    const protection = useOperationsFormProtection(() => form);
    const choose = (worker: string) => {
        const outsider = outsiders.find((item) => item.key === worker);
        // The cost of someone from outside is not guessed: it is their last one or it is written.
        const cost =
            outsider?.hourly_cost ??
            (worker.startsWith('external:') ? '' : defaults?.hourly_cost);

        form.setData({
            ...form.data,
            worker,
            hourly_cost: String(cost ?? ''),
            cost_by_invoice: outsider?.cost_by_invoice ?? false,
        });
    };
    const field = (
        name: 'started_at' | 'ended_at' | 'travel_km' | 'hourly_cost',
        label: string,
        type = 'number',
    ) => (
        <label>
            {label}
            <input
                required
                type={type}
                min={type === 'number' ? '0' : undefined}
                step={type === 'number' ? '0.01' : undefined}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
            />
        </label>
    );

    return (
        <>
            {protection.confirmation}
            <form
                className="ops-schedule-form"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (!protection.beginSubmit()) {
                        return;
                    }

                    form.transform(({ worker, ...values }) =>
                        worker.startsWith('user:')
                            ? { ...values, user_id: worker.slice(5) }
                            : { ...values, worker },
                    );
                    form.post(`/work-orders/${orderId}/time-entries`, {
                        preserveScroll: true,
                        onSuccess: () => protection.saved(onClose),
                        onFinish: protection.finishSubmit,
                    });
                }}
            >
                <h3>Añadir horas a mano</h3>
                <label>
                    Persona
                    <select
                        required
                        value={form.data.worker}
                        onChange={(event) => choose(event.target.value)}
                    >
                        <option value="">Seleccionar</option>
                        {outsiders.length > 0 && (
                            <optgroup
                                label={translate(
                                    'Del equipo, sin usuario',
                                    locale,
                                )}
                            >
                                {outsiders.map((person) => (
                                    <option
                                        key={person.key}
                                        value={person.key}
                                        translate="no"
                                    >
                                        {person.name}
                                    </option>
                                ))}
                            </optgroup>
                        )}
                        <optgroup label={translate('Con usuario', locale)}>
                            {users.map((user) => (
                                <option
                                    key={user.id}
                                    value={`user:${user.id}`}
                                    translate="no"
                                >
                                    {user.name}
                                </option>
                            ))}
                        </optgroup>
                    </select>
                </label>
                {field('started_at', 'Inicio', 'datetime-local')}
                {field('ended_at', 'Fin', 'datetime-local')}
                {field('travel_km', 'Desplazamiento (km)')}
                {defaults && form.data.worker.startsWith('external:') && (
                    <label className="ops-wide ops-invoice-cost">
                        <input
                            type="checkbox"
                            checked={form.data.cost_by_invoice}
                            onChange={(event) =>
                                form.setData(
                                    'cost_by_invoice',
                                    event.target.checked,
                                )
                            }
                        />
                        <span>Su coste llega en una factura</span>
                        <small>
                            No se suma aquí para no contarlo dos veces. Asigna
                            esa factura al proyecto para que cuente en su
                            margen.
                        </small>
                    </label>
                )}
                {defaults && !form.data.cost_by_invoice && (
                    <>
                        {field('hourly_cost', 'Coste por hora (€)')}
                        <label>
                            Coste por km (€)
                            <input
                                required
                                type="number"
                                min="0"
                                step="0.001"
                                value={form.data.mileage_rate}
                                onChange={(event) =>
                                    form.setData(
                                        'mileage_rate',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                    </>
                )}
                <label className="ops-wide">
                    Actuación realizada
                    <textarea
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </label>
                {Object.values(form.errors).map((error) => (
                    <p role="alert" key={error}>
                        {error}
                    </p>
                ))}
                <Button disabled={form.processing}>Guardar horas</Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => protection.requestClose(onClose)}
                >
                    Cancelar
                </Button>
            </form>
        </>
    );
}
