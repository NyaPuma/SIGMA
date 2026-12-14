/**
 * Operating calendar detail actions: activation toggle and equipment assignment.
 *
 * Both call the existing authorized JSON endpoints; the backend owns every
 * rule (activation, effective dates, overlap, inactive calendars).
 */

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
        throw new Error(firstError || data.message || 'Unable to save.');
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

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();

        const submit = document.getElementById('assignCalendarSubmit');
        const feedback = document.getElementById('assignCalendarFeedback');
        const equipmentId = Number(document.getElementById('assignEquipmentId')?.value);
        const effectiveFrom = document.getElementById('assignEffectiveFrom')?.value;

        if (submit) submit.disabled = true;

        try {
            await request(element.dataset.urlEquipments.replace('__ID__', String(equipmentId)), 'POST', {
                operating_calendar_id: Number(element.dataset.calendarId),
                effective_from: effectiveFrom,
            });
            window.location.reload();
        } catch (error) {
            if (feedback) feedback.textContent = error.message;
        } finally {
            if (submit) submit.disabled = false;
        }
    });
}

/** Page-registry entry point. */
export function init()
{
    initOperatingCalendarDetail();
}
