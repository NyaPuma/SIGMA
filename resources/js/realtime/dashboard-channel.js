/**
 * Live refresh hints for the staff dashboard.
 *
 * The socket only says "something changed"; the dashboard re-fetches its own
 * authorized endpoints. Nothing from the payload is rendered.
 */

import { getConnectionState, getEcho } from './echo.js';
import { createDebounced, dashboardChannelName, isDashboardPayload, shouldPoll } from './realtime-logic.js';

/**
 * Subscribes to the staff dashboard channel once.
 *
 * @param {{ onUpdate?: (payload: object) => void }} options
 */
export function subscribeToDashboard({ onUpdate } = {}) {
    const echo = getEcho();

    if (!echo) {
        return null;
    }

    return echo.private(dashboardChannelName()).listen('.dashboard.updated', (payload) => {
        if (!isDashboardPayload(payload)) {
            return;
        }

        onUpdate?.(payload);
    });
}

/**
 * Polls while a configured socket is unusable. Returns a stop function.
 */
export function startDashboardFallbackPolling(refresh, intervalMs = 60000) {
    const debounced = createDebounced(refresh, 500);

    const timer = setInterval(() => {
        if (document.hidden) {
            return;
        }

        if (shouldPoll(getConnectionState())) {
            debounced();
        }
    }, intervalMs);

    return () => clearInterval(timer);
}
