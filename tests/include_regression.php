<?php

define('DOCUMINT_PLANTUML_SERVER_URL', 'https://plantuml.example.com');

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
require_once __DIR__ . '/../_documint/markdown.php';

$reportedErrors = [];

/*
Record include errors instead of displaying them.
*/
function display_generation_error($e)
{
	global $reportedErrors;
	$reportedErrors[] = $e->getMessage();
}

function expect_contains($expected, $actual, $description)
{
	if (strpos($actual, $expected) === false)
		throw new RuntimeException($description . ': expected ' . var_export($expected, true) . ' in ' . var_export($actual, true));
}

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_include_' . bin2hex(random_bytes(6));

// Markdown would turn the indented paragraph after the blank line into a code block.
$fragment = "<div>\n    <p>first</p>\n\n    <p>second *star*</p>\n</div>\n";
$diagram = "@startuml\nclass Included\n\nclass Second\n@enduml\n";
$files = [
	'part.html' => $fragment,
	'part.htm' => $fragment,
	'diagram.pu' => $diagram,
	'part.md' => "included **bold**\n",
];

// File names that need more than ASCII letters, digits, dots, and slashes.
$specialNames = ['my-part.txt', 'my_part.txt', 'my part (1).txt', '部品.txt'];
foreach ($specialNames as $name)
	$files[$name] = "included **bold**\n";
$files['bom.txt'] = "\xEF\xBB\xBF# With BOM\n";

/*
Render a page that includes one file between two Markdown paragraphs.
*/
function render_include($testRoot, $filename)
{
	$path = $testRoot . '/page.md';
	if (file_put_contents($path, "before **one**\n\n{{{ " . $filename . " }}}\n\nafter **two**\n") === false)
		throw new RuntimeException('Cannot create test file: ' . $path);

	$html = parse_md($path, []);
	expect_contains('<p>before <strong>one</strong></p>', $html, $filename . ' keeps the preceding Markdown');
	expect_contains('<p>after <strong>two</strong></p>', $html, $filename . ' keeps the following Markdown');
	return $html;
}

try
{
	if (!mkdir($testRoot))
		throw new RuntimeException('Cannot create test directory: ' . $testRoot);
	foreach ($files as $name => $contents)
	{
		if (file_put_contents($testRoot . '/' . $name, $contents) === false)
			throw new RuntimeException('Cannot create test file: ' . $name);
	}

	expect_contains($fragment, render_include($testRoot, 'part.html'), '.html is included as is');
	expect_contains($fragment, render_include($testRoot, 'part.htm'), '.htm is included as is');
	expect_contains('<img src="https://plantuml.example.com/svg/' . encodep($diagram) . '"', render_include($testRoot, 'diagram.pu'), '.pu is rendered by the configured PlantUML server');
	expect_contains('<p>included <strong>bold</strong></p>', render_include($testRoot, 'part.md'), '.md is converted as Markdown');
	foreach ($specialNames as $name)
		expect_contains('<p>included <strong>bold</strong></p>', render_include($testRoot, $name), $name . ' is included');
	expect_contains('<h1 id="with-bom">With BOM</h1>', render_include($testRoot, 'bom.txt'), 'byte order mark is removed from an included file');
	if ($reportedErrors !== [])
		throw new RuntimeException('Unexpected include error: ' . implode(' / ', $reportedErrors));

	render_include($testRoot, 'missing.md');
	if (count($reportedErrors) !== 1)
		throw new RuntimeException('A missing include must report exactly one error');
	expect_contains("line 3", $reportedErrors[0], 'missing include reports its line');

	$reportedErrors = [];
	render_include($testRoot, 'my-missing.md');
	if (count($reportedErrors) !== 1)
		throw new RuntimeException('A missing include with a hyphen must report exactly one error');

	$reportedErrors = [];
	file_put_contents($testRoot . '/page.md', "Write `{{{ my-part.txt }}}` to include a file.\n");
	expect_contains('<code>{{{ my-part.txt }}}</code>', parse_md($testRoot . '/page.md', []), 'an include tag in inline code is not processed');

	// The file has no line break at its end, but the next line is still a heading.
	file_put_contents($testRoot . '/part.md', 'included **bold**');
	file_put_contents($testRoot . '/page.md', "{{{ part.md }}}\n## Next\n");
	expect_contains("<p>included <strong>bold</strong></p>\n<h2 id=\"next\">Next</h2>", parse_md($testRoot . '/page.md', []), 'line after an included file');

	// Two braces are plain text, even when a file with that name exists.
	file_put_contents($testRoot . '/page.md', "Hello {{ user.name }} world\n\n{{ part.md }}\n");
	$html = parse_md($testRoot . '/page.md', []);
	expect_contains('<p>Hello {{ user.name }} world</p>', $html, 'two braces are displayed as text');
	expect_contains('<p>{{ part.md }}</p>', $html, 'two braces do not include a file');
	if ($reportedErrors !== [])
		throw new RuntimeException('Unexpected include error: ' . implode(' / ', $reportedErrors));

	echo "Include regressions passed\n";
}
finally
{
	foreach (array_merge(array_keys($files), ['page.md']) as $name)
	{
		if (is_file($testRoot . '/' . $name))
			unlink($testRoot . '/' . $name);
	}
	if (is_dir($testRoot))
		rmdir($testRoot);
}
