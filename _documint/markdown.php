<?php

/**
 * Markdown parser class.
 */
class Markdown extends Parsedown
{
	private $sourcePath;
	private $outputPath;
	private $pages;

	public function __construct($sourcePath = NULL, $outputPath = NULL, $pages = [])
	{
		$this->sourcePath = $sourcePath;
		$this->outputPath = $outputPath;
		$this->pages = $pages;
	}

	/**
     * Override image handling.
	 */
	protected function inlineImage($Excerpt)
	{
		$Inline = parent::inlineImage($Excerpt);
		if (isset($Inline))
		{
            // Parse the file extension.
			$sourcePath = preg_replace('/[?#].*$/s', '', $Inline["element"]["attributes"]['src']);
			$extension = pathinfo((string)$sourcePath, PATHINFO_EXTENSION);
			if (is_string($extension))
			{
				if (strcasecmp($extension, "mp4") == 0)
				{
                    // Video.
					$Inline["element"]["name"] = "video";
					// A video needs a closing tag. Without it, browsers hide the text that follows.
					$Inline["element"]["text"] = '';
					$Inline["element"]["attributes"] += array('controls'=>'');
					$Inline["element"]["attributes"] += array('class'=>'embed-responsive embed-responsive-16by9 img-fluid');
				}
				else
				{
                    // Image.
					$Inline["element"]["attributes"] += array('class'=>'img-fluid');
				}
			}
		}
		return $Inline;
	}

	/**
	 * Override table handling to apply the Bootstrap table style.
	 */
	protected function blockTable($Line, ?array $Block = null)
	{
		$Block = parent::blockTable($Line, $Block);
		if ($Block)
		{
			$Block['element']['attributes']['class'] = 'table';
		}
		return $Block;
	}

	/**
	 * Wrap a finished table so that only the table scrolls on a narrow screen.
	 */
	protected function blockTableComplete($Block)
	{
		$Block['element'] = [
			'name' => 'div',
			'attributes' => ['class' => 'table-responsive'],
			'element' => $Block['element'],
		];
		return $Block;
	}

	/**
	 * Override heading handling.
	 * Parsedown removes every "#" at the end, so "About C#" would become "About C".
	 */
	protected function blockHeader($Line)
	{
		$Block = parent::blockHeader($Line);
		$text = substr($Line['text'], strspn($Line['text'], '#'));
		// Without a space after the opening marker, keep Parsedown's handling of "##Heading##".
		if ($Block && preg_match('/^[ \t]/', $text))
		{
			$Block['element']['handler']['argument'] = strip_heading_closing_marker($text);
		}
		return $this->markHeading($Block);
	}

	/**
	 * Override handling of headings that are underlined with "===" or "---".
	 */
	protected function blockSetextHeader($Line, ?array $Block = null)
	{
		return $this->markHeading(parent::blockSetextHeader($Line, $Block));
	}

	/**
	 * Mark a heading so that complete_headings() can assign its ID.
	 */
	private function markHeading($Block)
	{
		if ($Block)
		{
			$Block['element']['attributes']['data-documint-heading'] = '';
		}
		return $Block;
	}

	/**
     * Override link handling.
	 */
	protected function inlineLink($Excerpt)
	{
		$Excerpt = parent::inlineLink($Excerpt);
		if ($Excerpt)
		{
			if ($Excerpt["element"]["name"] === "a")
			{
				$Excerpt["element"]['attributes']['href'] = rewrite_markdown_link_to_html(
					$Excerpt["element"]['attributes']['href'],
					$this->sourcePath,
					$this->outputPath,
					$this->pages
				);
			}
		}
		return $Excerpt ;
	}

	/**
	 * Convert the Markdown parts of one page, which are separated by diagrams or raw HTML.
	 * A definition such as "[guide]: setup.md" can be used in every part. A part uses its
	 * own definition first, so parts can use the same name for different links.
	 * @return array HTML of each part.
	 */
	public function convertParts($sources)
	{
		$elements = [];
		$definitions = [];
		foreach ($sources as $index => $source)
		{
			// Only blocks are parsed here. Links are resolved when the elements are rendered.
			$elements[$index] = $this->textElements($source);
			$definitions[$index] = isset($this->DefinitionData['Reference']) ? $this->DefinitionData['Reference'] : [];
		}

		$pageDefinitions = [];
		foreach ($definitions as $partDefinitions)
		{
			$pageDefinitions += $partDefinitions;
		}

		$html = [];
		foreach ($elements as $index => $partElements)
		{
			$this->DefinitionData = ['Reference' => $definitions[$index] + $pageDefinitions];
			$html[$index] = trim($this->elements($partElements), "\n");
		}
		return $html;
	}

