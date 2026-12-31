<?php

declare(strict_types=1);

/**
 * FileGator panel plug: loopback service, SSO ticket, and account home.
 *
 * FileGator 8.2.0 (MIT) listens on 127.0.0.1:18081 under /filegator.
 * The panel mints a short HMAC ticket. Each File Manager root becomes one
 * FileGator user confined to that folder. The default FileGator password
 * is never left in place, and the SSO secret is generated at install.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoFilegator
{
	public const VERSION = '8.2.0';
	public const PORT = 18081;
	public const BASE = '/filegator';
	public const APP = 'panel';
	public const TICKET_TTL = 60;

	/** @var null|string Test override for the state directory. */
	public static $homeOverride = null;

	/** @var null|bool Test override for reachability. */
	public static $reachableOverride = null;

	/** @var bool Test override so a local temp file can stand in for an upload. */
	public static $allowLocalUploadFiles = false;

	public static function programRoot(): string
	{
		$env = getenv('KLOXO_ROOT');
		if (is_string($env) && $env !== '' && $env[0] === '/' && !str_contains($env, '..')) {
			return rtrim($env, '/');
		}
		if (is_dir('/opt/kloxo/httpdocs')) {
			return '/opt/kloxo';
		}

		return dirname(__DIR__, 3);
	}

	public static function stateDir(): string
	{
		if (is_string(self::$homeOverride) && self::$homeOverride !== '') {
			return rtrim(self::$homeOverride, '/');
		}
		$env = getenv('KLOXO_FILEGATOR_HOME');
		if (is_string($env) && $env !== '' && $env[0] === '/' && !str_contains($env, '..') && !str_contains($env, "\0")) {
			return rtrim($env, '/');
		}
		$var = getenv('KLOXO_VAR_LIB');
		if (is_string($var) && $var !== '' && $var[0] === '/' && is_file(rtrim($var, '/') . '/filegator/private/config.json')) {
			return rtrim($var, '/') . '/filegator';
		}
		if (is_file('/var/lib/kloxo/filegator/private/config.json')) {
			return '/var/lib/kloxo/filegator';
		}
		$local = self::programRoot() . '/var/filegator';
		if (is_file($local . '/private/config.json')) {
			return $local;
		}

		return is_dir('/var/lib/kloxo') ? '/var/lib/kloxo/filegator' : $local;
	}

	public static function binary(): string
	{
		$env = getenv('KLOXO_FILEGATOR_BIN');
		if (is_string($env) && $env !== '' && $env[0] === '/' && is_executable($env)) {
			return $env;
		}
		foreach (array(
			'/usr/local/lib/kloxo/filegator',
			self::programRoot() . '/libexec/filegator',
			'/tmp/filegator-demo/filegator',
		) as $bin) {
			if (is_executable($bin)) {
				return $bin;
			}
		}

		return '';
	}

	public static function configPath(): string
	{
		return self::stateDir() . '/private/config.json';
	}

	public static function usersPath(): string
	{
		return self::stateDir() . '/private/users.json';
	}

	public static function secretPath(): string
	{
		return self::stateDir() . '/sso.secret';
	}

	public static function secret(): string
	{
		$path = self::secretPath();
		if (!is_readable($path)) {
			return '';
		}
		$secret = trim((string) file_get_contents($path));
		if (strlen($secret) < 32 || !preg_match('/^[A-Fa-f0-9]+$/', $secret)) {
			return '';
		}

		return $secret;
	}

	public static function reachable(): bool
	{
		if (self::$reachableOverride !== null) {
			return self::$reachableOverride;
		}
		if (self::secret() === '' || !is_readable(self::configPath())) {
			return false;
		}
		$fp = @fsockopen('127.0.0.1', self::PORT, $errno, $errstr, 0.2);
		if (!is_resource($fp)) {
			return false;
		}
		fclose($fp);

		return true;
	}

	public static function usernameFor(string $login, string $home): string
	{
		return 'p' . substr(hash('sha256', $login . "\n" . $home), 0, 16);
	}

	/**
	 * Absolute File Manager root, with no parent segments.
	 */
	public static function cleanHome(string $home): ?string
	{
		$home = trim($home);
		if ($home === '' || $home[0] !== '/' || strlen($home) > 1024) {
			return null;
		}
		if (str_contains($home, "\0") || str_contains($home, '\\')) {
			return null;
		}
		$home = preg_replace('#/+#', '/', $home) ?? '';
		if ($home !== '/') {
			$home = rtrim($home, '/');
		}
		if ($home === '' || $home[0] !== '/') {
			return null;
		}
		foreach (explode('/', $home) as $seg) {
			if ($seg === '.' || $seg === '..') {
				return null;
			}
		}

		return $home;
	}

	/**
	 * The installed FileGator is 8.2.0 with the root-path check fixed, so
	 * storage may be `/`. A File Manager root is then the same path
	 * FileGator uses as the account home.
	 */
	public static function storageRoot(): string
	{
		$cfg = self::configPath();
		if (is_readable($cfg)) {
			$row = json_decode((string) file_get_contents($cfg), true);
			$root = is_array($row) && isset($row['storage']['root']) ? (string) $row['storage']['root'] : '';
			$clean = self::cleanHome($root);
			if ($clean !== null) {
				return $clean;
			}
		}

		return '/';
	}

	/**
	 * FileGator homedir is relative to the storage root. Null when the
	 * File Manager root is outside that storage.
	 */
	public static function relativeHome(string $home): ?string
	{
		$home = self::cleanHome($home);
		$storage = self::cleanHome(self::storageRoot());
		if ($home === null || $storage === null) {
			return null;
		}
		$homeReal = realpath($home);
		$storageReal = realpath($storage);
		if (!is_string($homeReal) || !is_string($storageReal) || !is_dir($homeReal)) {
			return null;
		}
		if ($storageReal === '/') {
			return $homeReal === '/' ? '/' : $homeReal;
		}
		if ($homeReal === $storageReal) {
			return '/';
		}
		$prefix = rtrim($storageReal, '/') . '/';
		if (!str_starts_with($homeReal, $prefix)) {
			return null;
		}
		$rel = substr($homeReal, strlen(rtrim($storageReal, '/')));
		$rel = self::cleanHome($rel === '' ? '/' : $rel);

		return $rel;
	}

	public static function mayUseHome(string $home, bool $admin): bool
	{
		$home = self::cleanHome($home);
		if ($home === null) {
			return false;
		}
		$state = realpath(self::stateDir());
		$real = realpath($home);
		if (!is_string($real) || !is_dir($real)) {
			return false;
		}
		if (is_string($state) && ($real === $state || str_starts_with($real, $state . '/'))) {
			return false;
		}
		if (!$admin && ($real === '/' || $home === '/')) {
			return false;
		}

		return self::relativeHome($home) !== null;
	}

	public static function permissions(bool $readonly): string
	{
		if ($readonly) {
			return 'read|download|batchdownload';
		}

		return 'read|write|upload|download|batchdownload|zip|chmod';
	}

	/**
	 * Signed FileGator ticket. Fields are joined with | and are not URL-encoded
	 * before the HMAC, matching FileGator 8.
	 */
	public static function ssoUrl(string $username, string $secret, int $now, string $nonce, int $ttl = self::TICKET_TTL): string
	{
		$exp = $now + $ttl;
		$payload = $username . '|' . self::APP . '|' . $exp . '|' . $nonce;
		$sig = hash_hmac('sha256', $payload, $secret);
		$query = http_build_query(array(
			'user' => $username,
			'app' => self::APP,
			'exp' => $exp,
			'nonce' => $nonce,
			'sig' => $sig,
		));

		return self::BASE . '/auth/sso?' . $query;
	}

	/** Panel asset URL with the file time, so a cached stylesheet is not kept. */
	public static function panelAsset(string $url): string
	{
		if ($url === '' || $url[0] !== '/' || str_contains($url, '..') || str_contains($url, "\0")) {
			return $url;
		}
		$file = self::programRoot() . '/httpdocs' . $url;
		if (!is_file($file)) {
			return $url;
		}

		return $url . '?v=' . (string) filemtime($file);
	}

	/**
	 * FileGator password, MFA and logout paths. The panel session is the
	 * only sign-in; these FileGator endpoints stay closed.
	 */
	public static function blockedAuthPath(string $path): bool
	{
		$path = strtolower($path);
		foreach (array('/api/auth/login', '/api/auth/logout', '/api/auth/mfa', '/api/auth/password') as $blocked) {
			if ($path === $blocked || str_starts_with($path, $blocked . '/')) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Replace the FileGator login card with a hidden stub.
	 * FileGator 8.2.0 still looks up those ids, and its scripts stay unchanged.
	 * The panel session is the only sign-in, so the card has no fields.
	 */
	public static function stripLogin(string $html): string
	{
		$start = stripos($html, '<div id="login-view"');
		if ($start === false) {
			return $html;
		}
		$end = stripos($html, '<div id="share-view"', $start);
		if ($end === false) {
			$end = stripos($html, '<div id="browser-view"', $start);
		}
		if ($end === false) {
			return $html;
		}
		$stub = '<div id="login-view" class="login-view hidden" hidden>'
			. '<form id="login-form" hidden>'
			. '<img id="login-logo-light" class="hidden" alt="" />'
			. '<img id="login-logo-dark" class="hidden" alt="" />'
			. '<div id="login-name" class="hidden"></div>'
			. '<label id="login-username-field" class="hidden"><span id="label-username"></span>'
			. '<input id="login-username" type="hidden" /></label>'
			. '<label id="login-password-field" class="hidden"><span id="label-password"></span>'
			. '<input id="login-password" type="hidden" /></label>'
			. '<label id="login-code-field" class="hidden"><span id="label-code"></span>'
			. '<input id="login-code" type="hidden" /></label>'
			. '<p id="login-error" class="hidden"></p>'
			. '<button id="login-submit" type="button" hidden></button>'
			. '<button id="login-language" type="button" hidden><span id="login-language-label"></span></button>'
			. '</form></div>';

		return substr($html, 0, $start) . $stub . substr($html, $end);
	}

	/**
	 * Open a FileGator session for a panel File Manager user.
	 * The ticket is spent on loopback; the browser never sees a FileGator login.
	 *
	 * @return array{pairs:list<string>,set:list<string>}|null
	 */
	public static function issueSession(string $username): ?array
	{
		if ($username === '' || !preg_match('/^[A-Za-z0-9._-]{1,64}$/', $username)) {
			return null;
		}
		$secret = self::secret();
		if ($secret === '') {
			return null;
		}
		$nonce = bin2hex(random_bytes(16));
		$url = 'http://127.0.0.1:' . self::PORT . self::ssoUrl($username, $secret, time(), $nonce);
		$ch = curl_init($url);
		if ($ch === false) {
			return null;
		}
		$set = array();
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER => false,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_TIMEOUT => 5,
			CURLOPT_CONNECTTIMEOUT => 2,
			CURLOPT_HTTPHEADER => array('Host: 127.0.0.1:' . self::PORT),
			CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$set): int {
				$trim = trim($line);
				if (stripos($trim, 'Set-Cookie:') === 0) {
					$value = trim(substr($trim, strlen('Set-Cookie:')));
					$value = preg_replace('/;\s*Domain=[^;]*/i', '', $value) ?? $value;
					if ($value !== '') {
						$set[] = $value;
					}
				}

				return strlen($line);
			},
		));
		curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);
		if ($code < 300 || $code >= 400 || $set === array()) {
			return null;
		}
		$pairs = array();
		foreach ($set as $cookie) {
			$pair = trim((string) strtok($cookie, ';'));
			if ($pair !== '' && str_contains($pair, '=')) {
				$pairs[] = $pair;
			}
		}
		if ($pairs === array()) {
			return null;
		}

		return array('pairs' => $pairs, 'set' => $set);
	}

	/**
	 * The File Manager frame runs FileGator 8.2.0's own page.
	 * The embed stylesheet fills the frame, hides the account menu and
	 * the path breadcrumb, and paints the tree and the listing.
	 * The FileGator login card is removed.
	 */
	public static function panelHtml(string $html): string
	{
		$html = self::stripLogin($html);
		$tags = '<link rel="stylesheet" href="' . htmlspecialchars(self::panelAsset('/theme/css/filegator-embed.css'), ENT_QUOTES, 'UTF-8') . '">';
		if (str_contains($html, 'filegator-embed.css')) {
			return $html;
		}
		$at = stripos($html, '</head>');
		if ($at === false) {
			return $html;
		}

		return substr($html, 0, $at) . $tags . substr($html, $at);
	}

	/**
	 * FileGator 8.2.0 already reloads the folder tree after a change.
	 * The panel serves that script unchanged.
	 */
	public static function panelAppJs(string $js): string
	{
		return $js;
	}

	/**
	 * FileGator 8.2.0 already reloads the folder tree after a change.
	 * The panel serves that script unchanged.
	 */
	public static function panelBrowserJs(string $js): string
	{
		return $js;
	}

	public static function proxyPath(?string $path): ?string
	{
		if (!is_string($path) || $path === '') {
			return '/';
		}
		if ($path[0] !== '/' || strlen($path) > 2048 || str_contains($path, "\0") || str_contains($path, '\\')) {
			return null;
		}
		if (str_contains($path, '..')) {
			return null;
		}

		return $path;
	}

	/**
	 * Query string to forward to FileGator.
	 *
	 * PHP keeps only the last value when the same key is repeated, so
	 * $_GET cannot carry a batch download of several path= entries.
	 * The original query is kept, including repeated keys, and fgpath
	 * from the panel rewrite is dropped.
	 */
	public static function proxyQuery(string $queryString): string
	{
		$keep = array();
		foreach (explode('&', $queryString) as $pair) {
			if ($pair === '') {
				continue;
			}
			$eq = strpos($pair, '=');
			$rawKey = $eq === false ? $pair : substr($pair, 0, $eq);
			$key = rawurldecode(str_replace('+', ' ', $rawKey));
			if ($key === 'fgpath') {
				continue;
			}
			$keep[] = $pair;
		}

		return implode('&', $keep);
	}

	/**
	 * Body to forward to FileGator.
	 *
	 * PHP empties php://input for multipart/form-data and fills $_POST and
	 * $_FILES instead. An empty raw body is rebuilt so a file upload still
	 * reaches FileGator.
	 *
	 * @param array<string, mixed> $post
	 * @param array<string, mixed> $files
	 */
	public static function proxyRequestBody(string $method, ?string $raw, string $contentType, array $post, array $files): string
	{
		$method = strtoupper($method);
		if ($method === 'GET' || $method === 'HEAD') {
			return '';
		}
		if (is_string($raw) && $raw !== '') {
			return $raw;
		}
		if (stripos($contentType, 'multipart/form-data') === false) {
			return is_string($raw) ? $raw : '';
		}

		return self::rebuildMultipart($contentType, $post, $files);
	}

	/**
	 * Rebuild a multipart body with the boundary from Content-Type.
	 *
	 * @param array<string, mixed> $post
	 * @param array<string, mixed> $files
	 */
	public static function rebuildMultipart(string $contentType, array $post, array $files): string
	{
		$boundary = self::multipartBoundary($contentType);
		if ($boundary === null) {
			return '';
		}
		$body = '';
		foreach ($post as $name => $value) {
			if (!is_string($name) || !is_string($value) || !self::multipartNameOk($name)) {
				continue;
			}
			$body .= '--' . $boundary . "\r\n";
			$body .= 'Content-Disposition: form-data; name="' . $name . "\"\r\n\r\n";
			$body .= $value . "\r\n";
		}
		foreach ($files as $name => $file) {
			if (!is_string($name) || !is_array($file) || !self::multipartNameOk($name)) {
				continue;
			}
			foreach (self::multipartFileParts($file) as $part) {
				$body .= '--' . $boundary . "\r\n";
				$body .= 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $part['filename'] . "\"\r\n";
				$body .= 'Content-Type: ' . $part['type'] . "\r\n\r\n";
				$body .= $part['data'] . "\r\n";
			}
		}
		if ($body === '') {
			return '';
		}

		return $body . '--' . $boundary . "--\r\n";
	}

	private static function multipartBoundary(string $contentType): ?string
	{
		if (!preg_match('/boundary=(?:"([^"]+)"|([^;\\s]+))/i', $contentType, $m)) {
			return null;
		}
		$boundary = trim(($m[1] ?? '') !== '' ? (string) $m[1] : (string) ($m[2] ?? ''));
		if ($boundary === '' || strlen($boundary) > 200 || str_contains($boundary, "\r") || str_contains($boundary, "\n") || str_contains($boundary, '"')) {
			return null;
		}

		return $boundary;
	}

	private static function multipartNameOk(string $name): bool
	{
		return $name !== '' && strlen($name) <= 80 && (bool) preg_match('/^[A-Za-z0-9._-]+$/', $name);
	}

	/**
	 * @param array<string, mixed> $file
	 * @return list<array{filename:string,type:string,data:string}>
	 */
	private static function multipartFileParts(array $file): array
	{
		if (isset($file['tmp_name']) && is_array($file['tmp_name'])) {
			$parts = array();
			foreach ($file['tmp_name'] as $i => $tmp) {
				$one = array(
					'name' => is_array($file['name'] ?? null) ? ($file['name'][$i] ?? '') : '',
					'type' => is_array($file['type'] ?? null) ? ($file['type'][$i] ?? '') : '',
					'tmp_name' => $tmp,
					'error' => is_array($file['error'] ?? null) ? ($file['error'][$i] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE,
				);
				$parts = array_merge($parts, self::multipartFileParts($one));
			}

			return $parts;
		}
		$error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$tmp = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
		if ($error !== UPLOAD_ERR_OK || $tmp === '' || !is_file($tmp)) {
			return array();
		}
		$uploaded = is_uploaded_file($tmp);
		$tmpReal = realpath($tmp);
		$sysReal = realpath(sys_get_temp_dir());
		$localOk = self::$allowLocalUploadFiles && is_string($tmpReal) && is_string($sysReal) && str_starts_with($tmpReal, rtrim($sysReal, '/') . '/');
		if (!$uploaded && !$localOk) {
			return array();
		}
		$data = file_get_contents($tmp);
		if (!is_string($data)) {
			return array();
		}
		$filename = isset($file['name']) && is_string($file['name']) ? basename(str_replace('\\', '/', $file['name'])) : 'file';
		$filename = str_replace(array('"', "\r", "\n", "\0"), '', $filename);
		if ($filename === '' || $filename === '.' || $filename === '..') {
			$filename = 'file';
		}
		$type = isset($file['type']) && is_string($file['type']) ? $file['type'] : '';
		if ($type === '' || strlen($type) > 200 || str_contains($type, "\r") || str_contains($type, "\n") || !str_contains($type, '/')) {
			$type = 'application/octet-stream';
		}

		return array(array('filename' => $filename, 'type' => $type, 'data' => $data));
	}

	/**
	 * Create or update the FileGator user for this File Manager root.
	 * Must run where users.json is writable (kloxo-backend, or a local test).
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function ensureUser(string $username, string $display, string $home, string $permissions): array
	{
		if (!preg_match('/^p[a-f0-9]{16}$/', $username)) {
			return array('ok' => false, 'error' => 'bad user');
		}
		$home = self::cleanHome($home);
		$relative = $home !== null ? self::relativeHome($home) : null;
		if ($home === null || $relative === null || !is_dir($home)) {
			return array('ok' => false, 'error' => 'home missing');
		}
		if (!preg_match('/^(read|write|upload|download|batchdownload|zip|chmod)(\|(read|write|upload|download|batchdownload|zip|chmod))*$/', $permissions)) {
			return array('ok' => false, 'error' => 'bad permissions');
		}
		$display = trim($display);
		if ($display === '' || strlen($display) > 80 || str_contains($display, "\0")) {
			$display = $username;
		}

		$path = self::usersPath();
		$dir = dirname($path);
		if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
			return array('ok' => false, 'error' => 'users dir');
		}
		$fh = @fopen($path, 'c+');
		if ($fh === false) {
			return array('ok' => false, 'error' => 'users file');
		}
		try {
			if (!flock($fh, LOCK_EX)) {
				return array('ok' => false, 'error' => 'users lock');
			}
			$raw = stream_get_contents($fh);
			$users = is_string($raw) && $raw !== '' ? json_decode($raw, true) : array();
			if (!is_array($users)) {
				$users = array();
			}
			$id = null;
			$max = 0;
			foreach ($users as $key => $row) {
				$n = (int) $key;
				if ($n > $max) {
					$max = $n;
				}
				if (is_array($row) && isset($row['username']) && (string) $row['username'] === $username) {
					$id = (string) $key;
				}
			}
			if ($id === null) {
				$id = (string) ($max + 1);
				$hash = password_hash(bin2hex(random_bytes(18)), PASSWORD_BCRYPT);
				if (!is_string($hash) || $hash === '') {
					return array('ok' => false, 'error' => 'password');
				}
				$users[$id] = array(
					'username' => $username,
					'name' => $display,
					'role' => 'user',
					'homedir' => $relative,
					'permissions' => $permissions,
					'password' => $hash,
				);
			} else {
				$users[$id]['name'] = $display;
				$users[$id]['role'] = 'user';
				$users[$id]['homedir'] = $relative;
				$users[$id]['permissions'] = $permissions;
			}
			$json = json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
			if (!is_string($json)) {
				return array('ok' => false, 'error' => 'users json');
			}
			rewind($fh);
			ftruncate($fh, 0);
			fwrite($fh, $json . "\n");
			fflush($fh);
			@chmod($path, 0600);

			return array('ok' => true, 'error' => '');
		} finally {
			flock($fh, LOCK_UN);
			fclose($fh);
		}
	}

	/**
	 * A relative path inside a dropped folder, with no parent segment.
	 */
	public static function cleanRelativePath(string $path): ?string
	{
		$path = str_replace('\\', '/', trim($path));
		$path = trim($path, '/');
		if ($path === '' || strlen($path) > 1024) {
			return null;
		}
		if (str_contains($path, "\0")) {
			return null;
		}
		$parts = array();
		foreach (explode('/', $path) as $seg) {
			if ($seg === '' || $seg === '.' || $seg === '..') {
				return null;
			}
			$parts[] = $seg;
		}

		return $parts === array() ? null : implode('/', $parts);
	}

	/**
	 * Store one uploaded file, or create one folder, under a File Manager path.
	 *
	 * $relative is the path inside the dropped folder, for example site/css/app.css.
	 *
	 * @return array{ok:bool,error?:string,path?:string}
	 */
	public static function folderUpload(string $home, string $dir, string $relative, string $tmp, bool $directory = false): array
	{
		$home = self::cleanHome($home);
		$dir = self::cleanEntryPath($dir);
		$relative = self::cleanRelativePath($relative);
		if ($home === null || $dir === null || $relative === null) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$homeReal = realpath($home);
		if (!is_string($homeReal) || !is_dir($homeReal)) {
			return array('ok' => false, 'error' => 'That folder is not available.');
		}
		$base = $homeReal === '/' ? $dir : rtrim($homeReal, '/') . ($dir === '/' ? '' : $dir);
		$baseReal = realpath($base);
		if (!is_string($baseReal) || !is_dir($baseReal)) {
			return array('ok' => false, 'error' => 'That folder is not available.');
		}
		$inside = static function (string $candidate) use ($homeReal): bool {
			return $homeReal === '/'
				? str_starts_with($candidate, '/')
				: ($candidate === $homeReal || str_starts_with($candidate, $homeReal . '/'));
		};
		if (!$inside($baseReal)) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$target = rtrim($baseReal, '/') . '/' . $relative;
		$parent = dirname($target);
		if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
			return array('ok' => false, 'error' => 'The folder could not be created.');
		}
		$parentReal = realpath($parent);
		$basePrefix = $baseReal === '/' ? '/' : $baseReal . '/';
		if (!is_string($parentReal) || !$inside($parentReal) || ($parentReal !== $baseReal && !str_starts_with($parentReal, $basePrefix))) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		if ($directory) {
			if (is_file($target) || is_link($target)) {
				return array('ok' => false, 'error' => 'A file already uses that name.');
			}
			if (!is_dir($target) && !@mkdir($target, 0755) && !is_dir($target)) {
				return array('ok' => false, 'error' => 'The folder could not be created.');
			}

			return array('ok' => true, 'path' => ($dir === '/' ? '' : $dir) . '/' . $relative);
		}
		if ($tmp === '' || !is_file($tmp)) {
			return array('ok' => false, 'error' => 'The file is not available.');
		}
		if (is_dir($target)) {
			return array('ok' => false, 'error' => 'A folder already uses that name.');
		}
		if (is_link($target)) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$part = $target . '.uploading.' . getmypid();
		@unlink($part);
		$ok = @copy($tmp, $part);
		if (!$ok) {
			@unlink($part);

			return array('ok' => false, 'error' => 'The file could not be saved.');
		}
		@chmod($part, 0644);
		if (!@rename($part, $target)) {
			@unlink($part);

			return array('ok' => false, 'error' => 'The file could not be saved.');
		}

		return array('ok' => true, 'path' => ($dir === '/' ? '' : $dir) . '/' . $relative);
	}

	/**
	 * A File Manager path: absolute, no parent segment, no NUL or backslash.
	 */
	public static function cleanEntryPath(string $path): ?string
	{
		$path = trim($path);
		if ($path === '' || $path[0] !== '/' || strlen($path) > 1024) {
			return null;
		}
		if (str_contains($path, "\0") || str_contains($path, '\\')) {
			return null;
		}
		$path = preg_replace('#/+#', '/', $path) ?? '';
		if ($path !== '/') {
			$path = rtrim($path, '/');
		}
		if ($path === '' || $path[0] !== '/') {
			return null;
		}
		foreach (explode('/', $path) as $seg) {
			if ($seg === '.' || $seg === '..') {
				return null;
			}
		}

		return $path === '' ? null : $path;
	}

	/**
	 * Owner and group of one item inside a File Manager root.
	 *
	 * @return array{ok:bool,error?:string,name?:string,path?:string,type?:string,owner?:string,group?:string,uid?:int,gid?:int,mode?:string}
	 */
	public static function ownership(string $home, string $path): array
	{
		$home = self::cleanHome($home);
		$path = self::cleanEntryPath($path);
		if ($home === null || $path === null) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$homeReal = realpath($home);
		if (!is_string($homeReal) || !is_dir($homeReal)) {
			return array('ok' => false, 'error' => 'That folder is not available.');
		}
		$full = $homeReal === '/' ? $path : rtrim($homeReal, '/') . $path;
		$link = is_link($full);
		if (!file_exists($full) && !$link) {
			return array('ok' => false, 'error' => 'That item is not available.');
		}
		$insideHome = static function (string $candidate) use ($homeReal): bool {
			return $homeReal === '/'
				? str_starts_with($candidate, '/')
				: ($candidate === $homeReal || str_starts_with($candidate, $homeReal . '/'));
		};
		if ($link) {
			$parentReal = realpath(dirname($full));
			if (!is_string($parentReal) || !$insideHome($parentReal)) {
				return array('ok' => false, 'error' => 'That path is not available.');
			}
		} else {
			$real = realpath($full);
			if (!is_string($real)) {
				$real = $full;
			}
			if (!$insideHome($real)) {
				return array('ok' => false, 'error' => 'That path is not available.');
			}
		}
		clearstatcache(true, $full);
		$stat = @lstat($full);
		if (!is_array($stat) || !isset($stat['uid'], $stat['gid'], $stat['mode'])) {
			return array('ok' => false, 'error' => 'Ownership is not available.');
		}
		$uid = (int) $stat['uid'];
		$gid = (int) $stat['gid'];
		$mode = (int) $stat['mode'];
		$owner = (string) $uid;
		$group = (string) $gid;
		if (function_exists('posix_getpwuid')) {
			$pw = @posix_getpwuid($uid);
			if (is_array($pw) && isset($pw['name']) && is_string($pw['name']) && $pw['name'] !== '') {
				$owner = $pw['name'];
			}
		}
		if (function_exists('posix_getgrgid')) {
			$gr = @posix_getgrgid($gid);
			if (is_array($gr) && isset($gr['name']) && is_string($gr['name']) && $gr['name'] !== '') {
				$group = $gr['name'];
			}
		}
		$name = $path === '/' ? '/' : basename($path);
		$type = $link ? 'link' : (is_dir($full) ? 'dir' : 'file');
		$target = '';
		$targetType = '';
		if ($type === 'link') {
			$raw = @readlink($full);
			if (is_string($raw) && $raw !== '' && strlen($raw) <= 1024 && !str_contains($raw, "\0")) {
				$target = $raw;
			}
			$resolved = realpath($full);
			if (!is_string($resolved)) {
				$targetType = 'missing';
			} elseif (!$insideHome($resolved)) {
				$targetType = 'outside';
			} elseif (is_dir($resolved)) {
				$targetType = 'dir';
			} else {
				$targetType = 'file';
			}
		}

		$info = array(
			'ok' => true,
			'name' => $name,
			'path' => $path,
			'type' => $type,
			'owner' => $owner,
			'group' => $group,
			'uid' => $uid,
			'gid' => $gid,
			'mode' => substr(sprintf('%04o', $mode & 07777), -4),
			'size' => isset($stat['size']) ? (int) $stat['size'] : 0,
		);
		if ($target !== '') {
			$info['target'] = $target;
		}
		if ($targetType !== '') {
			$info['target_type'] = $targetType;
		}

		return $info;
	}

	/**
	 * Owner name of each listed item in one File Manager folder.
	 *
	 * @param list<string> $names
	 * @return array{ok:bool,error?:string,dir?:string,owners?:array<string,string>,modes?:array<string,string>,links?:array<string,string>}
	 */
	public static function ownershipList(string $home, string $dir, array $names): array
	{
		$dir = self::cleanEntryPath($dir === '' ? '/' : $dir);
		if ($dir === null) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		if (count($names) > 80) {
			return array('ok' => false, 'error' => 'Too many items.');
		}
		$homeClean = self::cleanHome($home);
		$homeReal = is_string($homeClean) ? realpath($homeClean) : false;
		$owners = array();
		$modes = array();
		$links = array();
		foreach ($names as $name) {
			if (!is_string($name)) {
				continue;
			}
			$name = trim($name);
			if ($name === '' || $name === '.' || $name === '..' || strlen($name) > 255) {
				continue;
			}
			if (str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, "\0")) {
				continue;
			}
			$path = $dir === '/' ? '/' . $name : $dir . '/' . $name;
			$info = self::ownership($home, $path);
			if (empty($info['ok'])) {
				continue;
			}
			if (isset($info['owner']) && is_string($info['owner']) && $info['owner'] !== '') {
				$owners[$name] = $info['owner'];
			}
			if (isset($info['mode']) && is_string($info['mode']) && preg_match('/^[0-7]{3,4}$/', $info['mode'])) {
				$modes[$name] = $info['mode'];
			}
			if (is_string($homeReal) && ($info['type'] ?? '') === 'link' && ($info['target_type'] ?? '') === 'dir') {
				$full = $homeReal === '/' ? $path : rtrim($homeReal, '/') . $path;
				$resolved = realpath($full);
				$linkDir = is_string($resolved) ? self::managerPath($homeReal, $resolved) : '';
				if ($linkDir !== '') {
					$links[$name] = $linkDir;
				}
			}
		}

		return array('ok' => true, 'dir' => $dir, 'owners' => $owners, 'modes' => $modes, 'links' => $links);
	}

	/** File Manager path for a resolved location inside the open root. */
	private static function managerPath(string $homeReal, string $resolved): string
	{
		$resolved = rtrim($resolved, '/');
		if ($resolved === '') {
			$resolved = '/';
		}
		if ($homeReal === '/') {
			return str_starts_with($resolved, '/') ? $resolved : '';
		}
		$homeReal = rtrim($homeReal, '/');
		if ($resolved === $homeReal) {
			return '/';
		}
		if (str_starts_with($resolved, $homeReal . '/')) {
			return substr($resolved, strlen($homeReal));
		}

		return '';
	}

	/**
	 * Bytes used by one folder inside a File Manager root.
	 *
	 * @return array{ok:bool,error?:string,path?:string,bytes?:int}
	 */
	public static function folderUsage(string $home, string $path): array
	{
		$home = self::cleanHome($home);
		$path = self::cleanEntryPath($path === '' ? '/' : $path);
		if ($home === null || $path === null) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$homeReal = realpath($home);
		if (!is_string($homeReal) || !is_dir($homeReal)) {
			return array('ok' => false, 'error' => 'That folder is not available.');
		}
		if ($homeReal === '/') {
			return array('ok' => false, 'error' => 'Disk usage is not available.');
		}
		$full = $homeReal === '/' ? $path : rtrim($homeReal, '/') . $path;
		$real = realpath($full);
		if (!is_string($real) || !is_dir($real)) {
			return array('ok' => false, 'error' => 'That folder is not available.');
		}
		$inside = $homeReal === '/'
			? str_starts_with($real, '/')
			: ($real === $homeReal || str_starts_with($real, $homeReal . '/'));
		if (!$inside) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$bytes = self::folderBytes($real);
		if ($bytes === null) {
			return array('ok' => false, 'error' => 'Disk usage is not available.');
		}

		return array('ok' => true, 'path' => $path, 'bytes' => $bytes);
	}

	private static function folderBytes(string $dir): ?int
	{
		if ($dir === '/') {
			return null;
		}
		$du = is_executable('/usr/bin/du') ? '/usr/bin/du' : '';
		if ($du !== '' && PHP_OS_FAMILY !== 'Darwin') {
			$argv = array($du, '-sb');
			$argv[] = '--';
			$argv[] = $dir;
			$out = self::captureArgv($argv);
			if ($out !== null && preg_match('/^(\d+)\s/', $out, $m) === 1) {
				return (int) $m[1];
			}
		}
		$total = 0;
		$deadline = microtime(true) + 2.0;
		try {
			$it = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
				\RecursiveIteratorIterator::SELF_FIRST
			);
			foreach ($it as $item) {
				if (microtime(true) > $deadline) {
					return null;
				}
				if (!$item instanceof \SplFileInfo || $item->isLink() || !$item->isFile()) {
					continue;
				}
				$size = $item->getSize();
				if (is_int($size) && $size > 0) {
					$total += $size;
				}
			}
		} catch (\Throwable $e) {
			return null;
		}

		return $total;
	}

	/**
	 * @param list<string> $argv
	 */
	private static function captureArgv(array $argv): ?string
	{
		if ($argv === array()) {
			return null;
		}
		foreach ($argv as $arg) {
			if (!is_string($arg) || str_contains($arg, "\0")) {
				return null;
			}
		}
		$desc = array(
			0 => array('file', '/dev/null', 'r'),
			1 => array('pipe', 'w'),
			2 => array('file', '/dev/null', 'w'),
		);
		$proc = @proc_open($argv, $desc, $pipes);
		if (!is_resource($proc)) {
			return null;
		}
		$out = stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		$code = proc_close($proc);
		if ($code !== 0 || !is_string($out)) {
			return null;
		}

		return $out;
	}

	/**
	 * User and group names the Ownership form offers.
	 *
	 * @return array{users:list<string>,groups:list<string>}
	 */
	public static function ownershipChoices(string $account, bool $admin, string $currentUser = '', string $currentGroup = ''): array
	{
		$users = array();
		$groups = array();
		$add = static function (string $name, array &$into): void {
			if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $name) !== 1) {
				return;
			}
			if (!in_array($name, $into, true)) {
				$into[] = $name;
			}
		};
		$add($account, $users);
		$add($account, $groups);
		$ubuntu = is_readable('/etc/os-release')
			&& str_contains((string) @file_get_contents('/etc/os-release'), 'Ubuntu');
		$web = $ubuntu ? 'www-data' : 'apache';
		$add($web, $users);
		$add($web, $groups);
		if ($web !== 'apache') {
			$add('apache', $users);
			$add('apache', $groups);
		}
		if ($admin) {
			$add('root', $users);
			$add('root', $groups);
		}
		$add($currentUser, $users);
		$add($currentGroup, $groups);

		return array('users' => $users, 'groups' => $groups);
	}

	/**
	 * Change the owner and group of one item inside a File Manager root.
	 * Only an administrator may do this. The File Manager root itself is left alone.
	 *
	 * @return array{ok:bool,error?:string,name?:string,path?:string,type?:string,owner?:string,group?:string,uid?:int,gid?:int,mode?:string}
	 */
	public static function changeOwnership(string $home, string $path, string $user, string $group, bool $recursive, string $account, bool $admin): array
	{
		if (!$admin) {
			return array('ok' => false, 'error' => 'Only an administrator can change ownership.');
		}
		$info = self::ownership($home, $path);
		if (empty($info['ok'])) {
			return $info;
		}
		if (($info['path'] ?? '') === '/') {
			return array('ok' => false, 'error' => 'The File Manager folder itself cannot be changed here.');
		}
		$choices = self::ownershipChoices($account, true, (string) ($info['owner'] ?? ''), (string) ($info['group'] ?? ''));
		if (!in_array($user, $choices['users'], true) || !in_array($group, $choices['groups'], true)) {
			return array('ok' => false, 'error' => 'That user or group is not allowed.');
		}
		$homeReal = realpath((string) self::cleanHome($home));
		$clean = self::cleanEntryPath($path);
		if (!is_string($homeReal) || $clean === null) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$full = $homeReal === '/' ? $clean : rtrim($homeReal, '/') . $clean;
		if (!file_exists($full) && !is_link($full)) {
			return array('ok' => false, 'error' => 'That item is not available.');
		}
		$bin = is_executable('/bin/chown') ? '/bin/chown' : (is_executable('/usr/sbin/chown') ? '/usr/sbin/chown' : '');
		if ($bin === '') {
			return array('ok' => false, 'error' => 'Ownership cannot be changed on this server.');
		}
		$argv = array($bin);
		if ($recursive && (($info['type'] ?? '') === 'dir')) {
			$argv[] = '-R';
		}
		if (($info['type'] ?? '') === 'link' || is_link($full)) {
			$argv[] = '-h';
		}
		$argv[] = $user . ':' . $group;
		// GNU chown accepts --. The absolute path cannot be read as an option.
		if (PHP_OS_FAMILY !== 'Darwin') {
			$argv[] = '--';
		}
		$argv[] = $full;
		$code = self::runArgv($argv);
		if ($code !== 0) {
			return array('ok' => false, 'error' => 'Ownership could not be changed.');
		}

		return self::ownership($home, $path);
	}

	/**
	 * @param list<string> $argv
	 */
	private static function runArgv(array $argv): int
	{
		if ($argv === array()) {
			return 127;
		}
		foreach ($argv as $arg) {
			if (!is_string($arg) || str_contains($arg, "\0")) {
				return 127;
			}
		}
		$desc = array(
			0 => array('file', '/dev/null', 'r'),
			1 => array('file', '/dev/null', 'w'),
			2 => array('file', '/dev/null', 'w'),
		);
		$proc = @proc_open($argv, $desc, $pipes);
		if (!is_resource($proc)) {
			return 127;
		}

		return proc_close($proc);
	}

	/**
	 * FileGator runs as root so it can open every account. Files it creates
	 * under a customer home are given back to that home's owner.
	 */
	public static function adoptOwnership(string $home): array
	{
		$home = self::cleanHome($home);
		if ($home === null || $home === '/' || !is_dir($home)) {
			return array('ok' => true, 'changed' => 0);
		}
		$real = realpath($home);
		$customer = realpath('/home');
		if (!is_string($real) || !is_string($customer) || !str_starts_with($real, rtrim($customer, '/') . '/')) {
			return array('ok' => true, 'changed' => 0);
		}
		$owner = @fileowner($real);
		$group = @filegroup($real);
		if (!is_int($owner) || $owner === 0 || !is_int($group)) {
			return array('ok' => true, 'changed' => 0);
		}
		$changed = 0;
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($it as $item) {
			if (!$item instanceof SplFileInfo) {
				continue;
			}
			$path = $item->getPathname();
			if (is_link($path)) {
				continue;
			}
			$uid = @fileowner($path);
			if ($uid === 0) {
				if (@chown($path, $owner) && @chgrp($path, $group)) {
					$changed++;
				}
			}
		}

		return array('ok' => true, 'changed' => $changed);
	}

	public static function scopeFile(string $sessionId): ?string
	{
		if ($sessionId === '' || !preg_match('/^[A-Za-z0-9]{16,128}$/', $sessionId)) {
			return null;
		}
		$dir = self::stateDir() . '/scopes';
		if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
			return null;
		}
		if (!is_writable($dir)) {
			return null;
		}

		return $dir . '/' . hash('sha256', $sessionId) . '.json';
	}

	/**
	 * @param array{home:string,user:string,owner:string,admin:bool} $scope
	 */
	public static function saveScope(string $sessionId, array $scope): bool
	{
		$file = self::scopeFile($sessionId);
		if ($file === null) {
			return false;
		}
		$scope['exp'] = time() + 3600;
		$json = json_encode($scope, JSON_UNESCAPED_SLASHES);
		if (!is_string($json)) {
			return false;
		}

		return file_put_contents($file, $json, LOCK_EX) !== false;
	}

	/**
	 * @return array{home:string,user:string,owner:string,admin:bool}|null
	 */
	public static function loadScope(string $sessionId): ?array
	{
		$file = self::scopeFile($sessionId);
		if ($file === null || !is_readable($file)) {
			return null;
		}
		$row = json_decode((string) file_get_contents($file), true);
		if (!is_array($row) || !isset($row['home'], $row['user'], $row['exp'])) {
			return null;
		}
		if ((int) $row['exp'] < time()) {
			return null;
		}

		return array(
			'home' => (string) $row['home'],
			'user' => (string) $row['user'],
			'owner' => isset($row['owner']) ? (string) $row['owner'] : '',
			'admin' => !empty($row['admin']),
		);
	}

	public static function openUrl(array $oo): string
	{
		$query = array();
		foreach ($oo as $i => $step) {
			if (!is_array($step)) {
				continue;
			}
			$query['frm_o_o'][$i] = array(
				'class' => isset($step['class']) ? (string) $step['class'] : '',
				'nname' => isset($step['nname']) ? (string) $step['nname'] : '',
			);
		}

		return '/theme/lbin/filegator-open.php?' . http_build_query($query);
	}

	/**
	 * Panel File Manager URL for the current object path, or empty when
	 * FileGator is not answering.
	 */
	public static function boardOpenUrl(array $oo, string $view, string $root = ''): string
	{
		$view = strtolower($view);
		if ($view !== 'list' && $view !== 'show' && $view !== '') {
			return '';
		}
		if ($oo === array() || !self::reachable()) {
			return '';
		}
		if ($root === '' || self::relativeHome($root) === null) {
			return '';
		}

		return self::openUrl($oo);
	}

	public static function trashRoot(string $home): ?string
	{
		$home = self::cleanHome($home);
		$homeReal = is_string($home) ? realpath($home) : false;
		if (!is_string($homeReal) || !is_dir($homeReal)) {
			return null;
		}
		if ($homeReal === '/') {
			return rtrim(self::stateDir(), '/') . '/trash/root';
		}

		return rtrim($homeReal, '/') . '/.trash';
	}

	/**
	 * @return array{ok:bool,error?:string,items?:list<array{id:string,name:string,path:string,type:string,size:int,trashed:int}>}
	 */
	public static function trashList(string $home): array
	{
		$root = self::trashReady($home);
		if ($root === null) {
			return array('ok' => false, 'error' => 'Trash is not available.');
		}
		$index = self::trashIndex($root);
		$items = array();
		foreach ($index as $id => $row) {
			if (!is_string($id) || !is_array($row)) {
				continue;
			}
			$stored = $root . '/items/' . $id;
			if (!file_exists($stored) && !is_link($stored)) {
				continue;
			}
			$items[] = array(
				'id' => $id,
				'name' => isset($row['name']) ? (string) $row['name'] : $id,
				'path' => isset($row['path']) ? (string) $row['path'] : '',
				'type' => is_dir($stored) && !is_link($stored) ? 'dir' : 'file',
				'size' => is_file($stored) ? (int) filesize($stored) : 0,
				'trashed' => isset($row['trashed']) ? (int) $row['trashed'] : 0,
			);
		}

		return array('ok' => true, 'items' => $items);
	}

	/**
	 * @param list<string> $paths
	 * @return array{ok:bool,error?:string,moved?:int}
	 */
	public static function trashMove(string $home, array $paths): array
	{
		$root = self::trashReady($home);
		$homeReal = realpath((string) self::cleanHome($home));
		if ($root === null || !is_string($homeReal)) {
			return array('ok' => false, 'error' => 'Trash is not available.');
		}
		if ($paths === array() || count($paths) > 80) {
			return array('ok' => false, 'error' => 'Choose the items to move to the trash.');
		}
		$index = self::trashIndex($root);
		$moved = 0;
		foreach ($paths as $path) {
			if (!is_string($path)) {
				return array('ok' => false, 'error' => 'That path is not available.');
			}
			$full = self::trashSource($homeReal, $path, $root);
			if ($full === null) {
				return array('ok' => false, 'error' => 'That path is not available.');
			}
			$id = bin2hex(random_bytes(8));
			$dest = $root . '/items/' . $id;
			if (!@rename($full, $dest)) {
				return array('ok' => false, 'error' => 'The item could not be moved to the trash.');
			}
			$index[$id] = array(
				'name' => basename($full),
				'path' => self::cleanEntryPath($path) ?? $path,
				'trashed' => time(),
			);
			$moved++;
		}
		if (!self::trashWriteIndex($root, $index)) {
			return array('ok' => false, 'error' => 'The trash list could not be saved.');
		}

		return array('ok' => true, 'moved' => $moved);
	}

	/**
	 * @param list<string> $paths
	 * @return array{ok:bool,error?:string,removed?:int}
	 */
	public static function trashPurgePaths(string $home, array $paths): array
	{
		$root = self::trashReady($home);
		$homeReal = realpath((string) self::cleanHome($home));
		if ($root === null || !is_string($homeReal)) {
			return array('ok' => false, 'error' => 'Trash is not available.');
		}
		if ($paths === array() || count($paths) > 80) {
			return array('ok' => false, 'error' => 'Choose the items to delete.');
		}
		$removed = 0;
		foreach ($paths as $path) {
			if (!is_string($path)) {
				return array('ok' => false, 'error' => 'That path is not available.');
			}
			$full = self::trashSource($homeReal, $path, $root);
			if ($full === null || !self::trashRemove($full)) {
				return array('ok' => false, 'error' => 'The item could not be deleted.');
			}
			$removed++;
		}

		return array('ok' => true, 'removed' => $removed);
	}

	/**
	 * @param list<string> $ids
	 * @return array{ok:bool,error?:string,removed?:int}
	 */
	public static function trashPurgeIds(string $home, array $ids): array
	{
		$root = self::trashReady($home);
		if ($root === null) {
			return array('ok' => false, 'error' => 'Trash is not available.');
		}
		$index = self::trashIndex($root);
		if ($ids === array()) {
			$ids = array_keys($index);
		}
		if (count($ids) > 200) {
			return array('ok' => false, 'error' => 'Too many items.');
		}
		$removed = 0;
		foreach ($ids as $id) {
			if (!is_string($id) || !preg_match('/^[a-f0-9]{16}$/', $id) || !isset($index[$id])) {
				return array('ok' => false, 'error' => 'That trash item is not available.');
			}
			$stored = $root . '/items/' . $id;
			if ((file_exists($stored) || is_link($stored)) && !self::trashRemove($stored)) {
				return array('ok' => false, 'error' => 'The trash item could not be deleted.');
			}
			unset($index[$id]);
			$removed++;
		}
		if (!self::trashWriteIndex($root, $index)) {
			return array('ok' => false, 'error' => 'The trash list could not be saved.');
		}

		return array('ok' => true, 'removed' => $removed);
	}

	/**
	 * @param list<string> $ids
	 * @return array{ok:bool,error?:string,restored?:int}
	 */
	public static function trashRestore(string $home, array $ids): array
	{
		$root = self::trashReady($home);
		$homeReal = realpath((string) self::cleanHome($home));
		if ($root === null || !is_string($homeReal)) {
			return array('ok' => false, 'error' => 'Trash is not available.');
		}
		if ($ids === array() || count($ids) > 80) {
			return array('ok' => false, 'error' => 'Choose the items to restore.');
		}
		$index = self::trashIndex($root);
		$restored = 0;
		foreach ($ids as $id) {
			if (!is_string($id) || !preg_match('/^[a-f0-9]{16}$/', $id) || !isset($index[$id])) {
				return array('ok' => false, 'error' => 'That trash item is not available.');
			}
			$path = isset($index[$id]['path']) ? self::cleanEntryPath((string) $index[$id]['path']) : null;
			if ($path === null || $path === '/') {
				return array('ok' => false, 'error' => 'That trash item cannot be restored.');
			}
			$dest = $homeReal === '/' ? $path : rtrim($homeReal, '/') . $path;
			if (file_exists($dest) || is_link($dest)) {
				return array('ok' => false, 'error' => 'An item with that name is already in the original folder.');
			}
			$parent = dirname($dest);
			if (!is_dir($parent)) {
				return array('ok' => false, 'error' => 'The original folder is gone.');
			}
			$stored = $root . '/items/' . $id;
			if (!@rename($stored, $dest)) {
				return array('ok' => false, 'error' => 'The item could not be restored.');
			}
			unset($index[$id]);
			$restored++;
		}
		if (!self::trashWriteIndex($root, $index)) {
			return array('ok' => false, 'error' => 'The trash list could not be saved.');
		}

		return array('ok' => true, 'restored' => $restored);
	}

	private static function trashReady(string $home): ?string
	{
		$root = self::trashRoot($home);
		if ($root === null) {
			return null;
		}
		if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
			return null;
		}
		$items = $root . '/items';
		if (!is_dir($items) && !@mkdir($items, 0700, true) && !is_dir($items)) {
			return null;
		}

		return $root;
	}

	/** @return array<string,array<string,mixed>> */
	private static function trashIndex(string $root): array
	{
		$file = $root . '/index.json';
		if (!is_readable($file)) {
			return array();
		}
		$row = json_decode((string) file_get_contents($file), true);

		return is_array($row) ? $row : array();
	}

	/** @param array<string,array<string,mixed>> $index */
	private static function trashWriteIndex(string $root, array $index): bool
	{
		$json = json_encode($index, JSON_UNESCAPED_SLASHES);
		if (!is_string($json)) {
			return false;
		}

		return file_put_contents($root . '/index.json', $json, LOCK_EX) !== false;
	}

	private static function trashSource(string $homeReal, string $path, string $trashRoot): ?string
	{
		$path = self::cleanEntryPath($path);
		if ($path === null || $path === '/') {
			return null;
		}
		$full = $homeReal === '/' ? $path : rtrim($homeReal, '/') . $path;
		if (!file_exists($full) && !is_link($full)) {
			return null;
		}
		$realParent = realpath(dirname($full));
		if (!is_string($realParent)) {
			return null;
		}
		$inside = $homeReal === '/'
			? str_starts_with($realParent, '/')
			: ($realParent === $homeReal || str_starts_with($realParent, $homeReal . '/'));
		if (!$inside) {
			return null;
		}
		$trashReal = realpath($trashRoot);
		if (is_string($trashReal) && ($realParent === $trashReal || str_starts_with($realParent, $trashReal . '/') || $full === $trashReal)) {
			return null;
		}
		if (basename($full) === '.trash') {
			return null;
		}

		return $full;
	}

	private static function trashRemove(string $path): bool
	{
		if (is_link($path) || is_file($path)) {
			return @unlink($path);
		}
		if (!is_dir($path)) {
			return false;
		}
		$names = @scandir($path);
		if (!is_array($names)) {
			return false;
		}
		foreach ($names as $name) {
			if ($name === '.' || $name === '..') {
				continue;
			}
			if (!self::trashRemove($path . '/' . $name)) {
				return false;
			}
		}

		return @rmdir($path);
	}

	public const PLAIN_EDIT_MAX = 2097152;

	/** A file name with no dot, such as README or Makefile. */
	public static function plainTextName(string $name): bool
	{
		$base = basename(str_replace('\\', '/', $name));

		return $base !== '' && $base !== '.' && $base !== '..' && !str_contains($base, '.');
	}

	/**
	 * Resolve one extensionless text file inside a File Manager root.
	 *
	 * @return array{ok:bool,error?:string,real?:string,name?:string,path?:string}
	 */
	private static function plainTextFile(string $home, string $path): array
	{
		$home = self::cleanHome($home);
		$path = self::cleanEntryPath($path);
		if ($home === null || $path === null || $path === '/' || !self::plainTextName($path)) {
			return array('ok' => false, 'error' => 'That file is not available.');
		}
		$homeReal = realpath($home);
		if (!is_string($homeReal) || !is_dir($homeReal)) {
			return array('ok' => false, 'error' => 'That folder is not available.');
		}
		$full = $homeReal === '/' ? $path : rtrim($homeReal, '/') . $path;
		if (is_link($full) || !is_file($full)) {
			return array('ok' => false, 'error' => 'That file is not available.');
		}
		$real = realpath($full);
		$inside = is_string($real) && ($homeReal === '/'
			? str_starts_with($real, '/')
			: ($real === $homeReal || str_starts_with($real, $homeReal . '/')));
		if (!$inside || !is_string($real)) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}

		return array('ok' => true, 'real' => $real, 'name' => basename($path), 'path' => $path);
	}

	private static function plainTextBinary(string $bytes): bool
	{
		$head = substr($bytes, 0, 1024);

		return str_contains($head, "\0");
	}

	/**
	 * @return array{ok:bool,error?:string,name?:string,path?:string,content?:string}
	 */
	public static function readPlainText(string $home, string $path): array
	{
		$file = self::plainTextFile($home, $path);
		if (empty($file['ok']) || !isset($file['real'], $file['name'], $file['path'])) {
			return array('ok' => false, 'error' => isset($file['error']) ? (string) $file['error'] : 'That file is not available.');
		}
		$size = @filesize($file['real']);
		if (!is_int($size) || $size > self::PLAIN_EDIT_MAX) {
			return array('ok' => false, 'error' => 'That file is too large to edit.');
		}
		$bytes = $size === 0 ? '' : @file_get_contents($file['real']);
		if (!is_string($bytes) || strlen($bytes) > self::PLAIN_EDIT_MAX) {
			return array('ok' => false, 'error' => 'That file is not available.');
		}
		if (self::plainTextBinary($bytes)) {
			return array('ok' => false, 'error' => 'This file is not text.');
		}

		return array(
			'ok' => true,
			'name' => $file['name'],
			'path' => $file['path'],
			'content' => $bytes,
		);
	}

	/**
	 * @return array{ok:bool,error?:string,name?:string,path?:string}
	 */
	public static function savePlainText(string $home, string $path, string $content): array
	{
		$file = self::plainTextFile($home, $path);
		if (empty($file['ok']) || !isset($file['real'], $file['name'], $file['path'])) {
			return array('ok' => false, 'error' => isset($file['error']) ? (string) $file['error'] : 'That file is not available.');
		}
		if (strlen($content) > self::PLAIN_EDIT_MAX) {
			return array('ok' => false, 'error' => 'That file is too large to edit.');
		}
		if (self::plainTextBinary($content)) {
			return array('ok' => false, 'error' => 'This file is not text.');
		}
		$current = self::readPlainText($home, $path);
		if (empty($current['ok'])) {
			return array('ok' => false, 'error' => isset($current['error']) ? (string) $current['error'] : 'That file is not available.');
		}
		if (@file_put_contents($file['real'], $content, LOCK_EX) === false) {
			return array('ok' => false, 'error' => 'The file could not be saved.');
		}

		return array('ok' => true, 'name' => $file['name'], 'path' => $file['path']);
	}
}
