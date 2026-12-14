import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    buildItemsQuery,
    equipmentIdentifier,
    equipmentLocation,
    extractItems,
    itemsEndpoint,
} from './item-selector-logic.js';

test('builds the selector query with server-side search and page size', () => {
    assert.equal(buildItemsQuery('', 100), 'per_page=100');
    assert.equal(buildItemsQuery('  press  ', 100), 'per_page=100&q=press');
});

test('keeps the equipment and part listing endpoints', () => {
    assert.equal(itemsEndpoint('equipment'), '/equipments');
    assert.equal(itemsEndpoint('part'), '/stock/parts');
});

test('reads equipments from the paginator envelope', () => {
    const payload = {
        equipments: {
            data: [{ id: 1, name: 'Press' }],
            current_page: 1,
            last_page: 2,
            total: 16,
        },
    };

    assert.deepEqual(extractItems(payload, 'equipment'), [{ id: 1, name: 'Press' }]);
});

test('reads parts from a plain collection and unwraps resources', () => {
    assert.deepEqual(extractItems({ parts: [{ id: 2, name: 'Bolt' }] }, 'part'), [{ id: 2, name: 'Bolt' }]);
    assert.deepEqual(extractItems({ equipments: { data: [{ data: { id: 3 } }] } }, 'equipment'), [{ id: 3 }]);
});

test('returns no items for an unexpected payload', () => {
    assert.deepEqual(extractItems({}, 'equipment'), []);
    assert.deepEqual(extractItems(null, 'part'), []);
});

test('labels equipment with the real API fields, never undefined', () => {
    assert.equal(equipmentIdentifier({ asset_tag: 'AT-1', serial: 'SN-1' }), 'AT-1');
    assert.equal(equipmentIdentifier({ serial: 'SN-1' }), 'SN-1');
    assert.equal(equipmentIdentifier({}), '');
    assert.equal(equipmentLocation({ room: { name: 'Sala A' } }), 'Sala A');
    assert.equal(equipmentLocation({}), '');
});
