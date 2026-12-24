'use strict';

const assert = require('assert');
const { createField, createIndex, createResultUrl, createSnippet, findSection, search, splitMatches } = require('../_documint/search.js');

/* Create a page from [ID, heading, text] sections. */
const createPage = (url, title, categories, sections) => ({ url, title, categories, sections: sections.map(([id, heading, text]) => ({ id, heading, text })) });

const index = createIndex({
	version: 2,
	pages: [
		createPage('body.html', 'Other', [], [['', '', 'Install install install'], ['more', '', 'install install install. 開発環境の構築']]),
		createPage('heading.html', 'Manual', [], [['how-to-install', 'How to install', '']]),
		createPage('title.html', 'Install Guide', ['C#'], [['', '', 'サーバーの設定']]),
		createPage('exact.html', 'Install', ['Guide'], [['gpu', 'ＧＰＵ', '']])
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

// The text of all sections counts up to five times.
assert.strictEqual(search(index, 'install').results.pop().score, 5);

// A result opens the section that matches best.
const [page] = createIndex({
	version: 2,
	pages: [createPage('setup.html', 'Setup', ['Guide'], [
		['', '', 'Install the server first.'],
		['server-settings', 'Server settings', 'Set the port number.'],
		['port', 'Port', 'The number is 8080.'],
		['c--設定', 'C# & 設定', '設定ファイルのポート番号']
	])]
});
const open = (query) => createResultUrl(page, findSection(page, search([page], query).words));
assert.strictEqual(open('8080'), 'setup.html#port');
// The text before the first heading is the top of the page.
assert.strictEqual(open('install'), 'setup.html');
// A heading is better than body text, and more words are better than a heading.
assert.strictEqual(open('server'), 'setup.html#server-settings');
assert.strictEqual(open('port'), 'setup.html#port');
assert.strictEqual(open('server first'), 'setup.html');
assert.strictEqual(open('set number'), 'setup.html#server-settings');
// Words in the title or only in a category do not choose a section.
assert.strictEqual(open('setup'), 'setup.html');
assert.strictEqual(open('setup 8080'), 'setup.html#port');
assert.strictEqual(open('guide'), 'setup.html');
// IDs are encoded.
assert.strictEqual(open('設定'), 'setup.html#c--%E8%A8%AD%E5%AE%9A');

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
