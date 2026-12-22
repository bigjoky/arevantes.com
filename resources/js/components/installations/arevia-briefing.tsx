import { LoaderCircle, PencilLine, Sparkles, ThumbsUp } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';

type Proposal = {
    uuid: string;
    status: 'proposed' | 'executed' | 'cancelled' | 'failed';
    payload: {
        title: string;
        type: 'task' | 'visit' | 'reminder';
        priority: 'low' | 'normal' | 'high';
        reason: string;
        due_in_days: number;
    };
};
export type AiGeneration = {
    uuid: string;
    status: 'queued' | 'processing' | 'completed' | 'failed';
    mode: 'quick' | 'operational';
    result: {
        summary: string;
        health_assessment?: string;
        commercial_angle?: string;
        missing_information: string[];
        risks: string[];
        next_actions: string[];
    } | null;
    sources: { title: string; version: number }[];
    message: string | null;
    action_proposals: Proposal[];
};
type Mode = AiGeneration['mode'];

const types = { task: 'Tarea', visit: 'Visita', reminder: 'Recordatorio' };
const priorities = {
    low: 'Prioridad baja',
    normal: 'Prioridad normal',
    high: 'Prioridad alta',
};
const states = {
    proposed: 'Propuesta',
    executed: 'Tarea creada',
    cancelled: 'Descartada',
    failed: 'No se pudo crear',
};
const proposalDetail = ({ payload }: Proposal) =>
    [
        types[payload.type] || payload.type,
        priorities[payload.priority] || payload.priority,
        `en ${payload.due_in_days} días`,
    ].join(' · ');
const modes: [Mode, string][] = [
    ['quick', 'Resumen rápido'],
    ['operational', 'Plan de trabajo'],
];
const emptyCorrection = { summary: '', risks: '', next_actions: '', notes: '' };

const correctionFields: [keyof typeof emptyCorrection, string][] = [
    ['summary', 'Resumen corregido'],
    ['risks', 'Riesgos, uno por línea'],
    ['next_actions', 'Acciones, una por línea'],
    ['notes', 'Nota para revisión'],
];

async function request<T>(url: string, body?: unknown): Promise<T> {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN':
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = (await response.json().catch(() => ({}))) as T & {
        message?: string;
    };

    if (!response.ok) {
        throw new Error(
            data.message || 'Arevia no ha podido completar la petición.',
        );
    }

    return data;
}

