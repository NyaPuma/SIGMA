import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildCalendarPayload, buildExceptions, buildRevisionPayload, buildShifts, shiftKind } from './payload.js';

test('classifies normal, overnight, full-day and empty shifts', () => {
    assert.equal(shiftKind('08:00', '17:00'), 'normal');
    assert.equal(shiftKind('22:00', '06:00'), 'overnight');
    assert.equal(shiftKind('00:00', '00:00'), 'full-day');
    assert.equal(shiftKind('', '06:00'), 'empty');
});

test('weekday mapping keeps multiple shifts per day and drops empty rows', () => {
    const shifts = buildShifts([
        { weekday: 1, start_time: '08:00', end_time: '12:00' },
        { weekday: 1, start_time: '13:00', end_time: '17:00' },
        { weekday: 2, start_time: '', end_time: '' },
        { weekday: 3, start_time: '22:00', end_time: '06:00' },
    ]);

    assert.deepEqual(shifts, [
        { weekday: 1, start_time: '08:00', end_time: '12:00' },
        { weekday: 1, start_time: '13:00', end_time: '17:00' },
        { weekday: 3, start_time: '22:00', end_time: '06:00' },
    ]);
});

test('a closure carries no intervals and a special day keeps them', () => {
    const exceptions = buildExceptions([
        { date: '2026-12-25', is_closed: true, notes: 'Christmas', intervals: [{ start_time: '08:00', end_time: '12:00' }] },
        { date: '2026-12-26', is_closed: false, notes: '', intervals: [{ start_time: '10:00', end_time: '12:00' }, { start_time: '', end_time: '' }] },
        { date: '', is_closed: false, intervals: [] },
    ]);

    assert.equal(exceptions.length, 2);
    assert.deepEqual(exceptions[0], { date: '2026-12-25', is_closed: true, notes: 'Christmas', intervals: [] });
    assert.deepEqual(exceptions[1].intervals, [{ start_time: '10:00', end_time: '12:00' }]);
    assert.equal(exceptions[1].notes, null);
});

test('the create payload contains the metadata and the complete snapshot', () => {
    const payload = buildCalendarPayload({
        name: '  Plant  ',
        description: '  ',
        timezone: 'Europe/Lisbon',
        effectiveFrom: '2026-01-01',
        shifts: [{ weekday: 1, start_time: '08:00', end_time: '17:00' }],
        exceptions: [],
    });

    assert.equal(payload.name, 'Plant');
    assert.equal(payload.description, null);
    assert.equal(payload.timezone, 'Europe/Lisbon');
    assert.equal(payload.effective_from, '2026-01-01');
    assert.equal(payload.shifts.length, 1);
});

test('the revision payload is a complete snapshot without metadata', () => {
    const payload = buildRevisionPayload({
        timezone: 'UTC',
        effectiveFrom: '2026-02-01',
        shifts: [
            { weekday: 1, start_time: '08:00', end_time: '12:00' },
            { weekday: 1, start_time: '13:00', end_time: '17:00' },
        ],
        exceptions: [{ date: '2026-02-03', is_closed: true, notes: null, intervals: [] }],
    });

    assert.equal(payload.name, undefined);
    assert.equal(payload.effective_from, '2026-02-01');
    assert.equal(payload.shifts.length, 2);
    assert.equal(payload.exceptions[0].is_closed, true);
});
