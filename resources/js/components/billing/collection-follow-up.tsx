import Form from '@/components/finance/protected-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

export type CollectionAction = {
    status: string;
    resolution_reason: string | null;
    assigned_to: number | null;
    assignee: string | null;
    contacted_on: string | null;
    promised_on: string | null;
    promised_amount: number | null;
    next_action_on: string | null;
    resolved_at: string | null;
    notes: string | null;
    events: {
        id: number;
        event_type: string;
        status_from: string | null;
        status_to: string | null;
        notes: string | null;
        occurred_at: string;
        creator: string | null;
    }[];
};

export type CollectionFollowUpProps = {
    action: CollectionAction | null;
    users: { id: number; name: string }[];
    canManage: boolean;
};

const statuses: Record<string, string> = {
    open: 'Pendiente de gestionar',
    contacted: 'Cliente contactado',
    promised: 'Promesa de pago',
    disputed: 'En disputa',
    resolved: 'Resuelto',
};
const events: Record<string, string> = {
    promise: 'Promesa de pago',
    dispute: 'Disputa',
    resolved: 'Resuelto',
    reopened: 'Reabierto',
    contact: 'Contacto con el cliente',
    note: 'Nota',
    updated: 'Seguimiento actualizado',
};
const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';
const date = (value: string) =>
    new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'medium',
    }).format(new Date(`${value.slice(0, 10)}T12:00:00`));

/** Collection follow-up of an issued customer invoice (FIN-SIMPLE-05). */
export function CollectionFollowUp({
    invoiceId,
    collection,
}: {
    invoiceId: number;
    collection: CollectionFollowUpProps;
}) {
    const action = collection.action;
    const promiseBroken =
        action?.status === 'promised' &&
        action.promised_on !== null &&
        action.promised_on < new Date().toISOString().slice(0, 10);

    return (
        <div className="grid gap-3">
            <p>
                {action
                    ? (statuses[action.status] ?? action.status)
                    : 'Sin seguimiento registrado'}
                {action?.assignee ? ` · ${action.assignee}` : ''}
                {action?.next_action_on
                    ? ` · próxima gestión ${date(action.next_action_on)}`
                    : ''}
                {action?.promised_on
                    ? ` · promesa para el ${date(action.promised_on)}`
                    : ''}
            </p>
            {promiseBroken && (
                <p role="alert">La fecha prometida ya ha pasado.</p>
            )}
            {collection.canManage && (
                <Form
                    action={`/finance/collections/${invoiceId}`}
                    method="put"
                    className="finance-form"
                >
                    {({ processing, errors }) => (
                        <>
                            <label>
                                Estado
                                <select
                                    name="status"
                                    defaultValue={action?.status ?? 'open'}
                                    className={selectClass}
                                >
                                    {Object.entries(statuses).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label>
                                Responsable
                                <select
                                    name="assigned_to"
                                    defaultValue={action?.assigned_to ?? ''}
                                    className={selectClass}
                                >
                                    <option value="">Sin asignar</option>
                                    {collection.users.map((user) => (
                                        <option key={user.id} value={user.id}>
                                            {user.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Próxima gestión
                                <Input
                                    name="next_action_on"
                                    type="date"
                                    defaultValue={action?.next_action_on ?? ''}
                                />
                            </label>
                            <label>
                                Fecha prometida
                                <Input
                                    name="promised_on"
                                    type="date"
                                    defaultValue={action?.promised_on ?? ''}
                                />
                            </label>
                            <label>
                                Importe prometido
                                <Input
                                    name="promised_amount"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    defaultValue={action?.promised_amount ?? ''}
                                />
                            </label>
                            <label>
                                Notas
                                <Textarea
                                    name="notes"
                                    rows={2}
                                    defaultValue={action?.notes ?? ''}
                                />
                            </label>
                            {Object.entries(errors).map(([key, error]) => (
                                <p role="alert" key={key}>
                                    {error}
                                </p>
                            ))}
                            <Button disabled={processing}>
                                Guardar seguimiento
                            </Button>
                        </>
                    )}
                </Form>
            )}
            {(action?.events.length ?? 0) > 0 && (
                <details>
                    <summary>Historial del seguimiento</summary>
                    {action?.events.map((event) => (
                        <small key={event.id}>
                            {events[event.event_type] ?? event.event_type}
                            {event.creator ? ` · ${event.creator}` : ''} ·{' '}
                            {date(event.occurred_at)}
                            {event.notes ? ` · ${event.notes}` : ''}
                        </small>
                    ))}
                </details>
            )}
        </div>
    );
}
