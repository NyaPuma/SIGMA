import { renderResultsCount as renderSharedResultsCount, renderResultsFeedback, renderSimplePagination, renderTableEmptyState, renderTableErrorState } from '../../../components/listing/feedback.js';
import { getPlanTableBody, getPagination, getResultsCount } from './dom.js';
import { escapeHtml } from '../../../utils/escape.js';

function translations() {
    const data = document.body?.dataset || {};
    const configured = window.SGM_MAINTENANCE_PLAN_I18N || {};

    return {
        days: configured.days || data.planDays || '',
        usageHours: configured.usageHours || data.planUsageHours || '',
        cycles: configured.cycles || data.planCycles || '',
        active: configured.active || data.planActive || '',
        inactive: configured.inactive || data.planInactive || '',
        parts: configured.parts || data.planParts || '',
        edit: configured.edit || data.planEdit || '',
        delete: configured.delete || data.planDelete || '',
        empty: configured.empty || data.planEmpty || '',
        nextDue: configured.nextDue || data.planNextDue || '',
        history: configured.history || data.planHistory || '',
        overdue: configured.overdue || data.planOverdue || '',
        manualOnly: configured.manualOnly || data.planManualOnly || '',
        noOccurrences: configured.noOccurrences || data.planNoOccurrences || '',
        awaitingBaseline: configured.awaitingBaseline || data.planAwaitingBaseline || '',
    };
}


function renderIntervalLabel(plan) {
    const text = translations();
    const labels = { days: text.days, usage_hours: text.usageHours, cycles: text.cycles };
    const label = labels[plan.interval_type] ?? plan.interval_type_label ?? plan.interval_type;

    return `${plan.interval_value} ${label}`;
}

