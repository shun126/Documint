<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
require_once __DIR__ . '/../_documint/markdown.php';

$path = tempnam(sys_get_temp_dir(), 'documint_table_');

/*
Convert Markdown and remove line breaks between tags.
*/
function render($path, $markdown)
{
	file_put_contents($path, $markdown);
	return preg_replace('/>\s+</', '><', trim(parse_md($path, [])));
}

function expect_same($expected, $actual, $description)
{
	if ($expected !== $actual)
		throw new RuntimeException($description . ":\nexpected " . $expected . "\nactual   " . $actual);
}

try
{
	$open = '<div class="table-responsive"><table class="table">';
	$close = '</table></div>';

	expect_same(
		'<p>before</p>' . $open . '<thead><tr><th>A</th><th style="text-align: right;">B</th></tr></thead>' .
			'<tbody><tr><td><strong>1</strong></td><td style="text-align: right;"><code>x|y</code></td></tr><tr><td>2</td><td style="text-align: right;">3</td></tr></tbody>' . $close . '<p>after</p>',
		render($path, "before\n\n| A | B |\n| --- | ---: |\n| **1** | `x|y` |\n| 2 | 3 |\n\nafter\n"),
		'table with alignment and inline markup'
	);

	$table = "| A |\n| --- |\n| 1 |\n";
	$html = $open . '<thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody>' . $close;
	expect_same($html . $html, render($path, $table . "\n" . $table), 'consecutive tables');
	expect_same($html, render($path, rtrim($table)), 'table at the end of a file');
	expect_same('<blockquote>' . $html . '</blockquote>', render($path, preg_replace('/^/m', '> ', rtrim($table))), 'table in a quotation');
	expect_same('<table><tr><td>raw</td></tr></table>', render($path, "<table>\n<tr><td>raw</td></tr>\n</table>\n"), 'raw HTML tables are not changed');

	echo "Table regressions passed\n";
}
finally
{
	unlink($path);
}
