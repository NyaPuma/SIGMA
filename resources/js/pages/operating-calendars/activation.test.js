import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createActivationToggle } from './activation.js';

function toggleWith({ confirmed = true, send } = {}) {
    const calls = { confirm: [], send: [], pending: [] };

    const run = createActivationToggle({
        confirmMessage: 'Deactivate?',
        confirm: (message) => {
            calls.confirm.push(message);
            return confirmed;
        },
        send: send || (async (payload) => {
            calls.send.push(payload);
        }),
        onPendingChange: (pending) => calls.pending.push(pending),
    });

    return { run, calls };
}

test('deactivating an active calendar asks for confirmation before sending one request', async () => {
    const { run, calls } = toggleWith();

    assert.equal(await run(true), true);
    assert.deepEqual(calls.confirm, ['Deactivate?']);
    assert.deepEqual(calls.send, [{ active: false }]);
    assert.deepEqual(calls.pending, [true, false]);
});

test('cancelling the confirmation sends no request and never marks pending', async () => {
    const { run, calls } = toggleWith({ confirmed: false });

    assert.equal(await run(true), false);
    assert.deepEqual(calls.confirm, ['Deactivate?']);
    assert.deepEqual(calls.send, []);
    assert.deepEqual(calls.pending, []);
});

test('reactivating an inactive calendar sends no confirmation', async () => {
    const { run, calls } = toggleWith({ confirmed: false });

    assert.equal(await run(false), true);
    assert.deepEqual(calls.confirm, []);
    assert.deepEqual(calls.send, [{ active: true }]);
});

test('repeated invocations while a request is pending cannot duplicate it', async () => {
    let release;
    const gate = new Promise((resolve) => { release = resolve; });
    const sent = [];
    const { run, calls } = toggleWith({
        send: async (payload) => {
            sent.push(payload);
            await gate;
        },
    });

    const first = run(true);
    assert.equal(await run(true), false);
    release();

    assert.equal(await first, true);
    assert.deepEqual(sent, [{ active: false }]);
    assert.deepEqual(calls.confirm, ['Deactivate?']);
});

test('a failed request clears the pending state so the toggle can be retried', async () => {
    let attempts = 0;
    const { run, calls } = toggleWith({
        send: async () => {
            attempts += 1;
            if (attempts === 1) throw new Error('Request failed');
        },
    });

    await assert.rejects(run(true), /Request failed/);
    assert.equal(await run(true), true);
    assert.equal(attempts, 2);
    assert.deepEqual(calls.pending, [true, false, true, false]);
});
