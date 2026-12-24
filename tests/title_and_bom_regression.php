<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
require_once __DIR__ . '/../_documint/markdown.php';
require_once __DIR__ . '/../_documint/renderer.php';
require_once __DIR__ . '/../_documint/generated_files.php';
require_once __DIR__ . '/../_documint/search.php';
require_once __DIR__ . '/../_documint/generator.php';
require_once __DIR__ . '/../_documint/web.php';

function expect_contains($expected, $actual, $description)
{
	if (strpos($actual, $expected) === false)
		throw new RuntimeException($description . ': expected ' . var_export($expected, true) . ' in ' . var_export($actual, true));
}

function expect_not_contains($unexpected, $actual, $description)
{
	if (strpos($actual, $unexpected) !== false)
		throw new RuntimeException($description . ': unexpected ' . var_export($unexpected, true) . ' in ' . var_export($actual, true));
}

/*
Delete the generated test site.
*/
function remove_directory($path)
{
	foreach (array_diff(scandir($path), ['.', '..']) as $name)
	{
		$child = $path . '/' . $name;
		is_dir($child) ? remove_directory($child) : unlink($child);
	}
	rmdir($path);
}

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_title_' . bin2hex(random_bytes(6));
$bom = "\xEF\xBB\xBF";
$files = [
	'template.html' => $bom . "<title>{{title}}</title>\n{{body}}\n",
	'tag.md' => "# A & B <T>\n\n{{category Guide}}\n",
	'entity.md' => "# C &amp; D\n",
	'code.md' => "# `vector<T>` guide\n",
	'symbol.md' => "{{title a*b*c `d` _e_}}\n",
	'bracket.md' => "# Array[0 first\n",
	'list.md' => "# List\n\n{{page_list}}\n\n{{category_list Guide}}\n",
	'bom_title.md' => $bom . "{{title With BOM}}\n\n# Heading\n",
	'bom_heading.md' => $bom . "# BOM heading\n",
	'bom_category.md' => $bom . "{{category BomCategory}}\n\n# Categorized\n",
	'bom_extension.md' => $bom . "{{output_extension php}}\n\n# Extension\n",
	'empty.md' => '',
];

try
{
	if (!mkdir($testRoot))
		throw new RuntimeException('Cannot create test directory: ' . $testRoot);
	foreach ($files as $name => $contents)
	{
		if (file_put_contents($testRoot . '/' . $name, $contents) === false)
			throw new RuntimeException('Cannot create test file: ' . $name);
	}

	ob_start();
	try
	{
		generate_site_html(collect_markdown_pages($testRoot, ''), $testRoot, '', 'https://example.test');
	}
	finally
	{
		$log = ob_get_clean();
	}
	if (generation_error_occurred())
		throw new RuntimeException('Unexpected generation error: ' . $log);

	$read = function($name) use ($testRoot) { return (string)file_get_contents($testRoot . '/' . $name); };
	$list = $read('list.html');
	$categoryPage = $read('_page_list/' . get_category_page_file_name('Guide'));

	// Titles are displayed as written in every output.
	expect_contains('<title>A &amp; B &lt;T&gt;</title>', $read('tag.html'), 'page title');
	expect_contains('>A &amp; B &lt;T&gt;</a>', $read('_page_list/index.html'), 'generated page list');
	expect_contains('>A &amp; B &lt;T&gt;</a>', $categoryPage, 'category page');
	expect_contains('<td>A &amp; B &lt;T&gt;</td>', $log, 'generation result table');
	if (substr_count($list, '<a href="/tag.html">A &amp; B &lt;T&gt;</a>') !== 1 || substr_count($list, '>A &amp; B &lt;T&gt;</a>') !== 2)
		throw new RuntimeException('page_list and category_list must escape titles: ' . $list);

	// Entities, code spans, symbols, and brackets keep working.
	expect_contains('<title>C &amp; D</title>', $read('entity.html'), 'entity in page title');
	expect_contains('<a href="/entity.html">C &amp; D</a>', $list, 'entity in page_list');
	expect_contains('<title>vector&lt;T&gt; guide</title>', $read('code.html'), 'code span in page title');
	expect_contains('<a href="/code.html">vector&lt;T&gt; guide</a>', $list, 'code span in page_list');
	expect_contains('<title>a*b*c `d` _e_</title>', $read('symbol.html'), 'symbols in a title tag');
	expect_contains('<a href="/symbol.html">a&#42;b&#42;c &#96;d&#96; &#95;e&#95;</a>', $list, 'symbols in page_list');
	expect_contains('<a href="/bracket.html">Array&#91;0 first</a>', $list, 'unbalanced bracket in page_list');

	// A byte order mark does not change the result.
	expect_contains('<title>With BOM</title>', $read('bom_title.html'), 'title tag after a byte order mark');
	expect_not_contains('{{title', $read('bom_title.html'), 'title tag is not displayed');
	expect_contains('<title>BOM heading</title>', $read('bom_heading.html'), 'heading title after a byte order mark');
	expect_contains('<h1 id="bom-heading">BOM heading</h1>', $read('bom_heading.html'), 'heading after a byte order mark');
	expect_contains('>Categorized</a>', $read('_page_list/' . get_category_page_file_name('BomCategory')), 'category after a byte order mark');
	expect_contains('<h1 id="extension">Extension</h1>', $read('bom_extension.php'), 'output extension after a byte order mark');
	expect_contains('<title>empty</title>', $read('empty.html'), 'empty file');
	foreach (array_merge(glob($testRoot . '/*.html'), glob($testRoot . '/*.php'), glob($testRoot . '/_page_list/*.html')) as $path)
	{
		if (basename($path) !== 'template.html')
			expect_not_contains($bom, (string)file_get_contents($path), 'no byte order mark in ' . basename($path));
	}

	echo "Title and byte order mark regressions passed\n";
}
finally
{
	if (is_dir($testRoot))
		remove_directory($testRoot);
}
