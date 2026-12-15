import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    MAX_LINE_DEPTH,
    moveLine,
    normalizeDepths,
    outlineNumbers,
    parentIndex,
    projectDrop,
    removeLine,
    subtreeEnd,
} from '../resources/js/lib/line-tree.ts';

const tree = (...items) => items.map(([name, depth]) => ({ name, depth }));
const shape = (lines) => lines.map((line) => `${line.name}:${line.depth}`);

const sample = () =>
    tree(['A', 1], ['A1', 2], ['A1a', 3], ['A2', 2], ['B', 1], ['C', 1]);

test('a line moves together with the lines nested under it', () => {
    const lines = sample();
    assert.equal(subtreeEnd(lines, 1), 3);
    assert.deepEqual(shape(moveLine(lines, 1, 3, 1)), [
        'A:1',
        'A2:2',
        'B:1',
        'A1:1',
        'A1a:2',
        'C:1',
    ]);
});

test('dragging sideways changes the level within what the position allows', () => {
    const lines = sample();
    // Detrás de B solo cabe el nivel 1 (hermana) o 2 (hija de B).
    assert.deepEqual(projectDrop(lines, 5, 5, 9), {
        slot: 5,
        depth: 2,
        minDepth: 1,
        maxDepth: 2,
    });
    assert.deepEqual(shape(moveLine(lines, 5, 5, 2)).slice(-2), ['B:1', 'C:2']);
    // La primera línea siempre es principal.
    assert.equal(projectDrop(lines, 4, 0, 3).depth, 1);
    // Antes de A2 (nivel 2) la línea no puede quedar por encima de ese nivel.
    assert.equal(projectDrop(lines, 5, 3, 1).depth, 2);
});

test('a block never goes deeper than the maximum level', () => {
    const lines = tree(
        ['A', 1],
        ['B', 2],
        ['C', 3],
        ['D', 4],
        ['E', 1],
        ['E1', 2],
    );
    const target = projectDrop(lines, 4, 4, MAX_LINE_DEPTH);
    assert.equal(target.maxDepth, MAX_LINE_DEPTH - 1);
    assert.ok(
        moveLine(lines, 4, 4, MAX_LINE_DEPTH).every(
            (line) => line.depth <= MAX_LINE_DEPTH,
        ),
    );
});

test('removing a parent promotes its children and keeps the tree valid', () => {
    assert.deepEqual(shape(removeLine(sample(), 0)), [
        'A1:1',
        'A1a:2',
        'A2:1',
        'B:1',
        'C:1',
    ]);
});

test('depths, parents and outline numbers follow the order', () => {
    const lines = normalizeDepths(
        tree(['X', 3], ['Y', 4], ['Z', null], ['W', 2]),
    );
    assert.deepEqual(shape(lines), ['X:1', 'Y:2', 'Z:1', 'W:2']);
    assert.equal(parentIndex(lines, 1), 0);
    assert.equal(parentIndex(lines, 2), null);
    assert.deepEqual(outlineNumbers(sample()), [
        '1',
        '1.1',
        '1.1.1',
        '1.2',
        '2',
        '3',
    ]);
});
