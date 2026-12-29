<?php
declare(strict_types=1);

/**
 * Nginx vhost templates must render, and a dead port 80 must trigger a heal.
 * Does not run nginx or write /etc/nginx.
 */
$pass = 0;
$fail = 0;
function check(bool $cond, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($cond) {
		$pass++;
		echo "  ok   $d\n";
	} else {
		$fail++;
		echo "  FAIL $d\n";
		if ($x !== '') {
			echo "       $x\n";
		}
	}
}

$repo = dirname(__DIR__, 2);
if (!function_exists('log_log')) {
	function log_log($a, $b = ''): void
	{
	}
}
require $repo . '/kloxo/httpdocs/lib/html/lib.php';
require $repo . '/kloxo/httpdocs/lib/php/kloxo_web.php';

foreach (array('defaults.conf.tpl', 'domains.conf.tpl') as $name) {
	$tpl = (string) file_get_contents($repo . '/kloxo/file/nginx/tpl/' . $name);
	check($tpl !== '', $name . ' is readable');
	check(!preg_match('/\b(exec|preg_replace|include_once)\s*\(/i', $tpl), $name . ' avoids parser-refused calls');
}

$sample = "<?php\n\$out = '';\nforeach (\$certnamelist as \$ip => \$name) {\n\t\$out .= \"{\$name}\";\n}\nif (\$out === '') {\n\treturn;\n}\nforeach (\$listens as &\$listen) {\n\t\$listen = \$listen;\n}\n?>\nlisten 80;\nserver_name <?= \$out ?>;\n";
$rendered = getParseInlinePhp($sample, array(
	'certnamelist' => array('*' => 'example.com'),
	'listens' => array('listen_nonssl'),
));
check(is_string($rendered) && str_contains($rendered, 'listen 80;') && str_contains($rendered, 'example.com'),
	'parser keeps array input and curly string interpolation', (string) $rendered);

$refused = getParseInlinePhp("<?php exec('id'); ?>\n", array());
check($refused === '', 'parser still refuses exec');

$domainTpl = (string) file_get_contents($repo . '/kloxo/file/nginx/tpl/domains.conf.tpl');
check(!str_contains($domainTpl, 'return false;'), 'domain template does not abort when the Unix account is missing');
$domainInput = array(
	'domainname' => 'example.com',
	'user' => 'kloxo_no_such_user_zz',
	'wildcards' => false,
	'indexorder' => array('index.php', 'index.html'),
	'parkdomains' => array(),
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
	'rootpath' => '/home/kloxo_no_such_user_zz/example.com',
	'webcache' => 'none',
	'enablecgi' => false,
	'enablephp' => true,
	'enablessl' => true,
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
	'microcache_time' => 0,
	'microcache_insert_into' => '',
	'redirectionlocal' => array(),
	'redirectionremote' => array(),
	'phptype' => 'php-fpm',
);
$domainOut = getParseInlinePhp($domainTpl, $domainInput);
check(is_string($domainOut) && kloxo_nginx_domain_conf_has_server($domainOut, 'example.com'),
	'missing Unix account still renders a domain server block', substr((string) $domainOut, 0, 120));
check(is_string($domainOut) && !str_contains($domainOut, 'stats.example.com')
	&& !str_contains($domainOut, 'stats.conf') && !str_contains($domainOut, 'fcgiwrap'),
	'rendered domain config has no stats.example.com AWStats vhost');
check(!kloxo_nginx_domain_conf_has_server("### begin - web of 'example.com'\n", 'example.com'),
	'comment-only domain config is not a server block');
check(kloxo_nginx_body_is_default_site("<!doctype html><html><body><h1>Kloxo CP</h1><p>Default site.</p></body></html>"),
	'catch-all page is recognized');

$tmp = sys_get_temp_dir() . '/kloxo-nginx-heal-' . getmypid();
@mkdir($tmp . '/sites-enabled', 0755, true);
@mkdir($tmp . '/sites-available', 0755, true);
@mkdir($tmp . '/conf.d', 0755, true);
@mkdir($tmp . '/vhosts', 0755, true);
file_put_contents($tmp . '/sites-available/default', "server {}\n");
file_put_contents($tmp . '/conf.d/zz-kloxo.conf', "include x;\n");
putenv('KLOXO_NGINX_ETC=' . $tmp);
putenv('KLOXO_NGINX_VHOST_DIR=' . $tmp . '/vhosts');
putenv('KLOXO_NGINX_PORT80=0');
check(kloxo_nginx_ubuntu_needs_heal($tmp), 'closed port 80 needs a heal even when the include is present');
check(!kloxo_nginx_vhosts_ready(), 'missing defaults file is not ready');
file_put_contents($tmp . '/vhosts/init.conf', "server { listen 80; }\n");
check(kloxo_nginx_vhosts_ready(), 'defaults file with listen is ready');
kloxo_nginx_restore_distro_default($tmp);
check(is_link($tmp . '/sites-enabled/default'), 'heal can restore the Ubuntu default site');
@unlink($tmp . '/sites-enabled/default');
putenv('KLOXO_NGINX_PORT80=1');
putenv('KLOXO_NGINX_CATCHALL=0');
check(!kloxo_nginx_ubuntu_needs_heal($tmp), 'open port 80 with the include in place does not need a heal');

