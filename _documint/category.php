<?php

////////////////////////////////////////////////////////////////////////////////

/*
Convert a category tag argument into category names.
*/
function split_category_names($text)
{
	$categories = [];
	$parts = explode(',', $text);
	foreach ($parts as $part)
	{
		$name = trim($part);
		if ($name !== '')
		{
			$categories[$name] = true;
		}
	}

	return array_keys($categories);
}

/*
Generate the category page file name from a category name.
*/
function get_category_page_file_name($category)
{
	$hash = substr(hash('sha256', $category), 0, DOCUMINT_CATEGORY_FILE_HASH_LENGTH);
	return 'category-' . $hash . '.html';
}

/*
Generate the category page file path from a category name.
*/
function get_category_page_file_path($fileBasePath, $category)
{
	return $fileBasePath . DIRECTORY_SEPARATOR . DOCUMINT_PAGE_LIST_DIR_NAME . DIRECTORY_SEPARATOR . get_category_page_file_name($category);
}

/*
Escape a category name so that Markdown displays it exactly as written.
A name such as "C#" would otherwise lose its last character in a heading.
*/
function escape_category_markdown($category)
{
	return preg_replace_callback('/[&<>\[\]\\\\`*_~#"\']/', function($match)
	{
		return '&#' . ord($match[0]) . ';';
	}, $category);
}

/*
Generate category links as Markdown.
*/
function build_category_links_markdown($categories, $sourcePath)
{
	$fileBasePath = realpath(__DIR__ . DIRECTORY_SEPARATOR . '..');
	$links = [];
	$debug = '';
	foreach ($categories as $category)
	{
		$categoryPagePath = get_category_page_file_path($fileBasePath, $category);
		$linkPath = build_relative_link_path($sourcePath, $categoryPagePath);
		if (DOCUMINT_DEBUG_CATEGORY_LINKS === true)
		{
			$debug .= '<!-- DOCUMINT_CATEGORY_LINK_DEBUG';
			$debug .= ' category="' . htmlspecialchars($category, ENT_QUOTES, 'UTF-8') . '"';
			$debug .= ' sourcePath="' . htmlspecialchars($sourcePath, ENT_QUOTES, 'UTF-8') . '"';
			$debug .= ' fileBasePath="' . htmlspecialchars($fileBasePath, ENT_QUOTES, 'UTF-8') . '"';
			$debug .= ' categoryPagePath="' . htmlspecialchars($categoryPagePath, ENT_QUOTES, 'UTF-8') . '"';
			$debug .= ' linkPath="' . htmlspecialchars($linkPath, ENT_QUOTES, 'UTF-8') . '"';
			$debug .= " -->\n";
		}
		$links[] = '[' . escape_category_markdown($category) . '](' . $linkPath . ')';
	}

	return $debug . implode(', ', $links) . "\n\n";
}

/*
Build the page map for each category.
*/
function build_category_page_map($pages)
{
	$categories = [];
	foreach ($pages as $page)
	{
		$cats = $page->getCategories();
		if (empty($cats))
		{
			continue;
		}

		foreach ($cats as $cat)
		{
			if (!array_key_exists($cat, $categories))
			{
				$categories[$cat] = [];
			}
			$categories[$cat][] = $page;
		}
	}

	return $categories;
}

/*
Parse category_list tag arguments. Options come first, in any order.
@return array|null Arguments, or NULL when an option is invalid.
*/
function parse_category_list_arguments($rawArgs)
{
	$filter = trim($rawArgs);
	$heading_level = 2;
	$matchMode = NULL;

	while (preg_match('/^(size|match)\s*=\s*([^,]*)(?:,\s*(.*))?$/u', $filter, $match))
	{
		$value = strtolower(trim($match[2]));
		if ($match[1] === 'size' && preg_match('/^[1-6]$/', $value))
		{
			$heading_level = intval($value);
		}
		else if ($match[1] === 'match' && ($value === 'all' || $value === 'any'))
		{
			$matchMode = $value;
		}
		else
		{
			return NULL;
		}
		$filter = isset($match[3]) ? trim($match[3]) : '';
	}

	// Combining categories needs at least one name.
	if ($matchMode !== NULL && split_category_names($filter) === [])
	{
		return NULL;
	}

	return [
		'filter' => $filter,
		'heading_level' => $heading_level,
		'match' => $matchMode,
	];
}

/*
Find pages that belong to all or any of the categories. Each page is returned once.
*/
function find_pages_by_categories($pages, $categories, $matchMode)
{
	$matchedPages = [];
	foreach ($pages as $page)
	{
		$count = count(array_intersect($categories, $page->getCategories()));
		if ($matchMode === 'all' ? $count === count($categories) : $count > 0)
		{
			$matchedPages[] = $page;
		}
	}

	return $matchedPages;
}

/*
Generate one heading and its page links as Markdown.
*/
function build_category_section_markdown($heading, $pages, $heading_level, $outputPath)
{
	$body = str_repeat('#', $heading_level) . ' ' . $heading . "\n\n";
	foreach ($pages as $page)
	{
		$linkPath = $outputPath !== NULL ? encode_url_path(build_relative_link_path($outputPath, $page->getOutputFilePath())) : $page->getNetworkPath();
		$body .= "* [" . escape_title_markdown($page->getTitle()) . "](" . $linkPath . ")\n";
	}

	return $body . "\n";
}

/*
Generate a category list as Markdown.
@param $matchMode  'all' or 'any' for one combined list, or NULL for one list per category.
*/
function build_category_list_markdown($pages, $filter, $heading_level = 2, $outputPath = NULL, $matchMode = NULL)
{
	$filters = split_category_names($filter);
	if ($matchMode !== NULL)
	{
		$heading = implode($matchMode === 'all' ? ' + ' : ' / ', array_map('escape_category_markdown', $filters));
		return build_category_section_markdown($heading, find_pages_by_categories($pages, $filters, $matchMode), $heading_level, $outputPath);
	}

	$categories = build_category_page_map($pages);
	$body = '';
	foreach (!empty($filters) ? $filters : array_keys($categories) as $category)
	{
		$categoryPages = array_key_exists($category, $categories) ? $categories[$category] : [];
		$body .= build_category_section_markdown(escape_category_markdown($category), $categoryPages, $heading_level, $outputPath);
	}

	return $body;
}
