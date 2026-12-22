import { Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { PointerEvent, ReactNode } from 'react';
import { Card, date } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';

export type Completion = {
    timer_running: boolean;
    pending_tasks: number;
    photos: number;
    evidence: {
        key: string | null;
        label: string;
        min_count: number;
        captured_count: number;
        is_complete: boolean;
    }[];
    documents: { key: string; label: string }[];
    signed_at: string | null;
    signed_by_name: string | null;
    materials_pending: boolean;
};

/** The same rules the server applies when closing, so nothing is discovered at the last step. */
export function MissingToClose({
    completion,
    tab,
    tabLink,
    children,
}: {
    completion: Completion;
    tab: string;
    tabLink: (tab: string) => string;
    children?: ReactNode;
}) {
    const missing: { text: string; tab: string; anchor: string }[] = [];
    const work = (text: string, anchor: string) =>
        missing.push({ text, tab: 'work', anchor });

    if (completion.timer_running) {
        missing.push({
            text: 'Detener el temporizador en curso',
            tab: 'hours',
            anchor: 'horas',
        });
    }

    if (completion.pending_tasks) {
        work(
            `Tareas obligatorias pendientes: ${completion.pending_tasks}`,
            'tareas',
        );
    }

    completion.evidence
        .filter((item) => !item.is_complete)
        .forEach((item) =>
            work(
                `${item.label}: ${item.captured_count} de ${item.min_count}`,
                'fotos',
            ),
        );

    if (
        !completion.photos &&
        completion.evidence.every((item) => item.is_complete)
    ) {
        work('Al menos una foto', 'fotos');
    }

    if (completion.materials_pending) {
        missing.push({
            text: 'Registrar el consumo de los materiales previstos',
            tab: 'materials',
            anchor: 'materiales',
        });
    }

    if (!completion.signed_at) {
        work('Firma del cliente', 'firma-cliente');
    }

    return (
        <Card title="Qué falta para cerrar">
            {missing.length ? (
                <ul className="ops-missing">
                    {missing.map((item) => (
                        <li key={item.text}>
                            {item.tab === tab ? (
                                <a href={`#${item.anchor}`}>{item.text} →</a>
                            ) : (
                                <Link
                                    href={`${tabLink(item.tab)}#${item.anchor}`}
                                >
                                    {item.text} →
                                </Link>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p role="status">
                    Todo listo. Pulsa «Finalizar» y escribe las notas de
                    finalización.
                </p>
            )}
            {children}
        </Card>
    );
}

export function CustomerSignature({
    orderId,
    completion,
    open,
    canSign,
}: {
    orderId: number;
    completion: Completion;
    open: boolean;
    canSign: boolean;
}) {
    return (
        <div id="firma-cliente">
            <Card title="Firma del cliente">
                {completion.signed_at ? (
                    <p>
                        {completion.signed_by_name} ·{' '}
                        {date(completion.signed_at)} ·{' '}
                        <a
                            href={`/work-orders/${orderId}/signature`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            Ver firma
                        </a>
                    </p>
                ) : open && canSign ? (
                    <SignaturePad orderId={orderId} />
                ) : open ? (
                    <p>La recoge quien tiene asignada la orden.</p>
                ) : (
                    <p>Sin firma registrada</p>
                )}
            </Card>
        </div>
    );
}

function SignaturePad({ orderId }: { orderId: number }) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const [drawing, setDrawing] = useState(false);
    const form = useForm({ signed_by_name: '', signature: '' });

    useEffect(() => {
        const element = canvas.current;
        const context = element?.getContext('2d');

        if (!element || !context) {
            return;
        }

        const ratio = window.devicePixelRatio || 1;
        element.width = element.clientWidth * ratio;
        element.height = element.clientHeight * ratio;
        context.scale(ratio, ratio);
        context.lineWidth = 2;
        context.lineCap = 'round';
        context.strokeStyle = '#17221c';
    }, []);

    const point = (event: PointerEvent<HTMLCanvasElement>) => {
        const box = event.currentTarget.getBoundingClientRect();

        return [event.clientX - box.left, event.clientY - box.top] as const;
    };
    const finish = () => {
        if (!drawing) {
            return;
        }

        setDrawing(false);
        form.setData('signature', canvas.current?.toDataURL('image/png') ?? '');
    };
    const clear = () => {
        const element = canvas.current;
        element
            ?.getContext('2d')
            ?.clearRect(0, 0, element.width, element.height);
        form.setData('signature', '');
    };

    return (
        <form
            className="ops-schedule-form"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/work-orders/${orderId}/signature`, {
                    preserveScroll: true,
                });
            }}
        >
            <label>
                Nombre de quien firma
                <input
                    required
                    maxLength={255}
                    value={form.data.signed_by_name}
                    onChange={(event) =>
                        form.setData('signed_by_name', event.target.value)
                    }
                />
            </label>
            <canvas
                ref={canvas}
                className="ops-signature"
                aria-label="Zona para firmar"
                onPointerDown={(event) => {
                    const context = event.currentTarget.getContext('2d');
                    const [x, y] = point(event);
                    context?.beginPath();
                    context?.moveTo(x, y);
                    event.currentTarget.setPointerCapture(event.pointerId);
                    setDrawing(true);
                }}
                onPointerMove={(event) => {
                    if (!drawing) {
                        return;
                    }

                    const context = event.currentTarget.getContext('2d');
                    const [x, y] = point(event);
                    context?.lineTo(x, y);
                    context?.stroke();
                }}
                onPointerUp={finish}
                onPointerCancel={finish}
            />
            {Object.values(form.errors).map((error) => (
                <p role="alert" key={error}>
                    {error}
                </p>
            ))}
            <Button disabled={form.processing || !form.data.signature}>
                Guardar firma
            </Button>
            <Button type="button" variant="outline" onClick={clear}>
                Borrar
            </Button>
        </form>
    );
}
