import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    availabilityViewModel,
    buildAssignmentPayload,
    formatAvailabilityPercentage,
    formatIntervalTimestamp,
    formatMinutes,
} from './equipment-schedule.js';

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

test('availabilityViewModel exposes a calculated percentage as-is', () => {
    const vm = availabilityViewModel({
        availability_status: 'calculated',
        availability_percentage: 87.5,
        planned_minutes: 480,
        downtime_within_planned_minutes: 60,
        available_minutes: 420,
        planned_intervals: [{ start: '2026-01-01T08:00:00Z', end: '2026-01-01T16:00:00Z' }],
        unconfigured_intervals: [{ start: '2026-01-01T16:00:00Z', end: '2026-01-01T18:00:00Z' }],
    });

    assert.equal(vm.status, 'calculated');
    assert.equal(vm.showPercentage, true);
    assert.equal(vm.percentage, 87.5);
    assert.equal(formatAvailabilityPercentage(vm.percentage, 'en-US'), '87.50%');
    assert.equal(vm.plannedMinutes, 480);
    assert.equal(vm.downtimeMinutes, 60);
    assert.equal(vm.availableMinutes, 420);
    assert.deepEqual(vm.plannedIntervals, [{ start: '2026-01-01T08:00:00Z', end: '2026-01-01T16:00:00Z' }]);
    assert.deepEqual(vm.unconfiguredIntervals, [{ start: '2026-01-01T16:00:00Z', end: '2026-01-01T18:00:00Z' }]);
});

test('availabilityViewModel shows a legitimate 0% and 100%', () => {
    const zero = availabilityViewModel({ availability_status: 'calculated', availability_percentage: 0 });
    assert.equal(zero.showPercentage, true);
    assert.equal(zero.percentage, 0);
    assert.equal(formatAvailabilityPercentage(zero.percentage, 'en-US'), '0.00%');

    const hundred = availabilityViewModel({ availability_status: 'calculated', availability_percentage: 100 });
    assert.equal(hundred.showPercentage, true);
    assert.equal(hundred.percentage, 100);
    assert.equal(formatAvailabilityPercentage(hundred.percentage, 'en-US'), '100.00%');
});

test('availabilityViewModel never invents a percentage outside calculated', () => {
    for (const status of ['not_configured', 'partially_configured', 'no_planned_time']) {
        const vm = availabilityViewModel({ availability_status: status, availability_percentage: null });

        assert.equal(vm.status, status);
        assert.equal(vm.showPercentage, false, status);
        assert.equal(vm.percentage, null, status);
    }
});

test('availabilityViewModel tolerates malformed input without throwing', () => {
    for (const data of [null, undefined, {}, { availability_status: 'bogus' }, { planned_minutes: 'abc' }]) {
        const vm = availabilityViewModel(data);

        assert.equal(vm.showPercentage, false);
        assert.equal(vm.percentage, null);
        assert.equal(vm.plannedMinutes, 0);
        assert.equal(vm.downtimeMinutes, 0);
        assert.equal(vm.availableMinutes, 0);
        assert.deepEqual(vm.plannedIntervals, []);
        assert.deepEqual(vm.unconfiguredIntervals, []);
    }

    assert.equal(availabilityViewModel(null).status, 'unknown');
    assert.equal(availabilityViewModel({ availability_status: 'bogus' }).status, 'unknown');
    // Numeric strings coerce via Number(...); negative/non-finite clamp to 0.
    assert.equal(availabilityViewModel({ planned_minutes: '120' }).plannedMinutes, 120);
    assert.equal(availabilityViewModel({ planned_minutes: -5 }).plannedMinutes, 0);
});

test('formatAvailabilityPercentage returns null for non-finite input', () => {
    assert.equal(formatAvailabilityPercentage(null), null);
    assert.equal(formatAvailabilityPercentage(undefined), null);
    assert.equal(formatAvailabilityPercentage(Number.NaN), null);
    assert.equal(formatAvailabilityPercentage(Number.POSITIVE_INFINITY), null);
    assert.equal(formatAvailabilityPercentage('87.5'), null);
    assert.equal(formatAvailabilityPercentage(87.5), '87.50%');
});

test('formatMinutes groups integers and defaults missing values to 0', () => {
    assert.equal(formatMinutes(1234, 'en-US'), '1,234');
    assert.equal(formatMinutes(0, 'en-US'), '0');
    assert.equal(formatMinutes(undefined, 'en-US'), '0');
    assert.equal(formatMinutes(null, 'en-US'), '0');
    assert.equal(formatMinutes(Number.NaN, 'en-US'), '0');
});
