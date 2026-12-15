/**
 * Operating calendar detail actions: activation toggle, metadata editing and
 * equipment assignment.
 *
 * All call the existing authorized JSON endpoints; the backend owns every
 * rule (activation, effective dates, overlap, inactive calendars).
 */

import { openItemSelectorModal } from '../components/item-selector-modal.js';
import { createActivationToggle } from './operating-calendars/activation.js';
import { assignmentError, assignmentUrl, mergeEquipmentSelection, selectionState } from './operating-calendars/assignment.js';
import { metadataFieldErrors, metadataPayload, metadataValidationError } from './operating-calendars/metadata.js';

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
        const error = new Error(firstError || data.message || window.SGM_UI_I18N?.saveError || 'Unable to save.');
        error.errors = data.errors || {};
        throw error;
    }

    return data;
}

export function initOperatingCalendarDetail() {
    const element = root();
    if (!element) return;
    if (element.dataset.calendarDetailInitialized === '1') return;
    element.dataset.calendarDetailInitialized = '1';

    const toggle = document.getElementById('btnToggleCalendarActive');
    const activationFeedback = document.getElementById('calendarActiveFeedback');

    const runActivationToggle = createActivationToggle({
        confirmMessage: toggle?.dataset.msgDeactivateConfirm || '',
        confirm: (message) => window.confirm(message),
        send: (payload) => request(element.dataset.urlActive, 'PATCH', payload),
        onPendingChange: (pending) => {
            if (toggle) toggle.disabled = pending;
            if (pending && activationFeedback) activationFeedback.textContent = '';
        },
    });

    toggle?.addEventListener('click', async () => {

        try {
            if (await runActivationToggle(element.dataset.active === '1')) {
                window.location.reload();
            }
        } catch (error) {
            if (activationFeedback) activationFeedback.textContent = error.message;
        }
    });

    const metadataForm = document.getElementById('calendarMetadataForm');
    const metadataEdit = document.getElementById('btnEditCalendarMetadata');
    const metadataCancel = document.getElementById('calendarMetadataCancel');
    const metadataSubmit = document.getElementById('calendarMetadataSubmit');
    const metadataFeedback = document.getElementById('calendarMetadataFeedback');
    const metadataName = document.getElementById('calendarMetadataNameInput');
    const metadataDescription = document.getElementById('calendarMetadataDescriptionInput');
    const metadataNameError = document.getElementById('calendarMetadataNameError');
    const metadataDescriptionError = document.getElementById('calendarMetadataDescriptionError');
    const metadataNameDisplay = document.getElementById('calendarMetadataName');
    const metadataDescriptionDisplay = document.getElementById('calendarMetadataDescription');
    const initialMetadata = { name: metadataName?.value || '', description: metadataDescription?.value || '' };

    function setFieldError(input, element, message) {
        if (element) {
            element.textContent = message;
            element.classList.toggle('hidden', message === '');
        }
        if (input) input.setAttribute('aria-invalid', message === '' ? 'false' : 'true');
    }

    function clearMetadataErrors() {
        setFieldError(metadataName, metadataNameError, '');
        setFieldError(metadataDescription, metadataDescriptionError, '');
        if (metadataFeedback) metadataFeedback.textContent = '';
    }

    function resetMetadataForm() {
        if (metadataName) metadataName.value = initialMetadata.name;
        if (metadataDescription) metadataDescription.value = initialMetadata.description;
        clearMetadataErrors();
    }

    function renderMetadata(calendar) {
        if (metadataName) metadataName.value = calendar?.name || '';
        if (metadataDescription) metadataDescription.value = calendar?.description || '';
        if (metadataNameDisplay) metadataNameDisplay.textContent = calendar?.name || '';
        if (metadataDescriptionDisplay) metadataDescriptionDisplay.textContent = calendar?.description || '—';
        initialMetadata.name = calendar?.name || '';
        initialMetadata.description = calendar?.description || '';

        const heading = document.querySelector('[data-calendar-heading]');
        const title = heading?.querySelector('h1');
        if (title) title.textContent = calendar?.name || '';

        const description = calendar?.description || '';
        let subtitle = heading?.querySelector('h1 + p');
        if (!description) {
            subtitle?.remove();
        } else {
            if (heading && !subtitle) {
                subtitle = document.createElement('p');
                subtitle.className = 'max-w-3xl text-sm leading-6 text-[var(--text-soft)]';
                heading.querySelector('h1')?.after(subtitle);
            }
            if (subtitle) subtitle.textContent = description;
        }
    }

    metadataEdit?.addEventListener('click', () => {
        clearMetadataErrors();
        metadataForm?.classList.remove('hidden');
        metadataEdit.setAttribute('aria-expanded', 'true');
        metadataName?.focus();
    });

    metadataCancel?.addEventListener('click', () => {
        resetMetadataForm();
        metadataForm?.classList.add('hidden');
        metadataEdit?.setAttribute('aria-expanded', 'false');
        metadataEdit?.focus();
    });

    metadataName?.addEventListener('input', () => setFieldError(metadataName, metadataNameError, ''));
    metadataDescription?.addEventListener('input', () => setFieldError(metadataDescription, metadataDescriptionError, ''));

    metadataForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (metadataSubmit?.disabled) return;

        clearMetadataErrors();

        const invalid = metadataValidationError({ name: metadataName?.value, description: metadataDescription?.value });
        if (invalid === 'name') {
            setFieldError(metadataName, metadataNameError, metadataForm.dataset.msgRequired || '');
            metadataName?.focus();
            return;
        }
        if (invalid === 'description') {
            setFieldError(metadataDescription, metadataDescriptionError, metadataForm.dataset.msgError || '');
            metadataDescription?.focus();
            return;
        }

        if (metadataSubmit) metadataSubmit.disabled = true;
        if (metadataEdit) metadataEdit.disabled = true;
        if (metadataCancel) metadataCancel.disabled = true;
        if (metadataFeedback) metadataFeedback.textContent = metadataForm.dataset.msgSaving || '';

        try {
            const data = await request(element.dataset.urlMetadata, 'PATCH', metadataPayload({
                name: metadataName?.value,
                description: metadataDescription?.value,
            }));

            renderMetadata(data.calendar);
            metadataForm.classList.add('hidden');
            metadataEdit?.setAttribute('aria-expanded', 'false');
            if (metadataFeedback) metadataFeedback.textContent = metadataForm.dataset.msgSaved || '';
        } catch (error) {
            const fieldErrors = metadataFieldErrors(error.errors);
            setFieldError(metadataName, metadataNameError, fieldErrors.name);
            setFieldError(metadataDescription, metadataDescriptionError, fieldErrors.description);

            if (metadataFeedback) metadataFeedback.textContent = error.message;
            (fieldErrors.name ? metadataName : fieldErrors.description ? metadataDescription : null)?.focus();
        } finally {
            if (metadataSubmit) metadataSubmit.disabled = false;
            if (metadataEdit) metadataEdit.disabled = false;
            if (metadataCancel) metadataCancel.disabled = false;
            if (metadataForm?.classList.contains('hidden')) metadataEdit?.focus();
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
