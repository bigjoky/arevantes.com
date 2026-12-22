import { Link, useForm } from '@inertiajs/react';
import { Check, CircleDashed } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';

export type Closure = {
    closed_at: string | null;
    can_manage: boolean;
    installation_id: number;
    technical_required: boolean | null;
    revision: number;
    updated_at: string;
    delivery_confirmed_at: string | null;
    requirements?: {
        key: string;
        label: string;
        done: boolean;
        detail: string;
        href: string | null;
        action: string | null;
    }[];
    tasks: {
        id: number;
        title: string;
        status: string;
        required_for_closure: boolean;
    }[];
};
const keys = { tasks: 'tasks', delivery: 'delivery', economic: 'economic' };

export default function ProjectClosure({ closure }: { closure: Closure }) {
    const requiredTasks = closure.tasks
        .filter((task) => task.required_for_closure)
        .map((task) => task.id);
    const [selected, setSelected] = useState(requiredTasks);
    const form = useForm({ reason: '' });
    const errors = form.errors as Record<string, string>;
    const requirements = closure.requirements || [];
    const done = (key: string) =>
        !!requirements.find((item) => item.key === key)?.done;
    const workReady = requirements.every(
        (item) => item.done || item.key === keys.economic,
    );
    const exception = workReady && !done(keys.economic);
    const send = (action: string, extra: Record<string, unknown> = {}) => {
        form.transform((data) => ({
            ...data,
            ...extra,
            action,
            expected_updated_at: closure.updated_at,
            expected_revision: closure.revision,
        }));
        form.post(`/installations/${closure.installation_id}/dossier`, {
            preserveScroll: true,
        });
    };
    const reason = (
        <label className="grid gap-1 text-sm">
            Motivo
            <Textarea
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
            />
        </label>
    );
    const missingReason = form.data.reason.trim().length < 5;

    return (
        <section
            className="grid min-w-0 gap-3 border-t pt-4"
            aria-label="Cierre del expediente"
        >
            <h3 className="font-medium">Cierre del expediente</h3>
            {closure.closed_at ? (
                <details>
                    <summary className="cursor-pointer text-sm underline">
                        Reabrir expediente
                    </summary>
                    <div className="mt-3 grid gap-3">
                        <p className="text-sm">
                            Habrá que confirmar de nuevo la entrega de la
                            documentación.
                        </p>
                        {reason}
                        <Button
                            className="justify-self-start"
                            variant="outline"
                            disabled={form.processing || missingReason}
                            onClick={() => send('reopen')}
                        >
                            Reabrir expediente
                        </Button>
                    </div>
                </details>
            ) : (
                <>
                    <ul className="grid gap-2">
                        {requirements.map((item) => (
                            <li
                                key={item.key}
                                className="grid min-w-0 grid-cols-[auto_1fr] gap-x-3 gap-y-1 rounded-lg border p-3 text-sm sm:grid-cols-[auto_1fr_auto]"
                            >
                                {item.done ? (
                                    <Check
                                        className="size-5 text-primary"
                                        aria-label="Cumplido"
                                    />
                                ) : (
                                    <CircleDashed
                                        className="size-5 text-muted-foreground"
                                        aria-label="Pendiente"
                                    />
                                )}
                                <div className="min-w-0">
                                    <strong className="font-medium">
                                        {item.label}
                                    </strong>
                                    <p className="break-words text-muted-foreground">
                                        {item.detail}
                                    </p>
                                    {item.key === keys.tasks &&
                                        closure.tasks.length > 0 && (
                                            <details className="mt-2">
                                                <summary className="cursor-pointer underline">
                                                    Elegir tareas obligatorias
                                                </summary>
                                                <fieldset className="mt-2 grid gap-2">
                                                    <legend className="sr-only">
                                                        Tareas obligatorias para
                                                        el cierre
                                                    </legend>
                                                    {closure.tasks.map(
                                                        (task) => (
                                                            <label
                                                                key={task.id}
                                                                className="flex items-start gap-2"
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    checked={selected.includes(
                                                                        task.id,
                                                                    )}
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setSelected(
                                                                            event
                                                                                .target
                                                                                .checked
                                                                                ? [
                                                                                      ...selected,
                                                                                      task.id,
                                                                                  ]
                                                                                : selected.filter(
                                                                                      (
                                                                                          id,
                                                                                      ) =>
                                                                                          id !==
                                                                                          task.id,
                                                                                  ),
                                                                        )
                                                                    }
                                                                />
                                                                {task.title}
                                                            </label>
                                                        ),
                                                    )}
                                                    <p className="text-xs text-muted-foreground">
                                                        Al cambiarlas habrá que
                                                        confirmar de nuevo la
                                                        entrega.
                                                    </p>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="justify-self-start"
                                                        disabled={
                                                            form.processing
                                                        }
                                                        onClick={() =>
                                                            send(
                                                                'set_required_tasks',
                                                                {
                                                                    required_activity_ids:
                                                                        selected,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Guardar tareas
                                                        obligatorias
                                                    </Button>
                                                </fieldset>
                                            </details>
                                        )}
                                </div>
                                <div className="col-start-2 sm:col-start-3">
                                    {item.key === keys.delivery &&
                                    !item.done ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={
                                                form.processing ||
                                                !done(keys.tasks)
                                            }
                                            onClick={() =>
                                                send('confirm_delivery')
                                            }
                                        >
                                            Confirmar entrega
                                        </Button>
                                    ) : (
                                        !item.done &&
                                        item.href && (
                                            <Link
                                                className="underline"
                                                href={item.href}
                                            >
                                                {item.action}
                                            </Link>
                                        )
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                    {exception && (
                        <>
                            <p className="text-sm">
                                Queda dinero por facturar o cobrar. Puedes
                                cerrar como excepción si explicas el motivo; los
                                pendientes se conservan.
                            </p>
                            {reason}
                        </>
                    )}
                    <Button
                        className="justify-self-start"
                        disabled={
                            form.processing ||
                            !workReady ||
                            (exception && missingReason)
                        }
                        onClick={() =>
                            send('close', { economic_exception: exception })
                        }
                    >
                        {exception
                            ? 'Cerrar con excepción'
                            : 'Cerrar expediente'}
                    </Button>
                    <TechnicalRequirement
                        required={closure.technical_required}
                        processing={form.processing}
                        onRequire={() => send('require_technical')}
                        onWaive={(value) =>
                            send('waive_technical', { reason: value })
                        }
                    />
                </>
            )}
            {Object.entries(errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
        </section>
    );
}

function TechnicalRequirement({
    required,
    processing,
    onRequire,
    onWaive,
}: {
    required: boolean | null;
    processing: boolean;
    onRequire: () => void;
    onWaive: (reason: string) => void;
}) {
    const [reason, setReason] = useState('');

    return (
        <details className="text-sm">
            <summary className="cursor-pointer underline">
                Validación técnica previa:{' '}
                {required === null
                    ? 'sin definir'
                    : required
                      ? 'obligatoria'
                      : 'no necesaria'}
            </summary>
            <div className="mt-3 grid gap-3">
                <p>
                    Si es obligatoria, no se puede ejecutar el trabajo sin una
                    visita técnica terminada o una ingeniería aprobada.
                </p>
                {required !== true && (
                    <Button
                        size="sm"
                        variant="outline"
                        className="justify-self-start"
                        disabled={processing}
                        onClick={onRequire}
                    >
                        Exigir validación técnica
                    </Button>
                )}
                {required !== false && (
                    <>
                        <label className="grid gap-1">
                            Motivo para no exigirla
                            <Textarea
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                            />
                        </label>
                        <Button
                            size="sm"
                            variant="outline"
                            className="justify-self-start"
                            disabled={processing || reason.trim().length < 5}
                            onClick={() => onWaive(reason)}
                        >
                            No exigir validación técnica
                        </Button>
                    </>
                )}
            </div>
        </details>
    );
}
