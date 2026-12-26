<?php

$nginx_pagespeed_ready = false;

if (file_exists("/etc/nginx/conf.d/pagespeed.conf")) {
	$nginx_pagespeed_ready = true;
}

$altconf = "/opt/configs/nginx/conf/customs/{$domainname}.conf";

if (file_exists($altconf)) {
	print("## MR - Use '{$altconf}' instead this file");
	return;
}
?>
### begin - web of '<?=$domainname;?>' - do not remove/modify this line

<?php

$conn_timeout = "fastcgi_connect_timeout {$timeout}s;
\tfastcgi_send_timeout {$timeout}s;
\tfastcgi_read_timeout {$timeout}s;

\tproxy_connect_timeout {$timeout}s;
\tproxy_send_timeout {$timeout}s;
\tproxy_read_timeout {$timeout}s;";

$webdocroot = $rootpath;

if (!isset($phpselected)) {
	$phpselected = 'php';
}

$domainSock = function_exists('kloxo_fpm_sock')
	? kloxo_fpm_sock((string)$phpselected, (string)$user, (string)$domainname)
	: '/run/php/' . (function_exists('kloxo_apache_token') ? kloxo_apache_token((string)$domainname) : (string)$domainname) . '-' . (function_exists('kloxo_apache_token') ? kloxo_apache_token((string)$phpselected) : (string)$phpselected) . '.sock';
$defaultSock = function_exists('kloxo_fpm_sock')
	? kloxo_fpm_sock('php', 'www-data', '')
	: $domainSock;

if (!isset($timeout)) {
	$timeout = '300';
}

$ports = array();
if (($webcache === 'none') || (!$webcache)) {
	$ports[] = '80';
	$ports[] = '443';
} else {
	$ports[] = '8081';
	$ports[] = '8444';
}

$statsapp = $stats['app'];

$statsprotect = ($stats['protect']) ? true : false;

$disabledocroot = "/home/kloxo/httpd/disable";
$cpdocroot = "/home/kloxo/httpd/cp";

if ($statsapp === 'webalizer') {
	$statsdocroot = "/home/httpd/{$domainname}/webstats";
} else {
	$statsdocroot_base = "/home/kloxo/httpd/awstats/wwwroot";
	$statsdocroot = "{$statsdocroot_base}/cgi-bin";
}

$globalspath = "/opt/configs/nginx/conf/globals";

$gzip_base_conf = getLinkCustomfile($globalspath, "gzip.conf");

$ssl_base_conf = getLinkCustomfile($globalspath, "ssl_base.conf");

$acmechallenge_conf = getLinkCustomfile($globalspath, "acme-challenge.conf");

$pagespeed_conf = getLinkCustomfile($globalspath, "pagespeed.conf");

$cgi_conf = getLinkCustomfile($globalspath, "cgi.conf");

$listens = array('listen_nonssl', 'listen_ssl');

$switches = array('', '_ssl');

foreach ($certnamelist as $ip => $certname) {
	// Prefer domain → parent (subdomain) → default. Never emit literal *.pem
	// (empty IP/SSL list used to set certname='*' and nginx -t aborted adds).
	if (class_exists('KloxoSsl')) {
		$certnamelist[$ip] = KloxoSsl::siteCertBase(
			(string) $domainname,
			is_string($certname) ? $certname : null
		);
		continue;
	}
	$sslpath = "/home/kloxo/ssl";
	$pick = null;
	$try = array();
	if (is_string($domainname) && $domainname !== '') {
		$try[] = $domainname;
		$d = $domainname;
		while (substr_count($d, '.') >= 2) {
			$d = function_exists('kloxo_cert_parent_name') ? kloxo_cert_parent_name($d) : $d;
			$try[] = $d;
		}
	}
	if (is_string($certname) && $certname !== '' && strpos($certname, '*') === false) {
		$try[] = (strpos($certname, '/') === 0) ? basename($certname) : $certname;
	}
	$try[] = 'default';
	foreach ($try as $c) {
		$c = function_exists('kloxo_cert_basename') ? kloxo_cert_basename((string) $c) : (string) $c;
		if ($c === '' || strpos($c, '*') !== false || strpos($c, '/') !== false) {
			continue;
		}
		if (file_exists("{$sslpath}/{$c}.key")
			&& (file_exists("{$sslpath}/{$c}.pem") || file_exists("{$sslpath}/{$c}.crt"))) {
			$pick = "{$sslpath}/{$c}";
			break;
		}
	}
	$certnamelist[$ip] = $pick ? $pick : "{$sslpath}/default";
}

