/**
 * Realtime notification client (Laravel Echo + Reverb).
 *
 * The socket is only a hint: every update is re-read from the authenticated
 * /notifications endpoint, so the database stays the source of truth and the
 * UI keeps working when Reverb is disabled or unreachable.
 */

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { createDebounced, parseRealtimeConfig, shouldPoll, userChannelName } from './realtime-logic.js';

let instance = null;
let pollTimer = null;

/**
 * Initializes Echo once per page. Returns null when realtime is disabled.
 *
 * @param {{ onNotification?: (payload: object) => void, onRefresh?: () => void, fallbackIntervalMs?: number }} options
 */
export function initRealtime({ onNotification, onRefresh, fallbackIntervalMs = 60000 } = {}) {
    if (instance) {
        return instance;
    }

    const config = parseRealtimeConfig(window.SGM_REVERB);
    instance = { echo: null, config };

    if (!config) {
        // No Reverb configuration: keep the existing HTTP-based behaviour.
        return instance;
    }

    window.Pusher = Pusher;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: config.authEndpoint,
        auth: {
            headers: {
                'X-CSRF-TOKEN': csrfToken,
            },
        },
    });

    const refresh = createDebounced(() => onRefresh?.(), 500);

    echo.private(userChannelName(config.userId)).listen('.notification.created', (payload) => {
        onNotification?.(payload || {});
        refresh();
    });

    const connection = echo.connector?.pusher?.connection;

    const startPolling = () => {
        if (pollTimer) {
            return;
        }

        pollTimer = setInterval(() => onRefresh?.(), fallbackIntervalMs);
    };

    const stopPolling = () => {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    };

    if (connection) {
        connection.bind('connected', stopPolling);
        connection.bind('disconnected', startPolling);
        connection.bind('unavailable', startPolling);
        connection.bind('failed', startPolling);

        if (shouldPoll(connection.state)) {
            startPolling();
        }
    } else {
        startPolling();
    }

    instance.echo = echo;

    return instance;
}

/**
 * The single Echo instance, or null when realtime is disabled.
 */
export function getEcho() {
    return instance?.echo ?? null;
}

/**
 * Current socket state, or null when realtime is not configured.
 */
export function getConnectionState() {
    const echo = getEcho();

    if (!echo) {
        return null;
    }

    return echo.connector?.pusher?.connection?.state || 'unavailable';
}
