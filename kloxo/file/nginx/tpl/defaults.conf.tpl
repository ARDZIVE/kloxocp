### begin - web of initial - do not remove/modify this line

<?php

$srcpath = "/opt/configs/nginx";

$custom_conf = getLinkCustomfile("{$srcpath}/etc/sysconfig", "spawn-fcgi");
copy($custom_conf, "/etc/sysconfig/spawn-fcgi");

if (!isset($phpselected)) {
	$phpselected = 'php';
}

$defaultSock = function_exists('kloxo_fpm_sock')
	? kloxo_fpm_sock((string)$phpselected, 'www-data', '')
	: '/run/php/kloxo-default.sock';

if (!isset($timeout)) {
	$timeout = '300';
}

$vsnpath = "/var/cache/nginx";

if (!file_exists("{$vsnpath}/proxy_temp")) {
	@mkdir("{$vsnpath}/proxy_temp", 0755, true);
}

if (!file_exists("{$vsnpath}/fastcgi_temp")) {
	@mkdir("{$vsnpath}/fastcgi_temp", 0755, true);
}

$vrlw = "/var/run/letsencrypt/.well-known/acme-challenge";

if (!file_exists($vrlw)) {
	@mkdir($vrlw, 0755, true);
}

$srcconfpath = "{$srcpath}/etc/conf";
$srcconfdpath = "{$srcpath}/etc/conf.d";
$trgtconfpath = "/etc/nginx";
$trgtconfdpath = "{$trgtconfpath}/conf.d";

$defaultdocroot = "/home/kloxo/httpd/default";

$globalspath = "{$srcpath}/conf/globals";

$switches = array('', '_ssl');

// Ubuntu/Debian: keep distro nginx.conf (user www-data) and only drop a
// conf.d include. Overwriting with the CentOS template (user apache) makes
// nginx -t fail and leaves sites on /var/www/html.
$is_debian = is_file('/etc/debian_version');
if ($is_debian) {
	if (!is_dir($trgtconfdpath)) {
		@mkdir($trgtconfdpath, 0755, true);
	}
	$inc = "{$trgtconfdpath}/zz-kloxo.conf";
	$incBody = "include /opt/configs/nginx/conf/defaults/*.conf;\n"
		. "include /opt/configs/nginx/conf/domains/*.conf;\n"
		. "include /opt/configs/nginx/conf/customs/*.conf;\n";
	file_put_contents($inc, $incBody);
	foreach (array('mime.types', 'fastcgi_params') as $v) {
		$custom_conf = getLinkCustomfile($srcconfpath, $v);
		if (is_readable($custom_conf) && !is_file("{$trgtconfpath}/{$v}")) {
			copy($custom_conf, "{$trgtconfpath}/{$v}");
		}
	}
	foreach (array(
		"{$trgtconfpath}/sites-enabled/default",
		"{$trgtconfpath}/sites-enabled/000-default",
	) as $def) {
		if (is_link($def) || is_file($def)) {
			@unlink($def);
		}
	}
	// Heal a leftover CentOS "user apache;" in distro nginx.conf (nginx will not start).
	if (function_exists('kloxo_nginx_ubuntu_fix_user')) {
		kloxo_nginx_ubuntu_fix_user("{$trgtconfpath}/nginx.conf");
	}
} else {
	$confs = array('nginx.conf', 'mime.types', 'fastcgi_params');
	foreach ($confs as $k => $v) {
		$custom_conf = getLinkCustomfile($srcconfpath, $v);
		copy($custom_conf, "{$trgtconfpath}/{$v}");
	}

	$confs = array('~kloxo.conf', 'default.conf');
	foreach ($confs as $k => $v) {
		$custom_conf = getLinkCustomfile($srcconfdpath, $v);
		copy($custom_conf, "{$trgtconfdpath}/{$v}");
	}
}

foreach ($certnamelist as $ip => $certname) {
	// Never use basename '*" (nginx -t: cannot load /home/kloxo/ssl/*.pem).
	if (class_exists('KloxoSsl')) {
		$certnamelist[$ip] = KloxoSsl::siteCertBase(
			'default',
			is_string($certname) ? $certname : 'default'
		);
	} else {
		$c = (is_string($certname) && $certname !== '' && strpos($certname, '*') === false)
			? ((strpos($certname, '/') === 0) ? $certname : "/home/kloxo/ssl/{$certname}")
			: '/home/kloxo/ssl/default';
		$certnamelist[$ip] = $c;
	}
}

$iplist = array('*');

if ($indexorder) {
	$indexorder = implode(' ', $indexorder);
}

