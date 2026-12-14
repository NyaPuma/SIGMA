/**
 * DOM-free helpers of the operating calendar equipment assignment form.
 *
 * Kept apart from operating-calendars-detail.js so Node can test them: the
 * page module imports the browser-only item selector at load time.
 */

/**
 * Applies a modal result to the current selection. An empty result (cancel or
 * confirm with nothing picked) must keep what was already selected.
 */
export function mergeEquipmentSelection(current, selected) {
    return Array.isArray(selected) && selected.length > 0 ? selected[0] : current;
}

/** Secondary line under the selected equipment name. */
export function equipmentSelectionDetails(item) {
    return [item?.asset_tag, item?.serial, item?.room?.name].filter(Boolean).join(' · ');
}

/** Visible form state of a selection. A null item clears every field. */
export function selectionState(item) {
    return {
        search: item?.name || '',
        hiddenId: item ? String(item.id) : '',
        meta: equipmentSelectionDetails(item),
    };
}

/**
 * Which field blocks submission, if any. The backend still validates the
 * assignment; this only avoids a request with an obviously missing value.
 */
export function assignmentError({ equipmentId, effectiveFrom } = {}) {
    if (!equipmentId) return 'equipment';
    if (!effectiveFrom) return 'effective_from';
    return null;
}

/** Fills the equipment id into the existing assignment URL template. */
export function assignmentUrl(template, equipmentId) {
    return String(template || '').replace('__ID__', String(equipmentId));
}
