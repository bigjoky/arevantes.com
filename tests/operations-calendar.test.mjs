import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';
import * as time from '../resources/js/lib/business-time.ts';

const compiled = ts.transpileModule(
    readFileSync(
        new URL('../resources/js/lib/operations/calendar.ts', import.meta.url),
        'utf8',
    ),
    {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    },
).outputText;
const context = { exports: {}, require: () => time, Date, Math };
vm.runInNewContext(compiled, context);
const { proposedDates, onDay, byFirstDay } = context.exports;
const plain = (value) => JSON.parse(JSON.stringify(value));

test('moving an order keeps its local time and length across the clock change', () => {
    const order = {
        scheduled_start: '2026-10-23T07:00:00.000Z',
        scheduled_end: '2026-10-23T10:30:00.000Z',
        estimated_duration_minutes: 60,
    };
    assert.deepEqual(plain(proposedDates(order, '2026-10-26')), {
        start: '2026-10-26T09:00',
        end: '2026-10-26T12:30',
    });
    assert.deepEqual(
        plain(proposedDates(order, '2026-10-23')),
        plain(proposedDates(order)),
    );
});

test('an order without dates is offered at 08:00 with its estimated length', () => {
    const order = {
        scheduled_start: null,
        scheduled_end: null,
        estimated_duration_minutes: 90,
    };
    assert.deepEqual(plain(proposedDates(order)), { start: '', end: '' });
    assert.deepEqual(plain(proposedDates(order, '2026-11-02')), {
        start: '2026-11-02T08:00',
        end: '2026-11-02T09:30',
    });
});

test('work of several days shows on each day of the grid and once in the list', () => {
    const events = [
        { key: 'long', startDay: '2026-10-30', endDay: '2026-11-03' },
        { key: 'short', startDay: '2026-11-03', endDay: '2026-11-03' },
    ];
    const days = ['2026-11-02', '2026-11-03', '2026-11-04'];
    assert.deepEqual(
        days.map((day) => onDay(events, day).map((event) => event.key)),
        [['long'], ['long', 'short'], []],
    );
    assert.deepEqual(
        plain(byFirstDay(events, days)).map((group) => [
            group.day,
            group.events.map((event) => event.key),
        ]),
        [
            ['2026-11-02', ['long']],
            ['2026-11-03', ['short']],
        ],
    );
});
