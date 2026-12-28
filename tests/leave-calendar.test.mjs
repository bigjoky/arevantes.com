import assert from 'node:assert/strict';
import test from 'node:test';
import {
    bridges,
    countDays,
    monthDays,
    weekday,
} from '../resources/js/lib/leave-calendar.ts';

const holidays = [
    { date: '2027-10-12', name: 'Fiesta Nacional', scope: 'national' },
    { date: '2027-08-19', name: 'Local', scope: 'local' },
];
const dates = new Set(holidays.map(({ date }) => date));

test('working days leave out weekends and holidays, calendar days do not', () => {
    assert.equal(countDays('2027-08-16', '2027-08-22', 'working_days', dates), 4);
    assert.equal(countDays('2027-08-22', '2027-08-16', 'working_days', dates), 4);
    assert.equal(countDays('2027-08-16', '2027-08-22', 'calendar_days', dates), 7);
    // Across both changes of time.
    assert.equal(countDays('2027-03-01', '2027-11-30', 'calendar_days', dates), 275);
});

test('months have their days and start on their weekday', () => {
    assert.equal(monthDays(2028, 1).length, 29);
    assert.equal(monthDays(2027, 0)[0], '2027-01-01');
    assert.equal(weekday('2027-01-01'), 4);
});

test('a bridge is one working day between days off', () => {
    assert.deepEqual(
        bridges(2027, holidays).map(({ take, start, end, days }) => [take, start, end, days]),
        [
            ['2027-08-20', '2027-08-19', '2027-08-22', 4],
            ['2027-10-11', '2027-10-09', '2027-10-12', 4],
        ],
    );
});
