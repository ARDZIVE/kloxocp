<?php
/**
 * Advanced PHP Configure: a saved client value must survive the form reload.
 * The reload used to copy every non-empty server phpini value over the client row.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void { global $pass; $pass++; printf("  ok   %s\n", $d); }
function bad(string $d, string $x = ''): void
{
	global $fail;
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$root = dirname(__DIR__, 2) . '/kloxo';
$doc = $root . '/httpdocs';
$src = (string) file_get_contents($doc . '/driver/pserver/phpinilib.php');

putenv('KLOXO_ROOT=' . $root);
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');
include_once $doc . '/lib/html/include.php';

if (!class_exists('phpini', false)) {
	include_once $doc . '/driver/pserver/phpinilib.php';
}

if (phpini::phpiniSavedOrInherited('256M', '128M') === '256M') {
	ok('saved memory limit is kept when the server value differs');
} else {
	bad('saved memory limit is kept when the server value differs', (string) phpini::phpiniSavedOrInherited('256M', '128M'));
}

if (phpini::phpiniSavedOrInherited('off', 'on') === 'off') {
	ok('saved off flag is kept when the server flag is on');
} else {
	bad('saved off flag is kept when the server flag is on');
}

if (phpini::phpiniSavedOrInherited('', '128M') === '128M' && phpini::phpiniSavedOrInherited(null, '600') === '600') {
	ok('empty client field inherits the server value');
} else {
	bad('empty client field inherits the server value');
}

if (phpini::phpiniSavedOrInherited('', '') === '' && phpini::phpiniSavedOrInherited(null, null) === null) {
	ok('empty client and server values stay empty for the defaults');
} else {
	bad('empty client and server values stay empty for the defaults');
}

$fn = '';
if (preg_match('/function setUpInitialValues\(\)\s*\{(.*?)\n\tfunction initialValuesBasic/s', $src, $m)) {
	$fn = $m[1];
}
if ($fn !== ''
	&& str_contains($fn, 'phpiniSavedOrInherited')
	&& !str_contains($fn, '$this->phpini_flag_b->$v = $b->$v;')
	&& strpos($fn, 'phpiniSavedOrInherited') < strrpos($fn, 'initialValuesBasic')) {
	ok('reload keeps a saved client value and applies defaults only afterwards');
} else {
	bad('reload keeps a saved client value and applies defaults only afterwards');
}

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
