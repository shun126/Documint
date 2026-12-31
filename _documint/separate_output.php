<?php

/*
Build a separate, self-contained site without changing its source. Generate
inside a disposable copy so existing link rewriting and template inheritance
continue to use the same directory structure.
*/
function prepare_separate_output_directory($source, $output)
{
	if (trim($output) === '' || is_link(rtrim($output, '/\\')))
		throw new RuntimeException('Output must be a new or empty directory, not a symbolic link.');
	if (!is_dir($output) && !@mkdir($output, 0777, true))
		throw new RuntimeException("Cannot create output directory. '" . $output . "'.");
	$output = realpath($output);
	if ($output === false || is_same_directory_path($source, $output) || list_directory($output) !== [])
		throw new RuntimeException('Output must be a new or empty directory distinct from the source.');
	return $output;
}

function is_separate_site_input_excluded($name)
{
	$name = strtolower($name);
	return $name[0] === '.' || in_array($name, ['_documint', '_page_list', 'rs-vendor', 'config.php', 'config.sample.php'], true);
}

/*
Copy source files, including private include fragments needed during generation.
Do not follow links or copy earlier, unchanged generated files.
*/
function copy_separate_site_inputs($source, $destination, $sourceRoot, $output, $stage, $record)
{
	foreach (list_directory($source) as $name)
	{
		$from = $source . DIRECTORY_SEPARATOR . $name;
		$to = $destination . DIRECTORY_SEPARATOR . $name;
		if (is_separate_site_input_excluded($name) || is_link($from) || is_same_directory_path($from, $output) || is_same_directory_path($from, $stage))
			continue;
		$relative = get_path_below_base($sourceRoot, $from);
		if (isset($record[$relative]) && is_unchanged_generated_file($sourceRoot, $relative, $record[$relative]))
			continue;
		if (is_dir($from))
		{
			if (!mkdir($to))
				throw new RuntimeException("Cannot create staging directory. '" . $to . "'.");
			copy_separate_site_inputs($from, $to, $sourceRoot, $output, $stage, $record);
		}
		else if (is_file($from) && !copy($from, $to))
			throw new RuntimeException("Cannot copy source file. '" . $from . "'.");
	}
}

/*
Publish assets and generated pages. Underscore-prefixed directories are
build inputs, except for the generated page list. Explicitly generated pages
can use custom extensions; other PHP and diagram sources are not published.
*/
function publish_separate_site($stage, $destination, $stageRoot, $record)
{
	foreach (list_directory($stage) as $name)
	{
		$from = $stage . DIRECTORY_SEPARATOR . $name;
		$to = $destination . DIRECTORY_SEPARATOR . $name;
		$relative = get_path_below_base($stageRoot, $from);
		if ($name[0] === '.' || is_link($from))
			continue;
		if (is_dir($from))
		{
			if ($name[0] === '_' && $relative !== DOCUMINT_PAGE_LIST_DIR_NAME)
				continue;
			if (!mkdir($to))
				throw new RuntimeException("Cannot create published directory. '" . $to . "'.");
			publish_separate_site($from, $to, $stageRoot, $record);
		}
		else if (is_file($from))
		{
			$extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
			if (!isset($record[$relative]) && (in_array($extension, ['md', 'markdown', 'pu', 'puml', 'php', 'phtml', 'phar'], true) || strtolower($name) === 'template.html' || (strtolower($name) === 'sidebar.html' && is_file($stage . DIRECTORY_SEPARATOR . 'sidebar.md'))))
				continue;
			if (!copy($from, $to))
				throw new RuntimeException("Cannot publish file. '" . $to . "'.");
		}
	}
}

/* Remove only the disposable staging tree created by this invocation. */
function remove_separate_site_stage($path)
{
	foreach (list_directory($path) as $name)
	{
		$child = $path . DIRECTORY_SEPARATOR . $name;
		if (is_dir($child) && !is_link($child))
			remove_separate_site_stage($child);
		else
			unlink($child);
	}
	rmdir($path);
}

function generate_separate_site($source, $output, $networkBasePath, $rootUrl, $mode)
{
	$output = prepare_separate_output_directory($source, $output);
	$stage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint-build-' . bin2hex(random_bytes(12));
	if (!mkdir($stage, 0700))
		throw new RuntimeException('Cannot create temporary build directory.');
	$oldTemplateRoot = isset($GLOBALS['documint_template_root']) ? $GLOBALS['documint_template_root'] : NULL;
	try
	{
		$stage = realpath($stage);
		$GLOBALS['documint_template_root'] = $stage;
		copy_separate_site_inputs($source, $stage, $source, $output, $stage, load_generated_files_record($source));
		$pages = collect_markdown_pages($stage, $networkBasePath, $mode);
		// Refuse to silently replace a handwritten asset with a generated page.
		validate_unique_page_output_paths($pages, $stage);
		foreach ($pages as $page)
		{
			if (file_exists($page->getOutputFilePath()))
				throw new RuntimeException("Generated page conflicts with a source asset. '" . $page->getOutputFilePath() . "'.");
		}
		generate_site_html($pages, $stage, $networkBasePath, $rootUrl);
		if (!generation_error_occurred() && !(has_cli_flag('strict') && parse_warning_occurred()))
		{
			if (is_link($output) || list_directory($output) !== [])
				throw new RuntimeException('Output directory is no longer empty.');
			publish_separate_site($stage, $output, $stage, load_generated_files_record($stage));
		}
	}
	finally
	{
		$GLOBALS['documint_template_root'] = $oldTemplateRoot;
		remove_separate_site_stage($stage);
	}
}