// MR -- for future purpose, apache user have uid 50000
// $userinfoapache = posix_getpwnam('apache');
// $fpmportapache = (50000 + $userinfoapache['uid']);
$fpmportapache = 50000;

$IPv6Enable = function_exists('kloxo_host_has_ipv6') ? kloxo_host_has_ipv6() : is_readable('/proc/net/if_inet6');

if ($reverseproxy) {
	$confs = array('proxy_standard' => 'switch_standard', 'proxy_wildcards' => 'switch_wildcards',
		'proxy_standard_ssl' => 'switch_standard_ssl', 'proxy_wildcards_ssl' => 'switch_wildcards_ssl');
} else {
	$confs = array('php-fpm_standard' => 'switch_standard', 'php-fpm_wildcards' => 'switch_wildcards',
		'php-fpm_standard_ssl' => 'switch_standard_ssl', 'php-fpm_wildcards_ssl' => 'switch_wildcards_ssl');
}

if ($stats['app'] === 'webalizer') {
	$confs = array_merge($confs, array('stats_webalizer' => 'stats'));
} else {
	$confs = array_merge($confs, array('stats_awstats' => 'stats'));
}

if (($webcache === 'none') || (!$webcache)) {
	$http2 = function_exists('kloxo_nginx_has_http2') && kloxo_nginx_has_http2();

	if ($http2) {
		$confs = array_merge($confs, array('listen_nonssl_front' => 'listen_nonssl', 'listen_ssl_front_h2' => 'listen_ssl',
			'listen_nonssl_front_default' => 'listen_nonssl_default', 'listen_ssl_front_default_h2' => 'listen_ssl_default'));
	} else {
		$confs = array_merge($confs, array('listen_nonssl_front' => 'listen_nonssl', 'listen_ssl_front' => 'listen_ssl',
			'listen_nonssl_front_default' => 'listen_nonssl_default', 'listen_ssl_front_default' => 'listen_ssl_default'));
	}
} else {
	$confs = array_merge($confs, array('listen_nonssl_back' => 'listen_nonssl', 'listen_ssl_back' => 'listen_ssl',
		'listen_nonssl_back_default' => 'listen_nonssl_default', 'listen_ssl_back_default' => 'listen_ssl_default'));
}

foreach ($confs as $k => $v) {
	$custom_conf = getLinkCustomfile($globalspath, "{$k}.conf");
	copy($custom_conf, "{$globalspath}/{$v}.conf");
}

$gzip_base_conf = getLinkCustomfile($globalspath, "gzip.conf");

$ssl_base_conf = getLinkCustomfile($globalspath, "ssl_base.conf");

$acmechallenge_conf = getLinkCustomfile($globalspath, "acme-challenge.conf");

$listens = array('listen_nonssl_default', 'listen_ssl_default');

foreach ($certnamelist as $ip => $certname) {
	$count = 0;

	foreach ($listens as &$listen) {
?>

## 'default' config
server {
	#disable_symlinks if_not_owner;

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';

	include '<?=$gzip_base_conf;?>';
<?php
		if ($count !== 0) {
?>

	include '<?=$ssl_base_conf;?>';
	ssl_certificate <?=$certname;?>.pem;
	ssl_certificate_key <?=$certname;?>.key;
<?php
			if (file_exists("{$certname}.ca")) {
?>
	ssl_trusted_certificate <?=$certname;?>.ca;
<?php
			}
		}

?>

	server_name _;

	include '<?=$acmechallenge_conf;?>';

	index <?=$indexorder;?>;

	set $var_domain '';
	set $var_rootdir '<?=$defaultdocroot;?>';

	root $var_rootdir;

	set $var_user 'apache';
	set $var_fpmport '<?=$fpmportapache;?>';
	set $var_phpselected 'php';
	set $var_phpsock '<?=$defaultSock;?>';
<?php
		//if ((!$reverseproxy) || (($reverseproxy) && ($webselected === 'front-end'))) {
?>

	proxy_connect_timeout <?=$timeout;?>s;
	proxy_send_timeout <?=$timeout;?>s;
	proxy_read_timeout <?=$timeout;?>s;
<?php
		//} else {
?>

	fastcgi_connect_timeout <?=$timeout;?>s;
	fastcgi_send_timeout <?=$timeout;?>s;
	fastcgi_read_timeout <?=$timeout;?>s;
<?php
		//}
?>

	include '<?=getLinkCustomfile($globalspath, "switch_standard{$switches[$count]}.conf");?>';
<?php
		$count++;
?>
}

<?php
	}
}
?>

### end - web of initial - do not remove/modify this line
