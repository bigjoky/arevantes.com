import { GripVertical } from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type {
    CSSProperties,
    ReactNode,
    KeyboardEvent as ReactKeyboardEvent,
    PointerEvent as ReactPointerEvent,
} from 'react';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import {
    LINE_INDENT_PX,
    MAX_LINE_DEPTH,
    lineDepth,
    moveLine,
    outlineNumbers,
    projectDrop,
    subtreeEnd,
} from '@/lib/line-tree';
import type { DropTarget, TreeLine } from '@/lib/line-tree';
import { cn } from '@/lib/utils';

type Active = {
    from: number;
    end: number;
    originDepth: number;
    mode: 'pointer' | 'keyboard';
    startX: number;
    target: DropTarget;
};

type Indicator = {
    top: number;
    left: number;
    depth: number;
    parent: string | null;
};

type Options<T extends TreeLine> = {
    lines: T[];
    onChange: (lines: T[]) => void;
    /** Texto breve que identifica cada línea en los anuncios y el indicador. */
    describe?: (line: T, index: number) => string;
    /** Nivel máximo dentro de este árbol. */
    maxDepth?: number;
    /** Niveles que hay por encima del árbol (p. ej. 1 para los componentes de una línea). */
    levelOffset?: number;
};

const format = (text: string, values: Record<string, string | number>) =>
    Object.entries(values).reduce(
        (result, [key, value]) => result.replaceAll(`:${key}`, String(value)),
        text,
    );

/**
 * Arrastre de líneas para cambiar su orden y su nivel con ratón, pantalla
 * táctil o teclado. La lógica de árbol vive en `@/lib/line-tree`.
 */
