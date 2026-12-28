<?php

declare(strict_types=1);

/**
 * File Manager folder tree: path checks and the folder-only list.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoFileTree
{
	/**
	 * Panel path inside File Manager. `/` is the account root.
	 */
	public static function safePath(string $path): ?string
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

		return $path;
	}

	public static function childPath(string $dir, string $name): ?string
	{
		if ($name === '' || $name === '.' || $name === '..' || str_contains($name, '/') || str_contains($name, "\0")) {
			return null;
		}
		$dir = self::safePath($dir);
		if ($dir === null) {
			return null;
		}

		return self::safePath($dir === '/' ? '/' . $name : $dir . '/' . $name);
	}

	public static function visibleName(string $name, bool $showDot): bool
	{
		if ($name === '' || $name === '.' || $name === '..' || $name === '.__trash') {
			return false;
		}
		if (str_contains($name, '/') || str_contains($name, "\0") || str_contains($name, '.uploading.')) {
			return false;
		}
		if (!$showDot && str_starts_with($name, '.') && $name !== '.trash') {
			return false;
		}

		return true;
	}

	/**
	 * @param list<array<string, mixed>> $statList
	 * @return list<array{name:string,path:string}>
	 */
	public static function foldersFromStat(array $statList, string $dir, bool $showDot): array
	{
		$dir = self::safePath($dir);
		if ($dir === null) {
			return array();
		}
		$out = array();
		foreach ($statList as $stat) {
			if (!is_array($stat)) {
				continue;
			}
			$type = isset($stat['ttype']) ? (string) $stat['ttype'] : '';
			if ($type !== 'directory' && $type !== 'dirlink') {
				continue;
			}
			$name = isset($stat['name']) ? basename((string) $stat['name']) : '';
			if (!self::visibleName($name, $showDot)) {
				continue;
			}
			$path = self::childPath($dir, $name);
			if ($path === null) {
				continue;
			}
			$out[] = array('name' => $name, 'path' => $path);
		}
		usort($out, static function (array $a, array $b): int {
			return strcasecmp($a['name'], $b['name']);
		});

		return $out;
	}

	public static function insideRoot(string $root, string $full): bool
	{
		$rootReal = $root !== '' ? realpath($root) : false;
		$fullReal = $full !== '' ? realpath($full) : false;
		if (!is_string($rootReal) || !is_string($fullReal)) {
			return false;
		}
		if ($fullReal === $rootReal) {
			return true;
		}

		return str_starts_with($fullReal, rtrim($rootReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
	}

	/**
	 * Next object on a File Manager path.
	 * Domain File Manager URLs omit the name of a single object (web, and
	 * sometimes the domain's file manager). An empty name opens that object.
	 * Localhost File Manager is a folder list, and an empty name is the root `/`.
	 *
	 * @param object $object
	 * @return object|null
	 */
	public static function childObject($object, string $class, string $name)
	{
		if (!is_object($object) || $class === '') {
			return null;
		}
		try {
			if ($name === '' && $class === 'ffile'
				&& (!method_exists($object, 'isSingleObject') || !$object->isSingleObject($class))) {
				$name = '/';
			}
			if ($name !== '') {
				if (!method_exists($object, 'getFromList')) {
					return null;
				}
				$next = $object->getFromList($class, $name);

				return is_object($next) ? $next : null;
			}
			if (!method_exists($object, 'isSingleObject') || !$object->isSingleObject($class)) {
				return null;
			}
			if (!method_exists($object, 'getObject')) {
				return null;
			}
			$next = $object->getObject($class);

			return is_object($next) ? $next : null;
		} catch (Throwable $e) {
			return null;
		}
	}
}
