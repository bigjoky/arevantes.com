import assert from 'node:assert/strict';
import { Buffer } from 'node:buffer';
import { readFile } from 'node:fs/promises';
import ts from 'typescript';
const source = await readFile(
    new URL('../../resources/js/lib/workspace-navigation.ts', import.meta.url),
    'utf8',
);
const { outputText } = ts.transpileModule(source, {
    compilerOptions: {
        module: ts.ModuleKind.ESNext,
        target: ts.ScriptTarget.ES2022,
    },
});
const { activeNavigation, navigationScore, contextualHref } = await import(
    `data:text/javascript;base64,${Buffer.from(outputText).toString('base64')}`
);
const items = [
    {
        id: 'commercial',
        href: '/commercial',
        navigable: true,
        children: [
            { id: 'commercial.crm', href: '/opportunities', links: [] },
            { id: 'commercial.customers', href: '/people', links: [] },
            { id: 'commercial.quotes', href: '/quotes', links: [] },
        ],
    },
    {
        id: 'accounting',
        href: '/accounting?area=overview',
        navigable: true,
        children: [
            {
                id: 'accounting.entries',
                href: '/workspace/modules/accounting/entries',
                links: [{ href: '/accounting?view=journal&area=entries' }],
            },
            {
                id: 'accounting.reports',
                href: '/workspace/modules/accounting/reports',
                links: [{ href: '/accounting?view=journal&area=reports' }],
            },
        ],
    },
];
assert.equal(
    activeNavigation(items, '/people/42/edit'),
    'commercial.customers',
);
assert.equal(activeNavigation(items, '/peoples'), undefined);
assert.equal(
    activeNavigation(items, '/workspace/modules/commercial/customers'),
    'commercial.customers',
);
assert.equal(
    activeNavigation(items, '/accounting?view=journal&area=reports&year=2025'),
    'accounting.reports',
);
assert.equal(
    activeNavigation(items, '/accounting?view=journal&entry=42'),
    'accounting.entries',
);
assert.equal(activeNavigation([], '/accounting?view=journal'), undefined);
assert.equal(navigationScore('/people', '/people?year=2026'), 7);
assert.equal(
    navigationScore('/accounting?view=ledger', '/accounting?view=journal'),
    -1,
);
assert.equal(
    contextualHref('/accounting?view=ledger#lines', 2025),
    '/accounting?view=ledger&year=2025#lines',
);
assert.equal(
    contextualHref('/workspace/modules/accounting/reports', 2025),
    '/workspace/modules/accounting/reports?year=2025',
);
assert.equal(contextualHref('/people', 2025), '/people');
assert.equal(activeNavigation(items, '/commercial?period=month'), 'commercial');
assert.equal(
    activeNavigation(items, '/opportunities?view=kanban'),
    'commercial.crm',
);
assert.equal(activeNavigation(items, '/opportunities/42'), 'commercial.crm');
assert.equal(activeNavigation(items, '/quotes/42'), 'commercial.quotes');
assert.equal(
    activeNavigation(
        items.map((item) => ({ ...item, navigable: false })),
        '/commercial',
    ),
    undefined,
);

const fiscalItems = [
    {
        id: 'tax',
        href: '/fiscal',
        navigable: true,
        children: [
            {
                id: 'tax.vat',
                href: '/tax',
                links: [{ href: '/tax' }, { href: '/tax/models/303' }],
            },
            {
                id: 'tax.invoices',
                href: '/tax/issued',
                links: [{ href: '/tax/issued' }, { href: '/tax/received' }],
            },
            {
                id: 'tax.models',
                href: '/fiscal/modelos',
                links: [{ href: '/corporate-tax' }],
            },
            { id: 'tax.settings', href: '/fiscal/ajustes', links: [] },
        ],
    },
];
for (const [url, expected] of [
    ['/fiscal', 'tax'],
    ['/fiscal?year=2026&quarter=4', 'tax'],
    ['/tax?year=2026', 'tax.vat'],
    ['/tax/models/303?year=2026', 'tax.vat'],
    ['/tax/declarations?model=303&year=2026', 'tax.vat'],
    ['/tax/declarations', 'tax.vat'],
    ['/fiscal/declaraciones/303/4', 'tax.vat'],
    ['/tax/issued?year=2026', 'tax.invoices'],
    ['/tax/received', 'tax.invoices'],
    ['/tax/issued/7/classification', 'tax.invoices'],
    ['/tax/expenses/7/classification', 'tax.invoices'],
    ['/tax/purchases/7/classification', 'tax.invoices'],
    ['/fiscal/modelos', 'tax.models'],
    ['/tax/declarations?model=347&year=2026', 'tax.models'],
    ['/fiscal/declaraciones/200/4', 'tax.models'],
    ['/corporate-tax?year=2026', 'tax.models'],
    ['/fiscal/ajustes', 'tax.settings'],
    ['/company-fiscal/census?year=2026', 'tax.settings'],
]) {
    assert.equal(activeNavigation(fiscalItems, url), expected, url);
}
assert.equal(activeNavigation([], '/fiscal/declaraciones/303/4'), undefined);
assert.equal(
    contextualHref('/fiscal/ajustes', 2025),
    '/fiscal/ajustes?year=2025',
);

