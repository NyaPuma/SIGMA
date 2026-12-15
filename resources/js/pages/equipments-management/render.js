import { renderResultsCount as renderSharedResultsCount, renderResultsFeedback, renderSimplePagination, renderTableEmptyState, renderTableErrorState } from '../../components/listing/feedback.js';
import { getEquipmentTableBody, getPagination, getResultsCount } from './dom.js';
import { isTechnician } from '../../core/auth.js';
import { escapeHtml } from '../../utils/escape.js';

const translations = () => window.SGM_EQUIPMENT_I18N || {};

function renderStatusBadge(equipment) {
    // Literal class strings, not `bg-${color}/10`: the Tailwind scanner only sees
    // classes it can read whole, and the palette lives in components/ui/text/badge.
    const statusTones = {
        'operational': 'border-success/25 bg-success/10 text-[color-mix(in_srgb,var(--color-success)_55%,var(--text))]',
        'maintenance': 'border-warning/25 bg-warning/10 text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]',
        'faulty': 'border-danger/25 bg-danger/10 text-[color-mix(in_srgb,var(--color-danger)_55%,var(--text))]',
        'retired': 'border-[var(--border)] bg-[var(--surface-2)] text-(--text-muted)',
    };

    const statusLabels = {
        'operational': translations().operational || 'Operational',
        'maintenance': translations().maintenance || 'Under Maintenance',
        'faulty': translations().broken || 'Faulty',
        'retired': translations().withdrawn || 'Retired'
    };

    const status = equipment.status || 'operational';
    const tone = statusTones[status] ?? 'border-[var(--border)] bg-[var(--surface-2)] text-[var(--text-soft)]';
    const label = statusLabels[status] || status;

    return `<span class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-bold uppercase tracking-tight ${tone}">${escapeHtml(label)}</span>`;
}

function renderEquipmentRow(equipment) {
    const serial = escapeHtml(equipment.serial ?? `EQ-${String(equipment.id).padStart(3, '0')}`);
    const name = escapeHtml(equipment.name);
    const categoryName = escapeHtml(equipment.category?.name ?? translations().generic ?? '');
    const location = equipment.room
        ? `${escapeHtml(equipment.room.name)} (${escapeHtml(equipment.room.location ?? '—')})`
        : '—';

    const actions = [
        isTechnician()
            ? ''
            : `<a href="/ui/tickets/create?equipment_id=${equipment.id}" class="inline-flex min-h-[28px] items-center justify-center rounded-lg border border-(--border) bg-(--surface) px-3 py-1.5 text-xs font-semibold text-(--text) shadow-sm transition-all hover:bg-(--surface-2)">${translations().openTicket || ''}</a>`,
        `<a href="/ui/equipments/${equipment.id}" class="inline-flex min-h-[28px] items-center justify-center rounded-lg border border-(--border) bg-(--surface) px-3 py-1.5 text-xs font-semibold text-(--text) shadow-sm transition-all hover:bg-(--surface-2)">${translations().details || ''}</a>`,
    ].join('');

    return `<tr class="transition-colors duration-150 hover:bg-(--surface-2)/50">
        <td class="px-5 py-4 font-mono font-bold text-(--text-soft)" data-label="${translations().code || ''}">${serial}</td>
        <td class="px-5 py-4" data-label="${translations().equipment || ''}">
            <div class="ui-listing-value">
                <div class="font-semibold text-(--text)">${name}</div>
                <div class="mt-0.5 text-xs uppercase tracking-wider text-(--text-soft)">${categoryName}</div>
            </div>
        </td>
        <td class="px-5 py-4 font-semibold text-(--text-soft)" data-label="${translations().location || ''}">${location}</td>
        <td class="px-5 py-4" data-label="${translations().status || ''}">${renderStatusBadge(equipment)}</td>
        <td class="ui-listing-actions px-5 py-4 text-right">
            <div class="inline-flex items-center justify-end gap-1.5">${actions}</div>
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
        tbody: getEquipmentTableBody(),
        colspan: 5,
        message: translations().empty || '',
    });

    const pagination = getPagination();
    if (pagination) pagination.innerHTML = '';
}

export function renderErrorState(message) {
    renderTableErrorState({
        tbody: getEquipmentTableBody(),
        colspan: 5,
        message,
    });
}

export function renderEquipments(equipments) {
    const tbody = getEquipmentTableBody();
    if (!tbody) return;

    tbody.innerHTML = equipments.map(renderEquipmentRow).join('');
}

export function renderPagination(meta, currentPage) {
    renderSimplePagination({
        element: getPagination(),
        meta,
        currentPage,
    });
}
