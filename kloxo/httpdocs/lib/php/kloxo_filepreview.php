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
		return array('gif', 'jpg', 'jpeg', 'png', 'bmp', 'webp');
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

		return null;
	}
}
