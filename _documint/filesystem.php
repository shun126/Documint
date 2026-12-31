<?php

/*
Generate a relative link path.
*/
function build_relative_link_path($fromFilePath, $toFilePath)
{
	$fromDirectory = str_replace('\\', '/', dirname($fromFilePath));
	$toFilePath = str_replace('\\', '/', $toFilePath);
	$fromParts = explode('/', trim($fromDirectory, '/'));
	$toParts = explode('/', trim($toFilePath, '/'));
	if (count($fromParts) === 1 && $fromParts[0] === '')
	{
		$fromParts = [];
	}
	if (count($toParts) === 1 && $toParts[0] === '')
	{
		$toParts = [];
	}

	$index = 0;
	$max = min(count($fromParts), count($toParts));
	while ($index < $max && $fromParts[$index] === $toParts[$index])
	{
		$index += 1;
	}

	$relativeParts = array_fill(0, count($fromParts) - $index, '..');
	$relativeParts = array_merge($relativeParts, array_slice($toParts, $index));
	if (empty($relativeParts))
	{
		return './';
	}

	return implode('/', $relativeParts);
}

/*
List the names in a directory in the same order on every system.
Numbers in names are compared by value, so "2" is before "10".
*/
function list_directory($path)
{
	$names = scandir($path);
	if ($names === false)
	{
		return [];
	}

	$names = array_values(array_diff($names, ['.', '..']));
	usort($names, function($a, $b)
	{
		$order = strnatcasecmp($a, $b);
		return $order !== 0 ? $order : strcmp($a, $b);
	});
	return $names;
}

/*
Encode a file path for use in a URL. Slashes are kept.
*/
function encode_url_path($path)
{
	return implode('/', array_map('rawurlencode', explode('/', str_replace(DIRECTORY_SEPARATOR, '/', $path))));
}

function is_external_link($href)
{
	return preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) === 1 || strpos($href, '//') === 0 || strpos($href, '#') === 0;
}

function normalize_file_path($path)
{
	$path = str_replace('\\', '/', $path);
	$prefix = '';
	if (preg_match('/^[A-Za-z]:\//', $path) === 1)
	{
		$prefix = substr($path, 0, 3);
		$path = substr($path, 3);
	}
	else if (strpos($path, '/') === 0)
	{
		$prefix = '/';
		$path = substr($path, 1);
	}

	$parts = [];
	foreach (explode('/', $path) as $part)
	{
		if ($part === '' || $part === '.')
			continue;
		if ($part === '..')
		{
			if (!empty($parts) && end($parts) !== '..')
				array_pop($parts);
			else
				$parts[] = $part;
			continue;
		}
		$parts[] = $part;
	}

	return $prefix . implode('/', $parts);
}

/*
Compare canonical paths using the platform's path case conventions. Do not
depend on inode values, which are not reliable on all Windows PHP versions.
*/
function is_same_directory_path($a, $b)
{
	$a = normalize_file_path($a);
	$b = normalize_file_path($b);
	return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($a, $b) === 0 : $a === $b;
}

/*
Prepare the _page_list directory.
*/
function prepare_page_list_directory($fileBasePath)
{
	$pageListDirectory = $fileBasePath . DIRECTORY_SEPARATOR . DOCUMINT_PAGE_LIST_DIR_NAME;
	if (file_exists($pageListDirectory) && !is_dir($pageListDirectory))
	{
		throw new RuntimeException("Cannot create directory. '" . $pageListDirectory . "' already exists.");
	}
	if (!file_exists($pageListDirectory) && !mkdir($pageListDirectory, 0777, true))
	{
		throw new RuntimeException("Cannot create directory. '" . $pageListDirectory . "'");
	}

	return $pageListDirectory;
}

////////////////////////////////////////////////////////////////////////////////
/**
 * Validate a required input file before reading it.
 */
