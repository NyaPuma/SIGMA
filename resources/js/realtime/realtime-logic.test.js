import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createDebounced, dashboardChannelName, isDashboardPayload, isTicketActivityPayload, isTicketStatusPayload, parseRealtimeConfig, shouldPoll, shouldPollTicket, ticketChannelName, userChannelName } from './realtime-logic.js';

test('parseRealtimeConfig returns null when realtime is disabled', () => {
    assert.equal(parseRealtimeConfig(undefined), null);
    assert.equal(parseRealtimeConfig(null), null);
    assert.equal(parseRealtimeConfig({}), null);
    assert.equal(parseRealtimeConfig({ key: '', host: 'localhost', userId: 1 }), null);
    assert.equal(parseRealtimeConfig({ key: 'abc', host: '', userId: 1 }), null);
    assert.equal(parseRealtimeConfig({ key: 'abc', host: 'localhost', userId: 0 }), null);
});

test('parseRealtimeConfig normalizes a valid runtime config', () => {
    const config = parseRealtimeConfig({ key: ' abc ', host: ' ws.example ', port: '8080', scheme: 'https', userId: '3' });

    assert.deepEqual(config, {
        key: 'abc',
        host: 'ws.example',
        port: 8080,
        scheme: 'https',
        userId: 3,
        authEndpoint: '/broadcasting/auth',
    });
});

test('parseRealtimeConfig keeps an explicit auth endpoint and defaults the port', () => {
    const config = parseRealtimeConfig({ key: 'abc', host: 'ws.example', userId: 3, authEndpoint: '/custom/auth' });

    assert.equal(config.authEndpoint, '/custom/auth');
    assert.equal(config.port, 80);
    assert.equal(config.scheme, 'http');
});

test('userChannelName is the private personal channel', () => {
    assert.equal(userChannelName(7), 'App.Models.User.7');
});

test('shouldPoll only for unusable socket states', () => {
    assert.equal(shouldPoll('disconnected'), true);
    assert.equal(shouldPoll('unavailable'), true);
    assert.equal(shouldPoll('failed'), true);
    assert.equal(shouldPoll('connected'), false);
    assert.equal(shouldPoll('connecting'), false);
});

test('createDebounced collapses repeated calls into one run', async () => {
    let calls = 0;
    const debounced = createDebounced(() => {
        calls += 1;
    }, 10);

    debounced();
    debounced();
    debounced();

    assert.equal(calls, 0);

    await new Promise((resolve) => setTimeout(resolve, 25));

    assert.equal(calls, 1);
});

test('ticketChannelName is the private ticket channel', () => {
    assert.equal(ticketChannelName(12), 'tickets.12');
});

test('isTicketStatusPayload accepts only the minimal status envelope', () => {
    assert.equal(isTicketStatusPayload({ ticket_id: 12, status: 'closed', updated_at: 'x' }), true);
    assert.equal(isTicketStatusPayload({ ticket_id: 12 }), false);
    assert.equal(isTicketStatusPayload({ ticket_id: 0, status: 'closed' }), false);
    assert.equal(isTicketStatusPayload({ ticket_id: 12, status: '' }), false);
    assert.equal(isTicketStatusPayload({ status: 'closed' }), false);
    assert.equal(isTicketStatusPayload(null), false);
    assert.equal(isTicketStatusPayload('<img src=x onerror=alert(1)>'), false);
});

test('shouldPollTicket keeps the old behaviour when realtime is not configured', () => {
    assert.equal(shouldPollTicket(null), false);
    assert.equal(shouldPollTicket(undefined), false);
    assert.equal(shouldPollTicket('connected'), false);
    assert.equal(shouldPollTicket('disconnected'), true);
    assert.equal(shouldPollTicket('unavailable'), true);
});

test('isTicketActivityPayload accepts only known activities for a valid ticket', () => {
    assert.equal(isTicketActivityPayload({ ticket_id: 12, activity: 'comment', comment_id: 4 }), true);
    assert.equal(isTicketActivityPayload({ ticket_id: 12, activity: 'assignment', assigned_to: 3 }), true);
    assert.equal(isTicketActivityPayload({ ticket_id: 12, activity: 'parts_consumption' }), true);
    assert.equal(isTicketActivityPayload({ ticket_id: 12, activity: 'deleted' }), false);
    assert.equal(isTicketActivityPayload({ ticket_id: 0, activity: 'comment' }), false);
    assert.equal(isTicketActivityPayload({ activity: 'comment' }), false);
    assert.equal(isTicketActivityPayload('<img src=x>'), false);
    assert.equal(isTicketActivityPayload(null), false);
});

test('dashboard helpers validate the minimal envelope', () => {
    assert.equal(dashboardChannelName(), 'dashboard.staff');
    assert.equal(isDashboardPayload({ reason: 'ticket' }), true);
    assert.equal(isDashboardPayload({ reason: 'stock' }), true);
    assert.equal(isDashboardPayload({ reason: 'everything' }), false);
    assert.equal(isDashboardPayload({}), false);
    assert.equal(isDashboardPayload(null), false);
});