$domainDir = $tmp . '/domains';
@mkdir($domainDir, 0755, true);
$sqlite = $tmp . '/panel.sqlite';
$pdo = new PDO('sqlite:' . $sqlite);
$pdo->exec('CREATE TABLE domain (nname TEXT)');
$pdo->exec("INSERT INTO domain (nname) VALUES ('example.com')");
putenv('KLOXO_PANEL_SQLITE=' . $sqlite);
putenv('KLOXO_NGINX_DOMAIN_DIR=' . $domainDir);
check(kloxo_nginx_domain_vhosts_incomplete(), 'panel domain without a server block is incomplete');
check(kloxo_nginx_ubuntu_needs_heal($tmp), 'missing domain vhost needs a heal while port 80 is open');
file_put_contents($domainDir . '/example.com.conf', "### begin - web of 'example.com'\n");
check(kloxo_nginx_domain_vhosts_incomplete(), 'comment-only domain config stays incomplete');
file_put_contents($domainDir . '/example.com.conf', "server {\n\tserver_name example.com www.example.com;\n}\n");
check(!kloxo_nginx_domain_vhosts_incomplete(), 'domain config with server_name is complete');
check(!kloxo_nginx_ubuntu_needs_heal($tmp), 'complete domain vhost does not need a heal');
putenv('KLOXO_NGINX_CATCHALL=1');
check(kloxo_nginx_ubuntu_needs_heal($tmp), 'catch-all response for a panel domain needs a heal');

$globals = $tmp . '/globals';
@mkdir($globals, 0755, true);
file_put_contents($globals . '/listen_nonssl_front.conf', "listen 80;\n");
file_put_contents($globals . '/listen_ssl_front.conf', "listen 443 ssl;\n");
file_put_contents($globals . '/listen_nonssl_front_default.conf', "listen 80 default_server;\n");
file_put_contents($globals . '/listen_ssl_front_default.conf', "listen 443 ssl default_server;\n");
file_put_contents($globals . '/php-fpm_standard.conf', "# fpm\n");
file_put_contents($globals . '/php-fpm_wildcards.conf', "# wild\n");
file_put_contents($globals . '/php-fpm_standard_ssl.conf', "# fpm ssl\n");
file_put_contents($globals . '/php-fpm_wildcards_ssl.conf', "# wild ssl\n");
putenv('KLOXO_NGINX_GLOBALS=' . $globals);
putenv('KLOXO_ROOT=' . $tmp);
kloxo_nginx_ensure_generated_globals($tmp);
check(is_file($globals . '/listen_nonssl.conf') && str_contains((string) file_get_contents($globals . '/listen_nonssl.conf'), 'listen 80'),
	'missing listen_nonssl.conf is copied from the front listen file');
check(is_file($globals . '/switch_standard.conf'),
	'missing switch_standard.conf is created');
check(!is_file($globals . '/stats.conf'),
	'heal does not create the old AWStats stats.conf');

$pdo->exec('ALTER TABLE domain ADD COLUMN customer_name TEXT');
$pdo->exec('ALTER TABLE domain ADD COLUMN docroot TEXT');
$pdo->exec("UPDATE domain SET customer_name = 'bob', docroot = 'example.com' WHERE nname = 'example.com'");
@unlink($domainDir . '/example.com.conf');
putenv('KLOXO_HOME_ROOT=' . $tmp . '/home');
$wrote = kloxo_nginx_write_missing_domain_vhosts();
$fallback = is_readable($domainDir . '/example.com.conf') ? (string) file_get_contents($domainDir . '/example.com.conf') : '';
check($wrote === 1 && kloxo_nginx_domain_conf_has_server($fallback, 'example.com')
	&& str_contains($fallback, 'root ' . $tmp . '/home/bob/example.com;'),
	'fallback vhost names the domain and its document root', $fallback);

passthru('rm -rf ' . escapeshellarg($tmp));
echo $fail === 0 ? "ok, $pass checks\n" : "FAIL, $fail failed, $pass passed\n";
exit($fail === 0 ? 0 : 1);
