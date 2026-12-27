<?php

declare(strict_types=1);

/**
 * Folder tree for the File Manager sidebar.
 *
 *   GET frm_o_o[...]   the same object path as the File Manager page
 *   GET dir=/path      panel folder to list; default /
 *
 * Returns only folders the signed-in account may open. Files are omitted.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filetree.php';
include_once 'lib/php/coreffilelib.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=UTF-8');

/** @return never */
function kloxo_file_tree_out(array $data, int $code = 200): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	kloxo_file_tree_out(array('ok' => false, 'error' => 'method'), 405);
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_file_tree_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

global $login, $ghtml, $gbl;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_file_tree_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

$raw = $_GET['frm_o_o'] ?? null;
if (!is_array($raw) || $raw === array() || count($raw) > 8) {
	kloxo_file_tree_out(array('ok' => false, 'error' => 'bad request'), 400);
}

$object = $login;
$lastClass = '';
foreach ($raw as $step) {
	if (!is_array($step)) {
		kloxo_file_tree_out(array('ok' => false, 'error' => 'bad request'), 400);
	}
	$class = isset($step['class']) && is_string($step['class']) ? strtolower($step['class']) : '';
	$name = isset($step['nname']) && is_string($step['nname']) ? $step['nname'] : '';
	if ($class === '' || !preg_match('/^[a-z][a-z0-9_]{0,40}$/', $class) || $name === '' || strlen($name) > 1024 || str_contains($name, "\0") || str_contains($name, '..')) {
		kloxo_file_tree_out(array('ok' => false, 'error' => 'bad request'), 400);
	}
	try {
		$next = $object->getFromList($class, $name);
	} catch (Throwable $e) {
		kloxo_file_tree_out(array('ok' => false, 'error' => 'forbidden'), 403);
	}
	if (!is_object($next)) {
		kloxo_file_tree_out(array('ok' => false, 'error' => 'forbidden'), 403);
	}
	$object = $next;
	$lastClass = $class;
}

if ($lastClass !== 'ffile' || !method_exists($object, 'isPanelFileManager') || !$object->isPanelFileManager()) {
	kloxo_file_tree_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

$dirRaw = isset($_GET['dir']) && is_string($_GET['dir']) ? $_GET['dir'] : '/';
$dir = KloxoFileTree::safePath($dirRaw);
if ($dir === null) {
	kloxo_file_tree_out(array('ok' => false, 'error' => 'bad request'), 400);
}

$root = isset($object->root) ? (string) $object->root : '';
$full = $dir === '/' ? $root : rtrim($root, '/') . $dir;
if ($root === '') {
	kloxo_file_tree_out(array('ok' => true, 'path' => $dir, 'folders' => array()));
}
// The panel user often cannot see the account home. A local realpath is used
// only when the path is visible; otherwise the backend listing enforces the root.
if ((is_dir($root) || is_link($root)) && (file_exists($full) || is_link($full))
	&& !KloxoFileTree::insideRoot($root, $full)) {
	kloxo_file_tree_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

$user = isset($object->__username_o) ? $object->__username_o : null;
$list = null;
try {
	$list = rl_exec_get(
		$object->__masterserver ?? null,
		$object->__readserver ?? null,
		array('coreFfile', 'get_full_stat'),
		array($user, $root, $full, false)
	);
} catch (Throwable $e) {
	try {
		$list = coreFfile::get_full_stat($user, $root, $full, false);
	} catch (Throwable $e2) {
		$list = null;
	}
}
if (!is_array($list)) {
	kloxo_file_tree_out(array('ok' => true, 'path' => $dir, 'folders' => array()));
}

$showDot = false;
if (is_object($gbl) && method_exists($gbl, 'getSessionV')) {
	try {
		$dot = $gbl->getSessionV('frm_show_dot');
		$showDot = function_exists('isOn') ? (bool) isOn($dot) : ($dot === 'on' || $dot === true || $dot === 1 || $dot === '1');
	} catch (Throwable $e) {
		$showDot = false;
	}
}

$folders = array();
foreach (KloxoFileTree::foldersFromStat($list, $dir, $showDot) as $folder) {
	$href = '';
	if (is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
		try {
			$href = (string) $ghtml->getFullUrl('a=show&l[class]=ffile&l[nname]=' . $folder['path']);
		} catch (Throwable $e) {
			$href = '';
		}
	}
	$folders[] = array(
		'name' => $folder['name'],
		'path' => $folder['path'],
		'href' => $href,
	);
}

kloxo_file_tree_out(array('ok' => true, 'path' => $dir, 'folders' => $folders));