$serveralias = "{$domainname} www.{$domainname}";

$excludedomains = array("cp", "webmail");

$excludealias = implode("|", $excludedomains);

if ($wildcards) {
	$serveralias .= "\n\t\t*.{$domainname}";
}

if ($serveraliases) {
	foreach ($serveraliases as &$sa) {
		$serveralias .= "\n\t\t{$sa}";
	}
}

if ($parkdomains) {
	foreach ($parkdomains as $pk) {
		$pa = $pk['parkdomain'];
		$serveralias .= "\n\t\t{$pa} www.{$pa}";
	}
}

if ($webmailapp) {
	if ($webmailapp === '--Disabled--') {
		$webmaildocroot = "/home/kloxo/httpd/disable";
	} else {
		$webmaildocroot = "/home/kloxo/httpd/webmail/{$webmailapp}";
	}
} else {
	$webmaildocroot = "/home/kloxo/httpd/webmail";
}

$webmailremote = str_replace("http://", "", $webmailremote);
$webmailremote = str_replace("https://", "", $webmailremote);

if ($indexorder) {
	$indexorder = implode(' ', $indexorder);
}

if ($blockips) {
	$biptemp = array();
	foreach ($blockips as &$bip) {
		if (strpos($bip, ".*.*.*") !== false) {
			$bip = str_replace(".*.*.*", ".0.0/8", $bip);
		}
		if (strpos($bip, ".*.*") !== false) {
			$bip = str_replace(".*.*", ".0.0/16", $bip);
		}
		if (strpos($bip, ".*") !== false) {
			$bip = str_replace(".*", ".0/24", $bip);
		}
		$biptemp[] = $bip;
	}
	$blockips = $biptemp;
}

// A missing Unix account used to abort the template after the begin marker.
// That comment-only file is valid nginx, so every Host stayed on the catch-all
// "Default site" page. Keep the server blocks; the socket path has its own fallback.
$userinfo = function_exists('posix_getpwnam') ? @posix_getpwnam($user) : false;

if (is_array($userinfo) && isset($userinfo['uid'])) {
	$fpmport = (50000 + (int) $userinfo['uid']);
} else {
	$fpmport = 50000;
}

// MR -- for future purpose, apache user have uid 50000
// $userinfoapache = posix_getpwnam('apache');
// $fpmportapache = (50000 + $userinfoapache['uid']);
$fpmportapache = 50000;

$IPv6Enable = function_exists('kloxo_host_has_ipv6') ? kloxo_host_has_ipv6() : is_readable('/proc/net/if_inet6');

if ($general_header) {
	$gh = explode("\n", trim($general_header, "\n"));

	$general_header_text = "";

	foreach ($gh as $k => $v) {
		if (stripos($v, 'x-powered-by') !== false) {
			// no action
		} else {
			$general_header_text .= "\tadd_header {$v};\n";
		}
	}

	$general_header_text .= "\tadd_header X-Supported-By \"Kloxo CP 7.0\";";
}

if ($https_header) {
	$hh = explode("\n", trim($https_header, "\n"));

	$https_header_text = "";

	foreach ($hh as $k => $v) {
		$https_header_text .= "\tadd_header {$v};\n";
	}
}

if (intval($static_files_expire) > -1) {
	$static_files_expire_text = "\tlocation ~* ^.+\.(?:jpe?g|gif|png|ico|css|pdf|js)$ {\n" .
		"\t\texpires {$static_files_expire}d;\n" .
		"\t\taccess_log off;\n" .
		"\t\troot \$var_rootdir;\n" .
		"\t}";
} else {
	$static_files_expire_text = "\t# No static files expire";
}

if ($disabled) {
	$cpdocroot = $statsdocroot = $webmaildocroot = $webdocroot = $disabledocroot;
}

foreach ($certnamelist as $ip => $certname) {
	$count = 0;

	foreach ($listens as &$listen) {
		$protocol = ($count === 0) ? "http://" : "https://";
?>

## cp for '<?=$domainname;?>'
server {
	#disable_symlinks if_not_owner;

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';

	include '<?=$gzip_base_conf;?>';

<?=$general_header_text;?>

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

<?=$https_header_text;?>

<?php
			}
		}
?>

	server_name cp.<?=$domainname;?>;

	include '<?=$acmechallenge_conf;?>';

	index <?=$indexorder;?>;

	set $var_domain 'cp.<?=$domainname;?>';
	set $var_rootdir '<?=$cpdocroot;?>';

	root $var_rootdir;

	set $var_user 'apache';
	set $var_fpmport '<?=$fpmportapache;?>';
	set $var_phpselected 'php';
	set $var_phpsock '<?=$defaultSock;?>';

	include '<?=getLinkCustomfile($globalspath, "php-fpm_standard{$switches[$count]}.conf");?>';
}


