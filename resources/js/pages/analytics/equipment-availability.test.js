import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    buildEquipmentAvailabilityUrl,
    createEquipmentAvailabilityLoader,
    defaultEquipmentAvailabilityRange,
    equipmentAvailabilityViewModel,
    formatAvailabilityPercentage,
    renderEquipmentAvailabilityHtml,
    statusEntries,
    validateEquipmentAvailabilityRange,
} from './equipment-availability.js';

const text = {
    unavailable: 'Unavailable',
    availabilityTitle: 'Equipment availability',
    weightedNote: 'Weighted by planned operating minutes.',
    coverageNote: 'Share with a valid result',
    activeEquipment: 'Active equipment',
    calculatedEquipment: 'Calculated equipment',
    coverage: 'Calculated coverage',
    planned: 'Planned operating time',
    downtime: 'Downtime within planned time',
    available: 'Available operating time',
    statusesTitle: 'Calculation status',
    statusCalculated: 'Calculated',
    statusNotConfigured: 'Not configured',
    statusPartiallyConfigured: 'Partially configured',
    statusNoPlannedTime: 'No planned time',
    emptyPortfolio: 'No active equipment to calculate.',
    noCalculated: 'No equipment could be fully calculated for this period.',
    minutes: 'min',
    hours: 'h',
    days: 'd',
};

function payload(overrides = {}) {
    return {
        from: '2026-01-05T00:00:00+00:00',
        to: '2026-01-06T00:00:00+00:00',
        scope: 'active',
        total_active_equipment: 2,
        status_counts: { calculated: 2, not_configured: 0, partially_configured: 0, no_planned_time: 0 },
        calculated_coverage_count: 2,
        calculated_coverage_percentage: 100,
        total_planned_minutes: 660,
        total_downtime_within_planned_minutes: 90,
        total_available_minutes: 570,
        availability_percentage: 86.36,
        ...overrides,
    };
}

const vm = (overrides = {}) => equipmentAvailabilityViewModel(payload(overrides));
const render = (overrides = {}) => renderEquipmentAvailabilityHtml(vm(overrides), text, 'en-US');

test('a valid calculated response renders the server percentage, coverage, totals and statuses', () => {
    const html = render();

    assert.ok(html.includes('86.36%'));
    assert.ok(html.includes('100.00%')); // coverage
    assert.ok(html.includes(text.weightedNote));
    assert.ok(html.includes(text.statusCalculated));
});

test('a legitimate 0% availability is displayed as 0.00%, never as unavailable', () => {
    const html = render({
        total_planned_minutes: 480,
        total_downtime_within_planned_minutes: 480,
        total_available_minutes: 0,
        availability_percentage: 0,
    });

    assert.ok(html.includes('0.00%'));
    assert.ok(!html.includes(text.unavailable));
});

test('a legitimate 100% availability is displayed as 100.00%', () => {
    assert.equal(formatAvailabilityPercentage(100, 'en-US'), '100.00%');
    assert.equal(formatAvailabilityPercentage(0, 'en-US'), '0.00%');
    assert.equal(formatAvailabilityPercentage(null, 'en-US'), null);
    // Coverage is 50% here, so a rendered 100.00% can only be the availability.
    assert.ok(render({
        availability_percentage: 100,
        calculated_coverage_percentage: 50,
        total_downtime_within_planned_minutes: 0,
    }).includes('100.00%'));
});

test('null availability renders the unavailable state, never 0%', () => {
    const html = render({
        total_active_equipment: 2,
        status_counts: { calculated: 1, not_configured: 1, partially_configured: 0, no_planned_time: 0 },
        calculated_coverage_count: 1,
        calculated_coverage_percentage: 50,
        availability_percentage: null,
    });

    assert.ok(html.includes(text.unavailable));
    assert.ok(html.includes('50.00%')); // the real coverage value
    assert.ok(!html.includes('>0.00%<'), 'null availability must not be manufactured into 0%');
});

test('null coverage renders unavailable instead of a fabricated percentage', () => {
    // Non-empty portfolio with a null coverage from the server: the coverage
    // card must show the unavailable state, not a manufactured percentage
    // and not the empty-portfolio message.
    const html = render({ calculated_coverage_percentage: null });

    assert.ok(html.includes(text.coverageNote));
    assert.ok(html.includes(text.unavailable));
    assert.ok(!html.includes(text.emptyPortfolio));
    assert.equal(vm({ calculated_coverage_percentage: null }).coveragePercentage, null);
});

test('status counts map to labelled entries in a fixed order, including zero counts', () => {
    const entries = statusEntries(vm({
        status_counts: { calculated: 3, not_configured: 1, partially_configured: 2, no_planned_time: 0 },
    }), text);

    assert.deepEqual(entries.map((e) => [e.key, e.count]), [
        ['calculated', 3],
        ['not_configured', 1],
        ['partially_configured', 2],
        ['no_planned_time', 0],
    ]);
    assert.deepEqual(entries.map((e) => e.label), [
        text.statusCalculated,
        text.statusNotConfigured,
        text.statusPartiallyConfigured,
        text.statusNoPlannedTime,
    ]);
});

