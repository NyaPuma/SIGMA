/**
 * Pure helpers for the realtime notification client.
 *
 * Kept free of Echo/Pusher imports so they can be unit-tested with node:test
 * without a browser or a WebSocket server.
 */

/**
 * Normalizes the runtime configuration injected by the Blade partial.
 * Returns null when realtime is disabled or incomplete.
 */
export function parseRealtimeConfig(raw) {
    if (!raw || typeof raw !== 'object') {
        return null;
    }

    const key = typeof raw.key === 'string' ? raw.key.trim() : '';
    const host = typeof raw.host === 'string' ? raw.host.trim() : '';
    const userId = Number(raw.userId);

    if (!key || !host || !Number.isInteger(userId) || userId <= 0) {
        return null;
    }

    const scheme = raw.scheme === 'https' ? 'https' : 'http';
    const port = Number(raw.port) || (scheme === 'https' ? 443 : 80);

    return {
        key,
        host,
        port,
        scheme,
        userId,
        authEndpoint: typeof raw.authEndpoint === 'string' && raw.authEndpoint !== ''
            ? raw.authEndpoint
            : '/broadcasting/auth',
    };
}

export function userChannelName(userId) {
    return `App.Models.User.${userId}`;
}

/**
 * Trailing debounce: repeated calls collapse into one run.
 */
export function createDebounced(fn, delay = 500) {
    let timer = null;

    return (...args) => {
        if (timer) {
            clearTimeout(timer);
        }

        timer = setTimeout(() => {
            timer = null;
            fn(...args);
        }, delay);
    };
}

/**
 * Whether the socket is in a state where HTTP polling must take over.
 */
export function shouldPoll(connectionState) {
    return ['unavailable', 'failed', 'disconnected', 'closed'].includes(String(connectionState || ''));
}

export function ticketChannelName(ticketId) {
    return `tickets.${ticketId}`;
}

/**
 * Rejects anything that is not the minimal status envelope for this ticket.
 */
export function isTicketStatusPayload(payload) {
    if (!payload || typeof payload !== 'object') {
        return false;
    }

    const ticketId = Number(payload.ticket_id);

    return Number.isInteger(ticketId)
        && ticketId > 0
        && typeof payload.status === 'string'
        && payload.status.length > 0;
}

/**
 * The ticket page polls only while a configured socket is unusable.
 * `null` means realtime is not configured at all: keep the old behaviour.
 */
export function shouldPollTicket(connectionState) {
    if (connectionState === null || connectionState === undefined) {
        return false;
    }

    return shouldPoll(connectionState);
}

const TICKET_ACTIVITIES = ['comment', 'assignment', 'parts_consumption'];

/**
 * Rejects anything that is not the minimal activity envelope for this ticket.
 */
export function isTicketActivityPayload(payload) {
    if (!payload || typeof payload !== 'object') {
        return false;
    }

    const ticketId = Number(payload.ticket_id);

    return Number.isInteger(ticketId)
        && ticketId > 0
        && TICKET_ACTIVITIES.includes(payload.activity);
}

export function dashboardChannelName() {
    return 'dashboard.staff';
}

const DASHBOARD_REASONS = ['ticket', 'stock'];

/**
 * Rejects anything that is not the minimal dashboard envelope.
 */
export function isDashboardPayload(payload) {
    return Boolean(payload)
        && typeof payload === 'object'
        && DASHBOARD_REASONS.includes(payload.reason);
}
