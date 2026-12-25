<?php
declare(strict_types=1);

/**
 * Session CSRF helpers. A request that loaded the session before the token was
 * stored must not write the file back without it, and a stale page must come
 * back to the panel instead of a blank error.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

/**
 * Keep the on-disk CSRF token when this request's copy would drop or replace it.
 * A torn read (invalid JSON) with no token in memory must not replace the file.
 *
 * @param array<string, mixed> $memory
 * @return array<string, mixed>|null  null means do not write
 */
function kloxo_session_keep_csrf(?string $diskRaw, array $memory): ?array
{
	$memTok = '';
	if (isset($memory['ssession_vars']) && is_array($memory['ssession_vars'])
		&& isset($memory['ssession_vars']['__tmp_csrf_token'])
		&& is_string($memory['ssession_vars']['__tmp_csrf_token'])) {
		$memTok = $memory['ssession_vars']['__tmp_csrf_token'];
	}

	if ($diskRaw === null || $diskRaw === '') {
		return $memory;
	}

	$disk = json_decode($diskRaw, true);
	if (!is_array($disk)) {
		return $memTok === '' ? null : $memory;
	}

	$diskTok = '';
	if (isset($disk['ssession_vars']) && is_array($disk['ssession_vars'])
		&& isset($disk['ssession_vars']['__tmp_csrf_token'])
		&& is_string($disk['ssession_vars']['__tmp_csrf_token'])) {
		$diskTok = $disk['ssession_vars']['__tmp_csrf_token'];
	}
	if ($diskTok === '') {
		return $memory;
	}

	if (!isset($memory['ssession_vars']) || !is_array($memory['ssession_vars'])) {
		$memory['ssession_vars'] = array();
	}
	$memory['ssession_vars']['__tmp_csrf_token'] = $diskTok;

	return $memory;
}

/**
 * File Manager download is a read. The row link is GET
 * frm_action=update&frm_subaction=download so the browser can save the
 * attachment. Every other GET update, add, or delete stays refused.
 */
function kloxo_csrf_allows_get_download(string $action, string $subaction): bool
{
	return strtolower($action) === 'update' && strtolower($subaction) === 'download';
}

/**
 * Same-host path to reopen after a stale form post. Falls back to the panel home.
 * The token is never copied into the URL.
 */
function kloxo_csrf_return_url(string $referer, string $host): string
{
	$fallback = '/display.php?frm_action=show&frm_smessage=page_token_expired';
	$parts = parse_url($referer);
	if (!is_array($parts) || empty($parts['host']) || empty($parts['path']) || !is_string($parts['path'])) {
		return $fallback;
	}

	$refHost = strtolower((string) $parts['host']);
	$thisHost = strtolower((string) preg_replace('/:\d+$/', '', $host));
	if ($refHost === '' || $thisHost === '' || $refHost !== $thisHost) {
		return $fallback;
	}

	$path = $parts['path'];
	if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\') || str_contains($path, "\n")) {
		return $fallback;
	}

	$q = array();
	if (!empty($parts['query']) && is_string($parts['query'])) {
		parse_str($parts['query'], $q);
	}
	unset($q['frm_token'], $q['frm_emessage'], $q['frm_smessage'], $q['frm_m_emessage_data'], $q['frm_m_smessage_data']);
	$qs = http_build_query($q);
	$url = $path . ($qs !== '' ? '?' . $qs : '');
	$sep = str_contains($url, '?') ? '&' : '?';

	return $url . $sep . 'frm_smessage=page_token_expired';
}
