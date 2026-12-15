/**
 * Portfolio equipment availability section of the Analytics dashboard.
 *
 * Consumes the Phase 25 aggregation endpoint only: every figure rendered
 * here is server-calculated (this module never averages percentages or
 * derives totals), loaded once with the default range and afterwards only
 * on explicit user submission — never on dashboard polling/realtime
 * refreshes. The pure helpers stay DOM-free so they can be unit-tested in
 * Node; window access happens only inside functions.
 */

import { escapeHtml } from '../../utils/escape.js';
import { formatMinutes } from '../../utils/duration.js';
import { authHeader } from '../../utils/api.js';

export const EQUIPMENT_AVAILABILITY_ENDPOINT = '/api/analytics/equipment-availability';

const MAX_RANGE_DAYS = 400;

const STATUS_KEYS = ['calculated', 'not_configured', 'partially_configured', 'no_planned_time'];

function translations() {
    const configured = (typeof window !== 'undefined' && window.SGM_ANALYTICS_I18N) || {};

    return {
        unavailable: configured.unavailable || 'Unavailable',
        minutes: configured.minutes || 'min',
        hours: configured.hours || 'h',
        days: configured.days || 'd',
        weightedNote: configured.equipmentAvailabilityWeightedNote || 'Weighted by planned operating minutes; totals include only calculated equipment.',
        activeEquipment: configured.equipmentAvailabilityActiveEquipment || 'Active equipment',
        calculatedEquipment: configured.equipmentAvailabilityCalculatedEquipment || 'Calculated equipment',
        coverage: configured.equipmentAvailabilityCoverage || 'Calculated coverage',
        coverageNote: configured.equipmentAvailabilityCoverageNote || '',
        planned: configured.equipmentAvailabilityPlanned || 'Planned operating time',
        downtime: configured.equipmentAvailabilityDowntime || 'Downtime within planned time',
        available: configured.equipmentAvailabilityAvailable || 'Available operating time',
        statusesTitle: configured.equipmentAvailabilityStatusesTitle || 'Calculation status',
        statusCalculated: configured.equipmentAvailabilityStatusCalculated || 'Calculated',
        statusNotConfigured: configured.equipmentAvailabilityStatusNotConfigured || 'Not configured',
        statusPartiallyConfigured: configured.equipmentAvailabilityStatusPartiallyConfigured || 'Partially configured',
        statusNoPlannedTime: configured.equipmentAvailabilityStatusNoPlannedTime || 'No planned time',
        emptyPortfolio: configured.equipmentAvailabilityEmptyPortfolio || 'No active equipment to calculate.',
        noCalculated: configured.equipmentAvailabilityNoCalculated || 'No equipment could be fully calculated for this period.',
        rankingTitle: configured.equipmentAvailabilityRankingTitle || 'Lowest Availability Equipment',
        rankingDescription: configured.equipmentAvailabilityRankingDescription || 'Equipment with the lowest fully calculated availability during the selected date range.',
        rankingRank: configured.equipmentAvailabilityRankingRank || 'Rank',
        rankingEquipment: configured.equipmentAvailabilityRankingEquipment || 'Equipment',
        rankingSerial: configured.equipmentAvailabilityRankingSerial || 'Serial number',
        rankingAvailability: configured.equipmentAvailabilityRankingAvailability || 'Availability',
        rankingPlanned: configured.equipmentAvailabilityRankingPlanned || 'Planned',
        rankingDowntime: configured.equipmentAvailabilityRankingDowntime || 'Downtime',
        rankingAvailable: configured.equipmentAvailabilityRankingAvailable || 'Available',
        rankingEmpty: configured.equipmentAvailabilityRankingEmpty || 'No equipment could be ranked for the selected period.',
        rankingView: configured.equipmentAvailabilityRankingView || 'View {name} ({serial})',
        loading: configured.equipmentAvailabilityLoading || 'Calculating availability…',
        loadError: configured.equipmentAvailabilityLoadError || 'Could not load equipment availability. Please try again.',
        invalidRange: configured.equipmentAvailabilityInvalidRange || 'Select a valid date range.',
        rangeLabel: configured.equipmentAvailabilityRange || 'From {from} to {to} (end exclusive)',
        availabilityTitle: configured.equipmentAvailabilityTitle || 'Equipment availability',
    };
}

