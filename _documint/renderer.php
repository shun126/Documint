<?php

////////////////////////////////////////////////////////////////////////////////
/**
 * Escape a page title for HTML output.
 * Entities such as &amp; are kept, as they are in Markdown headings.
 */
function escape_title_html($title)
{
	return htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
}

/**
 * Escape a page title for use as Markdown link text, so that it is displayed as written.
 * Entities are used because Parsedown counts even backslash-escaped brackets.
 */
function escape_title_markdown($title)
{
	return preg_replace_callback('/[<>\[\]\\\\`*_~"\']/', function($match)
	{
		return '&#' . ord($match[0]) . ';';
	}, $title);
}

/**
 * Apply page content to an HTML template.
 */
function template($filename, $title, $body, $sidebar_html, $search_html = '')
{
	$fh = open_input_file($filename, 'Template file');
	$html = stream_get_contents($fh);
	fclose($fh);
	if ($html === false)
	{
		throw new RuntimeException("Template file cannot be read. '" . $filename . "'");
	}

	// Replace all tags at the same time, because the page can contain the text of a tag, such as in code.
	return strtr($html, [
		'{{title}}' => escape_title_html($title),
		'{{body}}' => $body,
		'{{sidebar}}' => $sidebar_html,
		'{{search}}' => $search_html,
		'{{documint_version}}' => DOCUMINT_VERSION,
	]);
}