export function useLineTree<T extends TreeLine>({
    lines,
    onChange,
    describe,
    maxDepth = MAX_LINE_DEPTH,
    levelOffset = 0,
}: Options<T>) {
    const { locale } = useLocale();
    const t = useCallback((text: string) => translate(text, locale), [locale]);
    const containerRef = useRef<HTMLElement | null>(null);
    const pendingFocus = useRef<number | null>(null);
    const [active, setActive] = useState<Active | null>(null);
    const [indicator, setIndicator] = useState<Indicator | null>(null);
    const [announcement, setAnnouncement] = useState('');
    const instructionsId = useId();
    // Cada árbol marca sus filas con su propio id: un árbol puede contener otro.
    const key = (index: number) => `${instructionsId}:${index}`;
    const numbers = outlineNumbers(lines);
    const label = useCallback(
        (index: number) => {
            const text = describe?.(lines[index], index)?.trim();

            return text
                ? `${numbers[index]} ${text}`
                : format(t('Línea :number'), { number: numbers[index] });
        },
        [describe, lines, numbers, t],
    );

    useEffect(() => {
        if (pendingFocus.current === null) {
            return;
        }

        containerRef.current
            ?.querySelector<HTMLElement>(
                `[data-line-handle="${instructionsId}:${pendingFocus.current}"]`,
            )
            ?.focus();
        pendingFocus.current = null;
    }, [lines, instructionsId]);

    const restIndexes = (from: number, end: number) =>
        lines.map((_, index) => index).filter((i) => i < from || i >= end);

    /** Borde superior e inferior de una línea, aunque ocupe varias filas. */
    const bounds = (index: number) => {
        const container = containerRef.current;
        const first = container
            ?.querySelector(`[data-line-row="${key(index)}"]`)
            ?.getBoundingClientRect();
        const last = (
            container?.querySelector(`[data-line-row-end="${key(index)}"]`) ??
            container?.querySelector(`[data-line-row="${key(index)}"]`)
        )?.getBoundingClientRect();

        return first && last ? { top: first.top, bottom: last.bottom } : null;
    };

    const measure = (state: Active): Indicator | null => {
        const container = containerRef.current;
        const rest = restIndexes(state.from, state.end);

        if (!container || rest.length === 0) {
            return null;
        }

        const box = container.getBoundingClientRect();
        const rect = bounds(rest[Math.min(state.target.slot, rest.length - 1)]);

        if (!rect) {
            return null;
        }

        const edge = state.target.slot < rest.length ? rect.top : rect.bottom;
        let parent: string | null = null;

        for (let i = state.target.slot - 1; i >= 0; i--) {
            if (lineDepth(lines[rest[i]]) < state.target.depth) {
                parent = label(rest[i]);
                break;
            }
        }

        return {
            top: edge - box.top + container.scrollTop,
            left:
                container.scrollLeft +
                (state.target.depth - 1) * LINE_INDENT_PX,
            depth: state.target.depth + levelOffset,
            parent,
        };
    };

    const describeTarget = (state: Active) =>
        format(t('Posición :position de :total, nivel :depth.'), {
            position: state.target.slot + 1,
            total: restIndexes(state.from, state.end).length + 1,
            depth: state.target.depth + levelOffset,
        });

    const update = (state: Active | null) => {
        setActive(state);
        setIndicator(state ? measure(state) : null);
    };

    const start = (index: number, mode: Active['mode'], startX = 0) => {
        const originDepth = lineDepth(lines[index]);
        const state: Active = {
            from: index,
            end: subtreeEnd(lines, index),
            originDepth,
            mode,
            startX,
            target: projectDrop(lines, index, index, originDepth, maxDepth),
        };
        update(state);
        setAnnouncement(
            `${format(t('Has cogido «:line».'), { line: label(index) })} ${
                mode === 'keyboard'
                    ? t(
                          'Usa las flechas arriba y abajo para moverla, izquierda y derecha para cambiar el nivel, Intro para soltarla y Escape para cancelar.',
                      )
                    : describeTarget(state)
            }`,
        );
    };

    const retarget = (state: Active, slot: number, depth: number) => {
        const next = {
            ...state,
            target: projectDrop(lines, state.from, slot, depth, maxDepth),
        };
        update(next);
        setAnnouncement(describeTarget(next));
    };

    const drop = (state: Active) => {
        const unchanged =
            state.target.slot === state.from &&
            state.target.depth === state.originDepth;
        update(null);

        if (unchanged) {
            setAnnouncement(t('La línea se queda donde estaba.'));

            return;
        }

        pendingFocus.current = state.target.slot;
        onChange(
            moveLine(
                lines,
                state.from,
                state.target.slot,
                state.target.depth,
                maxDepth,
            ),
        );
        setAnnouncement(
            format(t('Línea movida a la posición :position, nivel :depth.'), {
                position: state.target.slot + 1,
                depth: state.target.depth + levelOffset,
            }),
        );
    };

    const cancel = () => {
        update(null);
        setAnnouncement(t('Movimiento cancelado.'));
    };

    const slotAt = (state: Active, clientY: number) => {
        const rest = restIndexes(state.from, state.end);

        for (let slot = 0; slot < rest.length; slot++) {
            const rect = bounds(rest[slot]);

            if (rect && clientY < (rect.top + rect.bottom) / 2) {
                return slot;
            }
        }

        return rest.length;
    };

    const handleProps = (index: number) => ({
        type: 'button' as const,
        'data-line-handle': key(index),
        'aria-label': format(t('Mover «:line»'), { line: label(index) }),
        'aria-describedby': instructionsId,
        'aria-pressed': active?.from === index,
        'data-dragging': active?.from === index ? 'true' : undefined,
        onPointerDown: (event: ReactPointerEvent<HTMLButtonElement>) => {
            if (event.button !== 0 || lines.length < 2) {
                return;
            }

            event.preventDefault();
            event.currentTarget.focus();
            event.currentTarget.setPointerCapture(event.pointerId);
            start(index, 'pointer', event.clientX);
        },
        onPointerMove: (event: ReactPointerEvent<HTMLButtonElement>) => {
            if (!active || active.mode !== 'pointer') {
                return;
            }

            if (event.clientY < 64) {
                window.scrollBy(0, -12);
            } else if (event.clientY > window.innerHeight - 64) {
                window.scrollBy(0, 12);
            }

            const levels = Math.round(
                (event.clientX - active.startX) / LINE_INDENT_PX,
            );
            const slot = slotAt(active, event.clientY);
            const depth = active.originDepth + levels;

            if (
                slot !== active.target.slot ||
                projectDrop(lines, active.from, slot, depth, maxDepth).depth !==
                    active.target.depth
            ) {
                retarget(active, slot, depth);
            }
        },
        onPointerUp: (event: ReactPointerEvent<HTMLButtonElement>) => {
            if (active?.mode === 'pointer') {
                event.currentTarget.releasePointerCapture(event.pointerId);
                drop(active);
            }
        },
        onPointerCancel: () => {
            if (active?.mode === 'pointer') {
                cancel();
            }
        },
        onKeyDown: (event: ReactKeyboardEvent<HTMLButtonElement>) => {
            const pick = event.key === ' ' || event.key === 'Enter';

            if (!active) {
                if (pick && lines.length > 1) {
                    event.preventDefault();
                    start(index, 'keyboard');
                }

                return;
            }

            const moves: Record<string, [number, number]> = {
                ArrowUp: [-1, 0],
                ArrowDown: [1, 0],
                ArrowLeft: [0, -1],
                ArrowRight: [0, 1],
            };

            if (event.key === 'Escape') {
                event.preventDefault();
                cancel();
            } else if (pick) {
                event.preventDefault();
                drop(active);
            } else if (moves[event.key]) {
                event.preventDefault();
                const [slotChange, depthChange] = moves[event.key];
                retarget(
                    active,
                    active.target.slot + slotChange,
                    active.target.depth + depthChange,
                );
            }
        },
        onBlur: () => {
            if (active?.mode === 'keyboard') {
                cancel();
            }
        },
    });

    return {
        /** Lo llama el indicador con el contenedor en el que se ha colocado. */
        attach: (element: HTMLElement | null) => {
            containerRef.current = element;
        },
        /** Atributos para la fila (o primera fila) de una línea. */
        rowProps: (index: number) => ({ 'data-line-row': key(index) }),
        /** Atributos para la última fila de una línea que ocupa varias filas. */
        rowEndProps: (index: number) => ({ 'data-line-row-end': key(index) }),
        isDragging: (index: number) =>
            active !== null && index >= active.from && index < active.end,
        number: (index: number) => numbers[index],
        depth: (index: number) => lineDepth(lines[index]),
        handleProps,
        indicator,
        announcement,
        instructionsId,
        t,
    };
}

