type VatLine = {
    quantity: string;
    unit_price: string;
    discount_percent: string;
    tax_percent: string;
    tax_amount: string;
};

const round = (value: number) =>
    Math.round((value + Number.EPSILON) * 100) / 100;

export const lineBase = (line: Omit<VatLine, 'tax_amount'>) =>
    round(
        Number(line.quantity) *
            Number(line.unit_price) *
            (1 - Number(line.discount_percent) / 100),
    );

export const calculatedVat = (line: Omit<VatLine, 'tax_amount'>) =>
    round((lineBase(line) * Number(line.tax_percent)) / 100);

/** Empty VAT means "use the calculated amount". */
export const lineTotal = (line: VatLine) =>
    round(
        lineBase(line) +
            (line.tax_amount === ''
                ? calculatedVat(line)
                : Number(line.tax_amount)),
    );

/** Only a stored VAT that differs from the calculated one is shown as the VAT on the invoice. */
export const invoiceVat = (line: VatLine) =>
    Math.abs(Number(line.tax_amount) - calculatedVat(line)) < 0.005
        ? ''
        : line.tax_amount;
