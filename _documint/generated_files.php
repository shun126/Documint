<?php

////////////////////////////////////////////////////////////////////////////////
/*
Track generated files so that outdated output can be told apart from
handwritten HTML. A file is treated as generated only while its content still
matches the recorded hash, so a file edited by hand is never excluded or deleted.
*/

/*
Get the path of the generated file record.
The leading dot keeps it out of GitHub Pages artifacts.
*/
function get_generated_files_record_path($fileBasePath)
{
	return $fileBasePath . DIRECTORY_SEPARATOR . DOCUMINT_PAGE_LIST_DIR_NAME . DIRECTORY_SEPARATOR . '.generated-files.json';
}

/*
Convert a path below the base directory to a relative path with slashes.
*/
function get_path_below_base($fileBasePath, $path)
{
	$base = rtrim(normalize_file_path($fileBasePath), '/') . '/';
	$path = normalize_file_path($path);
	return strpos($path, $base) === 0 ? substr($path, strlen($base)) : NULL;
}

/*
Load the record written by the previous run.
Entries that could point outside the base directory are ignored.
@return array Relative output path => ['source' => relative Markdown path or '', 'sha256' => hash].
*/
function load_generated_files_record($fileBasePath)
{
	$recordPath = get_generated_files_record_path($fileBasePath);
	$record = is_file($recordPath) ? json_decode((string)file_get_contents($recordPath), true) : NULL;
	if (!is_array($record) || !isset($record['files']) || !is_array($record['files']))
	{
		return [];
	}

	$files = [];
	foreach ($record['files'] as $path => $entry)
	{
		$path = (string)$path;
		if (!is_array($entry) || !isset($entry['source'], $entry['sha256']) || !is_string($entry['source']) || !is_string($entry['sha256']))
		{
			continue;
		}
		if ($path === '' || $path !== normalize_file_path($path) || preg_match('/^(?:\/|[A-Za-z]:|\.\.(?:\/|$))/', $path))
		{
			continue;
		}
		$files[$path] = ['source' => $entry['source'], 'sha256' => $entry['sha256']];
	}

	return $files;
}

/*
Save the files written by this run, and keep earlier entries that still match.
@param $writtenFiles  Absolute output path => absolute Markdown path or ''.
*/
function save_generated_files_record($fileBasePath, $previousFiles, $writtenFiles)
{
	$files = [];
	foreach ($previousFiles as $path => $entry)
	{
		if (is_unchanged_generated_file($fileBasePath, $path, $entry))
		{
			$files[$path] = $entry;
		}
	}
	foreach ($writtenFiles as $outputPath => $sourcePath)
	{
		$path = get_path_below_base($fileBasePath, $outputPath);
		$source = $sourcePath === '' ? '' : get_path_below_base($fileBasePath, $sourcePath);
		// JSON cannot store names that are not valid UTF-8.
		if ($path === NULL || $source === NULL || !preg_match('//u', $path . $source) || !is_file($outputPath))
		{
			continue;
		}
		$files[$path] = ['source' => $source, 'sha256' => hash_file('sha256', $outputPath)];
	}
	ksort($files, SORT_STRING);

	$json = json_encode(['version' => 1, 'files' => (object)$files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	write_output_file(get_generated_files_record_path($fileBasePath), $json . "\n");
}

/*
Return true while a recorded file exists and still has its generated content.
*/
function is_unchanged_generated_file($fileBasePath, $path, $entry)
{
	$filePath = $fileBasePath . DIRECTORY_SEPARATOR . $path;
	return is_file($filePath) && hash_equals($entry['sha256'], (string)hash_file('sha256', $filePath));
}

/*
Return true when two names refer to one file, as on case-insensitive file systems.
*/
function is_same_file($pathA, $pathB)
{
	$a = @stat($pathA);
	$b = @stat($pathB);
	return $a !== false && $b !== false && $a['ino'] === $b['ino'] && $a['dev'] === $b['dev'];
}

/*
Find generated files that are no longer part of the site.
@return array Relative paths of the outdated files.
*/
function find_outdated_generated_files($previousFiles, $pages, $fileBasePath, $usesSearch = false)
{
	$currentOutputs = [DOCUMINT_PAGE_LIST_DIR_NAME . '/index.html' => true];
	if ($usesSearch)
	{
		$currentOutputs[DOCUMINT_PAGE_LIST_DIR_NAME . '/' . DOCUMINT_SEARCH_INDEX_FILE_NAME] = true;
		$currentOutputs[DOCUMINT_PAGE_LIST_DIR_NAME . '/' . DOCUMINT_SEARCH_SCRIPT_FILE_NAME] = true;
	}
	$currentSources = [];
	foreach ($pages as $page)
	{
		$currentOutputs[(string)get_path_below_base($fileBasePath, $page->getOutputFilePath())] = true;
		$currentSources[(string)get_path_below_base($fileBasePath, $page->getFilePath())] = true;
	}
	foreach (array_keys(build_category_page_map($pages)) as $category)
	{
		$currentOutputs[DOCUMINT_PAGE_LIST_DIR_NAME . '/' . get_category_page_file_name($category)] = true;
	}

	$currentOutputsByLowerCase = [];
	foreach (array_keys($currentOutputs) as $path)
	{
		$currentOutputsByLowerCase[strtolower($path)] = $path;
	}

	$outdatedFiles = [];
	foreach ($previousFiles as $path => $entry)
	{
		if (isset($currentOutputs[$path]) || !is_unchanged_generated_file($fileBasePath, $path, $entry))
		{
			continue;
		}

		// After a case-only rename, the old and new names can be the same file.
		$similarPath = strtolower($path);
		if (isset($currentOutputsByLowerCase[$similarPath]) &&
			is_same_file($fileBasePath . DIRECTORY_SEPARATOR . $path, $fileBasePath . DIRECTORY_SEPARATOR . $currentOutputsByLowerCase[$similarPath]))
		{
			continue;
		}

		// Keep the output of pages that could not be read in this run. A sidebar is not a page.
		$source = $entry['source'];
		if ($source === '' ? generation_error_occurred() : (!isset($currentSources[$source]) && basename($source) !== 'sidebar.md' && is_file($fileBasePath . DIRECTORY_SEPARATOR . $source)))
		{
			continue;
		}

		$outdatedFiles[] = (string)$path;
	}

	return $outdatedFiles;
}

/*
Delete outdated generated files, or warn about them.
Nothing is deleted when generation reported an error.
@return array Relative paths of the outdated files that still exist.
*/
function process_outdated_generated_files($outdatedFiles, $fileBasePath, $clean)
{
	$canDelete = $clean && !generation_error_occurred();
	if (!$clean)
		$message = 'Outdated generated file is excluded from sitemap.xml. Use --clean, or the delete option in the browser, to delete it.';
	else if ($canDelete)
		$message = 'Outdated generated file could not be deleted.';
	else
		$message = 'Outdated generated file was not deleted because generation reported an error.';

	$remainingFiles = [];
	foreach ($outdatedFiles as $path)
	{
		$filePath = $fileBasePath . DIRECTORY_SEPARATOR . $path;
		if ($canDelete && @unlink($filePath))
		{
			echo 'delete ' . htmlspecialchars($path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</br>';
			continue;
		}

		$remainingFiles[] = $path;
		register_parse_warning($filePath, 0, $message);
	}

	return $remainingFiles;
}
