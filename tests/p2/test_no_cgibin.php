<?php
/**
 * New sites do not get a cgi-bin folder. Existing folders are left alone.
 * php-cli source checks; no live domain add.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $cond, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($cond) {
		$pass++;
		printf("  ok   %s\n", $d);
		return;
	}
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$repo = dirname(__DIR__, 2);
$web = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/web/weblib.php');
$driver = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/web/web__lib.php');
$cleanup = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/html/lib.php');

$create = '';
if (preg_match('/function createDir\(\)\s*\{(.*?)\n\tfunction /s', $web, $m)) {
	$create = $m[1];
}

check($create !== '', 'Web::createDir is present');
check($create !== '' && str_contains($create, 'lxfile_mkdir($user_home)'),
	'createDir still creates the site document root');
check($create !== '' && !str_contains($create, 'cgi-bin') && !str_contains($create, 'cgi_path'),
	'createDir does not create a cgi-bin folder');
check(str_contains($driver, '$this->main->createDir()'),
	'adding a site still prepares the document root through createDir');
check(str_contains($cleanup, 'if (lxfile_exists("{$cdir}/{$docroot}/cgi-bin"))'),
	'cleanup still touches cgi-bin only when that folder already exists');

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