## stats for '<?=$domainname;?>'
server {
	#disable_symlinks if_not_owner;

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';

	include '<?=$gzip_base_conf;?>';

<?=$general_header_text;?>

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

<?=$https_header_text;?>

<?php
			}
		}
?>

	server_name stats.<?=$domainname;?>;

	include '<?=$acmechallenge_conf;?>';

	index <?=$indexorder;?>;

	set $var_domain 'stats.<?=$domainname;?>';
	set $var_rootdir '<?=$statsdocroot;?>';

	root $var_rootdir;

	set $var_user 'apache';
	set $var_fpmport '<?=$fpmportapache;?>';
	set $var_phpselected 'php';
	set $var_phpsock '<?=$defaultSock;?>';
<?php
		if ($enablestats) {
?>

	include '<?=getLinkCustomfile($globalspath, "stats.conf");?>';
<?php
			if ($statsprotect) {
?>

	include '<?=getLinkCustomfile($globalspath, "dirprotect_stats.conf");?>';
<?php
			}
		}
?>
}


## webmail for '<?=$domainname;?>'
server {
	#disable_symlinks if_not_owner;

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';

	include '<?=$gzip_base_conf;?>';

<?=$general_header_text;?>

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

<?=$https_header_text;?>

<?php
			}
		}
?>

	server_name webmail.<?=$domainname;?> mail.<?=$domainname;?>;

	include '<?=$acmechallenge_conf;?>';

	index <?=$indexorder;?>;

	set $var_domain 'webmail.<?=$domainname;?>';
	set $var_rootdir '<?=$webmaildocroot;?>';

	root $var_rootdir;

	set $var_user 'apache';
	set $var_fpmport '<?=$fpmportapache;?>';
	set $var_phpselected 'php';
	set $var_phpsock '<?=$defaultSock;?>';

	include '<?=getLinkCustomfile($globalspath, "php-fpm_standard{$switches[$count]}.conf");?>';
<?php

		if ($webmailremote) {
?>

	# Skip ACME HTTP-01 (remote webmail rewrite would send the token elsewhere).
	set $kloxo_webmail_remote "";
	if ($host != '<?=$webmailremote;?>') {
		set $kloxo_webmail_remote "1";
	}
	if ($request_uri ~* "^/\.well-known/acme-challenge/") {
		set $kloxo_webmail_remote "0";
	}
	if ($kloxo_webmail_remote = "1") {
		rewrite ^/(.*) '<?=$protocol;?><?=$webmailremote;?>/$1' permanent;
	}
<?php
		}

?>
}


