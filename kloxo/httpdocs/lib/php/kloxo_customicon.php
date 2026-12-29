<?php

declare(strict_types=1);

/**
 * Font Awesome Free solid icons for Custom Buttons.
 *
 * The add and update forms store an icon name. Only a name that matches a
 * bundled SVG under theme/fontawesome/svgs/solid is accepted.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoCustomIcon
{
	private static bool $columnReady = false;

	/** @var list<string>|null */
	private static ?array $names = null;

	public static function dir(): string
	{
		return dirname(__DIR__, 2) . '/theme/fontawesome/svgs/solid';
	}

	public static function clean(mixed $name): string
	{
		if (!is_string($name)) {
			return '';
		}
		$name = strtolower(trim($name));
		if ($name === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
			return '';
		}
		if (strlen($name) > 64 || !is_file(self::dir() . '/' . $name . '.svg')) {
			return '';
		}

		return $name;
	}

	/** @return list<string> */
	public static function names(): array
	{
		if (self::$names !== null) {
			return self::$names;
		}
		$out = array();
		$dir = self::dir();
		if (is_dir($dir)) {
			foreach (scandir($dir) ?: array() as $file) {
				if (!str_ends_with($file, '.svg')) {
					continue;
				}
				$name = self::clean(substr($file, 0, -4));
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
		$has = false;
		foreach ($pdo->query('PRAGMA table_info(custombutton)') ?: array() as $col) {
			if (($col['name'] ?? '') === 'icon') {
				$has = true;
				break;
			}
		}
		if (!$has) {
			$pdo->exec('ALTER TABLE custombutton ADD COLUMN icon TEXT');
		}
	}

	public static function src(string $name): string
	{
		$name = self::clean($name);
		if ($name === '') {
			return '';
		}

		return '/theme/fontawesome/svgs/solid/' . $name . '.svg';
	}

	/**
	 * Empty is allowed. A non-empty value that is not a bundled icon is refused.
	 *
	 * @param array<string, mixed> $param
	 * @return array<string, mixed>
	 */
	public static function applyParam(array $param): array
	{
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
			. '<div class="kloxo-fa-pick-grid" role="listbox" aria-label="Font Awesome icons"></div>'
			. '<p class="kloxo-fa-pick-count"></p>'
			. '<script type="application/json" class="kloxo-fa-pick-names">' . $json . '</script>'
			. '</div>';
	}
}
