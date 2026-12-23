import assert from 'node:assert/strict';
import test from 'node:test';
import {
    companionProblems,
    savedCrew,
    teamIds,
    teamNames,
    toggleRole,
} from '../resources/js/lib/operations/crew.ts';
import { readyProblem } from '../resources/js/lib/operations/new-order.ts';

const member = (user_id, roles = [], name = '') => ({
    user_id,
    roles,
    user: { id: user_id, name },
});

test('an order belongs to everyone who goes, the person in charge first and once', () => {
    const order = {
        assigned_user_id: 1,
        assigned_user: { name: 'Ana' },
        crew: [member(2, [], 'Luis'), member(1, ['electrician'], 'Ana')],
    };
    assert.deepEqual(teamIds(order), [1, 2]);
    assert.deepEqual(teamNames(order), ['Ana', 'Luis']);
    assert.deepEqual(teamIds({ assigned_user_id: null, crew: [member(2)] }), [
        null,
        2,
    ]);
});

test('functions are switched per person and the person in charge is only sent with one', () => {
    let crew = toggleRole([], 1, 'electrician');
    crew = toggleRole([...crew, { user_id: 2, roles: [] }], 2, 'panels');
    crew = toggleRole(crew, 1, 'electrician');
    assert.deepEqual(savedCrew(crew, 1), [{ user_id: 2, roles: ['panels'] }]);
});

test('someone busy stops the order and a doubt only asks for a reason', () => {
    const decisions = [
        { id: 1, name: 'Ana', status: 'unavailable', issues: [] },
        { id: 2, name: 'Luis', status: 'unavailable', issues: [] },
        { id: 3, name: 'Eva', status: 'warning', issues: [] },
    ];
    const found = companionProblems(
        [member(1), member(2), member(3)],
        1,
        decisions,
    );
    assert.deepEqual(
        found.blocked.map((item) => item.id),
        [2],
    );
    assert.deepEqual(
        found.warnings.map((item) => item.id),
        [3],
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
