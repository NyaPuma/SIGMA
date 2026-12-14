/**
 * DOM-free helpers of the shared item selector modal.
 *
 * They live apart from item-selector-modal.js so Node can test them: the modal
 * itself imports browser-only modules at load time.
 */

/** Query string sent to the listing endpoints (server-side search). */
export function buildItemsQuery(query = '', pageSize = 100) {
    const params = new URLSearchParams({ per_page: String(pageSize) });
    if (query.trim()) params.set('q', query.trim());
    return params.toString();
}

/** Listing endpoint of each selectable item type. */
export function itemsEndpoint(itemType) {
    return itemType === 'part' ? '/stock/parts' : '/equipments';
}

/**
 * Items from either a paginator (`{ equipments: { data: [] } }`) or a plain
 * collection (`{ parts: [] }`), unwrapping resource envelopes when present.
 */
export function extractItems(payload, itemType) {
    const collection = payload?.[itemType === 'part' ? 'parts' : 'equipments'];
    const items = Array.isArray(collection)
        ? collection
        : Array.isArray(collection?.data)
            ? collection.data
            : [];

    return items.map((item) => item?.data ?? item);
}

/** Secondary identifier shown under the equipment name. */
export function equipmentIdentifier(item) {
    return item?.asset_tag || item?.serial || '';
}

/** Location shown on the right of an equipment row. */
export function equipmentLocation(item) {
    return item?.room?.name || '';
}
