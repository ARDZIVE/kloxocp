<?php
/**
 * Ubuntu Apache 2.4 vhost. PHP via proxy_fcgi to the same PHP-FPM sockets
 * Nginx uses. No in-process PHP module.
 */

$altconf = "/opt/configs/apache/conf/customs/{$domainname}.conf";
if (file_exists($altconf)) {
	print("## Kloxo CP - use {$altconf} instead of this file\n");
	return;
}

$domain = function_exists('kloxo_apache_token') ? kloxo_apache_token((string)$domainname) : (string)$domainname;
if ($domain !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $domain)) {
	$domain = '';
}
$user = isset($user) ? (string)$user : '';
if ($domain === '' || $user === '') {
	return;
}

if (!isset($phpselected) || !$phpselected) {
	$phpselected = 'php';
}
$phpselected = strtolower(trim((string) $phpselected));
if ($phpselected !== 'php' && !preg_match('/^php[0-9]+\.[0-9]+$/', $phpselected)) {
	$phpselected = 'php';
}
if (!isset($timeout)) {
	$timeout = '300';
}
$indexorder = isset($indexorder) && $indexorder ? (is_array($indexorder) ? implode(' ', $indexorder) : $indexorder) : 'index.php index.html';
$root = isset($rootpath) ? (string)$rootpath : "/home/{$user}/{$domain}";
$enablephp = !isset($enablephp) || $enablephp;
$enablecgi = !empty($enablecgi);
$enablessl = !isset($enablessl) || $enablessl;
$disabled = !empty($disabled);
if ($disabled) {
	$root = '/home/kloxo/httpd/disable';
}

$httpPort = 80;
$httpsPort = 443;
$bind = '*';
if (isset($webcache) && $webcache && $webcache !== 'none') {
	// Web cache in front (install-webcache): loopback backends, TLS on 8444.
	$bind = '127.0.0.1';
	$httpPort = 8081;
	$httpsPort = 8444;
}

$aliases = array("www.{$domain}");
if (!empty($wildcards)) {
	$aliases[] = "*.{$domain}";
}
if (!empty($serveraliases) && is_array($serveraliases)) {
	foreach ($serveraliases as $sa) {
		$aliases[] = $sa;
	}
}
if (!empty($parkdomains) && is_array($parkdomains)) {
	foreach ($parkdomains as $pk) {
		$pa = is_array($pk) ? ($pk['parkdomain'] ?? '') : (is_object($pk) ? ($pk['parkdomain'] ?? '') : '');
		if ($pa !== '') {
			$aliases[] = $pa;
			$aliases[] = "www.{$pa}";
		}
	}
}
$aliasLine = '';
foreach (array_unique($aliases) as $a) {
	$tok = function_exists('kloxo_apache_token') ? kloxo_apache_token((string)$a) : (string)$a;
	if ($tok !== '' && !preg_match('/^[A-Za-z0-9*][A-Za-z0-9._*-]*$/', $tok)) {
		$tok = '';
	}
	if ($tok !== '') {
		$aliasLine .= ' ' . $tok;
	}
}

$sock = function_exists('kloxo_apache_sock')
	? kloxo_apache_sock((string)$phpselected, $user, (string)$domain)
	: '/run/php/' . $domain . '-' . $phpselected . '.sock';

// Prefer domain → parent (subdomain) → default. Never emit literal
// /home/kloxo/ssl/*.{pem,key} (same Add Domain / Add Subdomain failure as Nginx).
$certbase = '/home/kloxo/ssl/default';
if (class_exists('KloxoSsl')) {
	$pref = null;
	if (!empty($certnamelist) && is_array($certnamelist)) {
		$first = reset($certnamelist);
		$pref = is_string($first) ? $first : null;
	}
	$certbase = KloxoSsl::siteCertBase((string) $domain, $pref);
} else {
	if (!empty($certnamelist) && is_array($certnamelist)) {
		$first = reset($certnamelist);
		if (is_string($first) && $first !== '' && strpos($first, '*') === false) {
			$certbase = (strpos($first, '/') === 0) ? $first : '/home/kloxo/ssl/' . $first;
		}
	}
	if (is_file($certbase . '.key') === false && is_string($domain) && $domain !== ''
		&& strpos($domain, '*') === false && is_file('/home/kloxo/ssl/' . $domain . '.key')) {
		$certbase = '/home/kloxo/ssl/' . $domain;
	}
	if (is_file($certbase . '.key') === false && is_file('/home/kloxo/ssl/default.key')) {
		$certbase = '/home/kloxo/ssl/default';
	}
}
if (strpos((string) $certbase, '*') !== false) {
	$certbase = '/home/kloxo/ssl/default';
}

