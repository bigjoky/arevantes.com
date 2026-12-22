import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { OrderTimer } from '@/components/operations/mobile-execution';
import { Card, date, Pagination } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';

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
            user: { name: string } | null;
        }[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    hoursTotal: { minutes: number; travel_km: number; cost?: number };
    timeUsers: { id: number; name: string }[];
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
                        {entry.user?.name}
                        <small>
                            {date(entry.started_at)} ·{' '}
                            {entry.ended_at
                                ? duration(entry.duration_minutes ?? 0)
                                : 'En curso'}{' '}
                            · {km(Number(entry.travel_km ?? 0))}
                            {entry.cost !== undefined &&
                                ` · ${euros(entry.cost)}`}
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
    defaults,
    onClose,
}: {
    orderId: number;
    users: { id: number; name: string }[];
    defaults: HoursData['timeDefaults'];
    onClose: () => void;
}) {
    const form = useForm({
        user_id: users.length === 1 ? String(users[0].id) : '',
        started_at: '',
        ended_at: '',
        travel_km: '0',
        notes: '',
        hourly_cost: String(defaults?.hourly_cost ?? ''),
        mileage_rate: String(defaults?.mileage_rate ?? ''),
    });
    const protection = useOperationsFormProtection(() => form);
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

                    form.post(`/work-orders/${orderId}/time-entries`, {
                        preserveScroll: true,
                        onSuccess: () => protection.saved(onClose),
                        onFinish: protection.finishSubmit,
                    });
                }}
            >
                <h3>Añadir horas a mano</h3>
                <label>
                    Técnico
                    <select
                        required
                        value={form.data.user_id}
                        onChange={(event) =>
                            form.setData('user_id', event.target.value)
                        }
                    >
                        <option value="">Seleccionar</option>
                        {users.map((user) => (
                            <option key={user.id} value={user.id}>
                                {user.name}
                            </option>
                        ))}
                    </select>
                </label>
                {field('started_at', 'Inicio', 'datetime-local')}
                {field('ended_at', 'Fin', 'datetime-local')}
                {field('travel_km', 'Desplazamiento (km)')}
                {defaults && (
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