## web for '<?=$domainname;?>'
server {
	#disable_symlinks if_not_owner;
<?php
		if ($nginx_pagespeed_ready) {
			if (!$disable_pagespeed) {
?>

	include '<?=$pagespeed_conf;?>';
<?php
			} else {
?>
	pagespeed off;
<?php
			}
		}
?>

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';
<?php
	//	if ((!$reverseproxy) || ($webselected === 'front-end')) {
?>

	include '<?=$gzip_base_conf;?>';
<?php
	//	}
?>

<?=$general_header_text;?>

<?php
		if ($dirindex) {
?>

	autoindex on;
<?php
		}

		if ($count !== 0) {
			if ($enablessl) {
?>

	include '<?=$ssl_base_conf;?>';

	ssl_certificate <?=$certname;?>.pem;
	ssl_certificate_key <?=$certname;?>.key;
<?php
				if (file_exists("{$certname}.ca")) {
?>
	ssl_trusted_certificate <?=$certname;?>.ca;

<?=$https_header_text;?>

<?php
				}
			}
		}

		if ($ip === '*') {
?>

	server_name <?=$serveralias;?>;
<?php
		} else {
?>

	server_name <?=$serveralias;?> <?=$ip;?>;
<?php
		}
?>

	include '<?=$acmechallenge_conf;?>';

	index <?=$indexorder;?>;

	set $var_domain <?=$domainname;?>;
<?php
		if ($wwwredirect) {
?>

	# Skip ACME HTTP-01 (www redirect would 404 the token).
	set $kloxo_www_redirect "";
	if ($host ~* ^(<?=$domainname;?>)$) {
		set $kloxo_www_redirect "1";
	}
	if ($request_uri ~* "^/\.well-known/acme-challenge/") {
		set $kloxo_www_redirect "0";
	}
	if ($kloxo_www_redirect = "1") {
		rewrite ^/(.*) '<?=$protocol;?>www.<?=$domainname;?>/$1' permanent;
	}
<?php
		}

		if (($count === 0) && ($httpsredirect)) {
?>

	# Skip ACME HTTP-01 (server-level return would run before location ^~).
	if ($request_uri !~* "^/\.well-known/acme-challenge/") {
		return 301 https://$host$request_uri;
	}
<?php
		}

		if ($wildcards) {
?>

	set $var_rootdir '<?=$webdocroot;?>';
<?php
			foreach ($excludedomains as &$ed) {
?>

	if ($host ~* ^(<?=$ed;?>.<?=$domainname;?>)$) {
<?php
				if ($ed !== 'webmail') {
?>
		set $var_rootdir '/home/kloxo/httpd/<?=$ed;?>/';
<?php
				} else {
					if ($webmailremote) {
?>
		set $kloxo_wc_webmail_remote "1";
		if ($request_uri ~* "^/\.well-known/acme-challenge/") {
			set $kloxo_wc_webmail_remote "0";
		}
		if ($kloxo_wc_webmail_remote = "1") {
			rewrite ^/(.*) '<?=$protocol;?><?=$webmailremote;?>/$1' permanent;
		}
<?php
					} else {
?>
		set $var_rootdir '<?=$webmaildocroot;?>';
<?php
					}
				}
?>
	}
<?php
			}
		} else {
?>

	set $var_rootdir '<?=$webdocroot;?>';
<?php
		}
?>

	root $var_rootdir;
<?php
		if ($enablecgi) {
?>

	include '<?=$cgi_conf;?>';
<?php
		}

		if ($redirectionlocal) {
			foreach ($redirectionlocal as $rl) {
?>

	location ~ ^<?=$rl[0];?>/(.*)$ {
		alias <?=str_replace("//", "/", $rl[1]);?>/$1;
	}
<?php
			}
		}

		if ($redirectionremote) {
			foreach ($redirectionremote as $rr) {
				if ($rr[0] === '/') {
					$rr[0] = '';
				}

				if ($rr[2] === 'both') {
?>

	rewrite ^<?=$rr[0];?>/(.*) '<?=$protocol;?><?=$rr[1];?>/$1' permanent;
<?php
				} else {
					$protocol2 = ($rr[2] === 'https') ? "https://" : "http://";
?>

	rewrite ^<?=$rr[0];?>/(.*) '<?=$protocol2;?><?=$rr[1];?>/$1' permanent;
<?php
				}
			}
		}
?>

	set $var_user '<?=$user;?>';
	set $var_fpmport '<?=$fpmport;?>';
	set $var_phpselected '<?=$phpselected;?>';
	set $var_phpsock '<?=$domainSock;?>';

	<?=$conn_timeout;?>

<?php
		if ($enablestats) {
		// MR - bug for nginx where error if using 'include stats_log.conf' (use $var_domain)
?>

	#include '<?=getLinkCustomfile($globalspath, "stats_log.conf");?>';
	# Modern Kloxo CP stats (kloxo-stats → stats.sqlite) plus legacy custom_log.
	access_log /var/log/kloxo/domains/<?=$domainname;?>/access.log main;
	access_log /home/httpd/<?=$domainname;?>/stats/<?=$domainname;?>-custom_log main;
	error_log /var/log/kloxo/domains/<?=$domainname;?>/error.log error;
	error_log /home/httpd/<?=$domainname;?>/stats/<?=$domainname;?>-error_log error;

	rewrite ^/stats(/|) <?=$protocol;?>stats.$var_domain/ permanent;
<?php
		}

		if ($nginxextratext) {
?>

	# Extra Tags - begin
	<?=$nginxextratext;?>

	# Extra Tags - end
<?php
		}

		if ((!$reverseproxy) && (file_exists("{$globalspath}/{$domainname}.conf"))) {
			if ($enablephp) {
?>

	include '<?=getLinkCustomfile($globalspath, "{$domainname}.conf");?>';
<?php
			}
		} else {
			if ($wildcards) {
				if (($reverseproxy) && ($webselected === 'front-end')) {
					if ($enablephp) {
?>

	include '<?=getLinkCustomfile($globalspath, "php-fpm_wildcards{$switches[$count]}.conf");?>';
<?php
					}
				} else {
?>

	include '<?=getLinkCustomfile($globalspath, "switch_wildcards.conf");?>';
<?php
				}
			} else {
				if (($reverseproxy) && ($webselected === 'front-end')) {
					if ($enablephp) {
?>

	include '<?=getLinkCustomfile($globalspath, "php-fpm_standard{$switches[$count]}.conf");?>';
<?php
					}
				} else {
?>

	include '<?=getLinkCustomfile($globalspath, "switch_standard.conf");?>';
<?php
				}
			}
		}

		if (!$reverseproxy) {
			if ($dirprotect) {
				foreach ($dirprotect as $k) {
					$protectpath = $k['path'];
					$protectauthname = $k['authname'];
					$protectfile = str_replace('/', '_', $protectpath) . '_';
?>

	set $var_std_protectpath '<?=$protectpath;?>';
	set $var_std_protectauthname '<?=$protectauthname;?>';
	set $var_std_protectfile '<?=$protectfile;?>';

	include '<?=getLinkCustomfile($globalspath, "dirprotect_standard.conf");?>';
<?php
				}
			}
		}

		if ($blockips) {
?>

	location ^~ /(.*) {
<?php
			foreach ($blockips as &$bip) {
?>
		deny   <?=$bip;?>;
<?php
			}
?>
		allow  all;
			}
<?php
	}
?>

	set $var_kloxoportssl '<?=$kloxoportssl;?>';
	set $var_kloxoportnonssl '<?=$kloxoportnonssl;?>';

	include '<?=getLinkCustomfile($globalspath, "generic.conf");?>';
<?php
		if (intval($microcache_time) > 0) {
?>

	## for microcache
	fastcgi_cache_valid 200 <?=$microcache_time;?>s;
	fastcgi_cache_use_stale updating;
	fastcgi_max_temp_file_size 10M;

	proxy_cache_valid 200 <?=$microcache_time;?>s;
	proxy_cache_use_stale updating;
	proxy_max_temp_file_size 10M;
<?php
		}
?>

<?=$static_files_expire_text;?>

}

