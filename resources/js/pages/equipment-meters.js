/**
 * Equipment usage meters: current readings, recording form and bounded history.
 *
 * Every value rendered here is escaped; the form only sends the meter type,
 * the cumulative value and an optional note - the server decides timestamps,
 * the responsible user and whether the reading is valid.
 */

import { escapeHtml } from '../utils/escape.js';

const root = () => document.getElementById('equipmentMeters');

let nextPage = null;

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function headers() {
    const token = localStorage.getItem('auth_token');

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
        ...(token ? { 'X-Auth-Token': token } : {}),
    };
}

function feedback(message, isError = false) {
    const element = document.getElementById('meterFeedback');
    if (!element) return;

    element.textContent = message;
    element.className = `text-xs font-medium ${isError ? 'text-danger' : 'text-success'}`;
}

function renderCurrent(current) {
    for (const type of ['usage_hours', 'cycles']) {
        const valueElement = document.querySelector(`[data-current="${type}"]`);
        const metaElement = document.getElementById(type === 'usage_hours' ? 'meterUsageMeta' : 'meterCyclesMeta');
        const reading = current?.[type];

        if (valueElement) {
            valueElement.textContent = reading
                ? `${reading.value}${reading.unit ? ` ${reading.unit}` : ''}`
                : '--';
        }

        if (metaElement) {
            const i18n = window.SGM_UI_I18N || {};
            metaElement.textContent = reading
                ? [
                    String(reading.recorded_at || '').slice(0, 10),
                    reading.recorded_by_name,
                    `${i18n.generation || 'Generation'} ${reading.meter_generation ?? 1}`,
                    `${i18n.cumulativeUsage || 'Accumulated usage'} ${reading.cumulative_value ?? reading.value}`,
                ].filter(Boolean).join(' · ')
                : '';
        }
    }
}

function renderResets(resets) {
    const i18n = window.SGM_UI_I18N || {};

    return (Array.isArray(resets) ? resets : []).map((reset) => `
        <div class="rounded-xl border border-warning/40 bg-warning/5 px-3 py-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-[color-mix(in_srgb,var(--color-warning)_55%,var(--text))]">${escapeHtml(reset.reason_label || reset.reason)}</span>
                <span class="font-mono text-xs text-[var(--text)]">gen ${escapeHtml(String(reset.previous_generation))} &rarr; ${escapeHtml(String(reset.new_generation))}</span>
            </div>
            <div class="mt-0.5 text-[10px] text-[var(--text-soft)]">
                ${escapeHtml(String(reset.previous_raw_value))} &rarr; ${escapeHtml(String(reset.new_baseline_value))} · ${escapeHtml(i18n.cumulativeUsage || 'Accumulated usage')} ${escapeHtml(String(reset.previous_cumulative_value))}
            </div>
            <div class="mt-0.5 text-[10px] text-[var(--text-soft)]">
                ${escapeHtml(String(reset.recorded_at || '').replace('T', ' ').slice(0, 16))}${reset.recorded_by_name ? ` · ${escapeHtml(reset.recorded_by_name)}` : ''}
            </div>
        </div>
    `).join('');
}

function renderHistory(entries, append, resets = []) {
    const list = document.getElementById('meterHistory');
    if (!list) return;

    if (!append) list.innerHTML = renderResets(resets);

    if (!entries.length && !append) {
        if (!resets.length) {
            list.innerHTML = `<p class="text-xs italic text-[var(--text-soft)]">${escapeHtml(window.SGM_UI_I18N?.noResults || 'No results')}</p>`;
        }
        return;
    }

    list.insertAdjacentHTML('beforeend', entries.map((entry) => `
        <div class="rounded-xl border border-[var(--border)] bg-[var(--surface-2)] px-3 py-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-[var(--text)]">${escapeHtml(entry.meter_type_label || entry.meter_type)}</span>
                <span class="font-mono text-xs text-[var(--text)]">${escapeHtml(String(entry.value))}${entry.unit ? ` ${escapeHtml(entry.unit)}` : ''}</span>
            </div>
            <div class="mt-0.5 flex items-center justify-between gap-2 text-[10px] text-[var(--text-soft)]">
                <span>${escapeHtml(String(entry.recorded_at || '').replace('T', ' ').slice(0, 16))}${entry.recorded_by_name ? ` · ${escapeHtml(entry.recorded_by_name)}` : ''} · gen ${escapeHtml(String(entry.meter_generation ?? 1))} · ${escapeHtml(String(entry.cumulative_value ?? entry.value))}</span>
                ${entry.notes ? `<span class="truncate">${escapeHtml(entry.notes)}</span>` : ''}
            </div>
        </div>
    `).join(''));
}

