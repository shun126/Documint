<?php

require_once __DIR__ . '/../_documint/constants.php';
require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
require_once __DIR__ . '/../_documint/model.php';
require_once __DIR__ . '/../_documint/filesystem.php';
require_once __DIR__ . '/../_documint/category.php';
require_once __DIR__ . '/../_documint/heading.php';
require_once __DIR__ . '/../_documint/markdown.php';

$path = tempnam(sys_get_temp_dir(), 'documint_media_');

function convert($markdown)
{
	global $path;
	file_put_contents($path, $markdown);
	return trim(parse_md($path, []));
}

function expect_same($expected, $actual, $description)
{
	if ($expected !== $actual)
		throw new RuntimeException($description . ":\nexpected " . var_export($expected, true) . "\nactual   " . var_export($actual, true));
}

try
{
	// Browsers must not read parts of a diagram as HTML tags. Entities are kept.
	$diagram = "classDiagram\n class Shape{\n  <<interface>>\n }\n Shape <|-- Circle\n Shape : List<int> a & b &lt;c&gt; \"q\"\n";
	$escaped = "classDiagram\n class Shape{\n  &lt;&lt;interface&gt;&gt;\n }\n Shape &lt;|-- Circle\n Shape : List&lt;int&gt; a &amp; b &lt;c&gt; \"q\"\n";
	expect_same('<pre class="mermaid">' . $escaped . '</pre>', convert("```mermaid\n" . $diagram . "```\n"), 'Mermaid diagram');
	expect_same('<pre class="mermaid">graph LR' . "\n 開始 --&gt; 終了\n</pre>", convert("```mermaid\ngraph LR\n 開始 --> 終了\n```\n"), 'Japanese diagram');

	// Without a closing tag, browsers hide the text after a video.
	$class = 'class="embed-responsive embed-responsive-16by9 img-fluid"';
	expect_same('<p>a <video src="m.mp4" alt="movie" controls="" ' . $class . '></video> b</p>', convert('a ![movie](m.mp4) b'), 'video');
	expect_same('<p><video src="M.MP4?v=2#t=10" alt="" controls="" ' . $class . '></video></p>', convert('![](M.MP4?v=2#t=10)'), 'video with a query and a start time');
	expect_same('<p><img src="a.png?x=.mp4" alt="i" class="img-fluid" /></p>', convert('![i](a.png?x=.mp4)'), 'image');

	echo "Diagram and video regressions passed\n";
}
finally
{
	unlink($path);
}
