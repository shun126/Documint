<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
require_once __DIR__ . '/../_documint/markdown.php';

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_reference_' . bin2hex(random_bytes(6));
mkdir($directory);
$path = $directory . DIRECTORY_SEPARATOR . 'index.md';
$includedPath = $directory . DIRECTORY_SEPARATOR . 'part.html';

function convert($markdown, $pages = [])
{
	global $path;
	file_put_contents($path, $markdown);
	return parse_md($path, $pages, dirname($path) . DIRECTORY_SEPARATOR . 'index.html');
}

/*
Return the targets of all links outside the table of contents.
*/
function get_links($html)
{
	preg_match_all('/<a href="([^"#]*)"/', $html, $matches);
	return $matches[1];
}

function expect_same($expected, $actual, $description)
{
	if ($expected !== $actual)
		throw new RuntimeException($description . ":\nexpected " . var_export($expected, true) . "\nactual   " . var_export($actual, true));
}

try
{
	file_put_contents($includedPath, "<p>part</p>\n");

	// These tags divide a page into parts. A definition works before and after them.
	$separators = [
		'nothing' => '',
		'table of contents' => '{{toc}}',
		'HTML block' => "{{html}}\n<p>raw</p>\n{{/html}}",
		'included HTML' => '{{{ part.html }}}',
		'mermaid' => "```mermaid\ngraph TB\n```",
		'source' => "```source\n<p>source</p>\n```",
	];
	foreach ($separators as $name => $separator)
	{
		$html = convert("[guide][ref] and [Ref]\n\n" . $separator . "\n\n## Heading\n\n[ref]: setup.md \"Title\"\n");
		expect_same(['setup.html', 'setup.html'], get_links($html), 'definition after: ' . $name);
		expect_same(2, substr_count($html, 'title="Title"'), 'title of the definition: ' . $name);
		expect_same(false, strpos($html, '[ref]:'), 'definition is not displayed: ' . $name);
		expect_same(['setup.html'], get_links(convert("[ref]: setup.md\n\n" . $separator . "\n\n- [guide][ref]\n")), 'definition before: ' . $name);
	}
	expect_same(['a.html', 'a.html', 'b.html'], get_links(convert("[x][1]\n\n{{toc}}\n\n[y][1]\n\n```mermaid\ngraph TB\n```\n\n[z][2]\n\n[1]: a.md\n[2]: b.md\n")), 'number as a name');

	// A part uses its own definition first, and then the first one on the page.
	$html = convert("[x][ref]\n\n[ref]: a.md\n\n{{html}}\n<hr>\n{{/html}}\n\n[y][ref]\n\n[ref]: b.md\n\n{{html}}\n<hr>\n{{/html}}\n\n[z][ref]\n");
	expect_same(['a.html', 'b.html', 'a.html'], get_links($html), 'same name in some parts');

	// Definitions in code are text, and a page does not use the definitions of another page.
	$html = convert("[guide][ref]\n\n{{toc}}\n\n```text\n[ref]: setup.md\n```\n");
	expect_same([], get_links($html), 'definition in code');
	expect_same(1, substr_count($html, '<p>[guide][ref]</p>'), 'unknown reference is displayed');

	// A broken link is reported once, with the line of its definition.
	expect_same([], $parseWarnings, 'no warnings without pages');
	convert("[guide][ref]\n\n{{toc}}\n\n[ref]: nothing.md\n", [new PageInfomation('Index', $path, 'index.html', $directory . DIRECTORY_SEPARATOR . 'index.html', [])]);
	expect_same([5], array_column(array_values($parseWarnings), 'line'), 'line of a broken link');

	echo "Reference link regressions passed\n";
}
finally
{
	foreach ([$path, $includedPath] as $file)
		if (is_file($file))
			unlink($file);
	rmdir($directory);
}
