import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronRight,
    Info,
    XCircle,
} from 'lucide-react';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';

type Status = 'ok' | 'missing' | 'warning' | 'info';

type Item = {
    key: string;
    group: string;
    title: string;
    status: Status;
    blocking: boolean;
    detail: string;
    href: string | null;
};

const statusLabel: Record<Status, string> = {
    ok: 'Listo',
    missing: 'Falta',
    warning: 'Revisar',
    info: 'Opcional',
};

function StatusIcon({ status }: { status: Status }) {
    const className = 'mt-0.5 size-5 shrink-0';

    if (status === 'ok') {
        return (
            <CheckCircle2
                aria-hidden="true"
                className={`${className} text-emerald-600`}
            />
        );
    }

    if (status === 'missing') {
        return (
            <XCircle
                aria-hidden="true"
                className={`${className} text-red-600`}
            />
        );
    }

    if (status === 'warning') {
        return (
            <AlertTriangle
                aria-hidden="true"
                className={`${className} text-amber-600`}
            />
        );
    }

    return (
        <Info
            aria-hidden="true"
            className={`${className} text-muted-foreground`}
        />
    );
}

export default function StoreOpening({
    items,
    ready,
    limitConfirmed,
}: {
    items: Item[];
    ready: boolean;
    limitConfirmed: boolean;
    simplifiedLimit: number;
}) {
    const groups = [...new Set(items.map((item) => item.group))];
    const pending = items.filter(
        (item) => item.blocking && item.status !== 'ok',
    ).length;
    const toggleLimit = () =>
        router.post(
            '/store/opening/invoice-limit',
            { confirmed: !limitConfirmed },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Preparar la apertura" />
            <PageShell>
                <PageHeader
                    title="Preparar la apertura"
                    description="Qué está listo y qué falta para abrir Suministros Arevantes al público. Se calcula con la configuración real de la tienda."
                    secondaryNavigation={null}
                />
                <div
                    role="status"
                    className={`flex items-start gap-3 rounded-lg border p-4 ${ready ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50'}`}
                >
                    {ready ? (
                        <CheckCircle2
                            aria-hidden="true"
                            className="mt-0.5 size-5 text-emerald-600"
                        />
                    ) : (
                        <AlertTriangle
                            aria-hidden="true"
                            className="mt-0.5 size-5 text-amber-600"
                        />
                    )}
                    <p className="m-0 text-sm">
                        {ready
                            ? 'Todo lo imprescindible está listo. Falta encender el escaparate en el servidor (STORE_ENABLED=true).'
                            : `Faltan ${pending} puntos imprescindibles antes de abrir.`}
                    </p>
                </div>
                <div className="grid gap-6 lg:grid-cols-2">
                    {groups.map((group) => (
                        <section
                            key={group}
                            className="grid content-start gap-2"
                        >
                            <h2 className="text-sm font-medium text-muted-foreground">
                                {group}
                            </h2>
                            <ul className="divide-y border-y">
                                {items
                                    .filter((item) => item.group === group)
                                    .map((item) => {
                                        const body = (
                                            <>
                                                <StatusIcon
                                                    status={item.status}
                                                />
                                                <span className="grid flex-1 gap-0.5">
                                                    <span className="font-medium">
                                                        {item.title}
                                                        <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                            {
                                                                statusLabel[
                                                                    item.status
                                                                ]
                                                            }
                                                        </span>
                                                    </span>
                                                    <span className="text-sm text-muted-foreground">
                                                        {item.detail}
                                                    </span>
                                                </span>
                                            </>
                                        );

                                        return (
                                            <li key={item.key}>
                                                {item.href ? (
                                                    <Link
                                                        href={item.href}
                                                        className="flex items-start gap-3 py-3 hover:bg-muted/50"
                                                    >
                                                        {body}
                                                        <ChevronRight className="mt-0.5 size-4 text-muted-foreground" />
                                                    </Link>
                                                ) : (
                                                    <div className="flex items-start gap-3 py-3">
                                                        {body}
                                                        {item.key ===
                                                            'invoice_limit' && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={
                                                                    toggleLimit
                                                                }
                                                            >
                                                                {limitConfirmed
                                                                    ? 'Quitar la confirmación'
                                                                    : 'Confirmado con la gestoría'}
                                                            </Button>
                                                        )}
                                                    </div>
                                                )}
                                            </li>
                                        );
                                    })}
                            </ul>
                        </section>
                    ))}
                </div>
                <p className="text-sm text-muted-foreground">
                    Las claves de Redsys y de Stripe, el correo saliente, el
                    subdominio y el encendido del escaparate se configuran en el
                    servidor, no desde aquí.
                </p>
            </PageShell>
        </>
    );
}