/**
 * Builds the request URL with the selected [from, to) range unchanged.
 */
export function buildEquipmentAvailabilityUrl(from, to) {
    const params = new URLSearchParams({ from: String(from ?? ''), to: String(to ?? '') });

    return `${EQUIPMENT_AVAILABILITY_ENDPOINT}?${params.toString()}`;
}

function parseDateOnly(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return null;
    }

    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));

    // Reject overflow dates such as 2026-02-30 rolling into March.
    if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) {
        return null;
    }

    return date;
}

/**
 * Client-side mirror of the endpoint validation (the server stays
 * authoritative): both dates required, end strictly after start, and the
 * [from, to) span at most 400 days.
 *
 * @return {{ok: true, from: string, to: string} | {ok: false, error: 'required'|'order'|'tooLarge', field: 'from'|'to'}}
 */
export function validateEquipmentAvailabilityRange(from, to) {
    const fromDate = parseDateOnly(from);
    const toDate = parseDateOnly(to);

    if (!fromDate) {
        return { ok: false, error: 'required', field: 'from' };
    }

    if (!toDate) {
        return { ok: false, error: 'required', field: 'to' };
    }

    const days = Math.round((toDate - fromDate) / 86400000);

    if (days <= 0) {
        return { ok: false, error: 'order', field: 'to' };
    }

    if (days > MAX_RANGE_DAYS) {
        return { ok: false, error: 'tooLarge', field: 'to' };
    }

    return { ok: true, from, to };
}

function toDateOnly(date) {
    const pad = (part) => String(part).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Default range: [today - 30 days, today) — the last 30 completed calendar
 * days in the browser's local timezone, so an incomplete current day never
 * distorts the default result.
 */
export function defaultEquipmentAvailabilityRange(today = new Date()) {
    const start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 30);

    return { from: toDateOnly(start), to: toDateOnly(today) };
}

function toCount(value) {
    // Numbers only: coercing null/booleans would fabricate counts the server
    // never sent (Number(null) === 0), which this contract forbids.
    return typeof value === 'number' && Number.isSafeInteger(value) && value >= 0 ? value : null;
}

function toPercentage(value) {
    if (value === null) {
        return null;
    }

    return typeof value === 'number' && Number.isFinite(value) && value >= 0 && value <= 100 ? value : undefined;
}

const RANKING_LIMIT = 10;

const EQUIPMENT_ID_PLACEHOLDER = '__EQUIPMENT_ID__';

/**
 * Validates one ranking entry against the Phase 27 contract. The server
 * stays authoritative for eligibility and order: entries are mapped in
 * received order, never re-sorted or recalculated, and any shape deviation
 * (null percentage included — ranked equipment is always `calculated`)
 * rejects the whole payload instead of manufacturing fallback data.
 */
function toRankingEntry(value, index, seenIds) {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return null;
    }

    const percentage = toPercentage(value.availability_percentage);
    const plannedMinutes = toCount(value.planned_minutes);
    const downtimeMinutes = toCount(value.downtime_within_planned_minutes);
    const availableMinutes = toCount(value.available_minutes);

    if (
        value.rank !== index + 1
        || !Number.isSafeInteger(value.equipment_id)
        || value.equipment_id <= 0
        || seenIds.has(value.equipment_id)
        || typeof value.name !== 'string'
        || value.name.trim() === ''
        || !(value.serial === null || typeof value.serial === 'string')
        || percentage === null
        || percentage === undefined
        || plannedMinutes === null
        || downtimeMinutes === null
        || availableMinutes === null
    ) {
        return null;
    }

    seenIds.add(value.equipment_id);

    return {
        rank: value.rank,
        equipmentId: value.equipment_id,
        name: value.name,
        serial: value.serial,
        availabilityPercentage: percentage,
        plannedMinutes,
        downtimeWithinPlannedMinutes: downtimeMinutes,
        availableMinutes,
    };
}

