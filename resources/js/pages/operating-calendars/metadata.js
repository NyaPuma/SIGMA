/**
 * DOM-free helpers of the operating calendar metadata form.
 *
 * Kept apart from operating-calendars-detail.js so Node can test them: the
 * page module imports the browser-only item selector at load time.
 */

export const METADATA_MAX = { name: 120, description: 1000 };

/** PATCH payload: trimmed values, empty description as null. */
export function metadataPayload({ name, description } = {}) {
    const trimmedName = String(name ?? '').trim();
    const trimmedDescription = String(description ?? '').trim();

    return { name: trimmedName, description: trimmedDescription || null };
}

/** Which field blocks submission, if any. The backend stays authoritative. */
export function metadataValidationError({ name, description } = {}) {
    const trimmedName = String(name ?? '').trim();

    if (!trimmedName || trimmedName.length > METADATA_MAX.name) return 'name';
    if (String(description ?? '').trim().length > METADATA_MAX.description) return 'description';

    return null;
}

/** Laravel 422 `errors` object -> first message per editable field. */
export function metadataFieldErrors(errors) {
    const first = (field) => {
        const messages = errors?.[field];

        return Array.isArray(messages) && messages.length > 0 ? String(messages[0]) : '';
    };

    return { name: first('name'), description: first('description') };
}
