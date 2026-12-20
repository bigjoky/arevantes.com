/**
 * Journal entries are shown by their sequence number only: the year and the
 * «AST» prefix are already given by the screen (AST-2026-000071 → 71).
 */
export function entryNumber(number: string | null | undefined): string {
    if (!number) {
        return '—';
    }

    const sequence = /(\d+)$/.exec(number)?.[1];

    return sequence ? String(Number(sequence)) : number;
}
