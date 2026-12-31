<?php

/*
Normalize a requested generation mode.
*/
function normalize_generation_mode($mode)
{
	if ($mode === 'readme' || $mode === 'readme-index')
	{
		return 'readme-index';
	}

	return 'site';
}

/*
Get a command-line option value.
*/
function get_cli_option_value($optionName, $defaultValue = NULL)
{
	global $argv;

	if (!isset($argv) || !is_array($argv))
	{
		return $defaultValue;
	}

	$count = count($argv);
	for ($i = 1; $i < $count; $i += 1)
	{
		$argument = $argv[$i];
		$prefix = '--' . $optionName . '=';
		if (strpos($argument, $prefix) === 0)
		{
			return substr($argument, strlen($prefix));
		}
		if ($argument === '--' . $optionName)
		{
			if ($i + 1 >= $count || strpos($argv[$i + 1], '--') === 0)
				throw new RuntimeException('Missing value for --' . $optionName . '.');
			return $argv[$i + 1];
		}
	}

	return $defaultValue;
}

/*
Return true when a command-line flag without a value is present.
*/
function has_cli_flag($optionName)
{
	global $argv;
	return isset($argv) && is_array($argv) && in_array('--' . $optionName, $argv, true);
}

/*
Build filesystem and URL context for web or CLI execution.
*/
function build_execution_context()
{
	$fileBasePath = realpath(__DIR__ . DIRECTORY_SEPARATOR . '..');
	if ($fileBasePath === false)
	{
		throw new RuntimeException('Cannot resolve the Documint base path.');
	}

	if (PHP_SAPI === 'cli')
	{
		$source = get_cli_option_value('source');
		if ($source !== NULL)
		{
			$fileBasePath = $source === '' ? false : realpath($source);
			if ($fileBasePath === false || !is_dir($fileBasePath))
				throw new RuntimeException('Source must be an existing directory.');
		}
		$rootUrl = get_cli_option_value('root-url', 'http://localhost');
		$networkBasePath = get_cli_option_value('base-path', '');
		$networkBasePath = '/' . trim($networkBasePath, '/');
		if ($networkBasePath === '/')
		{
			$networkBasePath = '';
		}

		return [
			'file_base_path' => $fileBasePath,
			'root_url' => rtrim($rootUrl, '/'),
			'network_base_path' => $networkBasePath,
		];
	}

	$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
	$rootUrl = (is_https_request() ? 'https' : 'http') . '://' . $host;

	// The script is "<site>/_documint/index.php", and the pages are in "<site>".
	$scriptName = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/_documint/index.php';
	$sitePath = str_replace('\\', '/', dirname(dirname($scriptName)));
	$networkBasePath = encode_url_path(rtrim($sitePath, '/'));

	return [
		'file_base_path' => $fileBasePath,
		'root_url' => $rootUrl,
		'network_base_path' => $networkBasePath,
	];
}

/*
Run the selected generation mode.
@param $clean  Delete generated files that are no longer part of the site.
*/
function run_generation_mode($mode, $clean = false)
{
	// Load the settings even if authentication did not, and reject an invalid
	// PlantUML server before any page is written.
	load_documint_config(PHP_SAPI !== 'cli');
	get_plantuml_server_url();

	$context = build_execution_context();
	$fileBasePath = $context['file_base_path'];
	$networkBasePath = $context['network_base_path'];
	$rootUrl = $context['root_url'];
	$normalizedMode = normalize_generation_mode($mode);
	if (PHP_SAPI === 'cli')
	{
		$output = get_cli_option_value('output');
		if ($output !== NULL)
		{
			generate_separate_site($fileBasePath, $output, $networkBasePath, $rootUrl, $normalizedMode);
			return;
		}
		if (get_cli_option_value('source') !== NULL)
			$GLOBALS['documint_template_root'] = $fileBasePath;
	}
	$pages = collect_markdown_pages($fileBasePath, $networkBasePath, $normalizedMode);
	generate_site_html($pages, $fileBasePath, $networkBasePath, $rootUrl, $clean);
}
////////////////////////////////////////////////////////////////////////////////
/*
Run Documint for CLI or web requests.
*/
function run_documint_controller()
{
	$formRendered = false;
	try {
		$requestedMode = normalize_generation_mode(PHP_SAPI === 'cli' ? get_cli_option_value('mode', 'site') : (isset($_POST['mode']) ? $_POST['mode'] : 'site'));

		if (PHP_SAPI === 'cli')
		{
			run_generation_mode($requestedMode, has_cli_flag('clean'));
		}
		else if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout')
		{
			if (is_web_generation_authenticated())
			{
				require_web_generation_csrf_token();
			}
			clear_web_generation_authentication();
			render_generation_form($requestedMode);
			$formRendered = true;
		}
		else if ($_SERVER['REQUEST_METHOD'] === 'POST')
		{
			require_web_generation_authentication();
			render_generation_form($requestedMode);
			$formRendered = true;
			run_generation_mode($requestedMode, isset($_POST['clean']) && $_POST['clean'] === '1');
		}
		else
		{
			render_generation_form($requestedMode);
			$formRendered = true;
		}
		if (PHP_SAPI === 'cli' && generation_error_occurred())
		{
			exit(1);
		}
		if (PHP_SAPI === 'cli' && has_cli_flag('strict') && parse_warning_occurred())
		{
			fwrite(STDERR, 'ERROR: Warnings are treated as errors because --strict is set.' . PHP_EOL);
			exit(1);
		}

	} catch(Throwable $e) {
		display_generation_error($e);
		if (PHP_SAPI === 'cli')
		{
			exit(1);
		}
		if (!$formRendered)
		{
			render_generation_form(isset($requestedMode) ? $requestedMode : 'site');
		}
	}
}
