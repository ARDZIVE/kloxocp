<?php
declare(strict_types=1);

/**
 * Mailbox disk usage from the Dovecot Maildir store.
 * Layout: <vmail>/<domain>/<user>/Maildir (mail_home = VMAIL_DIR/%Ld/%Ln).
 * The panel user cannot read /var/vmail (0750 vmail); callers on FPM must
 * measure through kloxo-backend.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoMailUsage
{
	/** Tests point the store at a temp tree. Never set from request input. */
	public static string $rootOverride = '';

	/** @var array<string,float> */
	private static array $mbCache = [];

	public static function resetCache(): void
	{
		self::$mbCache = [];
	}

	public static function vmailRoot(): string
	{
		if (self::$rootOverride !== '') {
			return rtrim(self::$rootOverride, '/');
		}
		$env = getenv('KLOXO_VMAIL');
		if (is_string($env) && $env !== '' && $env[0] === '/') {
			return rtrim($env, '/');
		}
		if (class_exists('KloxoBackup', false)) {
			return rtrim(KloxoBackup::mailRoot(), '/');
		}

		return '/var/vmail';
	}

	public static function validEmail(string $email): bool
	{
		$email = strtolower(trim($email));

		return preg_match('/^[a-z0-9._%+=-]{1,64}@[a-z0-9.-]{1,253}$/', $email) === 1
			&& !str_contains($email, '..');
	}

	public static function canReadRoot(): bool
	{
		$root = self::vmailRoot();

		return is_dir($root) && is_readable($root);
	}

	/**
	 * @return list<string>
	 */
	public static function mailboxHomes(string $email): array
	{
		$email = strtolower(trim($email));
		if (!self::validEmail($email)) {
			return [];
		}
		[$user, $domain] = explode('@', $email, 2);
		$root = self::vmailRoot();
		$homes = [
			$root . '/' . $domain . '/' . $user,
			$root . '/' . $domain . '/' . $user . '@' . $domain,
		];
		$legacy = $root . '/' . $user;
		if (is_dir($legacy) && !is_link($legacy)) {
			$homes[] = $legacy;
		}

		return $homes;
	}

	/**
	 * Apparent size in bytes, or null when the store cannot be read.
	 */
	public static function mailboxBytes(string $email): ?int
	{
		$email = strtolower(trim($email));
		if (!self::validEmail($email)) {
			return 0;
		}
		if (!self::canReadRoot()) {
			return null;
		}
		$total = 0;
		foreach (self::mailboxHomes($email) as $home) {
			if (!is_dir($home) || is_link($home)) {
				continue;
			}
			if (!self::insideRoot($home)) {
				continue;
			}
			$total += self::dirBytes($home);
		}

		return $total;
	}

	public static function mailboxMb(string $email): float
	{
		$email = strtolower(trim($email));
		if (isset(self::$mbCache[$email])) {
			return self::$mbCache[$email];
		}
		$bytes = self::mailboxBytes($email);
		$mb = ($bytes === null) ? 0.0 : round($bytes / 1048576, 2);
		if ($bytes !== null) {
			self::$mbCache[$email] = $mb;
		}

		return $mb;
	}

	/**
	 * Live size in MB, or null when this process cannot read the store.
	 */
	public static function liveMb(string $email): ?float
	{
		$email = strtolower(trim($email));
		if (isset(self::$mbCache[$email])) {
			return self::$mbCache[$email];
		}
		$bytes = self::mailboxBytes($email);
		if ($bytes === null) {
			return null;
		}
		$mb = round($bytes / 1048576, 2);
		self::$mbCache[$email] = $mb;

		return $mb;
	}

	public static function rememberMb(string $email, float $mb): void
	{
		$email = strtolower(trim($email));
		if ($email === '') {
			return;
		}
		self::$mbCache[$email] = round($mb, 2);
	}

	public static function cachedMb(string $email): ?float
	{
		$email = strtolower(trim($email));

		return self::$mbCache[$email] ?? null;
	}

	/**
	 * Mailboxes owned by each client, keyed by client name.
	 * Ownership follows domain / addon domain → mmail → mailaccount.
	 *
	 * @param list<string> $clients
	 * @return array<string,list<string>>
	 */
	public static function clientMailboxes(\PDO $pdo, array $clients): array
	{
		$want = [];
		foreach ($clients as $client) {
			if (!is_string($client) && !is_int($client)) {
				continue;
			}
			$name = (string) $client;
			if ($name === '' || $name === 'admin' || strlen($name) > 64
				|| str_contains($name, "\0") || str_contains($name, '/') || str_contains($name, '..')) {
				continue;
			}
			$want[$name] = [];
		}
		if ($want === []) {
			return [];
		}

		$domainOwner = [];
		foreach (['domain', 'addondomain'] as $table) {
			try {
				$st = $pdo->query('SELECT nname, parent_clname FROM ' . $table);
			} catch (\Throwable $e) {
				continue;
			}
			if ($st === false) {
				continue;
			}
			foreach ($st as $row) {
				if (!is_array($row)) {
					continue;
				}
				$domain = strtolower(trim((string) ($row['nname'] ?? '')));
				$owner = self::clientFromParent((string) ($row['parent_clname'] ?? ''));
				if ($domain === '' || $owner === '' || !isset($want[$owner])) {
					continue;
				}
				$domainOwner[$domain] = $owner;
			}
		}

		try {
			$st = $pdo->query('SELECT nname, parent_clname FROM mailaccount');
		} catch (\Throwable $e) {
			return $want;
		}
		if ($st === false) {
			return $want;
		}
		foreach ($st as $row) {
			if (!is_array($row)) {
				continue;
			}
			$email = strtolower(trim((string) ($row['nname'] ?? '')));
			if (!self::validEmail($email)) {
				continue;
			}
			$domain = self::mailDomain((string) ($row['parent_clname'] ?? ''), $email);
			if ($domain === '' || !isset($domainOwner[$domain])) {
				continue;
			}
			$want[$domainOwner[$domain]][] = $email;
		}
		foreach ($want as $client => $emails) {
			$want[$client] = array_values(array_unique($emails));
		}

		return $want;
	}

	private static function clientFromParent(string $parent): string
	{
		$parent = trim($parent);
		if (!str_starts_with($parent, 'client-')) {
			return '';
		}

		return substr($parent, 7);
	}

	private static function mailDomain(string $parent, string $email): string
	{
		$parent = strtolower(trim($parent));
		if (str_starts_with($parent, 'mmail-')) {
			$domain = substr($parent, 6);
			if ($domain !== '') {
				return $domain;
			}
		}
		$at = strrpos($email, '@');

		return $at === false ? '' : substr($email, $at + 1);
	}

	/**
	 * @param array<string,mixed> $needlist  clname => ['nname' => email] or email string
	 * @return array<string,float>
	 */
	public static function usageMap(array $needlist): array
	{
		$out = [];
		foreach ($needlist as $k => $d) {
			$nname = null;
			if (is_array($d) && isset($d['nname'])) {
				$nname = (string) $d['nname'];
			} elseif (is_string($d)) {
				$nname = $d;
			}
			if ($nname === null || $nname === '') {
				continue;
			}
			$out[(string) $k] = self::mailboxMb($nname);
		}

		return $out;
	}

	private static function insideRoot(string $path): bool
	{
		$root = realpath(self::vmailRoot());
		$real = realpath($path);
		if ($root === false || $real === false) {
			return false;
		}

		return $real === $root || str_starts_with($real, $root . '/');
	}

	private static function dirBytes(string $path): int
	{
		$total = 0;
		try {
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::SELF_FIRST
			);
			foreach ($it as $f) {
				if (!$f instanceof SplFileInfo) {
					continue;
				}
				if ($f->isLink()) {
					continue;
				}
				if ($f->isFile()) {
					$total += (int) $f->getSize();
				}
			}
		} catch (Throwable $e) {
			return $total;
		}

		return $total;
	}
}
