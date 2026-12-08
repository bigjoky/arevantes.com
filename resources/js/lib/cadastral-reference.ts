/** Normaliza una referencia catastral: mayúsculas y sin espacios ni guiones. */
export function normalizeCadastralReference(value: string): string {
    return value.replace(/[\s\-./]+/g, '').toUpperCase();
}

/** Presentación legible: parcela (14) · inmueble (4) · control (2). */
export function formatCadastralReference(
    value: string | null | undefined,
): string | null {
    if (!value) {
        return null;
    }

    const reference = normalizeCadastralReference(value);

    return reference.length === 20
        ? `${reference.slice(0, 14)} ${reference.slice(14, 18)} ${reference.slice(18)}`
        : reference;
}
