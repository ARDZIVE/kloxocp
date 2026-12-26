<?php
declare(strict_types=1);

/**
 * Site-web helpers: Ubuntu apache2 vs RHEL httpd, nginx vs Apache units.
 * Nginx stays the default running server; apache2 is prepared and started
 * only when Switch Program selects apache. Both front PHP-FPM (no mod_php).
 */

function kloxo_web_unit(string $driver): string
{
	if ($driver === 'apache') {
		foreach (array(
			'/lib/systemd/system/apache2.service',
			'/usr/lib/systemd/system/apache2.service',
			'/etc/init.d/apache2',
		) as $u) {
			if (is_file($u)) {
				return 'apache2';
			}
		}

		return 'httpd';
	}
	if ($driver === 'nginx') {
		return 'nginx';
	}

	return $driver;
}

/** @return list<string> */
function kloxo_web_other_units(string $active): array
{
	$all = array('nginx', 'apache');
	$out = array();
	foreach ($all as $d) {
		$u = kloxo_web_unit($d);
		if ($u !== $active) {
			$out[] = $u;
		}
	}

	return array_values(array_unique($out));
}

function kloxo_web_systemctl(string $action, string $unit): int
{
	if (!preg_match('/^[A-Za-z0-9_.@-]+$/', $unit)) {
		return 1;
	}
	if (!in_array($action, array('enable', 'disable', 'start', 'stop', 'restart'), true)) {
		return 1;
	}
	$cmd = array('systemctl', $action, $unit);
	if ($action === 'disable') {
		$cmd = array('systemctl', 'disable', '--now', $unit);
	} elseif ($action === 'enable') {
		$cmd = array('systemctl', 'enable', '--now', $unit);
	}
	$p = @proc_open($cmd, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (!is_resource($p)) {
		return 127;
	}
	fclose($pipes[0]);
	stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);

	return proc_close($p);
}

function kloxo_web_switch(string $driver): void
{
	if ($driver === 'none' || $driver === '') {
		foreach (array('nginx', 'apache') as $d) {
			kloxo_web_systemctl('disable', kloxo_web_unit($d));
		}

		return;
	}
	$active = kloxo_web_unit($driver);
	foreach (kloxo_web_other_units($active) as $u) {
		kloxo_web_systemctl('disable', $u);
	}
	kloxo_web_systemctl('enable', $active);
	if ($driver === 'nginx') {
		kloxo_nginx_ubuntu_prepare();
	}
}

/** Nginx config directory. `KLOXO_NGINX_ETC` overrides it for tests. */
function kloxo_nginx_etc_dir(): string
{
	$env = getenv('KLOXO_NGINX_ETC');
	if (is_string($env) && $env !== '' && $env[0] === '/' && !str_contains($env, '..') && !str_contains($env, "\0")) {
		return rtrim($env, '/');
	}

	return '/etc/nginx';
}

/**
 * True when Ubuntu nginx is still on the distro default site, or the Kloxo
 * include is missing. Either state serves /var/www/html (often the leftover
 * Apache2 default page) for every Host, including DNSless Preview.
 */
function kloxo_nginx_ubuntu_needs_include(?string $etc = null): bool
{
	$etc = $etc !== null && $etc !== '' ? rtrim($etc, '/') : kloxo_nginx_etc_dir();
	if (!is_dir($etc)) {
		return false;
	}
	if (!is_file($etc . '/conf.d/zz-kloxo.conf')) {
		return true;
	}
	foreach (array('sites-enabled/default', 'sites-enabled/000-default') as $rel) {
		$p = $etc . '/' . $rel;
		if (is_link($p) || is_file($p)) {
			return true;
		}
	}

	return false;
}

/** True when something accepts TCP on port 80 (nginx, Apache, or the web cache). */
function kloxo_nginx_port80_answers(): bool
{
	$forced = getenv('KLOXO_NGINX_PORT80');
	if (is_string($forced) && $forced !== '' && getenv('KLOXO_NGINX_ETC')) {
		return $forced === '1';
	}
	foreach (array('tcp://127.0.0.1:80', 'tcp://[::1]:80') as $addr) {
		$s = @stream_socket_client($addr, $errno, $errstr, 1);
		if (is_resource($s)) {
			fclose($s);

			return true;
		}
	}

	return false;
}

