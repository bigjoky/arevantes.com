import '../../../css/supply-mobile.css';
import { Head, Link, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useId, useState } from 'react';
import Dialog from '@/components/projects/protected-dialog';
import Form from '@/components/projects/protected-form';
import ReleaseReservation from '@/components/supply/release-reservation';
import { SupplyDialogContent as DialogContent } from '@/components/supply/workspace';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import { supplyEntityUrl } from '@/lib/supply/navigation';

type Warehouse = {
    is_usable: boolean;
    id: number;
    code: string;
    name: string;
    address: string | null;
    postal_code: string | null;
    city: string | null;
    is_default: boolean;
    is_active: boolean;
    kind: 'warehouse' | 'van';
    responsible_user_id: number | null;
    operational_vehicle_id: number | null;
    responsible: { id: number; name: string } | null;
    vehicle: Vehicle | null;
};
type Vehicle = { id: number; name: string; registration: string };
type VanOptions = {
    people: { id: number; name: string }[];
    vehicles: Vehicle[];
};
type Product = {
    id: number;
    sku: string | null;
    name: string;
    cost_price: string;
    track_serials: boolean;
};
type StockPosition = {
    warehouse: { id: number; code: string; name: string };
    product: {
        id: number;
        sku: string | null;
        name: string;
        track_serials: boolean;
    };
    on_hand: number;
    reserved: number;
    available: number;
    in_transit: number;
    projected: number;
    inbound_order_count: number;
    next_delivery_date: string | null;
};
type Movement = {
    id: number;
    number: string;
    type: string;
    reference: string | null;
    posted_at: string;
    lines: {
        id: number;
        quantity: string;
        product: { name: string; sku: string | null };
        warehouse: { code: string; name: string };
    }[];
};
type Serial = {
    id: number;
    serial_number: string;
    warehouse_id: number;
    product: { name: string; sku: string | null };
};
type Reservation = {
    id: number;
    quantity: string;
    consumed_quantity: string;
    reserved_until: string | null;
    status: string;
    installation: {
        project_reference: string | null;
        site_name: string | null;
    } | null;
    warehouse: { code: string; name: string };
    product: { sku: string | null; name: string };
    work_order: { id: number; number: string } | null;
    sales_document: { id: number; number: string } | null;
};
type Installation = {
    id: number;
    project_reference: string | null;
    site_name: string | null;
};
type Line = {
    product_id: string;
    quantity: string;
    unit_cost: string;
    serials: string;
};
type Tab = 'stock' | 'reservations' | 'movements' | 'warehouses';

