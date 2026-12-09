import assert from 'node:assert/strict';
import { test } from 'node:test';
import { baseLabel, modelLabels, shortName } from './labels.ts';

test('a base is labelled with the initial of each word, not counting "the", "and" and "of"', () => {
    assert.equal(baseLabel('Grave Goo'), 'GG');
    assert.equal(baseLabel('Austera and Twigge'), 'AT');
    assert.equal(baseLabel('The Kurgan'), 'Ku');
    assert.equal(baseLabel('The Damned'), 'Da');
    assert.equal(baseLabel('The Clampetts'), 'Cl');
    assert.equal(baseLabel('Rusty Alyce, Trigger Happy'), 'RA');
    assert.equal(baseLabel('Lady Justice'), 'LJ');
    assert.equal(baseLabel('Hollow Waif (Sculpt 2)'), 'HW');
});

test('a name shows without its title', () => {
    assert.equal(shortName('Rusty Alyce, Trigger Happy'), 'Rusty Alyce');
    assert.equal(shortName('Pandora'), 'Pandora');
});

test('bases that would read the same are numbered, and the others are left alone', () => {
    const labels = modelLabels([
        { id: '1', name: 'Grave Goo' },
        { id: '2', name: 'Grave Goo' },
        { id: '3', name: 'The Kurgan' },
        { id: '4', name: 'The Damned' },
        { id: '5', name: 'Hollow Waif' },
        { id: '6', name: 'Howling Wolf' },
    ]);
    assert.equal(labels.get('1'), 'GG1');
    assert.equal(labels.get('2'), 'GG2');
    assert.equal(labels.get('3'), 'Ku');
    assert.equal(labels.get('4'), 'Da');
    assert.equal(labels.get('5'), 'HW1');
    assert.equal(labels.get('6'), 'HW2');
});