test('durations use the shared minute formatter, not raw minute arithmetic', () => {
    const html = render({
        total_planned_minutes: 3000,
        total_downtime_within_planned_minutes: 90,
        total_available_minutes: 2940,
    });

    assert.ok(html.includes('2d 2h')); // 3000 min = 50h via the shared formatter
    assert.ok(html.includes('1h 30min')); // 90 min
    assert.ok(html.includes('2d 1h')); // 2940 min = 49h
});

test('an empty portfolio renders the empty state without percentages', () => {
    const empty = vm({
        total_active_equipment: 0,
        status_counts: { calculated: 0, not_configured: 0, partially_configured: 0, no_planned_time: 0 },
        calculated_coverage_count: 0,
        calculated_coverage_percentage: null,
        total_planned_minutes: 0,
        total_downtime_within_planned_minutes: 0,
        total_available_minutes: 0,
        availability_percentage: null,
    });

    assert.equal(empty.empty, true);

    const html = renderEquipmentAvailabilityHtml(empty, text, 'en-US');
    assert.ok(html.includes(text.emptyPortfolio));
    assert.ok(!html.includes('%'));
});

test('active equipment with nothing calculated shows unavailable availability and the status distribution', () => {
    const html = render({
        total_active_equipment: 3,
        status_counts: { calculated: 0, not_configured: 2, partially_configured: 1, no_planned_time: 0 },
        calculated_coverage_count: 0,
        calculated_coverage_percentage: 0,
        total_planned_minutes: 0,
        total_downtime_within_planned_minutes: 0,
        total_available_minutes: 0,
        availability_percentage: null,
    });

    assert.ok(html.includes(text.unavailable));
    assert.equal(html.split(text.noCalculated).length - 1, 1, 'the no-calculated explanation appears once');
    assert.ok(html.includes('0.00%'), 'the provided 0% coverage stays visible');
    assert.ok(html.includes(text.statusNotConfigured));
});

test('malformed payloads produce no view model', () => {
    assert.equal(equipmentAvailabilityViewModel(null), null);
    assert.equal(equipmentAvailabilityViewModel({}), null);
    assert.equal(equipmentAvailabilityViewModel(payload({ status_counts: undefined })), null);
    assert.equal(equipmentAvailabilityViewModel(payload({ availability_percentage: '86.36' })), null);
    assert.equal(equipmentAvailabilityViewModel(payload({ total_active_equipment: -1 })), null);
    assert.equal(equipmentAvailabilityViewModel(payload({ total_planned_minutes: 'many' })), null);
    // null/boolean counts must not be coerced into fabricated numbers.
    assert.equal(equipmentAvailabilityViewModel(payload({ total_active_equipment: null })), null);
    assert.equal(equipmentAvailabilityViewModel(payload({ calculated_coverage_count: true })), null);
    assert.equal(equipmentAvailabilityViewModel(payload({
        status_counts: { calculated: null, not_configured: 0, partially_configured: 0, no_planned_time: 0 },
    })), null);
    // Percentages outside the server contract range are malformed, not clamped.
    assert.equal(equipmentAvailabilityViewModel(payload({ availability_percentage: 150 })), null);
    assert.equal(equipmentAvailabilityViewModel(payload({ calculated_coverage_percentage: -5 })), null);
    assert.equal(
        equipmentAvailabilityViewModel(payload({
            status_counts: { calculated: 1, not_configured: 0, partially_configured: 0 },
        })),
        null,
        'a missing status count is malformed, not zero',
    );
});

test('date ranges require both dates, end after start, and at most 400 days', () => {
    assert.equal(validateEquipmentAvailabilityRange('', '2026-01-06').error, 'required');
    assert.equal(validateEquipmentAvailabilityRange('2026-01-05', '').error, 'required');
    assert.equal(validateEquipmentAvailabilityRange('2026-02-30', '2026-03-01').error, 'required');
    assert.equal(validateEquipmentAvailabilityRange('not-a-date', '2026-01-06').error, 'required');
    assert.equal(validateEquipmentAvailabilityRange('2026-01-06', '2026-01-05').error, 'order');
    assert.equal(validateEquipmentAvailabilityRange('2026-01-05', '2026-01-05').error, 'order');
    assert.equal(validateEquipmentAvailabilityRange('2026-01-01', '2027-02-06').error, 'tooLarge');
    assert.equal(validateEquipmentAvailabilityRange('2026-01-01', '2027-02-05').ok, true); // exactly 400 days
    assert.equal(validateEquipmentAvailabilityRange('2026-01-05', '2026-01-06').ok, true);
    assert.equal(validateEquipmentAvailabilityRange('', '2026-01-06').field, 'from');
    assert.equal(validateEquipmentAvailabilityRange('2026-01-05', '').field, 'to');
    assert.equal(validateEquipmentAvailabilityRange('2026-01-06', '2026-01-05').field, 'to');
});