function renderPlanRow(plan) {
    const partsCount = Array.isArray(plan.parts) ? plan.parts.length : 0;

    return `<tr class="transition-colors duration-150 hover:bg-(--surface-2)/50">
        <td class="px-5 py-4" data-label="Plan">
            <div class="ui-listing-value">
                <div class="font-semibold text-(--text)">${escapeHtml(plan.name)}</div>
                <div class="mt-0.5 text-xs uppercase tracking-wider text-(--text-soft)">${plan.active ? translations().active : translations().inactive}</div>
            </div>
        </td>
        <td class="px-5 py-4 font-semibold text-(--text-soft)" data-label="Equipment">${escapeHtml(plan.equipment?.name ?? `#${plan.equipment_id}`)}</td>
        <td class="px-5 py-4 font-semibold text-(--text-soft)" data-label="Frequency">${escapeHtml(renderIntervalLabel(plan))}</td>
        <td class="px-5 py-4" data-label="Next due">${renderNextDue(plan)}</td>
        <td class="px-5 py-4 font-semibold text-(--text-soft)" data-label="Parts">${partsCount} ${translations().parts}</td>
        <td class="ui-listing-actions px-5 py-4 text-right">
            <div class="inline-flex items-center justify-end gap-1.5">
                <button type="button" data-plan-history="${plan.id}" class="inline-flex min-h-[28px] items-center justify-center rounded-lg border border-(--border) bg-(--surface) px-3 py-1.5 text-xs font-semibold text-(--text) shadow-sm transition-all hover:bg-(--surface-2)">${escapeHtml(translations().history)}</button>
                <button type="button" data-plan-edit="${plan.id}" class="inline-flex min-h-[28px] items-center justify-center rounded-lg border border-(--border) bg-(--surface) px-3 py-1.5 text-xs font-semibold text-(--text) shadow-sm transition-all hover:bg-(--surface-2)">${translations().edit}</button>
                <button type="button" data-plan-delete="${plan.id}" class="inline-flex min-h-[28px] items-center justify-center rounded-lg border border-danger/25 bg-danger/10 px-3 py-1.5 text-xs font-semibold text-danger shadow-sm transition-all hover:bg-danger/20">${translations().delete}</button>
            </div>
        </td>
    </tr>`;
}

export function showFeedback(message, error = false) {
    renderResultsFeedback(getResultsCount(), message, error);
}

export function renderResultsCount(total) {
    renderSharedResultsCount(getResultsCount(), total);
}

export function renderEmptyState() {
    renderTableEmptyState({
        tbody: getPlanTableBody(),
        colspan: 6,
        message: translations().empty,
    });

    const pagination = getPagination();
    if (pagination) pagination.innerHTML = '';
}

export function renderErrorState(message) {
    renderTableErrorState({
        tbody: getPlanTableBody(),
        colspan: 6,
        message,
    });
}

function formatMeterValue(plan, value) {
    const number = Number(value);

    if (plan.meter_type === 'cycles') {
        return String(Math.trunc(number));
    }

    return number.toFixed(2).replace(/\.00$/, '');
}

function renderNextDue(plan) {
    const text = translations();

    if (plan.meter_type) {
        if (!plan.next_due_value) {
            return `<span class="text-xs italic text-(--text-soft)">${escapeHtml(text.awaitingBaseline)}</span>`;
        }

        const due = Number(plan.next_due_value);
        const current = plan.current_meter_value !== undefined && plan.current_meter_value !== null
            ? Number(plan.current_meter_value)
            : null;
        const unit = plan.meter_type === 'cycles' ? '' : ' h';
        const progress = current !== null && due > 0 ? Math.min(100, Math.max(0, Math.round((current / due) * 100))) : null;
        const overdue = plan.is_meter_overdue
            ? ` <span class="rounded bg-danger/10 px-1.5 py-0.5 text-[10px] font-bold uppercase text-danger">${escapeHtml(text.overdue)}</span>`
            : '';

        return `<div class="font-mono text-xs">${current !== null ? escapeHtml(formatMeterValue(plan, current)) : '--'} / ${escapeHtml(formatMeterValue(plan, due))}${unit}${overdue}</div>
            ${progress !== null ? `<div class="mt-1 h-1.5 w-24 overflow-hidden rounded bg-(--surface-2)"><div class="h-full bg-primary" style="width:${progress}%"></div></div>` : ''}`;
    }

    if (!plan.next_due_date) {
        return `<span class="text-xs italic text-(--text-soft)">${escapeHtml(plan.auto_scheduling_supported ? '—' : text.manualOnly)}</span>`;
    }

    const overdue = plan.is_overdue
        ? ` <span class="rounded bg-danger/10 px-1.5 py-0.5 text-[10px] font-bold uppercase text-danger">${escapeHtml(text.overdue)}</span>`
        : '';

    return `<span class="font-mono text-xs">${escapeHtml(plan.next_due_date)}</span>${overdue}`;
}

/**
 * Renders the occurrence history of one plan in the panel below the table.
 */
export function renderPlanHistory(plan) {
    const panel = document.getElementById('planHistoryPanel');
    const title = document.getElementById('planHistoryTitle');
    const list = document.getElementById('planHistoryList');
    if (!panel || !title || !list) return;

    panel.classList.remove('hidden');
    title.textContent = `${translations().history}: ${plan.name}`;

    const occurrences = Array.isArray(plan.occurrences) ? plan.occurrences : [];
    const meterOccurrences = Array.isArray(plan.meter_occurrences) ? plan.meter_occurrences : [];

    const dateRows = occurrences.map((occurrence) => `<div class="flex items-center justify-between gap-2 rounded-lg border border-(--border) bg-(--surface-2) px-2 py-1.5">
            <span class="font-mono">${escapeHtml(String(occurrence.due_date))}</span>
            <span class="font-mono text-(--text)">${occurrence.ticket_id ? '#' + escapeHtml(String(occurrence.ticket_id)) : '&mdash;'}</span>
        </div>`);

    const meterRows = meterOccurrences.map((occurrence) => `<div class="flex items-center justify-between gap-2 rounded-lg border border-(--border) bg-(--surface-2) px-2 py-1.5">
            <span class="font-mono">${escapeHtml(String(occurrence.meter_type))}: ${escapeHtml(String(occurrence.due_value))}</span>
            <span class="font-mono text-(--text-soft)">${escapeHtml(String(occurrence.triggered_value))} &rarr; ${occurrence.ticket_id ? '#' + escapeHtml(String(occurrence.ticket_id)) : '&mdash;'}</span>
        </div>`);

    const rows = [...dateRows, ...meterRows];

    list.innerHTML = rows.length
        ? rows.join('')
        : `<p class="italic">${escapeHtml(translations().noOccurrences)}</p>`;
}

export function renderPlans(plans) {
    const tbody = getPlanTableBody();
    if (!tbody) return;

    tbody.innerHTML = plans.map(renderPlanRow).join('');
}

export function renderPagination(pagination, currentPage) {
    renderSimplePagination({
        element: getPagination(),
        meta: pagination ?? {},
        currentPage,
    });
}
