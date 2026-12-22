import { Link } from '@inertiajs/react';
import ProjectClosure from '@/components/projects/project-closure';
import type { Closure } from '@/components/projects/project-closure';

export type JourneyBlock = {
    key: string;
    title: string;
    state: string;
    detail: string;
    owner: string | null;
    href: string | null;
    action: string | null;
};
export type Journey = {
    status?: string | null;
    materials?: {
        description: string;
        planned: number;
        consumed: number;
        reserved: number;
        available: number;
        ordered: number | null;
        received: number | null;
    }[];
    blocks: JourneyBlock[];
    next: JourneyBlock | null;
    closure: Closure | null;
};
const labels: Record<string, string> = {
    complete: 'Comprobado',
    pending: 'Pendiente',
    blocked: 'Requiere atención',
    unrecorded: 'Sin registrar',
    unavailable: 'No disponible',
    not_required: 'No necesario',
};
const phases = [
    'Preparación',
    'Aprobado',
    'Programado',
    'En ejecución',
    'Finalizado',
    'Cerrado',
];
const phaseOf: Record<string, number> = {
    lead: 0,
    survey_booked: 0,
    quoted: 0,
    approved: 1,
    scheduled: 2,
    in_progress: 3,
    completed: 4,
};
const quietStates = ['unrecorded', 'not_required', 'unavailable'];

function Block({ block }: { block: JourneyBlock }) {
    return (
        <article className="min-w-0 rounded-lg border p-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <h3 className="font-medium">{block.title}</h3>
                <span
                    className={`rounded px-2 py-1 text-xs ${block.state === 'blocked' ? 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-muted text-muted-foreground'}`}
                >
                    {labels[block.state] || block.state}
                </span>
            </div>
            <p className="mt-2 text-sm break-words text-muted-foreground">
                {block.detail}
            </p>
            {block.owner && (
                <p className="mt-2 text-xs">Responsable: {block.owner}</p>
            )}
            {block.href && (
                <Link
                    className="mt-2 inline-block text-sm underline"
                    href={block.href}
                >
                    {block.action || 'Consultar'}
                </Link>
            )}
        </article>
    );
}

export default function ProjectJourney({ journey }: { journey?: Journey }) {
    if (!journey) {
        return null;
    }

    const closure = journey.closure;
    // Inside a project, the «Proyecto» block would only link to itself.
    // The checklist replaces the closure card for whoever can close it.
    const hidden = closure
        ? ['project', closure.can_manage && !closure.closed_at && 'closure']
        : [];
    const blocks = journey.blocks.filter(
        (block) => !hidden.includes(block.key),
    );
    const active = blocks.filter((b) => !quietStates.includes(b.state));
    const quiet = blocks.filter((b) => quietStates.includes(b.state));
    const cancelled = journey.status === 'cancelled';
    const phase = journey.closure?.closed_at
        ? 5
        : phaseOf[journey.status || ''];

    return (
        <section
            className="my-5 grid min-w-0 grid-cols-1 gap-4 rounded-xl border p-4 sm:p-5"
            aria-label="Situación del proyecto"
        >
            <h2 className="text-lg font-semibold">Situación</h2>
            {cancelled && <p className="text-sm">Proyecto cancelado.</p>}
            {!cancelled && phase !== undefined && (
                <ol
                    className="grid grid-cols-3 gap-2 text-xs sm:grid-cols-6"
                    aria-label="Fase del proyecto"
                >
                    {phases.map((label, index) => (
                        <li
                            key={label}
                            aria-current={index === phase ? 'step' : undefined}
                            className={`border-t-4 pt-1 ${index <= phase ? 'border-primary' : 'border-muted text-muted-foreground'} ${index === phase ? 'font-semibold' : ''}`}
                        >
                            {label}
                        </li>
                    ))}
                </ol>
            )}
            {journey.next && (
                <div className="rounded-lg bg-muted p-3 text-sm">
                    <strong>Siguiente paso: {journey.next.title}</strong>
                    <p>{journey.next.detail}</p>
                    {journey.next.href && (
                        <Link
                            className="mt-2 inline-block underline"
                            href={journey.next.href}
                        >
                            {journey.next.action || 'Resolver pendiente'}
                        </Link>
                    )}
                </div>
            )}
            {!!active.length && (
                <div className="grid min-w-0 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    {active.map((block) => (
                        <Block key={block.key} block={block} />
                    ))}
                </div>
            )}
            {!!quiet.length && (
                <details className="min-w-0 rounded-lg border p-3">
                    <summary className="cursor-pointer text-sm">
                        Apartados sin datos o no necesarios ({quiet.length})
                    </summary>
                    <div className="mt-3 grid min-w-0 gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {quiet.map((block) => (
                            <Block key={block.key} block={block} />
                        ))}
                    </div>
                </details>
            )}
            {!!journey.materials?.length && (
                <details className="min-w-0 rounded-lg border p-3">
                    <summary className="cursor-pointer font-medium">
                        Ver material necesario, pedido, recibido y consumido
                    </summary>
                    <div className="mt-3 overflow-x-auto">
                        <table className="w-full min-w-[42rem] text-left text-sm">
                            <thead>
                                <tr>
                                    {[
                                        'Material',
                                        'Necesario',
                                        'Material pedido',
                                        'Recibido neto',
                                        'Reservado',
                                        'Consumido',
                                        'Disponible libre',
                                    ].map((h) => (
                                        <th className="p-2" key={h}>
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {journey.materials.map((row, index) => (
                                    <tr
                                        className="border-t"
                                        key={`${row.description}-${index}`}
                                    >
                                        <td className="p-2">
                                            {row.description}
                                        </td>
                                        {[
                                            row.planned,
                                            row.ordered,
                                            row.received,
                                            row.reserved,
                                            row.consumed,
                                            row.available,
                                        ].map((value, i) => (
                                            <td className="p-2" key={i}>
                                                {value === null
                                                    ? 'No disponible'
                                                    : value}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Pedido no equivale a recibido. La reserva no equivale a
                        consumo. Disponible libre es existencia física sin
                        reservar.
                    </p>
                </details>
            )}
            {closure?.can_manage && <ProjectClosure closure={closure} />}
        </section>
    );
}
