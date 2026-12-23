import assert from 'node:assert/strict';
import test from 'node:test';
import {
    companionProblems,
    memberName,
    newOutsider,
    savedCrew,
    teamIds,
    teamNames,
    toggleRole,
} from '../resources/js/lib/operations/crew.ts';
import { readyProblem } from '../resources/js/lib/operations/new-order.ts';

const member = (key, roles = [], name = '') => ({ key, roles, name });

test('an order belongs to everyone who goes, the person in charge first and once', () => {
    const order = {
        assigned_user_id: 1,
        assigned_user: { name: 'Ana' },
        crew: [
            member('user:2', [], 'Luis'),
            member('user:1', ['electrician'], 'Ana'),
            member('person:1', [], 'Eva'),
            member('external:2', [], 'Paco · Montajes'),
        ],
    };
    // Only users have a row in the calendar; the names tell everyone.
    assert.deepEqual(teamIds(order), [1, 2]);
    assert.deepEqual(teamNames(order), [
        'Ana',
        'Luis',
        'Eva',
        'Paco · Montajes',
    ]);
    assert.deepEqual(
        teamIds({ assigned_user_id: null, crew: [member('external:2')] }),
        [null],
    );
});

test('functions are switched per person and the person in charge is only sent with one', () => {
    let crew = toggleRole([], 'user:1', 'electrician');
    crew = toggleRole(
        [...crew, { key: 'user:2', roles: [] }],
        'user:2',
        'panels',
    );
    crew = toggleRole(crew, 'user:1', 'electrician');
    assert.deepEqual(savedCrew(crew, 'user:1'), [
        { key: 'user:2', roles: ['panels'] },
    ]);
});

test('someone from outside is written once, with or without a company', () => {
    assert.equal(newOutsider('  ', 'Montajes'), null);
    const paco = newOutsider(' Paco  Gil ', 'Montajes');
    assert.equal(paco.key, newOutsider('paco gil', ' montajes ').key);
    assert.equal(memberName(paco, []), 'Paco Gil · Montajes');
    assert.equal(memberName(newOutsider('Paco', ''), []), 'Paco');
});

test('someone busy stops the order and a doubt only asks for a reason', () => {
    const decisions = [
        { key: 'user:1', name: 'Ana', status: 'unavailable', issues: [] },
        { key: 'user:2', name: 'Luis', status: 'unavailable', issues: [] },
        { key: 'user:3', name: 'Eva', status: 'warning', issues: [] },
        { key: 'external:2', name: 'Paco', status: 'free', issues: [] },
    ];
    const found = companionProblems(
        decisions.map((item) => member(item.key)),
        'user:1',
        decisions,
    );
    assert.deepEqual(
        found.blocked.map((item) => item.key),
        ['user:2'],
    );
    assert.deepEqual(
        found.warnings.map((item) => item.key),
        ['user:3'],
    );
    const order = {
        installation: true,
        start: 'a',
        end: 'b',
        technicianId: '',
        vehicleId: '',
        vehicleRequired: false,
        checked: true,
    };
    assert.equal(readyProblem(order), null);
    assert.match(readyProblem({ ...order, crewBlocked: true }), /equipo/);
    assert.match(
        readyProblem({ ...order, crew: true, checked: false }),
        /comprobar/,
    );
});