/**
 * Heal when the Kloxo include is missing, Ubuntu's default page is still
 * served, or port 80 does not answer.
 */
function kloxo_nginx_ubuntu_needs_heal(?string $etc = null): bool
{
	if (kloxo_nginx_ubuntu_needs_include($etc)) {
		return true;
	}
	if (kloxo_nginx_serving_distro_default()) {
		return true;
	}

	return !kloxo_nginx_port80_answers();
}

function kloxo_host_has_ipv6(): bool
{
	return is_readable('/proc/net/if_inet6');
}

function kloxo_nginx_has_http2(): bool
{
	$nginx = '';
	foreach (array('/usr/sbin/nginx', '/usr/bin/nginx') as $bin) {
		if (is_executable($bin)) {
			$nginx = $bin;
			break;
		}
	}
	if ($nginx === '') {
		return false;
	}
	$got = kloxo_web_proc(array($nginx, '-V'));

	return str_contains($got['out'], 'http_v2_module');
}

function kloxo_cert_parent_name(string $domain): string
{
	$domain = strtolower(trim($domain));
	$pos = strpos($domain, '.');
	if ($pos === false) {
		return $domain;
	}

	return substr($domain, $pos + 1);
}

function kloxo_cert_basename(string $name): string
{
	$name = trim($name);
	$lower = strtolower($name);
	foreach (array('.pem', '.key', '.crt', '.ca') as $ext) {
		if (str_ends_with($lower, $ext)) {
			return substr($name, 0, -strlen($ext));
		}
	}

	return $name;
}

/** True when a Kloxo nginx defaults file exists and names a listen port. */
function kloxo_nginx_vhosts_ready(): bool
{
	$dir = '/opt/configs/nginx/conf/defaults';
	$sandbox = getenv('KLOXO_NGINX_VHOST_DIR');
	if (is_string($sandbox) && $sandbox !== '' && $sandbox[0] === '/' && !str_contains($sandbox, '..')) {
		$dir = rtrim($sandbox, '/');
	}
	if (!is_dir($dir)) {
		return false;
	}
	foreach (glob($dir . '/*.conf') ?: array() as $file) {
		$raw = is_readable($file) ? (string) @file_get_contents($file) : '';
		if ($raw !== '' && str_contains($raw, 'listen')) {
			return true;
		}
	}

	return false;
}

function kloxo_nginx_restore_distro_default(?string $etc = null): void
{
	$etc = $etc !== null && $etc !== '' ? rtrim($etc, '/') : kloxo_nginx_etc_dir();
	$enabled = $etc . '/sites-enabled/default';
	$available = $etc . '/sites-available/default';
	if (is_link($enabled) || is_file($enabled)) {
		return;
	}
	if (!is_dir($etc . '/sites-enabled')) {
		@mkdir($etc . '/sites-enabled', 0755, true);
	}
	if (is_file($available) || is_link($available)) {
		@symlink($available, $enabled);
	}
}

/**
 * True when the running nginx still serves Ubuntu's default document root.
 * `/index.nginx-debian.html` lives in `/var/www/html` and is not part of a
 * Kloxo vhost. Config files can already look correct while the old workers
 * still answer with that site.
 */
function kloxo_nginx_serving_distro_default(): bool
{
	$curl = '';
	foreach (array('/usr/bin/curl', '/bin/curl') as $bin) {
		if (is_executable($bin)) {
			$curl = $bin;
			break;
		}
	}
	if ($curl === '') {
		return false;
	}
	$got = kloxo_web_proc(array(
		$curl, '-sS', '-o', '/dev/null', '-w', '%{http_code}',
		'--max-time', '3', '--connect-timeout', '2',
		'http://127.0.0.1/index.nginx-debian.html',
	));

	return trim($got['out']) === '200';
}

/**
 * Root: load Kloxo vhosts and reload nginx when the distro default site is
 * still what port 80 serves.
 *
 * @return array{ok:bool,detail:string}
 */
