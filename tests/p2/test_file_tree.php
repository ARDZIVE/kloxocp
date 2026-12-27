<?php
declare(strict_types=1);

/**
 * File Manager folder tree: paths and folder-only filtering.
 */

$root = dirname(__DIR__, 2);
require $root . '/kloxo/httpdocs/lib/php/kloxo_filetree.php';

$fail = 0;
$ok = 0;

function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

echo "== path\n";
check(KloxoFileTree::safePath('/') === '/', 'the account root is accepted');
check(KloxoFileTree::safePath('/public_html/css') === '/public_html/css', 'a nested folder path is accepted');
check(KloxoFileTree::safePath('/public_html/../etc') === null, 'dot-dot is rejected');
check(KloxoFileTree::safePath('public_html') === null, 'a relative path is rejected');
check(KloxoFileTree::safePath('/public_html/./css') === null, 'a dot segment is rejected');
check(KloxoFileTree::childPath('/public_html', 'css') === '/public_html/css', 'a child folder path is joined');
check(KloxoFileTree::childPath('/', 'public_html') === '/public_html', 'a child of the root is joined');
check(KloxoFileTree::childPath('/public_html', '../etc') === null, 'a child name cannot climb out');

echo "== folders only\n";
$rows = KloxoFileTree::foldersFromStat(array(
	array('name' => '/home/bob/public_html', 'ttype' => 'directory'),
	array('name' => '/home/bob/index.php', 'ttype' => 'file'),
	array('name' => '/home/bob/notes.docx', 'ttype' => 'file'),
	array('name' => '/home/bob/linked', 'ttype' => 'dirlink'),
	array('name' => '/home/bob/.cache', 'ttype' => 'directory'),
	array('name' => '/home/bob/readme.txt', 'ttype' => 'file'),
), '/', false);
$names = array_column($rows, 'name');
check($names === array('linked', 'public_html'), 'the tree keeps folders and drops files and hidden folders');
check(($rows[1]['path'] ?? '') === '/public_html', 'a folder path is the panel path');

$shown = KloxoFileTree::foldersFromStat(array(
	array('name' => '/home/bob/.cache', 'ttype' => 'directory'),
	array('name' => '/home/bob/index.php', 'ttype' => 'file'),
), '/', true);
check(array_column($shown, 'name') === array('.cache'), 'Hidden shows a dot folder and still drops files');

$tmp = sys_get_temp_dir() . '/kloxo-tree-' . getmypid();
@mkdir($tmp . '/docs', 0700, true);
@mkdir($tmp . '/img', 0700, true);
file_put_contents($tmp . '/index.html', 'x');
check(KloxoFileTree::insideRoot($tmp, $tmp . '/docs'), 'a folder inside the account root is accepted');
check(!KloxoFileTree::insideRoot($tmp, sys_get_temp_dir()), 'a folder outside the account root is refused');
@unlink($tmp . '/index.html');
@rmdir($tmp . '/docs');
@rmdir($tmp . '/img');
@rmdir($tmp);

$js = (string) file_get_contents($root . '/kloxo/httpdocs/theme/js/atlas-files.js');
$css = (string) file_get_contents($root . '/kloxo/httpdocs/theme/css/atlas-files.css');
$php = (string) file_get_contents($root . '/kloxo/httpdocs/theme/lbin/file-tree.php');
check(str_contains($js, 'function buildTree') && str_contains($js, 'fm-tree') && str_contains($css, '.fm-tree'), 'the File Manager list mounts a folder tree');
check(str_contains($php, "ttype'] ?? '')") || str_contains($php, 'foldersFromStat'), 'the tree endpoint asks for folders only');
check(str_contains($php, 'isPanelFileManager'), 'the tree endpoint stays on the panel File Manager');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
