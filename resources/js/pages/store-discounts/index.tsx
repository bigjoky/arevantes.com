import '@/../css/billing.css';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { BadgePercent, ExternalLink, Plus } from 'lucide-react';
import { useState } from 'react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Discount = {
    id: number;
    name: string;
    type: 'percentage' | 'fixed' | 'other';
    value: number;
    min_spend: number | null;
    coupon: string | null;
    status: 'active' | 'pending' | 'expired' | 'scheduled';
    starts_at: string | null;
    ends_at: string | null;
    uses: number;
    max_uses: number | null;
    groups: string[];
    collections: string[];
    panel_url: string | null;
};
type Collection = { id: number; name: string; group: string | null };

const money = (value: number) =>
    value.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });
const day = (value: string | null) =>
    value ? new Date(`${value}T00:00:00`).toLocaleDateString('es-ES') : null;
const statusLabel: Record<Discount['status'], [string, string]> = {
    active: ['En marcha', 'billing-state-paid'],
    scheduled: ['Programada', 'billing-state-issued'],
    pending: ['Sin fecha de inicio', 'billing-state-pending'],
    expired: ['Terminada', ''],
};

export default function StoreDiscounts({
    discounts,
    collections,
    today,
}: {
    discounts: Discount[];
    collections: Collection[];
    today: string;
}) {
    return (
        <>
            <Head title="Promociones de la tienda" />
            <PageShell>
                <PageHeader
                    title="Promociones de la tienda"
                    description="Descuentos que se aplican solos en el carrito de Suministros Arevantes, para particulares, empresas o ambos. Los importes son sin IVA."
                    secondaryNavigation={null}
                    actions={
                        <NewDiscount collections={collections} today={today} />
                    }
                />
                <div className="overflow-x-auto rounded-md border bg-card">
                    <table className="billing-table">
                        <thead>
                            <tr>
                                <th>Promoción</th>
                                <th>Descuento</th>
                                <th>Para</th>
                                <th>Fechas</th>
                                <th className="amount">Usos</th>
                                <th>Estado</th>
                                <th className="amount">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            {discounts.map((discount) => (
                                <DiscountRow
                                    key={discount.id}
                                    discount={discount}
                                />
                            ))}
                        </tbody>
                    </table>
                    {discounts.length === 0 && (
                        <div className="flex flex-col items-center gap-2 py-14 text-sm text-muted-foreground">
                            <BadgePercent className="size-6" />
                            Todavía no hay promociones.
                        </div>
                    )}
                </div>
            </PageShell>
        </>
    );
}

function DiscountRow({ discount }: { discount: Discount }) {
    const [label, tone] = statusLabel[discount.status];
    const ended = discount.status === 'expired';

    return (
        <tr>
            <td>
                {discount.name}
                {discount.coupon && <small>Cupón {discount.coupon}</small>}
            </td>
            <td>
                {discount.type === 'percentage'
                    ? `${discount.value.toLocaleString('es-ES')} %`
                    : discount.type === 'fixed'
                      ? money(discount.value)
                      : 'Otro tipo'}
                {discount.min_spend && (
                    <small>Compra mínima {money(discount.min_spend)}</small>
                )}
                {discount.collections.length > 0 && (
                    <small>Solo en {discount.collections.join(', ')}</small>
                )}
            </td>
            <td>{discount.groups.join(', ') || '—'}</td>
            <td>
                {day(discount.starts_at) ?? '—'}
                <small>
                    {discount.ends_at
                        ? `hasta el ${day(discount.ends_at)}`
                        : 'sin fecha de fin'}
                </small>
            </td>
            <td className="amount">
                {discount.uses}
                {discount.max_uses && <small>de {discount.max_uses}</small>}
            </td>
            <td>
                <span className={`billing-state ${tone}`}>{label}</span>
            </td>
            <td className="amount">
                <div className="flex items-center justify-end gap-2">
                    {!ended && <EndDiscount discount={discount} />}
                    {discount.panel_url && (
                        <Button variant="ghost" size="sm" asChild>
                            <Link
                                href={discount.panel_url}
                                aria-label={`Condiciones avanzadas de ${discount.name}`}
                            >
                                Avanzado
                                <ExternalLink className="size-3.5" />
                            </Link>
                        </Button>
                    )}
                </div>
            </td>
        </tr>
    );
}

