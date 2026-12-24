<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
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
	'# **C#**' => ['<h1><strong>C#</strong></h1>', 'C#'],
	'# 日本語 C#' => ['<h1>日本語 C#</h1>', '日本語 C#'],
	'# ##' => ['<h1></h1>', NULL],
	'## Level C#' => ['<h2>Level C#</h2>', NULL],
	'## Escaped C\#' => ['<h2>Escaped C#</h2>', NULL],
	// Headings without a space keep the behavior of Parsedown.
	'##Compact##' => ['<h2>Compact</h2>', NULL],
	"Setext C#\n---" => ['<h2>Setext C#</h2>', NULL],
	'####### Seven #' => ['<p>####### Seven #</p>', NULL],
	// The page title is the first level-one heading in every form that Parsedown accepts.
	'#見出し' => ['<h1>見出し</h1>', '見出し'],
	"Underlined\n===" => ['<h1>Underlined</h1>', 'Underlined'],
	"Two\nlines\n===" => ["<h1>Two\nlines</h1>", 'Two lines'],
	"{{output_extension html}}\nAfter a tag\n===" => ['<h1>After a tag</h1>', 'After a tag'],
	// Markup and badges are not part of the page title.
	'# Use `a<b` & [link](x.md) ~~old~~' => ['<h1>Use <code>a&lt;b</code> &amp; <a href="x.md">link</a> <del>old</del></h1>', 'Use a&lt;b &amp; link old'],
	'# Name [![CI](ci.svg)](ci.html) ![x](y.png)' => ['<h1>Name <a href="ci.html"><img src="ci.svg" alt="CI" class="img-fluid" /></a> <img src="y.png" alt="x" class="img-fluid" /></h1>', 'Name'],
	"# Name [![CI][ci]][Site]\n\n[ci]: ci.svg\n[site]: https://example.com" => ['<h1>Name <a href="https://example.com"><img src="ci.svg" alt="CI" class="img-fluid" /></a></h1>', 'Name'],
	'# ![Logo](logo.png)' => ['<h1><img src="logo.png" alt="Logo" class="img-fluid" /></h1>', 'Logo'],
	'# vector<T> <sup>new</sup> <!-- note -->' => ['<h1>vector<T> <sup>new</sup> <!-- note --></h1>', 'vector&lt;T&gt; new'],
	'# 2 \* 3 \* 4 \`x\`' => ['<h1>2 * 3 * 4 `x`</h1>', '2 * 3 * 4 `x`'],
	"A\n---\nB\n===" => ["<h2>A</h2>\n<h1>B</h1>", 'B'],
	"## A\nB<br>C\n===" => ["<h2>A</h2>\n<h1>B<br>C</h1>", 'B C'],
	"text\n\n===" => ["<p>text</p>\n<p>===</p>", NULL],
	"    code\n===" => ["<pre><code>code</code></pre>\n<p>===</p>", NULL],
	"```text\ncode\n===\n```\n\nReal\n===" => ["<pre><code class=\"language-text\">code\n===</code></pre>\n<h1>Real</h1>", 'Real'],
];

try
{
	foreach ($cases as $source => list($expectedHtml, $expectedTitle))
	{
		file_put_contents($path, $source . "\n");
		// IDs are covered by heading_link_regression.php.
		$html = preg_replace('/ id="[^"]*"/', '', trim(parse_md($path, [])));
		if ($html !== $expectedHtml)
			throw new RuntimeException('Heading ' . var_export($source, true) . ': expected ' . $expectedHtml . ', got ' . $html);

		$title = get_title_from_markdown($path);
		$expectedTitle = $expectedTitle !== NULL ? $expectedTitle : pathinfo($path, PATHINFO_FILENAME);
		if ($title !== $expectedTitle)
			throw new RuntimeException('Title of ' . var_export($source, true) . ': expected ' . $expectedTitle . ', got ' . $title);
	}

	// Settings inside code and HTML blocks are displayed, but do not apply to the page.
	$name = pathinfo($path, PATHINFO_FILENAME);
	$blocks = [
		"```bash\n# comment\n```",
		"~~~\n{{title Code}}\n{{category Code}}\n~~~",
		"````text\n```\n# nested fence\n```\n{{category Code}}\n````",
		"{{html}}\n<pre>\n# html\n{{title Html}}\n{{category Html}}\n</pre>\n{{/html}}",
		"    # indented code",
	];
	foreach ($blocks as $block)
	{
		foreach (["## Section\n\n" . $block => $name, $block . "\n\n# After" => 'After', "# Before\n\n" . $block => 'Before', $block . "\n\n{{title Tag}}\n\n# Heading" => 'Tag'] as $source => $expectedTitle)
		{
			file_put_contents($path, $source . "\n\n{{category Real}}\n");
			$title = get_title_from_markdown($path);
			if ($title !== $expectedTitle)
				throw new RuntimeException('Title of ' . var_export($source, true) . ': expected ' . $expectedTitle . ', got ' . $title);
			if (get_categories_from_markdown($path) !== ['Real'])
				throw new RuntimeException('Categories of ' . var_export($source, true) . ': ' . implode(', ', get_categories_from_markdown($path)));
		}
	}

	echo "Heading regressions passed\n";
}
finally
{
	unlink($path);
}
