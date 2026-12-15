/**
 * Operating schedule preview of the equipment detail page.
 *
 * The resolver result comes from the server: this module only renders it and
 * never calculates planned operating minutes.
 */

import { escapeHtml } from '../utils/escape.js';

const translations = () => window.SGM_UI_I18N || {};

export function buildAssignmentPayload(calendarId, effectiveFrom) {
    return {
        operating_calendar_id: Number(calendarId),
        effective_from: String(effectiveFrom || ''),
    };
}

const AVAILABILITY_STATUSES = new Set(['calculated', 'not_configured', 'partially_configured', 'no_planned_time']);

function nonNegativeMinutes(value) {
    const minutes = Number(value);

    return Number.isFinite(minutes) ? Math.max(0, minutes) : 0;
}

export function availabilityViewModel(data) {
    const source = data && typeof data === 'object' ? data : {};
    const status = AVAILABILITY_STATUSES.has(source.availability_status) ? source.availability_status : 'unknown';
    const rawPercentage = source.availability_percentage;
    const percentage = status === 'calculated' && typeof rawPercentage === 'number' && Number.isFinite(rawPercentage)
        ? rawPercentage
        : null;

    return {
        status,
        showPercentage: status === 'calculated' && percentage !== null,
        percentage,
        plannedMinutes: nonNegativeMinutes(source.planned_minutes),
        downtimeMinutes: nonNegativeMinutes(source.downtime_within_planned_minutes),
        availableMinutes: nonNegativeMinutes(source.available_minutes),
        plannedIntervals: Array.isArray(source.planned_intervals) ? source.planned_intervals : [],
        unconfiguredIntervals: Array.isArray(source.unconfigured_intervals) ? source.unconfigured_intervals : [],
    };
}

export function formatAvailabilityPercentage(value, locale) {
    if (typeof value !== 'number' || !Number.isFinite(value)) {
        return null;
    }

    return `${new Intl.NumberFormat(locale || 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value)}%`;
}

export function formatMinutes(value, locale) {
    const minutes = Number(value);

    return new Intl.NumberFormat(locale || 'en-US', { maximumFractionDigits: 0 }).format(Number.isFinite(minutes) ? minutes : 0);
}

/**
 * Formats an interval timestamp for display.
 *
 * The resolver always returns UTC. The calendar timezone is only applied when
 * the timestamp belongs to the current assignment's effective range - a preview
 * may span assignments in different timezones. Anything else is shown
 * explicitly as UTC instead of a misleading local time.
 *
 * @param {string} iso
 * @param {{timezone?: string|null, effectiveFrom?: string|null, effectiveTo?: string|null, locale?: string}} context
 */
export function formatIntervalTimestamp(iso, context = {}) {
    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return String(iso);
    }

    const utc = `${date.toISOString().slice(0, 16).replace('T', ' ')} UTC`;
    const { timezone = null, effectiveFrom = null, effectiveTo = null, locale = 'en-US' } = context;
    const day = String(iso).slice(0, 10);
    const inRange = Boolean(timezone)
        && (!effectiveFrom || day >= effectiveFrom)
        && (!effectiveTo || day <= effectiveTo);

    if (!inRange) {
        return utc;
    }

    try {
        const formatted = new Intl.DateTimeFormat(locale, {
            timeZone: timezone,
            dateStyle: 'short',
            timeStyle: 'short',
        }).format(date);

        return `${formatted} ${timezone}`;
    } catch (e) {
        return utc;
    }
}

function previewContext(root) {
    return {
        timezone: root.dataset.timezone || null,
        effectiveFrom: root.dataset.effectiveFrom || null,
        effectiveTo: root.dataset.effectiveTo || null,
        locale: document.documentElement.lang || 'en-US',
    };
}

