import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildAssignmentPayload, formatIntervalTimestamp } from './equipment-schedule.js';

const winter = '2026-01-15T12:00:00+00:00';
const summer = '2026-07-15T12:00:00+00:00';

test('falls back to explicit UTC without a reliable timezone', () => {
    assert.equal(formatIntervalTimestamp(winter), '2026-01-15 12:00 UTC');
    assert.equal(formatIntervalTimestamp(winter, { timezone: 'Not/AZone' }), '2026-01-15 12:00 UTC');
});

test('uses the calendar timezone only inside its effective range', () => {
    const context = { timezone: 'Europe/Lisbon', effectiveFrom: '2026-01-01', effectiveTo: '2026-06-30', locale: 'en-GB' };

    assert.equal(formatIntervalTimestamp(winter, context), '15/01/2026, 12:00 Europe/Lisbon');
    // Outside the range the same instant is shown as UTC.
    assert.equal(formatIntervalTimestamp(summer, context), '2026-07-15 12:00 UTC');
});

test('applies daylight saving in the calendar timezone', () => {
    const context = { timezone: 'Europe/Lisbon', locale: 'en-GB' };

    assert.match(formatIntervalTimestamp(winter, context), /12:00/);
    assert.match(formatIntervalTimestamp(summer, context), /13:00/);
});

test('uses the active locale for formatting', () => {
    const context = { timezone: 'UTC', locale: 'pt-PT' };

    assert.match(formatIntervalTimestamp(winter, context), /15\/01\/2[0-9]/);
});


test('buildAssignmentPayload normalizes the assignment payload', () => {
    assert.deepEqual(buildAssignmentPayload('12', '2026-12-14'), {
        operating_calendar_id: 12,
        effective_from: '2026-12-14',
    });

    assert.deepEqual(buildAssignmentPayload('', ''), {
        operating_calendar_id: 0,
        effective_from: '',
    });
});
