<?php

////////////////////////////////////////////////////////////////////////////////
/**
 * Open directories and collect Markdown page information.
 */
function gather_markdown_info_in_directory(&$pages, $networkBasePath, $fileBasePath, $dir, $mode = 'site')
{
	$current_dir = $fileBasePath . $dir . DIRECTORY_SEPARATOR;

	foreach (list_directory($current_dir) as $file)
	{
		$path = $current_dir . $file;
		if (is_dir($path))
		{
			// Ignore directories whose names begin with . or _, and rs-vendor.
			if (
				$file !== '' &&
				$file !== 'rs-vendor' &&
				$file[0] !== '.' &&
				$file[0] !== '_' )
			{
				gather_markdown_info_in_directory($pages, $networkBasePath, $fileBasePath, $dir . DIRECTORY_SEPARATOR . $file, $mode);
			}
		}
		else
		{
			// Register .md files. A sidebar is a part of other pages, not a page.
			$path_info = pathinfo($path);
			if (array_key_exists('extension', $path_info) && $path_info['extension'] === 'md' && $file !== 'sidebar.md')
			{
				try
				{
					$outputExtension = get_output_extension_from_markdown($path);
					$outputFileName = $path_info['filename'] . '.' . $outputExtension;
					if ($mode === 'readme-index' && $file === 'README.md')
					{
						$outputFileName = 'index.' . $outputExtension;
					}
					$outputFilePath = $path_info['dirname'] . DIRECTORY_SEPARATOR . $outputFileName;
					// The base path is already part of a URL, so encode only the file path.
					$network_path = $networkBasePath . encode_url_path($dir . '/' . $outputFileName);
					$title = get_title_from_markdown($path);
					$categories = get_categories_from_markdown($path);
					$sourceRelativePath = str_replace('\\', '/', $dir . '/' . $file);
					$pages[] = new PageInfomation($title, $network_path, $path, $outputFilePath, $categories, $sourceRelativePath);
				}
				catch (Throwable $e)
				{
					display_generation_error($e);
				}
			}
		}
	}
}

/**
 * Build HTML files from gathered Markdown page information.
 * @param $searchEntries  Receives the search index entry of each written page.
 * @return array Written output path => Markdown file path.
 */
