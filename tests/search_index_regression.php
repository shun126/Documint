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
Return the text of all sections of a page.
*/
function get_text($page)
{
	return implode(' ', array_filter(array_column($page['sections'], 'text'), 'strlen'));
}

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_search_' . bin2hex(random_bytes(6));

function generate($clean = false)
{
	global $testRoot;
	ob_start();
	try
	{
		generate_site_html(collect_markdown_pages($testRoot, '/docs'), $testRoot, '/docs', 'https://example.test', $clean);
	}
	finally
	{
		$log = ob_get_clean();
	}
	check(!generation_error_occurred(), 'generation succeeds', $log);
}

try
{
	mkdir($testRoot . '/sub dir', 0777, true);
	file_put_contents($testRoot . '/template.html', "<title>{{title}}</title>\n{{search}}\n{{body}}\n");
	file_put_contents($testRoot . '/sidebar.md', "sidebaronly\n");
	file_put_contents($testRoot . '/sub dir/R&D.md', "# A &amp; B <T>\n\n{{category Guide, C#}}\n\n## Install `tool`\n\n検索は環境の\n構築に**重要**です。\n\n改行の\n**隣の装飾**\nも、[リンク](https://example.com/)\nの前後\nも（\n括弧も）つながる。\n\n別の段落。\n\n次の段落。\n\n- 項目一\n- 項目二\n\nEnglish words\n*stay*\napart\n\n- one\n- two\n\n```cpp\nif (a < b) run();\n```\n");
	file_put_contents($testRoot . '/noise.md', "# Noise\n\nvisible\n\n```mermaid\ngraph TB\n hiddenmermaid --> B\n```\n\n{{html}}\n<script>var hiddenscript = '</p>';</script>\n<style>.hiddenstyle { color: red; }</style>\n<!-- <h2 id=\"x\">hiddencomment</h2> hiddencomment -->\n<p>raw</p>\n{{/html}}\n");
	file_put_contents($testRoot . '/dynamic.md', "{{output_extension php}}\n# Dynamic\n\n{{html}}\n<?php \$password = 'hiddenphp ?> hiddentail'; ?>\n{{/html}}\n");
	file_put_contents($testRoot . '/sections.md', "Intro\n\n# Sections\n\nafter title\n\n{{toc}}\n\n## 環境 & 設定\n\n### Empty\n\n### Same\n\nfirst\n\n### Same\n\nsecond\n\n{{html}}\n<h2>No ID</h2><p>third</p><h2 id=own>Own ID</h2><p>fourth</p><h2><a name='anchor'></a>Anchor</h2><p>fifth</p>\n{{/html}}\n\n## Sections\n\nsixth\n");
	generate();

	$json = (string)file_get_contents($testRoot . '/_page_list/search-index.json');
	$index = json_decode($json, true);
	check(is_array($index) && $index['version'] === 2, 'index is valid JSON', $json);
	$pages = array_column($index['pages'], NULL, 'title');
	check(count($index['pages']) === 4 && !isset($pages['sidebar']) && strpos($json, 'sidebaronly') === false, 'sidebar is not a search result', $json);

	$page = $pages['A & B <T>'];
	check($page['url'] === '../sub%20dir/R%26D.html', 'URL is relative to the index and encoded', $json);
	check($page['categories'] === ['Guide', 'C#'], 'categories are recorded', $json);
	check(in_array('Install tool', array_column($page['sections'], 'heading'), true) && strpos(get_text($page), 'Install') === false, 'headings are separate from the text', $json);
	check(strpos(get_text($page), '検索は環境の構築に重要です。') !== false, 'line breaks and inline markup do not split Japanese phrases', $json);
	check(strpos(get_text($page), '改行の隣の装飾も、リンクの前後も（括弧も）つながる。') !== false, 'line breaks next to inline markup do not split Japanese phrases', $json);
	check(strpos(get_text($page), '別の段落。 次の段落。') !== false && strpos(get_text($page), '項目一 項目二') !== false, 'Japanese blocks are separated', $json);
	check(strpos(get_text($page), 'English words stay apart') !== false, 'line breaks between English words are spaces', $json);
	check(strpos(get_text($page), 'one two') !== false, 'blocks are separated', $json);
	check(strpos(get_text($page), 'if (a < b) run();') !== false, 'code is searchable', $json);

	// A page that starts with a heading opens at the top.
	check($page['sections'][0]['id'] === '' && $page['sections'][1]['id'] === 'install-tool', 'first heading is the top of the page', $json);
	$expected = [['', '', 'Intro'], ['sections', '', 'after title'], ['環境--設定', '環境 & 設定', ''], ['empty', 'Empty', ''], ['same', 'Same', 'first'], ['same-1', 'Same', 'second'],
		['same-1', 'No ID', 'third'], ['own', 'Own ID', 'fourth'], ['anchor', 'Anchor', 'fifth'], ['sections-1', '', 'sixth']];
	check(array_map('array_values', $pages['Sections']['sections']) === $expected, 'pages are divided at headings', json_encode($pages['Sections'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

	check(get_text($pages['Noise']) === 'visible raw' && array_column($pages['Noise']['sections'], 'heading') === [''], 'diagrams, scripts, styles, and comments are not searchable', $json);
	check($pages['Dynamic']['sections'] === [], 'server-side code is not published', $json);
	check(strpos($json, 'hidden') === false, 'hidden text is not in the index', $json);

	// The search box works from any directory, and the script is copied.
	$html = (string)file_get_contents($testRoot . '/sub dir/R&D.html');
	check(strpos($html, 'data-documint-search-index="../_page_list/search-index.json"') !== false && strpos($html, 'src="../_page_list/search.js?v=') !== false, 'search box in a subdirectory', $html);
	$html = (string)file_get_contents($testRoot . '/_page_list/index.html');
	check(strpos($html, 'data-documint-search-index="search-index.json"') !== false, 'search box in the page list', $html);
	check(file_get_contents($testRoot . '/_page_list/search.js') === file_get_contents(__DIR__ . '/../_documint/search.js'), 'script is copied');

	// The files are not current when no template uses the search tag.
	generate(true);
	check(is_file($testRoot . '/_page_list/search-index.json') && is_file($testRoot . '/_page_list/search.js'), 'current search files are not deleted');
	check(!template_uses_search($testRoot . '/sidebar.md') && template_uses_search(__DIR__ . '/../_documint/template.html'), 'search tag is detected');
	$outdated = find_outdated_generated_files(load_generated_files_record($testRoot), collect_markdown_pages($testRoot, '/docs'), $testRoot, false);
	check($outdated === ['_page_list/search-index.json', '_page_list/search.js'], 'unused search files are outdated', print_r($outdated, true));

	echo "Search index regressions passed\n";
}
finally
{
	if (is_dir($testRoot))
		remove_directory($testRoot);
}
