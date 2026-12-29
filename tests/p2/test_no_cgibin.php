<?php
/**
 * New sites get cgi-bin in the document root, and CGI runs as the site user.
 * php-cli checks; no live domain add and no CGI request.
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
require_once $repo . '/kloxo/httpdocs/lib/php/kloxo_cgi.php';

$web = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/web/weblib.php');
$driver = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/web/web__lib.php');
$nginx = (string) file_get_contents($repo . '/kloxo/file/nginx/conf/globals/cgi.conf');
$tpl = (string) file_get_contents($repo . '/kloxo/file/nginx/tpl/domains.conf.tpl');
$apache = (string) file_get_contents($repo . '/kloxo/file/apache/tpl/domains.conf.tpl');
$install = (string) file_get_contents($repo . '/install.sh');

$create = '';
if (preg_match('/function createDir\(\)\s*\{(.*?)\n\tfunction /s', $web, $m)) {
	$create = $m[1];
}

check($create !== '', 'Web::createDir is present');
check($create !== '' && str_contains($create, "lxfile_mkdir(rtrim((string) \$user_home, '/') . '/cgi-bin')"),
	'createDir creates cgi-bin in the document root');
check(str_contains($driver, 'syncCgi(') && str_contains($driver, 'KloxoCgi::ensureFolder'),
	'writing the site config creates a missing cgi-bin and the CGI socket');
check(str_contains($nginx, 'location ~ ^/cgi-bin/') && !str_contains($nginx, 'fcgiwrap')
	&& str_contains($nginx, '$document_root/cgi-bin/$kloxo_cgi'),
	'nginx runs only cgi-bin scripts, through the site socket');
check(substr_count($tpl, 'kloxo_cgi_sock') === 3, 'each nginx server block sets the site CGI socket');
check(str_contains($apache, 'ScriptAlias \"/cgi-bin/\"') && str_contains($apache, '/run/kloxo-cgi/{$domain}.sock'),
	'apache sends cgi-bin to the same site socket');
check(str_contains($install, 'fcgiwrap perl python3'), 'install adds fcgiwrap, perl and python3');
$upcp = (string) file_get_contents($repo . '/kloxo/bin/kloxocp');
$cgiLib = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_cgi.php');
check(str_contains($upcp, 'refreshCgiSites') && str_contains($upcp, 'ensureCgiPackages'),
	'update installs the CGI packages and rewrites the site configs');
check(str_contains($cgiLib, '/etc/tmpfiles.d/kloxo-cgi.conf') && str_contains($cgiLib, 'User={$user}'),
	'the CGI socket directory survives reboot and the wrapper runs as the site user');
check(KloxoCgi::domainOk('aklor.com') && !KloxoCgi::domainOk('../etc') && !KloxoCgi::userOk('bad/user'),
	'CGI names reject a path and a slash');

if (!function_exists('log_log')) {
	function log_log($a, $b = ''): void
	{
	}
}
require_once $repo . '/kloxo/httpdocs/lib/html/lib.php';
$renderIn = array(
	'domainname' => 'example.com',
	'user' => 'alice',
	'wildcards' => false,
	'indexorder' => array('index.php', 'index.html'),
	'parkdomains' => array(),
	'serveralias' => array(),
	'serveralises' => array(),
	'serveraliaslist' => array(),
	'serveraliases' => array(),
	'dirprotect' => array(),
	'dirindex' => false,
	'certnamelist' => array('*' => 'default'),
	'stats' => array('app' => 'awstats', 'protect' => null),
	'wwwredirect' => false,
	'httpsredirect' => false,
	'domainredirect' => array(),
	'webselected' => 'nginx',
	'phpselected' => 'php',
	'timeout' => '300',
	'rootpath' => '/home/alice/example.com',
	'webcache' => 'none',
	'enablecgi' => true,
	'enablephp' => true,
	'enablessl' => false,
	'enablestats' => true,
	'disabled' => false,
	'extrabasedir' => '',
	'blockips' => array(),
	'webmailremote' => '',
	'webmailapp' => 'roundcube',
	'reverseproxy' => false,
	'general_header' => '',
	'https_header' => '',
	'static_files_expire' => -1,
	'disable_pagespeed' => true,
	'pagespeed_ready' => false,
	'nginxextratext' => '',
	'apacheextratext' => '',
	'microcache_time' => 0,
	'microcache_insert_into' => '',
	'redirectionlocal' => array(),
	'redirectionremote' => array(),
	'phptype' => 'php-fpm',
);
$ngxOut = getParseInlinePhp($tpl, $renderIn);
$apaOut = getParseInlinePhp($apache, $renderIn);
check(is_string($ngxOut) && str_contains($ngxOut, 'unix:/run/kloxo-cgi/example.com.sock')
	&& str_contains($ngxOut, 'cgi.conf') && !str_contains($ngxOut, 'fcgiwrap'),
	'a CGI site renders the nginx socket for that domain');
check(is_string($apaOut) && str_contains($apaOut, 'ScriptAlias "/cgi-bin/"')
	&& str_contains($apaOut, '/run/kloxo-cgi/example.com.sock'),
	'a CGI site renders the Apache cgi-bin alias');

$tmp = sys_get_temp_dir() . '/kloxo-cgi-' . getmypid();
@mkdir($tmp . '/doc', 0755, true);
check(KloxoCgi::ensureFolder($tmp . '/doc', 'nobody') && is_dir($tmp . '/doc/cgi-bin'),
	'a missing cgi-bin folder is created in the document root');
@rmdir($tmp . '/doc/cgi-bin');
@rmdir($tmp . '/doc');
@rmdir($tmp);

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
