<?php
/**
 * Domain Defaults is gone. Its only field, Remove Processed Logs, belonged
 * to the old AWStats run. Visitor Stats does not use that flag.
 * Source checks (php-cli).
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$http = $root . '/kloxo/httpdocs';
$fail = 0;

function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

check(!is_file($http . '/lib/domain/domaindefault.php'), 'domaindefault.php removed');
check(!is_file($http . '/theme/icon/collage/domaindefault_updateform_update.gif'), 'domaindefault collage icon removed');

$scan = [
	$http . '/lib/define.php',
	$http . '/lib/client/clientlib.php',
	$http . '/lib/domain/domainlib.php',
	$http . '/theme/skin/simplicity/default/menu.php',
	$http . '/lang/en-us/desclib.php',
	$http . '/lang/en-us/messagelib.php',
	$http . '/theme/js/atlas-home.js',
	$http . '/theme/js/atlas-icons.js',
];
foreach ($scan as $path) {
	$src = is_file($path) ? (string) file_get_contents($path) : '';
	check($src !== '' && !preg_match('/domaindefault|Client Processing Logs|domain_defaults/i', $src),
		basename($path) . ' has no Domain Defaults');
}

$client = (string) file_get_contents($http . '/lib/client/clientlib.php');
check(!str_contains($client, 'o=domaindefault'), 'client Home has no Domain Defaults tile');
check(str_contains($client, 'sa=default_domain'), 'client Home still has Default Domain');

$menu = (string) file_get_contents($http . '/theme/skin/simplicity/default/menu.php');
check(!str_contains($menu, 'domaindefault'), 'Other menu has no Domain Defaults');
check(str_contains($menu, 'sa=default_domain'), 'Task menu still has Default Domain');
check(str_contains($menu, 'c=ftpsession'), 'Other menu still has FTP Sessions');

$domainAdd = (string) file_get_contents($http . '/lib/domain/domainlib.php');
check(!str_contains($domainAdd, "getObject('domaindefault')"), 'Add Domain no longer copies Domain Defaults');

$lxlib = (string) file_get_contents($http . '/lib/php/lxlib.php');
check(str_contains($lxlib, "'domaindefault' => true"), 'typed Domain Defaults URL is refused');
check(!str_contains($lxlib, 'Client Processing Logs'), 'tab labels no longer say Client Processing Logs');

putenv('KLOXO_ROOT=' . $root . '/kloxo');
$_SERVER['DOCUMENT_ROOT'] = $http;
chdir($http);
include_once $http . '/lib/html/include.php';
check(!class_exists('domaindefault'), 'domaindefault class is gone');
$cli = new Client(null, 'localhost', 'admin');
$cli->nname = 'admin';
$typed = '';
try {
	$cli->getObject('domaindefault');
} catch (Throwable $e) {
	$typed = $e->getMessage();
}
check($typed === 'This page has been removed.', 'typed-in Domain Defaults URL refuses with a plain message');

exit($fail === 0 ? 0 : 1);
