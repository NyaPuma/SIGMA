import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    coveragePercent,
    equipmentRowHtml,
    metricText,
    monthlyLeadTimeSeries,
    monthlyMttrSeries,
} from './reliability.js';

const text = { unavailable: 'Unavailable' };

test('a null metric renders as unavailable, never as zero', () => {
    assert.equal(metricText(null, (v) => String(v), text.unavailable), 'Unavailable');
    assert.equal(metricText(undefined, (v) => String(v), text.unavailable), 'Unavailable');
    // A genuine zero stays zero.
    assert.equal(metricText(0, (v) => String(v), text.unavailable), '0');
});

test('coverage percentages need a positive denominator', () => {
    assert.equal(coveragePercent(0, 0), null);
    assert.equal(coveragePercent(3, 0), null);
    assert.equal(coveragePercent(1, 2), 50);
    assert.equal(coveragePercent(5, 2), 100);
    assert.equal(coveragePercent(1, 3), 33.3);
});

test('the equipment row escapes user-controlled values and handles missing data', () => {
    const row = equipmentRowHtml({
        name: '<img src=x onerror=alert(1)>',
        asset_tag: '"><script>alert(2)</script>',
        failures: 3,
        intervals: 0,
        mtbf: null,
        coverage_percent: 0,
        last_failure_at: null,
    }, text);

    assert.ok(!row.includes('<img'));
    assert.ok(!row.includes('<script>'));
    assert.ok(row.includes('&lt;img'));
    assert.ok(row.includes('Unavailable'));
    assert.ok(row.includes('0%'));
    assert.ok(!row.includes('null'));
});

test('a missing asset tag renders a placeholder and a valid MTBF renders hours', () => {
    const row = equipmentRowHtml({ name: 'Pump', asset_tag: null, failures: 2, intervals: 1, mtbf: 550, coverage_percent: 50 }, text);

    assert.ok(row.includes('&mdash;'));
    assert.ok(row.includes('550'));
    assert.ok(row.includes(' h'));
});

test('MTTR and lead time use their own API series', () => {
    const data = {
        monthly_mttr: { labels: ['2026-11'], data: [40] },
        monthly_resolution_lead_time: { labels: ['2026-11'], data: [20280] },
    };

    assert.deepEqual(monthlyMttrSeries(data).data, [40]);
    assert.deepEqual(monthlyLeadTimeSeries(data).data, [20280]);
});
