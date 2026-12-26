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
 * served, port 80 does not answer, a panel domain has no server block, or a
 * named Host still receives the Kloxo catch-all page.
 */
function kloxo_nginx_ubuntu_needs_heal(?string $etc = null): bool
{
	if (kloxo_nginx_ubuntu_needs_include($etc)) {
		return true;
	}
	if (kloxo_nginx_serving_distro_default()) {
		return true;
	}
	if (!kloxo_nginx_port80_answers()) {
		return true;
	}
	if (kloxo_nginx_domain_vhosts_incomplete()) {
		return true;
	}

	return kloxo_nginx_any_domain_gets_default_site();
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

/** Nginx domain config directory. `KLOXO_NGINX_DOMAIN_DIR` overrides it for tests. */
function kloxo_nginx_domain_dir(): string
{
	$sandbox = getenv('KLOXO_NGINX_DOMAIN_DIR');
	if (is_string($sandbox) && $sandbox !== '' && $sandbox[0] === '/' && !str_contains($sandbox, '..')) {
		return rtrim($sandbox, '/');
	}

	return '/opt/configs/nginx/conf/domains';
}

/** True when a rendered domain config contains a server block for that name. */
function kloxo_nginx_domain_conf_has_server(string $conf, string $domain): bool
{
	$domain = strtolower(trim($domain));
	if ($domain === '' || !str_contains($conf, 'server {') || !str_contains($conf, 'server_name')) {
		return false;
	}
	if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,252}$/', $domain) !== 1) {
		return false;
	}

	return (bool) preg_match('/server_name\s+[^;]*\b' . preg_quote($domain, '/') . '\b/i', $conf);
}

/**
 * Panel domains that must have an nginx vhost.
 *
 * @return list<string>
 */
function kloxo_nginx_panel_domains(): array
{
	$path = getenv('KLOXO_PANEL_SQLITE');
	if (!is_string($path) || $path === '' || $path[0] !== '/' || str_contains($path, '..')) {
		$path = '/var/lib/kloxo/panel.sqlite';
	}
	if (!is_readable($path)) {
		return array();
	}
	try {
		$pdo = new PDO('sqlite:' . $path, null, null, array(
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		));
		$rows = $pdo->query('SELECT nname FROM domain');
		if ($rows === false) {
			return array();
		}
		$out = array();
		foreach ($rows as $row) {
			$name = strtolower(trim((string) ($row['nname'] ?? '')));
			if ($name === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,252}$/', $name) !== 1) {
				continue;
			}
			$out[$name] = true;
		}

		return array_keys($out);
	} catch (Throwable $e) {
		return array();
	}
}

/** Nginx globals directory. `KLOXO_NGINX_GLOBALS` overrides it for tests. */
function kloxo_nginx_globals_dir(): string
{
	$sandbox = getenv('KLOXO_NGINX_GLOBALS');
	if (is_string($sandbox) && $sandbox !== '' && $sandbox[0] === '/' && !str_contains($sandbox, '..')) {
		return rtrim($sandbox, '/');
	}

	return '/opt/configs/nginx/conf/globals';
}

/**
 * Domain vhosts include listen_nonssl.conf, stats.conf and switch_standard.conf.
 * Those names are copies made by the defaults template. Create any missing copy
 * so nginx -t can load the domain configs.
 */
function kloxo_nginx_ensure_generated_globals(?string $root = null): void
{
	$dir = kloxo_nginx_globals_dir();
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
	$root = $root !== null && $root !== ''
		? rtrim($root, '/')
		: (string) (getenv('KLOXO_ROOT') ?: '/opt/kloxo');
	$front = !is_file($root . '/etc/flag/webcache_front.flg');
	$map = array(
		'listen_nonssl' => $front ? 'listen_nonssl_front' : 'listen_nonssl_back',
		'listen_ssl' => $front ? 'listen_ssl_front' : 'listen_ssl_back',
		'listen_nonssl_default' => $front ? 'listen_nonssl_front_default' : 'listen_nonssl_back_default',
		'listen_ssl_default' => $front ? 'listen_ssl_front_default' : 'listen_ssl_back_default',
		'switch_standard' => 'php-fpm_standard',
		'switch_wildcards' => 'php-fpm_wildcards',
		'switch_standard_ssl' => 'php-fpm_standard_ssl',
		'switch_wildcards_ssl' => 'php-fpm_wildcards_ssl',
		'stats' => 'stats_awstats',
	);
	foreach ($map as $dest => $src) {
		$to = $dir . '/' . $dest . '.conf';
		if (is_file($to) && filesize($to) > 0) {
			continue;
		}
		$from = $dir . '/' . $src . '.conf';
		if (!is_readable($from)) {
			$from = $root . '/file/nginx/conf/globals/' . $src . '.conf';
		}
		if (is_readable($from)) {
			@copy($from, $to);
		}
	}
}

