/**
 * Orden y anidamiento de las líneas de un documento.
 *
 * Las líneas forman una lista plana en su orden; `depth` (1 = principal) indica
 * el nivel. La línea padre es la anterior más cercana con un nivel menos, igual
 * que en `App\Support\Documents\LineHierarchy`. Mover una línea mueve también
 * las que cuelgan de ella.
 */
export const MAX_LINE_DEPTH = 5;

/** Desplazamiento horizontal, en píxeles, que equivale a un nivel. */
export const LINE_INDENT_PX = 24;

export type TreeLine = { depth?: number | null };

let keySequence = 0;

/** Clave estable para identificar una línea en pantalla mientras cambia de sitio. */
export function lineKey(): string {
    return `line-${Date.now().toString(36)}-${++keySequence}`;
}

export type DropTarget = {
    /** Hueco de inserción en la lista sin el bloque que se mueve. */
    slot: number;
    depth: number;
    minDepth: number;
    maxDepth: number;
};

export function lineDepth(line: TreeLine | undefined): number {
    const depth = Math.trunc(Number(line?.depth) || 1);

    return Math.min(Math.max(depth, 1), MAX_LINE_DEPTH);
}

/** Corrige los niveles para que formen un árbol válido. */
export function normalizeDepths<T extends TreeLine>(lines: T[]): T[] {
    let previous = 0;

    return lines.map((line) => {
        const depth = Math.max(1, Math.min(lineDepth(line), previous + 1));
        previous = depth;

        return line.depth === depth ? line : { ...line, depth };
    });
}

/** Índice (exclusivo) en el que termina el bloque formado por la línea y sus descendientes. */
export function subtreeEnd(lines: TreeLine[], index: number): number {
    const depth = lineDepth(lines[index]);
    let end = index + 1;

    while (end < lines.length && lineDepth(lines[end]) > depth) {
        end++;
    }

    return end;
}

export function parentIndex(lines: TreeLine[], index: number): number | null {
    const depth = lineDepth(lines[index]);

    for (let position = index - 1; position >= 0; position--) {
        if (lineDepth(lines[position]) < depth) {
            return position;
        }
    }

    return null;
}

/** Huecos válidos para la línea `from`: tantos como líneas fuera de su bloque, más uno. */
export function slotCount(lines: TreeLine[], from: number): number {
    return lines.length - (subtreeEnd(lines, from) - from) + 1;
}

/**
 * Calcula el destino de soltar la línea `from` en el hueco `slot` con el nivel
 * deseado, limitado a lo que admite la posición.
 */
export function projectDrop(
    lines: TreeLine[],
    from: number,
    slot: number,
    desiredDepth: number,
    maxLevel: number = MAX_LINE_DEPTH,
): DropTarget {
    const end = subtreeEnd(lines, from);
    const rest = [...lines.slice(0, from), ...lines.slice(end)];
    const boundedSlot = Math.min(Math.max(slot, 0), rest.length);
    const block = lines.slice(from, end);
    const rootDepth = lineDepth(lines[from]);
    const blockSpan =
        Math.max(...block.map((line) => lineDepth(line))) - rootDepth;
    const previous = rest[boundedSlot - 1];
    const next = rest[boundedSlot];
    const maxDepth = Math.max(
        1,
        Math.min(previous ? lineDepth(previous) + 1 : 1, maxLevel - blockSpan),
    );
    const minDepth = Math.min(next ? lineDepth(next) : 1, maxDepth);
    const depth = Math.min(Math.max(desiredDepth, minDepth), maxDepth);

    return { slot: boundedSlot, depth, minDepth, maxDepth };
}

/** Mueve la línea `from` (con sus descendientes) al hueco y nivel indicados. */
export function moveLine<T extends TreeLine>(
    lines: T[],
    from: number,
    slot: number,
    desiredDepth: number,
    maxLevel: number = MAX_LINE_DEPTH,
): T[] {
    const target = projectDrop(lines, from, slot, desiredDepth, maxLevel);
    const end = subtreeEnd(lines, from);
    const shift = target.depth - lineDepth(lines[from]);
    const block = lines
        .slice(from, end)
        .map((line) =>
            shift === 0 && line.depth != null
                ? line
                : { ...line, depth: lineDepth(line) + shift },
        );
    const rest = [...lines.slice(0, from), ...lines.slice(end)];

    return normalizeDepths([
        ...rest.slice(0, target.slot),
        ...block,
        ...rest.slice(target.slot),
    ]);
}

/** Quita una línea; sus descendientes suben un nivel y quedan en su sitio. */
export function removeLine<T extends TreeLine>(lines: T[], index: number): T[] {
    const end = subtreeEnd(lines, index);
    const kept = lines
        .slice(index + 1, end)
        .map((line) => ({ ...line, depth: lineDepth(line) - 1 }));

    return normalizeDepths([
        ...lines.slice(0, index),
        ...kept,
        ...lines.slice(end),
    ]);
}

/** Número jerárquico visible de cada línea: 1, 1.1, 1.2, 2… */
export function outlineNumbers(lines: TreeLine[]): string[] {
    const counters: number[] = [];

    return lines.map((line) => {
        const depth = lineDepth(line);
        counters.length = Math.min(counters.length, depth);

        while (counters.length < depth) {
            counters.push(0);
        }

        counters[depth - 1]++;

        return counters.slice(0, depth).join('.');
    });
}

type KeyedComponent = {
    depth: number;
    client_key: string;
    parent_client_key: string | null;
};

/**
 * Componentes de una línea de presupuesto como árbol: su nivel 2 (los que
 * cuelgan directamente de la línea) pasa a ser el nivel 1 del árbol.
 */
export function componentsAsTree<T extends KeyedComponent>(
    components: T[],
): T[] {
    return components.map((component) => ({
        ...component,
        depth: Math.max(1, component.depth - 1),
    }));
}

/** Devuelve el árbol a componentes, con el nivel y la clave del padre según el orden. */
export function treeAsComponents<T extends KeyedComponent>(items: T[]): T[] {
    const stack: string[] = [];

    return normalizeDepths(items).map((item) => {
        const depth = lineDepth(item);
        stack.length = depth - 1;
        const parent = depth > 1 ? stack[depth - 2] : null;
        stack[depth - 1] = item.client_key;

        return { ...item, depth: depth + 1, parent_client_key: parent };
    });
}
