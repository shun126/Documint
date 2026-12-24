<?php

////////////////////////////////////////////////////////////////////////////////
/*
Heading IDs and tables of contents.
Markdown is converted in several parts, and nested headings are converted later
than the others, so headings are only marked during conversion. IDs are assigned
at the end, in the order in which the headings appear on the page.
*/

/*
Create the ID text of a heading in the same way as GitHub.
Letters, digits, marks, underscores, and hyphens are kept, and spaces become hyphens.
*/
function create_heading_slug($text)
{
	$text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
	$slug = preg_replace('/[^\p{L}\p{M}\p{Nd}\p{Nl}\p{Pc}\x{24B6}-\x{24E9}\- ]+/u', '', $text);
	return str_replace(' ', '-', (string)$slug);
}

/*
Return an unused ID. The second "Overview" becomes "overview-1".
@param $usedIds  ID => number of the last suffix. Updated by this function.
*/
function create_unique_heading_id($text, &$usedIds)
{
	$slug = create_heading_slug($text);
	if ($slug === '')
	{
		$slug = 'section';
	}

	$id = $slug;
	while (isset($usedIds[$id]))
	{
		$usedIds[$slug] += 1;
		$id = $slug . '-' . $usedIds[$slug];
	}
	$usedIds[$id] = 0;

	return $id;
}

/*
Parse the levels of a {{toc}} tag, such as "2-4" or "2".
@return array|null First and last level, or NULL when the levels are invalid.
*/
function parse_toc_levels($rawArgs)
{
	$args = trim($rawArgs);
	if ($args === '')
	{
		return [2, 3];
	}
	if (!preg_match('/^([1-6])(?:\s*-\s*([1-6]))?$/', $args, $match))
	{
		return NULL;
	}

	$first = intval($match[1]);
	$last = isset($match[2]) ? intval($match[2]) : $first;
	return $first <= $last ? [$first, $last] : NULL;
}

/*
Create the mark that is replaced with a table of contents.
*/
function create_toc_placeholder($levels)
{
	return '<!-- documint-toc ' . $levels[0] . '-' . $levels[1] . ' -->' . "\n";
}

/*
Render a table of contents as a nested list.
@param $headings  List of ['level' => 1 to 6, 'id' => ID, 'html' => inline HTML without links].
*/
function render_toc_html($headings, $levels)
{
	$html = '';
	// Levels of the open lists. A skipped level, such as h4 after h2, opens only one list.
	$openLevels = [];
	foreach ($headings as $heading)
	{
		$level = $heading['level'];
		if ($level < $levels[0] || $level > $levels[1] || trim(strip_tags($heading['html'])) === '')
		{
			continue;
		}

		while (count($openLevels) > 1 && $level <= $openLevels[count($openLevels) - 2])
		{
			array_pop($openLevels);
			$html .= '</li></ul>';
		}
		if ($openLevels === [] || $level > end($openLevels))
		{
			$openLevels[] = $level;
			$html .= '<ul>';
		}
		else
		{
			$openLevels[count($openLevels) - 1] = $level;
			$html .= '</li>';
		}
		$html .= '<li><a href="#' . rawurlencode($heading['id']) . '">' . $heading['html'] . '</a>';
	}

	if ($html === '')
	{
		return '';
	}
	return '<nav class="documint-toc">' . $html . str_repeat('</li></ul>', count($openLevels)) . "</nav>\n";
}

/*
Find the IDs in raw HTML. An ID can have double quotes, single quotes, or no quotes.
@param $includesAnchorNames  Also return the names in <a name="...">, which links can use as well.
*/
function find_raw_html_ids($html, $includesAnchorNames = false)
{
	// The text in comments, scripts, and styles is not a tag, so it is skipped.
	$attributes = '((?:[^>"\']++|"[^"]*"|\'[^\']*\')*+)';
	$pattern = '/<!--(?:[^-]++|-(?!->))*+-->|(?|' .
		'<(script|style)(?=[\s\/>])' . $attributes . '>(?:[^<]++|<(?!\/\1\b))*+|' .
		'<([a-z][^\s\/>]*+)' . $attributes . '>)/i';
	if (preg_match_all($pattern, $html, $tags, PREG_SET_ORDER) === false)
	{
		throw new RuntimeException('HTML tags cannot be processed. ' . preg_last_error());
	}

	$ids = [];
	foreach ($tags as $tag)
	{
		if (!isset($tag[2]))
		{
			continue;
		}
		$names = $includesAnchorNames && strcasecmp($tag[1], 'a') === 0 ? ['id', 'name'] : ['id'];
		// Read whole attributes, because a value such as title="id=setup" can look like an ID.
		preg_match_all('/([^\s"\'\/=]++)\s*+=\s*+(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']++))/', $tag[2], $matches, PREG_SET_ORDER);
		foreach ($matches as $match)
		{
			// Only the first attribute with the same name is valid.
			$index = array_search(strtolower($match[1]), $names, true);
			if ($index !== false)
			{
				unset($names[$index]);
				$ids[] = html_entity_decode(end($match), ENT_QUOTES | ENT_HTML5, 'UTF-8');
			}
		}
	}
	return $ids;
}