function toRanking(value) {
    if (!Array.isArray(value) || value.length > RANKING_LIMIT) {
        return null;
    }

    const seenIds = new Set();
    const entries = value.map((entry, index) => toRankingEntry(entry, index, seenIds));

    return entries.some((entry) => entry === null) ? null : entries;
}

/**
 * Validates the Phase 25 payload and maps it to a view model. Returns null
 * for any malformed shape: a missing status count or a string percentage
 * must become an error state, never a fabricated number. Legitimate null
 * percentages (no denominator / empty portfolio) are preserved as null.
 */
export function equipmentAvailabilityViewModel(data) {
    if (!data || typeof data !== 'object') {
        return null;
    }

    const counts = data.status_counts;
    if (!counts || typeof counts !== 'object') {
        return null;
    }

    const statusCounts = {};
    for (const key of STATUS_KEYS) {
        const count = toCount(counts[key]);
        if (count === null) {
            return null;
        }
        statusCounts[key] = count;
    }

    const totalActiveEquipment = toCount(data.total_active_equipment);
    const calculatedCoverageCount = toCount(data.calculated_coverage_count);
    const totalPlannedMinutes = toCount(data.total_planned_minutes);
    const totalDowntimeMinutes = toCount(data.total_downtime_within_planned_minutes);
    const totalAvailableMinutes = toCount(data.total_available_minutes);
    const availabilityPercentage = toPercentage(data.availability_percentage);
    const coveragePercentage = toPercentage(data.calculated_coverage_percentage);

    const lowestAvailabilityEquipment = toRanking(data.lowest_availability_equipment);

    if (
        totalActiveEquipment === null
        || calculatedCoverageCount === null
        || totalPlannedMinutes === null
        || totalDowntimeMinutes === null
        || totalAvailableMinutes === null
        || availabilityPercentage === undefined
        || coveragePercentage === undefined
        || lowestAvailabilityEquipment === null
    ) {
        return null;
    }

    return {
        availabilityPercentage,
        coveragePercentage,
        totalActiveEquipment,
        calculatedCoverageCount,
        totalPlannedMinutes,
        totalDowntimeMinutes,
        totalAvailableMinutes,
        statusCounts,
        lowestAvailabilityEquipment,
        empty: totalActiveEquipment === 0,
    };
}

/**
 * Ordered, labelled status entries for the distribution grid. Zero counts
 * stay in the list: the full distribution makes coverage limits explicit.
 */
export function statusEntries(viewModel, text) {
    const labels = {
        calculated: text.statusCalculated,
        not_configured: text.statusNotConfigured,
        partially_configured: text.statusPartiallyConfigured,
        no_planned_time: text.statusNoPlannedTime,
    };

    return STATUS_KEYS.map((key) => ({
        key,
        label: labels[key],
        count: viewModel.statusCounts[key] ?? 0,
    }));
}

/**
 * Two-decimal percentage in the page locale, mirroring the backend rounding.
 * Null stays null so callers render the unavailable state, never 0%.
 */
export function formatAvailabilityPercentage(value, locale) {
    if (typeof value !== 'number' || !Number.isFinite(value)) {
        return null;
    }

    return `${new Intl.NumberFormat(locale || 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value)}%`;
}

function formatCount(value, locale) {
    return new Intl.NumberFormat(locale || 'en-US', { maximumFractionDigits: 0 }).format(value);
}

const card = (label, value, note = '') => `
    <div class="rounded-2xl border border-(--border) bg-(--surface-2) p-4">
        <p class="text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">${escapeHtml(label)}</p>
        <p class="mt-1 text-xl font-black text-(--text)">${escapeHtml(value)}</p>
        ${note ? `<p class="mt-1 text-xs text-(--text-soft)">${escapeHtml(note)}</p>` : ''}
    </div>`;

/**
 * Builds the equipment detail href from the Blade-generated route template
 * (named route `ui.equipments.show`). Only a positive safe integer id may
 * replace the explicit placeholder; anything else renders the name as plain
 * text instead of a fabricated URL.
 */
function equipmentHref(template, equipmentId) {
    if (
        typeof template !== 'string'
        || !template.endsWith(`/ui/equipments/${EQUIPMENT_ID_PLACEHOLDER}`)
        || !Number.isSafeInteger(equipmentId)
        || equipmentId <= 0
    ) {
        return null;
    }

    return template.replace(EQUIPMENT_ID_PLACEHOLDER, String(equipmentId));
}

