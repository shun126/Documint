<?php

$root = sys_get_temp_dir() . '/documint-separated-' . bin2hex(random_bytes(6));
$source = $root . '/source';
$output = $source . '/dist';
$engine = $root . '/engine/_documint';

function check($condition, $description, $log = '')
{
	if (!$condition)
		throw new RuntimeException('FAILED: ' . $description . "\n" . $log);
}

function put($path, $contents)
{
	if (!is_dir(dirname($path)))
		mkdir(dirname($path), 0777, true);
	file_put_contents($path, $contents);
}

function copy_tree($source, $target)
{
	mkdir($target, 0777, true);
	foreach (array_diff(scandir($source), ['.', '..']) as $name)
	{
		if (is_dir($source . '/' . $name))
			copy_tree($source . '/' . $name, $target . '/' . $name);
		else
			copy($source . '/' . $name, $target . '/' . $name);
	}
}

function remove_tree($path)
{
	foreach (array_diff(scandir($path), ['.', '..']) as $name)
	{
		$child = $path . '/' . $name;
		is_dir($child) && !is_link($child) ? remove_tree($child) : unlink($child);
	}
	rmdir($path);
}

function run_build($arguments, $expected)
{
	global $engine;
	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($engine . '/index.php');
	foreach ($arguments as $argument)
		$command .= ' ' . escapeshellarg($argument);
	exec($command . ' 2>&1', $lines, $status);
	$log = implode("\n", $lines);
	check($status === $expected, 'CLI status ' . $expected, $log);
	return $log;
}

try
{
	copy_tree(__DIR__ . '/../_documint', $engine);
	// Guarantee that local developer configuration is not part of the fixture.
	if (is_file($engine . '/config.php'))
		unlink($engine . '/config.php');
	mkdir($source);
	chdir($root);
	put($source . '/README.md', "# Home\n\n[Guide](guide/README.md#guide)\n\n{{{ _components/hero.html }}}\n\n{{category Products}}\n");
	put($source . '/guide/README.md', "# Guide\n\n[Home](../README.md)\n\n![Cover](../assets/picture.png)\n");
	put($source . '/guide/code.md', "{{output_extension php}}\n# Dynamic\n");
	put($source . '/_components/hero.html', '<section>Hero content</section>');
	put($source . '/template.html', '<html><head><title>{{title}}</title><link href="{{root_path}}assets/style.css"></head><body><a href="{{home_path}}">Home</a>{{search}}{{body}}<aside>{{sidebar}}</aside></body></html>');
	put($source . '/guide/template.html', '<html><body>Guide template {{body}}<aside>{{sidebar}}</aside></body></html>');
	put($source . '/sidebar.md', '[Guide](guide/README.md) ![Cover](assets/picture.png) [Pages](_page_list/index.html)');
	put($source . '/assets/style.css', 'body { color: red; }');
	put($source . '/assets/app.js', 'console.log("hello");');
	put($source . '/assets/picture.png', 'image');
	put($source . '/assets/video.mp4', 'video');
	put($source . '/standalone.html', '<h1>Standalone</h1>');
	put($source . '/diagram.pu', '@startuml');
	put($source . '/config.php', '<?php /* private */');
	put($source . '/.env', 'SECRET=secret');
	put($source . '/_documint/config.php', '<?php /* private */');
	put($source . '/_page_list/old.html', 'old');
	put($source . '/old.html', 'old generated');
	put($source . '/_page_list/.generated-files.json', json_encode(['files' => ['old.html' => ['source' => 'deleted.md', 'sha256' => hash_file('sha256', $source . '/old.html')]]]));
	if (function_exists('symlink'))
		@symlink($root, $source . '/external');

	$args = ['--source=source', '--output=source/dist', '--mode=readme-index', '--root-url=https://example.test', '--base-path=/project', '--strict'];
	run_build($args, 0);
	foreach (['index.html', 'guide/index.html', 'guide/code.php', 'standalone.html', 'assets/style.css', 'assets/app.js', 'assets/picture.png', 'assets/video.mp4', '_page_list/index.html', '_page_list/search-index.json', '_page_list/search.js', 'sitemap.xml'] as $file)
		check(is_file($output . '/' . $file), 'published ' . $file);
	check(count(glob($output . '/_page_list/category-*.html')) === 1, 'category file published');
	foreach (['README.md', 'guide/README.md', '_documint', '_components', '_page_list/old.html', '_page_list/.generated-files.json', 'old.html', 'template.html', 'guide/template.html', 'sidebar.md', 'diagram.pu', 'config.php', '.env', 'external', 'dist'] as $file)
		check(!file_exists($output . '/' . $file), 'excluded ' . $file);
	$home = file_get_contents($output . '/index.html');
	$guide = file_get_contents($output . '/guide/index.html');
	check(strpos($home, 'Hero content') !== false && strpos($home, 'href="guide/index.html#guide"') !== false, 'includes and links');
	check(strpos($guide, 'Guide template') !== false && strpos($guide, 'href="../index.html"') !== false && strpos($guide, 'src="../assets/picture.png"') !== false, 'nested template and relative links');
	check(strpos(file_get_contents($output . '/sitemap.xml'), 'https://example.test/project/guide/index.html') !== false, 'sitemap URL');
	check(strpos(file_get_contents($output . '/_page_list/search-index.json'), '../guide/index.html') !== false, 'search index uses public path');
	check(!file_exists($source . '/index.html') && !file_exists($source . '/guide/index.html') && file_get_contents($source . '/old.html') === 'old generated', 'source unchanged');
	check(strpos(run_build($args, 1), 'new or empty directory') !== false, 'nonempty output rejected');
	check(file_get_contents($output . '/index.html') === $home, 'nonempty output unchanged');
	run_build(['--source=source', '--output=source'], 1);
	run_build(['--source=source', '--output'], 1);
	run_build(['--source=missing', '--output=missing-out'], 1);

	// An error must not publish source files.
	$broken = $root . '/broken';
	put($broken . '/README.md', "# Broken\n\n[Missing](missing.md)\n");
	run_build(['--source=broken', '--output=broken-out', '--strict'], 1);
	check(count(scandir($root . '/broken-out')) === 2, 'strict failure leaves output empty');
	put($broken . '/README.html', 'handwritten');
	run_build(['--source=broken', '--output=collision-out'], 1);
	check(count(scandir($root . '/collision-out')) === 2, 'collision leaves output empty');

	// Legacy in-place behavior remains available without configuration.
	put($root . '/legacy/README.md', "# Legacy\n");
	run_build(['--source=legacy', '--mode=readme-index', '--id=old', '--password=ignored'], 0);
	check(is_file($root . '/legacy/index.html'), 'legacy credential arguments ignored');
	put($engine . '/config.php', "<?php define('DOCUMINT_PLANTUML_SERVER_URL', 'https://diagram.example');");
	put($root . '/legacy/diagram.md', "# Diagram\n\n```plantuml\n@startuml\nA -> B\n@enduml\n```\n");
	run_build(['--source=legacy'], 0);
	check(strpos(file_get_contents($root . '/legacy/diagram.html'), 'https://diagram.example/svg/') !== false, 'optional CLI configuration loaded');
	echo "Separate output regression tests passed.\n";
}
finally
{
	chdir(sys_get_temp_dir());
	if (is_dir($root))
		remove_tree($root);
}
