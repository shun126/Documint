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
		throw new RuntimeException('FAILED: ' . $description . "\n" . (is_array($details) ? print_r($details, true) : $details));
}

function remove_directory($path)
{
	foreach (array_diff(scandir($path), ['.', '..']) as $name)
	{
		$child = $path . '/' . $name;
		is_dir($child) ? remove_directory($child) : unlink($child);
	}
	rmdir($path);
}

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_structure_' . bin2hex(random_bytes(6));

function generate($mode = 'site')
{
	global $testRoot;
	ob_start();
	try
	{
		generate_site_html(collect_markdown_pages($testRoot, '/base', $mode), $testRoot, '/base', 'https://example.test');
	}
	finally
	{
		$log = ob_get_clean();
	}
	check(!generation_error_occurred(), 'generation succeeds', $log);
}

try
{
	mkdir($testRoot . '/b/template', 0777, true);
	file_put_contents($testRoot . '/template.html', "{{body}}\n");
	// Create the files in an order that is different from the order of their names.
	foreach (['b/page10', 'c', 'b/page2', 'A', 'a2', 'b/page1', 'd'] as $name)
		file_put_contents($testRoot . '/' . $name . '.md', '# ' . $name . "\n\n{{category All}}\n");
	file_put_contents($testRoot . '/links.md', "# links\n\n{{category_list All}}\n\n[file](/b/page1.md#b-page1) [url](/base/b/page1.md?x=1) [query](/c.md?x=1#top)\n");
	generate();

	// Pages are in the order of their names, and numbers are compared by value.
	$names = ['A', 'a2', 'b/page1', 'b/page2', 'b/page10', 'c', 'd'];
	$list = (string)file_get_contents($testRoot . '/_page_list/index.html');
	preg_match_all('/<li><a [^>]*>([^<]*)<\/a><\/li>/', $list, $matches);
	check($matches[1] === array_merge($names, ['links']), 'order of the page list', $list);
	check(preg_match('/^<h1>List of Pages<\/h1><ul>(<li>.*<\/li>)<\/ul>$/', trim($list)) === 1, 'items are in a list', $list);
	$links = (string)file_get_contents($testRoot . '/links.html');
	preg_match_all('/<li><a [^>]*>([^<]*)<\/a><\/li>/', $links, $matches);
	check($matches[1] === $names, 'order of a category list', $links);

	// A link from the root of the site works when the site has a base path.
	foreach (['/base/b/page1.html#b-page1">file<', '/base/b/page1.html?x=1">url<', '/base/c.html?x=1#top">query<'] as $link)
		check(strpos($links, '<a href="' . $link) !== false, 'link from the root of the site: ' . $link, $links);

	// Relative links and images in a sidebar work on pages in every directory.
	file_put_contents($testRoot . '/template.html', "{{body}}\n<aside>{{sidebar}}</aside>\n");
	mkdir($testRoot . '/images');
	file_put_contents($testRoot . '/images/a b.png', 'image');
	file_put_contents($testRoot . '/sidebar.md', "![image](images/a%20b.png?v=1) [list](_page_list/index.html#x) [directory](b/) [page](b/page1.md) [web](https://example.com/a.png) [root](/a.png) [here](#top) [query](?q=1)\n");
	generate();
	$fixed = ['https://example.com/a.png', '/a.png', '#top', '?q=1'];
	$expected = [
		'c.html' => ['images/a%20b.png?v=1', '_page_list/index.html#x', 'b/', 'b/page1.html'],
		'b/page2.html' => ['../images/a%20b.png?v=1', '../_page_list/index.html#x', './', 'page1.html'],
		'_page_list/index.html' => ['../images/a%20b.png?v=1', 'index.html#x', '../b/', '../b/page1.html'],
	];
	foreach ($expected as $file => $relative)
	{
		preg_match_all('/(?:href|src)="([^"]*)"/', explode('<aside>', (string)file_get_contents($testRoot . '/' . $file))[1], $matches);
		check($matches[1] === array_merge($relative, $fixed), 'links of the sidebar in ' . $file, $matches[1]);
	}
	unlink($testRoot . '/sidebar.md');

	// A sidebar is not a page in any list, even when an earlier version generated one.
	file_put_contents($testRoot . '/sidebar.md', "# Menu\n\n{{category All}}\n");
	file_put_contents($testRoot . '/b/sidebar.md', "# Menu\n\n{{category All}}\n");
	file_put_contents($testRoot . '/b/sidebar.html', "<p>old</p>\n");
	file_put_contents($testRoot . '/images/sidebar.html', "<p>handwritten</p>\n");
	file_put_contents($testRoot . '/links.md', "# links\n\n{{page_list}}\n\n{{category_list All}}\n");
	generate();
	check(!is_file($testRoot . '/sidebar.html'), 'no page is generated from a sidebar');
	foreach (['links.html', '_page_list/index.html', '_page_list/' . get_category_page_file_name('All')] as $file)
	{
		$main = explode('<aside>', (string)file_get_contents($testRoot . '/' . $file))[0];
		check(strpos($main, 'Menu') === false && strpos($main, 'sidebar') === false, 'no sidebar in ' . $file, $main);
	}
	preg_match_all('/<loc>([^<]*sidebar[^<]*)<\/loc>/', (string)file_get_contents($testRoot . '/sitemap.xml'), $matches);
	check($matches[1] === ['https://example.test/base/images/sidebar.html'], 'only a handwritten sidebar.html is in the sitemap', $matches[1]);
	foreach (['sidebar.md', 'b/sidebar.md', 'b/sidebar.html', 'images/sidebar.html'] as $name)
		unlink($testRoot . '/' . $name);

	// Links in a template are relative to each page. "Home" is index, README, or the page list.
	file_put_contents($testRoot . '/template.html', "{{home_path}}|{{root_path}}style.css|{{body}}\n");
	$expectHome = function($home, $description) use ($testRoot)
	{
		generate();
		$expected = [
			'c.html' => $home . '|./style.css|',
			'b/page1.html' => '../' . $home . '|../style.css|',
			'_page_list/index.html' => (strpos($home, '_page_list/') === 0 ? substr($home, 11) : '../' . $home) . '|../style.css|',
			'_page_list/' . get_category_page_file_name('All') => (strpos($home, '_page_list/') === 0 ? substr($home, 11) : '../' . $home) . '|../style.css|',
		];
		foreach ($expected as $file => $start)
		{
			$html = (string)file_get_contents($testRoot . '/' . $file);
			check(strpos($html, $start) === 0, $description . ' in ' . $file, $html);
			check(is_file(dirname($testRoot . '/' . $file) . '/' . explode('|', $html)[0]), $description . ' opens a file from ' . $file, $html);
		}
	};
	$expectHome('_page_list/index.html', 'home without an index and README');
	file_put_contents($testRoot . '/b/index.md', "# Not home\n");
	file_put_contents($testRoot . '/README.md', "# Readme\n");
	$expectHome('README.html', 'home with README');
	// The other mode writes index.html, which is outdated after switching back.
	generate('readme-index');
	check(is_file($testRoot . '/index.html'), 'index of the other mode');
	$expectHome('README.html', 'home with an outdated index');
	file_put_contents($testRoot . '/index.html', "<p>handwritten</p>\n");
	$expectHome('index.html', 'home with a handwritten index');
	unlink($testRoot . '/index.html');
	file_put_contents($testRoot . '/index.md', "{{output_extension php}}\n# Home\n");
	$expectHome('index.php', 'home with an index page');

	// A page must not replace the template of the site.
	foreach (['template.md', 'b/Template.md'] as $name)
	{
		file_put_contents($testRoot . '/' . $name, "# Template\n");
		$message = '';
		try
		{
			validate_unique_page_output_paths(collect_markdown_pages($testRoot, ''), $testRoot);
		}
		catch (RuntimeException $e)
		{
			$message = $e->getMessage();
		}
		check(strpos($message, 'reserved for the HTML template') !== false && strpos($message, $name) !== false, $name . ' is rejected', $message);
		unlink($testRoot . '/' . $name);
	}
	file_put_contents($testRoot . '/template.md', "{{output_extension php}}\n# Template\n");
	validate_unique_page_output_paths(collect_markdown_pages($testRoot, ''), $testRoot);

	echo "Site structure regressions passed\n";
}
finally
{
	if (is_dir($testRoot))
		remove_directory($testRoot);
}