function rankingSection(viewModel, text, locale, durations, equipmentUrlTemplate) {
    const heading = `
        <h3 id="equipment-availability-ranking-title" class="mt-6 text-xs font-black uppercase tracking-wider text-(--text)">${escapeHtml(text.rankingTitle)}</h3>
        <p id="equipment-availability-ranking-description" class="mt-1 text-xs text-(--text-soft)">${escapeHtml(text.rankingDescription)}</p>`;

    const entries = viewModel.lowestAvailabilityEquipment ?? [];

    if (entries.length === 0) {
        return `${heading}
        <p class="mt-3 text-sm italic text-(--text-soft)">${escapeHtml(text.rankingEmpty)}</p>`;
    }

    const headerCell = (label, align) => `<th scope="col" class="whitespace-nowrap px-3 py-2 ${align}">${escapeHtml(label)}</th>`;
    const rows = entries.map((entry) => {
        const href = equipmentHref(equipmentUrlTemplate, entry.equipmentId);
        const serialLabel = entry.serial ? entry.serial : text.unavailable;
        const name = href
            ? `<a href="${escapeHtml(href)}" class="font-bold text-(--text) underline underline-offset-2" aria-label="${escapeHtml(text.rankingView.replace(/\{(name|serial)\}/g, (match, key) => (key === 'name' ? entry.name : serialLabel)))}">${escapeHtml(entry.name)}</a>`
            : `<span class="font-semibold text-(--text)">${escapeHtml(entry.name)}</span>`;

        return `
            <tr class="border-t border-(--border)/60">
                <th scope="row" class="px-3 py-2 text-start font-black text-(--text)">${escapeHtml(formatCount(entry.rank, locale))}</th>
                <td class="break-words px-3 py-2">${name}</td>
                <td class="break-words px-3 py-2 font-mono text-(--text-soft)">${escapeHtml(serialLabel)}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right font-black tabular-nums text-(--text)">${escapeHtml(formatAvailabilityPercentage(entry.availabilityPercentage, locale) ?? text.unavailable)}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-(--text)">${escapeHtml(formatMinutes(entry.plannedMinutes, durations))}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-(--text)">${escapeHtml(formatMinutes(entry.downtimeWithinPlannedMinutes, durations))}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-(--text)">${escapeHtml(formatMinutes(entry.availableMinutes, durations))}</td>
            </tr>`;
    }).join('');

    return `${heading}
        <div class="mt-3 overflow-x-auto rounded-xl border border-(--border)" tabindex="0" role="region" aria-labelledby="equipment-availability-ranking-title">
            <table class="min-w-full text-xs" aria-describedby="equipment-availability-ranking-description">
                <thead class="border-b border-(--border) bg-(--surface-2) text-[10px] uppercase tracking-wider text-(--text-soft)">
                    <tr>
                        ${headerCell(text.rankingRank, 'text-start')}
                        ${headerCell(text.rankingEquipment, 'text-start')}
                        ${headerCell(text.rankingSerial, 'text-start')}
                        ${headerCell(text.rankingAvailability, 'text-right')}
                        ${headerCell(text.rankingPlanned, 'text-right')}
                        ${headerCell(text.rankingDowntime, 'text-right')}
                        ${headerCell(text.rankingAvailable, 'text-right')}
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        </div>`;
}

/**
 * Renders the successful-response markup. Percentages come straight from
 * the server: null is the unavailable state (text), a real 0 is "0.00%".
 */
