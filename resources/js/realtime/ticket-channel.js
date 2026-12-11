/**
 * Live updates for one ticket's status.
 *
 * The socket only signals that something changed: the page re-fetches the
 * ticket through the authenticated HTTP endpoint and never renders socket
 * payloads as HTML.
 */

import { getConnectionState, getEcho } from './echo.js';
import { isTicketActivityPayload, isTicketStatusPayload, shouldPollTicket, ticketChannelName } from './realtime-logic.js';

/**
 * Subscribes to the ticket's private channel once.
 *
 * @param {number} ticketId
 * @param {{ onStatusChange?: (payload: object) => void }} options
 */
export function subscribeToTicket(ticketId, { onStatusChange, onActivity } = {}) {
    const echo = getEcho();
    const id = Number(ticketId);

    if (!echo || !Number.isInteger(id) || id <= 0) {
        return null;
    }

    return echo.private(ticketChannelName(id))
        .listen('.ticket.status', (payload) => {
            if (!isTicketStatusPayload(payload) || Number(payload.ticket_id) !== id) {
                return;
            }

            onStatusChange?.(payload);
        })
        .listen('.ticket.activity', (payload) => {
            if (!isTicketActivityPayload(payload) || Number(payload.ticket_id) !== id) {
                return;
            }

            onActivity?.(payload);
        });
}

/**
 * Polls the ticket every intervalMs while a configured socket is unusable.
 * Returns a stop function.
 */
export function startTicketFallbackPolling(refresh, intervalMs = 60000) {
    const timer = setInterval(() => {
        if (document.hidden) {
            return;
        }

        if (shouldPollTicket(getConnectionState())) {
            refresh();
        }
    }, intervalMs);

    return () => clearInterval(timer);
}
