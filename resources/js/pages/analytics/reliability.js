/**
 * Reliability section: KPI cards and the per-equipment table.
 *
 * Pure helpers so they can be tested without a DOM. Every dynamic value is
 * escaped before it reaches innerHTML.
 */

import { escapeHtml } from '../../utils/escape.js';

/**
 * Locale-independent number formatting for the reliability values: the module
 * stays importable outside the browser (tests) while the page's own locale
 * formatters are used elsewhere.
 */
function formatNumber(value) {
    const number = Number(value);

    return Number.isFinite(number)
        ? new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(number)
        : String(value);
}

export function translations() {
    const configured = window.SGM_ANALYTICS_I18N || {};

    return {
        mtbf: configured.mtbf || 'MTBF',
        mcbf: configured.mcbf || 'MCBF',
        leadTime: configured.resolutionLeadTime || 'Resolution lead time',
        unavailable: configured.unavailable || 'Unavailable',
        intervals: configured.intervals || 'intervals',
        samples: configured.samples || 'samples',
        failures: configured.failures || 'Failures',
        coverage: configured.measurementCoverage || 'Measurement coverage',
        reliability: configured.reliability || 'Reliability',
    };
}

/**
 * A missing measurement is "unavailable", never zero.
 */
export function metricText(value, format, unavailable) {
    if (value === null || value === undefined || value === '') {
        return unavailable;
    }

    return format(value);
}

export function coveragePercent(withSnapshot, total) {
    const denominator = Number(total);
    const numerator = Number(withSnapshot);

    if (!Number.isFinite(denominator) || denominator <= 0 || !Number.isFinite(numerator)) {
        return null;
    }

    return Math.round(Math.min(100, (numerator / denominator) * 100) * 10) / 10;
}

/**
 * One table row. `row.name` and `row.asset_tag` are user-controlled data.
 */
export function equipmentRowHtml(row, text) {
    const name = escapeHtml(String(row.name ?? ''));
    const assetTag = row.asset_tag ? escapeHtml(String(row.asset_tag)) : '&mdash;';
    const mtbf = row.mtbf === null || row.mtbf === undefined
        ? `<span class="italic text-(--text-soft)">${escapeHtml(text.unavailable)}</span>`
        : `${escapeHtml(formatNumber(row.mtbf))} h`;
    const coverage = row.coverage_percent === null || row.coverage_percent === undefined
        ? '&mdash;'
        : `${escapeHtml(String(row.coverage_percent))}%`;
    const lastFailure = row.last_failure_at ? escapeHtml(String(row.last_failure_at).slice(0, 10)) : '&mdash;';

    return `<tr class="border-b border-(--border)/60">
        <td class="px-3 py-2 font-semibold text-(--text)">${name}</td>
        <td class="px-3 py-2 font-mono text-(--text-soft)">${assetTag}</td>
        <td class="px-3 py-2 text-right">${escapeHtml(String(row.failures ?? 0))}</td>
        <td class="px-3 py-2 text-right">${escapeHtml(String(row.intervals ?? 0))}</td>
        <td class="px-3 py-2 text-right font-mono">${mtbf}</td>
        <td class="px-3 py-2 text-right">${coverage}</td>
        <td class="px-3 py-2 text-right font-mono text-(--text-soft)">${lastFailure}</td>
    </tr>`;
}

/** Monthly repair-effort series (MTTR), never the lead-time series. */
export function monthlyMttrSeries(data) {
    const series = data?.monthly_mttr || {};

    return { labels: series.labels || [], data: series.data || [] };
}

/** Monthly resolution lead-time series, separate from MTTR. */
export function monthlyLeadTimeSeries(data) {
    const series = data?.monthly_resolution_lead_time || {};

    return { labels: series.labels || [], data: series.data || [] };
}