async function load(page = 1, append = false) {
    const element = root();
    if (!element) return;

    try {
        const response = await fetch(`${element.dataset.urlIndex}?page=${page}`, { headers: headers() });
        if (!response.ok) {
            feedback(window.SGM_UI_I18N?.loadError || 'Unable to load the data at the moment.', true);
            return;
        }

        const data = await response.json();

        renderCurrent(data.current);
        renderHistory(data.readings?.data || [], append, data.resets || []);

        nextPage = data.readings?.next_page_url ? page + 1 : null;
        document.getElementById('meterLoadMore')?.classList.toggle('hidden', nextPage === null);
    } catch (e) {
        feedback(window.SGM_UI_I18N?.loadError || 'Unable to load the data at the moment.', true);
    }
}

async function submit(form) {
    const element = root();
    if (!element) return;

    const data = new FormData(form);

    try {
        const response = await fetch(element.dataset.urlStore, {
            method: 'POST',
            headers: headers(),
            body: JSON.stringify({
                meter_type: String(data.get('meter_type') || ''),
                value: String(data.get('value') || '').trim(),
                notes: String(data.get('notes') || '').trim() || null,
            }),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstError = Object.values(payload.errors || {})?.[0]?.[0];
            feedback(firstError || payload.message || window.SGM_UI_I18N?.saveError || 'Unable to save the data at the moment.', true);
            return;
        }

        form.reset();
        feedback(payload.message || window.SGM_UI_I18N?.savedSuccess || 'Saved successfully!');
        await load(1);
    } catch (e) {
        feedback(window.SGM_UI_I18N?.saveError || 'Unable to save the data at the moment.', true);
    }
}

async function submitReset(form) {
    const element = root();
    if (!element) return;

    const data = new FormData(form);
    const feedbackEl = document.getElementById('meterResetFeedback');

    try {
        const response = await fetch(`${element.dataset.urlIndex}/reset`, {
            method: 'POST',
            headers: headers(),
            body: JSON.stringify({
                meter_type: String(data.get('meter_type') || ''),
                baseline_value: String(data.get('baseline_value') || '').trim(),
                reason: String(data.get('reason') || ''),
                notes: String(data.get('notes') || '').trim() || null,
            }),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstError = Object.values(payload.errors || {})?.[0]?.[0];
            if (feedbackEl) {
                feedbackEl.textContent = firstError || payload.message || 'Unable to save the data at the moment.';
                feedbackEl.className = 'text-xs font-medium text-danger';
            }
            return;
        }

        form.reset();
        if (feedbackEl) {
            feedbackEl.textContent = payload.message || 'Saved successfully!';
            feedbackEl.className = 'text-xs font-medium text-success';
        }
        await load(1);
    } catch (e) {
        if (feedbackEl) {
            feedbackEl.textContent = 'Unable to save the data at the moment.';
            feedbackEl.className = 'text-xs font-medium text-danger';
        }
    }
}

export function initEquipmentMeters() {
    const element = root();
    if (!element) return;

    document.getElementById('meterResetForm')?.addEventListener('submit', (event) => {
        event.preventDefault();
        submitReset(event.target);
    });

    document.getElementById('meterForm')?.addEventListener('submit', (event) => {
        event.preventDefault();
        submit(event.target);
    });

    document.getElementById('meterLoadMore')?.addEventListener('click', () => {
        if (nextPage !== null) load(nextPage, true);
    });

    load(1);
}