	/**
	 * Convert the text of a heading to a page title without Markdown and HTML markup.
	 * Text that looks like an unknown tag, such as "vector<T>", is kept.
	 * @param array $referenceNames Lowercase names of the reference definitions on the page.
	 * @return string Text in which special characters are HTML entities.
	 */
	public function convertToTitle($text, $referenceNames)
	{
		$this->DefinitionData = ['Reference' => array_fill_keys($referenceNames, ['url' => '', 'title' => NULL])];
		$html = preg_replace('/<!--.*?-->/s', '', $this->line($text));
		$title = preg_replace_callback('/<\/?([a-z][a-z0-9]*)\b[^<>]*>/i', function($match)
		{
			$knownTags = ' a abbr b bdi bdo big br cite code del dfn em font i img ins kbd mark picture q s samp small source span strike strong sub sup time tt u var video wbr ';
			if (strpos($knownTags, ' ' . strtolower($match[1]) . ' ') === false)
			{
				return htmlspecialchars($match[0], ENT_QUOTES, 'UTF-8', false);
			}
			return strcasecmp($match[1], 'br') === 0 ? ' ' : '';
		}, (string)$html);
		$title = trim((string)preg_replace('/\s+/', ' ', (string)$title));

		// A heading can have only a logo. Badges next to text are not part of the title.
		if ($title === '' && preg_match_all('/<img\b[^<>]*\balt="([^"]*)"/i', (string)$html, $matches))
		{
			$title = trim(implode(' ', $matches[1]));
		}
		return $title;
	}
};

/**
 * Remove the optional closing marker of a heading, such as "Heading ##".
 * As in CommonMark, the marker must follow a space.
 */
function strip_heading_closing_marker($text)
{
	return trim(preg_replace('/(?:^|[ \t]+)#+[ \t]*$/', '', $text), " \t");
}

/**
 * Index the pages by path, because every link on every page needs a lookup.
 * @return array ['files' => [...], 'sources' => [...], 'urls' => [...]], each from a path to a page.
 */
function get_page_index($pages)
{
	static $indexedPages = NULL;
	static $index = [];
	if ($indexedPages === $pages)
		return $index;

	$indexedPages = $pages;
	$index = ['files' => [], 'sources' => [], 'urls' => []];
	foreach ($pages as $page)
	{
		$index['files'] += [normalize_file_path($page->getFilePath()) => $page];
		if ($page->getSourceRelativePath() !== NULL)
			$index['sources'] += [normalize_file_path($page->getSourceRelativePath()) => $page];
		$urlPath = rawurldecode(parse_url($page->getNetworkPath(), PHP_URL_PATH));
		$index['urls'] += [normalize_file_path(dirname($urlPath) . '/' . basename($page->getFilePath())) => $page];
	}
	return $index;
}

/**
 * Find the page of a Markdown file.
 */
function find_page_by_file_path($pages, $path)
{
	$index = get_page_index($pages);
	return isset($index['files'][$path]) ? $index['files'][$path] : NULL;
}

/**
 * Find the page of a link that starts with "/". The path starts at the directory of
 * the site, or includes the base path of its URL.
 */
function find_page_by_url_path($pages, $path)
{
	$index = get_page_index($pages);
	if (isset($index['sources'][$path]))
		return $index['sources'][$path];
	return isset($index['urls'][$path]) ? $index['urls'][$path] : NULL;
}

/**
 * Make a relative link or image work on the page that displays it.
 * A sidebar is displayed on pages in other directories.
 */
