/**
 * Operating calendar detail actions: activation toggle and equipment assignment.
 *
 * Both call the existing authorized JSON endpoints; the backend owns every
 * rule (activation, effective dates, overlap, inactive calendars).
 */

import { openItemSelectorModal } from '../components/item-selector-modal.js';
import { assignmentError, assignmentUrl, mergeEquipmentSelection, selectionState } from './operating-calendars/assignment.js';

const root = () => document.getElementById('operatingCalendarDetail');

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function headers() {
    const token = localStorage.getItem('auth_token');

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrf(),
        ...(token ? { 'X-Auth-Token': token } : {}),
    };
}

async function request(url, method, payload) {
    const response = await fetch(url, { method, headers: headers(), body: JSON.stringify(payload) });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const firstError = Object.values(data.errors || {})?.[0]?.[0];
        throw new Error(firstError || data.message || window.SGM_UI_I18N?.saveError || 'Unable to save.');
    }

    return data;
}

export function initOperatingCalendarDetail() {
    const element = root();
    if (!element) return;

    const toggle = document.getElementById('btnToggleCalendarActive');

    toggle?.addEventListener('click', async () => {
        const active = element.dataset.active === '1';
        toggle.disabled = true;

        try {
            await request(element.dataset.urlActive, 'PATCH', { active: !active });
            window.location.reload();
        } catch (error) {
            toggle.disabled = false;
            const feedback = document.getElementById('assignCalendarFeedback');
            if (feedback) feedback.textContent = error.message;
        }
    });

    const form = document.getElementById('assignCalendarForm');
    const equipmentSearch = document.getElementById('assignEquipmentSearch');
    const equipmentId = document.getElementById('assignEquipmentId');
    const equipmentMeta = document.getElementById('assignEquipmentMeta');
    const effectiveFrom = document.getElementById('assignEffectiveFrom');
    const submit = document.getElementById('assignCalendarSubmit');
    const feedback = document.getElementById('assignCalendarFeedback');

    let selectedEquipment = null;

    function renderSelection() {
        const state = selectionState(selectedEquipment);

        if (equipmentId) equipmentId.value = state.hiddenId;
        if (equipmentSearch) equipmentSearch.value = state.search;

        if (equipmentMeta) {
            equipmentMeta.textContent = state.meta;
            equipmentMeta.classList.toggle('hidden', state.meta === '');
        }

        if (feedback) feedback.textContent = '';
    }

    function openEquipmentSelector() {
        openItemSelectorModal({
            itemType: 'equipment',
            multiSelect: false,
            triggerInput: equipmentSearch,
            onConfirm: (selected) => {
                selectedEquipment = mergeEquipmentSelection(selectedEquipment, selected);
                renderSelection();
            },
        });
    }

    equipmentSearch?.addEventListener('click', openEquipmentSelector);

    // A readonly input still gets key events; Enter would submit the form.
    equipmentSearch?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        openEquipmentSelector();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();

        const missing = assignmentError({
            equipmentId: equipmentId?.value,
            effectiveFrom: effectiveFrom?.value,
        });

        if (missing) {
            if (feedback) feedback.textContent = form.dataset.msgRequired || '';
            (missing === 'equipment' ? equipmentSearch : effectiveFrom)?.focus();
            return;
        }

        if (submit) submit.disabled = true;
        if (equipmentSearch) equipmentSearch.disabled = true;
        if (feedback) feedback.textContent = form.dataset.msgSaving || '';

        try {
            await request(assignmentUrl(element.dataset.urlEquipments, equipmentId.value), 'POST', {
                operating_calendar_id: Number(element.dataset.calendarId),
                effective_from: effectiveFrom.value,
            });
            window.location.reload();
        } catch (error) {
            if (feedback) feedback.textContent = error.message;
        } finally {
            if (submit) submit.disabled = false;
            if (equipmentSearch) equipmentSearch.disabled = false;
        }
    });
}

/** Page-registry entry point. */
export function init()
{
    initOperatingCalendarDetail();
}