/*
Replace the marks of headings with IDs, and the marks of {{toc}} tags with links.
@param $addIds  Set to false for a part of a page, such as the sidebar.
*/
function complete_headings($html, $addIds)
{
	if (!$addIds)
	{
		return str_replace(' ' . DOCUMINT_HEADING_MARK, '', $html);
	}

	// Keep the IDs in raw HTML, because existing links can point to them.
	$usedIds = array_fill_keys(find_raw_html_ids($html), 0);

	$headings = [];
	$result = preg_replace_callback('/<h([1-6]) ' . preg_quote(DOCUMINT_HEADING_MARK, '/') . '>(.*?)<\/h\1>/s', function($match) use (&$headings, &$usedIds)
	{
		$text = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		$id = create_unique_heading_id($text, $usedIds);
		// Links and images cannot be used inside the links of a table of contents.
		$inlineHtml = preg_replace('/<(code|em|strong|del)\b[^>]*>/i', '<$1>', strip_tags($match[2], '<code><em><strong><del>'));
		$headings[] = ['level' => intval($match[1]), 'id' => $id, 'html' => trim($inlineHtml)];
		return '<h' . $match[1] . ' id="' . htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $match[2] . '</h' . $match[1] . '>';
	}, $html);
	if ($result === NULL)
	{
		throw new RuntimeException('Headings cannot be processed. ' . preg_last_error());
	}

	return preg_replace_callback('/<!-- documint-toc ([1-6])-([1-6]) -->\n?/', function($match) use ($headings)
	{
		return render_toc_html($headings, [intval($match[1]), intval($match[2])]);
	}, $result);
}

////////////////////////////////////////////////////////////////////////////////
/*
Links to headings are recorded during conversion and checked at the end, because
the IDs of a page are not known until the page is complete.
*/

// Markdown file path => link => ['fragment' => text after "#", 'outputs' => [output path => true]].
$headingLinks = [];
// Output path => [ID => true].
$linkTargets = [];

/*
Record a link that has a fragment.
@param $targetOutputPath  Output path of the page that must contain the heading.
*/
function register_heading_link($sourcePath, $href, $targetOutputPath, $fragment)
{
	global $headingLinks;

	// Browsers do not use a text directive, such as "#setup:~:text=word", to find the ID.
	$fragment = explode(':~:', $fragment, 2)[0];
	// "#" and "#top" move to the top of every page.
	if ($fragment === '' || strcasecmp(rawurldecode($fragment), 'top') === 0)
	{
		return;
	}

	$headingLinks[$sourcePath][$href]['fragment'] = $fragment;
	$headingLinks[$sourcePath][$href]['outputs'][$targetOutputPath] = true;
}

/*
Record the IDs of a complete page, including the IDs in its template and sidebar.
*/
function register_link_targets($outputPath, $html)
{
	global $linkTargets;

	// A page such as .php can create IDs on the server, so links to it cannot be checked.
	if (preg_match('/\.html?$/i', $outputPath))
	{
		$linkTargets[$outputPath] = array_fill_keys(find_raw_html_ids($html, true), true);
	}
}

/*
Register a warning for every link to a heading that does not exist.
A link such as "#setup" in a sidebar is on many pages. It is reported when no page has the ID.
*/
function check_heading_links()
{
	global $headingLinks, $linkTargets;

	foreach ($headingLinks as $sourcePath => $links)
	{
		foreach ($links as $href => $link)
		{
			// Pages that are not in the list could not be checked or generated.
			$targets = array_intersect_key($linkTargets, $link['outputs']);
			// IDs are case-sensitive, and browsers also try the decoded text.
			$found = array_filter($targets, function($ids) use ($link)
			{
				return isset($ids[$link['fragment']]) || isset($ids[rawurldecode($link['fragment'])]);
			});
			if ($targets !== [] && $found === [])
			{
				register_link_warning($sourcePath, $href, 'Linked heading not found.');
			}
		}
	}
}
