/**
 * Operating schedule preview of the equipment detail page.
 *
 * The resolver result comes from the server: this module only renders it and
 * never calculates planned operating minutes.
 */

import { escapeHtml } from '../utils/escape.js';

const translations = () => window.SGM_UI_I18N || {};

export function initOperatingSchedule() {
    const root = document.getElementById('operatingSchedule');
    const form = document.getElementById('operatingSchedulePreviewForm');

    if (!root || !form) return;

    const feedback = () => document.getElementById('operatingPreviewFeedback');
    const result = () => document.getElementById('operatingPreviewResult');
    const submit = document.getElementById('operatingPreviewSubmit');

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const from = document.getElementById('operatingPreviewFrom')?.value;
        const to = document.getElementById('operatingPreviewTo')?.value;

        if (!from || !to) {
            if (feedback()) feedback().textContent = translations().genericError || 'An error occurred.';
            return;
        }

        if (submit) submit.disabled = true;

        try {
            const response = await fetch(`${root.dataset.urlPreview}?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                const firstError = Object.values(data.errors || {})?.[0]?.[0];
                if (feedback()) {
                    feedback().textContent = firstError || data.message || translations().genericError || 'An error occurred.';
                    feedback().className = 'self-end text-xs font-medium text-danger';
                }
                if (result()) result().innerHTML = '';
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
        } finally {
            if (submit) submit.disabled = false;
        }
    });
}

function render(root, data) {
    const container = document.getElementById('operatingPreviewResult');
    if (!container) return;

    const text = translations();

    if (!data.configured) {
        container.innerHTML = `<p class="italic text-[var(--text-soft)]">${escapeHtml(text.operatingNotConfigured || 'Not configured')}</p>`;
        return;
    }

    const minutes = Number(data.minutes) || 0;
    const intervals = Array.isArray(data.intervals) ? data.intervals : [];
    const gaps = Array.isArray(data.unconfigured_intervals) ? data.unconfigured_intervals : [];

    const rows = intervals.map((interval) => `<li class="font-mono">${escapeHtml(String(interval.start).replace('T', ' ').replace('Z', ' UTC'))} &rarr; ${escapeHtml(String(interval.end).replace('T', ' ').replace('Z', ' UTC'))}</li>`).join('');
    const gapRows = gaps.map((gap) => `<li class="font-mono text-warning">${escapeHtml(String(gap.start).replace('T', ' ').replace('Z', ' UTC'))} &rarr; ${escapeHtml(String(gap.end).replace('T', ' ').replace('Z', ' UTC'))}</li>`).join('');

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