export default function AreviaBriefing({
    projectId,
    latest,
    canCreateTasks,
}: {
    projectId: number;
    latest: AiGeneration | null;
    canCreateTasks: boolean;
}) {
    const [generation, setGeneration] = useState(latest);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [message, setMessage] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [selected, setSelected] = useState<string[]>([]);
    const [correction, setCorrection] = useState<typeof emptyCorrection | null>(
        null,
    );
    const base = `/installations/${projectId}/ai`;
    const result = generation?.result;
    const proposals =
        generation?.mode === 'operational' ? generation.action_proposals : [];
    const pending = proposals.filter(({ status }) => status === 'proposed');

    async function run(task: () => Promise<void>) {
        setBusy(true);
        setError(null);
        setMessage(null);

        try {
            await task();
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : 'Arevia no ha podido completar la petición.',
            );
        } finally {
            setBusy(false);
        }
    }

    const generate = (mode: Mode) =>
        run(async () => {
            let { generation: current } = await request<{
                generation: AiGeneration;
            }>(`${base}/briefing`, { mode });
            setGeneration(current);

            while (['queued', 'processing'].includes(current.status)) {
                await new Promise((resolve) =>
                    window.setTimeout(resolve, 1000),
                );
                ({ generation: current } = await request<{
                    generation: AiGeneration;
                }>(`${base}/briefings/${current.uuid}`));
                setGeneration(current);
            }

            if (current.status === 'failed') {
                throw new Error(
                    current.message || 'No se ha podido generar el resumen.',
                );
            }
        });

    const createTasks = () =>
        run(async () => {
            const { created } = await request<{ created: { id: number }[] }>(
                `${base}/briefings/${generation!.uuid}/activities`,
                { confirmed: true, proposal_uuids: selected },
            );
            setGeneration({
                ...generation!,
                action_proposals: generation!.action_proposals.map((item) =>
                    selected.includes(item.uuid)
                        ? { ...item, status: 'executed' }
                        : item,
                ),
            });
            setConfirming(false);
            setMessage(
                created.length === 1
                    ? 'Se ha creado 1 tarea.'
                    : `Se han creado ${created.length} tareas.`,
            );
        });

    const sendFeedback = (rating: 'helpful' | 'needs_correction') =>
        run(async () => {
            await request(`${base}/briefings/${generation!.uuid}/feedback`, {
                rating,
                ...(rating === 'needs_correction' ? correction : {}),
            });
            setCorrection(null);
            setMessage(
                rating === 'helpful'
                    ? 'Marcado como útil.'
                    : 'Corrección enviada para revisión.',
            );
        });

    const lists: [string, string[]][] = result
        ? [
              ['Información que falta', result.missing_information],
              ['Riesgos', result.risks],
              ['Siguientes acciones', result.next_actions],
          ]
        : [];
    const correctionField = (
        key: keyof typeof emptyCorrection,
        label: string,
    ) => (
        <label key={key} className="grid gap-1 text-xs font-medium">
            {label}
            <Textarea
                value={correction?.[key] || ''}
                onChange={(event) =>
                    setCorrection({
                        ...(correction || emptyCorrection),
                        [key]: event.target.value,
                    })
                }
            />
        </label>
    );

    return (
        <section className="projects-panel mt-3">
            <header className="flex-wrap items-start">
                <div>
                    <h2>Arevia</h2>
                    <p className="text-xs text-muted-foreground">
                        Análisis privado con los datos del CRM y la
                        documentación indexada.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {modes.map(([mode, label]) => (
                        <Button
                            key={mode}
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={() => generate(mode)}
                        >
                            {busy ? (
                                <LoaderCircle className="animate-spin" />
                            ) : (
                                <Sparkles />
                            )}
                            {label}
                        </Button>
                    ))}
                </div>
            </header>
            <div className="mt-3 grid min-w-0 gap-4 text-sm">
                {error && (
                    <p role="alert" className="text-destructive">
                        {error}
                    </p>
                )}
                {message && <p role="status">{message}</p>}
                {!result && (
                    <p className="text-muted-foreground">
                        {busy
                            ? 'Preparando el resumen…'
                            : 'Pide un resumen rápido o un plan de trabajo con tareas.'}
                    </p>
                )}
                {result && (
                    <>
                        <p>{result.summary}</p>
                        {result.health_assessment && (
                            <div>
                                <strong>Salud</strong>
                                <p>{result.health_assessment}</p>
                            </div>
                        )}
                        {result.commercial_angle && (
                            <div>
                                <strong>Enfoque comercial</strong>
                                <p>{result.commercial_angle}</p>
                            </div>
                        )}
                        {lists
                            .filter(([, items]) => items.length)
                            .map(([label, items]) => (
                                <div key={label}>
                                    <strong>{label}</strong>
                                    <ul className="mt-1 list-disc space-y-1 pl-5">
                                        {items.map((item) => (
                                            <li key={item}>{item}</li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        {proposals.length > 0 && (
                            <div className="grid gap-2 border-t pt-3">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <strong>Tareas propuestas</strong>
                                    {canCreateTasks && pending.length > 0 && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                setSelected(
                                                    pending.map(
                                                        ({ uuid }) => uuid,
                                                    ),
                                                );
                                                setConfirming(true);
                                            }}
                                        >
                                            Revisar tareas
                                        </Button>
                                    )}
                                </div>
                                {proposals.map((proposal) => (
                                    <article
                                        key={proposal.uuid}
                                        className="rounded-md border p-3"
                                    >
                                        <div className="flex flex-wrap items-center gap-2">
                                            <strong>
                                                {proposal.payload.title}
                                            </strong>
                                            <Badge variant="outline">
                                                {states[proposal.status] ||
                                                    proposal.status}
                                            </Badge>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {proposalDetail(proposal)}
                                        </p>
                                        <p>{proposal.payload.reason}</p>
                                    </article>
                                ))}
                            </div>
                        )}
                        {generation.sources.length > 0 && (
                            <div className="border-t pt-3">
                                <strong>Fuentes</strong>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {generation.sources.map((source) => (
                                        <Badge
                                            key={`${source.title}-${source.version}`}
                                            variant="outline"
                                        >
                                            {source.title} · v{source.version}
                                        </Badge>
                                    ))}
                                </div>
                            </div>
                        )}
                        <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                            <span className="text-xs text-muted-foreground">
                                ¿Es correcto este análisis?
                            </span>
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={busy}
                                onClick={() => {
                                    setCorrection(null);
                                    sendFeedback('helpful');
                                }}
                            >
                                <ThumbsUp /> Útil
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={busy}
                                onClick={() =>
                                    setCorrection({
                                        summary: result.summary,
                                        risks: result.risks.join('\n'),
                                        next_actions:
                                            result.next_actions.join('\n'),
                                        notes: '',
                                    })
                                }
                            >
                                <PencilLine /> Corregir
                            </Button>
                        </div>
                        {correction && (
                            <div className="grid gap-3 rounded-md border p-3">
                                {correctionFields.map(([key, label]) =>
                                    correctionField(key, label),
                                )}
                                <div className="flex justify-end gap-2">
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => setCorrection(null)}
                                    >
                                        Cancelar
                                    </Button>
                                    <Button
                                        size="sm"
                                        disabled={busy}
                                        onClick={() =>
                                            sendFeedback('needs_correction')
                                        }
                                    >
                                        Enviar corrección
                                    </Button>
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>
            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Confirmar tareas</DialogTitle>
                        <DialogDescription>
                            Selecciona las tareas que quieres crear. Quedará
                            registrado en la auditoría.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-3">
                        {pending.map((proposal) => (
                            <label
                                key={proposal.uuid}
                                className="flex cursor-pointer gap-3 rounded-md border p-3 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    className="mt-1 size-4"
                                    checked={selected.includes(proposal.uuid)}
                                    onChange={(event) =>
                                        setSelected(
                                            event.target.checked
                                                ? [...selected, proposal.uuid]
                                                : selected.filter(
                                                      (uuid) =>
                                                          uuid !==
                                                          proposal.uuid,
                                                  ),
                                        )
                                    }
                                />
                                <span>
                                    <strong className="block">
                                        {proposal.payload.title}
                                    </strong>
                                    <span className="text-xs text-muted-foreground">
                                        {proposalDetail(proposal)}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                    <div className="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setConfirming(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            disabled={busy || selected.length === 0}
                            onClick={createTasks}
                        >
                            Crear tareas
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </section>
    );
}
