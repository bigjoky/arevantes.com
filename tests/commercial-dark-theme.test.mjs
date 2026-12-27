import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const css = readFileSync(
    new URL('../resources/css/commercial-mobile.css', import.meta.url),
    'utf8',
).replace(/\/\*[\s\S]*?\*\//g, '');
const block = (selector) =>
    css.match(new RegExp(`(?:^|\\n)${selector} \\{([^}]*)\\}`))?.[1] ?? '';
const tokens = (body) =>
    [...body.matchAll(/(--cm-[\w-]+):\s*([^;]+);/g)].map((m) => [m[1], m[2]]);

test('every commercial mobile colour token has a dark value', () => {
    const light = tokens(block(':root'));
    const dark = new Map(tokens(block('\\.dark')));
    assert.ok(light.length > 0);

    for (const [name] of light) {
        assert.match(dark.get(name) ?? '', /^(var\(--dk-[\w-]+\)|dark)$/, name);
    }
});

test('commercial mobile rules do not fix light colours outside the tokens', () => {
    const rules = css
        .replace(/(^|\n)(:root|\.dark) \{[^}]*\}/g, '')
        // Destructive action: white on dark red reads the same in both themes.
        .replace(/[^{}]*bg-destructive[^{]*\{[^}]*\}/g, '');
    assert.doesNotMatch(
        rules,
        /#[0-9a-f]{3,8}\b|:\s*[^;]*\bwhite\b\s*;|color-scheme:\s*light/i,
    );
});
