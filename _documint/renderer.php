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
 * Escape a page title for use as Markdown link text.
 * Code spans are kept because Parsedown escapes their content. Brackets become
 * entities because Parsedown counts even backslash-escaped brackets.
 */
function escape_title_markdown($title)
{
	$escaped = preg_replace_callback(
		'/(?<!`)(`+)(?!`)(.*?)\1(?!`)|[<>\[\]]/u',
		function($match)
		{
			$entities = ['<' => '&lt;', '>' => '&gt;', '[' => '&#91;', ']' => '&#93;'];
			return isset($entities[$match[0]]) ? $entities[$match[0]] : $match[0];
		},
		$title
	);

	return $escaped !== NULL ? $escaped : escape_title_html($title);
}

/**
 * Apply page content to an HTML template.
 */
function template($filename, $title, $body, $sidebar_html, $search_html = '')
{
	$html = '';
	$fh = open_input_file($filename, 'Template file');
	while (($line = fgets($fh)))
	{
		if(preg_match('/{{[a-z_]+}}/u', $line, $match))
		{
			if ('{{title}}' === $match[0])
			{
				$line = str_replace('{{title}}', escape_title_html($title), $line);
			}
			else if ('{{body}}' === $match[0])
			{
				$line = str_replace('{{body}}', $body, $line);
			}
			else if ('{{sidebar}}' === $match[0])
			{
				$line = str_replace('{{sidebar}}', $sidebar_html, $line);
			}
			else if ('{{search}}' === $match[0])
			{
				$line = str_replace('{{search}}', $search_html, $line);
			}
			else if ('{{documint_version}}' === $match[0])
			{
				$line = str_replace('{{documint_version}}', DOCUMINT_VERSION, $line);
			}
		}

		$html .= $line;
	}
	fclose($fh);
	return $html;
}

