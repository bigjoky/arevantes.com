import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    proposedTemplate,
    readyProblem,
} from '../resources/js/lib/operations/new-order.ts';
import {
    applyShifts,
    duration,
    endToInput,
    fullWeek,
    inputToEnd,
    keyFor,
    savedWeek,
    weekSummary,
    wrongDays,
} from '../resources/js/lib/operations/team.ts';

const shift = (start, end) => ({ start, end });

test('one schedule fills the chosen days and leaves the others alone', () => {
    const week = fullWeek({ 6: [shift('09:00', '13:00')] });
    const next = applyShifts(
        week,
        ['1', '2', '3', '4', '5'],
        [shift('08:00', '14:00'), shift('15:00', '17:00')],
    );
    assert.deepEqual(weekSummary(next), [
        { from: 0, to: 4, shifts: '08:00–14:00, 15:00–17:00' },
        { from: 5, to: 5, shifts: '09:00–13:00' },
    ]);
    // Copies are independent: changing Monday does not change Tuesday.
    next['1'][0].start = '07:00';
    assert.equal(next['2'][0].start, '08:00');
    assert.deepEqual(week['1'], []);
});

test('wrong shifts are found and an empty week is saved as not configured', () => {
    const wrong = (...slots) => wrongDays({ 1: slots }).length === 1;
    assert.ok(wrong(shift('08:00', '')));
    assert.ok(wrong(shift('16:00', '08:00')));
    assert.ok(wrong(shift('08:00', '14:00'), shift('13:00', '17:00')));
    assert.ok(!wrong(shift('08:00', '14:00'), shift('14:00', '24:00')));
    assert.equal(savedWeek(fullWeek(null)), null);
    assert.equal(savedWeek({ 1: [shift('', '')] }), null);
    assert.deepEqual(
        savedWeek({ 1: [shift('08:00', '10:00'), shift('', '')] }),
        {
            1: [shift('08:00', '10:00')],
        },
    );
    assert.equal(inputToEnd(endToInput('24:00')), '24:00');
    assert.equal(inputToEnd('17:30'), '17:30');
});

test('internal keys are readable, unique and never typed by hand', () => {
    assert.equal(
        keyFor('Foto del cuadro eléctrico', []),
        'foto_del_cuadro_electrico',
    );
    assert.equal(keyFor('Parte', ['parte', 'parte_2']), 'parte_3');
    assert.equal(keyFor('¿?', []), 'item');
    assert.equal(duration(480), '8 h');
    assert.equal(duration(90), '1 h 30 min');
});

test('the template proposed is the first one of the line and type', () => {
    const templates = [
        { id: 3, service_type: null, kind: 'survey' },
        { id: 7, service_type: 'solar', kind: 'survey' },
        { id: 1, service_type: 'solar', kind: 'survey' },
    ];
    assert.equal(proposedTemplate(templates, 'solar', 'survey').id, 7);
    assert.equal(proposedTemplate(templates, 'hvac', 'survey'), undefined);
    assert.equal(proposedTemplate(templates, undefined, 'survey'), undefined);
});

test('an order says what is missing and is never blocked for having no date', () => {
    const order = {
        installation: true,
        start: '',
        end: '',
        technicianId: '',
        vehicleId: '',
        vehicleRequired: false,
        checked: false,
    };
    const dated = {
        ...order,
        start: '2026-08-10T08:00',
        end: '2026-08-10T10:00',
    };
    const available = { status: 'available', issues: [] };
    const busy = { status: 'unavailable', issues: ['Ocupado'] };

    assert.equal(readyProblem(order), null);
    assert.equal(readyProblem(dated), null);
    assert.ok(readyProblem({ ...order, installation: false }));
    assert.ok(readyProblem({ ...order, start: '2026-08-10T08:00' }));
    assert.ok(readyProblem({ ...order, vehicleRequired: true }));
    assert.ok(readyProblem({ ...order, vehicleId: '1' }));
    assert.ok(readyProblem({ ...dated, technicianId: '4' }));
    assert.ok(
        readyProblem({
            ...dated,
            technicianId: '4',
            checked: true,
            technician: busy,
        }),
    );
    assert.ok(
        readyProblem({
            ...dated,
            vehicleId: '1',
            checked: true,
            vehicle: busy,
        }),
    );
    assert.equal(
        readyProblem({
            ...dated,
            technicianId: '4',
            vehicleId: '1',
            checked: true,
            technician: { status: 'warning', issues: ['Fuera de horario'] },
            vehicle: available,
        }),
        null,
    );
});

test('every reason an order cannot be created has both languages', () => {
    const catalog = JSON.parse(
        readFileSync(
            new URL('../resources/js/i18n/catalog.json', import.meta.url),
        ),
    );
    const source = readFileSync(
        new URL('../resources/js/lib/operations/new-order.ts', import.meta.url),
        'utf8',
    );
    const messages = [...source.matchAll(/return '([^']+)';/g)].map(
        (m) => m[1],
    );
    assert.equal(messages.length, 8);
    messages.forEach((message) => assert.ok(catalog[message]?.en, message));
});