/**
 * Panel domain rows used to place a vhost.
 *
 * @return list<array{nname:string,customer_name:string,docroot:string,php_selected:string}>
 */
function kloxo_nginx_panel_domain_rows(): array
{
	$path = getenv('KLOXO_PANEL_SQLITE');
	if (!is_string($path) || $path === '' || $path[0] !== '/' || str_contains($path, '..')) {
		$path = '/var/lib/kloxo/panel.sqlite';
	}
	if (!is_readable($path)) {
		return array();
	}
	try {
		$pdo = new PDO('sqlite:' . $path, null, null, array(
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		));
		$cols = array();
		foreach ($pdo->query('PRAGMA table_info(domain)') ?: array() as $col) {
			$cols[(string) ($col['name'] ?? '')] = true;
		}
		$want = array('nname');
		foreach (array('customer_name', 'docroot', 'php_selected') as $c) {
			if (isset($cols[$c])) {
				$want[] = $c;
			}
		}
		$rows = $pdo->query('SELECT ' . implode(', ', $want) . ' FROM domain');
		if ($rows === false) {
			return array();
		}
		$out = array();
		foreach ($rows as $row) {
			$name = strtolower(trim((string) ($row['nname'] ?? '')));
			if ($name === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,252}$/', $name) !== 1) {
				continue;
			}
			$out[] = array(
				'nname' => $name,
				'customer_name' => trim((string) ($row['customer_name'] ?? '')),
				'docroot' => trim((string) ($row['docroot'] ?? '')),
				'php_selected' => trim((string) ($row['php_selected'] ?? '')),
			);
		}

		return $out;
	} catch (Throwable $e) {
		return array();
	}
}

function kloxo_nginx_domain_docroot(array $row): string
{
	$home = getenv('KLOXO_HOME_ROOT');
	if (!is_string($home) || $home === '' || $home[0] !== '/' || str_contains($home, '..')) {
		$home = '/home';
	}
	$user = (string) ($row['customer_name'] ?? '');
	$doc = trim((string) ($row['docroot'] ?? ''), '/');
	$domain = (string) ($row['nname'] ?? '');
	if ($user === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $user) !== 1) {
		return '';
	}
	if ($doc === '' || str_contains($doc, '..') || str_contains($doc, "\0")) {
		$doc = $domain;
	}
	if ($doc === '' || preg_match('#^[A-Za-z0-9._/-]+$#', $doc) !== 1) {
		return '';
	}

	return rtrim($home, '/') . '/' . $user . '/' . $doc;
}

function kloxo_nginx_domain_php_socket(array $row): string
{
	$domain = (string) ($row['nname'] ?? '');
	$php = strtolower((string) ($row['php_selected'] ?? ''));
	if ($php === '' || $php === 'php') {
		$php = 'php8.3';
	}
	if (preg_match('/^php[0-9]+\.[0-9]+$/', $php) !== 1) {
		$php = 'php8.3';
	}
	$sockDir = getenv('KLOXO_PHP_SOCK_DIR');
	if (!is_string($sockDir) || $sockDir === '' || $sockDir[0] !== '/') {
		$sockDir = '/run/php';
	}
	$domainSock = $sockDir . '/' . $domain . '-' . $php . '.sock';
	if (is_file($domainSock) || getenv('KLOXO_NGINX_DOMAIN_DIR')) {
		return $domainSock;
	}
	foreach (glob($sockDir . '/' . $domain . '-php*.sock') ?: array() as $found) {
		return $found;
	}
	$distro = $sockDir . '/' . $php . '-fpm.sock';
	if (is_file($distro)) {
		return $distro;
	}
	foreach (glob($sockDir . '/php*-fpm.sock') ?: array() as $found) {
		if (!str_ends_with($found, '/php-fpm.sock')) {
			return $found;
		}
	}

	return $domainSock;
}

/**
 * Write a direct nginx vhost when the full domain template left no server block.
 * Preview fetches HTTP on the site port, so this block is enough for the site root.
 */