function rebase_relative_link($href, $sourcePath, $outputPath)
{
	$sourceDirectory = normalize_file_path(dirname($sourcePath));
	if ($sourceDirectory === normalize_file_path(dirname($outputPath)) || !preg_match('/^([^\/?#][^?#]*)(.*)$/s', $href, $match))
		return $href;

	$targetPath = normalize_file_path($sourceDirectory . '/' . rawurldecode($match[1]));
	$linkPath = encode_url_path(build_relative_link_path($outputPath, $targetPath));
	if (substr($match[1], -1) === '/' && substr($linkPath, -1) !== '/')
		$linkPath .= '/';
	return $linkPath . $match[2];
}

function rewrite_markdown_link_to_html($href, $sourcePath, $outputPath, $pages = [])
{
	if ($sourcePath === NULL || $outputPath === NULL || $href === '')
		return $href;
	if ($href[0] === '#')
	{
		register_heading_link($sourcePath, $href, $outputPath, substr($href, 1));
		return $href;
	}
	if (is_external_link($href))
		return $href;

	$url = parse_url($href);
	if ($url === false || !array_key_exists('path', $url) || $url['path'] === '')
		return $href;
	if (array_key_exists('scheme', $url) || array_key_exists('host', $url))
		return $href;

	$path = pathinfo($url['path']);
	if (!array_key_exists('extension', $path) || strcasecmp($path['extension'], 'md') !== 0)
		return rebase_relative_link($href, $sourcePath, $outputPath);

	if (strpos($url['path'], '/') === 0)
	{
		$page = find_page_by_url_path($pages, normalize_file_path(rawurldecode($url['path'])));
		if ($page !== NULL)
		{
			// The network path includes the base path of the site.
			$linkPath = $page->getNetworkPath();
			if (array_key_exists('fragment', $url))
				register_heading_link($sourcePath, $href, $page->getOutputFilePath(), $url['fragment']);
		}
		else
		{
			if (!empty($pages))
				register_broken_link_warning($sourcePath, $href, false);
			$outputFileName = $path['basename'] === 'README.md' && pages_use_readme_index($pages) ? 'index.html' : $path['filename'] . '.html';
			$linkPath = substr($url['path'], 0, strrpos($url['path'], '/') + 1) . $outputFileName;
		}
		if (array_key_exists('query', $url))
			$linkPath .= '?' . $url['query'];
		if (array_key_exists('fragment', $url))
			$linkPath .= '#' . $url['fragment'];
		return $linkPath;
	}

	$sourceDirectory = dirname($sourcePath);
	$targetMarkdownPath = normalize_file_path($sourceDirectory . DIRECTORY_SEPARATOR . rawurldecode($url['path']));
	$targetPathInfo = pathinfo($targetMarkdownPath);
	$targetHtmlPath = $targetPathInfo['dirname'] . DIRECTORY_SEPARATOR . $targetPathInfo['filename'] . '.html';
	$page = find_page_by_file_path($pages, $targetMarkdownPath);
	if ($page !== NULL)
	{
		$targetHtmlPath = $page->getOutputFilePath();
		if (array_key_exists('fragment', $url))
			register_heading_link($sourcePath, $href, $targetHtmlPath, $url['fragment']);
	}
	else if (!empty($pages))
	{
		register_broken_link_warning($sourcePath, $href, is_file($targetMarkdownPath));
	}
	$linkPath = encode_url_path(build_relative_link_path($outputPath, $targetHtmlPath));

	if (array_key_exists('query', $url))
		$linkPath .= '?' . $url['query'];
	if (array_key_exists('fragment', $url))
		$linkPath .= '#' . $url['fragment'];

	return $linkPath;
}

function pages_use_readme_index($pages)
{
	foreach ($pages as $page)
	{
		if (basename($page->getFilePath()) === 'README.md' && basename($page->getOutputFilePath()) === 'index.html')
		{
			return true;
		}
	}

	return false;
}

////////////////////////////////////////////////////////////////////////////////
/**
 * Encode PlantUML text.
 */
function encodep($text)
{
	 $compressed = gzdeflate($text, 9);
	 return encode64($compressed);
}

/**
 * Encode a 6-bit value for PlantUML.
 */
function encode6bit($b)
{
	 if ($b < 10) {
		  return chr(48 + $b);
	 }
	 $b -= 10;
	 if ($b < 26) {
		  return chr(65 + $b);
	 }
	 $b -= 26;
	 if ($b < 26) {
		  return chr(97 + $b);
	 }
	 $b -= 26;
	 if ($b == 0) {
		  return '-';
	 }
	 if ($b == 1) {
		  return '_';
	 }
	 return '?';
}