test('the default range is the last 30 completed calendar days (end exclusive)', () => {
    assert.deepEqual(
        defaultEquipmentAvailabilityRange(new Date(2026, 0, 31)),
        { from: '2026-01-01', to: '2026-01-31' },
    );
    assert.deepEqual(
        defaultEquipmentAvailabilityRange(new Date(2026, 2, 1)),
        { from: '2026-01-30', to: '2026-03-01' },
    );
});

test('the request URL targets only the portfolio endpoint with the selected range unchanged', () => {
    assert.equal(
        buildEquipmentAvailabilityUrl('2026-01-05', '2026-01-06'),
        '/api/analytics/equipment-availability?from=2026-01-05&to=2026-01-06',
    );
});

test('HTTP and network failures surface as errors without a view model', async () => {
    const httpLoader = createEquipmentAvailabilityLoader(async () => ({ ok: false, status: 500, json: async () => ({}) }));
    assert.deepEqual(await httpLoader.load('2026-01-05', '2026-01-06'), { ok: false, status: 500, message: null });

    const networkLoader = createEquipmentAvailabilityLoader(async () => { throw new TypeError('Failed to fetch'); });
    assert.deepEqual(await networkLoader.load('2026-01-05', '2026-01-06'), { ok: false, status: 0 });

    const malformedLoader = createEquipmentAvailabilityLoader(async () => ({
        ok: true,
        status: 200,
        json: async () => { throw new SyntaxError('Unexpected token'); },
    }));
    assert.deepEqual(await malformedLoader.load('2026-01-05', '2026-01-06'), { ok: false, status: 'invalid' });

    const validationLoader = createEquipmentAvailabilityLoader(async () => ({
        ok: false,
        status: 422,
        json: async () => ({ errors: { to: ['The date range cannot exceed 400 days.'] } }),
    }));
    assert.deepEqual(
        await validationLoader.load('2026-01-01', '2027-06-01'),
        { ok: false, status: 422, message: 'The date range cannot exceed 400 days.' },
    );
});

test('a successful load returns the validated view model', async () => {
    const loader = createEquipmentAvailabilityLoader(async () => ({
        ok: true,
        status: 200,
        json: async () => payload(),
    }));

    const result = await loader.load('2026-01-05', '2026-01-06');
    assert.equal(result.ok, true);
    assert.equal(result.viewModel.availabilityPercentage, 86.36);
});

test('a new load aborts the previous one and stale responses cannot overwrite newer selections', async () => {
    const pending = [];
    const signals = [];
    const loader = createEquipmentAvailabilityLoader((url, options) => {
        signals.push(options.signal);
        return new Promise((resolve) => pending.push({ url, resolve }));
    });

    const first = loader.load('2026-01-01', '2026-01-02');
    const second = loader.load('2026-02-01', '2026-02-02');

    assert.equal(signals[0].aborted, true, 'starting a new load aborts the previous request');

    // The second (newer) response lands first...
    pending[1].resolve({ ok: true, status: 200, json: async () => payload({ availability_percentage: 50 }) });
    const secondResult = await second;
    assert.equal(secondResult.ok, true);
    assert.equal(secondResult.viewModel.availabilityPercentage, 50);

    // ...then the older response arrives late and must be ignored as stale.
    pending[0].resolve({ ok: true, status: 200, json: async () => payload({ availability_percentage: 10 }) });
    assert.deepEqual(await first, { stale: true });
});

test('a superseded error response resolves as stale instead of surfacing an error', async () => {
    let resolveErrorBody;
    const errorBody = new Promise((resolve) => { resolveErrorBody = resolve; });
    let call = 0;
    const loader = createEquipmentAvailabilityLoader(async () => {
        call++;
        if (call === 1) {
            return { ok: false, status: 422, json: () => errorBody };
        }
        return { ok: true, status: 200, json: async () => payload() };
    });

    const first = loader.load('2026-01-01', '2026-01-02');
    const second = loader.load('2026-02-01', '2026-02-02');
    assert.equal((await second).ok, true);

    // The older request's error body only arrives now: it must stay stale.
    resolveErrorBody({ errors: { to: ['The date range cannot exceed 400 days.'] } });
    assert.deepEqual(await first, { stale: true });
});

test('error bodies with string (non-array) values still yield their message', async () => {
    const loader = createEquipmentAvailabilityLoader(async () => ({
        ok: false,
        status: 422,
        json: async () => ({ errors: { to: 'The date range cannot exceed 400 days.' } }),
    }));

    assert.deepEqual(
        await loader.load('2026-01-01', '2027-06-01'),
        { ok: false, status: 422, message: 'The date range cannot exceed 400 days.' },
    );
});

test('rendered user-facing values are escaped', () => {
    const hostile = { ...text, weightedNote: '<img src=x onerror=alert(1)>' };
    const html = renderEquipmentAvailabilityHtml(vm(), hostile, 'en-US');

    assert.ok(!html.includes('<img'));
    assert.ok(html.includes('&lt;img'));
});
