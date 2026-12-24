<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/markdown.php';

$path = tempnam(sys_get_temp_dir(), 'documint_heading_');

// Heading source => [body HTML, page title or NULL when the file name is used].
$cases = [
	'# About C#' => ['<h1>About C#</h1>', 'About C#'],
	'# F# and C#' => ['<h1>F# and C#</h1>', 'F# and C#'],
	'# Closed #' => ['<h1>Closed</h1>', 'Closed'],
	'# Closed ###   ' => ['<h1>Closed</h1>', 'Closed'],
	"# Tab\t##" => ['<h1>Tab</h1>', 'Tab'],
	'# C# ##' => ['<h1>C#</h1>', 'C#'],
	'# #hashtag' => ['<h1>#hashtag</h1>', '#hashtag'],
	'# Middle ## text' => ['<h1>Middle ## text</h1>', 'Middle ## text'],
	'# **C#**' => ['<h1><strong>C#</strong></h1>', '**C#**'],
	'# 日本語 C#' => ['<h1>日本語 C#</h1>', '日本語 C#'],
	'# ##' => ['<h1></h1>', NULL],
	'## Level C#' => ['<h2>Level C#</h2>', NULL],
	'## Escaped C\#' => ['<h2>Escaped C#</h2>', NULL],
	// Headings without a space keep the behavior of Parsedown.
	'##Compact##' => ['<h2>Compact</h2>', NULL],
	"Setext C#\n---" => ['<h2>Setext C#</h2>', NULL],
	'####### Seven #' => ['<p>####### Seven #</p>', NULL],
];

try
{
	foreach ($cases as $source => list($expectedHtml, $expectedTitle))
	{
		file_put_contents($path, $source . "\n");
		$html = trim(parse_md($path, []));
		if ($html !== $expectedHtml)
			throw new RuntimeException('Heading ' . var_export($source, true) . ': expected ' . $expectedHtml . ', got ' . $html);

		$title = get_title_from_markdown($path);
		$expectedTitle = $expectedTitle !== NULL ? $expectedTitle : pathinfo($path, PATHINFO_FILENAME);
		if ($title !== $expectedTitle)
			throw new RuntimeException('Title of ' . var_export($source, true) . ': expected ' . $expectedTitle . ', got ' . $title);
	}

	echo "Heading regressions passed\n";
}
finally
{
	unlink($path);
}
