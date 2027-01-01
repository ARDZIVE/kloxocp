<?php

declare(strict_types=1);

/**
 * Free SVG icons for Custom Buttons.
 *
 * A bare name is a Font Awesome Free solid icon, which is what older buttons
 * stored. Other sets use a prefix: regular, brands, lucide, tabler,
 * tablerfilled, bootstrap, ikonate. Only a name that matches a bundled SVG is accepted.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoCustomIcon
{
	private static bool $columnReady = false;

	public const SHORT_MAX = 120;

	/** @var list<string>|null */
	private static ?array $names = null;

	public static function dir(): string
	{
		return self::theme() . '/fontawesome/svgs/solid';
	}

	private static function theme(): string
	{
		return dirname(__DIR__, 2) . '/theme';
	}

	/** @return array<string,string> set prefix => directory; solid uses a bare name */
	public static function sets(): array
	{
		$theme = self::theme();

		return array(
			'solid' => $theme . '/fontawesome/svgs/solid',
			'regular' => $theme . '/fontawesome/svgs/regular',
			'brands' => $theme . '/fontawesome/svgs/brands',
			'lucide' => $theme . '/icons/lucide',
			'tabler' => $theme . '/icons/tabler',
			'tablerfilled' => $theme . '/icons/tablerfilled',
			'bootstrap' => $theme . '/icons/bootstrap',
			'ikonate' => $theme . '/icons/ikonate',
		);
	}

	public static function clean(mixed $name): string
	{
		if (!is_string($name)) {
			return '';
		}
		$name = strtolower(trim($name));
		if ($name === '' || strlen($name) > 64
			|| preg_match('/^(?:(regular|brands|lucide|tabler|tablerfilled|bootstrap|ikonate):)?[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
			return '';
		}
		$file = self::file($name);
		if ($file === '' || !is_file($file)) {
			return '';
		}

		return $name;
	}

	private static function file(string $name): string
	{
		$sets = self::sets();
		$set = 'solid';
		$icon = $name;
		$cut = strpos($name, ':');
		if ($cut !== false) {
			$set = substr($name, 0, $cut);
			$icon = substr($name, $cut + 1);
		}
		if (!isset($sets[$set]) || $icon === '') {
			return '';
		}

		return $sets[$set] . '/' . $icon . '.svg';
	}

	/** @return list<string> */
	public static function names(): array
	{
		if (self::$names !== null) {
			return self::$names;
		}
		$out = array();
		foreach (self::sets() as $set => $dir) {
			if (!is_dir($dir)) {
				continue;
			}
			foreach (scandir($dir) ?: array() as $file) {
				if (!str_ends_with($file, '.svg')) {
					continue;
				}
				$stem = substr($file, 0, -4);
				$name = self::clean($set === 'solid' ? $stem : $set . ':' . $stem);
				if ($name !== '') {
					$out[] = $name;
				}
			}
		}
		sort($out, SORT_STRING);
		self::$names = $out;

		return $out;
	}

	public static function ensureColumn(): void
	{
		if (self::$columnReady) {
			return;
		}
		self::$columnReady = true;
		if (!class_exists('KloxoStore', false)) {
			return;
		}
		try {
			$pdo = KloxoStore::panel(false);
		} catch (Throwable $e) {
			return;
		}
		$have = array();
		foreach ($pdo->query('PRAGMA table_info(custombutton)') ?: array() as $col) {
			$have[(string) ($col['name'] ?? '')] = true;
		}
		if (empty($have['icon'])) {
			$pdo->exec('ALTER TABLE custombutton ADD COLUMN icon TEXT');
		}
		if (empty($have['shorttext'])) {
			$pdo->exec('ALTER TABLE custombutton ADD COLUMN shorttext TEXT');
		}
	}

	/**
	 * Plain short text for the Home tile. Empty is allowed.
	 * Markup, control characters, and text longer than SHORT_MAX are refused.
	 */
	public static function cleanShort(mixed $text): string
	{
		if (!is_string($text)) {
			return '';
		}
		$text = trim($text);
		if ($text === '') {
			return '';
		}
		if (preg_match('/[\x00-\x1f\x7f<>]/', $text) === 1) {
			return '';
		}
		$len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
		if ($len > self::SHORT_MAX) {
			return '';
		}

		return $text;
	}

	/**
	 * Empty is allowed. A value that is not plain short text is refused.
	 */
	public static function requireShort(mixed $text): string
	{
		if ($text === null || $text === '') {
			return '';
		}
		if (!is_string($text)) {
			throw new lxException('Short text must be plain text');
		}
		$clean = self::cleanShort($text);
		if ($clean === '' && trim($text) !== '') {
			throw new lxException('Short text must be 120 characters or fewer, with no markup');
		}

		return $clean;
	}

	/**
	 * http(s), or a path on this panel. Anything else is not a list link.
	 */
	public static function safeListHref(string $url): string
	{
		$url = trim($url);
		if ($url === '' || strlen($url) > 500 || preg_match('/[\x00-\x1f\x7f\s<>"\']/', $url) === 1) {
			return '';
		}
		if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
			return $url;
		}
		if (preg_match('#^https?://#i', $url) !== 1) {
			return '';
		}
		$parts = parse_url($url);
		if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
			return '';
		}

		return $url;
	}

	public static function src(string $name): string
	{
		$name = self::clean($name);
		if ($name === '') {
			return '';
		}

		$file = self::file($name);
		$theme = self::theme();
		if ($file === '' || !str_starts_with($file, $theme . '/')) {
			return '';
		}

		return '/theme/' . substr($file, strlen($theme) + 1);
	}

	/**
	 * Empty is allowed. A non-empty value that is not a bundled icon is refused.
	 *
	 * @param array<string, mixed> $param
	 * @return array<string, mixed>
	 */
	public static function applyParam(array $param): array
	{
		if (array_key_exists('shorttext', $param)) {
			$param['shorttext'] = self::requireShort($param['shorttext']);
		}
		if (!array_key_exists('icon', $param)) {
			return $param;
		}
		$raw = $param['icon'];
		if (!is_string($raw) || trim($raw) === '') {
			$param['icon'] = '';

			return $param;
		}
		$clean = self::clean($raw);
		if ($clean === '') {
			throw new lxException('Choose an icon from the list');
		}
		$param['icon'] = $clean;

		return $param;
	}

	public static function glyphHtml(string $name, int $size = 32): string
	{
		$src = self::src($name);
		if ($src === '') {
			return '';
		}
		$size = max(12, min(64, $size));
		$srcEsc = htmlspecialchars($src, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		return '<span class="kloxo-custom-fa" style="--fa:url(' . $srcEsc . ');width:' . $size . 'px;height:' . $size . 'px"></span>';
	}

	public static function pickerHtml(string $fieldName, string $value): string
	{
		if (preg_match('/^frm_[A-Za-z0-9_]+$/', $fieldName) !== 1) {
			return '';
		}
		$value = self::clean($value);
		$names = self::names();
		$json = json_encode($names, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
		if (!is_string($json)) {
			$json = '[]';
		}
		$nameEsc = htmlspecialchars($fieldName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$valEsc = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$chosen = $value === '' ? 'No icon' : $value;
		$chosenEsc = htmlspecialchars($chosen, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$glyph = $value === '' ? '' : self::glyphHtml($value, 28);

		return '<div class="kloxo-fa-pick" data-kloxo-fa-pick>'
			. '<div class="kloxo-fa-pick-chosen">'
			. '<span class="kloxo-fa-pick-preview">' . $glyph . '</span>'
			. '<span class="kloxo-fa-pick-label">' . $chosenEsc . '</span>'
			. '<button type="button" class="kloxo-fa-pick-clear">Clear</button>'
			. '</div>'
			. '<input class="kloxo-fa-pick-q textbox" type="search" autocomplete="off" spellcheck="false" placeholder="Search icons" aria-label="Search icons">'
			. '<input class="kloxo-fa-pick-value textbox" type="text" name="' . $nameEsc . '" value="' . $valEsc . '" maxlength="64" readonly>'
			. '<div class="kloxo-fa-pick-grid" role="listbox" aria-label="Icons"></div>'
			. '<p class="kloxo-fa-pick-count"></p>'
			. '<script type="application/json" class="kloxo-fa-pick-names">' . $json . '</script>'
			. '</div>';
	}
}
