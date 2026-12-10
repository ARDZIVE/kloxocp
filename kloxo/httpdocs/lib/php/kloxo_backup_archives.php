<?php

declare(strict_types=1);

/**
 * Archives in an account's __backup folder: list, resolve, delete.
 * Used by theme/lbin/backup-archives.php (the Backup / Restore page). Pure file
 * functions with no panel framework, so they are testable on their own. File names
 * are checked as a single path component; nothing here follows a symlink out of
 * the folder.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoBackupArchives
{
	public const MAX_LISTED = 500;
	public const MAX_NAME = 200;

	/** One path component, no control characters, no leading dot or dash; partial and temp files are not archives. */
	public static function safeName(string $name): ?string
	{
		if ($name === '' || strlen($name) > self::MAX_NAME) {
			return null;
		}
		if (preg_match('/[\x00-\x1f\x7f\/\\\\]/', $name) === 1) {
			return null;
		}
		if ($name === '.' || $name === '..' || $name[0] === '.' || $name[0] === '-') {
			return null;
		}
		if (str_contains($name, '.uploading.') || str_starts_with($name, '_RESTORE_')) {
			return null;
		}

		return $name;
	}

	/**
	 * @return list<array{name:string,size:int,mtime:int}> newest first
	 */
	public static function listDir(string $dir): array
	{
		$real = @realpath($dir);
		if ($real === false || !is_dir($real)) {
			return [];
		}
		$names = @scandir($real);
		if (!is_array($names)) {
			return [];
		}
		$out = [];
		foreach ($names as $n) {
			if (!is_string($n) || self::safeName($n) === null) {
				continue;
			}
			$p = $real . '/' . $n;
			if (is_link($p) || !is_file($p)) {
				continue;
			}
			$out[] = [
				'name' => $n,
				'size' => (int) (@filesize($p) ?: 0),
				'mtime' => (int) (@filemtime($p) ?: 0),
			];
		}
		usort($out, static function (array $a, array $b): int {
			return $b['mtime'] <=> $a['mtime'] ?: strcmp($a['name'], $b['name']);
		});

		return array_slice($out, 0, self::MAX_LISTED);
	}

	/** Absolute path of an existing regular file directly inside $dir, or null. */
	public static function resolve(string $dir, string $name): ?string
	{
		if (self::safeName($name) === null) {
			return null;
		}
		$real = @realpath($dir);
		if ($real === false || !is_dir($real)) {
			return null;
		}
		$p = $real . '/' . $name;
		if (is_link($p) || !is_file($p)) {
			return null;
		}
		$rp = @realpath($p);
		if ($rp === false || dirname($rp) !== $real) {
			return null;
		}

		return $rp;
	}

	/** @return array{ok:bool,error:string} */
	public static function delete(string $dir, string $name): array
	{
		$p = self::resolve($dir, $name);
		if ($p === null) {
			return ['ok' => false, 'error' => 'not_found'];
		}
		if (!@unlink($p)) {
			return ['ok' => false, 'error' => 'cannot_delete'];
		}

		return ['ok' => true, 'error' => ''];
	}
}
