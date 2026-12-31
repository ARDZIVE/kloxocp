<?php

declare(strict_types=1);

/**
 * Inline image for the File Manager Thumbnail page and image view.
 *
 *   GET frm_o_o[...]   the same object path as the File Manager page
 *
 * The file is read the same way File Manager reads it. Only a raster image
 * the signed-in account may open is returned.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filepreview.php';
include_once 'lib/php/kloxo_filegator.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; sandbox");

/** @return never */
function kloxo_file_preview_fail(int $code): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: text/plain; charset=UTF-8');
	echo 'preview unavailable';
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	kloxo_file_preview_fail(405);
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_file_preview_fail(403);
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_file_preview_fail(403);
}

if (isset($_GET['path']) && is_string($_GET['path'])) {
	$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
	$scope = KloxoFilegator::loadScope($sessionId);
	if ($scope === null) {
		kloxo_file_preview_fail(403);
	}
	$info = null;
	try {
		$info = rl_exec_get(
			null,
			'localhost',
			array('KloxoFilePreview', 'scopedImage'),
			array($scope['home'], $_GET['path']),
			false
		);
	} catch (Throwable $e) {
		$info = null;
	}
	if (!is_array($info) || empty($info['ok']) || !isset($info['bytes'], $info['mime']) || !is_string($info['bytes']) || !is_string($info['mime'])) {
		$info = KloxoFilePreview::scopedImage($scope['home'], $_GET['path']);
	}
	if (!is_array($info) || empty($info['ok']) || !isset($info['bytes'], $info['mime']) || !is_string($info['bytes']) || !is_string($info['mime'])) {
		kloxo_file_preview_fail(415);
	}
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	header('Content-Type: ' . $info['mime']);
	header('Content-Length: ' . (string) strlen($info['bytes']));
	header('Content-Disposition: inline; filename="' . str_replace(array('"', "\r", "\n"), '', (string) ($info['name'] ?? 'image')) . '"');
	if ($info['mime'] === 'image/svg+xml') {
		header("Content-Security-Policy: default-src 'none'; sandbox");
	}
	echo $info['bytes'];
	exit;
}

$raw = $_GET['frm_o_o'] ?? null;
if (!is_array($raw) || $raw === array() || count($raw) > 8) {
	kloxo_file_preview_fail(400);
}

$object = $login;
$lastClass = '';
foreach ($raw as $step) {
	if (!is_array($step)) {
		kloxo_file_preview_fail(400);
	}
	$class = isset($step['class']) && is_string($step['class']) ? strtolower($step['class']) : '';
	$name = isset($step['nname']) && is_string($step['nname']) ? $step['nname'] : '';
	if ($class === '' || !preg_match('/^[a-z][a-z0-9_]{0,40}$/', $class) || strlen($name) > 1024 || str_contains($name, "\0") || str_contains($name, '..')) {
		kloxo_file_preview_fail(400);
	}
	if (!class_exists('KloxoFileTree', false)) {
		include_once 'lib/php/kloxo_filetree.php';
	}
	$next = class_exists('KloxoFileTree', false) ? KloxoFileTree::childObject($object, $class, $name) : null;
	if (!is_object($next)) {
		kloxo_file_preview_fail(403);
	}
	$object = $next;
	$lastClass = $class;
}

if ($lastClass !== 'ffile' || !method_exists($object, 'isPanelFileManager') || !$object->isPanelFileManager()) {
	kloxo_file_preview_fail(403);
}

$rawName = '';
$lastStep = $raw[array_key_last($raw)] ?? null;
if (is_array($lastStep) && isset($lastStep['nname']) && is_string($lastStep['nname'])) {
	$rawName = $lastStep['nname'];
}
$path = KloxoFilePreview::safePanelPath($rawName);
if ($path === null || KloxoFilePreview::safePanelPath(isset($object->nname) ? (string) $object->nname : '') !== $path) {
	kloxo_file_preview_fail(415);
}
$root = isset($object->root) ? (string) $object->root : '';
$full = method_exists($object, 'getFullPath') ? (string) $object->getFullPath() : '';
$rootReal = $root !== '' ? realpath($root) : false;
$fullReal = $full !== '' ? realpath($full) : false;
if (is_string($rootReal) && is_string($fullReal)
	&& !str_starts_with($fullReal, rtrim($rootReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
	kloxo_file_preview_fail(403);
}

$size = isset($object->size) && is_numeric($object->size) ? (int) $object->size : 0;
if ($size > KloxoFilePreview::MAX_BYTES) {
	kloxo_file_preview_fail(413);
}

$bytes = '';
try {
	if (method_exists($object, 'getContent')) {
		$object->getContent();
	}
	if (isset($object->image_content) && is_string($object->image_content)) {
		$bytes = $object->image_content;
	}
} catch (Throwable $e) {
	kloxo_file_preview_fail(404);
}

if ($bytes === '' || strlen($bytes) > KloxoFilePreview::MAX_BYTES) {
	kloxo_file_preview_fail(404);
}
$mime = KloxoFilePreview::mimeOf($bytes);
if ($mime === null) {
	kloxo_file_preview_fail(415);
}

while (ob_get_level() > 0) {
	@ob_end_clean();
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) strlen($bytes));
header('Content-Disposition: inline; filename="' . str_replace(array('"', "\r", "\n"), '', basename($path)) . '"');
echo $bytes;
exit;
