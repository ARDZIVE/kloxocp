<?php
declare(strict_types=1);

/**
 * File Manager Zip: archives go in __zip/, ZipArchive write, no path escape.
 */

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs/';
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

if (!class_exists('lxException', false)) {
	class lxException extends Exception
	{
		public function __construct($m, $v = '', $d = '')
		{
			parent::__construct(is_string($m) ? $m : 'err');
		}
	}
}
if (!function_exists('expand_real_root')) {
	function expand_real_root($p)
	{
		return $p;
	}
}
if (!function_exists('new_process_cmd')) {
	function new_process_cmd($u, $d, $c)
	{
		return 127;
	}
}
if (!function_exists('lxfile_generic_chown')) {
	function lxfile_generic_chown($f, $m)
	{
	}
}
if (!function_exists('lxfile_generic_chmod')) {
	function lxfile_generic_chmod($f, $m)
	{
	}
}

$login = new class {
	public function getThrow($k)
	{
		return (string) $k;
	}
};

if (!class_exists('ffile__common', false)) {
	include $root . 'driver/pserver/ffile__commonlib.php';
}

echo "== names\n";
$one = ffile__common::zipArchiveBasename(array('w2.mesrob.com'));
check((bool) preg_match('/^w2\.mesrob\.com-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $one), 'one folder becomes name-timestamp.zip');
$many = ffile__common::zipArchiveBasename(array('a', 'b'));
check((bool) preg_match('/^Archive-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $many), 'several items become Archive-timestamp.zip');
check(ffile__common::zipSafeBasename('w2.mesrob.com-2026-12-15-201613.zip') === 'w2.mesrob.com-2026-12-15-201613.zip', 'safe basename keeps a dated zip');
check(ffile__common::zipSafeBasename('../x.zip') === 'x.zip' && ffile__common::zipSafeBasename('nope') === '', 'safe basename is a zip basename only');
check(ffile__common::zipArchiveBasename(array('hello world')) !== '' && !str_contains(ffile__common::zipArchiveBasename(array('hello world')), ' '), 'spaces in names become underscores');

echo "== write\n";
if (!class_exists('ZipArchive')) {
	echo "  skip zip write (no ZipArchive)\n";
} else {
	$dir = sys_get_temp_dir() . '/kloxo-zip-' . bin2hex(random_bytes(4));
	mkdir($dir, 0700);
	file_put_contents($dir . '/hello.txt', 'hi');
	mkdir($dir . '/sub', 0700);
	file_put_contents($dir . '/sub/a.txt', 'a');
	$aux = new ffile__common();
	$aux->main = (object) array(
		'fullpath' => $dir,
		'zip_file_list' => array('hello.txt', 'sub'),
		'zip_file_f' => 'hello-test.zip',
		'__username_o' => '',
	);
	$dest = $aux->zipFile();
	$zipDir = $dir . '/__zip';
	check(is_string($dest) && is_file($dest) && basename($dest) === 'hello-test.zip'
		&& dirname($dest) === $zipDir && is_dir($zipDir), 'zipFile writes the named archive into __zip/');
	check(!is_file($dir . '/hello-test.zip'), 'the zip is not left in the parent folder');
	$z = new ZipArchive();
	$opened = $z->open($dest) === true;
	check($opened && $z->locateName('hello.txt') !== false && $z->locateName('sub/a.txt') !== false, 'archive contains the selected files');
	if ($opened) {
		$z->close();
	}

	$aux->main->zip_file_list = array('..', '../etc');
	$threw = false;
	try {
		$aux->zipFile();
	} catch (lxException $e) {
		$threw = $e->getMessage() === 'please_select_an_entry';
	}
	check($threw, 'parent paths are dropped so zip stays in this folder');

	$aux->main->zip_file_list = array('hello.txt');
	$aux->main->zip_file_f = 'hello-test.zip';
	$dest2 = $aux->zipFile();
	check(is_file($dest2) && basename($dest2) !== 'hello-test.zip' && str_contains(basename($dest2), 'hello.txt'), 'an existing zip name gets a new timestamped file');

	$rm = static function (string $p) use (&$rm): void {
		if (is_dir($p) && !is_link($p)) {
			foreach (scandir($p) ?: array() as $e) {
				if ($e === '.' || $e === '..') {
					continue;
				}
				$rm($p . '/' . $e);
			}
			@rmdir($p);
			return;
		}
		@unlink($p);
	};
	$rm($dir);
}

$ff = (string) file_get_contents($root . 'driver/pserver/ffilelib.php');
$js = (string) file_get_contents($root . 'theme/js/atlas-files.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-files.css');
$msg = (string) file_get_contents($root . 'lang/en-us/messagelib.php');
echo "== listing\n";
check(str_contains($ff, 'frm_smessage=file_zipped') && str_contains($ff, 'zipFolderNname') && str_contains($ff, 'zippedDownload'), 'Zip redirects into the __zip folder');
check(str_contains($js, 'fm-zip-ready') && str_contains($js, 'Zipped files') && str_contains($js, 'fm-new'), 'Atlas labels __zip as Zipped files and shows Download');
check(str_contains($css, 'fm-zip-ready') && str_contains($css, 'fm-row.fm-new'), 'new zip row and banner have styles');
check(str_contains($msg, 'file_zipped') && str_contains($msg, 'Saved in __zip'), 'toast names the __zip folder');
check(ffile__common::zipFolderNname('/') === '/__zip' && ffile__common::zipFolderNname('/w2.mesrob.com') === '/w2.mesrob.com/__zip' && ffile__common::zipStoreDir('/home/mesrob') === '/home/mesrob/__zip', '__zip path is the current folder plus __zip');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