export function renderEquipmentAvailabilityHtml(viewModel, text, locale, equipmentUrlTemplate = null) {
    if (viewModel.empty) {
        return `<p class="text-sm italic text-(--text-soft)">${escapeHtml(text.emptyPortfolio)}</p>`;
    }

    const percentage = formatAvailabilityPercentage(viewModel.availabilityPercentage, locale);
    const coverage = formatAvailabilityPercentage(viewModel.coveragePercentage, locale);
    const durations = { minutes: text.minutes, hours: text.hours, days: text.days };
    const primary = percentage ?? escapeHtml(text.unavailable);
    const statuses = statusEntries(viewModel, text)
        .map((entry) => `
            <div class="rounded-xl border border-(--border) bg-(--surface-2) px-3 py-2">
                <dt class="text-[10px] font-bold uppercase tracking-wider text-(--text-soft)">${escapeHtml(entry.label)}</dt>
                <dd class="mt-0.5 text-lg font-black text-(--text)">${escapeHtml(formatCount(entry.count, locale))}</dd>
            </div>`)
        .join('');

    return `
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            ${card(text.availabilityTitle, primary, percentage === null ? text.noCalculated : text.weightedNote)}
            ${card(text.coverage, coverage ?? text.unavailable, text.coverageNote)}
            ${card(text.calculatedEquipment, formatCount(viewModel.calculatedCoverageCount, locale))}
            ${card(text.activeEquipment, formatCount(viewModel.totalActiveEquipment, locale))}
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            ${card(text.planned, formatMinutes(viewModel.totalPlannedMinutes, durations))}
            ${card(text.downtime, formatMinutes(viewModel.totalDowntimeMinutes, durations))}
            ${card(text.available, formatMinutes(viewModel.totalAvailableMinutes, durations))}
        </div>
        <h3 class="mt-6 text-xs font-black uppercase tracking-wider text-(--text)">${escapeHtml(text.statusesTitle)}</h3>
        <dl class="mt-3 grid grid-cols-2 gap-3 xl:grid-cols-4">${statuses}</dl>
        ${rankingSection(viewModel, text, locale, durations, equipmentUrlTemplate)}`;
}

/**
 * Request lifecycle with an AbortController + sequence guard: starting a
 * new load aborts the previous request, and a late response from an older
 * selection resolves as `{ stale: true }` instead of overwriting newer
 * results. Concurrent submissions therefore cannot race.
 */
export function createEquipmentAvailabilityLoader(fetchImpl) {
    let controller = null;
    let sequence = 0;

    return {
        /** Aborts any in-flight request; its load resolves as stale. */
        cancel() {
            sequence++;
            controller?.abort();
            controller = null;
        },
        async load(from, to) {
            const mine = ++sequence;
            controller?.abort();
            controller = typeof AbortController !== 'undefined' ? new AbortController() : null;

            try {
                const response = await fetchImpl(buildEquipmentAvailabilityUrl(from, to), {
                    signal: controller?.signal,
                });

                if (mine !== sequence) {
                    return { stale: true };
                }

                if (!response.ok) {
                    // Surface the server's first validation message when present
                    // (e.g. the 400-day limit); DOM feedback uses textContent.
                    const body = await response.json().catch(() => null);

                    if (mine !== sequence) {
                        return { stale: true };
                    }

                    const firstError = body?.errors && typeof body.errors === 'object'
                        ? Object.values(body.errors)[0]
                        : null;
                    const message = Array.isArray(firstError) ? firstError[0] : firstError;

                    return { ok: false, status: response.status, message: typeof message === 'string' && message !== '' ? message : null };
                }

                const data = await response.json().catch(() => null);

                if (mine !== sequence) {
                    return { stale: true };
                }

                const viewModel = equipmentAvailabilityViewModel(data);

                return viewModel ? { ok: true, viewModel } : { ok: false, status: 'invalid' };
            } catch (error) {
                if (mine !== sequence || error?.name === 'AbortError') {
                    return { stale: true };
                }

                return { ok: false, status: 0 };
            }
        },
    };
}

function browserFetch(url, options = {}) {
    return fetch(url, {
        method: 'GET',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...authHeader(),
        },
        credentials: 'same-origin',
        ...options,
    });
}

function skeletonHtml() {
    // Mirrors the server-rendered placeholder in analytics.blade.php so the
    // first paint and the JS-driven refresh do not reflow differently.
    return `
        <div aria-hidden="true">
            <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                ${'<div class="h-28 animate-pulse rounded-3xl bg-(--surface-2)"></div>'.repeat(4)}
            </div>
        </div>`;
}

