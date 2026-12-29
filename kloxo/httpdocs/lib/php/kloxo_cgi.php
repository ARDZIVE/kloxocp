<?php
/**
 * CGI for a site: cgi-bin scripts run as the site user through fcgiwrap.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

declare(strict_types=1);

final class KloxoCgi
{
	public static string $unitDir = '/etc/systemd/system';
	public static string $runDir = '/run/kloxo-cgi';

	public static function domainOk(string $domain): bool
	{
		return preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/', $domain) === 1
			&& !str_contains($domain, '..');
	}

	public static function userOk(string $user): bool
	{
		return preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $user) === 1;
	}

	public static function socketPath(string $domain): string
	{
		return rtrim(self::$runDir, '/') . '/' . $domain . '.sock';
	}

	public static function unitName(string $domain): string
	{
		return 'kloxo-cgi-' . $domain;
	}

	public static function fcgiwrapBin(): string
	{
		foreach (array('/usr/sbin/fcgiwrap', '/usr/bin/fcgiwrap') as $bin) {
			if (is_executable($bin)) {
				return $bin;
			}
		}

		return '';
	}

	/** Create cgi-bin in the document root when the folder is missing. */
	public static function ensureFolder(string $docroot, string $user): bool
	{
		if (!self::userOk($user) || $docroot === '' || str_contains($docroot, '..') || str_contains($docroot, "\0")) {
			return false;
		}
		if ($docroot[0] !== '/' || !is_dir($docroot)) {
			return false;
		}
		$dir = rtrim($docroot, '/') . '/cgi-bin';
		if (is_link($dir)) {
			return false;
		}
		if (!is_dir($dir) && !@mkdir($dir, 0755)) {
			return false;
		}
		if (!is_dir($dir)) {
			return false;
		}
		@chown($dir, $user);
		@chgrp($dir, $user);
		@chmod($dir, 0755);

		return true;
	}

	/**
	 * Install the per-domain CGI socket. The wrapper runs as the site user.
	 *
	 * @return array{ok:bool,error?:string}
	 */
	public static function ensure(string $domain, string $user): array
	{
		if (!self::domainOk($domain) || !self::userOk($user)) {
			return array('ok' => false, 'error' => 'invalid domain or user');
		}
		$bin = self::fcgiwrapBin();
		if ($bin === '') {
			return array('ok' => false, 'error' => 'fcgiwrap is not installed');
		}
		if (!self::ensureRunDir()) {
			return array('ok' => false, 'error' => 'cannot create the CGI socket directory');
		}
		$name = self::unitName($domain);
		$sock = self::socketPath($domain);
		$socketUnit = "[Unit]\nDescription=Kloxo CGI socket for {$domain}\n\n"
			. "[Socket]\nListenStream={$sock}\nSocketUser=www-data\nSocketGroup=www-data\nSocketMode=0660\n\n"
			. "[Install]\nWantedBy=sockets.target\n";
		$serviceUnit = "[Unit]\nDescription=Kloxo CGI for {$domain}\nRequires={$name}.socket\nAfter={$name}.socket\n\n"
			. "[Service]\nType=simple\nUser={$user}\nGroup={$user}\n"
			. "ExecStart={$bin}\nStandardInput=socket\nNoNewPrivileges=true\n"
			. "PrivateTmp=true\n";
		if (!self::writeUnit(self::$unitDir . '/' . $name . '.socket', $socketUnit)
			|| !self::writeUnit(self::$unitDir . '/' . $name . '.service', $serviceUnit)) {
			return array('ok' => false, 'error' => 'cannot write the CGI unit');
		}
		if (!self::systemctl(array('daemon-reload'))
			|| !self::systemctl(array('enable', '--now', $name . '.socket'))) {
			return array('ok' => false, 'error' => 'cannot start the CGI socket');
		}

		return array('ok' => true);
	}

	public static function remove(string $domain): void
	{
		if (!self::domainOk($domain)) {
			return;
		}
		$name = self::unitName($domain);
		self::systemctl(array('disable', '--now', $name . '.socket'));
		self::systemctl(array('stop', $name . '.service'));
		@unlink(self::$unitDir . '/' . $name . '.socket');
		@unlink(self::$unitDir . '/' . $name . '.service');
		self::systemctl(array('daemon-reload'));
	}

	/** Keep /run/kloxo-cgi across reboot. The directory is a tmpfs. */
	public static function ensureRunDir(): bool
	{
		$dir = rtrim(self::$runDir, '/');
		if ($dir === '' || $dir[0] !== '/' || str_contains($dir, '..')) {
			return false;
		}
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		if (self::$unitDir !== '/etc/systemd/system') {
			return is_dir($dir);
		}
		$tmp = '/etc/tmpfiles.d/kloxo-cgi.conf';
		$body = 'd ' . $dir . " 0755 root root -\n";
		if (!is_file($tmp) || (string) @file_get_contents($tmp) !== $body) {
			@file_put_contents($tmp, $body);
		}

		return is_dir($dir);
	}

	private static function writeUnit(string $path, string $body): bool
	{
		$dir = dirname($path);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		$tmp = $path . '.tmp';
		if (@file_put_contents($tmp, $body) === false) {
			return false;
		}
		@chmod($tmp, 0644);
		if (!@rename($tmp, $path)) {
			@unlink($tmp);
			return false;
		}

		return true;
	}

	/** @param list<string> $args */
	private static function systemctl(array $args): bool
	{
		if (!is_executable('/bin/systemctl') && !is_executable('/usr/bin/systemctl')) {
			return self::$unitDir !== '/etc/systemd/system';
		}
		$bin = is_executable('/bin/systemctl') ? '/bin/systemctl' : '/usr/bin/systemctl';
		$argv = array_merge(array($bin), $args);
		if (function_exists('kloxo_exec_argv')) {
			return kloxo_exec_argv($argv) === 0;
		}
		$p = @proc_open($argv, array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
		if (!is_resource($p)) {
			return false;
		}

		return proc_close($p) === 0;
	}
}
