<?php

/*
Run the command line in a copy of _documint, because warnings, exit codes, and
the generated file record depend on the whole generation process.
*/
$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_cleanup_' . bin2hex(random_bytes(6));

function copy_directory($from, $to)
{
	mkdir($to, 0777, true);
	foreach (array_diff(scandir($from), ['.', '..', '.git']) as $name)
	{
		is_dir($from . '/' . $name) ? copy_directory($from . '/' . $name, $to . '/' . $name) : copy($from . '/' . $name, $to . '/' . $name);
	}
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

function put($name, $contents)
{
	global $testRoot;
	$path = $testRoot . '/' . $name;
	if (!is_dir(dirname($path)))
		mkdir(dirname($path), 0777, true);
	if (file_put_contents($path, $contents) === false)
		throw new RuntimeException('Cannot create test file: ' . $path);
}

/*
Generate the site and return the exit code, all output, and the sitemap.
*/
function generate($options = '')
{
	global $testRoot;
	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($testRoot . '/_documint/index.php');
	exec($command . ' --id=admin --password=password --root-url=https://example.test --base-path=docs ' . $options . ' 2>&1', $lines, $code);
	return ['code' => $code, 'output' => implode("\n", $lines), 'sitemap' => (string)file_get_contents($testRoot . '/sitemap.xml')];
}

function check($condition, $description, $result = NULL)
{
	if (!$condition)
		throw new RuntimeException('FAILED: ' . $description . ($result === NULL ? '' : "\n" . $result['output'] . "\n" . $result['sitemap']));
}

function has($text, $expected)
{
	return strpos($text, $expected) !== false;
}

function exists($name)
{
	global $testRoot;
	return is_file($testRoot . '/' . $name);
}

try
{
	copy_directory(__DIR__ . '/../_documint', $testRoot . '/_documint');
	copy($testRoot . '/_documint/config.sample.php', $testRoot . '/_documint/config.php');

	// Valid links do not produce warnings.
	put('index.md', "# Home\n\n[page](guide/page.md#top) [root](/guide/page.md) [web](https://example.com/a.md) [top](#top)\n");
	put('guide/page.md', "# Page\n\n[home](../index.md)\n");
	$result = generate('--strict');
	check($result['code'] === 0 && !has($result['output'], 'WARNING'), 'valid links pass in strict mode', $result);

	// Broken links are reported with their lines, but not inside code.
	put('links.md', "# Links\n\n[a](missing.md)\n\n`[code](code.md)`\n\n```text\n[fence](fence.md)\n```\n\n[b](missing.md \"title\") [r](/none.md) [p](_private/note.md)\n\n[ref]\n\n[ref]: reference.md\n");
	put('_private/note.md', "# Private\n");
	$result = generate();
	check($result['code'] === 0, 'warnings do not fail by default', $result);
	foreach (["links.md:3 Linked Markdown file not found. 'missing.md'", "links.md:11 Linked Markdown file not found. 'missing.md'", "links.md:11 Linked Markdown file not found. '/none.md'",
		"links.md:11 Linked Markdown file is not generated as a page. '_private/note.md'", "links.md:15 Linked Markdown file not found. 'reference.md'"] as $warning)
		check(has($result['output'], $warning), 'broken link is reported: ' . $warning, $result);
	check(!has($result['output'], 'code.md') && !has($result['output'], 'fence.md'), 'links in code are not reported', $result);
	check(substr_count($result['output'], 'WARNING:') === 5, 'each broken link is reported once', $result);
	$result = generate('--strict');
	check($result['code'] === 1, 'strict mode fails when there is a warning', $result);
	unlink($testRoot . '/links.md');
	unlink($testRoot . '/links.html');

	// Links to headings are checked against the complete pages.
	put('guide/setup.md', "# Setup\n\n[install](#install) [back](../index.md#home) [template](#documint-top)\n\n## Install\n\n## インストール手順\n\n## Install\n\n<a id=raw></a><a name=\"old\"></a>\n\n{{html}}\n<script>for (let i = 0; i<n; i++) { /* don't */ }</script>\n<p id=\"after-script\"></p>\n{{/html}}\n");
	put('guide/dynamic.md', "{{output_extension php}}\n# Dynamic\n\n[unknown](#unknown)\n");
	put('sidebar.md', "#### Menu\n\n[setup](guide/setup.md#install) [footer](#documint-footer) [on one page](#install-1)\n");
	put('anchors.md', "# Anchors\n\n" . implode("\n", ['[a](guide/setup.md#install)', '[b](/guide/setup.md#install-1)', '[c](guide/setup.md#インストール手順)', '[d](guide/setup.md#' . rawurlencode('インストール手順') . ')',
		'[e](guide/setup.md#raw)', '[f](guide/setup.md#old)', '[g](guide/setup.md#after-script)', '[h](guide/setup.md#)', '[i](guide/setup.md#TOP)', '[j](#)', '[k](#anchors)', '[l](guide/dynamic.md#unknown)',
		'[m](guide/setup.md#install:~:text=word)', '[n](#:~:text=word)', '[q](#%74op)', '[o](https://example.com/#none)', '`[p](#code)`']) . "\n");
	$result = generate('--strict');
	check($result['code'] === 0 && !has($result['output'], 'WARNING'), 'valid links to headings pass in strict mode', $result);

	put('sidebar.md', "#### Menu\n\n[typo](guide/setup.md#instal) [no ID](#menu)\n");
	put('anchors.md', "# Anchors\n\n[a](guide/setup.md#instal)\n[b](/guide/setup.md#none)\n[c](guide/setup.md#Install)\n[d](#nothing) [e](guide/setup.md#%E3%81%82)\n[f][ref] [g](missing.md#none)\n\n```text\n[h](#fence)\n```\n\n[ref]: guide/setup.md#reference\n[i](guide/setup.md#instal \"title\")\n");
	$result = generate();
	check($result['code'] === 0, 'broken links to headings do not fail by default', $result);
	$warnings = ["sidebar.md:3 Linked heading not found. 'guide/setup.md#instal'", "sidebar.md:3 Linked heading not found. '#menu'", "anchors.md:3 Linked heading not found. 'guide/setup.md#instal'",
		"anchors.md:4 Linked heading not found. '/guide/setup.md#none'", "anchors.md:5 Linked heading not found. 'guide/setup.md#Install'", "anchors.md:6 Linked heading not found. '#nothing'",
		"anchors.md:6 Linked heading not found. 'guide/setup.md#%E3%81%82'", "anchors.md:7 Linked Markdown file not found. 'missing.md#none'", "anchors.md:13 Linked heading not found. 'guide/setup.md#reference'",
		"anchors.md:14 Linked heading not found. 'guide/setup.md#instal'"];
	foreach ($warnings as $warning)
		check(has($result['output'], $warning), 'broken link to a heading is reported: ' . $warning, $result);
	check(substr_count($result['output'], 'WARNING:') === count($warnings), 'each broken link to a heading is reported once', $result);
	check(generate('--strict')['code'] === 1, 'strict mode fails when a heading is missing');

	// The headings of a page that could not be generated are unknown.
	put('anchors.md', "# Anchors\n\n[a](guide/setup.md#none)\n");
	put('sidebar.md', "#### Menu\n");
	put('guide/setup.md', "# Setup\n\n{{html}}\n");
	$result = generate();
	check($result['code'] === 1 && !has($result['output'], 'Linked heading'), 'links to a failed page are not reported', $result);
	foreach (['anchors.md', 'sidebar.md', 'guide/setup.md', 'guide/dynamic.md', 'anchors.html', 'guide/setup.html', 'guide/dynamic.php'] as $name)
		unlink($testRoot . '/' . $name);

	// Every link opens a generated file, including the links of tags in a sidebar.
	$files = [
		'sidebar.md' => "{{category All}}\n\n{{category_list size=4, All}}\n\n{{page_list}}\n\n[page](guide/page.md) [list](_page_list/index.html)\n",
		'part/sidebar.md' => "{{category All}}\n\n{{category_list match=all, All}}\n\n[up](../index.md) [list](../_page_list/index.html)\n",
		'part/deep/page.md' => "# Deep\n\n{{category All, Deep}}\n\n{{category_list}}\n",
		'part/other.md' => "# Other\n\n{{category All}}\n\n[deep](deep/page.md) [root](/part/deep/page.md)\n",
	];
	foreach ($files as $name => $contents)
		put($name, $contents);
	$result = generate('--strict');
	check($result['code'] === 0, 'tags in a sidebar produce no warnings', $result);
	$count = 0;
	foreach (['*.html', 'guide/*.html', 'part/*.html', 'part/deep/*.html', '_page_list/*.html'] as $pattern)
	{
		foreach (glob($testRoot . '/' . $pattern) as $path)
		{
			// This includes the navigation of the default template.
			$html = (string)file_get_contents($path);
			check(!has($html, 'href="/"') && !has($html, 'href="/index.html"') && has($html, 'index.html">Home</a>'), 'navigation is relative', ['output' => $html, 'sitemap' => '']);
			preg_match_all('/<a [^>]*?href="([^"#?:]+)["#?]/', $html, $matches);
			foreach ($matches[1] as $link)
			{
				$target = strpos($link, '/docs/') === 0 ? $testRoot . substr($link, 5) : dirname($path) . '/' . $link;
				check(is_file(rawurldecode($target)), 'link in ' . substr($path, strlen($testRoot)) . ' opens a file: ' . $link);
				$count += 1;
			}
		}
	}
	check($count > 50, 'links are checked: ' . $count);
	foreach (array_keys($files) as $name)
		unlink($testRoot . '/' . $name);
	check(!exists('sidebar.html') && !exists('part/sidebar.html'), 'a sidebar is not a page', $result);
	foreach (['part/deep/page.html', 'part/other.html'] as $name)
		unlink($testRoot . '/' . $name);
	foreach (glob($testRoot . '/_page_list/category-*.html') as $path)
		unlink($path);

	// Outdated files are reported and leave the sitemap, but handwritten HTML stays.
	put('old.md', "# Old\n\n{{category Temporary}}\n");
	put('guide/edited.md', "# Edited\n");
	put('script.md', "{{output_extension php}}\n# Script\n");
	put('handwritten.html', "<p>handwritten</p>\n");
	$result = generate();
	check(has($result['sitemap'], '/docs/old.html') && !has($result['output'], 'WARNING'), 'current pages are in the sitemap', $result);
	$categoryPages = glob($testRoot . '/_page_list/category-*.html');
	check(count($categoryPages) === 1, 'category page is generated');

	foreach (['old.md', 'guide/edited.md', 'script.md'] as $name)
		unlink($testRoot . '/' . $name);
	put('guide/edited.html', "<p>edited by hand</p>\n");
	for ($run = 1; $run <= 2; $run += 1)
	{
		$result = generate();
		check(!has($result['sitemap'], 'old.html') && has($result['output'], 'old.html Outdated generated file'), 'outdated file is excluded and reported in run ' . $run, $result);
		check(exists('old.html') && exists('script.php'), 'nothing is deleted by default', $result);
		check(has($result['sitemap'], '/docs/handwritten.html') && has($result['sitemap'], '/docs/guide/edited.html'), 'handwritten and edited HTML stay in the sitemap', $result);
		check(substr_count($result['output'], 'WARNING:') === 3, 'page, PHP page, and category page are reported', $result);
	}

	// Errors prevent deletion, and the output of a failed page is not outdated.
	put('guide/page.md', "{{output_extension ???}}\n# Page\n");
	$result = generate('--clean');
	check($result['code'] === 1 && exists('old.html') && exists('guide/page.html'), 'nothing is deleted after an error', $result);
	check(has($result['output'], 'not deleted because generation reported an error') && !has($result['output'], 'page.html Outdated'), 'failed page is not outdated', $result);
	put('guide/page.md', "# Page\n\n[home](../index.md)\n");

	// A page that an earlier version generated from a sidebar is outdated.
	put('sidebar.md', "#### Menu\n");
	put('sidebar.html', "<p>old sidebar</p>\n");
	$recordPath = $testRoot . '/_page_list/.generated-files.json';
	$record = json_decode((string)file_get_contents($recordPath), true);
	$record['files']['sidebar.html'] = ['source' => 'sidebar.md', 'sha256' => hash_file('sha256', $testRoot . '/sidebar.html')];
	put('_page_list/.generated-files.json', json_encode($record));
	$result = generate();
	check(has($result['output'], 'sidebar.html Outdated generated file') && !has($result['sitemap'], 'sidebar.html'), 'old page of a sidebar is reported', $result);

	// Only recorded files with unchanged content are deleted.
	$result = generate('--clean --strict');
	check($result['code'] === 0, 'cleanup leaves no warnings', $result);
	check(!exists('old.html') && !exists('script.php') && !exists('sidebar.html') && !is_file($categoryPages[0]), 'outdated files are deleted', $result);
	check(exists('handwritten.html') && exists('guide/edited.html') && exists('guide/page.html') && exists('index.html'), 'other files are kept', $result);

	// A page name can be reused by handwritten HTML.
	put('reused.md', "# Reused\n");
	generate();
	unlink($testRoot . '/reused.md');
	generate();
	put('reused.html', "<p>handwritten</p>\n");
	$result = generate('--clean');
	check(exists('reused.html') && has($result['sitemap'], '/docs/reused.html'), 'handwritten replacement is kept', $result);

	// Switching the mode makes the previous README.html outdated.
	put('manual/README.md', "# Manual\n");
	generate('--mode=site');
	$result = generate('--mode=readme-index --clean');
	check(!exists('manual/README.html') && exists('manual/index.html'), 'output of the previous mode is deleted', $result);

	// The record cannot be used to delete files outside the site or handwritten files.
	$outside = $testRoot . '_outside.html';
	file_put_contents($outside, 'outside');
	$hash = hash('sha256', 'outside');
	put('_page_list/.generated-files.json', json_encode(['version' => 1, 'files' => [
		'../' . basename($outside) => ['source' => 'x.md', 'sha256' => $hash],
		$outside => ['source' => 'x.md', 'sha256' => $hash],
		'handwritten.html' => ['source' => 'x.md', 'sha256' => $hash],
	]]));
	$result = generate('--clean');
	check(is_file($outside) && exists('handwritten.html'), 'unsafe record entries are ignored', $result);
	put('_page_list/.generated-files.json', '{broken');
	$result = generate('--clean');
	check($result['code'] === 0 && exists('handwritten.html'), 'a broken record is ignored', $result);

	echo "Warning and cleanup regressions passed\n";
}
finally
{
	if (is_dir($testRoot))
		remove_directory($testRoot);
	if (isset($outside) && is_file($outside))
		unlink($outside);
}