/**
 * Wires the section: initial load with the input defaults, then reloads
 * only on explicit submit. Failures clear the result area (no stale values
 * under a new range) and never touch the rest of the dashboard.
 */
export function initEquipmentAvailability() {
    const root = document.getElementById('equipmentAvailability');
    const form = document.getElementById('equipmentAvailabilityForm');
    const result = document.getElementById('equipmentAvailabilityResult');
    const feedback = document.getElementById('equipmentAvailabilityFeedback');
    const errorFeedback = document.getElementById('equipmentAvailabilityError');
    const submit = document.getElementById('equipmentAvailabilitySubmit');
    const fromInput = document.getElementById('equipmentAvailabilityFrom');
    const toInput = document.getElementById('equipmentAvailabilityTo');

    if (!root || !form || !result || !fromInput || !toInput || root.dataset.bound) {
        return;
    }
    root.dataset.bound = '1';

    const text = translations();
    const locale = document.documentElement.lang || 'en-US';
    const equipmentUrlTemplate = root.dataset.equipmentUrlTemplate || null;
    const loader = createEquipmentAvailabilityLoader(browserFetch);

    // Every load bumps this generation: outcomes from older generations are
    // ignored entirely (feedback, skeleton, button state) so a superseded
    // request can never clobber the selection the user picked last.
    let generation = 0;

    const setStatus = (message) => {
        if (feedback) feedback.textContent = message;
    };

    const setError = (message) => {
        if (errorFeedback) errorFeedback.textContent = message;
    };

    const setInvalid = (field) => {
        fromInput.setAttribute('aria-invalid', field === 'from' ? 'true' : 'false');
        toInput.setAttribute('aria-invalid', field === 'to' ? 'true' : 'false');
    };

    const clearFieldError = (input) => {
        if (input.getAttribute('aria-invalid') === 'true') {
            input.setAttribute('aria-invalid', 'false');
            setError('');
        }
    };

    const load = async () => {
        const mine = ++generation;

        // Server-rendered defaults are authoritative here: the browser only
        // echoes the selected [from, to) strings, never re-derives them.
        // The JS default range only fills inputs the server left empty.
        if (!fromInput.value || !toInput.value) {
            const defaults = defaultEquipmentAvailabilityRange();
            if (!fromInput.value) fromInput.value = defaults.from;
            if (!toInput.value) toInput.value = defaults.to;
        }

        const validation = validateEquipmentAvailabilityRange(fromInput.value, toInput.value);

        if (!validation.ok) {
            loader.cancel();
            result.innerHTML = '';
            result.removeAttribute('aria-busy');
            setInvalid(validation.field);
            setStatus('');
            setError(text.invalidRange);
            if (submit) submit.disabled = false;
            (validation.field === 'from' ? fromInput : toInput).focus();
            return;
        }

        setInvalid(null);
        setError('');
        if (submit) submit.disabled = true;
        result.innerHTML = skeletonHtml();
        result.setAttribute('aria-busy', 'true');
        setStatus(text.loading);
        const hadFocus = document.activeElement === submit;

        try {
            const outcome = await loader.load(validation.from, validation.to);

            if (mine !== generation || outcome.stale) {
                return;
            }

            if (outcome.ok) {
                result.innerHTML = renderEquipmentAvailabilityHtml(outcome.viewModel, text, locale, equipmentUrlTemplate);
                // The status live region doubles as the selected-range line.
                setStatus(text.rangeLabel
                    .replace('{from}', validation.from)
                    .replace('{to}', validation.to));
            } else {
                result.innerHTML = '';
                setStatus('');
                setError(outcome.message || text.loadError);
            }
        } catch {
            if (mine !== generation) {
                return;
            }
            result.innerHTML = '';
            setStatus('');
            setError(text.loadError);
        } finally {
            if (mine === generation) {
                result.removeAttribute('aria-busy');
                if (submit) submit.disabled = false;
                if (hadFocus && document.activeElement === document.body) {
                    submit.focus({ preventScroll: true });
                }
            }
        }
    };

    fromInput.addEventListener('input', () => clearFieldError(fromInput));
    toInput.addEventListener('input', () => clearFieldError(toInput));

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        void load();
    });

    void load();
}
