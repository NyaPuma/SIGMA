import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createDebounced, parseRealtimeConfig, shouldPoll, userChannelName } from './realtime-logic.js';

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
