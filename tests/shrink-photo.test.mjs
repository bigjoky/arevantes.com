import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fitWithin, MAX_PHOTO_SIDE } from '../resources/js/lib/shrink-photo.ts';

test('large photos fit the server limit without being distorted', () => {
    assert.deepEqual(fitWithin(3633, 5000, MAX_PHOTO_SIDE), { width: 1744, height: 2400 });
    assert.deepEqual(fitWithin(8000, 6000, MAX_PHOTO_SIDE), { width: 2400, height: 1800 });
    // El peor caso, una foto cuadrada, sigue por debajo de los 6 megapíxeles que admite el servidor.
    const square = fitWithin(7000, 7000, MAX_PHOTO_SIDE);
    assert.ok(square.width * square.height <= 6_000_000);
});

test('small and extreme photos keep a valid size', () => {
    assert.deepEqual(fitWithin(800, 600, MAX_PHOTO_SIDE), { width: 800, height: 600 });
    assert.deepEqual(fitWithin(20000, 3, MAX_PHOTO_SIDE), { width: 2400, height: 1 });
});