$block = '';
if (!empty($blockips) && is_array($blockips)) {
	foreach ($blockips as $bip) {
		$bip = trim((string)$bip);
		if ($bip === '' || !preg_match('/^[0-9a-fA-F.:\/]+$/', $bip)) {
			continue;
		}
		$block .= "\tRequire not ip {$bip}\n";
	}
}

$extra = isset($apacheextratext) ? trim((string)$apacheextratext) : '';

$phpHandler = '';
if ($enablephp) {
	$phpHandler = "\t<FilesMatch \\.php$>\n"
		. "\t\tSetHandler \"proxy:unix:{$sock}|fcgi://localhost\"\n"
		. "\t</FilesMatch>\n"
		. "\tProxyTimeout {$timeout}\n";
}

$dir = "\tDocumentRoot \"{$root}\"\n"
	. "\t<Directory \"{$root}\">\n"
	. "\t\tOptions -Indexes +FollowSymLinks\n"
	. "\t\tAllowOverride All\n"
	. "\t\tRequire all granted\n"
	. $block
	. "\t</Directory>\n"
	. "\tDirectoryIndex {$indexorder}\n"
	// ACME HTTP-01 from DocumentRoot (same as Nginx); no Alias to /var/run.
	. "\t<Directory \"{$root}/.well-known/acme-challenge\">\n"
	. "\t\tOptions -Indexes\n"
	. "\t\tAllowOverride None\n"
	. "\t\tRequire all granted\n"
	. "\t</Directory>\n"
	. $phpHandler
	. ($enablecgi
		? "\tScriptAlias \"/cgi-bin/\" \"{$root}/cgi-bin/\"\n"
			. "\t<Directory \"{$root}/cgi-bin\">\n"
			. "\t\tOptions +ExecCGI -Indexes -FollowSymLinks\n"
			. "\t\tAllowOverride None\n"
			. "\t\tRequire all granted\n"
			. "\t\tSetHandler \"proxy:unix:/run/kloxo-cgi/{$domain}.sock|fcgi://localhost\"\n"
			. "\t</Directory>\n"
		: '')
	. ($extra !== '' ? "\t# apache extra\n{$extra}\n" : '');

?>
### begin - web of '<?=$domain;?>' - do not remove/modify this line

<VirtualHost <?=$bind;?>:<?=$httpPort;?>>
	ServerName <?=$domain;?>

	ServerAlias<?=$aliasLine;?>

<?=$dir;?>
</VirtualHost>

<?php if ($enablessl && is_file($certbase . '.key') && (is_file($certbase . '.pem') || is_file($certbase . '.crt'))) {
	$certfile = is_file($certbase . '.pem') ? $certbase . '.pem' : $certbase . '.crt';
?>
<VirtualHost <?=$bind;?>:<?=$httpsPort;?>>
	ServerName <?=$domain;?>

	ServerAlias<?=$aliasLine;?>

	SSLEngine on
	SSLCertificateFile <?=$certfile;?>

	SSLCertificateKeyFile <?=$certbase;?>.key
<?php if (is_file($certbase . '.ca')) { ?>
	SSLCertificateChainFile <?=$certbase;?>.ca
<?php } ?>
<?=$dir;?>
</VirtualHost>
<?php } ?>

### end - web of '<?=$domain;?>'
