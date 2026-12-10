import assert from 'node:assert/strict';
import test from 'node:test';
import { gatewayRetry, RETRY_DELAYS_MS } from './gatewayRetry.ts';

const get = (status, headers = {}) => ({ status, config: { url: '/games/1/board', method: 'get', headers } });

test('retries a 502 read, keeping the partial reload props', () => {
    const r = gatewayRetry(get(502, { 'X-Inertia-Partial-Data': 'game,models' }), 0);
    assert.deepEqual(r, { url: '/games/1/board', only: ['game', 'models'], delay: RETRY_DELAYS_MS[0] });
});

test('does not retry other errors or writes', () => {
    assert.equal(gatewayRetry(get(500), 0), null);
    assert.equal(gatewayRetry(get(419), 0), null);
    assert.equal(gatewayRetry({ status: 502, config: { url: '/x', method: 'put' } }, 0), null);
});

test('gives up after the last delay', () => {
    assert.equal(gatewayRetry(get(503), RETRY_DELAYS_MS.length), null);
});