function kloxo_nginx_ubuntu_heal(string $root): array
{
	$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
	if ($euid !== 0) {
		return array('ok' => false, 'detail' => 'not root');
	}
	$root = rtrim($root, '/');
	if ($root === '' || str_contains($root, '..')) {
		return array('ok' => false, 'detail' => 'bad root');
	}
	if (!kloxo_nginx_ubuntu_needs_heal()) {
		return array('ok' => true, 'detail' => 'nginx already serving Kloxo vhosts');
	}
	kloxo_nginx_ubuntu_prepare($root);
	$fix = $root . '/pscript/fixweb';
	$fixDetail = '';
	if (is_file($fix)) {
		$ran = kloxo_web_proc(array('/bin/sh', $fix, '--target=all', '--nolog'));
		if ($ran['code'] !== 0) {
			$fixDetail = 'fixweb rc=' . $ran['code'];
		}
	}
	if (!kloxo_nginx_vhosts_ready()) {
		kloxo_nginx_restore_distro_default();
		$reload = kloxo_nginx_reload_if_ok();
		$why = 'nginx vhost files were not written';
		if ($fixDetail !== '') {
			$why .= '; ' . $fixDetail;
		}
		if (empty($reload['ok'])) {
			$why .= '; ' . (string) ($reload['error'] ?? 'nginx reload failed');
		}

		return array('ok' => false, 'detail' => $why);
	}
	$reload = kloxo_nginx_reload_if_ok();
	if (empty($reload['ok'])) {
		kloxo_nginx_restore_distro_default();
		kloxo_nginx_reload_if_ok();
		$why = (string) ($reload['error'] ?? 'nginx reload failed');
		if ($fixDetail !== '') {
			$why = $fixDetail . '; ' . $why;
		}

		return array('ok' => false, 'detail' => $why);
	}
	if (!kloxo_nginx_port80_answers()) {
		kloxo_nginx_restore_distro_default();
		kloxo_nginx_reload_if_ok();
		$why = 'port 80 did not answer after the vhost reload';
		if ($fixDetail !== '') {
			$why .= '; ' . $fixDetail;
		}

		return array('ok' => false, 'detail' => $why);
	}
	if (kloxo_nginx_serving_distro_default()) {
		return array('ok' => false, 'detail' => 'nginx reloaded but still serving the distro default page');
	}

	return array('ok' => true, 'detail' => $fixDetail !== '' ? 'reloaded; ' . $fixDetail : 'nginx vhosts loaded');
}

/**
 * nginx -t, then reload. Returns the checker output on failure.
 *
 * @return array{ok:bool,error:string}
 */
function kloxo_nginx_reload_if_ok(): array
{
	$override = getenv('KLOXO_NGINX_ETC');
	if (is_string($override) && $override !== '') {
		return array('ok' => true, 'error' => '');
	}
	$nginx = '';
	foreach (array('/usr/sbin/nginx', '/usr/bin/nginx') as $bin) {
		if (is_executable($bin)) {
			$nginx = $bin;
			break;
		}
	}
	if ($nginx === '') {
		return array('ok' => false, 'error' => 'nginx binary missing');
	}
	$test = kloxo_web_proc(array($nginx, '-t'));
	if ($test['code'] !== 0) {
		$why = trim($test['out']);
		if ($why === '') {
			$why = 'nginx -t failed';
		}

		return array('ok' => false, 'error' => $why);
	}
	$reload = kloxo_web_proc(array('systemctl', 'reload', 'nginx'));
	if ($reload['code'] !== 0) {
		$why = trim($reload['out']);
		if ($why === '') {
			$why = 'systemctl reload nginx failed';
		}

		return array('ok' => false, 'error' => $why);
	}

	return array('ok' => true, 'error' => '');
}

/**
 * @param list<string> $argv
 * @return array{code:int,out:string}
 */
function kloxo_web_proc(array $argv): array
{
	if ($argv === array() || !is_string($argv[0]) || $argv[0] === '') {
		return array('code' => 127, 'out' => 'empty command');
	}
	$spec = array(
		0 => array('file', '/dev/null', 'r'),
		1 => array('pipe', 'w'),
		2 => array('pipe', 'w'),
	);
	$p = @proc_open($argv, $spec, $pipes);
	if (!is_resource($p)) {
		return array('code' => 127, 'out' => 'cannot run ' . $argv[0]);
	}
	$out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);

	return array('code' => proc_close($p), 'out' => $out);
}