export default function InventoryIndex({
    people,
    vehicles,
    warehouses,
    products,
    positions,
    movements,
    serials,
    reservations,
    installations,
    planningRequestId,
    initialSection,
}: {
    initialSection: Tab;
    people: VanOptions['people'];
    vehicles: Vehicle[];
    warehouses: Warehouse[];
    products: Product[];
    positions: StockPosition[];
    movements: Movement[];
    serials: Serial[];
    reservations: Reservation[];
    installations: Installation[];
    planningRequestId: number | null;
}) {
    const { locale } = useLocale();
    const { url: context } = usePage();
    const tab = initialSection;
    const title = {
        stock: 'Stock',
        reservations: 'Reservations',
        movements: 'Movements',
        warehouses: 'Warehouses',
    }[tab];

    return (
        <>
            <Head title={translate(title, locale)} />
            <div className="supply-legacy-mobile flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">
                            {translate(title, locale)}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Warehouse stock, serial numbers and immutable
                            movements.
                        </p>
                    </div>
                    {tab === 'movements' ? (
                        <MovementDialog
                            warehouses={warehouses.filter((w) => w.is_active)}
                            products={products}
                        />
                    ) : tab === 'reservations' ? (
                        <ReservationDialog
                            warehouses={warehouses.filter((w) => w.is_active)}
                            products={products}
                            installations={installations}
                        />
                    ) : tab === 'warehouses' ? (
                        <WarehouseDialog people={people} vehicles={vehicles} />
                    ) : null}
                </header>
                {planningRequestId && (
                    <div className="flex items-center justify-between gap-3 border border-primary/30 bg-primary/5 p-3 text-sm">
                        <span>
                            {translate(
                                'Reservations generated by planning request',
                                locale,
                            )}{' '}
                            #{planningRequestId}
                        </span>
                        <Button variant="ghost" size="sm" asChild>
                            <Link href="/inventory/reservations">
                                {translate('Clear planning filter', locale)}
                            </Link>
                        </Button>
                    </div>
                )}
                {tab === 'stock' && (
                    <>
                        <section className="overflow-x-auto">
                            <div className="mb-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground">
                                <span>
                                    <strong className="text-foreground">
                                        On hand
                                    </strong>{' '}
                                    physically counted
                                </span>
                                <span>
                                    <strong className="text-foreground">
                                        Reserved
                                    </strong>{' '}
                                    committed to jobs or sales
                                </span>
                                <span>
                                    <strong className="text-foreground">
                                        Available
                                    </strong>{' '}
                                    on hand minus reservations
                                </span>
                                <span>
                                    <strong className="text-foreground">
                                        In transit
                                    </strong>{' '}
                                    confirmed purchase orders pending receipt
                                </span>
                            </div>
                            <table className="w-full min-w-[68rem] text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="py-2">Product</th>
                                        <th>SKU</th>
                                        <th>Warehouse</th>
                                        <th className="text-right">On hand</th>
                                        <th className="text-right">Reserved</th>
                                        <th className="text-right">
                                            Available
                                        </th>
                                        <th className="text-right">
                                            In transit
                                        </th>
                                        <th className="text-right">
                                            Projected
                                        </th>
                                        <th>Next receipt</th>
                                        <th>Tracking</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {positions.map((position) => (
                                        <tr
                                            key={`${position.warehouse.id}-${position.product.id}`}
                                            className="border-b"
                                        >
                                            <td
                                                data-label={translate(
                                                    'Product',
                                                    locale,
                                                )}
                                                className="py-3 font-medium"
                                            >
                                                {position.product.name}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'SKU',
                                                    locale,
                                                )}
                                                className="font-mono text-xs"
                                            >
                                                {position.product.sku || '—'}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'Warehouse',
                                                    locale,
                                                )}
                                            >
                                                {position.warehouse.name}{' '}
                                                <span className="text-xs text-muted-foreground">
                                                    ({position.warehouse.code})
                                                </span>
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'On hand',
                                                    locale,
                                                )}
                                                className="text-right font-medium"
                                            >
                                                {number(position.on_hand)}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'Reserved',
                                                    locale,
                                                )}
                                                className="text-right"
                                            >
                                                {number(position.reserved)}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'Available',
                                                    locale,
                                                )}
                                                className={`text-right text-base font-semibold ${position.available < 0 ? 'text-destructive' : ''}`}
                                            >
                                                {number(position.available)}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'In transit',
                                                    locale,
                                                )}
                                                className="text-right"
                                            >
                                                {number(position.in_transit)}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'Projected',
                                                    locale,
                                                )}
                                                className="text-right font-medium"
                                            >
                                                {number(position.projected)}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'Next receipt',
                                                    locale,
                                                )}
                                                className="text-xs"
                                            >
                                                {position.inbound_order_count >
                                                0 ? (
                                                    <>
                                                        {position.next_delivery_date
                                                            ? calendarDate(
                                                                  position.next_delivery_date,
                                                              )
                                                            : 'Date pending'}
                                                        <div className="text-muted-foreground">
                                                            {
                                                                position.inbound_order_count
                                                            }{' '}
                                                            order
                                                            {position.inbound_order_count ===
                                                            1
                                                                ? ''
                                                                : 's'}
                                                        </div>
                                                    </>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td
                                                data-label={translate(
                                                    'Tracking',
                                                    locale,
                                                )}
                                            >
                                                {position.product
                                                    .track_serials ? (
                                                    <Badge variant="outline">
                                                        Serials
                                                    </Badge>
                                                ) : (
                                                    'Quantity'
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {positions.length === 0 && (
                                <Empty text="No stock yet. Post a receipt or adjustment to begin." />
                            )}
                        </section>
                        <section>
                            <h2 className="mb-3 font-semibold">
                                Available serial numbers
                            </h2>
                            <div className="overflow-x-auto border-y">
                                <table className="w-full min-w-[36rem] text-sm">
                                    <thead>
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="py-2">
                                                Serial number
                                            </th>
                                            <th>Product</th>
                                            <th>Warehouse</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {serials.map((serial) => (
                                            <tr
                                                key={serial.id}
                                                className="border-b last:border-0"
                                            >
                                                <td
                                                    data-label={translate(
                                                        'Serial number',
                                                        locale,
                                                    )}
                                                    className="py-3 font-mono"
                                                >
                                                    {serial.serial_number}
                                                </td>
                                                <td
                                                    data-label={translate(
                                                        'Product',
                                                        locale,
                                                    )}
                                                >
                                                    {serial.product.name}
                                                </td>
                                                <td
                                                    data-label={translate(
                                                        'Warehouse',
                                                        locale,
                                                    )}
                                                >
                                                    {warehouses.find(
                                                        (w) =>
                                                            w.id ===
                                                            serial.warehouse_id,
                                                    )?.name || '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                {serials.length === 0 && (
                                    <Empty text="No serialized units available." />
                                )}
                            </div>
                        </section>
                    </>
                )}
                {tab === 'movements' && (
                    <section className="overflow-x-auto">
                        <table className="w-full min-w-[52rem] text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="py-2">Movement</th>
                                    <th>Type</th>
                                    <th>Date</th>
                                    <th>Reference</th>
                                    <th>Lines</th>
                                </tr>
                            </thead>
                            <tbody>
                                {movements.map((movement) => (
                                    <tr
                                        key={movement.id}
                                        className="border-b align-top"
                                    >
                                        <td
                                            data-label={translate(
                                                'Movement',
                                                locale,
                                            )}
                                            className="py-3 font-medium"
                                        >
                                            {movement.number}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Type',
                                                locale,
                                            )}
                                        >
                                            <Badge variant="outline">
                                                {movement.type}
                                            </Badge>
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Date',
                                                locale,
                                            )}
                                        >
                                            {date(movement.posted_at)}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Reference',
                                                locale,
                                            )}
                                        >
                                            {movement.reference || '—'}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Lines',
                                                locale,
                                            )}
                                        >
                                            {movement.lines.map((line) => (
                                                <div key={line.id}>
                                                    {line.product.name} ·{' '}
                                                    {Number(line.quantity) > 0
                                                        ? '+'
                                                        : ''}
                                                    {Number(line.quantity)} ·{' '}
                                                    {line.warehouse.code}
                                                </div>
                                            ))}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {movements.length === 0 && (
                            <Empty text="No stock movements yet." />
                        )}
                    </section>
                )}
                {tab === 'reservations' && (
                    <section className="overflow-x-auto">
                        <table className="w-full min-w-[48rem] text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="py-2">Installation</th>
                                    <th>Product</th>
                                    <th>Warehouse</th>
                                    <th>Reserved</th>
                                    <th>Pending</th>
                                    <th>Source</th>
                                    <th>Reserved until</th>
                                    <th className="w-20" />
                                </tr>
                            </thead>
                            <tbody>
                                {reservations.map((reservation) => (
                                    <tr
                                        key={reservation.id}
                                        className="border-b"
                                    >
                                        <td
                                            data-label={translate(
                                                'Installation',
                                                locale,
                                            )}
                                            className="py-3 font-medium"
                                        >
                                            {reservation.installation
                                                ?.project_reference ||
                                                reservation.installation
                                                    ?.site_name ||
                                                '—'}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Product',
                                                locale,
                                            )}
                                        >
                                            {reservation.product.name}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Warehouse',
                                                locale,
                                            )}
                                        >
                                            {reservation.warehouse.name}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Reserved',
                                                locale,
                                            )}
                                        >
                                            {Number(reservation.quantity)}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Pending',
                                                locale,
                                            )}
                                        >
                                            {Number(reservation.quantity) -
                                                Number(
                                                    reservation.consumed_quantity,
                                                )}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Source',
                                                locale,
                                            )}
                                        >
                                            <Badge
                                                variant="outline"
                                                className="mr-2"
                                            >
                                                {translate(
                                                    reservation.status ===
                                                        'active'
                                                        ? 'Active'
                                                        : reservation.status ===
                                                            'consumed'
                                                          ? 'Consumed'
                                                          : 'Released',
                                                    locale,
                                                )}
                                            </Badge>
                                            {reservation.sales_document ? (
                                                <Link
                                                    href={`/sales/${reservation.sales_document.id}`}
                                                    className="underline underline-offset-2"
                                                >
                                                    {
                                                        reservation
                                                            .sales_document
                                                            .number
                                                    }
                                                </Link>
                                            ) : reservation.work_order ? (
                                                <Link
                                                    href={supplyEntityUrl(
                                                        `/work-orders/${reservation.work_order.id}`,
                                                        context,
                                                    )}
                                                    className="underline underline-offset-2"
                                                >
                                                    {
                                                        reservation.work_order
                                                            .number
                                                    }
                                                </Link>
                                            ) : (
                                                'Manual reservation'
                                            )}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Reserved until',
                                                locale,
                                            )}
                                        >
                                            {reservation.reserved_until
                                                ? date(
                                                      reservation.reserved_until,
                                                  )
                                                : 'No expiry'}
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Actions',
                                                locale,
                                            )}
                                        >
                                            {reservation.status ===
                                                'active' && (
                                                <ReleaseReservation
                                                    id={reservation.id}
                                                />
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {reservations.length === 0 && (
                            <Empty text="No active stock reservations." />
                        )}
                    </section>
                )}
                {tab === 'warehouses' && (
                    <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {warehouses.map((warehouse) => (
                            <div key={warehouse.id} className="border-t pt-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <h2 className="font-semibold">
                                                {warehouse.name}
                                            </h2>
                                            {warehouse.is_default && (
                                                <Badge>Default</Badge>
                                            )}
                                            {warehouse.kind === 'van' && (
                                                <Badge variant="outline">
                                                    Furgoneta
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {warehouse.code} ·{' '}
                                            {[
                                                warehouse.address,
                                                warehouse.postal_code,
                                                warehouse.city,
                                            ]
                                                .filter(Boolean)
                                                .join(', ') || 'No address'}
                                        </p>
                                        {warehouse.kind === 'van' && (
                                            <p className="text-sm text-muted-foreground">
                                                {warehouse.responsible?.name ??
                                                    'Sin responsable'}
                                                {warehouse.vehicle &&
                                                    ` · ${warehouse.vehicle.name} (${warehouse.vehicle.registration})`}
                                            </p>
                                        )}
                                        <Link
                                            className="text-sm underline underline-offset-2"
                                            href={`/inventory?view=stock&warehouse=${warehouse.id}`}
                                        >
                                            Ver existencias
                                        </Link>
                                    </div>
                                    <WarehouseDialog
                                        warehouse={warehouse}
                                        people={people}
                                        vehicles={vehicles}
                                    />
                                </div>
                            </div>
                        ))}
                    </section>
                )}
            </div>
        </>
    );
}
function ReservationDialog({
    warehouses,
    products,
    installations,
}: {
    warehouses: Warehouse[];
    products: Product[];
    installations: Installation[];
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus /> New reservation
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reserve stock for installation</DialogTitle>
                </DialogHeader>
                <Form
                    action="/inventory/reservations"
                    method="post"
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    <SelectField
                        label="Installation"
                        name="installation_id"
                        options={installations.map((item) => [
                            String(item.id),
                            item.project_reference ||
                                item.site_name ||
                                `#${item.id}`,
                        ])}
                    />
                    <SelectField
                        label="Warehouse"
                        name="warehouse_id"
                        options={warehouses.map((item) => [
                            String(item.id),
                            item.name,
                        ])}
                    />
                    <SelectField
                        label="Product"
                        name="product_id"
                        options={products.map((item) => [
                            String(item.id),
                            item.name,
                        ])}
                    />
                    <Field
                        label="Quantity"
                        name="quantity"
                        type="number"
                        value="1"
                    />
                    <Field
                        label="Reserved until"
                        name="reserved_until"
                        type="datetime-local"
                    />
                    <Button>Reserve stock</Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}
function MovementDialog({
    warehouses,
    products,
}: {
    warehouses: Warehouse[];
    products: Product[];
}) {
    const { locale } = useLocale();
    const [open, setOpen] = useState(false);
    const [type, setType] = useState('receipt');
    const [lines, setLines] = useState<Line[]>([blankLine()]);
    // Evita anotar dos veces el mismo movimiento si se reenvía el formulario.
    const [operationKey, setOperationKey] = useState(() => crypto.randomUUID());
    const change = (i: number, data: Partial<Line>) =>
        setLines(
            lines.map((line, p) => (p === i ? { ...line, ...data } : line)),
        );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus /> New movement
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>Post stock movement</DialogTitle>
                </DialogHeader>
                <Form
                    onResetFields={() => {
                        setType('receipt');
                        setLines([blankLine()]);
                    }}
                    action="/inventory/movements"
                    method="post"
                    onSuccess={() => {
                        setOperationKey(crypto.randomUUID());
                        setOpen(false);
                        setLines([blankLine()]);
                    }}
                    className="grid gap-5"
                >
                    <input
                        type="hidden"
                        name="operation_key"
                        value={operationKey}
                    />
                    <input type="hidden" name="type" value={type} />
                    <div className="grid gap-4 sm:grid-cols-3">
                        <SelectField
                            label="Type"
                            value={type}
                            onChange={setType}
                            options={[
                                ['receipt', 'Receipt'],
                                ['issue', 'Issue'],
                                ['transfer', 'Transfer'],
                                ['adjustment', 'Adjustment'],
                            ]}
                        />
                        {type === 'transfer' ? (
                            <>
                                <SelectField
                                    label="From"
                                    name="source_warehouse_id"
                                    options={warehouses.map((w) => [
                                        String(w.id),
                                        w.name,
                                    ])}
                                />
                                <SelectField
                                    label="To"
                                    name="destination_warehouse_id"
                                    options={warehouses.map((w) => [
                                        String(w.id),
                                        w.name,
                                    ])}
                                />
                            </>
                        ) : (
                            <SelectField
                                label="Warehouse"
                                name="warehouse_id"
                                options={warehouses.map((w) => [
                                    String(w.id),
                                    w.name,
                                ])}
                            />
                        )}
                        <Field label="Reference" name="reference" />
                    </div>
                    <div className="overflow-x-auto border-y">
                        <table className="w-full min-w-[46rem] text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="py-2">Product</th>
                                    <th className="w-28">Quantity</th>
                                    <th className="w-32">Unit cost</th>
                                    <th>Serials</th>
                                    <th className="w-12" />
                                </tr>
                            </thead>
                            <tbody>
                                {lines.map((line, i) => (
                                    <tr
                                        key={i}
                                        className="border-b last:border-0"
                                    >
                                        <td
                                            data-label={translate(
                                                'Product',
                                                locale,
                                            )}
                                            className="py-2 pr-2"
                                        >
                                            <Select
                                                name={`lines[${i}][product_id]`}
                                                value={line.product_id}
                                                onValueChange={(value) => {
                                                    const p = products.find(
                                                        (x) =>
                                                            x.id ===
                                                            Number(value),
                                                    );
                                                    change(i, {
                                                        product_id: value,
                                                        unit_cost:
                                                            p?.cost_price ||
                                                            '0',
                                                    });
                                                }}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder="Select product" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {products.map((p) => (
                                                        <SelectItem
                                                            key={p.id}
                                                            value={String(p.id)}
                                                        >
                                                            {p.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Quantity',
                                                locale,
                                            )}
                                            className="p-2"
                                        >
                                            <Input
                                                name={`lines[${i}][quantity]`}
                                                type="number"
                                                step="0.001"
                                                value={line.quantity}
                                                onChange={(e) =>
                                                    change(i, {
                                                        quantity:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Unit cost',
                                                locale,
                                            )}
                                            className="p-2"
                                        >
                                            <Input
                                                name={`lines[${i}][unit_cost]`}
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={line.unit_cost}
                                                onChange={(e) =>
                                                    change(i, {
                                                        unit_cost:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Serials',
                                                locale,
                                            )}
                                            className="p-2"
                                        >
                                            <Input
                                                name={`lines[${i}][serials]`}
                                                value={line.serials}
                                                onChange={(e) =>
                                                    change(i, {
                                                        serials: e.target.value,
                                                    })
                                                }
                                                placeholder="Comma-separated when required"
                                            />
                                        </td>
                                        <td
                                            data-label={translate(
                                                'Actions',
                                                locale,
                                            )}
                                            className="p-2"
                                        >
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                disabled={lines.length === 1}
                                                onClick={() =>
                                                    setLines(
                                                        lines.filter(
                                                            (_, p) => p !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setLines([...lines, blankLine()])}
                    >
                        <Plus /> Add line
                    </Button>
                    <Button>Post movement</Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}
function WarehouseDialog({
    warehouse,
    people,
    vehicles,
}: VanOptions & { warehouse?: Warehouse }) {
    const [open, setOpen] = useState(false);
    const [kind, setKind] = useState<string>(warehouse?.kind ?? 'warehouse');

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant={warehouse ? 'ghost' : 'default'}
                    size={warehouse ? 'sm' : 'default'}
                >
                    {warehouse ? (
                        'Edit'
                    ) : (
                        <>
                            <Plus /> New warehouse
                        </>
                    )}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {warehouse ? 'Edit warehouse' : 'New warehouse'}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    action={
                        warehouse
                            ? `/inventory/warehouses/${warehouse.id}`
                            : '/inventory/warehouses'
                    }
                    method={warehouse ? 'patch' : 'post'}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Code"
                            name="code"
                            value={warehouse?.code}
                        />
                        <Field
                            label="Name"
                            name="name"
                            value={warehouse?.name}
                        />
                        <Field
                            label="Address"
                            name="address"
                            value={warehouse?.address}
                            className="sm:col-span-2"
                        />
                        <Field
                            label="Postal code"
                            name="postal_code"
                            value={warehouse?.postal_code}
                        />
                        <Field
                            label="City"
                            name="city"
                            value={warehouse?.city}
                        />
                    </div>
                    <div className="grid gap-4 text-sm sm:grid-cols-2">
                        <label className="grid gap-2">
                            Tipo
                            <select
                                name="kind"
                                className="h-9 rounded-md border bg-transparent px-3"
                                value={kind}
                                onChange={(event) =>
                                    setKind(event.target.value)
                                }
                            >
                                <option value="warehouse">Almacén</option>
                                <option value="van">Furgoneta</option>
                            </select>
                        </label>
                        {kind === 'van' && (
                            <>
                                <label className="grid gap-2">
                                    Responsable
                                    <select
                                        name="responsible_user_id"
                                        className="h-9 rounded-md border bg-transparent px-3"
                                        defaultValue={
                                            warehouse?.responsible_user_id ?? ''
                                        }
                                    >
                                        <option value="">
                                            Sin responsable
                                        </option>
                                        {people.map((person) => (
                                            <option
                                                key={person.id}
                                                value={person.id}
                                            >
                                                {person.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="grid gap-2">
                                    Vehículo
                                    <select
                                        name="operational_vehicle_id"
                                        className="h-9 rounded-md border bg-transparent px-3"
                                        defaultValue={
                                            warehouse?.operational_vehicle_id ??
                                            ''
                                        }
                                    >
                                        <option value="">Sin vehículo</option>
                                        {vehicles.map((vehicle) => (
                                            <option
                                                key={vehicle.id}
                                                value={vehicle.id}
                                            >
                                                {vehicle.name} ·{' '}
                                                {vehicle.registration}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <p className="text-muted-foreground sm:col-span-2">
                                    El responsable puede mover material entre su
                                    furgoneta y los almacenes desde la app.
                                </p>
                            </>
                        )}
                    </div>
                    <Bool
                        name="is_usable"
                        label="Stock utilizable"
                        checked={warehouse?.is_usable ?? true}
                    />
                    <Bool
                        name="is_default"
                        label="Default warehouse"
                        checked={warehouse?.is_default ?? false}
                    />
                    <Bool
                        name="is_active"
                        label="Active"
                        checked={warehouse?.is_active ?? true}
                    />
                    <Button>
                        {warehouse ? 'Save changes' : 'Create warehouse'}
                    </Button>
                </Form>
            </DialogContent>
        </Dialog>
    );
}
function SelectField({
    label,
    name,
    value,
    onChange,
    options,
}: {
    label: string;
    name?: string;
    value?: string;
    onChange?: (v: string) => void;
    options: string[][];
}) {
    const id = useId();

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select
                name={name}
                value={value}
                onValueChange={onChange}
                defaultValue={value === undefined ? options[0]?.[0] : undefined}
            >
                <SelectTrigger id={id}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {options.map(([id, text]) => (
                        <SelectItem key={id} value={id}>
                            {text}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
function Field({
    label,
    name,
    value,
    type = 'text',
    className = '',
}: {
    label: string;
    name: string;
    value?: string | null;
    type?: string;
    className?: string;
}) {
    const id = useId();

    return (
        <div className={`grid gap-2 ${className}`}>
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} name={name} type={type} defaultValue={value ?? ''} />
        </div>
    );
}
function Bool({
    name,
    label,
    checked,
}: {
    name: string;
    label: string;
    checked: boolean;
}) {
    return (
        <label className="flex items-center gap-2 text-sm">
            <input type="hidden" name={name} value="0" />
            <Checkbox name={name} value="1" defaultChecked={checked} />
            {label}
        </label>
    );
}
function Empty({ text }: { text: string }) {
    return (
        <div className="py-10 text-center text-sm text-muted-foreground">
            {text}
        </div>
    );
}
const blankLine = (): Line => ({
    product_id: '',
    quantity: '1',
    unit_cost: '0',
    serials: '',
});
const number = (value: number) =>
    new Intl.NumberFormat(undefined, { maximumFractionDigits: 3 }).format(
        value,
    );
const date = (value: string) =>
    new Intl.DateTimeFormat(undefined, {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(value));
const calendarDate = (value: string) =>
    new Intl.DateTimeFormat(undefined, { dateStyle: 'short' }).format(
        new Date(`${value}T00:00:00`),
    );
InventoryIndex.layout = (props: { initialSection: Tab }) => {
    const section = {
        stock: { title: 'Stock', href: '/inventory' },
        reservations: {
            title: 'Reservations',
            href: '/inventory/reservations',
        },
        movements: { title: 'Movements', href: '/inventory/movements' },
        warehouses: { title: 'Warehouses', href: '/inventory/warehouses' },
    }[props.initialSection];

    return { breadcrumbs: [section] };
};