assert.equal(
    activeNavigation(items, '/accounting/entries/4'),
    'accounting.entries',
);
assert.equal(activeNavigation([], '/accounting/entries/4'), undefined);
assert.equal(
    contextualHref('/accounting/accounts?group=4', 2025),
    '/accounting/accounts?group=4&year=2025',
);
const companyItems = [
    {
        id: 'company',
        href: '/company',
        navigable: true,
        children: [
            { id: 'company.staff', href: '/company/staff' },
            { id: 'company.documents', href: '/company/documents' },
            { id: 'company.settings', href: '/company/settings' },
        ],
    },
];
assert.equal(activeNavigation(companyItems, '/company'), 'company');
assert.equal(
    activeNavigation(companyItems, '/company/staff/5?tab=history'),
    'company.staff',
);
assert.equal(
    activeNavigation(companyItems, '/company/documents/5?page=2'),
    'company.documents',
);
assert.equal(
    activeNavigation(companyItems, '/company/settings?tab=security'),
    'company.settings',
);
assert.equal(activeNavigation([], '/company/staff/5'), undefined);

assert.equal(
    activeNavigation(items, '/accounting?area=overview&year=2026'),
    'accounting',
);
assert.equal(
    activeNavigation(items, '/accounting?view=mappings'),
    'accounting',
);
assert.equal(
    activeNavigation(items, '/accounting?view=mappings&area=overview'),
    'accounting',
);
assert.equal(
    activeNavigation(items, '/accounting/entries/42'),
    'accounting.entries',
);
assert.equal(
    activeNavigation(items, '/accounting?view=journal&area=entries'),
    'accounting.entries',
);

const storeItems = [
    {
        id: 'supply',
        href: '/supply',
        navigable: true,
        children: [
            { id: 'supply.products', href: '/catalog', links: [] },
            {
                id: 'supply.store',
                href: '/store/web-orders',
                links: [
                    {
                        title: 'Artículos de la tienda',
                        href: '/store/products',
                    },
                    {
                        title: 'Configuración de la tienda',
                        href: '/store/admin/settings',
                    },
                ],
            },
        ],
    },
];
assert.equal(
    activeNavigation(storeItems, '/store/admin/orders/7'),
    'supply.store',
);
assert.equal(
    activeNavigation(storeItems, '/store/admin/customer-groups'),
    'supply.store',
);
assert.equal(
    activeNavigation(items, '/store/admin/customer-groups'),
    undefined,
);

// «Contabilidad» itself is the summary; review sits under Asientos.
const accountingItems = [
    {
        id: 'accounting',
        href: '/accounting?area=overview',
        navigable: true,
        children: [
            {
                id: 'accounting.entries',
                href: '/accounting?view=journal&area=entries',
                links: [
                    { href: '/accounting?view=journal&area=entries' },
                    { href: '/accounting/review' },
                ],
            },
            {
                id: 'accounting.reports',
                href: '/accounting?view=balance&area=reports',
                links: [{ href: '/accounting?view=parties&area=reports' }],
            },
            {
                id: 'accounting.settings',
                href: '/accounting/control',
                links: [
                    { href: '/accounting/control' },
                    { href: '/accounting/control?tab=mappings' },
                ],
            },
        ],
    },
];
assert.equal(
    activeNavigation(accountingItems, '/accounting?area=overview&year=2026'),
    'accounting',
);
assert.equal(
    activeNavigation(accountingItems, '/accounting/review?issue=missing_party'),
    'accounting.entries',
);
assert.equal(
    activeNavigation(accountingItems, '/accounting/control?tab=mappings'),
    'accounting.settings',
);
assert.equal(
    activeNavigation(accountingItems, '/accounting?area=overview&month=3'),
    'accounting',
);
assert.equal(
    activeNavigation(accountingItems, '/accounting/parties/customer/4'),
    'accounting.reports',
);

console.log('Workspace navigation assertions passed.');
