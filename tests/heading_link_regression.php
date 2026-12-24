<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
require_once __DIR__ . '/../_documint/markdown.php';

$path = tempnam(sys_get_temp_dir(), 'documint_heading_link_');

function convert($markdown, $addHeadingIds = true)
{
	global $path;
	file_put_contents($path, $markdown);
	return parse_md($path, [], NULL, $addHeadingIds);
}

function expect_same($expected, $actual, $description)
{
	if ($expected !== $actual)
		throw new RuntimeException($description . ":\nexpected " . var_export($expected, true) . "\nactual   " . var_export($actual, true));
}

/*
Return the IDs of all headings in document order.
*/
function get_heading_ids($html)
{
	preg_match_all('/<h[1-6] id="([^"]*)"/', $html, $matches);
	return array_map('html_entity_decode', $matches[1]);
}

/*
Return the table of contents without line breaks, or an empty string.
*/
function get_toc($html)
{
	return preg_match('/<nav class="documint-toc">(.*?)<\/nav>/s', $html, $match) ? $match[1] : '';
}

try
{
	// IDs are the same as on GitHub.
	$slugs = [
		'Installation' => 'installation',
		'インストール手順' => 'インストール手順',
		'About C#' => 'about-c',
		'1. 準備（必須）' => '1-準備必須',
		'環境 の構築' => '環境-の構築',
		'A & B' => 'a--b',
		'snake_case-name' => 'snake_case-name',
		'ÀÉÎ' => 'àéî',
		'① 開始' => '-開始',
		'`code` and **bold** [link](x.html)' => 'code-and-bold-link',
		'!!!' => 'section',
	];
	foreach ($slugs as $heading => $id)
		expect_same([$id], get_heading_ids(convert('## ' . $heading . "\n")), 'ID of ' . $heading);

	// Repeated headings are numbered on the whole page, across diagrams, HTML blocks, and lists.
	$html = convert("# Same\n\n```mermaid\ngraph TB\n```\n\n## Same\n\n{{html}}\n<p>raw</p>\n{{/html}}\n\n- # Same\n\nSame\n---\n\n> ## Same\n\n## Same-1\n");
	expect_same(['same', 'same-1', 'same-2', 'same-3', 'same-4', 'same-1-1'], get_heading_ids($html), 'repeated headings');

	// IDs in raw HTML keep working, and text in code does not count.
	$html = convert("<a id=\"setup\"></a>\n\n`<p id=\"usage\">`\n\n## Setup\n\n## Usage\n");
	expect_same(['setup-1', 'usage'], get_heading_ids($html), 'raw HTML IDs are reserved');
	$rawTags = [
		'<a id=setup></a>' => true,
		"<a id='setup'></a>" => true,
		'<a class=x ID = setup name=y></a>' => true,
		"<a\n  title=\"a > b\"\n  id=\"setup\"></a>" => true,
		'<p>a < b <a id=setup></a></p>' => true,
		'<style id="setup">p { color: red; }</style>' => true,
		'<script type="text/plain" id=setup>a<b</script>' => true,
		"<script>i<n; // don't\n</script><p id=\"setup\"></p>" => true,
		'<script>"<p id=setup>"</script>' => false,
		'<a title="use id=setup here"></a>' => false,
		'<a data-id=setup></a>' => false,
		'<!-- <a id="setup"></a> -->' => false,
	];
	foreach ($rawTags as $tag => $isReserved)
		expect_same([$isReserved ? 'setup-1' : 'setup'], get_heading_ids(convert("{{html}}\n" . $tag . "\n{{/html}}\n\n## Setup\n")), 'ID in ' . $tag);
	$html = convert("{{html}}\n<h2>Raw</h2>\n{{/html}}\n\n## Raw\n\n{{toc}}\n");
	expect_same(true, strpos($html, '<h2>Raw</h2>') !== false, 'raw headings are not changed');
	expect_same('<ul><li><a href="#raw">Raw</a></li></ul>', get_toc($html), 'raw headings are not in the table of contents');

	// The table of contents can be before the headings, and levels are nested.
	$source = "# Title\n\n{{toc%s}}\n\n## A\n\n### A1\n\n#### A1x\n\n### A2\n\n## B `x` [link](b.html) &lt;T&gt;\n\n#### B deep\n\n## 日本語\n";
	expect_same(
		'<ul><li><a href="#a">A</a><ul><li><a href="#a1">A1</a></li><li><a href="#a2">A2</a></li></ul></li><li><a href="#b-x-link-t">B <code>x</code> link &lt;T&gt;</a></li><li><a href="#%E6%97%A5%E6%9C%AC%E8%AA%9E">日本語</a></li></ul>',
		get_toc(convert(sprintf($source, ''))),
		'default levels'
	);
	$toc = get_toc(convert(sprintf($source, ' 2-4')));
	expect_same(1, substr_count($toc, '<a href="#a1x">A1x</a>'), 'wider range');
	expect_same(substr_count($toc, '<ul>'), substr_count($toc, '</ul>'), 'lists are closed');
	expect_same(substr_count($toc, '<li>'), substr_count($toc, '</li>'), 'items are closed');
	expect_same('<ul><li><a href="#title">Title</a></li></ul>', get_toc(convert(sprintf($source, ' 1'))), 'single level');
	expect_same('<ul><li><a href="#c">C</a></li><li><a href="#b">B</a><ul><li><a href="#d">D</a></li></ul></li></ul>', get_toc(convert("{{toc 2 - 4}}\n\n### C\n\n## B\n\n#### D\n")), 'levels that start deep or skip');
	expect_same('', get_toc(convert("{{toc}}\n\n# Only\n")), 'no headings in the range');

	// Text around the tag, and tags in code, are kept.
	$html = convert("before\n{{toc}}\nafter\n\n## H\n\n`{{toc}}`\n\n```text\n{{toc}}\n```\n");
	expect_same(1, preg_match('/<p>before<\/p>\s*<nav.*<\/nav>\s*<p>after<\/p>/s', $html), 'surrounding text');
	expect_same(1, substr_count($html, '<nav'), 'tag in code is displayed');
	expect_same([], $parseWarnings, 'no warnings');

	// Invalid levels are reported.
	foreach (['4-2', '0', '7', 'all', '2-9'] as $levels)
		expect_same('', get_toc(convert('{{toc ' . $levels . "}}\n\n## H\n")), 'invalid levels ' . $levels);
	expect_same(5, count($parseWarnings), 'invalid levels are reported');

	// The sidebar has no IDs, because they would repeat the IDs of the page.
	$html = convert("#### Tutorial\n\n{{toc}}\n\nSetext\n---\n", false);
	expect_same(true, strpos($html, '<h4>Tutorial</h4>') !== false && strpos($html, '<h2>Setext</h2>') !== false, 'sidebar headings have no IDs');
	expect_same(6, count($parseWarnings), 'table of contents in the sidebar is reported');

	echo "Heading link regressions passed\n";
}
finally
{
	unlink($path);
}
