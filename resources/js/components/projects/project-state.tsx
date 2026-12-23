import { useForm } from '@inertiajs/react';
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
import { Textarea } from '@/components/ui/textarea';

export type StateDecision = {
    action: 'cancel' | 'reopen';
    blocker: string | null;
};
const texts = {
    cancel: {
        button: 'Cancelar proyecto',
        detail: 'El proyecto deja de contar como trabajo pendiente. Puedes reabrirlo más adelante.',
    },
    reopen: {
        button: 'Reabrir proyecto',
        detail: 'El estado se recalcula con sus órdenes de trabajo y presupuestos.',
    },
};

/** Work orders move the state; by hand it is only cancelled or reopened. */
export default function ProjectState({
    projectId,
    name,
    decision,
}: {
    projectId: number;
    name: string;
    decision: StateDecision;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ action: decision.action, reason: '' });
    const text = texts[decision.action];

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    {text.button}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {text.button} · {name}
                    </DialogTitle>
                    <DialogDescription>
                        {decision.blocker || text.detail}
                    </DialogDescription>
                </DialogHeader>
                {!decision.blocker && (
                    <form
                        className="grid gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(
                                `/execution/projects/${projectId}/state`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setOpen(false),
                                },
                            );
                        }}
                    >
                        <label className="grid gap-1 text-sm">
                            Motivo
                            <Textarea
                                required
                                minLength={5}
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                            />
                        </label>
                        <InputError
                            message={form.errors.reason || form.errors.action}
                        />
                        <Button disabled={form.processing}>
                            {text.button}
                        </Button>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
