/**
 * Equipment downtime card of the ticket detail page.
 *
 * The actual failure/restoration times are separate from the ticket lifecycle
 * timestamps; the server validates and records them. All rendered values come
 * from the authenticated JSON endpoint and are escaped.
 */

import { authHeader } from '../../utils/api.js';
import { escapeHtml } from '../../utils/escape.js';
import { state } from './state.js';

const i18n = () => window.SGM_TICKET_DETAIL_I18N || {};

function feedback(message, isError = false) {
    const element = document.getElementById('downtimeFeedback');
    if (!element) return;

    element.textContent = message;
    element.className = `text-xs font-medium ${isError ? 'text-danger' : 'text-success'}`;
}

function formatDateTime(value) {
    return value ? String(value).replace('T', ' ').slice(0, 16) : '—';
}

function renderHistory(periods) {
    const list = document.getElementById('downtimeHistory');
    if (!list) return;

    if (!Array.isArray(periods) || !periods.length) {
        list.innerHTML = `<p class="text-xs italic text-[var(--text-soft)]">${escapeHtml(i18n().noDowntime || 'No downtime recorded yet.')}</p>`;
        return;
    }

    list.innerHTML = periods.map((period) => {
        const restored = period.restored_at
            ? formatDateTime(period.restored_at)
            : escapeHtml(i18n().active || 'Active');
        const duration = period.duration_minutes !== null && period.duration_minutes !== undefined
            ? `${Number(period.duration_minutes)} min`
            : '';

        return `<div class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2 text-xs">
            <div class="flex items-center justify-between gap-2">
                <span class="font-mono text-[var(--text)]">${escapeHtml(formatDateTime(period.started_at))} &rarr; ${escapeHtml(String(restored))}</span>
                <span class="font-mono text-[var(--text-soft)]">${escapeHtml(duration)}</span>
            </div>
            ${period.start_notes ? `<p class="mt-0.5 truncate text-[10px] text-[var(--text-soft)]">${escapeHtml(period.start_notes)}</p>` : ''}
        </div>`;
    }).join('');
}

function render(data) {
    const active = data.active;
    const activeBox = document.getElementById('downtimeActive');
    const stateLabel = document.getElementById('downtimeState');

    if (stateLabel) {
        stateLabel.textContent = active
            ? (i18n().active || 'Active')
            : (i18n().operational || 'Operational');
        stateLabel.className = `text-xs font-bold ${active ? 'text-warning' : 'text-success'}`;
    }

    if (activeBox) {
        if (active) {
            const elapsed = active.duration_minutes !== null && active.duration_minutes !== undefined
                ? `${Number(active.duration_minutes)} min`
                : (i18n().ongoing || 'ongoing');

            activeBox.className = 'rounded-xl border border-warning/40 bg-warning/5 p-3 text-xs text-[var(--text)]';
            activeBox.innerHTML = `<p class="font-bold">${escapeHtml(data.equipment_name || `#${data.equipment_id}`)}</p>
                <p class="mt-0.5 text-[10px] text-[var(--text-soft)]">${escapeHtml(formatDateTime(active.started_at))} · ${escapeHtml(elapsed)} · ${escapeHtml(i18n().registeredBy || 'Registered by')} #${escapeHtml(String(active.started_by ?? '—'))}</p>`;
        } else {
            activeBox.className = 'hidden';
            activeBox.innerHTML = '';
        }
    }

    document.getElementById('downtimeStartForm')?.classList.toggle('hidden', Boolean(active) || !data.can_manage);
    document.getElementById('downtimeRestoreForm')?.classList.toggle('hidden', !active || !data.can_manage);

    renderHistory(data.periods);
}

export async function fetchDowntime() {
    if (!state.ticketId || !document.getElementById('downtimeCard')) return;

    try {
        const response = await fetch(`/tickets/${state.ticketId}/downtime`, { headers: authHeader() });
        if (!response.ok) return;

        render(await response.json());
    } catch (e) {
        feedback(i18n().loadError || 'Unable to load the data at the moment.', true);
    }
}

async function submit(url, payload) {
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: { ...authHeader(), 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstError = Object.values(data.errors || {})?.[0]?.[0];
            feedback(firstError || data.message || i18n().saveError || 'Unable to save the data at the moment.', true);
            return;
        }

        feedback(data.message || i18n().savedSuccess || 'Saved successfully!');
        await fetchDowntime();
    } catch (e) {
        feedback(i18n().saveError || 'Unable to save the data at the moment.', true);
    }
}

export function initDowntime() {
    const card = document.getElementById('downtimeCard');
    if (!card) return;

    document.getElementById('downtimeStartForm')?.addEventListener('submit', (event) => {
        event.preventDefault();
        submit(`/tickets/${state.ticketId}/downtime`, {
            started_at: document.getElementById('downtimeStartAt')?.value || null,
            notes: document.getElementById('downtimeStartNotes')?.value || null,
        });
    });

    document.getElementById('downtimeRestoreForm')?.addEventListener('submit', (event) => {
        event.preventDefault();
        submit(`/tickets/${state.ticketId}/downtime/restore`, {
            restored_at: document.getElementById('downtimeRestoreAt')?.value || null,
            notes: document.getElementById('downtimeRestoreNotes')?.value || null,
        });
    });

    fetchDowntime();
}
