import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import test from 'node:test';

const pages = new URL('../resources/js/pages/', import.meta.url);
// El panel de Lunar ocupa toda la pantalla dentro de un marco.
const files = readdirSync(pages)
    .filter((name) => name === 'web-orders' || name.startsWith('store-'))
    .flatMap((name) =>
        readdirSync(new URL(`${name}/`, pages))
            .filter((file) => file.endsWith('.tsx'))
            .map((file) => `${name}/${file}`),
    )
    .filter((file) => file !== 'store-admin/show.tsx');

test('every store page shows the store section tabs', () => {
    assert.ok(files.includes('store-pricing/index.tsx'));
    assert.ok(files.includes('web-orders/index.tsx'));

    for (const file of files) {
        const source = readFileSync(new URL(file, pages), 'utf8');
        assert.match(source, /<ModuleNavigation \/>|<PageHeader\b/, file);
        assert.doesNotMatch(source, /secondaryNavigation=\{null\}/, file);
    }
});