<?php
		if ($domainredirect) {
			foreach ($domainredirect as $domredir) {
				$redirdomainname = $domredir['redirdomain'];
				$redirpath = ($domredir['redirpath']) ? $domredir['redirpath'] : null;
				$webmailmap = ($domredir['mailflag'] === 'on') ? true : false;

				if ($redirpath) {
					if ($disabled) {
						$redirfullpath = $disablepath;
					} else {
						$redirfullpath = str_replace('//', '/', $webdocroot . '/' . $redirpath);
					}
?>

## web for redirect '<?=$redirdomainname;?>'
server {
	#disable_symlinks if_not_owner;

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';
<?php
				//	if ((!$reverseproxy) || ($webselected === 'front-end')) {
?>

	include '<?=$gzip_base_conf;?>';
<?php
				//	}
?>

<?=$general_header_text;?>
<?php
					if ($count !== 0) {
						if ($enablessl) {
?>

	include '<?=$ssl_base_conf;?>';

	ssl_certificate <?=$certname;?>.pem;
	ssl_certificate_key <?=$certname;?>.key;
<?php
							if (file_exists("{$certname}.ca")) {
?>
	ssl_trusted_certificate <?=$certname;?>.ca;

<?=$https_header_text;?>

<?php
							}
						}
					}
?>

	server_name <?=$redirdomainname;?> www.<?=$redirdomainname;?>;

	include '<?=$acmechallenge_conf;?>';

	index <?=$indexorder;?>;

	set $var_domain '<?=$redirdomainname;?>';
	set $var_rootdir '<?=$redirfullpath;?>';

	root $var_rootdir;
<?php

					if ($enablecgi) {
?>

	include '<?=$cgi_conf;?>';
<?php
					}
?>

	set $var_user '<?=$user;?>';
	set $var_fpmport '<?=$fpmport;?>';
	set $var_phpselected '<?=$phpselected;?>';
	set $var_phpsock '<?=$domainSock;?>';

	<?=$conn_timeout;?>

<?php

					if (($reverseproxy) && ($webselected === 'front-end')) {
?>

	include '<?=getLinkCustomfile($globalspath, "php-fpm_standard{$switches[$count]}.conf");?>';
<?php
					} else {
?>

	include '<?=getLinkCustomfile($globalspath, "switch_standard.conf");?>';
<?php
					}
?>
}

<?php
				} else {
					if ($disabled) {
						$redirfullpath = $disablepath;
					} else {
						$redirfullpath = $webdocroot;
					}
?>

## web for redirect '<?=$redirdomainname;?>'
server {
	#disable_symlinks if_not_owner;

	include <?=getLinkCustomfile($globalspath, "{$listen}.conf");?>;
<?php
	//	if ((!$reverseproxy) || ($webselected === 'front-end')) {
?>

	include '<?=$gzip_base_conf;?>';
<?php
	//	}
?>

<?=$general_header_text;?>

<?php
					if ($count !== 0) {
						if ($enablessl) {
?>

	include '<?=$ssl_base_conf;?>';

	ssl_certificate <?=$certname;?>.pem;
	ssl_certificate_key <?=$certname;?>.key;
<?php
							if (file_exists("{$certname}.ca")) {
?>
	ssl_trusted_certificate <?=$certname;?>.ca;

<?=$https_header_text;?>

<?php
							}
						}
					}
?>

	server_name <?=$redirdomainname;?> www.<?=$redirdomainname;?>;

	include '<?=$acmechallenge_conf;?>';

	index <?=$indexorder;?>;

	set $var_domain '<?=$redirdomainname;?>';

	set $var_rootdir '<?=$redirfullpath;?>';

	root $var_rootdir;
<?php
					if ($enablecgi) {
?>

	include '<?=$cgi_conf;?>';
<?php
					}
?>

	if ($host != '<?=$domainname;?>') {
		rewrite ^/(.*) '<?=$protocol;?><?=$domainname;?>/$1';
	}
}

<?php
				}
			}
		}

		if ($parkdomains) {
			foreach ($parkdomains as $dompark) {
				$parkdomainname = $dompark['parkdomain'];
				$webmailmap = ($dompark['mailflag'] === 'on') ? true : false;

				if (($webmailremote) || ($webmailmap)) {
?>

## webmail for parked '<?=$parkdomainname;?>'
server {
	#disable_symlinks if_not_owner;

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';

	include '<?=$gzip_base_conf;?>';

<?=$general_header_text;?>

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

<?=$https_header_text;?>

<?php
						}
					}
?>

	server_name webmail.<?=$parkdomainname;?> mail.<?=$parkdomainname;?>;

	include '<?=$acmechallenge_conf;?>';
<?php
					if ($webmailremote) {
?>

	set $kloxo_park_webmail_remote "";
	if ($host != '<?=$webmailremote;?>') {
		set $kloxo_park_webmail_remote "1";
	}
	if ($request_uri ~* "^/\.well-known/acme-challenge/") {
		set $kloxo_park_webmail_remote "0";
	}
	if ($kloxo_park_webmail_remote = "1") {
		rewrite ^/(.*) '<?=$protocol;?><?=$webmailremote;?>/$1';
	}
<?php
					}
?>
}

<?php

				} else {
?>

## No mail map for parked '<?=$parkdomainname;?>'

<?php
				}

			}
		}

		if ($domainredirect) {
			foreach ($domainredirect as $domredir) {
				$redirdomainname = $domredir['redirdomain'];
				$webmailmap = ($domredir['mailflag'] === 'on') ? true : false;

				if ($webmailremote) {
?>

## webmail for redirect '<?=$redirdomainname;?>'
server {
	#disable_symlinks if_not_owner;

	include '<?=getLinkCustomfile($globalspath, "{$listen}.conf");?>';

	include '<?=$gzip_base_conf;?>';

<?=$general_header_text;?>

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

<?=$https_header_text;?>

<?php
						}
					}
?>

	server_name webmail.<?=$redirdomainname;?> mail.<?=$redirdomainname;?>;

	include '<?=$acmechallenge_conf;?>';
<?php
					if ($webmailremote) {
?>

	set $kloxo_redir_webmail_remote "";
	if ($host != '<?=$webmailremote;?>') {
		set $kloxo_redir_webmail_remote "1";
	}
	if ($request_uri ~* "^/\.well-known/acme-challenge/") {
		set $kloxo_redir_webmail_remote "0";
	}
	if ($kloxo_redir_webmail_remote = "1") {
		rewrite ^/(.*) '<?=$protocol;?><?=$webmailremote;?>/$1';
	}
<?php
					}
?>
}

<?php

				} else {
?>

## No mail map for redirect '<?=$redirdomainname;?>'

<?php
				}

			}
		}

		$count++;
	}
}
?>

### end - web of '<?=$domainname;?>' - do not remove/modify this line
