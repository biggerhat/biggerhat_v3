import assert from 'node:assert/strict';
import { test } from 'node:test';
import { storageUrl, uniqueImageUrls } from './precacheImages.ts';

test('an image path becomes the URL a card asks for, version and all', () => {
    assert.equal(storageUrl('characters/1/a.png'), '/storage/characters/1/a.png');
    assert.equal(storageUrl('/characters/1/a.png?v=2026-12-04'), '/storage/characters/1/a.png?v=2026-12-04');
    assert.equal(storageUrl(null), null);
    assert.equal(storageUrl(''), null);
});

test('a list of paths has each URL once and no blanks', () => {
    assert.deepEqual(uniqueImageUrls(['a.png', null, 'b.png', 'a.png', undefined, '']), ['/storage/a.png', '/storage/b.png']);
});
