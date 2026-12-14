import assert from 'node:assert/strict';
import test from 'node:test';
import { posterFromPrompt, posterFilename, wrapLines } from '../../resources/js/lib/poster.js';

test('Phewa travel poster preserves the title and omits provider controls', () => {
    const design = posterFromPrompt('[succeed] Sunrise over Phewa Lake [duplicate]', '1024x1536');
    assert.equal(design.title, 'Sunrise over Phewa Lake');
    assert.equal(design.art, 'phewa');
    assert.equal(posterFilename(design), 'sunrise-over-phewa-lake-1024x1536.png');
});

test('a headline and event details produce editable copy and appropriate artwork', () => {
    const design = posterFromPrompt('Synth Sessions | Live in Pokhara\nFriday 7 PM', '1536x1024');
    assert.equal(design.art, 'graphic');
    assert.equal(design.title, 'Synth Sessions');
    assert.equal(design.caption, 'Live in Pokhara   ·   Friday 7 PM');
    assert.equal(posterFromPrompt('Sunset in the hills').art, 'landscape');
    assert.equal(posterFromPrompt('[succeed]').title, 'Sunrise over Phewa Lake');
});

test('long and multilingual headlines wrap without splitting surrogate pairs', () => {
    const design = posterFromPrompt('🌄'.repeat(4000));
    assert.equal([...design.title].length, 72);
    assert.equal(posterFilename(design), 'poster-1024x1024.png');
    assert.deepEqual(wrapLines('雪山 Sunrise 🌄', line => [...line].length <= 5), ['雪山', 'Sunri', 'se 🌄']);
    assert.deepEqual(wrapLines('    ', () => true), []);
});