function kloxo_nginx_write_missing_domain_vhosts(): int
{
	$dir = kloxo_nginx_domain_dir();
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
	$root = (string) (getenv('KLOXO_ROOT') ?: '/opt/kloxo');
	$back = is_file($root . '/etc/flag/webcache_front.flg');
	$written = 0;
	foreach (kloxo_nginx_panel_domain_rows() as $row) {
		$domain = $row['nname'];
		$file = $dir . '/' . $domain . '.conf';
		$raw = is_readable($file) ? (string) @file_get_contents($file) : '';
		if (kloxo_nginx_domain_conf_has_server($raw, $domain)) {
			continue;
		}
		$doc = kloxo_nginx_domain_docroot($row);
		if ($doc === '') {
			continue;
		}
		$sock = kloxo_nginx_domain_php_socket($row);
		$listen = $back
			? "\tlisten 127.0.0.1:8081;\n"
			: "\tlisten 80;\n\tlisten [::]:80;\n";
		$body = "### begin - web of '{$domain}' - fallback\n"
			. "server {\n"
			. $listen
			. "\tserver_name {$domain} www.{$domain};\n"
			. "\troot {$doc};\n"
			. "\tindex index.php index.html index.htm;\n"
			. "\tlocation / {\n"
			. "\t\ttry_files \$uri \$uri/ /index.php?\$query_string;\n"
			. "\t}\n"
			. "\tlocation ~ \\.php\$ {\n"
			. "\t\tinclude /etc/nginx/fastcgi_params;\n"
			. "\t\tfastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;\n"
			. "\t\tfastcgi_pass unix:{$sock};\n"
			. "\t}\n"
			. "}\n"
			. "### end - web of '{$domain}'\n";
		if (@file_put_contents($file, $body) !== false) {
			$written++;
		}
	}

	return $written;
}

/** True when a panel domain has no nginx config with a matching server_name. */
function kloxo_nginx_domain_vhosts_incomplete(): bool
{
	$domains = kloxo_nginx_panel_domains();
	if ($domains === array()) {
		return false;
	}
	$dir = kloxo_nginx_domain_dir();
	foreach ($domains as $domain) {
		$file = $dir . '/' . $domain . '.conf';
		$raw = is_readable($file) ? (string) @file_get_contents($file) : '';
		if (!kloxo_nginx_domain_conf_has_server($raw, $domain)) {
			return true;
		}
	}

	return false;
}

/** True when the response body is the Kloxo catch-all page. */
function kloxo_nginx_body_is_default_site(string $body): bool
{
	return str_contains($body, '<h1>Kloxo CP</h1>') && str_contains($body, '<p>Default site.</p>');
}

/**
 * True when loopback nginx still answers a panel domain with the catch-all page.
 * Skipped in the nginx-etc sandbox unless KLOXO_NGINX_CATCHALL is set.
 */
function kloxo_nginx_any_domain_gets_default_site(): bool
{
	if (getenv('KLOXO_NGINX_ETC')) {
		return getenv('KLOXO_NGINX_CATCHALL') === '1';
	}
	$domains = kloxo_nginx_panel_domains();
	$n = 0;
	foreach ($domains as $domain) {
		if ($n >= 5) {
			break;
		}
		$n++;
		if (kloxo_nginx_domain_gets_default_site($domain)) {
			return true;
		}
	}

	return false;
}

function kloxo_nginx_domain_gets_default_site(string $domain): bool
{
	$domain = strtolower(trim($domain));
	if ($domain === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,252}$/', $domain) !== 1) {
		return false;
	}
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
		$curl, '-sS', '--max-time', '3', '--connect-timeout', '2',
		'-H', 'Host: ' . $domain,
		'http://127.0.0.1/',
	));

	return kloxo_nginx_body_is_default_site($got['out']);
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
	kloxo_nginx_ensure_generated_globals($root);
	$fix = $root . '/pscript/fixweb';
	$fixDetail = '';
	if (is_file($fix)) {
		$ran = kloxo_web_proc(array('/bin/sh', $fix, '--target=all', '--server=all', '--nolog'));
		if ($ran['code'] !== 0) {
			$fixDetail = 'fixweb rc=' . $ran['code'];
		}
	}
	if (kloxo_nginx_domain_vhosts_incomplete()) {
		$wrote = kloxo_nginx_write_missing_domain_vhosts();
		if ($wrote > 0) {
			$fixDetail = trim($fixDetail . ' fallback vhosts=' . $wrote);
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
	if (kloxo_nginx_domain_vhosts_incomplete()) {
		$why = 'nginx domain vhosts are missing a server block';
		if ($fixDetail !== '') {
			$why .= '; ' . $fixDetail;
		}

		return array('ok' => false, 'detail' => $why);
	}
	if (kloxo_nginx_any_domain_gets_default_site()) {
		$why = 'nginx still serves the Kloxo default site for a panel domain';
		if ($fixDetail !== '') {
			$why .= '; ' . $fixDetail;
		}

		return array('ok' => false, 'detail' => $why);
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
	kloxo_nginx_ensure_generated_globals($root);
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