function EndDiscount({ discount }: { discount: Discount }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    Terminar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Terminar la promoción</DialogTitle>
                    <DialogDescription>
                        «{discount.name}» deja de aplicarse ahora en los
                        carritos. Los pedidos que ya la usaron no cambian.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Cancelar</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                router.post(
                                    `/store/discounts/${discount.id}/end`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Terminar ahora
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function NewDiscount({
    collections,
    today,
}: {
    collections: Collection[];
    today: string;
}) {
    const [open, setOpen] = useState(false);
    // El tipo y los destinatarios los elige quien crea la promoción.
    const form = useForm<{
        name: string;
        type: '' | 'percentage' | 'fixed';
        value: string;
        min_spend: string;
        groups: string[];
        collections: number[];
        starts_at: string;
        ends_at: string;
        max_uses: string;
    }>({
        name: '',
        type: '',
        value: '',
        min_spend: '',
        groups: [],
        collections: [],
        starts_at: today,
        ends_at: '',
        max_uses: '',
    });
    const set = (changes: Partial<typeof form.data>) =>
        form.setData((data) => ({ ...data, ...changes }));
    const toggleGroup = (group: string, checked: boolean) =>
        form.setData(
            'groups',
            checked
                ? [...form.data.groups, group]
                : form.data.groups.filter((item) => item !== group),
        );
    const toggleCollection = (id: number, checked: boolean) =>
        form.setData(
            'collections',
            checked
                ? [...form.data.collections, id]
                : form.data.collections.filter((item) => item !== id),
        );
    const error = (message?: string) =>
        message && <p className="text-sm text-destructive">{message}</p>;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus className="size-4" />
                    Nueva promoción
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/store/discounts', {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                setOpen(false);
                            },
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Nueva promoción</DialogTitle>
                        <DialogDescription>
                            Se aplica sola en el carrito a quien cumpla las
                            condiciones.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="discount-name">Nombre</Label>
                        <Input
                            id="discount-name"
                            required
                            maxLength={120}
                            placeholder="Por ejemplo, 10 % en iluminación"
                            value={form.data.name}
                            onChange={(event) =>
                                set({ name: event.target.value })
                            }
                        />
                        {error(form.errors.name)}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="discount-type">Tipo</Label>
                            <select
                                id="discount-type"
                                className="h-9 rounded-md border bg-background px-3 text-sm"
                                value={form.data.type}
                                required
                                onChange={(event) =>
                                    set({
                                        type: event.target.value as
                                            | 'percentage'
                                            | 'fixed',
                                    })
                                }
                            >
                                <option value="" disabled>
                                    Elige el tipo
                                </option>
                                <option value="percentage">Porcentaje</option>
                                <option value="fixed">Importe fijo</option>
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="discount-value">
                                {form.data.type === 'percentage'
                                    ? 'Porcentaje (%)'
                                    : 'Importe sin IVA (€)'}
                            </Label>
                            <Input
                                id="discount-value"
                                type="number"
                                inputMode="decimal"
                                step="0.01"
                                min="0.01"
                                max={
                                    form.data.type === 'percentage'
                                        ? 100
                                        : undefined
                                }
                                required
                                value={form.data.value}
                                onChange={(event) =>
                                    set({ value: event.target.value })
                                }
                            />
                            {error(form.errors.value)}
                        </div>
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">
                            Para
                        </legend>
                        <div className="flex flex-wrap gap-4">
                            <GroupOption
                                value="retail"
                                label="Particulares"
                                groups={form.data.groups}
                                onToggle={toggleGroup}
                            />
                            <GroupOption
                                value="business"
                                label="Empresas"
                                groups={form.data.groups}
                                onToggle={toggleGroup}
                            />
                        </div>
                        {error(form.errors.groups)}
                    </fieldset>
                    {collections.length > 0 && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">
                                Solo en estas colecciones (opcional)
                            </legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {collections.map((collection) => (
                                    <label
                                        key={collection.id}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={form.data.collections.includes(
                                                collection.id,
                                            )}
                                            onCheckedChange={(value) =>
                                                toggleCollection(
                                                    collection.id,
                                                    value === true,
                                                )
                                            }
                                        />
                                        {collection.name}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="discount-starts">Desde</Label>
                            <Input
                                id="discount-starts"
                                type="date"
                                required
                                value={form.data.starts_at}
                                onChange={(event) =>
                                    set({ starts_at: event.target.value })
                                }
                            />
                            {error(form.errors.starts_at)}
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="discount-ends">
                                Hasta (opcional)
                            </Label>
                            <Input
                                id="discount-ends"
                                type="date"
                                min={form.data.starts_at}
                                value={form.data.ends_at}
                                onChange={(event) =>
                                    set({ ends_at: event.target.value })
                                }
                            />
                            {error(form.errors.ends_at)}
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="discount-min">
                                Compra mínima sin IVA (€, opcional)
                            </Label>
                            <Input
                                id="discount-min"
                                type="number"
                                inputMode="decimal"
                                step="0.01"
                                min="0"
                                value={form.data.min_spend}
                                onChange={(event) =>
                                    set({ min_spend: event.target.value })
                                }
                            />
                            {error(form.errors.min_spend)}
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="discount-uses">
                                Máximo de usos (opcional)
                            </Label>
                            <Input
                                id="discount-uses"
                                type="number"
                                inputMode="numeric"
                                min="1"
                                step="1"
                                value={form.data.max_uses}
                                onChange={(event) =>
                                    set({ max_uses: event.target.value })
                                }
                            />
                            {error(form.errors.max_uses)}
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Crear promoción
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function GroupOption({
    value,
    label,
    groups,
    onToggle,
}: {
    value: string;
    label: string;
    groups: string[];
    onToggle: (group: string, checked: boolean) => void;
}) {
    return (
        <label className="flex items-center gap-2 text-sm">
            <Checkbox
                checked={groups.includes(value)}
                onCheckedChange={(checked) => onToggle(value, checked === true)}
            />
            {label}
        </label>
    );
}
