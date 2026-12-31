<?php

declare(strict_types=1);

/**
 * Panel gate in front of the loopback FileGator service.
 *
 * Every request needs a signed-in panel session and a File Manager scope
 * opened by filegator-open.php. FileGator itself stays on 127.0.0.1.
 *
 * Hiawatha rewrites /filegator/... here with fgpath.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir(dirname(__DIR__, 2));
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filegator.php';

/** @return never */
function kloxo_filegator_proxy_fail(int $code, string $text): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: text/plain; charset=UTF-8');
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	echo $text;
	exit;
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_filegator_proxy_fail(403, 'forbidden');
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_filegator_proxy_fail(403, 'forbidden');
}

$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
$scope = KloxoFilegator::loadScope($sessionId);
if ($scope === null) {
	kloxo_filegator_proxy_fail(403, 'Open File Manager from the panel.');
}

$path = KloxoFilegator::proxyPath(isset($_GET['fgpath']) && is_string($_GET['fgpath']) ? $_GET['fgpath'] : '/');
if ($path === null) {
	kloxo_filegator_proxy_fail(400, 'bad request');
}
if (KloxoFilegator::blockedAuthPath($path)) {
	kloxo_filegator_proxy_fail(403, 'forbidden');
}

$qs = KloxoFilegator::proxyQuery((string) ($_SERVER['QUERY_STRING'] ?? ''));
$target = 'http://127.0.0.1:' . KloxoFilegator::PORT . KloxoFilegator::BASE . $path . ($qs !== '' ? '?' . $qs : '');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, array('GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'), true)) {
	kloxo_filegator_proxy_fail(405, 'method');
}

