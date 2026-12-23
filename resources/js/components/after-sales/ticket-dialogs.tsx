import { router } from '@inertiajs/react';
import { Plus, Settings2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import Dialog, {
    ProjectDialogContent as DialogContent,
} from '@/components/projects/protected-dialog';
import Form from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import {
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Installation, Ticket, User } from './service-types';
import { installationName, label } from './shared';

const fieldClass =
    'min-h-9 w-full min-w-0 max-w-none! rounded-md border border-input bg-background px-3 py-2 text-sm';

function Labelled({
    label: text,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <label className="grid min-w-0 gap-1 text-sm">
            {text}
            {children}
            <InputError message={error} />
        </label>
    );
}

function Options({ values }: { values: string[] }) {
    return values.map((value) => (
        <option key={value} value={value}>
            {label(value)}
        </option>
    ));
}

function Technicians({ users }: { users: User[] }) {
    return (
        <>
            <option value="">Sin asignar</option>
            {users.map((user) => (
                <option key={user.id} value={user.id}>
                    {user.name}
                </option>
            ))}
        </>
    );
}

export function TicketDialog({
    installations,
    users,
    installationId,
}: {
    installations?: Installation[];
    users: User[];
    installationId?: number;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);

                if (value && !installations) {
                    router.reload({ only: ['installations'] });
                }
            }}
        >
            <DialogTrigger asChild>
                <Button>
                    <Plus /> Nueva incidencia
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nueva incidencia</DialogTitle>
                </DialogHeader>
                {!installations ? (
                    <p className="text-sm">Cargando proyectos…</p>
                ) : (
                    <Form
                        action="/after-sales/tickets"
                        method="post"
                        onSuccess={() => setOpen(false)}
                        className="grid gap-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Labelled
                                    label="Proyecto"
                                    error={errors.installation_id}
                                >
                                    <select
                                        name="installation_id"
                                        required
                                        defaultValue={installationId ?? ''}
                                        className={fieldClass}
                                    >
                                        <option value="">
                                            Seleccionar proyecto
                                        </option>
                                        {installations.map((installation) => (
                                            <option
                                                key={installation.id}
                                                value={installation.id}
                                            >
                                                {installationName(installation)}
                                            </option>
                                        ))}
                                    </select>
                                </Labelled>
                                <Labelled
                                    label="Qué ocurre"
                                    error={errors.title}
                                >
                                    <input
                                        name="title"
                                        required
                                        maxLength={255}
                                        className={fieldClass}
                                    />
                                </Labelled>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Labelled
                                        label="Tipo de incidencia"
                                        error={errors.kind}
                                    >
                                        <select
                                            name="kind"
                                            className={fieldClass}
                                        >
                                            <Options
                                                values={[
                                                    'incident',
                                                    'maintenance',
                                                    'warranty',
                                                    'inspection',
                                                ]}
                                            />
                                        </select>
                                    </Labelled>
                                    <Labelled
                                        label="Prioridad"
                                        error={errors.priority}
                                    >
                                        <select
                                            name="priority"
                                            defaultValue="normal"
                                            className={fieldClass}
                                        >
                                            <Options
                                                values={[
                                                    'low',
                                                    'normal',
                                                    'high',
                                                    'urgent',
                                                ]}
                                            />
                                        </select>
                                    </Labelled>
                                </div>
                                <Labelled
                                    label="Técnico"
                                    error={errors.assigned_user_id}
                                >
                                    <select
                                        name="assigned_user_id"
                                        className={fieldClass}
                                    >
                                        <Technicians users={users} />
                                    </select>
                                </Labelled>
                                <Labelled
                                    label="Descripción"
                                    error={errors.description}
                                >
                                    <textarea
                                        name="description"
                                        rows={4}
                                        className={fieldClass}
                                    />
                                </Labelled>
                                <Button disabled={processing}>
                                    Crear incidencia
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

export function ManageTicketDialog({
    ticket,
    users,
}: {
    ticket: Ticket;
    users: User[];
}) {
    const [open, setOpen] = useState(false);
    const [status, setStatus] = useState(ticket.status);
    const solved = ['resolved', 'closed'].includes(status);

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                setStatus(ticket.status);
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <Settings2 /> Gestionar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        <span>Gestionar</span> {ticket.number}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    action={`/after-sales/tickets/${ticket.id}`}
                    method="patch"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Labelled label="Estado" error={errors.status}>
                                    <select
                                        name="status"
                                        value={status}
                                        onChange={(event) =>
                                            setStatus(event.target.value)
                                        }
                                        className={fieldClass}
                                    >
                                        <Options
                                            values={[
                                                'open',
                                                'assigned',
                                                'in_progress',
                                                'resolved',
                                                'closed',
                                            ]}
                                        />
                                    </select>
                                </Labelled>
                                <Labelled
                                    label="Técnico"
                                    error={errors.assigned_user_id}
                                >
                                    <select
                                        name="assigned_user_id"
                                        defaultValue={
                                            ticket.assigned_user?.id ?? ''
                                        }
                                        className={fieldClass}
                                    >
                                        <Technicians users={users} />
                                    </select>
                                </Labelled>
                            </div>
                            <Labelled
                                label={
                                    solved
                                        ? 'Solución aplicada (obligatoria)'
                                        : 'Solución aplicada'
                                }
                                error={errors.resolution}
                            >
                                <textarea
                                    name="resolution"
                                    rows={4}
                                    required={solved}
                                    defaultValue={ticket.resolution ?? ''}
                                    className={fieldClass}
                                />
                            </Labelled>
                            {solved && (
                                <Labelled
                                    label="Valoración del cliente"
                                    error={errors.satisfaction_rating}
                                >
                                    <select
                                        name="satisfaction_rating"
                                        defaultValue={
                                            ticket.satisfaction_rating ?? ''
                                        }
                                        className={fieldClass}
                                    >
                                        <option value="">Sin valorar</option>
                                        {[5, 4, 3, 2, 1].map((rating) => (
                                            <option key={rating} value={rating}>
                                                {rating}/5
                                            </option>
                                        ))}
                                    </select>
                                </Labelled>
                            )}
                            <Button disabled={processing}>
                                Guardar cambios
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
