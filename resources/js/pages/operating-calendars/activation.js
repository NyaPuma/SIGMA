/**
 * DOM-free activation toggle of the operating calendar detail page.
 *
 * Kept apart from operating-calendars-detail.js so Node can test it: the
 * page module imports the browser-only item selector at load time.
 *
 * Deactivating requires confirmation; reactivating does not. The backend
 * owns every rule (inactive calendars are simply not assignable again), so
 * this only guards the click: cancel sends nothing, and a second invocation
 * while a request is in flight is a no-op.
 */
export function createActivationToggle({ confirmMessage, confirm, send, onPendingChange } = {}) {
    let pending = false;

    return async function runActivationToggle(active) {
        if (pending) return false;

        if (active && !confirm(confirmMessage)) return false;

        pending = true;

        try {
            onPendingChange?.(true);
            await send({ active: !active });
            return true;
        } finally {
            pending = false;
            onPendingChange?.(false);
        }
    };
}