function validate_input_file($path, $description = 'Input file')
{
	if (!is_string($path) || trim($path) === '')
	{
		throw new RuntimeException($description . ' path is not specified.');
	}
	if (!file_exists($path))
	{
		throw new RuntimeException($description . " not found. '" . $path . "'");
	}
	if (!is_file($path))
	{
		throw new RuntimeException($description . " is not a file. '" . $path . "'");
	}
	if (!is_readable($path))
	{
		throw new RuntimeException($description . " is not readable. '" . $path . "'");
	}
}

/**
 * Remove a UTF-8 byte order mark from the beginning of text.
 */
function strip_utf8_bom($text)
{
	return strncmp($text, "\xEF\xBB\xBF", 3) === 0 ? substr($text, 3) : $text;
}

/**
 * Open an input file and skip its UTF-8 byte order mark.
 */
function open_input_file($path, $description = 'Input file')
{
	validate_input_file($path, $description);
	$handle = @fopen($path, 'rt');
	if ($handle === false)
	{
		throw new RuntimeException($description . " cannot be opened. '" . $path . "'");
	}
	if (fread($handle, 3) !== "\xEF\xBB\xBF")
	{
		rewind($handle);
	}
	return $handle;
}

function write_output_file($path, $contents)
{
	$out = @fopen($path, 'wt');
	if ($out === false)
	{
		throw new RuntimeException("Cannot open output file. '" . $path . "'");
	}

	try
	{
		$length = strlen($contents);
		$written = 0;
		while ($written < $length)
		{
			$result = @fwrite($out, substr($contents, $written));
			if ($result === false || $result === 0)
			{
				throw new RuntimeException("Cannot write to output file. '" . $path . "'");
			}
			$written += $result;
		}
	}
	finally
	{
		fclose($out);
	}
}
/**
 * Search for template.html upward through parent directories.
 */
function recursive_resolve_template_path($path)
{
	$template_file_name = $path . DIRECTORY_SEPARATOR . 'template.html';
	// A server can forbid access to directories above the site, so ignore that warning.
	if (@file_exists($template_file_name) == true)
		return $template_file_name;

	$parent_path = dirname($path);
	if ($parent_path === $path || (isset($GLOBALS['documint_template_root']) && is_same_directory_path($path, $GLOBALS['documint_template_root'])))
		return NULL;

	return recursive_resolve_template_path($parent_path);
}

/**
 * Search for template.html upward through parent directories.
 * Fallback to the default template when no local template exists.
 */
function resolve_template_path($path)
{
	$template_file_name = recursive_resolve_template_path($path);
	if ($template_file_name != NULL)
		return $template_file_name;

	$template_file_name = __DIR__ . DIRECTORY_SEPARATOR . 'template.html';
	if (file_exists($template_file_name) == true)
		return $template_file_name;

	return NULL;
}

/**
 * Search for sidebar.md upward through parent directories.
 */
function recursive_resolve_sidebar_path($path)
{
	$sidebar_file_name = $path . DIRECTORY_SEPARATOR . 'sidebar.md';
	// A server can forbid access to directories above the site, so ignore that warning.
	if (@file_exists($sidebar_file_name) == true)
		return $sidebar_file_name;

	$parent_path = dirname($path);
	if ($parent_path === $path || (isset($GLOBALS['documint_template_root']) && is_same_directory_path($path, $GLOBALS['documint_template_root'])))
		return NULL;

	return recursive_resolve_sidebar_path($parent_path);
}

/**
 * Search for sidebar.md upward through parent directories.
 */
function resolve_sidebar_path($path)
{
	$sidebar_file_name = recursive_resolve_sidebar_path($path);
	if ($sidebar_file_name != NULL)
		return $sidebar_file_name;

	$sidebar_file_name = __DIR__ . DIRECTORY_SEPARATOR . 'sidebar.md';
	if (file_exists($sidebar_file_name ) == true)
		return $sidebar_file_name ;

	return NULL;
}

