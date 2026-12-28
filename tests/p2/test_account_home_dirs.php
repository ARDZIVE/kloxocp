<?php
/**
 * New admin, reseller and client homes stay without kloxoscript
 * and __processed_stats. Existing folders are left in place.
 * php-cli source checks; no live account creation.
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
$init = (string) file_get_contents($repo . '/kloxo/bin/install/init-panel-db');
$web = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/web/weblib.php');
$traffic = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/web/webtrafficlib.php');
$sync = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/client/client__synclib.php');
$unix = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_client_unix.php');

$seed = '';
if (preg_match('/private function seedAdminHome\(\): void\s*\{(.*?)\n    \}/s', $init, $m)) {
	$seed = $m[1];
}
$phpinfo = '';
if (preg_match('/function createPhpInfo\(\)\s*\{(.*?)\n\tfunction /s', $web, $m)) {
	$phpinfo = $m[1];
}
$usage = '';
if (preg_match('/static function getweb_usage\(.*?\{(.*?)\n\tstatic function /s', $traffic, $m)) {
	$usage = $m[1];
}

check($seed !== '', 'init-panel-db still seeds the admin home');
check($seed !== '' && str_contains($seed, "/home/admin"),
	'admin home seed still prepares /home/admin');
check($seed !== '' && !str_contains($seed, 'kloxoscript') && !str_contains($seed, '__processed_stats'),
	'admin home seed does not create kloxoscript or __processed_stats');

check($phpinfo !== '', 'Web::createPhpInfo is present');
check($phpinfo !== '' && !str_contains($phpinfo, 'lxfile_mkdir') && !str_contains($phpinfo, 'lxfile_cp')
	&& !str_contains($phpinfo, 'phpinfo.php'),
	'createPhpInfo does not create kloxoscript');
check(str_contains($web, 'function createPhpInfo()'),
	'domain add and update can still call createPhpInfo');

check($usage !== '', 'webtraffic::getweb_usage is present');
check($usage !== '' && !str_contains($usage, 'lxfile_mkdir($processedir)'),
	'traffic collection does not create __processed_stats');
check($usage !== '' && str_contains($usage, 'is_dir($processedir)') && str_contains($usage, '$haveProcessed'),
	'an existing __processed_stats folder can still receive a large log');

check(!str_contains($sync, 'kloxoscript') && !str_contains($sync, '__processed_stats'),
	'client create does not add those folders');
check(!str_contains($unix, 'kloxoscript') && !str_contains($unix, '__processed_stats'),
	'Unix account ensure does not add those folders');

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
