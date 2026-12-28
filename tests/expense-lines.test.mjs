import assert from 'node:assert/strict';
import test from 'node:test';
import { basesByRate, lineSubtotal, pricesIncludeVat, vatRowsFromLines, withoutVat } from '../resources/js/lib/expense-lines.ts';

test('invoice items add up by VAT rate, with discounts and negative lines', () => {
    const line = (quantity, unit_price, discount_percent, tax_rate) => ({ key: '', reference: '', description: '', quantity, unit_price, discount_percent, tax_rate });
    assert.equal(lineSubtotal(line('3', '1.115', '', '21')), 3.35);
    assert.equal(lineSubtotal(line('1', '-1.005', '', '21')), -1.01);
    assert.deepEqual(basesByRate([line('2', '50', '10', '21'), line('1', '-10', '', '21'), line('1', '5', '', '10')]), [
        { rate: 21, base: 80 },
        { rate: 10, base: 5 },
    ]);
});

test('items fill the VAT breakdown, keeping surcharges, deductions and hand-made splits', () => {
    const item = (unit_price, tax_rate) => ({ key: '', reference: '', description: '', quantity: '1', unit_price, discount_percent: '', tax_rate });
    const row = (rate, base, deductible = 100, kind = 'vat') => ({ kind, rate, base, deductible, quota: 9 });
    const fresh = () => row(21, 0);
    const brief = (rows) => rows.map(({ kind, rate, base, deductible, quota }) => [kind, rate, base, deductible, quota]);

    assert.deepEqual(brief(vatRowsFromLines([row(21, 0, 50), row(5.2, 100, 0, 'equivalence_surcharge')], [item('100', '10'), item('40', '4')], fresh)), [
        ['equivalence_surcharge', 5.2, 100, 0, 9],
        ['vat', 10, 100, 50, null],
        ['vat', 4, 40, 100, null],
    ]);
    const split = [row(21, 60), row(21, 40, 50)];
    assert.deepEqual(vatRowsFromLines(split, [item('100', '21')], fresh), split);
    // Typing a description does not discard the VAT amount of the supplier.
    assert.equal(vatRowsFromLines([row(21, 100)], [item('100', '21')], fresh)[0].quota, 9);
    assert.deepEqual(vatRowsFromLines(split, [], fresh), split);
});

test('prices copied with VAT are recognised and converted', () => {
    const fuel = [{ key: '', reference: '', description: '', quantity: '21.13', unit_price: '1.3256', discount_percent: '0', tax_rate: '21' }];
    const base = new Map([[21, 23.15]]);

    assert.equal(lineSubtotal(fuel[0]), 28.01);
    assert.equal(pricesIncludeVat(fuel, base), true);
    const net = withoutVat(fuel);
    assert.equal(net[0].unit_price, '1.0955');
    assert.equal(lineSubtotal(net[0]), 23.15);
    assert.equal(pricesIncludeVat(net, base), false);
    // Any other mismatch is not explained by the VAT.
    assert.equal(pricesIncludeVat([{ ...fuel[0], unit_price: '2' }], base), false);
    assert.equal(withoutVat([{ ...fuel[0], unit_price: '' }])[0].unit_price, '');
});
