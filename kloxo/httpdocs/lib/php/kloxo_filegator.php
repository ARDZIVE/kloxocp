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

	/**
	 * FileGator’s own header is not part of the panel File Manager.
	 * The stylesheet follows the panel look and hides the FileGator logo
	 * and the account menu. The script keeps the frame on the panel theme.
	 */
	public static function panelHtml(string $html): string
	{
		$tags = '<link rel="stylesheet" href="/theme/fonts/panel-fonts.css">'
			. '<link rel="stylesheet" href="/theme/css/filegator-panel.css">'
			. '<script src="/theme/js/filegator-panel.js" defer></script>';
		if (str_contains($html, 'filegator-panel.css')) {
			return $html;
		}
		$at = stripos($html, '</head>');
		if ($at === false) {
			return $html;
		}

		return substr($html, 0, $at) . $tags . substr($html, $at);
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
		if (!file_exists($full) && !is_link($full)) {
			return array('ok' => false, 'error' => 'That item is not available.');
		}
		$real = realpath($full);
		if (!is_string($real)) {
			$real = $full;
		}
		$inside = $homeReal === '/'
			? str_starts_with($real, '/')
			: ($real === $homeReal || str_starts_with($real, $homeReal . '/'));
		if (!$inside) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		clearstatcache(true, $full);
		$uid = @fileowner($full);
		$gid = @filegroup($full);
		$mode = @fileperms($full);
		if (!is_int($uid) || !is_int($gid) || !is_int($mode)) {
			return array('ok' => false, 'error' => 'Ownership is not available.');
		}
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
		$type = is_link($full) ? 'link' : (is_dir($full) ? 'dir' : 'file');

		return array(
			'ok' => true,
			'name' => $name,
			'path' => $path,
			'type' => $type,
			'owner' => $owner,
			'group' => $group,
			'uid' => $uid,
			'gid' => $gid,
			'mode' => substr(sprintf('%o', $mode), -4),
		);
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
}
