import { Form, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { InstallationRow } from './types';

const roles: Record<string, string> = {
    owner: 'Propietario',
    co_owner: 'Copropietario',
    tenant: 'Inquilino',
    authorized_contact: 'Contacto autorizado',
};
const fieldClass =
    'h-9 w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm';

export default function ProjectPeople({
    projectId,
    people,
    customers,
    canManage,
    canOpen,
}: {
    projectId: number;
    people: NonNullable<InstallationRow['people']>;
    customers?: { id: number; name: string }[] | null;
    canManage: boolean;
    canOpen: boolean;
}) {
    const [open, setOpen] = useState(false);

    return (
        <section className="projects-panel">
            <header>
                <h2>Personas</h2>
                {canManage && (
                    <Dialog
                        open={open}
                        onOpenChange={(value) => {
                            setOpen(value);

                            if (value && !customers) {
                                router.reload({ only: ['customers'] });
                            }
                        }}
                    >
                        <DialogTrigger asChild>
                            <Button size="sm" variant="outline">
                                <Plus /> Añadir persona
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>Añadir persona</DialogTitle>
                                <DialogDescription>
                                    Copropietarios, inquilinos y contactos
                                    autorizados que ya están dados de alta como
                                    clientes.
                                </DialogDescription>
                            </DialogHeader>
                            {!customers ? (
                                <p className="text-sm">Cargando clientes…</p>
                            ) : (
                                <Form
                                    action={`/installations/${projectId}/people`}
                                    method="post"
                                    options={{ preserveScroll: true }}
                                    onSuccess={() => setOpen(false)}
                                    className="grid min-w-0 gap-3"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <label className="grid min-w-0 gap-1 text-sm">
                                                Persona
                                                <select
                                                    name="person_id"
                                                    required
                                                    className={fieldClass}
                                                >
                                                    <option value="">
                                                        Seleccionar cliente
                                                    </option>
                                                    {customers
                                                        .filter(
                                                            ({ id }) =>
                                                                !people.some(
                                                                    (person) =>
                                                                        person.id ===
                                                                        id,
                                                                ),
                                                        )
                                                        .map((customer) => (
                                                            <option
                                                                key={
                                                                    customer.id
                                                                }
                                                                value={
                                                                    customer.id
                                                                }
                                                            >
                                                                {customer.name}
                                                            </option>
                                                        ))}
                                                </select>
                                                <InputError
                                                    message={errors.person_id}
                                                />
                                            </label>
                                            <label className="grid gap-1 text-sm">
                                                Relación
                                                <select
                                                    name="role"
                                                    defaultValue="co_owner"
                                                    className={fieldClass}
                                                >
                                                    {Object.entries(roles).map(
                                                        ([value, label]) => (
                                                            <option
                                                                key={value}
                                                                value={value}
                                                            >
                                                                {label}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                            <label className="grid gap-1 text-sm">
                                                Porcentaje de propiedad
                                                (opcional)
                                                <Input
                                                    name="ownership_percentage"
                                                    type="number"
                                                    min="0.01"
                                                    max="100"
                                                    step="0.01"
                                                />
                                                <InputError
                                                    message={
                                                        errors.ownership_percentage
                                                    }
                                                />
                                            </label>
                                            <Button disabled={processing}>
                                                Añadir persona
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </DialogContent>
                    </Dialog>
                )}
            </header>
            {people.length === 0 && (
                <p className="projects-empty">No hay personas vinculadas.</p>
            )}
            {people.map((person) => (
                <div
                    key={person.id}
                    className="flex min-w-0 items-start justify-between gap-3 border-t py-3 text-sm"
                >
                    <div className="grid min-w-0 gap-0.5 break-words">
                        {canOpen ? (
                            <Link
                                className="font-medium underline"
                                href={`/people/${person.id}`}
                            >
                                {person.name}
                            </Link>
                        ) : (
                            <strong>{person.name}</strong>
                        )}
                        <span className="text-xs text-muted-foreground">
                            {person.is_primary
                                ? 'Titular principal'
                                : roles[person.role] || person.role}
                            {person.ownership_percentage &&
                                ` · ${Number(person.ownership_percentage)} %`}
                        </span>
                        {person.phone && (
                            <a href={`tel:${person.phone}`}>{person.phone}</a>
                        )}
                        {person.email && (
                            <a href={`mailto:${person.email}`}>
                                {person.email}
                            </a>
                        )}
                    </div>
                    {canManage && !person.is_primary && (
                        <Form
                            action={`/installations/${projectId}/people/${person.id}`}
                            method="delete"
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    disabled={processing}
                                    aria-label={`Quitar a ${person.name}`}
                                >
                                    Quitar
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            ))}
        </section>
    );
}
