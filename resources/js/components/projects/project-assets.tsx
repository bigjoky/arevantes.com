import { Form } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { AssetRmaPanel } from '@/components/installations/asset-rma-panel';
import type { AssetRma } from '@/components/installations/asset-rma-panel';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { date } from './types';

type LinkedRecord = { id: number; number: string; title: string };
export type AssetOptions = {
    serials: {
        id: number;
        serial_number: string;
        product: { name: string } | null;
    }[];
    purchases: { id: number; number: string }[];
    workOrders: LinkedRecord[];
    tickets: LinkedRecord[];
};
export type AssetRow = {
    id: number;
    asset_tag: string;
    name: string;
    category: string;
    manufacturer: string | null;
    model: string | null;
    status: string;
    serial_number: string | null;
    commissioned_at: string | null;
    warranty_ends_on: string | null;
    replacement: { asset_tag: string; name: string } | null;
    last_event: { summary: string; occurred_at: string } | null;
    rmas: AssetRma[];
};
const states: Record<string, string> = {
    installed: 'Instalado',
    active: 'En servicio',
    faulty: 'Averiado',
    removed: 'Retirado',
    replaced: 'Sustituido',
    rma: 'En garantía',
};
const replacedStatus = 'replaced';
const fieldClass =
    'h-9 w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm';
const noOptions: AssetOptions = {
    serials: [],
    purchases: [],
    workOrders: [],
    tickets: [],
};

function localNow() {
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());

    return now.toISOString().slice(0, 16);
}

function Errors({ errors }: { errors: Record<string, string> }) {
    return Object.entries(errors).map(([key, message]) => (
        <InputError key={key} message={message} />
    ));
}

export function AssetDialog({
    projectId,
    options,
}: {
    projectId: number;
    options: AssetOptions;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    <Plus /> Añadir equipo
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Registrar equipo instalado</DialogTitle>
                </DialogHeader>
                <Form
                    action={`/installations/${projectId}/assets`}
                    method="post"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid min-w-0 gap-3 text-sm"
                >
                    {({ processing, errors }) => (
                        <>
                            <label className="grid gap-1">
                                Nombre
                                <Input name="name" required />
                            </label>
                            <label className="grid gap-1">
                                Categoría
                                <Input
                                    name="category"
                                    required
                                    maxLength={50}
                                    placeholder="Inversor, batería, cargador…"
                                />
                            </label>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1">
                                    Fabricante
                                    <Input name="manufacturer" />
                                </label>
                                <label className="grid gap-1">
                                    Modelo
                                    <Input name="model" />
                                </label>
                            </div>
                            {options.serials.length > 0 ? (
                                <label className="grid min-w-0 gap-1">
                                    Número de serie de almacén
                                    <select
                                        name="serial_number_id"
                                        className={fieldClass}
                                    >
                                        <option value="">
                                            Manual o sin número de serie
                                        </option>
                                        {options.serials.map((serial) => (
                                            <option
                                                key={serial.id}
                                                value={serial.id}
                                            >
                                                {[
                                                    serial.product?.name,
                                                    serial.serial_number,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            ) : (
                                <label className="grid gap-1">
                                    Número de serie
                                    <Input name="serial_number" />
                                </label>
                            )}
                            {options.purchases.length > 0 && (
                                <label className="grid min-w-0 gap-1">
                                    Compra de origen
                                    <select
                                        name="source_purchase_document_id"
                                        className={fieldClass}
                                    >
                                        <option value="">Sin vincular</option>
                                        {options.purchases.map((purchase) => (
                                            <option
                                                key={purchase.id}
                                                value={purchase.id}
                                            >
                                                {purchase.number}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1">
                                    Puesta en marcha
                                    <Input
                                        name="commissioned_at"
                                        type="datetime-local"
                                    />
                                </label>
                                <label className="grid gap-1">
                                    Fin de garantía
                                    <Input
                                        name="warranty_ends_on"
                                        type="date"
                                    />
                                </label>
                            </div>
                            <Errors errors={errors} />
                            <Button disabled={processing}>
                                Registrar equipo
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export function AssetCard({
    projectId,
    asset,
    options,
    canManage,
    canRecord,
}: {
    projectId: number;
    asset: AssetRow;
    options: AssetOptions | null;
    canManage: boolean;
    canRecord: boolean;
}) {
    const url = `/installations/${projectId}/assets/${asset.id}`;
    const replaceable = !asset.replacement && asset.status !== replacedStatus;

    return (
        <article className="grid min-w-0 gap-2 border-t py-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <strong className="min-w-0 break-words">
                    {asset.asset_tag} · {asset.name}
                </strong>
                <span className="rounded bg-muted px-2 py-1 text-xs">
                    {states[asset.status] || asset.status}
                </span>
            </div>
            <p className="break-words text-muted-foreground">
                {[asset.manufacturer, asset.model, asset.serial_number]
                    .filter(Boolean)
                    .join(' · ') || asset.category}
            </p>
            <p className="text-xs text-muted-foreground">
                Puesta en marcha: {date(asset.commissioned_at)} · Garantía:{' '}
                {date(asset.warranty_ends_on)}
            </p>
            {asset.replacement && (
                <p className="text-xs">
                    Sustituido por {asset.replacement.asset_tag}
                </p>
            )}
            {asset.last_event && (
                <p className="text-xs text-muted-foreground">
                    Último evento: {asset.last_event.summary}
                </p>
            )}
            {(canManage || asset.rmas.length > 0) && (
                <AssetRmaPanel
                    installationId={projectId}
                    asset={asset}
                    options={options || noOptions}
                    canManage={canManage}
                />
            )}
            <div className="flex flex-wrap gap-4">
                {canRecord && (
                    <details>
                        <summary className="cursor-pointer text-xs underline underline-offset-2">
                            Añadir evento técnico
                        </summary>
                        <Form
                            action={`${url}/events`}
                            method="post"
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            transform={(data) => ({
                                ...data,
                                type: 'note',
                                occurred_at: localNow(),
                            })}
                            className="mt-2 grid gap-2"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Input
                                        name="summary"
                                        required
                                        maxLength={255}
                                        aria-label="Resumen del evento"
                                        placeholder="Resumen del evento"
                                    />
                                    <Errors errors={errors} />
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Guardar evento
                                    </Button>
                                </>
                            )}
                        </Form>
                    </details>
                )}
                {canManage && replaceable && (
                    <details>
                        <summary className="cursor-pointer text-xs underline underline-offset-2">
                            Registrar sustitución
                        </summary>
                        <Form
                            action={`${url}/replacement`}
                            method="post"
                            options={{ preserveScroll: true }}
                            transform={(data) => ({
                                ...data,
                                name: asset.name,
                                category: asset.category,
                                status: 'active',
                                commissioned_at: localNow(),
                            })}
                            className="mt-2 grid gap-2"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Input
                                        name="serial_number"
                                        required
                                        aria-label="Número de serie del equipo nuevo"
                                        placeholder="Número de serie del equipo nuevo"
                                    />
                                    <Errors errors={errors} />
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Sustituir equipo
                                    </Button>
                                </>
                            )}
                        </Form>
                    </details>
                )}
            </div>
        </article>
    );
}
