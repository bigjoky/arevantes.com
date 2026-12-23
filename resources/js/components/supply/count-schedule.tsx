import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type CountWarehouse = {
    id: number;
    code: string;
    name: string;
    kind: 'warehouse' | 'van';
    responsible: { id: number; name: string } | null;
};
type Plan = {
    every_days: number;
    assigned_user_id: number | null;
    max_products: number;
    days_to_complete: number;
    is_active: boolean;
    status: {
        last_counted_on: string | null;
        next_on: string | null;
        products_due: number;
    } | null;
};
type Product = {
    id: number;
    sku: string | null;
    name: string;
    count_every_days: number | null;
};
export type Schedule = {
    automatic: boolean;
    plans: Record<string, Plan>;
    people: { id: number; name: string }[];
    products: Product[];
};

const field = 'h-9 rounded-md border bg-transparent px-3';
const day = (value: string | null) =>
    value ? new Date(`${value}T12:00:00`).toLocaleDateString('es-ES') : 'nunca';

export default function CountSchedule({
    schedule,
    warehouses,
}: {
    schedule: Schedule;
    warehouses: CountWarehouse[];
}) {
    const [preparing, setPreparing] = useState(false);

    return (
        <div className="grid gap-8">
            <section className="flex flex-wrap items-center justify-between gap-3 text-sm">
                <p className="max-w-2xl">
                    {schedule.automatic
                        ? 'Cada mañana se prepara una lista corta por almacén con lo que toca contar.'
                        : 'La preparación diaria automática está desactivada en el servidor. Prepara las listas con este botón.'}
                </p>
                <Button
                    variant="outline"
                    disabled={preparing}
                    onClick={() =>
                        router.post(
                            '/inventory/counts/prepare',
                            {},
                            {
                                preserveScroll: true,
                                onStart: () => setPreparing(true),
                                onFinish: () => setPreparing(false),
                            },
                        )
                    }
                >
                    Preparar lo que toca hoy
                </Button>
            </section>
            <section>
                <h2 className="font-medium">Por almacén</h2>
                <div className="divide-y border-y">
                    {warehouses.map((warehouse) => (
                        <PlanRow
                            key={warehouse.id}
                            warehouse={warehouse}
                            plan={schedule.plans[warehouse.id]}
                            people={schedule.people}
                        />
                    ))}
                </div>
            </section>
            <Products products={schedule.products} />
        </div>
    );
}

function PlanRow({
    warehouse,
    plan,
    people,
}: {
    warehouse: CountWarehouse;
    plan?: Plan;
    people: Schedule['people'];
}) {
    // Sin plan guardado solo se proponen valores: no cuentan hasta guardar.
    const form = useForm({
        every_days: plan?.every_days ?? (warehouse.kind === 'van' ? 30 : 90),
        assigned_user_id: plan?.assigned_user_id ?? ('' as number | ''),
        max_products: plan?.max_products ?? 25,
        days_to_complete: plan?.days_to_complete ?? 5,
        is_active: plan?.is_active ?? true,
    });
    const number = (
        key: 'every_days' | 'max_products' | 'days_to_complete',
        label: string,
        max: number,
    ) => (
        <label className="grid gap-1">
            {label}
            <Input
                type="number"
                required
                min={1}
                max={max}
                value={form.data[key]}
                onChange={(event) =>
                    form.setData(key, Number(event.target.value))
                }
            />
            <InputError message={form.errors[key]} />
        </label>
    );

    return (
        <form
            className="grid gap-3 py-4 text-sm"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(`/inventory/counts/plans/${warehouse.id}`, {
                    preserveScroll: true,
                });
            }}
        >
            <div>
                <h3 className="font-medium">{warehouse.name}</h3>
                <p className="text-muted-foreground">
                    {plan?.status
                        ? `Última cuenta: ${day(plan.status.last_counted_on)}. ${plan.status.next_on ? `Próxima: ${day(plan.status.next_on)}. ` : ''}Productos que tocan: ${plan.status.products_due}.`
                        : plan
                          ? 'Periodicidad desactivada.'
                          : 'Sin periodicidad. Revisa los valores propuestos y guarda para activarla.'}
                </p>
            </div>
            <div className="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {number('every_days', 'Contar cada (días)', 730)}
                <label className="grid min-w-0 gap-1">
                    Quién cuenta
                    <select
                        className={`${field} w-full min-w-0`}
                        value={form.data.assigned_user_id}
                        onChange={(event) =>
                            form.setData(
                                'assigned_user_id',
                                event.target.value
                                    ? Number(event.target.value)
                                    : '',
                            )
                        }
                    >
                        <option value="">
                            {warehouse.responsible
                                ? `Responsable: ${warehouse.responsible.name}`
                                : 'Sin asignar (avisa a la oficina)'}
                        </option>
                        {people.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.assigned_user_id} />
                </label>
                {number('max_products', 'Productos por lista', 200)}
                {number('days_to_complete', 'Días para hacerlo', 60)}
            </div>
            <div className="flex flex-wrap items-center gap-4">
                <label className="flex items-center gap-2">
                    <input
                        type="checkbox"
                        checked={form.data.is_active}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />
                    Activa
                </label>
                <Button size="sm" disabled={form.processing}>
                    Guardar
                </Button>
            </div>
        </form>
    );
}

function Products({ products }: { products: Product[] }) {
    const form = useForm({
        product_id: '',
        count_every_days: '' as number | '',
    });
    const own = products.filter((product) => product.count_every_days !== null);

    return (
        <section className="grid gap-3 text-sm">
            <div>
                <h2 className="font-medium">Productos con frecuencia propia</h2>
                <p className="text-muted-foreground">
                    Para material caro o delicado. Se aplica si es más corta que
                    la del almacén.
                </p>
            </div>
            {own.length > 0 && (
                <ul className="divide-y border-y">
                    {own.map((product) => (
                        <li
                            key={product.id}
                            className="flex items-center justify-between gap-3 py-2"
                        >
                            <Link href={`/catalog/${product.id}`}>
                                {product.name}{' '}
                                <span className="text-muted-foreground">
                                    {product.sku}
                                </span>
                            </Link>
                            <span className="flex items-center gap-3">
                                Cada {product.count_every_days} días
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={`Quitar la frecuencia propia de ${product.name}`}
                                    onClick={() =>
                                        router.patch(
                                            '/inventory/counts/products',
                                            {
                                                product_id: product.id,
                                                count_every_days: null,
                                            },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Quitar
                                </Button>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.patch('/inventory/counts/products', {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
                }}
            >
                <label className="grid gap-1">
                    Producto
                    <select
                        required
                        className={`${field} max-w-80`}
                        value={form.data.product_id}
                        onChange={(event) =>
                            form.setData('product_id', event.target.value)
                        }
                    >
                        <option value="">Elige un producto</option>
                        {products.map((product) => (
                            <option key={product.id} value={product.id}>
                                {product.name}
                                {product.sku ? ` · ${product.sku}` : ''}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="grid gap-1">
                    Contar cada (días)
                    <Input
                        type="number"
                        required
                        min={1}
                        max={730}
                        className="w-36"
                        value={form.data.count_every_days}
                        onChange={(event) =>
                            form.setData(
                                'count_every_days',
                                event.target.value
                                    ? Number(event.target.value)
                                    : '',
                            )
                        }
                    />
                </label>
                <Button variant="outline" disabled={form.processing}>
                    Añadir
                </Button>
                <InputError
                    message={
                        form.errors.product_id ?? form.errors.count_every_days
                    }
                />
            </form>
        </section>
    );
}
