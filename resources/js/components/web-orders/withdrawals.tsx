import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type Withdrawal = {
    id: number;
    reference: string;
    name: string;
    email: string;
    full: boolean;
    items: string | null;
    submitted_at: string;
    acknowledged: boolean;
    resolved_at: string | null;
    resolved_by: string | null;
    resolution: string | null;
    /** Pedido con esa referencia, comprado con otro correo. */
    order_id?: number | null;
};

const date = (value: string) =>
    new Date(value).toLocaleString('es-ES', {
        dateStyle: 'short',
        timeStyle: 'medium',
    });

export function WithdrawalItem({ withdrawal }: { withdrawal: Withdrawal }) {
    const form = useForm({ resolution: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/store/withdrawals/${withdrawal.id}/resolve`, {
            preserveScroll: true,
        });
    };

    return (
        <article className="grid gap-2 px-4 py-3 text-sm">
            <p className="flex flex-wrap items-center gap-2 font-medium">
                {withdrawal.full ? 'Todo el pedido' : 'Parte del pedido'}
                <span className="font-normal text-muted-foreground">
                    {date(withdrawal.submitted_at)}
                </span>
                <Badge
                    variant={withdrawal.resolved_at ? 'secondary' : 'outline'}
                >
                    {withdrawal.resolved_at ? 'Resuelto' : 'Pendiente'}
                </Badge>
            </p>
            {withdrawal.items && (
                <p className="whitespace-pre-line">{withdrawal.items}</p>
            )}
            <p className="text-muted-foreground">
                {withdrawal.name} · {withdrawal.email}
            </p>
            {!withdrawal.acknowledged && (
                <p className="text-amber-700 dark:text-amber-300">
                    Acuse sin enviar por correo: escribe al cliente para
                    confirmarle que lo has recibido.
                </p>
            )}
            {withdrawal.order_id && (
                <p>
                    <Link
                        href={`/store/web-orders/${withdrawal.order_id}`}
                        className="underline underline-offset-2"
                    >
                        Pedido {withdrawal.reference}
                    </Link>{' '}
                    existe, pero se compró con otro correo.
                </p>
            )}
            {withdrawal.resolved_at ? (
                <p className="text-muted-foreground">
                    {withdrawal.resolution} · {withdrawal.resolved_by} ·{' '}
                    {date(withdrawal.resolved_at)}
                </p>
            ) : (
                <form
                    onSubmit={submit}
                    className="flex flex-wrap items-start gap-2"
                >
                    <div className="grid min-w-56 flex-1 gap-1">
                        <Input
                            value={form.data.resolution}
                            onChange={(event) =>
                                form.setData('resolution', event.target.value)
                            }
                            maxLength={500}
                            required
                            aria-label="Cómo se ha resuelto"
                            placeholder="Cómo se ha resuelto"
                        />
                        {form.errors.resolution && (
                            <p className="text-destructive">
                                {form.errors.resolution}
                            </p>
                        )}
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing}
                    >
                        Marcar como resuelto
                    </Button>
                </form>
            )}
        </article>
    );
}
