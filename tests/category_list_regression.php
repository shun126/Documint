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

/*
Delete the test site.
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

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_category_' . bin2hex(random_bytes(6));

// File name => categories. Titles are the same as the file names.
$pageCategories = [
	'a-all' => 'Required, Engineer, 2024',
	'b-required' => 'Required',
	'c-engineer' => 'Engineer, 2024',
	'd-other' => 'Other, C#',
	'e-none' => NULL,
];

// Tag arguments => headings and their pages, or NULL when the option is invalid.
$cases = [
	'Required, Engineer' => ['h2 Required' => ['a-all', 'b-required'], 'h2 Engineer' => ['a-all', 'c-engineer']],
	'match=all, Required, Engineer' => ['h2 Required + Engineer' => ['a-all']],
	'match=any, Required, Engineer' => ['h2 Required / Engineer' => ['a-all', 'b-required', 'c-engineer']],
	'match=all, Required, Engineer, 2024' => ['h2 Required + Engineer + 2024' => ['a-all']],
	'match=all, Required' => ['h2 Required' => ['a-all', 'b-required']],
	'match=any, Required, Required' => ['h2 Required' => ['a-all', 'b-required']],
	'match=all, 2024, Engineer' => ['h2 2024 + Engineer' => ['a-all', 'c-engineer']],
	'match=any, C#, Missing' => ['h2 C# / Missing' => ['d-other']],
	'match=all, Required, Missing' => ['h2 Required + Missing' => []],
	'size=3, match=any, Other, Required' => ['h3 Other / Required' => ['a-all', 'b-required', 'd-other']],
	'match=all, size=4, Required, Engineer' => ['h4 Required + Engineer' => ['a-all']],
	'match = ALL , Required, Engineer' => ['h2 Required + Engineer' => ['a-all']],
	'size=3, Missing' => ['h3 Missing' => []],
	'match=both, Required' => NULL,
	'match=all' => NULL,
	'size=3, match=any,' => NULL,
	'size=7, Required' => NULL,
	'match=, Required' => NULL,
];

try
{
	mkdir($testRoot);
	foreach ($pageCategories as $name => $categories)
		file_put_contents($testRoot . '/' . $name . '.md', '# ' . $name . "\n" . ($categories !== NULL ? "\n{{category " . $categories . "}}\n" : ''));
	$pages = collect_markdown_pages($testRoot, '');

	$listPath = $testRoot . '/list.md';
	foreach ($cases as $arguments => $expected)
	{
		$warningCount = count($parseWarnings);
		file_put_contents($listPath, "before\n\n{{category_list " . $arguments . "}}\n\nafter\n");
		$html = parse_md($listPath, $pages, $testRoot . '/list.html');

		$actual = [];
		preg_match_all('/<(h[1-6])\b[^>]*>(.*?)<\/\1>|<a href="([^"]*)">(.*?)<\/a>/', $html, $matches, PREG_SET_ORDER);
		foreach ($matches as $match)
		{
			if ($match[1] !== '')
			{
				$heading = $match[1] . ' ' . html_entity_decode($match[2]);
				$actual[$heading] = [];
			}
			else
			{
				if ($match[3] !== $match[4] . '.html')
					throw new RuntimeException('Wrong link in ' . $arguments . ': ' . $match[0]);
				$actual[$heading][] = $match[4];
			}
		}
		// The order follows the directory listing, which depends on the file system.
		foreach ($actual as $heading => $names)
			sort($actual[$heading]);

		if ($actual !== ($expected !== NULL ? $expected : []))
			throw new RuntimeException('Category list ' . var_export($arguments, true) . ': ' . $html);
		if (strpos($html, '<p>before</p>') === false || strpos($html, '<p>after</p>') === false)
			throw new RuntimeException('Surrounding text is lost in ' . $arguments . ': ' . $html);
		$expectedWarnings = $expected !== NULL ? 0 : 1;
		if (count($parseWarnings) - $warningCount !== $expectedWarnings || ($expected === NULL && end($parseWarnings)['line'] !== 3))
			throw new RuntimeException('Wrong warnings for ' . $arguments);
	}

	// Without names, every category has its own list.
	file_put_contents($listPath, "{{category_list}}\n");
	$html = parse_md($listPath, $pages, $testRoot . '/list.html');
	foreach (['Required', 'Engineer', '2024', 'Other', 'C#'] as $category)
	{
		if (strpos(html_entity_decode($html), '>' . $category . '</h2>') === false)
			throw new RuntimeException('Missing category ' . $category . ': ' . $html);
	}

	echo "Category list regressions passed\n";
}
finally
{
	if (is_dir($testRoot))
		remove_directory($testRoot);
}