export type LineTree = ReturnType<typeof useLineTree>;

/** Árbol arrastrable dentro de una lista que se pinta con `map` (un hook por elemento). */
export function LineTreeScope<T extends TreeLine>({
    children,
    ...options
}: Options<T> & { children: (tree: LineTree) => ReactNode }) {
    return children(useLineTree(options));
}

/** Sangría que corresponde al nivel de la línea. */
export function lineIndentStyle(
    depth: number,
    property: 'padding' | 'margin' = 'padding',
): CSSProperties {
    const offset = `${(depth - 1) * LINE_INDENT_PX}px`;

    return property === 'margin'
        ? { marginInlineStart: offset }
        : { paddingInlineStart: offset };
}

/** Asa de arrastre con el número jerárquico de la línea. */
export function LineDragHandle({
    tree,
    index,
    className,
}: {
    tree: LineTree;
    index: number;
    className?: string;
}) {
    return (
        <div className={cn('flex items-center gap-1', className)}>
            <button
                {...tree.handleProps(index)}
                className="inline-flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none active:cursor-grabbing data-[dragging=true]:bg-primary/10 data-[dragging=true]:text-primary"
            >
                <GripVertical className="size-4" aria-hidden />
            </button>
            <span className="text-xs text-muted-foreground tabular-nums">
                {tree.number(index)}
            </span>
        </div>
    );
}

/**
 * Indicador de destino y región de anuncios. Debe ir como hijo directo del
 * contenedor de las líneas, que ha de tener `position: relative`.
 */
export function LineDropIndicator({ tree }: { tree: LineTree }) {
    const { indicator, t, attach } = tree;
    const marker = useRef<HTMLParagraphElement>(null);

    useEffect(() => {
        attach(marker.current?.parentElement ?? null);
    }, [attach]);

    return (
        <>
            <p ref={marker} id={tree.instructionsId} className="sr-only">
                {t(
                    'Arrastra para mover la línea; desplázala a la derecha o a la izquierda para cambiar su nivel. Con el teclado, pulsa Espacio para cogerla y usa las flechas.',
                )}
            </p>
            <p className="sr-only" role="status" aria-live="assertive">
                {tree.announcement}
            </p>
            {indicator && (
                <div
                    aria-hidden
                    className="pointer-events-none absolute right-0 z-20 -translate-y-1/2"
                    style={{ top: indicator.top, left: indicator.left }}
                >
                    <div className="relative h-0.5 rounded-full bg-primary">
                        <span className="absolute -top-1 -left-1 size-2.5 rounded-full border-2 border-primary bg-background" />
                    </div>
                    <span className="absolute top-1.5 left-2 max-w-[28rem] truncate rounded bg-primary px-1.5 py-0.5 text-[11px] font-medium text-primary-foreground shadow-sm">
                        {format(t('Nivel :depth'), { depth: indicator.depth })}
                        {indicator.parent
                            ? ` · ${format(t('dentro de «:line»'), { line: indicator.parent })}`
                            : ''}
                    </span>
                </div>
            )}
        </>
    );
}
