<?php
declare(strict_types=1);

/**
 * Safe reader for one Spam Training message.
 *
 * The file must sit inside that mailbox Maildir. HTML is never returned raw:
 * the body is plain text, and the optional HTML preview is stripped of
 * scripts, remote loads and event handlers. Callers still insert every
 * string with textContent.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoMailView
{
	public const MAX_BYTES = 4194304;
	public const MAX_TEXT = 200000;
	public const MAX_HTML = 300000;
	public const MAX_HEADER = 65536;
	public const MAX_PARTS = 40;
	public const MAX_HEADERS = 80;

	/**
	 * @return array<string,mixed>
	 */
	public static function read(string $mailbox, string $token): array
	{
		$mailbox = strtolower(trim($mailbox));
		if (preg_match('/^[a-z0-9._%+=-]{1,64}@[a-z0-9.-]{1,253}$/', $mailbox) !== 1 || str_contains($mailbox, '..')) {
			return self::fail('invalid_mailbox');
		}
		$file = self::resolve($mailbox, $token);
		if ($file === '') {
			return self::fail('message_not_found');
		}
		$size = @filesize($file);
		if (!is_int($size) || $size < 1) {
			return self::fail('message_not_found');
		}
		if ($size > self::MAX_BYTES) {
			return self::fail('message_too_large');
		}
		$raw = @file_get_contents($file, false, null, 0, self::MAX_BYTES);
		if (!is_string($raw) || $raw === '') {
			return self::fail('message_unreadable');
		}

		return self::parse($mailbox, $raw, $size);
	}

	/**
	 * True when this login may open mail of $mailbox.
	 *
	 * @param callable(string):string $parentOf clname => parent_clname
	 */
	public static function allows(bool $admin, string $loginClname, string $mailbox,
		?string $mailParent, ?string $domainParent, callable $parentOf): bool
	{
		$mailbox = strtolower(trim($mailbox));
		if (preg_match('/^[a-z0-9._%+=-]{1,64}@[a-z0-9.-]{1,253}$/', $mailbox) !== 1 || str_contains($mailbox, '..')) {
			return false;
		}
		$domain = substr($mailbox, (int) strrpos($mailbox, '@') + 1);
		if ($mailParent !== 'mmail-' . $domain || !is_string($domainParent) || $domainParent === '') {
			return false;
		}
		if ($admin) {
			return true;
		}
		$loginClname = strtolower(trim($loginClname));
		if ($loginClname === '' || !str_starts_with($loginClname, 'client-')) {
			return false;
		}
		$walk = strtolower($domainParent);
		for ($i = 0; $i < 8; $i++) {
			if ($walk === $loginClname) {
				return true;
			}
			if ($walk === '' || $walk === 'client-admin' || !str_starts_with($walk, 'client-')) {
				return false;
			}
			$next = strtolower(trim((string) $parentOf($walk)));
			if ($next === $walk) {
				return false;
			}
			$walk = $next;
		}

		return false;
	}

	public static function decodeToken(string $token): string
	{
		$token = str_replace(array('_s_coma_s_', '_s_colon_s_'), array(',', ':'), $token);

		return str_replace("\0", '', $token);
	}

	public static function encodeToken(string $file): string
	{
		return str_replace(array(',', ':'), array('_s_coma_s_', '_s_colon_s_'), $file);
	}

	private static function resolve(string $mailbox, string $token): string
	{
		if (!class_exists('KloxoBackup', false)) {
			$kb = __DIR__ . '/kloxo_backup.php';
			if (is_file($kb)) {
				include_once $kb;
			}
		}
		if (!class_exists('KloxoBackup', false)) {
			return '';
		}
		[$user, $domain] = explode('@', $mailbox, 2);
		try {
			$domainDir = KloxoBackup::mailDomainDir($domain);
		} catch (Throwable $e) {
			return '';
		}
		$bases = array(
			$domainDir . '/' . $user,
			$domainDir . '/' . $user . '/Maildir',
			$domainDir . '/' . $user . '@' . $domain,
			$domainDir . '/' . $user . '@' . $domain . '/Maildir',
		);
		$legacy = rtrim(KloxoBackup::mailRoot(), '/') . '/' . $user;
		if (is_dir($legacy . '/cur') || is_dir($legacy . '/new')
			|| is_dir($legacy . '/Maildir/cur') || is_dir($legacy . '/Maildir/new')) {
			$bases[] = $legacy;
			$bases[] = $legacy . '/Maildir';
		}
		$want = self::decodeToken($token);
		if ($want === '' || str_contains($want, '..') || str_contains($want, "\0")) {
			return '';
		}
		foreach ($bases as $base) {
			$got = self::fileInMaildir($base, $want);
			if ($got !== '') {
				return $got;
			}
		}

		return '';
	}

	private static function fileInMaildir(string $base, string $want): string
	{
		if (!str_contains($want, '/')) {
			$found = '';
			foreach (array('/new', '/cur', '/.Spam/new', '/.Spam/cur', '/.Junk/new', '/.Junk/cur') as $sub) {
				$cand = $base . $sub . '/' . $want;
				if (is_file($cand) && !is_link($cand)) {
					$found = $cand;
					break;
				}
			}
			$want = $found;
		}
		$prefix = rtrim(str_replace('\\', '/', $base), '/') . '/';
		$norm = str_replace('\\', '/', $want);
		if ($want === '' || !str_starts_with($norm, $prefix)) {
			return '';
		}
		if (is_link($want) || !is_file($want)) {
			return '';
		}
		$real = realpath($want);
		$realBase = realpath($base);
		if ($real === false || $realBase === false) {
			return '';
		}
		$real = str_replace('\\', '/', $real);
		$realBase = rtrim(str_replace('\\', '/', $realBase), '/') . '/';
		if (!str_starts_with($real, $realBase)) {
			return '';
		}

		return $real;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function parse(string $mailbox, string $raw, int $size): array
	{
		$split = self::splitMessage($raw);
		$headers = self::parseHeaders($split['header']);
		$parts = array('text' => '', 'html' => '', 'attachments' => array());
		$count = 0;
		self::walkPart($headers, $split['body'], $parts, 0, $count);
		$text = $parts['text'];
		if ($text === '' && $parts['html'] !== '') {
			$text = self::htmlToText($parts['html']);
		}
		$truncated = false;
		if (strlen($text) > self::MAX_TEXT) {
			$text = substr($text, 0, self::MAX_TEXT);
			$truncated = true;
		}
		$html = $parts['html'] !== '' ? self::sanitizeHtml($parts['html']) : '';
		if (strlen($html) > self::MAX_HTML) {
			$html = substr($html, 0, self::MAX_HTML);
			$truncated = true;
		}

		return array(
			'ok' => true,
			'mailbox' => $mailbox,
			'size' => $size,
			'truncated' => $truncated,
			'subject' => self::headerValue($headers, 'subject', '[no subject]'),
			'from' => self::headerValue($headers, 'from'),
			'to' => self::headerValue($headers, 'to'),
			'cc' => self::headerValue($headers, 'cc'),
			'bcc' => self::headerValue($headers, 'bcc'),
			'reply_to' => self::headerValue($headers, 'reply-to'),
			'date' => self::headerValue($headers, 'date'),
			'message_id' => self::headerValue($headers, 'message-id'),
			'return_path' => self::headerValue($headers, 'return-path'),
			'header_text' => self::clip($split['header'], self::MAX_HEADER),
			'headers' => self::headerList($headers),
			'text' => $text,
			'html' => $html,
			'attachments' => $parts['attachments'],
		);
	}

	/** @return array{header:string,body:string} */
	private static function splitMessage(string $raw): array
	{
		$raw = str_replace("\r\n", "\n", $raw);
		$pos = strpos($raw, "\n\n");
		if ($pos === false) {
			return array('header' => substr($raw, 0, self::MAX_HEADER), 'body' => '');
		}
		$header = substr($raw, 0, $pos);
		if (strlen($header) > self::MAX_HEADER) {
			$header = substr($header, 0, self::MAX_HEADER);
		}

		return array('header' => $header, 'body' => substr($raw, $pos + 2));
	}

	/**
	 * @return array<string,list<string>>
	 */
	private static function parseHeaders(string $header): array
	{
		$header = preg_replace("/\n[ \t]+/", ' ', $header) ?? $header;
		$out = array();
		foreach (explode("\n", $header) as $line) {
			if ($line === '' || !str_contains($line, ':')) {
				continue;
			}
			[$name, $value] = explode(':', $line, 2);
			$name = strtolower(trim($name));
			if ($name === '' || preg_match('/^[a-z0-9-]{1,64}$/', $name) !== 1) {
				continue;
			}
			$out[$name][] = self::decodeWords(trim($value));
			if (count($out) >= self::MAX_HEADERS) {
				break;
			}
		}

		return $out;
	}

	/**
	 * @param array<string,list<string>> $headers
	 */
	private static function headerValue(array $headers, string $name, string $fallback = ''): string
	{
		if (!isset($headers[$name][0]) || $headers[$name][0] === '') {
			return $fallback;
		}

		return self::clip($headers[$name][0], 2000);
	}

	/**
	 * @param array<string,list<string>> $headers
	 * @return list<array{name:string,value:string}>
	 */
	private static function headerList(array $headers): array
	{
		$out = array();
		foreach ($headers as $name => $values) {
			foreach ($values as $value) {
				$out[] = array('name' => $name, 'value' => self::clip($value, 4000));
				if (count($out) >= self::MAX_HEADERS) {
					return $out;
				}
			}
		}

		return $out;
	}

	/**
	 * @param array<string,list<string>> $headers
	 * @param array{text:string,html:string,attachments:list<array{name:string,type:string,size:int}>} $parts
	 */
	private static function walkPart(array $headers, string $body, array &$parts, int $depth, int &$count): void
	{
		if ($depth > 4 || $count >= self::MAX_PARTS) {
			return;
		}
		$count++;
		$type = strtolower(self::headerValue($headers, 'content-type', 'text/plain'));
		$disp = strtolower(self::headerValue($headers, 'content-disposition'));
		$filename = self::filename($headers);
		$isAttach = str_starts_with($disp, 'attachment') || ($filename !== '' && !str_starts_with($type, 'text/'));
		$decoded = self::decodeBody($body, self::headerValue($headers, 'content-transfer-encoding'));
		$charset = self::charset($type);

		if (str_starts_with($type, 'multipart/')) {
			$boundary = self::boundary($type);
			if ($boundary === '') {
				return;
			}
			foreach (self::splitMultipart($decoded, $boundary) as $chunk) {
				$split = self::splitMessage($chunk);
				self::walkPart(self::parseHeaders($split['header']), $split['body'], $parts, $depth + 1, $count);
			}

			return;
		}

		if ($isAttach || (!str_starts_with($type, 'text/') && !str_starts_with($type, 'multipart/'))) {
			$parts['attachments'][] = array(
				'name' => $filename !== '' ? $filename : 'attachment',
				'type' => self::clip(preg_replace('/[^a-z0-9.+\/_-]/', '', explode(';', $type)[0]) ?? 'application/octet-stream', 80),
				'size' => strlen($decoded),
			);

			return;
		}

		$text = self::toUtf8($decoded, $charset);
		if (str_starts_with($type, 'text/html')) {
			if ($parts['html'] === '') {
				$parts['html'] = $text;
			}

			return;
		}
		if ($parts['text'] === '') {
			$parts['text'] = $text;
		}
	}

	/** @return list<string> */
	private static function splitMultipart(string $body, string $boundary): array
	{
		$mark = '--' . $boundary;
		$chunks = explode($mark, $body);
		$out = array();
		foreach ($chunks as $i => $chunk) {
			if ($i === 0) {
				continue;
			}
			$chunk = ltrim($chunk, "\r\n");
			if ($chunk === '' || str_starts_with($chunk, '--')) {
				continue;
			}
			$out[] = $chunk;
			if (count($out) >= self::MAX_PARTS) {
				break;
			}
		}

		return $out;
	}

	private static function boundary(string $type): string
	{
		if (preg_match('/boundary\s*=\s*"([^"]{1,200})"/i', $type, $m) === 1
			|| preg_match('/boundary\s*=\s*([^;\s]{1,200})/i', $type, $m) === 1) {
			$b = trim($m[1], "\"' ");
			if ($b !== '' && !str_contains($b, "\n")) {
				return $b;
			}
		}

		return '';
	}

	private static function charset(string $type): string
	{
		if (preg_match('/charset\s*=\s*"?([a-z0-9._-]{1,40})"?/i', $type, $m) === 1) {
			return strtolower($m[1]);
		}

		return 'utf-8';
	}

	/**
	 * @param array<string,list<string>> $headers
	 */
	private static function filename(array $headers): string
	{
		$src = self::headerValue($headers, 'content-disposition') . '; ' . self::headerValue($headers, 'content-type');
		if (preg_match('/(?:file)?name\*?=(?:UTF-8\'\')?"?([^";\r\n]{1,180})"?/i', $src, $m) !== 1) {
			return '';
		}
		$name = basename(str_replace('\\', '/', rawurldecode(trim($m[1], "\"' "))));
		$name = preg_replace('/[^\w. ()+-]/', '_', $name) ?? '';

		return self::clip($name, 120);
	}

	private static function decodeBody(string $body, string $encoding): string
	{
		$encoding = strtolower(trim($encoding));
		if ($encoding === 'base64') {
			$got = base64_decode(preg_replace('/\s+/', '', $body) ?? '', true);

			return is_string($got) ? $got : '';
		}
		if ($encoding === 'quoted-printable') {
			return quoted_printable_decode($body);
		}

		return $body;
	}

	private static function toUtf8(string $text, string $charset): string
	{
		$charset = strtolower($charset);
		if ($charset === '' || $charset === 'utf-8' || $charset === 'utf8' || $charset === 'us-ascii') {
			return self::cleanText($text);
		}
		if (function_exists('mb_convert_encoding')) {
			$got = @mb_convert_encoding($text, 'UTF-8', $charset);
			if (is_string($got)) {
				return self::cleanText($got);
			}
		}
		if (function_exists('iconv')) {
			$got = @iconv($charset, 'UTF-8//IGNORE', $text);
			if (is_string($got)) {
				return self::cleanText($got);
			}
		}

		return self::cleanText($text);
	}

	private static function decodeWords(string $value): string
	{
		$got = preg_replace_callback('/=\?([^?]+)\?([bBqQ])\?([^?]*)\?=/', static function (array $m): string {
			$raw = $m[2] === 'B' || $m[2] === 'b'
				? (string) base64_decode($m[3], true)
				: quoted_printable_decode(str_replace('_', ' ', $m[3]));
			$utf = self::toUtf8($raw, strtolower($m[1]));

			return $utf;
		}, $value);

		return is_string($got) ? self::cleanText($got) : self::cleanText($value);
	}

	public static function htmlToText(string $html): string
	{
		$html = preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
		$html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
		$html = preg_replace('#</p>#i', "\n\n", $html) ?? $html;
		$text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return self::cleanText($text);
	}

	/**
	 * HTML that may be shown only inside a sandboxed iframe.
	 * Scripts, images, frames, forms, remote URLs and event handlers are removed.
	 */
	public static function sanitizeHtml(string $html): string
	{
		$drop = 'script|style|noscript|iframe|object|embed|form|svg|math|link|meta|base|frame|frameset|img|picture|source|video|audio|track|canvas|applet|portal';
		$html = preg_replace('#<(' . $drop . ')\b[^>]*>.*?</\1>#is', '', $html) ?? '';
		$html = preg_replace('#<(' . $drop . ')\b[^>]*/?>#is', '', $html) ?? '';
		$html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? '';
		$html = preg_replace('/\s(href|src|srcset|srcdoc|action|formaction|xlink:href|background|poster|cite|ping|longdesc|usemap|manifest|codebase|archive|profile|data)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? '';
		$html = preg_replace_callback('/\sstyle\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', static function (array $m): string {
			$v = strtolower($m[1]);
			if (str_contains($v, 'url(') || str_contains($v, 'expression') || str_contains($v, 'javascript')
				|| str_contains($v, 'import') || str_contains($v, 'behavior') || str_contains($v, 'image(')) {
				return '';
			}

			return $m[0];
		}, $html) ?? '';
		$html = preg_replace('/javascript\s*:/i', '', $html) ?? '';
		$html = preg_replace('/vbscript\s*:/i', '', $html) ?? '';
		$html = preg_replace('/data\s*:/i', '', $html) ?? '';
		$html = preg_replace('#</?(?:a|area)\b[^>]*>#i', '', $html) ?? '';

		return $html;
	}

	private static function cleanText(string $text): string
	{
		$text = str_replace("\0", '', $text);
		$text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? $text;

		return $text;
	}

	private static function clip(string $text, int $max): string
	{
		if (strlen($text) <= $max) {
			return $text;
		}

		return substr($text, 0, $max);
	}

	/** @return array{ok:false,error:string} */
	private static function fail(string $error): array
	{
		return array('ok' => false, 'error' => $error);
	}
}
