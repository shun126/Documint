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
 * Find the page that the "Home" link of a template opens: index, README, or the page list.
 * @return string Output path of the page.
 */
function resolve_home_output_path($pages, $fileBasePath)
{
	$outputs = [];
	foreach ($pages as $page)
	{
		$name = get_path_below_base($fileBasePath, $page->getOutputFilePath());
		if ($name !== NULL && strpos($name, '/') === false)
		{
			$outputs[strtolower(pathinfo($name, PATHINFO_FILENAME))] = $page->getOutputFilePath();
		}
	}

	if (isset($outputs['index']))
	{
		return $outputs['index'];
	}
	// The site can have an index.html that Documint did not generate. One that it generated
	// earlier is outdated, because no current page writes it.
	$indexPath = $fileBasePath . DIRECTORY_SEPARATOR . 'index.html';
	$record = load_generated_files_record($fileBasePath);
	$isOutdated = isset($record['index.html']) && is_unchanged_generated_file($fileBasePath, 'index.html', $record['index.html']);
	if (is_file($indexPath) && !$isOutdated)
	{
		return $indexPath;
	}
	return isset($outputs['readme']) ? $outputs['readme'] : $fileBasePath . DIRECTORY_SEPARATOR . DOCUMINT_PAGE_LIST_DIR_NAME . DIRECTORY_SEPARATOR . 'index.html';
}

/**
 * Build the paths for the links in a template. They are relative to the page,
 * so they work under any base path.
 * @return array Tag => relative URL.
 */
function build_template_paths($outputPath, $fileBasePath, $homeOutputPath)
{
	return [
		'{{root_path}}' => rtrim(build_relative_link_path($outputPath, $fileBasePath), '/') . '/',
		'{{home_path}}' => encode_url_path(build_relative_link_path($outputPath, $homeOutputPath)),
	];
}

/**
 * Apply page content to an HTML template.
 * @param array $paths Result of build_template_paths().
 */
function template($filename, $title, $body, $sidebar_html, $search_html = '', $paths = [])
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
	] + $paths);
}

