<?php
/**
 * LxGuard, Host Deny, and their lists are gone.
 * They scanned old log paths and wrote /etc/hosts.deny.
 * Source checks only (php-cli).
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

$gone = [
	$http . '/driver/pserver/lxguardlib.php',
	$http . '/driver/pserver/lxguardhitlib.php',
	$http . '/driver/pserver/lxguardwhitelistlib.php',
	$http . '/driver/pserver/lxguard__synclib.php',
	$http . '/driver/pserver/lxguardwhitelist__synclib.php',
	$http . '/driver/pserver/hostdenylib.php',
	$http . '/driver/pserver/hostdeny__linuxlib.php',
	$http . '/lib/html/lxguardincludelib.php',
	$root . '/kloxo/bin/common/lxguard.php',
	$root . '/kloxo/bin/fix/fix-lxguardhit-db.php',
	$root . '/kloxo/pscript/fixlxguard',
	$root . '/kloxo/pscript/fix-lxguardhit-db',
	$http . '/theme/icon/collage/lxguard_list.gif',
	$http . '/theme/icon/collage/lxguard_updateform_remove.gif',
	$http . '/theme/icon/collage/lxguard_updateform_whitelist.gif',
	$http . '/theme/icon/collage/lxguardhitdisplay_currentip_flag_v_null.gif',
	$http . '/theme/icon/collage/lxguardhitdisplay_list.gif',
	$http . '/theme/icon/collage/lxguardwhitelist_list.gif',
	$http . '/theme/icon/collage/rawlxguardhit_list.gif',
	$http . '/theme/icon/collage/hostdeny_addform.gif',
	$http . '/theme/icon/collage/hostdeny_list.gif',
];
foreach ($gone as $path) {
	check(!is_file($path), basename($path) . ' removed');
}

$scan = [
	$http . '/lib/html/lib.php',
	$http . '/lib/html/definecore.php',
	$http . '/lib/html/driver_definecore.php',
	$http . '/lib/client/clientbaselib.php',
	$http . '/driver/pserver/pserverlib.php',
	$http . '/driver/pserver/pservercorelib.php',
	$http . '/theme/coredisplaylib.php',
	$http . '/theme/skin/simplicity/default/menu.php',
	$http . '/theme/js/atlas-home.js',
	$http . '/theme/js/atlas-icons.js',
	$root . '/kloxo/bin/sisinfoc.php',
	$root . '/kloxo/bin/scavenge.php',
	$root . '/kloxo/file/driver/common.inc',
	$root . '/kloxo/file/driver/linux.inc',
	$root . '/kloxo/bin/install/init-panel-db',
	$http . '/lib/linuxproglib.php',
];
foreach ($scan as $path) {
	$src = is_file($path) ? (string) file_get_contents($path) : '';
	check($src !== '' && !preg_match('/lxguard|hostdeny|hosts\\.deny/i', $src), basename($path) . ' has no LxGuard/Host Deny');
}

$lib = (string) file_get_contents($http . '/lib/html/lib.php');
check(!str_contains($lib, 'function lxguard_main'), 'lib.php no longer scans logs for LxGuard');
check(!str_contains($lib, 'remove_host_deny') && !str_contains($lib, 'hosts.deny'), 'update cleanup no longer truncates hosts.deny');
check(!str_contains((string) file_get_contents($http . '/lib/linuxproglib.php'), 'function remove_host_deny'), 'remove_host_deny is gone');

$sis = (string) file_get_contents($root . '/kloxo/bin/sisinfoc.php');
check(!str_contains($sis, 'lxguard_main'), 'sisinfoc no longer runs the LxGuard scanner');

$menu = (string) file_get_contents($http . '/theme/skin/simplicity/default/menu.php');
check(!str_contains($menu, 'o=lxguard') && !str_contains($menu, 'c=hostdeny'), 'Security menu has no LxGuard or Host Deny');
check(str_contains($menu, 'o=ufwfirewall') && str_contains($menu, 'o=fail2ban'), 'Security menu still has UFW and Fail2Ban');

$ps = (string) file_get_contents($http . '/driver/pserver/pserverlib.php');
check(!str_contains($ps, 'a=show&o=lxguard') && !str_contains($ps, 'a=list&c=hostdeny'), 'server Security tiles have no LxGuard or Host Deny');

putenv('KLOXO_ROOT=' . $root . '/kloxo');
$_SERVER['DOCUMENT_ROOT'] = $http;
chdir($http);
include_once $http . '/lib/html/include.php';
$p = new pserver(null, 'localhost', 'localhost');
$p->nname = 'localhost';
$typed = '';
try {
	$p->getObject('lxguard');
} catch (Throwable $e) {
	$typed = $e->getMessage();
}
check($typed === 'This page has been removed.', 'typed-in LxGuard URL refuses with a plain message');
$typedHost = '';
try {
	$p->getList('hostdeny');
} catch (Throwable $e) {
	$typedHost = $e->getMessage();
}
check($typedHost === 'This page has been removed.', 'typed-in Host Deny URL refuses with a plain message');
check(function_exists('kloxo_refuse_removed_page'), 'removed-page guard is loaded');
$lxlib = (string) file_get_contents($http . '/lib/php/lxlib.php');
check(str_contains($lxlib, 'function kloxo_refuse_removed_page')
	&& !str_contains($lxlib, 'function kloxo_url_has_lxguard')
	&& !str_contains($lxlib, "return 'LxGuard'"), 'lxlib refuses leftover LxGuard/Host Deny URLs and has no LxGuard tab helper');

exit($fail === 0 ? 0 : 1);
