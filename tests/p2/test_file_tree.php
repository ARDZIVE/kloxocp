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
	array('name' => '/home/bob/.trash', 'ttype' => 'directory'),
	array('name' => '/home/bob/readme.txt', 'ttype' => 'file'),
), '/', false);
$names = array_column($rows, 'name');
check($names === array('linked', 'public_html'), 'the tree keeps folders and drops files and hidden folders');
check(!KloxoFileTree::visibleName('.trash', true) && !KloxoFileTree::visibleName('.trash', false), 'the tree hides the trash storage folder');
check(($rows[1]['path'] ?? '') === '/public_html', 'a folder path is the panel path');

$shown = KloxoFileTree::foldersFromStat(array(
	array('name' => '/home/bob/.cache', 'ttype' => 'directory'),
	array('name' => '/home/bob/.trash', 'ttype' => 'directory'),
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
$ht = (string) file_get_contents($root . '/kloxo/httpdocs/theme/js/headless-tree/headless-tree.js');
$lic = (string) file_get_contents($root . '/kloxo/httpdocs/theme/js/headless-tree/LICENSE.txt');
$html = (string) file_get_contents($root . '/kloxo/httpdocs/theme/htmllib.php');
$notice = (string) file_get_contents($root . '/NOTICE');
check(str_contains($js, 'function buildTree') && str_contains($js, 'fm-tree') && str_contains($css, '.fm-tree') && !str_contains($js, "fm-tree-h', 'Folders'") && !str_contains($css, '.fm-tree-h {'), 'the File Manager list mounts a folder tree');
check(str_contains($js, 'function makeTreeJump') && str_contains($js, 'Collapse All') && str_contains($js, 'fm-tree-jump') && str_contains($css, '.fm-tree-jump') && str_contains($css, 'house.svg'), 'the folder sidebar has a path field, Go and Collapse All');
check(str_contains($js, 'function holdTree') && str_contains($js, 'liveTree.sync') && str_contains($js, 'rowsById') && !str_contains($js, 'Loading folders'), 'folder navigation keeps the loaded tree instead of rebuilding it');
check(str_contains($js, 'reloadDir(current)') && str_contains($js, 'treeReload = false'), 'a changed listing reloads the open folder in the tree');
check(str_contains($js, 'folderOpen') && str_contains($js, 'fm-ic-open') && str_contains($js, 'fm-tree-open') && str_contains($css, 'fm-ic-shut') && str_contains($css, 'border-left: 1px dotted') && str_contains($js, 'aria-expanded') && str_contains($js, 'M5.4 3.2 11.2 8 5.4 12.8') && str_contains($css, 'rotate(90deg)'), 'the folder tree shows a closed folder, an open folder, and a chevron that points right when shut and down when open');
check(str_contains($css, 'html body.atlas .fm button.fm-tree-x') && str_contains($css, 'border: 0 !important'), 'tree chevron buttons have no border');
check(str_contains($js, 'HeadlessTree') && str_contains($js, 'createTree') && str_contains($js, 'asyncDataLoaderFeature') && str_contains($js, 'getChildrenWithData'), 'the folder tree is rendered with Headless Tree');
check(str_contains($ht, 'Headless Tree 1.8.1') && str_contains($ht, 'global.HeadlessTree') && str_contains($ht, 'createTree'), 'Headless Tree 1.8.1 is bundled as a local script');
check(str_contains($lic, 'MIT License') && str_contains($lic, 'Lukas Bach'), 'the Headless Tree MIT licence is bundled');
check(str_contains($html, 'headless-tree.js') && strpos($html, 'headless-tree.js') < strpos($html, 'atlas-files.js'), 'Headless Tree loads before the File Manager script');
check(str_contains($notice, 'Headless Tree 1.8.1') && str_contains($notice, 'MIT'), 'NOTICE credits Headless Tree');
check(str_contains($php, "ttype'] ?? '')") || str_contains($php, 'foldersFromStat'), 'the tree endpoint asks for folders only');
check(str_contains($php, 'isPanelFileManager'), 'the tree endpoint stays on the panel File Manager');
check(str_contains($php, 'childObject'), 'the tree endpoint opens a single object that has no name in the URL');
check(!str_contains($php, "\$name === '' || strlen(\$name)"), 'a missing object name is not rejected before the walk');

echo "== single object path\n";
$leaf = new class {
	public string $nname = 'tree.test';
};
$parent = new class($leaf) {
	public object $leaf;
	public function __construct(object $leaf) { $this->leaf = $leaf; }
	public function isSingleObject(string $class): bool { return $class === 'web'; }
	public function getObject(string $class): object { return $this->leaf; }
	public function getFromList(string $class, string $name): object
	{
		$o = new stdClass();
		$o->nname = $name;
		return $o;
	}
};
$opened = KloxoFileTree::childObject($parent, 'web', '');
check(is_object($opened) && ($opened->nname ?? '') === 'tree.test', 'an empty name opens the single web object');
$listed = KloxoFileTree::childObject($parent, 'ffile', '/');
check(is_object($listed) && ($listed->nname ?? '') === '/', 'a named file manager step still uses the list');
$root = KloxoFileTree::childObject($parent, 'ffile', '');
check(is_object($root) && ($root->nname ?? '') === '/', 'an empty file manager name opens the localhost root');
check(KloxoFileTree::childObject($parent, 'domain', '') === null, 'an empty name is refused when the child is not a single object');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
