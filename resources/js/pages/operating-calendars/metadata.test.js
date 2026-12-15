import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    METADATA_MAX,
    metadataFieldErrors,
    metadataPayload,
    metadataValidationError,
} from './metadata.js';

test('the payload trims values and sends an empty description as null', () => {
    assert.deepEqual(metadataPayload({ name: '  Plant  ', description: '  Main line  ' }), {
        name: 'Plant',
        description: 'Main line',
    });
    assert.deepEqual(metadataPayload({ name: 'Plant', description: '   ' }), { name: 'Plant', description: null });
    assert.deepEqual(metadataPayload({ name: 'Plant' }), { name: 'Plant', description: null });
});

test('a missing name blocks submission', () => {
    assert.equal(metadataValidationError({ name: '' }), 'name');
    assert.equal(metadataValidationError({ name: '   ', description: 'x' }), 'name');
    assert.equal(metadataValidationError({ name: 'Plant', description: '' }), null);
});

test('length limits match the backend rules', () => {
    assert.deepEqual(METADATA_MAX, { name: 120, description: 1000 });
    assert.equal(metadataValidationError({ name: 'a'.repeat(121) }), 'name');
    assert.equal(metadataValidationError({ name: 'Plant', description: 'a'.repeat(1001) }), 'description');
    assert.equal(metadataValidationError({ name: 'a'.repeat(120), description: 'a'.repeat(1000) }), null);
});

test('field errors keep the first server message per field', () => {
    assert.deepEqual(
        metadataFieldErrors({ name: ['The name field is required.'], description: ['Too long.'] }),
        { name: 'The name field is required.', description: 'Too long.' },
    );
    assert.deepEqual(metadataFieldErrors(undefined), { name: '', description: '' });
    assert.deepEqual(metadataFieldErrors({ name: [] }), { name: '', description: '' });
});
