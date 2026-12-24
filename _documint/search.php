<?php

////////////////////////////////////////////////////////////////////////////////
/*
Full-text search without a server. A template that contains {{search}} gets a
search box, and the index and script are written to the page list directory.
*/

/*
Return true when a template contains the search tag.
*/
function template_uses_search($templatePath)
{
	static $results = [];
	if (!isset($results[$templatePath]))
	{
		$results[$templatePath] = strpos((string)file_get_contents($templatePath), '{{search}}') !== false;
	}
	return $results[$templatePath];
}

/*
Render the search box for one output file.
Links are relative, so they work under any base path. The script builds the
input, so nothing is displayed when JavaScript is disabled.
*/
function render_search_html($outputPath, $fileBasePath)
{
	$directory = $fileBasePath . DIRECTORY_SEPARATOR . DOCUMINT_PAGE_LIST_DIR_NAME . DIRECTORY_SEPARATOR;
	$indexUrl = encode_url_path(build_relative_link_path($outputPath, $directory . DOCUMINT_SEARCH_INDEX_FILE_NAME));
	$scriptUrl = encode_url_path(build_relative_link_path($outputPath, $directory . DOCUMINT_SEARCH_SCRIPT_FILE_NAME));

	return '<div class="documint-search" data-documint-search-index="' . $indexUrl . '"></div>' .
		'<script src="' . $scriptUrl . '?v=' . rawurlencode(DOCUMINT_VERSION) . '" defer></script>';
}

/*
Replace text, and keep the original when the text is not valid UTF-8.
*/
function replace_search_text($pattern, $replacement, $text)
{
	$result = preg_replace($pattern, $replacement, $text);
	return $result === NULL ? $text : $result;
}

/*
Convert an HTML fragment to one line of plain text.
*/
function convert_html_to_search_text($html)
{
	// Mark the boundaries of blocks, but not of inline elements such as <strong>.
	$text = replace_search_text('/<(?=\/?(?:address|article|aside|blockquote|br|caption|dd|details|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|summary|table|tbody|td|tfoot|th|thead|tr|ul)\b)/i', "\x1F<", $html);
	$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	// Japanese has no spaces between words, so a line break inside a paragraph must not split a phrase.
	// Join the lines after the inline tags are removed, because a tag can be next to the line break.
	$japanese = '[\p{Han}\p{Hiragana}\p{Katakana}\x{3001}-\x{303F}\x{30FC}\x{FF01}-\x{FF60}]';
	$text = replace_search_text('/(?<=' . $japanese . ')[ \t]*\r?\n[ \t]*(?=' . $japanese . ')/u', '', $text);
	return trim(replace_search_text('/[\s\x1F]+/u', ' ', $text));
}

/*
Divide a page into sections at its headings, so that a search result can open the right place.
@param $title  Page title. A heading with the same text is not repeated in the index.
@return array List of ['id' => string, 'heading' => string, 'text' => string].
              An empty ID means the top of the page.
*/
function build_search_sections($bodyHtml, $title)
{
	preg_match_all('/<h([1-6])\b[^>]*>(.*?)<\/h\1\s*>/is', $bodyHtml, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

	$sections = [];
	$id = '';
	$heading = '';
	$start = 0;
	foreach ($matches as $match)
	{
		$text = convert_html_to_search_text(substr($bodyHtml, $start, $match[0][1] - $start));
		if ($heading !== '' || $text !== '')
		{
			$sections[] = ['id' => $id, 'heading' => $heading, 'text' => $text];
		}
		// A page that starts with a heading opens at the top. A heading in raw HTML can
		// have no ID, and then the place before it is the nearest one.
		$ids = $start === 0 && $text === '' ? [''] : find_raw_html_ids($match[0][0], true);
		if ($ids !== [])
		{
			$id = $ids[0];
		}
		$heading = convert_html_to_search_text($match[2][0]);
		if ($heading === $title)
		{
			$heading = '';
		}
		$start = $match[0][1] + strlen($match[0][0]);
	}
	$text = convert_html_to_search_text(substr($bodyHtml, $start));
	if ($heading !== '' || $text !== '')
	{
		$sections[] = ['id' => $id, 'heading' => $heading, 'text' => $text];
	}

	return $sections;
}

/*
Build the search index entry of one page from its converted Markdown body.
@return array|null Entry, or NULL when the page is not searchable.
*/
function build_search_entry($page, $bodyHtml, $fileBasePath)
{
	// The sidebar repeats the titles of other pages.
	if (basename($page->getFilePath()) === 'sidebar.md')
	{
		return NULL;
	}

	$title = html_entity_decode($page->getTitle(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$sections = [];
	// Pages such as .php can contain server-side code, which must not be published in the index.
	if (preg_match('/\.html?$/i', $page->getOutputFilePath()))
	{
		$bodyHtml = replace_search_text('/<!--.*?-->|<(script|style)\b.*?<\/\1\s*>|<pre class="mermaid">.*?<\/pre>|<nav class="documint-toc">.*?<\/nav>/is', ' ', $bodyHtml);
		$sections = build_search_sections($bodyHtml, $title);
	}

	return [
		'url' => '../' . encode_url_path((string)get_path_below_base($fileBasePath, $page->getOutputFilePath())),
		'title' => $title,
		'categories' => array_map('strval', $page->getCategories()),
		'sections' => $sections,
	];
}

/*
Write the search index and script.
@return array Written output path => ''.
*/
function generate_search_files($entries, $fileBasePath, $networkBasePath)
{
	$directory = prepare_page_list_directory($fileBasePath) . DIRECTORY_SEPARATOR;
	$json = json_encode(['version' => 2, 'pages' => $entries], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	if ($json === false)
	{
		throw new RuntimeException('Search index cannot be encoded. ' . json_last_error_msg());
	}

	$scriptSourcePath = __DIR__ . DIRECTORY_SEPARATOR . 'search.js';
	validate_input_file($scriptSourcePath, 'Search script');

	$files = [
		DOCUMINT_SEARCH_INDEX_FILE_NAME => $json,
		DOCUMINT_SEARCH_SCRIPT_FILE_NAME => file_get_contents($scriptSourcePath),
	];
	$writtenFiles = [];
	foreach ($files as $name => $contents)
	{
		write_output_file($directory . $name, $contents);
		$writtenFiles[$directory . $name] = '';
		echo 'generate <a href="' . $networkBasePath . '/' . DOCUMINT_PAGE_LIST_DIR_NAME . '/' . $name . '">' . $name . '</a></br>';
	}

	return $writtenFiles;
}
