'use strict';

const assert = require('assert');
const { createField, createIndex, createSnippet, search, splitMatches } = require('../_documint/search.js');

const index = createIndex({
	version: 1,
	pages: [
		{ url: 'body.html', title: 'Other', headings: [], categories: [], text: 'Install install install install install install. 開発環境の構築' },
		{ url: 'heading.html', title: 'Manual', headings: ['How to install'], categories: [], text: '' },
		{ url: 'title.html', title: 'Install Guide', headings: [], categories: ['C#'], text: 'サーバーの設定' },
		{ url: 'exact.html', title: 'Install', headings: ['ＧＰＵ'], categories: ['Guide'], text: '' }
	]
});
const find = (query) => search(index, query).results.map((result) => result.page.url);

// Better matches come first: exact title, title, heading, then body text.
assert.deepStrictEqual(find('install'), ['exact.html', 'title.html', 'heading.html', 'body.html']);
// Every word must match, in any field.
assert.deepStrictEqual(find('install サーバー'), ['title.html']);
assert.deepStrictEqual(find('install missing'), []);
assert.deepStrictEqual(find('   '), []);
// Japanese matches without spaces, and full-width characters match half-width ones.
assert.deepStrictEqual(find('環境の構'), ['body.html']);
assert.deepStrictEqual(find('gpu'), ['exact.html']);
assert.deepStrictEqual(find('ＩＮＳＴＡＬＬ　ｻｰﾊﾞｰ'), ['title.html']);
assert.deepStrictEqual(find('c#'), ['title.html']);
// Regular expression characters are ordinary text.
assert.deepStrictEqual(find('.*'), []);

// Overlapping and adjacent matches are joined, and the text is unchanged.
const parts = splitMatches(createField('abcabc x ABC'), ['abc', 'bca']);
assert.deepStrictEqual(parts, [{ text: 'abcabc', isMatch: true }, { text: ' x ', isMatch: false }, { text: 'ABC', isMatch: true }]);
assert.deepStrictEqual(splitMatches(createField('plain'), ['none']), [{ text: 'plain', isMatch: false }]);

// Lower case conversion must not move positions.
const turkish = createField('İİİ target');
assert.strictEqual(turkish.text.length, turkish.lower.length);
assert.deepStrictEqual(splitMatches(turkish, ['target']).pop(), { text: 'target', isMatch: true });

// Snippets surround the first match and never cut a surrogate pair in half.
const snippet = createSnippet(createField('a'.repeat(200) + 'needle' + 'b'.repeat(200)), ['needle']);
assert.ok(snippet.text.startsWith('…') && snippet.text.endsWith('…') && snippet.text.includes('needle'));
assert.strictEqual(snippet.text.length, snippet.lower.length);
for (let length = 28; length < 34; length += 1) {
	const pairs = createSnippet(createField('𠮷'.repeat(length) + 'x' + '𠮷'.repeat(100)), ['x']);
	assert.ok(!/^…?[\uDC00-\uDFFF]|[\uD800-\uDBFF]…?$/.test(pairs.text), pairs.text);
}
assert.strictEqual(createSnippet(createField('short'), ['none']).text, 'short');

console.log('Search script regressions passed');
