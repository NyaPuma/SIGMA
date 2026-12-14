import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    assignmentError,
    assignmentUrl,
    equipmentSelectionDetails,
    mergeEquipmentSelection,
    selectionState,
} from './assignment.js';

const press = { id: 7, name: 'Hydraulic press', asset_tag: 'AT-7', serial: 'SN-7', room: { name: 'Sala A' } };

test('selecting equipment replaces the stored item', () => {
    assert.equal(mergeEquipmentSelection(null, [press]), press);
});

test('cancelling or confirming an empty selection keeps the stored item', () => {
    assert.equal(mergeEquipmentSelection(press, []), press);
    assert.equal(mergeEquipmentSelection(press, null), press);
});

test('changing the selection stores the new equipment', () => {
    const lathe = { id: 8, name: 'Lathe' };

    assert.equal(mergeEquipmentSelection(press, [lathe]), lathe);
});

test('submission is blocked while a required field is missing', () => {
    assert.equal(assignmentError({ equipmentId: '', effectiveFrom: '2026-12-14' }), 'equipment');
    assert.equal(assignmentError({ equipmentId: '7', effectiveFrom: '' }), 'effective_from');
    assert.equal(assignmentError({ equipmentId: '7', effectiveFrom: '2026-12-14' }), null);
    assert.equal(assignmentError(), 'equipment');
});

test('the assignment URL keeps the existing endpoint template', () => {
    assert.equal(assignmentUrl('/equipments/__ID__/operating-calendar', 7), '/equipments/7/operating-calendar');
    assert.equal(assignmentUrl('', 7), '');
});

test('the secondary line joins only the identifiers that exist', () => {
    assert.equal(equipmentSelectionDetails(press), 'AT-7 · SN-7 · Sala A');
    assert.equal(equipmentSelectionDetails({ name: 'No details' }), '');
});

test('the selection state fills the visible name, hidden id and secondary line', () => {
    assert.deepEqual(selectionState(press), {
        search: 'Hydraulic press',
        hiddenId: '7',
        meta: 'AT-7 · SN-7 · Sala A',
    });
    assert.deepEqual(selectionState(null), { search: '', hiddenId: '', meta: '' });
});
