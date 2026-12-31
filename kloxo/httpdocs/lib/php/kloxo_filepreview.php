<?php

declare(strict_types=1);

/**
 * File Manager image preview: path checks and the bytes a browser may show.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoFilePreview
{
	public const MAX_BYTES = 12582912;

	/** @return list<string> */
	public static function previewExts(): array
	{
		return array('gif', 'jpg', 'jpeg', 'png', 'bmp', 'webp', 'ico', 'svg');
	}

	public static function isPreviewName(string $name): bool
	{
		$base = basename(str_replace('\\', '/', $name));
		if ($base === '' || $base === '.' || $base === '..') {
			return false;
		}
		$ext = strtolower((string) pathinfo($base, PATHINFO_EXTENSION));

		return in_array($ext, self::previewExts(), true);
	}

	/**
	 * Panel File Manager path: absolute, no empty or dot segments, image name.
	 */
	public static function safePanelPath(string $path): ?string
	{
		if ($path === '' || strlen($path) > 1024 || str_contains($path, "\0") || str_contains($path, '\\')) {
			return null;
		}
		if ($path[0] !== '/') {
			return null;
		}
		$parts = explode('/', $path);
		$out = array();
		foreach ($parts as $i => $part) {
			if ($i === 0) {
				continue;
			}
			if ($part === '' || $part === '.' || $part === '..') {
				return null;
			}
			$out[] = $part;
		}
		if ($out === array()) {
			return null;
		}
		$norm = '/' . implode('/', $out);
		if (!self::isPreviewName($norm)) {
			return null;
		}

		return $norm;
	}

	public static function mimeOf(string $bytes): ?string
	{
		if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
			return 'image/png';
		}
		if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
			return 'image/jpeg';
		}
		if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
			return 'image/gif';
		}
		if (str_starts_with($bytes, 'BM')) {
			return 'image/bmp';
		}
		if (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
			return 'image/webp';
		}
		if (strlen($bytes) >= 4 && $bytes[0] === "\0" && $bytes[1] === "\0" && ($bytes[2] === "\1" || $bytes[2] === "\2") && $bytes[3] === "\0") {
			return 'image/x-icon';
		}
		if (self::looksLikeSvg($bytes)) {
			return 'image/svg+xml';
		}

		return null;
	}

	public static function looksLikeSvg(string $bytes): bool
	{
		$head = ltrim($bytes, "\xEF\xBB\xBF \t\r\n");
		if ($head === '') {
			return false;
		}
		if (str_starts_with($head, '<?xml')) {
			$gt = strpos($head, '>');
			if ($gt === false) {
				return false;
			}
			$head = ltrim(substr($head, $gt + 1), " \t\r\n");
		}
		if (str_starts_with($head, '<!--')) {
			$end = strpos($head, '-->');
			if ($end === false) {
				return false;
			}
			$head = ltrim(substr($head, $end + 3), " \t\r\n");
		}

		return (bool) preg_match('/^<svg[\s>]/i', $head);
	}

	/**
	 * Image bytes for one File Manager path inside an open File Manager root.
	 *
	 * @return array{ok:bool,error?:string,name?:string,mime?:string,bytes?:string}
	 */
	public static function scopedImage(string $home, string $path): array
	{
		if (!class_exists('KloxoFilegator', false)) {
			include_once __DIR__ . '/kloxo_filegator.php';
		}
		$home = KloxoFilegator::cleanHome($home);
		$path = KloxoFilegator::cleanEntryPath($path);
		if ($home === null || $path === null || $path === '/' || !self::isPreviewName($path)) {
			return array('ok' => false, 'error' => 'That image is not available.');
		}
		$homeReal = realpath($home);
		if (!is_string($homeReal) || !is_dir($homeReal)) {
			return array('ok' => false, 'error' => 'That folder is not available.');
		}
		$full = $homeReal === '/' ? $path : rtrim($homeReal, '/') . $path;
		$real = realpath($full);
		if (!is_string($real) || !is_file($real)) {
			return array('ok' => false, 'error' => 'That image is not available.');
		}
		$inside = $homeReal === '/'
			? str_starts_with($real, '/')
			: ($real === $homeReal || str_starts_with($real, $homeReal . '/'));
		if (!$inside) {
			return array('ok' => false, 'error' => 'That path is not available.');
		}
		$size = @filesize($real);
		if (!is_int($size) || $size < 1 || $size > self::MAX_BYTES) {
			return array('ok' => false, 'error' => 'That image is not available.');
		}
		$bytes = @file_get_contents($real);
		if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
			return array('ok' => false, 'error' => 'That image is not available.');
		}
		$mime = self::mimeOf($bytes);
		if ($mime === null) {
			return array('ok' => false, 'error' => 'That image is not available.');
		}

		return array(
			'ok' => true,
			'name' => basename($path),
			'mime' => $mime,
			'bytes' => $bytes,
		);
	}
}
