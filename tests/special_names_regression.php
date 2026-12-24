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

function check($condition, $description, $details = '')
{
	if (!$condition)
		throw new RuntimeException('FAILED: ' . $description . "\n" . $details);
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

/*
Return link URLs by their text.
*/
function get_links($html)
{
	preg_match_all('/<a href="([^"]*)">(.*?)<\/a>/', $html, $matches);
	return array_combine($matches[2], array_map('html_entity_decode', $matches[1]));
}

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_names_' . bin2hex(random_bytes(6));
$networkBasePath = '/my%20docs';

// Page titles => file names without extensions.
$pageNames = [
	'Space' => 'my page',
	'Ampersand' => 'R&D',
	'Hash' => 'c#',
	'Parenthesis' => 'a(1',
	'Percent' => '100%25 done',
	'Japanese' => '日本語',
	'Directory' => 'sub dir/x+y',
];
$categories = ['C#', 'C<T>', 'A[0', 'R&D', '&copy;', '__init__', '`code`', 'a\\*b', '2024', '日本語'];

try
{
	mkdir($testRoot . '/sub dir', 0777, true);
	file_put_contents($testRoot . '/template.html', "<title>{{title}}</title>\n{{body}}\n");
	foreach ($pageNames as $title => $name)
		check(file_put_contents($testRoot . '/' . $name . '.md', '# ' . $title . "\n\n{{category Names}}\n") !== false, 'create ' . $name);
	file_put_contents($testRoot . '/list.md', "# List\n\n{{page_list}}\n");
	file_put_contents($testRoot . '/category.md', "# Category\n\n{{category_list Names}}\n");
	file_put_contents($testRoot . '/root.md', "# Root\n\n[hash](/c%23.md) [space](/my%20docs/my%20page.md)\n");
	file_put_contents($testRoot . '/labels.md', "# Labels\n\n{{category " . implode(', ', $categories) . "}}\n");
	file_put_contents($testRoot . '/label_list.md', "# Label list\n\n{{category_list " . implode(', ', $categories) . "}}\n");
	file_put_contents($testRoot . '/hand & written.html', "<p>handwritten</p>\n");

	ob_start();
	try
	{
		generate_site_html(collect_markdown_pages($testRoot, $networkBasePath), $testRoot, $networkBasePath, 'https://example.test');
	}
	finally
	{
		$log = ob_get_clean();
	}
	check(!generation_error_occurred() && !parse_warning_occurred(), 'generation succeeds without warnings', $log);

	// Every list links to the generated file.
	$outputs = [
		'page_list' => ['list.html', $testRoot, $networkBasePath . '/'],
		'category_list' => ['category.html', $testRoot, ''],
		'generated page list' => ['_page_list/index.html', $testRoot, $networkBasePath . '/'],
		'category page' => ['_page_list/' . get_category_page_file_name('Names'), $testRoot, $networkBasePath . '/'],
	];
	foreach ($outputs as $description => list($file, $directory, $prefix))
	{
		$html = (string)file_get_contents($testRoot . '/' . $file);
		$links = get_links($html);
		foreach ($pageNames as $title => $name)
		{
			check(isset($links[$title]), $description . ' has a link to ' . $name, $html);
			$url = $links[$title];
			check(preg_match('/^[A-Za-z0-9\/._~%-]+$/', $url) === 1, $description . ' encodes the link to ' . $name, $url);
			check($prefix === '' || strpos($url, $prefix) === 0, $description . ' keeps the base path', $url);
			$target = $directory . '/' . rawurldecode(substr($url, strlen($prefix)));
			check(is_file($target) && normalize_file_path($target) === normalize_file_path($testRoot . '/' . $name . '.html'), $description . ' links to ' . $name, $url);
		}
	}

	$links = get_links((string)file_get_contents($testRoot . '/root.html'));
	check($links === ['hash' => '/my%20docs/c%23.html', 'space' => '/my%20docs/my%20page.html'], 'links from the site root are resolved', print_r($links, true));

	// The sitemap is valid XML and lists each page once with an encoded URL.
	$sitemap = (string)file_get_contents($testRoot . '/sitemap.xml');
	preg_match_all('/<loc>([^<]*)<\/loc>/', $sitemap, $matches);
	foreach (array_merge(array_values($pageNames), ['hand & written']) as $name)
	{
		$url = 'https://example.test/my%20docs/' . implode('/', array_map('rawurlencode', explode('/', $name . '.html')));
		check(count(array_keys($matches[1], $url, true)) === 1, 'sitemap lists ' . $name . ' once', $sitemap);
	}
	check(preg_match('/&(?!amp;|quot;|apos;|lt;|gt;|#)/', $sitemap) === 0, 'sitemap has no unescaped ampersand', $sitemap);

	// Category names are displayed exactly as written.
	$html = (string)file_get_contents($testRoot . '/labels.html');
	// Category links are relative to the directory that contains _documint, not to this test site.
	preg_match_all('/<a href="[^"]*_page_list\/category-[0-9a-f]+\.html">(.*?)<\/a>/', $html, $matches);
	check(array_map('html_entity_decode', $matches[1]) === $categories && strpos($html, '<T>') === false, 'category links keep names', $html);
	$html = (string)file_get_contents($testRoot . '/label_list.html');
	preg_match_all('/<h2\b[^>]*>(.*?)<\/h2>/', $html, $matches);
	check(array_map('html_entity_decode', $matches[1]) === $categories && strpos($html, '<T>') === false, 'category headings keep names', $html);

	// An outdated file with a special name also leaves the sitemap.
	unlink($testRoot . '/R&D.md');
	ob_start();
	try
	{
		generate_site_html(collect_markdown_pages($testRoot, $networkBasePath), $testRoot, $networkBasePath, 'https://example.test');
	}
	finally
	{
		ob_get_clean();
	}
	check(strpos((string)file_get_contents($testRoot . '/sitemap.xml'), 'R%26D') === false, 'outdated file with a special name is excluded');

	echo "Special name regressions passed\n";
}
finally
{
	if (is_dir($testRoot))
		remove_directory($testRoot);
}