/**
 * Ubuntu/Debian nginx keeps distro nginx.conf + sites-enabled/default.
 * Without Kloxo includes, Host headers fall through to /var/www/html
 * (often the leftover "Apache2 Ubuntu Default Page") even though nginx is
 * the selected web driver. Copy templates, install a conf.d include, and
 * drop the Ubuntu default site. Does not replace /etc/nginx/nginx.conf.
 */
function kloxo_nginx_ubuntu_prepare(?string $root = null): void
{
	$etc = kloxo_nginx_etc_dir();
	if (!is_file('/etc/debian_version') && !is_dir($etc)) {
		return;
	}
	$root = $root !== null && $root !== ''
		? rtrim($root, '/')
		: (string)(getenv('KLOXO_ROOT') ?: '/opt/kloxo');
	$src = $root . '/file/nginx';
	$dst = '/opt/configs/nginx';
	$sandbox = getenv('KLOXO_NGINX_ETC');
	$sandbox = is_string($sandbox) && $sandbox !== '';
	if (!$sandbox && is_dir($src)) {
		if (!is_dir($dst)) {
			@mkdir($dst, 0755, true);
		}
		$p = @proc_open(
			array('cp', '-a', $src . '/.', $dst . '/'),
			array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
			$pipes
		);
		if (is_resource($p)) {
			fclose($pipes[0]);
			stream_get_contents($pipes[1]);
			stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			proc_close($p);
		}
	}
	foreach (array(
		$dst . '/conf/domains',
		$dst . '/conf/defaults',
		$dst . '/conf/customs',
		$etc . '/conf.d',
	) as $d) {
		if (!is_dir($d)) {
			@mkdir($d, 0755, true);
		}
	}
	$must = $dst . '/conf/customs/_must-exists_.conf';
	if (!is_file($must)) {
		@file_put_contents($must, "## placeholder\n");
	}
	// CentOS ~kloxo.conf is a full http{} fragment (default_type, log_format,
	// domain includes). Ubuntu already has mime/default_type in nginx.conf and
	// domain includes in zz-kloxo.conf; leaving ~kloxo.conf active makes
	// nginx -t fail with duplicate directives. Keep its cache/limit/log_format
	// pieces as aa-kloxo-http.conf (loads before zz-kloxo.conf).
	$centosInc = $etc . '/conf.d/~kloxo.conf';
	if (is_file($centosInc)) {
		@rename($centosInc, $centosInc . '.disabled');
	}
	@unlink($etc . '/conf.d/zz-kloxo-logformat.conf');
	$httpExtra = $etc . '/conf.d/aa-kloxo-http.conf';
	$httpBody = "# Generated by Kloxo CP for Ubuntu. Do not commit.\n"
		. "log_format main '\$remote_addr - \$remote_user [\$time_local] \"\$request\" '\n"
		. "\t'\$status \$body_bytes_sent \"\$http_referer\" '\n"
		. "\t'\"\$http_user_agent\" \"\$http_x_forwarded_for\"';\n"
		. "large_client_header_buffers 4 256k;\n"
		. "limit_conn_zone \$binary_remote_addr zone=conn_limit_per_ip:10m;\n"
		. "limit_req_zone \$binary_remote_addr zone=req_limit_per_ip:10m rate=50r/s;\n"
		. "geo \$nolimit {\n\tdefault 1;\n\t127.0.0.1/32 0;\n}\n"
		. "proxy_cache_path /var/cache/nginx-proxy levels=1:2 keys_zone=pcache:10m max_size=1024m inactive=1h;\n"
		. "proxy_temp_path /var/cache/nginx/proxy_temp 1 2;\n"
		. "fastcgi_cache_path /var/cache/nginx-fastcgi levels=1:2 keys_zone=fcache:10m max_size=1024m inactive=1h;\n"
		. "fastcgi_temp_path /var/cache/nginx/fastcgi_temp 1 2;\n";
	$httpCur = is_readable($httpExtra) ? (string)@file_get_contents($httpExtra) : '';
	if ($httpCur !== $httpBody) {
		@file_put_contents($httpExtra, $httpBody);
	}
	if (!$sandbox) {
		foreach (array(
			'/var/cache/nginx-proxy',
			'/var/cache/nginx-fastcgi',
			'/var/cache/nginx/proxy_temp',
			'/var/cache/nginx/fastcgi_temp',
		) as $cacheDir) {
			if (!is_dir($cacheDir)) {
				@mkdir($cacheDir, 0755, true);
			}
		}
	}
	$inc = $etc . '/conf.d/zz-kloxo.conf';
	$body = "include /opt/configs/nginx/conf/defaults/*.conf;\n"
		. "include /opt/configs/nginx/conf/domains/*.conf;\n"
		. "include /opt/configs/nginx/conf/customs/*.conf;\n";
	$cur = is_readable($inc) ? (string)@file_get_contents($inc) : '';
	if ($cur !== $body) {
		@file_put_contents($inc, $body);
	}
	// Leave the Ubuntu default site in place until Kloxo vhost files exist.
	// Dropping it first, then failing to write those files, leaves nginx
	// running with nothing on port 80.
	// CentOS template / leftover fixweb may have written "user apache;" into the
	// distro nginx.conf; that user does not exist on Ubuntu and nginx fails to start.
	kloxo_nginx_ubuntu_fix_user($etc . '/nginx.conf');
}

