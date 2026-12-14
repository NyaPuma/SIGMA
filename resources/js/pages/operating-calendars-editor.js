/**
 * Operating calendar editor (create and new-revision share this module).
 *
 * The DOM is the draft: weekday rows and exception blocks are edited in place,
 * then read into a complete snapshot and submitted to the existing JSON API.
 * Server validation errors are shown verbatim - never replaced by a success.
 */

import { buildCalendarPayload, buildRevisionPayload, shiftKind, WEEKDAYS } from './operating-calendars/payload.js';

const root = () => document.getElementById('operatingCalendarEditorForm');

const weekdayLabel = (weekday) => {
    const locale = document.documentElement.lang || 'en-US';
    const monday = new Date(Date.UTC(2024, 0, 1)); // a Monday
    const date = new Date(monday.getTime() + (weekday - 1) * 86400000);

    return new Intl.DateTimeFormat(locale, { weekday: 'long', timeZone: 'UTC' }).format(date);
};

const inputClass = 'rounded-lg border border-(--border) bg-(--surface-2) px-2 py-1.5 text-xs text-(--text) outline-none focus:border-primary';

function feedback(message, isError = false) {
    const element = document.getElementById('ocFeedback');
    if (!element) return;

    element.textContent = message;
    element.className = `text-xs font-medium ${isError ? 'text-danger' : 'text-success'}`;
}

function shiftRow(weekday, start = '', end = '') {
    const row = document.createElement('div');
    row.dataset.shiftRow = '';
    row.dataset.weekday = String(weekday);
    row.className = 'flex flex-wrap items-center gap-2';

    const startInput = document.createElement('input');
    startInput.type = 'time';
    startInput.dataset.shiftStart = '';
    startInput.className = inputClass;
    startInput.setAttribute('aria-label', 'start');
    startInput.value = start;

    const arrow = document.createElement('span');
    arrow.className = 'text-xs text-(--text-soft)';
    arrow.textContent = '→';

    const endInput = document.createElement('input');
    endInput.type = 'time';
    endInput.dataset.shiftEnd = '';
    endInput.className = inputClass;
    endInput.setAttribute('aria-label', 'end');
    endInput.value = end;

    const kindBadge = document.createElement('span');
    kindBadge.dataset.shiftKind = '';
    kindBadge.className = 'text-[10px] font-bold uppercase text-(--text-soft)';

    const removeButton = document.createElement('button');
    removeButton.type = 'button';
    removeButton.dataset.removeShift = '';
    removeButton.className = 'text-xs font-bold text-danger';
    removeButton.setAttribute('aria-label', 'remove');
    removeButton.textContent = '×';

    row.appendChild(startInput);
    row.appendChild(arrow);
    row.appendChild(endInput);
    row.appendChild(kindBadge);
    row.appendChild(removeButton);

    const updateKind = () => {
        const kind = shiftKind(row.querySelector('[data-shift-start]').value, row.querySelector('[data-shift-end]').value);
        const badge = row.querySelector('[data-shift-kind]');
        badge.textContent = kind === 'overnight' ? '+1' : (kind === 'full-day' ? '24h' : '');
    };

    row.querySelector('[data-shift-start]').addEventListener('input', updateKind);
    row.querySelector('[data-shift-end]').addEventListener('input', updateKind);
    row.querySelector('[data-remove-shift]').addEventListener('click', () => row.remove());
    updateKind();

    return row;
}

function exceptionBlock(exception = {}) {
    const block = document.createElement('div');
    block.dataset.exceptionBlock = '';
    block.className = 'rounded-xl border border-(--border) bg-(--surface-2) p-3 space-y-2';

    const intervals = Array.isArray(exception.intervals) ? exception.intervals : [];

    block.innerHTML = `
        <div class="flex flex-wrap items-center gap-2">
            <input type="date" data-exception-date class="${inputClass}">
            <label class="inline-flex items-center gap-1 text-xs text-(--text)">
                <input type="checkbox" data-exception-closed> closed
            </label>
            <input type="text" data-exception-notes class="${inputClass} flex-1" maxlength="500" placeholder="notes">
            <button type="button" data-remove-exception class="text-xs font-bold text-danger" aria-label="remove">&times;</button>
        </div>
        <div data-exception-intervals class="space-y-1"></div>
        <button type="button" data-add-interval class="text-[10px] font-bold text-primary">+ interval</button>
    `;

    const dateInput = block.querySelector('[data-exception-date]');
    const closedInput = block.querySelector('[data-exception-closed]');
    const notesInput = block.querySelector('[data-exception-notes]');
    const intervalsContainer = block.querySelector('[data-exception-intervals]');
    const addIntervalButton = block.querySelector('[data-add-interval]');

    if (dateInput) dateInput.value = exception.date || '';
    if (closedInput) closedInput.checked = Boolean(exception.is_closed);
    if (notesInput) notesInput.value = exception.notes || '';

    if (Boolean(exception.is_closed)) {
        intervalsContainer?.classList.add('hidden');
        addIntervalButton?.classList.add('hidden');
    }

    const intervalRow = (start = '', end = '') => {
        const row = document.createElement('div');
        row.dataset.intervalRow = '';
        row.className = 'flex items-center gap-2';
        row.innerHTML = `
            <input type="time" data-interval-start class="${inputClass}" aria-label="start" value="">
            <span class="text-xs text-(--text-soft)">&rarr;</span>
            <input type="time" data-interval-end class="${inputClass}" aria-label="end" value="">
            <button type="button" data-remove-interval class="text-xs font-bold text-danger" aria-label="remove">&times;</button>
        `;
        row.querySelector('[data-interval-start]').value = String(start ?? '');
        row.querySelector('[data-interval-end]').value = String(end ?? '');
        row.querySelector('[data-remove-interval]').addEventListener('click', () => row.remove());

        return row;
    };

    intervals.forEach((interval) => intervalsContainer.appendChild(intervalRow(interval.start_time, interval.end_time)));

    block.querySelector('[data-exception-closed]').addEventListener('change', (event) => {
        intervalsContainer.classList.toggle('hidden', event.target.checked);
        block.querySelector('[data-add-interval]').classList.toggle('hidden', event.target.checked);
    });
    block.querySelector('[data-add-interval]').addEventListener('click', () => intervalsContainer.appendChild(intervalRow()));
    block.querySelector('[data-remove-exception]').addEventListener('click', () => block.remove());

    return block;
}

