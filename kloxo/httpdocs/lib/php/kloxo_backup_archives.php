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
	/** One request body. Small enough that a dropped connection only loses this piece. */
	public const CHUNK_MAX = 33554432;
	public const PARTIAL_SUFFIX = '.partial';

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
		if (str_contains($name, '.uploading.') || str_ends_with($name, self::PARTIAL_SUFFIX) || str_starts_with($name, '_RESTORE_')) {
			return null;
		}

		return $name;
	}

	/** Bytes already stored for an in-progress upload, or 0. */
	public static function partialSize(string $dir, string $name): int
	{
		$part = self::partialPath($dir, $name);
		if ($part === null || is_link($part) || !is_file($part)) {
			return 0;
		}

		return (int) @filesize($part);
	}

	/**
	 * If the partial file already holds every byte, rename it to the archive.
	 * Used when the connection dropped after the last write and before the rename.
	 */
	public static function finishPartial(string $dir, string $name, int $total): bool
	{
		if ($total < 1) {
			return false;
		}
		$safe = self::safeName($name);
		$part = self::partialPath($dir, $name);
		if ($safe === null || $part === null || is_link($part) || !is_file($part)) {
			return false;
		}
		if ((int) @filesize($part) !== $total) {
			return false;
		}
		$final = dirname($part) . '/' . $safe;
		if (is_link($final)) {
			return false;
		}
		if (is_file($final)) {
			@unlink($final);
		}
		if (!@rename($part, $final)) {
			return false;
		}
		@chmod($final, 0640);

		return is_file($final) && (int) @filesize($final) === $total;
	}

	/**
	 * Write one chunk of $name at $offset inside $dir.
	 * $offset 0 starts the file over. Any other offset must match the bytes already stored.
	 * A short body is kept: size is how far the prefix got, and the caller sends the rest.
	 *
	 * @param resource $in
	 * @return array{ok:bool,size:int,complete:bool,error:string,path:string}
	 */
	public static function writeChunk(string $dir, string $name, int $offset, $in, int $chunkLen, int $total): array
	{
		$fail = static function (string $error, int $size = 0, string $path = ''): array {
			return ['ok' => false, 'size' => $size, 'complete' => false, 'error' => $error, 'path' => $path];
		};
		$safe = self::safeName($name);
		if ($safe === null) {
			return $fail('invalid_file_name');
		}
		if (!is_resource($in)) {
			return $fail('cannot_read_body');
		}
		if ($offset < 0 || $total < 1 || $chunkLen < 1 || $chunkLen > self::CHUNK_MAX
			|| $offset > $total || ($offset + $chunkLen) > $total) {
			return $fail('size_mismatch');
		}
		$real = @realpath($dir);
		if ($real === false || !is_dir($real) || !is_writable($real)) {
			return $fail('backup_dir_not_writable');
		}
		$part = $real . '/' . $safe . self::PARTIAL_SUFFIX;
		if (is_link($part)) {
			return $fail('cannot_open_temp', 0, $part);
		}
		$current = is_file($part) ? (int) @filesize($part) : 0;
		if ($offset === 0) {
			$out = @fopen($part, 'wb');
		} elseif ($current !== $offset) {
			return $fail('resume', $current, $part);
		} else {
			$out = @fopen($part, 'c+b');
			if ($out !== false && @fseek($out, $offset) !== 0) {
				fclose($out);

				return $fail('cannot_open_temp', $current, $part);
			}
		}
		if ($out === false) {
			return $fail('cannot_open_temp', $current, $part);
		}
		$copied = @stream_copy_to_stream($in, $out, $chunkLen);
		fflush($out);
		fclose($out);
		clearstatcache(true, $part);
		$size = is_file($part) ? (int) @filesize($part) : 0;
		if ($copied === false || $copied < 1 || $size <= $offset || $size > $total) {
			return $fail('incomplete_upload', $current, $part);
		}
		@chmod($part, 0640);
		if ($size !== $total) {
			return ['ok' => true, 'size' => $size, 'complete' => false, 'error' => '', 'path' => $part];
		}
		$final = $real . '/' . $safe;
		if (is_link($final)) {
			return $fail('cannot_install_file', $size, $part);
		}
		if (is_file($final)) {
			@unlink($final);
		}
		if (!@rename($part, $final)) {
			return $fail('cannot_install_file', $size, $part);
		}
		@chmod($final, 0640);
		$finalSize = (int) @filesize($final);
		if ($finalSize !== $total) {
			return $fail('size_check_failed', $finalSize, $final);
		}

		return ['ok' => true, 'size' => $finalSize, 'complete' => true, 'error' => '', 'path' => $final];
	}

	private static function partialPath(string $dir, string $name): ?string
	{
		$safe = self::safeName($name);
		if ($safe === null) {
			return null;
		}
		$real = @realpath($dir);
		if ($real === false || !is_dir($real)) {
			return null;
		}

		return $real . '/' . $safe . self::PARTIAL_SUFFIX;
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

	/**
	 * True when $name contains $account as its own token.
	 * "kloxomr70-scheduled-armcath-2026-Nov-16.tgz" belongs to armcath, not to arm.
	 */
	public static function nameBelongsToAccount(string $name, string $account): bool
	{
		if ($account === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $account) !== 1) {
			return false;
		}
		$tokens = preg_split('/[^A-Za-z0-9]+/', $name);
		if (!is_array($tokens)) {
			return false;
		}
		foreach ($tokens as $token) {
			if (is_string($token) && strcasecmp($token, $account) === 0) {
				return true;
			}
		}

		return false;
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
