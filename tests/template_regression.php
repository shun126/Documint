<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
require_once __DIR__ . '/../_documint/markdown.php';
require_once __DIR__ . '/../_documint/renderer.php';

$path = tempnam(sys_get_temp_dir(), 'documint_template_');

/*
Apply the same page content to a template.
*/
function apply($template)
{
	global $path;
	file_put_contents($path, $template);
	return template($path, 'A & B', "<p>body {{sidebar}} {{title}}</p>\n", '<p>menu {{body}}</p>', '<b>search</b>');
}

function expect_same($expected, $actual, $description)
{
	if ($expected !== $actual)
		throw new RuntimeException($description . ":\nexpected " . var_export($expected, true) . "\nactual   " . var_export($actual, true));
}

try
{
	// Tags in the page and the sidebar are text, in any order of the tags in the template.
	$body = "<p>body {{sidebar}} {{title}}</p>\n";
	$sidebar = '<p>menu {{body}}</p>';
	expect_same('<main>' . $body . '</main><nav>' . $sidebar . '</nav>', apply('<main>{{body}}</main><nav>{{sidebar}}</nav>'), 'body and sidebar on one line');
	expect_same($sidebar . $body . '<b>search</b>', apply('{{sidebar}}{{body}}{{search}}'), 'tags without spaces');
	expect_same('<title>A &amp; B ' . DOCUMINT_VERSION . "</title>\n<h1>A &amp; B</h1> A &amp; B\n", apply("<title>{{title}} {{documint_version}}</title>\n<h1>{{title}}</h1> {{title}}\n"), 'title and version');

	// Other text in braces and line breaks are kept.
	expect_same('{{unknown}} A &amp; B {{ title }} {title} {{{title}}}', str_replace('{A &amp; B}', '{{{title}}}', apply('{{unknown}} {{title}} {{ title }} {title} {{{title}}}')), 'unknown tags');
	expect_same("\r\n" . $body . "\r\n\t<i></i>\r\n", apply("\r\n{{body}}\r\n\t<i></i>\r\n"), 'line breaks');
	expect_same("\x83\x65 A &amp; B", apply("\x83\x65 {{title}}"), 'template that is not UTF-8');

	// The text "0" is false in PHP, but it is a line like any other.
	expect_same("<p>x</p>\n0", apply("<p>x</p>\n0"), 'last line of a template');
	foreach (["a\n\n0" => "<p>a</p>\n<p>0</p>", "```source\n0" => '0', "```mermaid\n0" => '<pre class="mermaid">0</pre>' . PHP_EOL] as $markdown => $html)
	{
		file_put_contents($path, $markdown);
		expect_same($html, parse_md($path, []), 'last line of ' . json_encode($markdown));
	}

	echo "Template regressions passed\n";
}
finally
{
	unlink($path);
}