/**
 * Append three bytes to the PlantUML encoding.
 */
function append3bytes($b1, $b2, $b3)
{
	 $c1 = $b1 >> 2;
	 $c2 = (($b1 & 0x3) << 4) | ($b2 >> 4);
	 $c3 = (($b2 & 0xF) << 2) | ($b3 >> 6);
	 $c4 = $b3 & 0x3F;
	 $r = "";
	 $r .= encode6bit($c1 & 0x3F);
	 $r .= encode6bit($c2 & 0x3F);
	 $r .= encode6bit($c3 & 0x3F);
	 $r .= encode6bit($c4 & 0x3F);
	 return $r;
}

/**
 * Encode compressed PlantUML bytes.
 */
function encode64($c)
{
	 $str = "";
	 $len = strlen($c);
	 for ($i = 0; $i < $len; $i+=3)
	 {
			if ($i+2==$len)
			{
				  $str .= append3bytes(ord(substr($c, $i, 1)), ord(substr($c, $i+1, 1)), 0);
			}
			else if ($i+1==$len)
			{
				  $str .= append3bytes(ord(substr($c, $i, 1)), 0, 0);
			}
			else
			{
				  $str .= append3bytes(ord(substr($c, $i, 1)), ord(substr($c, $i+1, 1)),
					  ord(substr($c, $i+2, 1)));
			}
	 }
	 return $str;
}

////////////////////////////////////////////////////////////////////////////////
/**
 * Get the PlantUML server URL without a trailing slash.
 * Keep the default here: constants.php is loaded before config.php, so defining
 * it there would make PHP ignore the value from config.php.
 * @return string Server URL, or an empty string when external rendering is disabled.
 */
function get_plantuml_server_url()
{
	if (!defined('DOCUMINT_PLANTUML_SERVER_URL'))
	{
		return 'https://www.plantuml.com/plantuml';
	}

	$url = rtrim((string)DOCUMINT_PLANTUML_SERVER_URL, '/');
	if ($url !== '' && !preg_match('/^https?:\/\/[^\/\s?#]+[^\s?#]*$/iD', $url))
	{
		throw new RuntimeException("DOCUMINT_PLANTUML_SERVER_URL must be empty or start with http:// or https://, without a query or fragment. '" . $url . "'");
	}

	return $url;
}

/**
 * Render PlantUML source as an image, or as source code when no server is used.
 * The viewer's browser requests the image, and its URL contains the diagram source.
 */
function render_plantuml($code)
{
	$serverUrl = get_plantuml_server_url();
	if ($serverUrl === '')
	{
		return '<pre><code class="language-plantuml">' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</code></pre>' . PHP_EOL;
	}

	$imageUrl = $serverUrl . '/svg/' . encodep($code);
	return '<img src="' . htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') . '" alt="PlantUML diagram">' . PHP_EOL;
}

/**
 * Render a PlantUML block.
 */
function plantuml($file, $endtag, &$lineNumber)
{
	$code = '';

	while (($line = fgets($file)) !== false)
	{
		$lineNumber += 1;
		$token = trim($line);
		if ($token === $endtag)
			break;

		$code .= $line;
	}

	return render_plantuml($code);
}

/**
 * Render a Mermaid block.
 */
