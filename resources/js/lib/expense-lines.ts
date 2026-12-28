/** Items of a received invoice as they are typed; the server calculates them again. */
export type ExpenseLineInput = {
    key: string;
    reference: string;
    description: string;
    quantity: string;
    unit_price: string;
    discount_percent: string;
    tax_rate: string;
};

export const newExpenseLine = (
    key: string,
    taxRate = '21',
): ExpenseLineInput => ({
    key,
    reference: '',
    description: '',
    quantity: '1',
    unit_price: '',
    discount_percent: '',
    tax_rate: taxRate,
});

export function lineSubtotal(
    line: Pick<
        ExpenseLineInput,
        'quantity' | 'unit_price' | 'discount_percent'
    >,
): number {
    const value =
        Number(line.quantity) *
        Number(line.unit_price) *
        (1 - Number(line.discount_percent || 0) / 100);

    // Half a cent goes away from zero, as on the server.
    return (Math.sign(value) * Math.round(Math.abs(value) * 100 + 1e-7)) / 100;
}

/** Tickets often print prices with VAT: the same lines with the price before it, to four decimals. */
export const withoutVat = (lines: ExpenseLineInput[]): ExpenseLineInput[] =>
    lines.map((line) =>
        line.unit_price === ''
            ? line
            : {
                  ...line,
                  unit_price: String(
                      Number(
                          (
                              Number(line.unit_price) /
                              (1 + Number(line.tax_rate) / 100)
                          ).toFixed(4),
                      ),
                  ),
              },
    );

/** The items add up to the total of the invoice instead of its base: their prices carry the VAT. */
export function pricesIncludeVat(
    lines: ExpenseLineInput[],
    expected: ReadonlyMap<number, number>,
): boolean {
    const bases = basesByRate(lines);
    const margin = 0.01 * Math.max(2, lines.length) + 1e-9;

    return (
        bases.some(({ rate, base }) => rate > 0 && base !== 0) &&
        bases.every(({ rate, base }) => {
            const wanted = expected.get(rate);

            return (
                wanted !== undefined &&
                Math.abs(base - wanted * (1 + rate / 100)) <= margin
            );
        }) &&
        bases.some(
            ({ rate, base }) =>
                Math.abs(base - (expected.get(rate) ?? 0)) > margin,
        )
    );
}

type VatRow = {
    kind: string;
    base: number;
    rate: number;
    quota: number | null;
};

/**
 * The VAT breakdown that the items give. Surcharges and each deductible percentage are kept, and a
 * rate split by hand into several rows is left alone: only the person knows how it is shared out.
 */
export function vatRowsFromLines<Row extends VatRow>(
    rows: Row[],
    lines: ExpenseLineInput[],
    newRow: () => Row,
): Row[] {
    const bases = basesByRate(lines);

    if (bases.length === 0) {
        return rows;
    }

    const has = (rate: number) => bases.some((item) => item.rate === rate);
    const spare = rows.filter((row) => row.kind === 'vat' && !has(row.rate));
    const result = rows.filter((row) => !spare.includes(row));

    for (const { rate, base } of bases) {
        const same = result.filter(
            (row) => row.kind === 'vat' && row.rate === rate,
        );

        if (same.length === 0) {
            const row = spare.shift() ?? newRow();
            result.push({ ...row, rate, base, quota: null });
        } else if (same.length === 1 && same[0].base !== base) {
            result[result.indexOf(same[0])] = { ...same[0], base, quota: null };
        }
    }

    return result;
}

/** Taxable base of each VAT rate, in the order in which the rates appear. */
export function basesByRate(
    lines: ExpenseLineInput[],
): { rate: number; base: number }[] {
    const bases = new Map<number, number>();

    for (const line of lines) {
        const rate = Number(line.tax_rate);
        bases.set(rate, (bases.get(rate) ?? 0) + lineSubtotal(line));
    }

    return [...bases].map(([rate, base]) => ({
        rate,
        base: Math.round(base * 100) / 100,
    }));
}
