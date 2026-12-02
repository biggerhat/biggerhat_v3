import assert from 'node:assert/strict';
import { test } from 'node:test';
import { asksForMarker, asksForTerrain, modelLabel, modelOptions, modelRequirement, setupNotes } from './schemeRequirements.ts';

const crew = [
    { id: 1, display_name: 'Master', station: 'master', cost: 0 },
    { id: 2, display_name: 'Henchman', station: 'henchman', cost: 8 },
    { id: 3, display_name: 'Minion', station: 'minion', cost: 4 },
    { id: 4, display_name: 'Peon', station: 'peon', cost: 1 },
    { id: 5, display_name: 'Unknown cost', station: 'enforcer' },
];

test('a model requirement reads as a label', () => {
    assert.equal(modelLabel(null), '');
    assert.equal(modelLabel({ type: 'select_model', allegiance: 'friendly' }), 'Friendly Model');
    assert.equal(
        modelLabel({ type: 'select_model', unique: true, allegiance: 'enemy', cost_operator: '>=', cost_value: 7 }),
        'Unique Enemy Model (Cost >= 7)',
    );
});

test('the models that fit: the right crew, unique means no minions or peons, the cost test only where the cost is known', () => {
    const other = [{ id: 9, display_name: 'Theirs', station: 'master', cost: 0 }];
    assert.deepEqual(
        modelOptions({ type: 'select_model', allegiance: 'friendly' }, crew, other).map((m) => m.id),
        [1, 2, 3, 4, 5],
    );
    assert.deepEqual(
        modelOptions({ type: 'select_model', allegiance: 'enemy' }, crew, other).map((m) => m.id),
        [9],
    );
    assert.deepEqual(
        modelOptions({ type: 'select_model', allegiance: 'friendly', unique: true }, crew, other).map((m) => m.id),
        [1, 2, 5],
    );
    assert.deepEqual(
        modelOptions({ type: 'select_model', allegiance: 'friendly', cost_operator: '>=', cost_value: 4 }, crew, other).map((m) => m.id),
        [2, 3, 5],
    );
    assert.deepEqual(
        modelOptions({ type: 'select_model', allegiance: 'friendly', cost_operator: '<', cost_value: 4 }, crew, other).map((m) => m.id),
        [1, 4, 5],
    );
    assert.deepEqual(modelOptions(null, crew, other), []);
});

test('what a scheme asks for, and the notes sent for it', () => {
    const reqs = [{ type: 'select_model', allegiance: 'enemy' }, { type: 'select_marker' }];
    assert.equal(modelRequirement(reqs)?.allegiance, 'enemy');
    assert.equal(asksForMarker(reqs), true);
    assert.equal(asksForTerrain(reqs), false);
    assert.equal(asksForTerrain([{ type: 'terrain_note' }]), true);
    assert.equal(setupNotes([], { model: 'x', marker: '', terrain: '' }), null);
    assert.deepEqual(setupNotes(reqs, { model: 'Pandora', marker: '', terrain: '' }), {
        note: null,
        selected_model: 'Pandora',
        selected_marker: null,
        terrain_note: null,
    });
});