function mermaid($file, &$lineNumber)
{
	$code = '';

	while (($line = fgets($file)) !== false)
	{
		$lineNumber += 1;
		$token = trim($line);
		if ($token === '```')
			break;

		$code .= $line;
	}

	// Mermaid reads the text of the element, so "<<interface>>" must not become a tag.
	// Entities that were written as a workaround are kept.
	return '<pre class="mermaid">' . htmlspecialchars($code, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8', false) . '</pre>' . PHP_EOL;
}

////////////////////////////////////////////////////////////////////////////////
/**
 * Convert the parts of a page to HTML.
 * @param array $parts List of ['markdown' => Markdown text, 'html' => HTML that follows it].
 */
function convert_page_parts($parts, $sourcePath = NULL, $outputPath = NULL, $pages = [])
{
	$markdown = new Markdown($sourcePath, $outputPath, $pages);
	$markdown->setMarkupEscaped(false);

	$html = '';
	foreach ($markdown->convertParts(array_column($parts, 'markdown')) as $index => $markdownHtml)
	{
		$html .= $markdownHtml . $parts[$index]['html'];
	}
	return $html;
}

$parseWarnings = [];

/**
 * Register a warning for every line that links to a page that is not generated.
 */
function register_broken_link_warning($sourcePath, $href, $targetExists)
{
	// A sidebar is parsed once per page, so look up each link only once.
	static $registeredLinks = [];
	$key = $sourcePath . "\0" . $href;
	if (isset($registeredLinks[$key]))
		return;
	$registeredLinks[$key] = true;

	register_link_warning($sourcePath, $href, $targetExists ? 'Linked Markdown file is not generated as a page.' : 'Linked Markdown file not found.');
}

/**
 * Register a warning for every line that contains a link.
 */
function register_link_warning($sourcePath, $href, $message)
{
	foreach (find_link_line_numbers($sourcePath, $href) as $lineNumber)
		register_parse_warning($sourcePath, $lineNumber, $message . " '" . $href . "'");
}

/**
 * Find the lines that contain a Markdown link. Parsedown does not report positions.
 * @return array Line numbers, or [0] when the link comes from an included file.
 */
function find_link_line_numbers($sourcePath, $href)
{
	$pattern = '/\](?:\(|:)\s*<?' . preg_quote($href, '/') . '(?=[\s)>]|$)/';
	$lineNumbers = [];
	$lineNumber = 0;
	$fence = NULL;

	$markdown = open_input_file($sourcePath, 'Markdown file');
	while (($line = fgets($markdown)) !== false)
	{
		$lineNumber += 1;
		$isInFence = $fence !== NULL;
		if (update_markdown_fence($line, $fence) || $isInFence)
			continue;
		if (preg_match($pattern, mask_inline_code(rtrim($line, "\r\n"))))
			$lineNumbers[] = $lineNumber;
	}
	fclose($markdown);

	return $lineNumbers !== [] ? $lineNumbers : [0];
}

/**
 * Register a parse warning. Use line number 0 when the line is unknown.
 */
function register_parse_warning($path, $lineNumber, $message)
{
	global $parseWarnings;

	$key = $path . ':' . $lineNumber . ':' . $message;
	if (array_key_exists($key, $parseWarnings))
		return;

	$parseWarnings[$key] = [
		'path' => $path,
		'line' => $lineNumber,
		'message' => $message,
	];
}

/**
 * Return true when the current run registered a warning.
 */
function parse_warning_occurred()
{
	global $parseWarnings;
	return count($parseWarnings) > 0;
}

/**
 * Write parse warnings to standard error, or display them in the browser.
 */
function display_parse_warnings()
{
	global $parseWarnings;

	if (PHP_SAPI !== 'cli')
	{
		echo render_parse_warnings();
		return;
	}

	foreach ($parseWarnings as $warning)
	{
		$line = $warning['line'] > 0 ? ':' . $warning['line'] : '';
		fwrite(STDERR, 'WARNING: ' . $warning['path'] . $line . ' ' . $warning['message'] . PHP_EOL);
	}
}

/**
 * Render parse warnings as HTML.
 */
function render_parse_warnings()
{
	global $parseWarnings;

	if (count($parseWarnings) === 0)
		return '';

	$html = '<div class="alert alert-warning" role="alert">';
	$html .= '<strong>Warnings</strong>';
	$html .= '<ul class="mb-0">';
	foreach ($parseWarnings as $warning)
	{
		$html .= '<li>';
		$html .= htmlspecialchars($warning['path'], ENT_QUOTES, 'UTF-8');
		$html .= ($warning['line'] > 0 ? ':' . $warning['line'] : '') . ' ';
		$html .= htmlspecialchars($warning['message'], ENT_QUOTES, 'UTF-8');
		$html .= '</li>';
	}
	$html .= '</ul>';
	$html .= '</div>';
	return $html;
}

/**
 * Read a source block, which is added to the page as it is.
 */
function source($file, &$lineNumber)
{
	$code = '';

	while (($line = fgets($file)) !== false)
	{
		$lineNumber += 1;
		$token = trim($line);
		if ($token === "```")
			break;

		$code .= $line;
	}

	return $code;
}

/**
 * Mask inline code spans while preserving byte offsets in the original line.
 */
function mask_inline_code($text)
{
	$masked = preg_replace_callback(
		'/(?<!`)(`+)(?!`)(.*?)\1(?!`)/u',
		function($match)
		{
			return str_repeat(' ', strlen($match[0]));
		},
		$text
	);

	return $masked !== NULL ? $masked : $text;
}

/**
 * Find the file name in an include tag. Text in two braces is not a tag.
 * @return string|null File name, or NULL when the text has no include tag.
 */
function find_included_filename($text)
{
	if (preg_match('/\{\{\{\s+([^{}]+?)\s+\}\}\}/u', $text, $match))
	{
		return $match[1];
	}

	return NULL;
}

/**
 * Parse Markdown and return HTML.
 */
function update_markdown_fence($line, &$fence)
{
	$line = rtrim($line, "\r\n");
	if ($fence !== NULL)
	{
		$marker = preg_quote($fence['marker'], '/');
		if (preg_match('/^ {0,3}' . $marker . '{' . $fence['length'] . ',}[ \t]*$/', $line))
		{
			$fence = NULL;
			return true;
		}
		return false;
	}

	if (!preg_match('/^ {0,3}(`{3,}|~{3,})(.*)$/', $line, $match))
		return false;
	if ($match[1][0] === '`' && strpos($match[2], '`') !== false)
		return false;
	$fence = ['marker' => $match[1][0], 'length' => strlen($match[1])];
	return true;
}

function parse_md($path, $pages, $outputPath = NULL, $addHeadingIds = true)
{
	$markdown = open_input_file($path, 'Markdown file');

	$parts = [];
	$body = '';
	$html = '';
	// Finish the current Markdown part, and add HTML that Markdown must not change.
	$addHtml = function($addedHtml) use (&$parts, &$body)
	{
		$parts[] = ['markdown' => $body, 'html' => $addedHtml];
		$body = '';
	};
	$lineNumber = 0;
	$htmlBlockStartLine = 0;
	$inHtmlBlock = false;
	$fence = NULL;
	while (($line = fgets($markdown)) !== false)
	{
		$lineNumber += 1;
		$token = trim($line);
		if ($inHtmlBlock)
		{
			if ($token === '{{/html}}')
			{
				$addHtml($html);
				$html = '';
				$inHtmlBlock = false;
			}
			else if ($token === '{{html}}')
			{
				fclose($markdown);
				throw new RuntimeException("Nested {{html}} block is not supported. '" . $path . "' line " . $lineNumber);
			}
			else
			{
				$html .= $line;
			}
		}
		else if ($fence !== NULL)
		{
			$body .= $line;
			update_markdown_fence($line, $fence);
		}
		else if ($token === '{{html}}')
		{
			$html = '';
			$htmlBlockStartLine = $lineNumber;
			$inHtmlBlock = true;
		}
		else if ($token === '{{/html}}')
		{
			fclose($markdown);
			throw new RuntimeException("Unexpected {{/html}} tag. '" . $path . "' line " . $lineNumber);
		}
		else if (preg_match('/^\{\{html/u', $token))
		{
			fclose($markdown);
			throw new RuntimeException("Unsupported html tag syntax. Use {{html}} ... {{/html}}. '" . $path . "' line " . $lineNumber);
		}
		else if ($token === '{{page_list}}')
		{
			foreach ($pages as $page)
			{
				$body .= "* [" . escape_title_markdown($page->getTitle()) . "](" . $page->getNetworkPath() . ")\n";
			}
			$body .= "\n";
			unset($page);
		}
		else if (preg_match('/^\{\{toc(?:\s+(.+))?\}\}$/u', $token, $match))
		{
			$levels = parse_toc_levels(isset($match[1]) ? $match[1] : '');
			if ($levels === NULL)
			{
				register_parse_warning($path, $lineNumber, "Invalid heading levels in a table of contents. Use a range such as {{toc 2-4}}. '" . $token . "'");
			}
			else if (!$addHeadingIds)
			{
				register_parse_warning($path, $lineNumber, "A table of contents is not available in the sidebar. '" . $token . "'");
			}
			else
			{
				$addHtml(create_toc_placeholder($levels));
			}
		}
		else if (preg_match('/^\{\{category_list(?:\s+(.+))?\}\}$/u', $token, $match))
		{
			$args = parse_category_list_arguments(isset($match[1]) ? $match[1] : '');
			if ($args !== NULL)
			{
				// Links are relative to the source file here, like the links that authors write.
				$body .= build_category_list_markdown($pages, $args['filter'], $args['heading_level'], $path, $args['match']);
			}
			else
			{
				register_parse_warning($path, $lineNumber, "Invalid option in a category list. Use size=1 to size=6, and match=all or match=any with category names. '" . $token . "'");
			}
		}
		else if (preg_match('/^\{\{category\s+(.+)\}\}$/u', $token, $match))
		{
			$categories = split_category_names($match[1]);
			$body .= build_category_links_markdown($categories, $path);
		}
		else if (preg_match('/^\{\{title\s+(.+)\}\}$/u', $token))
		{
            // Title is metadata and is not emitted.
		}
		else if (preg_match('/^\{\{output_extension\s+(.+)\}\}$/u', $token))
		{
            // Output extension is metadata and is not emitted.
		}
		else if ($token === "```source")
		{
			$addHtml(source($markdown, $lineNumber));
		}
		else if ($token === "```mermaid")
		{
			$addHtml(mermaid($markdown, $lineNumber));
		}
		else if ($token === "```plantuml")
		{
			$addHtml(plantuml($markdown, "```", $lineNumber));
		}
		else if ($token === "@startuml")
		{
			$addHtml(plantuml($markdown, "@enduml", $lineNumber));
		}
		else if (update_markdown_fence($line, $fence))
		{
			$body .= $line;
		}
		else
		{
			/*
            Triple braces include another file into the page.
            .pu files are rendered as PlantUML.
            .html and .htm files are included as HTML fragments.
            Other files are included as Markdown.
			*/
			$include_search_token = mask_inline_code($token);
			$filename = find_included_filename($include_search_token);
			if ($filename !== NULL)
			{
                // Parse the file extension.
				$extension = pathinfo($filename, PATHINFO_EXTENSION);

                // Resolve the included file path.
				$directory = pathinfo($path, PATHINFO_DIRNAME) . DIRECTORY_SEPARATOR;
				$contents_path = $directory . $filename;
				try
				{
					validate_input_file($contents_path, 'Included file');
					$inner_contents = @file_get_contents($contents_path);
					if ($inner_contents === false)
						throw new RuntimeException("Included file cannot be opened. '" . $contents_path . "'");
					$inner_contents = strip_utf8_bom($inner_contents);

					// html
					if ($extension === 'html' || $extension === 'htm')
					{
						$addHtml($inner_contents);
					}
					// plantuml
					else if ($extension === 'pu')
					{
						$addHtml(render_plantuml($inner_contents));
					}
					// markdown
					else
					{
						$body .= $inner_contents;
						// The next line of the page must not continue the last line of the file.
						if ($inner_contents !== '' && substr($inner_contents, -1) !== "\n")
							$body .= "\n";
					}
				}
				catch (RuntimeException $e)
				{
					$include_error = new RuntimeException($e->getMessage() . " Referenced from '" . $path . "' line " . $lineNumber, 0, $e);
					display_generation_error($include_error);
				}
			}
			else
			{
				$body .= $line;
			}
		}
	}

	fclose($markdown);

	if ($inHtmlBlock)
	{
		throw new RuntimeException("Unclosed {{html}} block. '" . $path . "' line " . $htmlBlockStartLine);
	}

	$addHtml('');
	return complete_headings(convert_page_parts($parts, $path, $outputPath, $pages), $addHeadingIds);
}

////////////////////////////////////////////////////////////////////////////////
/*
Read the lines that can contain page settings.
Fenced code and {{html}} blocks are skipped, because their content is displayed as is.
*/
function read_lines_outside_blocks($path)
{
	$markdown = open_input_file($path, 'Markdown file');
	try
	{
		$fence = NULL;
		$inHtmlBlock = false;
		while (($line = fgets($markdown)) !== false)
		{
			$token = trim($line);
			if ($inHtmlBlock)
			{
				$inHtmlBlock = $token !== '{{/html}}';
				continue;
			}
			$isInFence = $fence !== NULL;
			if (update_markdown_fence($line, $fence) || $isInFence)
			{
				continue;
			}
			if ($token === '{{html}}')
			{
				$inHtmlBlock = true;
				continue;
			}
			yield $line;
		}
	}
	finally
	{
		fclose($markdown);
	}
}

/*
Get the title from {{title ...}}, the first level-one heading, or the file name.
@param  $path  Markdown file path.
@return Title as text that can contain HTML entities.
*/
function get_title_from_markdown($path)
{
	$heading_title = NULL;
	// Lines of the current paragraph. A line of "=" below it makes it a heading.
	$paragraph = [];
	$isParagraph = true;
	$referenceNames = [];

	foreach (read_lines_outside_blocks($path) as $line)
	{
		$text = rtrim($line);
		if (preg_match('/^\{\{title\s+(.+)\}\}$/u', trim($line), $match))
		{
			$specified_title = trim($match[1]);
			if ($specified_title !== '')
			{
				return $specified_title;
			}
		}
		if (preg_match('/^ {0,3}\[(.+?)\]:[ ]*\S/', $text, $match))
		{
			$referenceNames[] = strtolower($match[1]);
			$paragraph = [];
			continue;
		}
		if ($heading_title !== NULL)
		{
			continue;
		}

		// Keep the first level-one heading. A line with four or more spaces is code.
		if (preg_match('/^ {0,3}#(?!#)(.*)$/', $text, $match))
		{
			// Parsedown also accepts "#Heading" and "#Heading#" without a space.
			$heading_text = preg_match('/^[ \t]/', $match[1]) ? strip_heading_closing_marker($match[1]) : trim(trim($match[1], '#'));
			$heading_title = $heading_text !== '' ? $heading_text : NULL;
			$paragraph = [];
		}
		else if ($paragraph !== [] && $isParagraph && preg_match('/^ {0,3}=+$/', $text))
		{
			$heading_title = implode(' ', $paragraph);
		}
		// Blank lines, tags, other headings, and horizontal rules end a paragraph.
		else if (trim($text) === '' || preg_match('/^(?:\s*\{\{| {0,3}#{2}| {0,3}[-*_][-*_ \t]*$)/', $text))
		{
			$paragraph = [];
		}
		else
		{
			// Lists, quotes, tables, HTML, and code are not paragraphs.
			if ($paragraph === [])
			{
				$isParagraph = !preg_match('/^(?: {4}| {0,3}\t| {0,3}(?:[>|<]|[-*+][ \t]|\d+[.)][ \t]))/', $text);
			}
			$paragraph[] = trim($text);
		}
	}

	if ($heading_title !== NULL)
	{
		$heading_title = (new Markdown())->convertToTitle($heading_title, $referenceNames);
	}
	return $heading_title !== NULL && $heading_title !== '' ? $heading_title : pathinfo($path, PATHINFO_FILENAME);
}

////////////////////////////////////////////////////////////////////////////////
/*
Get the output extension from {{output_extension ...}} or use html.
*/
function get_output_extension_from_markdown($path)
{
	foreach (read_lines_outside_blocks($path) as $line)
	{
		if (!preg_match('/^\{\{output_extension\s+(.+)\}\}$/u', trim($line), $match))
		{
			continue;
		}

		$specifiedExtension = ltrim(trim($match[1]), '.');
		if (!preg_match('/^[a-zA-Z0-9]+$/', $specifiedExtension))
		{
			throw new RuntimeException(
				"Invalid output extension '" . $match[1] . "'. Use letters and numbers only. '" . $path . "'"
			);
		}
		$extension = strtolower($specifiedExtension);
		if ($extension === 'md')
		{
			throw new RuntimeException("Output extension 'md' would overwrite the Markdown source. '" . $path . "'");
		}
		return $extension;
	}

	return 'html';
}

////////////////////////////////////////////////////////////////////////////////
/*
Get categories from a Markdown file.
*/
function get_categories_from_markdown($path)
{
	$categories = [];
	foreach (read_lines_outside_blocks($path) as $line)
	{
		if (preg_match('/^\{\{category\s+(.+)\}\}$/u', trim($line), $match))
		{
			foreach (split_category_names($match[1]) as $name)
			{
				$categories[$name] = true;
			}
		}
	}

	return array_keys($categories);
}
