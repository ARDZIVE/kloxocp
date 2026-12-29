<?php
/**
 * Stats page protection and stats.<domain> are gone.
 * In-panel Visitor Stats replaced AWStats. The old stats vhost pointed at
 * AWStats and fcgiwrap, which the installer does not install, and the
 * password form wrote an htpasswd file for that page.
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

$gone = [
	$root . '/kloxo/file/nginx/conf/globals/stats_awstats.conf',
	$root . '/kloxo/file/nginx/conf/globals/stats_webalizer.conf',
	$root . '/kloxo/file/nginx/conf/globals/stats_none.conf',
	$root . '/kloxo/file/nginx/conf/globals/dirprotect_stats.conf',
	$root . '/kloxo/pscript/fixdnsaddstatsrecord',
	$root . '/kloxo/bin/misc/fixdnsaddstatsrecord.php',
];
foreach ($gone as $path) {
	check(!is_file($path), basename($path) . ' removed');
}

$tpl = (string) file_get_contents($root . '/kloxo/file/nginx/tpl/domains.conf.tpl');
check($tpl !== '' && !str_contains($tpl, 'stats.<?=$domainname;?>')
	&& !str_contains($tpl, 'stats.$var_domain')
	&& !str_contains($tpl, 'stats.conf')
	&& !str_contains($tpl, 'dirprotect_stats')
	&& !str_contains($tpl, 'fcgiwrap'),
	'nginx domain template has no stats. vhost or AWStats/fcgiwrap');
check(str_contains($tpl, '/var/log/kloxo/domains/'),
	'nginx domain template still writes Visitor Stats access logs');

$defaults = (string) file_get_contents($root . '/kloxo/file/nginx/tpl/defaults.conf.tpl');
check(!str_contains($defaults, 'stats_awstats') && !str_contains($defaults, 'stats_webalizer'),
	'nginx defaults template no longer copies AWStats stats.conf');

$web = (string) file_get_contents($http . '/driver/web/weblib.php');
check(!str_contains($web, 'function doStatsPageProtection')
	&& !str_contains($web, 'sa=stats_protect'),
	'web driver no longer writes the stats htpasswd file');
check(str_contains($web, "This page has been removed.")
	&& str_contains($web, "printVisitorStats"),
	'typed Stats Page Protection URL is refused and Visitor Stats stays');

$drv = (string) file_get_contents($http . '/driver/web/web__lib.php');
check(!str_contains($drv, 'doStatsPageProtection'),
	'web sync no longer writes the stats htpasswd file');

$dom = (string) file_get_contents($http . '/lib/domain/domainlib.php');
check(!str_contains($dom, 'sa=stats_protect') && !str_contains($dom, 'http://nname/stats/'),
	'Domain Home has no Stats Page Protection tile');
check(str_contains($dom, 'n=web&a=show&sa=stats'),
	'Domain Home still has in-panel Visitor Stats');

$dns = (string) file_get_contents($http . '/driver/dns/dnsbaselib.php');
check(!str_contains($dns, 'addRec("a", "stats"'),
	'new DNS zones no longer get a stats A record');

$heal = (string) file_get_contents($http . '/lib/php/kloxo_web.php');
check(!str_contains($heal, 'stats_awstats') && !str_contains($heal, "'stats' =>"),
	'nginx heal no longer creates stats.conf');

putenv('KLOXO_ROOT=' . $root . '/kloxo');
$_SERVER['DOCUMENT_ROOT'] = $http;
chdir($http);
include_once $http . '/lib/html/include.php';
$w = new Web(null, 'localhost', 'example.com');
$w->nname = 'example.com';
$typed = '';
try {
	$w->updateform('stats_protect', array());
} catch (Throwable $e) {
	$typed = $e->getMessage();
}
check($typed === 'This page has been removed.',
	'typed-in Stats Page Protection URL refuses with a plain message');

$domObj = new Domain(null, 'localhost', 'example.com');
$domObj->nname = 'example.com';
$typedDom = '';
try {
	$domObj->updateform('stats_protect', array());
} catch (Throwable $e) {
	$typedDom = $e->getMessage();
}
check($typedDom === 'This page has been removed.',
	'Domain Stats Page Protection URL refuses with a plain message');

$lx = (string) file_get_contents($http . '/lib/php/lxlib.php');
check(str_contains($lx, 'function kloxo_refuse_stats_protect'),
	'typed Stats Page Protection requests are refused');

exit($fail === 0 ? 0 : 1);