function collectShifts() {
    return [...document.querySelectorAll('#ocWeeklyEditor [data-shift-row]')].map((row) => ({
        weekday: Number(row.dataset.weekday),
        start_time: row.querySelector('[data-shift-start]').value,
        end_time: row.querySelector('[data-shift-end]').value,
    }));
}

function collectExceptions() {
    return [...document.querySelectorAll('#ocExceptionsEditor [data-exception-block]')].map((block) => ({
        date: block.querySelector('[data-exception-date]').value,
        is_closed: block.querySelector('[data-exception-closed]').checked,
        notes: block.querySelector('[data-exception-notes]').value,
        intervals: [...block.querySelectorAll('[data-interval-row]')].map((row) => ({
            start_time: row.querySelector('[data-interval-start]').value,
            end_time: row.querySelector('[data-interval-end]').value,
        })),
    }));
}

function populateTimezones(select, current) {
    const zones = typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : [current];
    const values = zones.includes(current) ? zones : [current, ...zones];

    // Built with the DOM API: no dynamic value is parsed as HTML.
    select.replaceChildren(...values.map((zone) => {
        const option = document.createElement('option');
        option.value = zone;
        option.textContent = zone;
        option.selected = zone === current;

        return option;
    }));
}

async function submit(form) {
    const button = document.getElementById('ocSubmit');
    if (button) button.disabled = true;

    const timezone = form.querySelector('#ocTimezone').value;
    const effectiveFrom = form.querySelector('#ocEffectiveFrom').value;
    const shifts = collectShifts();
    const exceptions = collectExceptions();

    const payload = form.dataset.mode === 'revision'
        ? buildRevisionPayload({ timezone, effectiveFrom, shifts, exceptions })
        : buildCalendarPayload({
            name: form.querySelector('#ocName').value,
            description: form.querySelector('#ocDescription').value,
            timezone,
            effectiveFrom,
            shifts,
            exceptions,
        });

    try {
        const response = await fetch(form.dataset.urlSubmit, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                ...(localStorage.getItem('auth_token') ? { 'X-Auth-Token': localStorage.getItem('auth_token') } : {}),
            },
            body: JSON.stringify(payload),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const errors = data.errors || {};
            const lines = Object.entries(errors).map(([field, messages]) => `${field}: ${messages[0]}`);
            feedback(lines.length ? lines.join(' · ') : (data.message || 'Unable to save.'), true);
            return;
        }

        feedback(data.message || 'Saved successfully!');
        window.location.href = form.dataset.urlRedirect;
    } catch (e) {
        feedback('Unable to save the data at the moment.', true);
    } finally {
        if (button) button.disabled = false;
    }
}

export function initOperatingCalendarEditor() {
    const form = root();
    if (!form) return;

    let initial = { shifts: [], exceptions: [] };

    try {
        initial = JSON.parse(document.getElementById('ocInitialData')?.textContent || '{}');
    } catch (e) {
        initial = { shifts: [], exceptions: [] };
    }

    populateTimezones(form.querySelector('#ocTimezone'), form.dataset.timezone || 'UTC');

    const weekly = document.getElementById('ocWeeklyEditor');

    WEEKDAYS.forEach((weekday) => {
        const day = document.createElement('div');
        day.className = 'rounded-xl border border-(--border) bg-(--surface-2) p-2';
        day.innerHTML = `
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-(--text)">${weekdayLabel(weekday)}</span>
                <button type="button" data-add-shift class="rounded-lg border border-(--border) px-2 py-0.5 text-xs font-bold text-(--text)">+</button>
            </div>
            <div data-day-shifts class="mt-1 space-y-1"></div>
        `;
        const container = day.querySelector('[data-day-shifts]');
        (initial.shifts || [])
            .filter((shift) => Number(shift.weekday) === weekday)
            .forEach((shift) => container.appendChild(shiftRow(weekday, shift.start_time, shift.end_time)));

        day.querySelector('[data-add-shift]').addEventListener('click', () => container.appendChild(shiftRow(weekday)));
        weekly.appendChild(day);
    });

    const exceptions = document.getElementById('ocExceptionsEditor');
    (initial.exceptions || []).forEach((exception) => exceptions.appendChild(exceptionBlock(exception)));
    document.getElementById('ocAddException')?.addEventListener('click', () => exceptions.appendChild(exceptionBlock()));

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        submit(form);
    });
}

/** Page-registry entry point. */
export function init()
{
    initOperatingCalendarEditor();
}
