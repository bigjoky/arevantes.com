import { Head, Link, router } from '@inertiajs/react';
import { Landmark, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { DeadlineText } from '@/components/municipal-procedures/deadline';
import type { ProcedureDeadline } from '@/components/municipal-procedures/deadline';
import {
    statusLabels,
    statusVariant,
} from '@/components/municipal-procedures/status';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Row = {
    id: number;
    label: string;
    municipality: string;
    status: string;
    registry_number: string | null;
    deadline: ProcedureDeadline | null;
    pending: number;
    documents_pending: number;
    installation: { id: number; reference: string; address: string | null };
};
type Props = {
    procedures: {
        data: Row[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { status: string; type: string; q: string };
    types: Record<string, string>;
    attentionCount: number;
};

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs';

export default function MunicipalProceduresIndex({
    procedures,
    filters,
    types,
    attentionCount,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const apply = (changes: Partial<Props['filters']>) =>
        router.get(
            '/municipal-procedures',
            Object.fromEntries(
                Object.entries({ ...filters, q: search, ...changes }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true },
        );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        apply({});
    };

    return (
        <>
            <Head title="Trámites municipales" />
            <PageShell mode="standard">
                <PageHeader
                    title="Trámites municipales"
                    description="Trámites de todas las instalaciones, con los plazos más próximos primero."
                />
                <div className="space-y-4">
                    {attentionCount > 0 && filters.status !== 'attention' && (
                        <button
                            type="button"
                            className="w-full rounded-md border border-amber-300 bg-amber-50 p-3 text-left text-sm text-amber-900 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                            onClick={() => apply({ status: 'attention' })}
                        >
                            <span>Trámites con plazo próximo o vencido:</span>{' '}
                            <strong>{attentionCount}</strong>
                        </button>
                    )}
                    <form
                        className="grid items-end gap-3 sm:grid-cols-[1fr_1fr_2fr_auto]"
                        onSubmit={submit}
                    >
                        <div className="space-y-1">
                            <Label htmlFor="status">Estado</Label>
                            <select
                                id="status"
                                className={selectClass}
                                value={filters.status}
                                onChange={(event) =>
                                    apply({ status: event.target.value })
                                }
                            >
                                <option value="open">En curso</option>
                                <option value="attention">
                                    Con plazo próximo o vencido
                                </option>
                                <option value="all">Todos</option>
                                {Object.entries(statusLabels).map(
                                    ([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="type">Trámite</Label>
                            <select
                                id="type"
                                className={selectClass}
                                value={filters.type}
                                onChange={(event) =>
                                    apply({ type: event.target.value })
                                }
                            >
                                <option value="">Todos</option>
                                {Object.entries(types).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="q">Buscar</Label>
                            <Input
                                id="q"
                                value={search}
                                placeholder="Instalación, dirección o n.º de registro"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>
                        <Button type="submit" variant="outline">
                            <Search />
                            Buscar
                        </Button>
                    </form>

                    {procedures.data.length === 0 ? (
                        <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No hay trámites con estos filtros. Los trámites se
                            inician desde la ficha de cada instalación.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border bg-card">
                            {procedures.data.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        href={
                                            '/installations/' +
                                            row.installation.id +
                                            '/municipal-procedures#tramite-' +
                                            row.id
                                        }
                                        className="grid gap-2 p-4 hover:bg-muted/50 sm:grid-cols-[2fr_1fr_1.5fr] sm:items-center"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2 font-medium">
                                                <Landmark className="size-4 shrink-0 text-muted-foreground" />
                                                <span>{row.label}</span>
                                            </div>
                                            <div className="text-sm">
                                                {row.installation.reference}
                                            </div>
                                            <div className="truncate text-xs text-muted-foreground">
                                                {row.municipality}
                                                {row.installation.address &&
                                                    ' · ' +
                                                        row.installation
                                                            .address}
                                            </div>
                                        </div>
                                        <div className="space-y-1">
                                            <Badge
                                                variant={
                                                    statusVariant[row.status]
                                                }
                                            >
                                                {statusLabels[row.status] ??
                                                    row.status}
                                            </Badge>
                                            {row.registry_number && (
                                                <div className="text-xs text-muted-foreground">
                                                    {row.registry_number}
                                                </div>
                                            )}
                                        </div>
                                        <div className="space-y-1">
                                            {row.deadline && (
                                                <DeadlineText
                                                    deadline={row.deadline}
                                                />
                                            )}
                                            {['draft', 'requirement'].includes(
                                                row.status,
                                            ) && (
                                                <div className="text-xs text-muted-foreground">
                                                    <span>
                                                        Datos pendientes:
                                                    </span>{' '}
                                                    {row.pending}
                                                    {' · '}
                                                    <span>
                                                        Documentos por aportar:
                                                    </span>{' '}
                                                    {row.documents_pending}
                                                </div>
                                            )}
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    {procedures.last_page > 1 && (
                        <nav className="flex items-center justify-between text-sm">
                            {procedures.prev_page_url ? (
                                <Link
                                    href={procedures.prev_page_url}
                                    className="text-primary hover:underline"
                                >
                                    Anterior
                                </Link>
                            ) : (
                                <span />
                            )}
                            <span className="text-muted-foreground">
                                {procedures.current_page} /{' '}
                                {procedures.last_page}
                            </span>
                            {procedures.next_page_url ? (
                                <Link
                                    href={procedures.next_page_url}
                                    className="text-primary hover:underline"
                                >
                                    Siguiente
                                </Link>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </div>
            </PageShell>
        </>
    );
}