$headers = array(
	'Host: 127.0.0.1:' . KloxoFilegator::PORT,
	'X-Real-IP: ' . (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
	'X-Forwarded-Proto: ' . ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http'),
);
$cookie = (string) ($_SERVER['HTTP_COOKIE'] ?? '');
$keep = array();
$panelCookies = array(
	'kloxo-clientname' => true,
	'kloxo-classname' => true,
	'kloxo-session-id' => true,
	'phpsessid' => true,
);
if ($cookie !== '') {
	foreach (explode(';', $cookie) as $part) {
		$part = trim($part);
		$name = strtolower((string) strtok($part, '='));
		if ($name === '' || isset($panelCookies[$name]) || str_starts_with($name, 'kloxo-')) {
			continue;
		}
		$keep[] = $part;
	}
}
$issuedSet = array();
$hasSession = false;
foreach ($keep as $part) {
	if (str_starts_with(strtolower($part), 'filegator_session=')) {
		$hasSession = true;
		break;
	}
}
if (!$hasSession) {
	$issued = KloxoFilegator::issueSession((string) $scope['user']);
	if (is_array($issued)) {
		$issuedSet = $issued['set'];
		foreach ($issued['pairs'] as $pair) {
			$keep[] = $pair;
		}
	}
}
if ($keep !== array()) {
	$headers[] = 'Cookie: ' . implode('; ', $keep);
}
foreach (array('CONTENT_TYPE' => 'Content-Type', 'HTTP_X_CSRF_TOKEN' => 'X-CSRF-Token', 'HTTP_ACCEPT' => 'Accept') as $src => $dst) {
	if (!empty($_SERVER[$src]) && is_string($_SERVER[$src]) && !str_contains($_SERVER[$src], "\n")) {
		$headers[] = $dst . ': ' . $_SERVER[$src];
	}
}

$raw = '';
if ($method !== 'GET' && $method !== 'HEAD') {
	$got = file_get_contents('php://input');
	$raw = is_string($got) ? $got : '';
}
$contentType = '';
if (!empty($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
	$contentType = $_SERVER['CONTENT_TYPE'];
} elseif (!empty($_SERVER['HTTP_CONTENT_TYPE']) && is_string($_SERVER['HTTP_CONTENT_TYPE'])) {
	$contentType = $_SERVER['HTTP_CONTENT_TYPE'];
}
$body = KloxoFilegator::proxyRequestBody($method, $raw, $contentType, $_POST, $_FILES);

while (ob_get_level() > 0) {
	@ob_end_clean();
}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
foreach ($issuedSet as $cookie) {
	header('Set-Cookie: ' . $cookie, false);
}

$retried = false;
$htmlPage = false;
$htmlBody = '';
$code = 0;
$ok = false;
while (true) {
	$ch = curl_init($target);
	if ($ch === false) {
		kloxo_filegator_proxy_fail(502, 'File Manager is not ready.');
	}
	$htmlPage = false;
	$htmlBody = '';
	$hold = false;
	$heldBody = '';
	$heldHeaders = array();
	$status = 0;
	curl_setopt_array($ch, array(
		CURLOPT_CUSTOMREQUEST => $method,
		CURLOPT_HTTPHEADER => $headers,
		CURLOPT_RETURNTRANSFER => false,
		CURLOPT_HEADER => false,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_TIMEOUT => 0,
		CURLOPT_CONNECTTIMEOUT => 3,
		CURLOPT_POSTFIELDS => ($method === 'GET' || $method === 'HEAD') ? null : $body,
		CURLOPT_NOBODY => $method === 'HEAD',
		CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$htmlBody, &$htmlPage, &$hold, &$heldBody): int {
			if (connection_aborted()) {
				return 0;
			}
			if ($hold) {
				$heldBody .= $chunk;
				return strlen($chunk);
			}
			if ($htmlPage) {
				$htmlBody .= $chunk;
				return strlen($chunk);
			}
			echo $chunk;
			return strlen($chunk);
		},
		CURLOPT_NOPROGRESS => false,
		CURLOPT_XFERINFOFUNCTION => static function (): int {
			return connection_aborted() ? 1 : 0;
		},
	));
	curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $line) use (&$htmlPage, &$hold, &$heldHeaders, &$status, &$retried): int {
		$len = strlen($line);
		$trim = trim($line);
		if (preg_match('#^HTTP/\S+\s+(\d{3})\b#', $trim, $statusMatch)) {
			$status = (int) $statusMatch[1];
			$hold = ($status === 401 && !$retried);
			if (!$hold) {
				http_response_code($status);
			}
			return $len;
		}
		if ($trim === '' || !str_contains($trim, ':')) {
			return $len;
		}
		[$name, $value] = explode(':', $trim, 2);
		$name = trim($name);
		$value = trim($value);
		$lower = strtolower($name);
		if ($lower === 'content-type' && str_contains(strtolower($value), 'text/html')) {
			$htmlPage = true;
		}
		if (in_array($lower, array('transfer-encoding', 'connection', 'keep-alive', 'content-length', 'strict-transport-security'), true)) {
			return $len;
		}
		if ($lower === 'location') {
			$value = preg_replace('#^https?://127\.0\.0\.1:' . KloxoFilegator::PORT . '#', '', $value) ?? $value;
		}
		if ($lower === 'set-cookie') {
			$value = preg_replace('/;\s*Domain=[^;]*/i', '', $value) ?? $value;
		}
		if ($hold) {
			$heldHeaders[] = array($name, $value, $lower);
			return $len;
		}
		header($name . ': ' . $value, $lower !== 'set-cookie');
		return $len;
	});
	$ok = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
	curl_close($ch);
	if ($code === 401 && !$retried) {
		$retried = true;
		$issued = KloxoFilegator::issueSession((string) $scope['user']);
		if (is_array($issued)) {
			foreach ($issued['set'] as $cookie) {
				header('Set-Cookie: ' . $cookie, false);
			}
			$keep = array_values(array_filter($keep, static function (string $part): bool {
				$lower = strtolower($part);
				return !str_starts_with($lower, 'filegator_session=') && !str_starts_with($lower, 'filegator_csrf=');
			}));
			foreach ($issued['pairs'] as $pair) {
				$keep[] = $pair;
			}
			$headers = array_values(array_filter($headers, static function (string $line): bool {
				return !str_starts_with(strtolower($line), 'cookie:');
			}));
			if ($keep !== array()) {
				$headers[] = 'Cookie: ' . implode('; ', $keep);
			}
			continue;
		}
		http_response_code(401);
		foreach ($heldHeaders as $held) {
			header($held[0] . ': ' . $held[1], $held[2] !== 'set-cookie');
		}
		echo $heldBody;
		$code = 401;
		$ok = true;
	}
	break;
}
if ($ok === false || $code < 100) {
	if (!headers_sent()) {
		http_response_code(502);
		header('Content-Type: text/plain; charset=UTF-8');
	}
	echo 'File Manager is not ready.';
	exit;
}
http_response_code($code);
if ($htmlPage && $method === 'GET') {
	// FileGator's own cache header would otherwise replace the no-store
	// set above, and the browser kept the previous page.
	header('Cache-Control: private, no-store');
	echo KloxoFilegator::panelHtml($htmlBody);
}

if (!in_array($method, array('GET', 'HEAD'), true) && empty($scope['admin'])) {
	try {
		rl_exec_get(null, 'localhost', array('KloxoFilegator', 'adoptOwnership'), array($scope['home']), false);
	} catch (Throwable $e) {
		KloxoFilegator::adoptOwnership($scope['home']);
	}
}
exit;
