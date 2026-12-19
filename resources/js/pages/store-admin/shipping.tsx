import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type RateKey = 'peninsula' | 'baleares' | 'pickup';
type Rate = { key: RateKey; value: string; server: number | null };

const labels: Record<RateKey, { title: string; hint: string }> = {
    peninsula: {
        title: 'Envío a península (€ con IVA)',
        hint: 'Código postal de la península.',
    },
    baleares: {
        title: 'Envío a Baleares (€ con IVA)',
        hint: 'Códigos postales que empiezan por 07.',
    },
    pickup: {
        title: 'Recogida en almacén (€ con IVA)',
        hint: '0 si la recogida es gratis.',
    },
};

const euros = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });

export default function StoreShippingSettings({
    rates,
    pickups,
}: {
    rates: Rate[];
    pickups: string[];
}) {
    const form = useForm<Record<RateKey, string>>({
        peninsula: rates.find((rate) => rate.key === 'peninsula')?.value ?? '',
        baleares: rates.find((rate) => rate.key === 'baleares')?.value ?? '',
        pickup: rates.find((rate) => rate.key === 'pickup')?.value ?? '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/store/opening/shipping', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Envíos y recogida" />
            <PageShell mode="focused">
                <PageHeader
                    title="Envíos y recogida"
                    description="Tarifas que paga el comprador, con IVA incluido. Una tarifa vacía no se ofrece en la tienda. Canarias, Ceuta y Melilla no se sirven."
                    secondaryNavigation={null}
                />
                <form onSubmit={submit} className="grid max-w-xl gap-5">
                    {rates.map((rate) => (
                        <div key={rate.key} className="grid gap-1.5">
                            <Label htmlFor={`rate-${rate.key}`}>
                                {labels[rate.key].title}
                            </Label>
                            <Input
                                id={`rate-${rate.key}`}
                                inputMode="decimal"
                                type="number"
                                min="0"
                                step="0.01"
                                value={form.data[rate.key]}
                                placeholder={
                                    rate.server !== null
                                        ? String(rate.server)
                                        : undefined
                                }
                                onChange={(event) =>
                                    form.setData(rate.key, event.target.value)
                                }
                            />
                            <p className="m-0 text-xs text-muted-foreground">
                                {labels[rate.key].hint}
                                {rate.server !== null &&
                                    ` Vacío: se usa la del servidor (${euros(rate.server)}).`}
                            </p>
                            <InputError message={form.errors[rate.key]} />
                        </div>
                    ))}
                    <p className="m-0 text-sm text-muted-foreground">
                        {pickups.length > 0
                            ? `Puntos de recogida: ${pickups.join(', ')}.`
                            : 'No hay ningún almacén que venda en la web: la recogida no se ofrecerá aunque tenga precio.'}
                    </p>
                    <div className="flex gap-3">
                        <Button type="submit" disabled={form.processing}>
                            Guardar tarifas
                        </Button>
                        <Button asChild type="button" variant="outline">
                            <Link href="/store/opening">
                                Volver a la apertura
                            </Link>
                        </Button>
                    </div>
                </form>
            </PageShell>
        </>
    );
}