export function initOperatingSchedule() {
    const root = document.getElementById('operatingSchedule');
    const form = document.getElementById('operatingSchedulePreviewForm');

    if (!root || !form) return;

    const feedback = () => document.getElementById('operatingPreviewFeedback');
    const result = () => document.getElementById('operatingPreviewResult');
    const availabilityResult = () => document.getElementById('operatingAvailabilityResult');
    const clearResults = () => {
        if (result()) result().innerHTML = '';
        if (availabilityResult()) availabilityResult().innerHTML = '';
    };
    const submit = document.getElementById('operatingPreviewSubmit');

    const assignForm = document.getElementById('operatingCalendarAssignForm');
    if (assignForm && !assignForm.dataset.bound) {
        assignForm.dataset.bound = '1';
        assignForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            await submitAssignment(root, assignForm);
        });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const from = document.getElementById('operatingPreviewFrom')?.value;
        const to = document.getElementById('operatingPreviewTo')?.value;

        if (!from || !to) {
            if (feedback()) feedback().textContent = translations().genericError || 'An error occurred.';
            clearResults();
            return;
        }

        if (submit) submit.disabled = true;

        try {
            const url = root.dataset.urlAvailability || root.dataset.urlPreview;
            const response = await fetch(`${url}?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                const firstError = Object.values(data.errors || {})?.[0]?.[0];
                if (feedback()) {
                    feedback().textContent = firstError || data.message || translations().genericError || 'An error occurred.';
                    feedback().className = 'self-end text-xs font-medium text-danger';
                }
                clearResults();
                return;
            }

            if (feedback()) {
                feedback().textContent = '';
                feedback().className = 'self-end text-xs font-medium';
            }

            render(root, data);
        } catch (e) {
            if (feedback()) {
                feedback().textContent = translations().offlineMode || 'No connection to the server.';
                feedback().className = 'self-end text-xs font-medium text-danger';
            }
            clearResults();
        } finally {
            if (submit) submit.disabled = false;
        }
    });
}

async function submitAssignment(root, form) {
    const url = root.dataset.urlAssign;
    const button = document.getElementById('operatingCalendarAssignSubmit');
    const feedback = document.getElementById('operatingCalendarAssignFeedback');
    const calendarId = document.getElementById('operatingCalendarId')?.value;
    const effectiveFrom = document.getElementById('operatingCalendarEffectiveFrom')?.value;
    const text = translations();

    if (!url || !calendarId || !effectiveFrom) {
        if (feedback) {
            feedback.textContent = text.assignCalendarRequired || text.genericError || 'An error occurred.';
            feedback.className = 'text-xs font-medium text-danger md:col-span-4';
        }
        return;
    }

    if (button) button.disabled = true;
    if (feedback) {
        feedback.textContent = text.saving || 'Saving...';
        feedback.className = 'text-xs font-medium text-[var(--text-soft)] md:col-span-4';
    }

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                ...(localStorage.getItem('auth_token') ? { 'X-Auth-Token': localStorage.getItem('auth_token') } : {}),
            },
            body: JSON.stringify(buildAssignmentPayload(calendarId, effectiveFrom)),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstError = Object.values(data.errors || {})?.[0]?.[0];
            if (feedback) {
                feedback.textContent = firstError || data.message || text.genericError || 'An error occurred.';
                feedback.className = 'text-xs font-medium text-danger md:col-span-4';
            }
            return;
        }

        if (feedback) {
            feedback.textContent = data.message || text.assignCalendarSaved || text.savedSuccess || 'Saved successfully!';
            feedback.className = 'text-xs font-medium text-success md:col-span-4';
        }
        window.location.reload();
    } catch (e) {
        if (feedback) {
            feedback.textContent = text.offlineMode || 'No connection to the server.';
            feedback.className = 'text-xs font-medium text-danger md:col-span-4';
        }
    } finally {
        if (button) button.disabled = false;
    }
}

function render(root, data) {
    if (data && typeof data === 'object' && 'availability_status' in data) {
        const vm = availabilityViewModel(data);
        renderPlannedPreview(root, data.configured, vm.plannedMinutes, vm.plannedIntervals, vm.unconfiguredIntervals);
        renderAvailability(root, vm);
        return;
    }

    const availabilityContainer = document.getElementById('operatingAvailabilityResult');
    if (availabilityContainer) availabilityContainer.innerHTML = '';
    renderPlannedPreview(
        root,
        data?.configured,
        Number(data?.minutes) || 0,
        Array.isArray(data?.intervals) ? data.intervals : [],
        Array.isArray(data?.unconfigured_intervals) ? data.unconfigured_intervals : [],
    );
}

function renderPlannedPreview(root, configured, minutes, intervals, gaps) {
    const container = document.getElementById('operatingPreviewResult');
    if (!container) return;

    const text = translations();

    if (!configured) {
        container.innerHTML = `<p class="italic text-[var(--text-soft)]">${escapeHtml(text.operatingNotConfigured || 'Not configured')}</p>`;
        return;
    }

    const context = previewContext(root);
    const label = (interval) => `${formatIntervalTimestamp(interval.start, context)} &rarr; ${formatIntervalTimestamp(interval.end, context)}`;
    const rows = intervals.map((interval) => `<li class="font-mono">${escapeHtml(label(interval))}</li>`).join('');
    const gapRows = gaps.map((gap) => `<li class="font-mono text-warning">${escapeHtml(label(gap))}</li>`).join('');

    container.innerHTML = `
        <div class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)] p-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-soft)]">${escapeHtml(text.plannedOperatingMinutes || 'Planned operating minutes')}</p>
            <p class="mt-1 text-lg font-black text-[var(--text)]">${escapeHtml(String(minutes))} min</p>
        </div>
        <div class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)] p-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-soft)]">${escapeHtml(text.operatingIntervals || 'Operating intervals')}</p>
            <ul class="mt-1 space-y-0.5">${rows || '<li>&mdash;</li>'}</ul>
        </div>
        ${gaps.length ? `<div class="rounded-xl border border-warning/40 bg-warning/5 p-3">
            <p class="text-[10px] font-bold uppercase tracking-wider text-warning">${escapeHtml(text.unconfiguredIntervals || 'Unconfigured intervals')}</p>
            <ul class="mt-1 space-y-0.5">${gapRows}</ul>
        </div>` : ''}
    `;
}

const minuteCell = (label, value, locale) => `
    <div class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)] p-3">
        <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-soft)]">${escapeHtml(label)}</p>
        <p class="mt-1 text-lg font-black text-[var(--text)]">${escapeHtml(formatMinutes(value, locale))} min</p>
    </div>`;

function minuteCells(vm, text, locale) {
    return `<div class="grid gap-2 sm:grid-cols-3">${
        minuteCell(text.plannedOperatingMinutes || 'Planned operating minutes', vm.plannedMinutes, locale)
        + minuteCell(text.downtimeDuringPlannedTime || 'Downtime during planned operating time', vm.downtimeMinutes, locale)
        + minuteCell(text.availableOperatingMinutes || 'Available operating minutes', vm.availableMinutes, locale)
    }</div>`;
}

function renderAvailability(root, vm) {
    const container = document.getElementById('operatingAvailabilityResult');
    if (!container) return;

    const text = translations();
    const locale = document.documentElement.lang || 'en-US';
    const box = (inner) => `<div class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)] p-3">${inner}</div>`;

    if (vm.status === 'calculated' && vm.showPercentage) {
        const percentage = formatAvailabilityPercentage(vm.percentage, locale);
        container.innerHTML = `
            ${box(`
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-soft)]">${escapeHtml(text.equipmentAvailability || 'Equipment availability')}</p>
                        <p class="mt-1 text-xs text-[var(--text-soft)]">${escapeHtml(text.availabilityCalculated || 'Availability calculated')}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-soft)]">${escapeHtml(text.availabilityPercentage || 'Availability')}</p>
                        <p class="text-2xl font-black text-[var(--text)]">${escapeHtml(percentage || '')}</p>
                    </div>
                </div>`)}
            ${minuteCells(vm, text, locale)}
        `;
        return;
    }

    if (vm.status === 'not_configured') {
        container.innerHTML = box(`<p>${escapeHtml(text.availabilityNotConfiguredExplanation || 'No operating calendar covers the selected date range, so availability cannot be calculated.')}</p>`);
        return;
    }

    if (vm.status === 'partially_configured') {
        container.innerHTML = `
            ${box(`<p>${escapeHtml(text.availabilityPartiallyConfiguredExplanation || 'Availability cannot be calculated because the selected range contains periods without an operating calendar. Known values are shown below.')}</p>`)}
            ${minuteCells(vm, text, locale)}
        `;
        return;
    }

    if (vm.status === 'no_planned_time') {
        container.innerHTML = box(`<p>${escapeHtml(text.availabilityNoPlannedTimeExplanation || 'The selected range is fully configured but has no planned operating time, so availability cannot be calculated.')}</p>`);
        return;
    }

    container.innerHTML = '';
}
