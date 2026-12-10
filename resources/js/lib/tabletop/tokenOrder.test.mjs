import assert from 'node:assert/strict';
import { test } from 'node:test';
import { orderTokens } from './tokenOrder.ts';

const t = (id, name) => ({ id, name });

test('crew tokens first, then the everyday ones, then the rest alphabetically', () => {
    const all = [t(1, 'Abandoned'), t(2, 'Zeal'), t(3, 'Burning'), t(4, 'Focus'), t(5, 'Adversary'), t(6, 'Bane')];
    const names = orderTokens(all, [6, 2]).map((x) => x.name);
    assert.deepEqual(names, ['Bane', 'Zeal', 'Burning', 'Focus', 'Abandoned', 'Adversary']);
});

test('a crew token that is also an everyday one is listed once, with the crew', () => {
    const names = orderTokens([t(1, 'Slow'), t(2, 'Burning'), t(3, 'Adaptable')], [1]).map((x) => x.name);
    assert.deepEqual(names, ['Slow', 'Burning', 'Adaptable']);
});

test('the list is not changed in place', () => {
    const all = [t(2, 'B'), t(1, 'A')];
    orderTokens(all);
    assert.equal(all[0].name, 'B');
});
