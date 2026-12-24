<?php

/*
Generate a site from the browser form. The built-in web server runs a copy of
_documint in a subdirectory, because URLs and the login depend on the request.
*/
require_once __DIR__ . '/../_documint/constants.php';

$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'documint_web_' . bin2hex(random_bytes(6));
$siteRoot = $testRoot . '/my site';
$cookie = '';

function copy_directory($from, $to)
{
	mkdir($to, 0777, true);
	foreach (array_diff(scandir($from), ['.', '..', '.git']) as $name)
	{
		is_dir($from . '/' . $name) ? copy_directory($from . '/' . $name, $to . '/' . $name) : copy($from . '/' . $name, $to . '/' . $name);
	}
}

function remove_directory($path)
{
	foreach (array_diff(scandir($path), ['.', '..']) as $name)
	{
		$child = $path . '/' . $name;
		is_dir($child) ? remove_directory($child) : unlink($child);
	}
	rmdir($path);
}

/*
Send a request with the session cookie, and return the status code and body.
@param $fields  Form fields for a POST request, or NULL for a GET request.
*/
function request($url, $fields = NULL)
{
	global $cookie;
	$options = ['ignore_errors' => true, 'timeout' => 30, 'header' => $cookie !== '' ? ['Cookie: ' . $cookie] : []];
	if ($fields !== NULL)
	{
		$options['method'] = 'POST';
		$options['content'] = http_build_query($fields);
		$options['header'][] = 'Content-Type: application/x-www-form-urlencoded';
	}
	$body = @file_get_contents($url, false, stream_context_create(['http' => $options]));
	$status = 0;
	foreach (isset($http_response_header) ? $http_response_header : [] as $header)
	{
		if (preg_match('/^HTTP\/\S+ (\d+)/', $header, $match))
			$status = intval($match[1]);
		else if (preg_match('/^Set-Cookie: ([^;]+)/i', $header, $match))
			$cookie = $match[1];
	}
	return ['status' => $status, 'body' => (string)$body];
}

function check($condition, $description, $details = '')
{
	if (!$condition)
		throw new RuntimeException('FAILED: ' . $description . "\n" . (is_array($details) ? print_r($details, true) : $details));
}

$server = NULL;
try
{
	copy_directory(__DIR__ . '/../_documint', $siteRoot . '/_documint');
	$configPath = $siteRoot . '/_documint/config.php';
	$sampleConfig = (string)file_get_contents($siteRoot . '/_documint/config.sample.php');
	mkdir($siteRoot . '/guide');
	file_put_contents($siteRoot . '/index.md', "# Home\n\n{{page_list}}\n\n[page](/guide/page.md)\n\n{{category Web}}\n");
	file_put_contents($siteRoot . '/guide/page.md', "# Page\n\n{{category Web}}\n");

	$socket = stream_socket_server('tcp://127.0.0.1:0');
	$address = stream_socket_get_name($socket, false);
	fclose($socket);
	$log = ['file', $testRoot . '/server.log', 'a'];
	$server = proc_open([PHP_BINARY, '-S', $address, '-t', $testRoot], [1 => $log, 2 => $log], $pipes);
	$url = 'http://' . $address . '/my%20site/_documint/index.php';
	for ($i = 0; $i < 50 && request('http://' . $address . '/server.log')['status'] === 0; $i += 1)
		usleep(100000);

	// The version is displayed before and after the login.
	$versionLabel = 'Version ' . DOCUMINT_VERSION . '<';
	$result = request($url);
	check($result['status'] === 200 && strpos($result['body'], $versionLabel) !== false, 'version before the login', $result);

	// The default password is not accepted.
	file_put_contents($configPath, $sampleConfig);
	$result = request($url, ['auth_id' => 'admin', 'auth_password' => 'password', 'mode' => 'site']);
	check(strpos($result['body'], 'Web generation is disabled') !== false && !is_file($siteRoot . '/index.html'), 'default password is rejected', $result);

	file_put_contents($configPath, str_replace("'password')", "'secret')", $sampleConfig));
	$result = request($url, ['auth_id' => 'admin', 'auth_password' => 'wrong', 'mode' => 'site']);
	check(strpos($result['body'], 'Invalid Documint ID or password.') !== false && !is_file($siteRoot . '/index.html'), 'wrong password is rejected', $result);

	// Every generated link and sitemap entry opens a page, for each URL of the form.
	$fields = ['auth_id' => 'admin', 'auth_password' => 'secret', 'mode' => 'site'];
	foreach ([$url, 'http://' . $address . '/my%20site/_documint/', $url . '/extra/path?query=/x/y'] as $formUrl)
	{
		$cookie = '';
		$result = request($formUrl, $fields);
		check($result['status'] === 200 && strpos($result['body'], 'ERROR') === false, 'generation from ' . $formUrl, $result);
		$urls = [];
		preg_match_all('/<loc>([^<]*)<\/loc>/', (string)file_get_contents($siteRoot . '/sitemap.xml'), $matches);
		check(count($matches[1]) === 2, 'sitemap has all pages', $matches);
		$urls = $matches[1];
		$files = array_merge(['/index.html'], array_map(function($path) { return '/_page_list/' . basename($path); }, glob($siteRoot . '/_page_list/*.html')));
		check(count($files) === 3, 'lists are generated', $files);
		foreach ($files as $file)
		{
			preg_match_all('/<a href="(\/my[^"]*)"/', (string)file_get_contents($siteRoot . $file), $matches);
			check(count($matches[1]) >= 2, 'links with the site path in ' . $file, (string)file_get_contents($siteRoot . $file));
			foreach ($matches[1] as $path)
				$urls[] = 'http://' . $address . $path;
		}
		foreach (array_unique($urls) as $target)
			check(request($target)['status'] === 200, 'generated from ' . $formUrl . ': link opens ' . $target);
	}

	// A logged-in browser needs a valid token.
	$result = request($url, ['mode' => 'site', 'csrf_token' => 'invalid']);
	check(strpos($result['body'], 'Invalid or expired request token') !== false, 'invalid token is rejected', $result);
	$result = request($url);
	check(preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $result['body'], $match) === 1 && strpos($result['body'], 'You are authenticated') !== false, 'login is remembered', $result);
	$token = $match[1];
	check(strpos($result['body'], $versionLabel) !== false, 'version after the login', $result);
	check(strpos(request($url, ['mode' => 'site', 'csrf_token' => $token])['body'], 'ERROR') === false, 'valid token is accepted');

	// The configuration can disappear after the login, such as during an update.
	rename($configPath, $configPath . '.backup');
	$result = request($url);
	check($result['status'] === 200 && strpos($result['body'], 'name="auth_password"') !== false, 'form without a configuration file', $result);
	$result = request($url, $fields);
	check($result['status'] === 200 && strpos($result['body'], 'configuration file is missing') !== false, 'missing configuration file is reported', $result);
	rename($configPath . '.backup', $configPath);

	$result = request($url, ['action' => 'logout', 'csrf_token' => $token]);
	check(strpos($result['body'], 'name="auth_password"') !== false && strpos(request($url)['body'], 'You are authenticated') === false, 'logout', $result);
	check(!preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', (string)file_get_contents($testRoot . '/server.log')), 'no PHP messages', (string)file_get_contents($testRoot . '/server.log'));

	echo "Web generation regressions passed\n";
}
finally
{
	if (is_resource($server))
	{
		proc_terminate($server);
		proc_close($server);
	}
	if (is_dir($testRoot))
		remove_directory($testRoot);
}