/**
 * Ensure /etc/nginx/nginx.conf runs as www-data on Debian/Ubuntu.
 * Rewrites a CentOS-style "user apache;" left by an old fixweb copy.
 */
function kloxo_nginx_ubuntu_fix_user(string $conf = '/etc/nginx/nginx.conf'): bool
{
	if (!is_file('/etc/debian_version') || !is_readable($conf) || !is_writable($conf)) {
		return false;
	}
	$raw = (string)@file_get_contents($conf);
	if ($raw === '' || !preg_match('/^\s*user\s+apache\s*;/m', $raw)) {
		return false;
	}
	$fixed = preg_replace('/^\s*user\s+apache\s*;/m', 'user www-data;', $raw, 1);
	if (!is_string($fixed) || $fixed === $raw) {
		return false;
	}
	$tmp = $conf . '.tmp.' . getmypid();
	if (@file_put_contents($tmp, $fixed) === false) {
		return false;
	}
	@chmod($tmp, 0644);
	if (!@rename($tmp, $conf)) {
		@unlink($tmp);
		return false;
	}

	return true;
}

function kloxo_apache_token(string $s): string
{
	return (string)preg_replace('/[^A-Za-z0-9._*-]+/', '', $s);
}

function kloxo_fpm_sock(string $phpselected, string $user, string $domain = ''): string
{
	$phpfpm = __DIR__ . '/kloxo_phpfpm.php';
	$phpver = __DIR__ . '/kloxo_phpver.php';
	if (!class_exists('KloxoPhpfpm', false) && is_readable($phpfpm)) {
		include_once $phpver;
		include_once $phpfpm;
	}
	if (class_exists('KloxoPhpfpm', false)) {
		try {
			if ($domain !== '') {
				return KloxoPhpfpm::socketPath($phpselected, $user, $domain);
			}
			$series = '';
			if (class_exists('KloxoPhpver', false)) {
				$id = KloxoPhpver::isDistroId($phpselected) ? $phpselected : KloxoPhpver::activeId();
				$series = KloxoPhpver::idToSeries($id);
			}
			if ($series !== '') {
				return KloxoPhpfpm::distroSocket($series);
			}
		} catch (Throwable $e) {
		}
	}
	$php = kloxo_apache_token($phpselected !== '' ? $phpselected : 'php');
	$u = kloxo_apache_token($user);
	if ($domain !== '') {
		$d = kloxo_apache_token($domain);

		return '/run/php/' . $d . '-' . $php . '.sock';
	}

	return '/opt/configs/php-fpm/sock/' . $php . '-' . $u . '.sock';
}

function kloxo_apache_sock(string $phpselected, string $user, string $domain = ''): string
{
	return kloxo_fpm_sock($phpselected, $user, $domain);
}
