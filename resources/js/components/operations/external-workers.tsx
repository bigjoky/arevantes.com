import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

export type ExternalWorker = {
    id: number;
    name: string;
    company: string | null;
    is_active: boolean;
};

/** A line to add or correct someone from outside. */
export function ExternalWorkerForm({ worker }: { worker?: ExternalWorker }) {
    const form = useForm({
        name: worker?.name ?? '',
        company: worker?.company ?? '',
        is_active: worker?.is_active ?? true,
    });

    return (
        <form
            className="ops-crew-outsider"
            onSubmit={(event) => {
                event.preventDefault();

                if (worker) {
                    form.put(`/operations/external-workers/${worker.id}`, {
                        preserveScroll: true,
                        onSuccess: () => form.setDefaults(),
                    });
                } else {
                    form.post('/operations/external-workers', {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
                }
            }}
        >
            <label>
                <span>Nombre</span>
                <input
                    required
                    maxLength={255}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
            </label>
            <label>
                <span>Empresa (opcional)</span>
                <input
                    maxLength={255}
                    value={form.data.company}
                    onChange={(event) =>
                        form.setData('company', event.target.value)
                    }
                />
            </label>
            {worker && (
                <label className="ops-crew-role">
                    <input
                        type="checkbox"
                        checked={form.data.is_active}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />
                    <span>Se puede elegir</span>
                </label>
            )}
            <Button
                variant={worker ? 'outline' : 'default'}
                disabled={form.processing || (!!worker && !form.isDirty)}
            >
                {worker ? 'Guardar' : 'Añadir'}
            </Button>
            {Object.values(form.errors).map((error) => (
                <p role="alert" key={error}>
                    {error}
                </p>
            ))}
        </form>
    );
}