function build_html_from_markdown($pages, $fileBasePath, &$searchEntries)
{
	$searchEntries = [];
	$writtenFiles = [];
	$homeOutputPath = resolve_home_output_path($pages, $fileBasePath);
	echo '<table class="table table-hover" width="100%">';

	echo '<thead>';
	echo '<th scope="col">Title</th><th scope="col">Network Path</th><th scope="col">File Path</th>';
	echo '</thead>';
	echo '<tbody>';

	foreach ($pages as $page)
	{
		echo "<tr>";
		echo "<td>" . escape_title_html($page->getTitle()) . "</td>";
		echo "<td><a href=\"" . $page->getNetworkPath() . "\">" . htmlspecialchars(rawurldecode($page->getNetworkPath()), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a></td>";
		echo "<td>" . htmlspecialchars($page->getFilePath(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</td>";
		echo "</tr>";

		try
		{
			$filepath = pathinfo($page->getFilePath());
			$outputHtmlPath = $page->getOutputFilePath();

            // Resolve and validate all input before creating the output file.
			$template_file_name = resolve_template_path($filepath['dirname']);
			validate_input_file($template_file_name, 'Template file');

			$sidebar_markdown_file_name = resolve_sidebar_path($filepath['dirname']);

			$html = parse_md($page->getFilePath(), $pages, $outputHtmlPath);
			$searchEntry = build_search_entry($page, $html, $fileBasePath);

			$sidebar_html = '';
			if ($sidebar_markdown_file_name != NULL)
			{
				$sidebar_html = parse_md($sidebar_markdown_file_name, $pages, $outputHtmlPath, false);
			}
			$html = template($template_file_name, $page->getTitle(), $html, $sidebar_html, render_search_html($outputHtmlPath, $fileBasePath), build_template_paths($outputHtmlPath, $fileBasePath, $homeOutputPath));
			write_output_file($outputHtmlPath, $html);
			register_link_targets($outputHtmlPath, $html);
			$writtenFiles[$outputHtmlPath] = $page->getFilePath();
			$searchEntries[] = $searchEntry;
		}
		catch (Throwable $e)
		{
			display_generation_error($e);
		}
	}

	echo '</tbody>';
	echo "</table>";

	return $writtenFiles;
}

////////////////////////////////////////////////////////////////////////////////
/**
 * Open directories and collect HTML URLs.
 */
function gather_html_file_in_directory(&$urls, $rootUrl, $fileBasePath, $dir)
{
	$current_dir = $fileBasePath . $dir . DIRECTORY_SEPARATOR;

	foreach (list_directory($current_dir) as $file)
	{
		$path = $current_dir . $file;
		if (is_dir($path))
		{
			// Ignore directories whose names begin with . or _, and rs-vendor.
			if (
				$file !== '' &&
				$file !== 'rs-vendor' &&
				$file[0] !== '.' &&
				$file[0] !== '_' )
			{
				gather_html_file_in_directory($urls, $rootUrl, $fileBasePath, $dir . DIRECTORY_SEPARATOR . $file);
			}
		}
		else
		{
			// Earlier versions generated a page from sidebar.md, and the file can still exist.
			$isSidebar = $file === 'sidebar.html' && is_file($current_dir . 'sidebar.md');
			if ($file !== 'template.html' && !$isSidebar)
			{
				// Register .html files.
				$path_info = pathinfo($path);
				if (array_key_exists('extension', $path_info))
				{
					$extension = $path_info['extension'];
					if ($extension === 'html' || $extension === 'htm')
					{
						$urls[] = $rootUrl . encode_url_path($dir . '/' . $path_info['basename']);
					}
				}
			}
		}
	}
}

////////////////////////////////////////////////////////////////////////////////
/*
Generate the page list HTML.
@return array Written output path => ''.
*/
function generate_page_list_html($pages, $fileBasePath, $networkBasePath)
{
	$template_file_name = resolve_template_path($fileBasePath);
	validate_input_file($template_file_name, 'Template file');

	$pageListDirectory = prepare_page_list_directory($fileBasePath);
	$outputPath = $pageListDirectory . DIRECTORY_SEPARATOR . 'index.html';

	$html = "<h1>List of Pages</h1><ul>";
	foreach ($pages as $page)
	{
		$html .= '<li><a href="' . $page->getNetworkPath() . '">' . escape_title_html($page->getTitle()) . '</a></li>';
	}
	$html .= '</ul>';

	$sidebar_markdown_file_name = resolve_sidebar_path($fileBasePath);
	$sidebar_html = '';
	if ($sidebar_markdown_file_name != NULL)
	{
		$sidebar_html = parse_md($sidebar_markdown_file_name, $pages, $outputPath, false);
	}
	$paths = build_template_paths($outputPath, $fileBasePath, resolve_home_output_path($pages, $fileBasePath));
	$html = template($template_file_name, 'List of Pages', $html, $sidebar_html, render_search_html($outputPath, $fileBasePath), $paths);
	write_output_file($outputPath, $html);

	echo 'generate <a href="' . $networkBasePath . '/' . DOCUMINT_PAGE_LIST_DIR_NAME . '/index.html">index.html</a></br>';

	return [$outputPath => ''];
}

/*
Generate category HTML pages.
@return array Written output path => ''.
*/
function generate_category_pages_html($pages, $fileBasePath, $networkBasePath)
{
	$writtenFiles = [];
	$pageListDirectory = prepare_page_list_directory($fileBasePath);
	$categories = build_category_page_map($pages);
	$homeOutputPath = resolve_home_output_path($pages, $fileBasePath);

	foreach ($categories as $category => $category_pages)
	{
		try
		{
		$categoryPageSourceDir = $fileBasePath;
		if (count($category_pages) > 0)
		{
			$categoryPageSourceDir = dirname($category_pages[0]->getFilePath());
		}

		$outputPath = $pageListDirectory . DIRECTORY_SEPARATOR . get_category_page_file_name($category);
		$template_file_name = resolve_template_path($categoryPageSourceDir);
		validate_input_file($template_file_name, 'Template file');
		$sidebar_markdown_file_name = resolve_sidebar_path($categoryPageSourceDir);
		$sidebar_html = '';
		if ($sidebar_markdown_file_name != NULL)
		{
			$sidebar_html = parse_md($sidebar_markdown_file_name, $pages, $outputPath, false);
		}

		$body = "<h1>Category: " . htmlspecialchars($category, ENT_QUOTES, 'UTF-8') . "</h1>";
		$body .= "<ul>";
		foreach ($category_pages as $page)
		{
			$body .= '<li><a href="' . $page->getNetworkPath() . '">' . escape_title_html($page->getTitle()) . '</a></li>';
		}
		$body .= "</ul>";
		$html = template($template_file_name, 'Category: ' . $category, $body, $sidebar_html, render_search_html($outputPath, $fileBasePath), build_template_paths($outputPath, $fileBasePath, $homeOutputPath));
		write_output_file($outputPath, $html);
		$writtenFiles[$outputPath] = '';

		echo 'generate <a href="' . $networkBasePath . '/' . DOCUMINT_PAGE_LIST_DIR_NAME . '/' . get_category_page_file_name($category) . '">' . htmlspecialchars($category, ENT_QUOTES, 'UTF-8') . '</a></br>';
		}
		catch (Throwable $e)
		{
			display_generation_error($e);
		}
	}

	return $writtenFiles;
}

////////////////////////////////////////////////////////////////////////////////
/*
Collect Markdown page metadata for the current site.
*/
function collect_markdown_pages($fileBasePath, $networkBasePath, $mode = 'site')
{
	$pages = [];
	gather_markdown_info_in_directory($pages, $networkBasePath, $fileBasePath, '', $mode);
	return $pages;
}

/*
Validate that Markdown pages do not resolve to the same HTML output.
*/
function validate_unique_page_output_paths($pages, $fileBasePath = NULL)
{
	$outputSources = [];
	$reservedSitemapPath = $fileBasePath === NULL ? NULL : strtolower(normalize_file_path($fileBasePath . DIRECTORY_SEPARATOR . 'sitemap.xml'));
	foreach ($pages as $page)
	{
		$outputPath = normalize_file_path($page->getOutputFilePath());
		$outputKey = strtolower($outputPath);
		if ($outputKey === $reservedSitemapPath)
		{
			throw new RuntimeException("Page output is reserved for the generated sitemap. '" . $page->getFilePath() . "' outputs to '" . $page->getOutputFilePath() . "'.");
		}
		if (basename($outputKey) === 'template.html')
		{
			throw new RuntimeException("Page output is reserved for the HTML template. Rename the Markdown file. '" . $page->getFilePath() . "' outputs to '" . $page->getOutputFilePath() . "'.");
		}
		if ($outputKey === strtolower(normalize_file_path($page->getFilePath())))
		{
			throw new RuntimeException("Page output would overwrite its Markdown source. '" . $page->getFilePath() . "'.");
		}
		if (array_key_exists($outputKey, $outputSources))
		{
			throw new RuntimeException(
				"Multiple Markdown files resolve to the same HTML output. '" .
				$outputSources[$outputKey] . "' and '" . $page->getFilePath() .
				"' both output to '" . $page->getOutputFilePath() . "'."
			);
		}
		$outputSources[$outputKey] = $page->getFilePath();
	}
}

/*
Generate sitemap.xml from generated HTML files.
@param $excludedFiles  Relative paths of outdated generated files.
*/
function generate_sitemap_xml($fileBasePath, $networkBasePath, $rootUrl, $pages = [], $excludedFiles = [])
{
	$urls = [];
	gather_html_file_in_directory($urls, $rootUrl . $networkBasePath, $fileBasePath, '');
	$urls = array_diff($urls, array_map(function($path) use ($rootUrl, $networkBasePath)
	{
		return $rootUrl . $networkBasePath . '/' . encode_url_path($path);
	}, $excludedFiles));
	foreach ($pages as $page)
	{
		if (is_file($page->getOutputFilePath()))
		{
			$urls[] = $rootUrl . $page->getNetworkPath();
		}
	}
	$urls = array_values(array_unique($urls));
	usort($urls, function($a, $b)
	{
		return strlen($a) - strlen($b);
	});

	$sitemap  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
	$sitemap .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
	foreach ($urls as $url)
	{
		$sitemap .= '<url>';
		$sitemap .= '<loc>' . htmlspecialchars($url, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8') . '</loc>';
		$sitemap .= '</url>';
		$sitemap .= "\n";
	}
	$sitemap .= '</urlset>';
	unset($urls);

	write_output_file($fileBasePath . '/sitemap.xml', $sitemap);
	echo 'generate <a href="' . $networkBasePath . '/sitemap.xml">sitemap.xml</a></br>';
}

/*
Return true when a page or a generated list has a search box.
*/
function site_uses_search($pages, $fileBasePath)
{
	$directories = [$fileBasePath => true];
	foreach ($pages as $page)
	{
		$directories[dirname($page->getFilePath())] = true;
	}
	foreach (array_keys($directories) as $directory)
	{
		$templatePath = resolve_template_path((string)$directory);
		if ($templatePath !== NULL && template_uses_search($templatePath))
		{
			return true;
		}
	}

	return false;
}

/*
Generate all standard Documint site outputs.
@param $clean  Delete generated files that are no longer part of the site.
*/
function generate_site_html($pages, $fileBasePath, $networkBasePath, $rootUrl, $clean = false)
{
	validate_unique_page_output_paths($pages, $fileBasePath);
	$previousFiles = load_generated_files_record($fileBasePath);
	$writtenFiles = build_html_from_markdown($pages, $fileBasePath, $searchEntries);
	$writtenFiles += generate_page_list_html($pages, $fileBasePath, $networkBasePath);
	$writtenFiles += generate_category_pages_html($pages, $fileBasePath, $networkBasePath);
	check_heading_links();

	$usesSearch = site_uses_search($pages, $fileBasePath);
	if ($usesSearch)
	{
		$writtenFiles += generate_search_files($searchEntries, $fileBasePath, $networkBasePath);
	}

	$outdatedFiles = find_outdated_generated_files($previousFiles, $pages, $fileBasePath, $usesSearch);
	$outdatedFiles = process_outdated_generated_files($outdatedFiles, $fileBasePath, $clean);
	display_parse_warnings();
	generate_sitemap_xml($fileBasePath, $networkBasePath, $rootUrl, $pages, $outdatedFiles);
	save_generated_files_record($fileBasePath, $previousFiles, $writtenFiles);
}
