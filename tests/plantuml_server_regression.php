<?php

/*
A constant can be defined only once per process, so each case runs in a child process.
*/
if (isset($argv[1]))
{
	$value = json_decode(base64_decode($argv[1]));
	if ($value !== NULL)
	{
		define('DOCUMINT_PLANTUML_SERVER_URL', $value);
	}
	require_once __DIR__ . '/../_documint/parsedown/Parsedown.php';
	require_once __DIR__ . '/../_documint/markdown.php';

	try
	{
		echo render_plantuml("class A <<T>>\n\nA --> B\n");
	}
	catch (RuntimeException $e)
	{
		echo 'ERROR';
	}
	exit(0);
}

function render_with_server($value)
{
	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg(base64_encode(json_encode($value)));
	return (string)shell_exec($command);
}

function assert_plantuml_case($name, $condition, $output)
{
	if (!$condition)
	{
		fwrite(STDERR, 'FAILED: ' . $name . PHP_EOL . $output . PHP_EOL);
		exit(1);
	}
}

$output = render_with_server(NULL);
assert_plantuml_case('default server', strpos($output, '<img src="https://www.plantuml.com/plantuml/svg/') === 0, $output);

$output = render_with_server('https://plantuml.example.com/uml/');
assert_plantuml_case('custom server', strpos($output, '<img src="https://plantuml.example.com/uml/svg/') === 0, $output);

$output = render_with_server('http://plantuml.local:8080');
assert_plantuml_case('custom HTTP server', strpos($output, '<img src="http://plantuml.local:8080/svg/') === 0, $output);

$output = render_with_server('');
assert_plantuml_case('disabled server', strpos($output, '<pre><code class="language-plantuml">class A &lt;&lt;T&gt;&gt;') === 0, $output);
assert_plantuml_case('disabled server sends nothing', strpos($output, '://') === false, $output);

foreach (['plantuml.example.com', 'ftp://example.com', 'https://', 'https://example.com/?a=1', "https://example.com\n"] as $url)
{
	$output = render_with_server($url);
	assert_plantuml_case('invalid server ' . json_encode($url), $output === 'ERROR', $output);
}

echo 'PlantUML server regression tests passed.' . PHP_EOL;
