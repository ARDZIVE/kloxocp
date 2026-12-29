<?php

class web__ extends lxDriverClass
{
	function __construct()
	{
	}

	static function uninstallMeTrue($drivertype = null)
	{
		setAllInactivateWebServer();
	}

	static function installMeTrue($drivertype = null)
	{
		if ($drivertype === 'none') {
			return;
		}

		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_web.php';
		self::setBaseWebConfig((string)$drivertype);
		kloxo_web_switch((string)$drivertype);

		if (!is_file('/etc/debian_version')) {
			self::setInstallPhpfpm();
			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('sh', '/script/fixweb', '--target=defaults'));
			}
		} elseif (function_exists('kloxo_exec_argv')
			&& ((string) $drivertype === 'nginx' || (string) $drivertype === 'apache')) {
			// Ubuntu: regenerate defaults + domain vhosts after Switch Program
			// (nginx: conf.d includes; apache: install-apache templates). Runs
			// on kloxo-backend as root — panel FPM cannot write /etc or reload.
			kloxo_exec_argv(array('sh', '/script/fixweb', '--target=defaults', '--server=localhost'));
			kloxo_exec_argv(array('sh', '/script/fixweb', '--target=domains', '--server=localhost'));
		}

		createRestartFile("restart-web");
	}

	static function setBaseWebConfig($webtype)
	{
		// Apache: templates + install-apache. Nginx on Ubuntu: kloxo_nginx_ubuntu_prepare
		// (via kloxo_web_switch) — do not overwrite distro nginx.conf here.
		if ($webtype === 'apache') {
			setCopyWebConfFiles($webtype);
		}
	}

	static function setUnnstallPhpfpm()
	{
		// MR -- change to it for speedup process
		// CentOS yum php-fpm remove removed; site PHP is managed by install-site-php / apt.
	}

	static function setInstallPhpfpm()
	{
		if (!file_exists("/opt/configs/php-fpm")) {
			// argv / mkdir — no shell (security FF4).
			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('mkdir', '-p', '--', '/opt/configs/php-fpm'));
			} else {
				@mkdir('/opt/configs/php-fpm', 0755, true);
			}
		}

		if (function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('cp', '-rf', '--', '../file/php-fpm/.', '/opt/configs/php-fpm'));
		}

		if (version_compare(getPhpVersion(), "5.3.2", ">")) {
			lxfile_cp(getLinkCustomfile("/opt/configs/php-fpm/etc", "php53-fpm.conf"), "/etc/php-fpm.conf");

			if (file_exists("/etc/php-fpm.d")) {
				if (!file_exists("/etc/php-fpm.d/default.conf")) {
					lxfile_cp("/opt/configs/php-fpm/etc/php-fpm.d/default.conf", "/etc/php-fpm.d/default.conf");
				}

				if (!file_exists("/etc/php-fpm.d/www.conf")) {
					lxfile_cp("/opt/configs/php-fpm/etc/php-fpm.d/www.conf", "/etc/php-fpm.d/www.conf");
				}
			}
		} else {
			lxfile_cp(getLinkCustomfile("/opt/configs/php-fpm/etc", "php-fpm.conf"), "/etc/php-fpm.conf");

			// MR -- php 5.2 from centalt not create this pid but php-fpm installed!
			if (!file_exists("/var/run/php-fpm/php-fpm.pid")) {
				lxfile_mkdir("/var/run/php-fpm");
				@file_put_contents('/var/run/php-fpm/php-fpm.pid', "2265\n");
			}
		}

	//	lxshell_return("chkconfig", "php-fpm", "on");
		if (is_executable("/bin/systemctl") || is_executable("/usr/bin/systemctl")) {
			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('systemctl', 'enable', 'php-fpm'));
			}
		}
	}

	function createConfFile()
	{
		global $gbl;

		$this->clearDomainIpAddress();

		$input = array();

		$input['domainname'] = $this->getDomainname();
		$input['user'] = $this->getUser();

		if ((!$input['domainname']) || (!$input['user'])) {
			return null;
		}

		$userLib = dirname(__DIR__, 2) . '/lib/php/kloxo_client_unix.php';
		if (is_readable($userLib)) {
			include_once $userLib;
		}
		if (class_exists('KloxoClientUnix', false)) {
			try {
				KloxoClientUnix::ensureUnixName((string) $input['user']);
			} catch (Throwable $e) {
			}
		}

		$input['wildcards'] = $this->isWildcards();
		$input['indexorder'] = $this->getIndexFileOrder();
		$input['parkdomains'] = $this->getParkDomains();
		$input['serveraliases'] = $this->getServerAliases();
		$input['dirprotect'] = $this->getDirprotect();
		$input['dirindex'] = $this->getDirIndex();
		$input['certnamelist'] = ($this->getSslCertNameList()) ?
			$this->getSslCertNameList() : $this->getSslCertNameList('*');
		// Empty IP/SSL table → nginx/apache domain templates print begin/end
		// only (no server{}). Fallback so HTTP still works (mesrob.com case).
		// Never use cert basename '*': nginx -t then loads /home/kloxo/ssl/*.pem
		// and Add Domain / Add Subdomain fails. Resolve to a real basename here
		// so even a stale /opt/configs/.../domains.conf.tpl that does
		// "/home/kloxo/ssl/{$certname}" cannot emit *.pem. Webcache expects a
		// basename (not an absolute path).
		if (!is_array($input['certnamelist']) || count($input['certnamelist']) === 0) {
			$fallback = (isset($input['domainname']) && is_string($input['domainname'])
				&& $input['domainname'] !== '')
				? $input['domainname'] : 'default';
			$input['certnamelist'] = array('*' => $fallback);
		}
		$input['certnamelist'] = self::resolveCertNameListBasenames(
			(string) ($input['domainname'] ?? ''),
			$input['certnamelist']
		);

		$input['stats'] = $this->getStats();
		$input['wwwredirect'] = $this->getWwwRedirect();
		$input['httpsredirect'] = $this->getHttpsRedirect();
		$input['domainredirect'] = $this->getRedirectDomains();

		$input['webselected'] = $this->getWebSelected();
		$input['phpselected'] = $this->getPhpSelected();
		$input['timeout'] = $this->getWebTimeout();

		$input['microcache_time'] = $this->getMicrocacheTime();
		$input['microcache_insert_into'] = $this->getMicrocacheInsertInto();

		$input['general_header'] = $this->getGeneralHeader();
		$input['https_header'] = $this->getHttpsHeader();
		$input['static_files_expire'] = $this->getStaticFilesExpire();

		$input['disable_pagespeed'] = $this->getDisablePagespeed();
		$input['pagespeed_ready'] = $this->getPagespeedReady();

		$input['apacheextratext'] = $this->getApacheExtraText();
		$input['lighttpdextratext'] = $this->getLighttpdExtraText();
		$input['nginxextratext'] = $this->getNginxExtraText();

		$input['disabled'] = $this->getDisabled();
		$input['extrabasedir'] = $this->AddExtraBaseDir();
		$input['blockips'] = $this->getBlockIP();

		$input['webmailremote'] = $this->getWebmailInfo('remote');
		$input['webmailapp'] = $this->getWebmailInfo('app');

		$input['rootpath'] = $this->main->getFullDocRoot();

		$input['phpcgitype'] = $this->getPhpCgiType();
		$input['fastcgichildren'] = $this->getFastcgiChildren();
		$input['fastcgimaxprocs'] = $this->getFastcgiMaxProcs();

		$input['setdomains'] = true;

		$input['redirectionlocal'] = $this->getRedirectionLocal();
		$input['redirectionremote'] = $this->getRedirectionRemote();

		$input['phptype'] = self::getPhptype();

		$input['webcache'] = $gbl->getSyncClass('localhost', $this->main->__syncserver, 'webcache');

		$input['enablecgi'] = $this->getEnableCGI();
		$input['enablephp'] = $this->getEnablePhp();
		$input['enablessl'] = $this->getEnableSsl();
		$input['enablestats'] = $this->getEnableStats();

		$input['kloxoportnonssl'] = get_kloxo_port('nonssl');
		$input['kloxoportssl'] = get_kloxo_port('ssl');

		$input['driverlist'] = getAllRealWebDriverList();
		$input['driver'] = getWebDriverList();

		$this->syncUbuntuPhpPool();
		$this->syncCgi((string) $input['domainname'], (string) $input['user'], !empty($input['enablecgi']));

		self::setCreateConfFile($input);

		$this->validateUbuntuWebConfig();

		$this->setLogfile();

		$st = "/home/kloxo/httpd/default/{$input['domainname']}";

		if (!file_exists($st)) {
			lxfile_symlink($input['rootpath'], $st);
		}
	}

// MR -- (1) related to create conf file

	function updateMainConfFile()
	{
		global $gbl;

		$input = array();

		$input['setdefaults'] = 'init';
		$input['indexorder'] = self::getIndexFileOrderDefault();
		$input['certnamelist'] = $this->getSslCertNameList('*');
		if (!is_array($input['certnamelist']) || count($input['certnamelist']) === 0) {
			$input['certnamelist'] = array('*' => 'default');
		}
		$input['certnamelist'] = self::resolveCertNameListBasenames('default', $input['certnamelist']);
		$input['certnamelistfree'] = $this->getSslCertNameList('free');
		$input['userlist'] = $this->getUserList();

		$input['phptype'] = self::getPhptype();

		$input['webcache'] = $gbl->getSyncClass('localhost', $this->main->__syncserver, 'webcache');

		$input['stats'] = $this->getStats();

		$input['driverlist'] = getAllWebDriverList();
		$input['driver'] = getWebDriverList();

		self::setCreateConfFile($input);
	}

	/**
	 * Map certnamelist values to existing basenames under /home/kloxo/ssl.
	 * Never leaves '*' (stale Nginx templates turn that into *.pem and nginx -t fails).
	 *
	 * @param array<string|int, mixed> $list
	 * @return array<string|int, string>
	 */
	static function resolveCertNameListBasenames($domainname, $list)
	{
		$out = array();
		$dom = is_string($domainname) ? $domainname : '';
		foreach ((array) $list as $ip => $certname) {
			$pref = is_string($certname) ? $certname : null;
			if (class_exists('KloxoSsl')) {
				$base = KloxoSsl::siteCertBase($dom, $pref);
				$bn = basename($base);
			} else {
				$bn = is_string($pref) ? basename($pref) : 'default';
			}
			if ($bn === '' || str_contains($bn, '*') || str_contains($bn, '/')
				|| str_contains($bn, '..') || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $bn)) {
				$bn = 'default';
			}
			$out[$ip] = $bn;
		}
		if ($out === array()) {
			$out['*'] = 'default';
		}

		return $out;
	}

	/**
	 * Refresh /opt/configs/<driver>/tpl/<name> from the program tree when the
	 * install copy is missing or older. Skips custom.<name>. Used so upcp of
	 * file/nginx/tpl is not ignored by a stale /opt/configs copy.
	 */
	static function syncWebTplFromProgram($driver, $tplName)
	{
		global $sgbl;

		$driver = preg_replace('/[^a-z0-9_-]/i', '', (string) $driver);
		$tplName = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $tplName);
		if ($driver === '' || $tplName === '') {
			return;
		}
		$root = '';
		if (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root)) {
			$root = rtrim((string) $sgbl->__path_program_root, '/');
		}
		if ($root === '') {
			$env = getenv('KLOXO_ROOT');
			$root = is_string($env) && $env !== '' ? rtrim($env, '/') : '/opt/kloxo';
		}
		$src = "{$root}/file/{$driver}/tpl/{$tplName}";
		$dstDir = "/opt/configs/{$driver}/tpl";
		$dst = "{$dstDir}/{$tplName}";
		$custom = "{$dstDir}/custom.{$tplName}";
		if (!is_file($src) || is_file($custom)) {
			return;
		}
		if (!is_dir($dstDir) && !@mkdir($dstDir, 0755, true) && !is_dir($dstDir)) {
			return;
		}
		$need = !is_file($dst);
		if (!$need) {
			$sm = @filemtime($src);
			$dm = @filemtime($dst);
			$need = ($sm !== false && $dm !== false && $sm > $dm);
		}
		if (!$need && is_file($dst)) {
			$dstBody = (string) @file_get_contents($dst);
			$srcBody = (string) @file_get_contents($src);
			if (str_contains($srcBody, 'siteCertBase') && !str_contains($dstBody, 'siteCertBase')) {
				$need = true;
			}
		}
		if ($need) {
			@copy($src, $dst);
		}
	}

	static function getWebmailAppDefault()
	{
		global $login;

		$webmailapp = (isset($login->getObject('general')->generalmisc_b->webmail_system_default)) ?
			$login->getObject('general')->generalmisc_b->webmail_system_default : null;

		// Roundcube is the unique default; map empty/legacy chooser to it.
		if (($webmailapp === '--chooser--') || (!$webmailapp)) {
			$ret = 'roundcube';
		} else {
			$ret = $webmailapp;
		}

		return $ret;
	}

	function syncCgi(string $domain, string $user, bool $enabled): void
	{
		$lib = dirname(__DIR__, 2) . '/lib/php/kloxo_cgi.php';
		if (is_readable($lib)) {
			include_once $lib;
		}
		if (!class_exists('KloxoCgi', false)) {
			return;
		}
		$root = '';
		try {
			$root = (string) $this->main->getFullDocRoot();
		} catch (Throwable $e) {
			$root = '';
		}
		if ($root !== '') {
			KloxoCgi::ensureFolder($root, $user);
		}
		if (!$enabled) {
			KloxoCgi::remove($domain);
			return;
		}
		$ready = KloxoCgi::ensure($domain, $user);
		if (empty($ready['ok']) && function_exists('log_log')) {
			log_log('error', 'cgi: ' . (string) ($ready['error'] ?? 'not ready'));
		}
	}

	function syncUbuntuPhpPool()
	{
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_ipaddr.php';
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpver.php';
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpfpm.php';
		if (!KloxoIpaddr::isUbuntu()) {
			return;
		}
		$domain = $this->getDomainname();
		$user = $this->getUser();
		if (!$domain || !$user) {
			return;
		}
		$id = $this->getPhpSelected();
		$series = KloxoPhpver::idToSeries((string) $id);
		if ($series === '') {
			return;
		}
		$server = 'localhost';
		if (isset($this->main->syncserver) && is_string($this->main->syncserver) && $this->main->syncserver !== '') {
			$server = $this->main->syncserver;
		} elseif (isset($this->main->__syncserver) && is_string($this->main->__syncserver) && $this->main->__syncserver !== '') {
			$server = $this->main->__syncserver;
		}
		$args = array((string) $domain, (string) $user, $series, (string) $id);
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 0;
		// Panel PHP-FPM is lxlabs. A full web-object sync is large and often
		// never reaches kloxo-backend; send only this call (same pattern as
		// Service__Linux::controlUnit).
		if ($euid !== 0 && function_exists('rl_exec_get')) {
			try {
				$got = rl_exec_get(null, $server, array('KloxoPhpfpm', 'applyDomain'), $args, false);
			} catch (lxException $e) {
				throw $e;
			} catch (Throwable $e) {
				throw new lxException('Could not change PHP version: ' . $e->getMessage(), '', $domain);
			}
			if (!is_array($got) || empty($got['ok'])) {
				$why = 'kloxo-backend (127.0.0.1:7776) did not handle the request';
				if (is_array($got) && isset($got['error']) && (string) $got['error'] !== '' && (string) $got['error'] !== 'not root') {
					$why = (string) $got['error'];
				}
				throw new lxException('Could not change PHP version: ' . $why, '', $domain);
			}

			return;
		}
		try {
			$got = KloxoPhpfpm::applyDomain($args[0], $args[1], $args[2], $args[3]);
			if (!is_array($got) || empty($got['ok'])) {
				$why = (is_array($got) && isset($got['error'])) ? (string) $got['error'] : 'applyDomain failed';
				throw new lxException('Could not change PHP version: ' . $why, '', $domain);
			}
		} catch (lxException $e) {
			throw $e;
		} catch (Throwable $e) {
			log_log('error', 'php pool: ' . $e->getMessage());
			$msg = trim($e->getMessage());
			if ($msg === '') {
				$msg = 'Could not change PHP version';
			}
			throw new lxException($msg, '', $domain);
		}
	}

	function validateUbuntuWebConfig()
	{
		global $gbl;

		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_ipaddr.php';
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpfpm.php';
		if (!KloxoIpaddr::isUbuntu()) {
			return;
		}
		$server = 'localhost';
		if (isset($this->main->syncserver) && is_string($this->main->syncserver) && $this->main->syncserver !== '') {
			$server = $this->main->syncserver;
		} elseif (isset($this->main->__syncserver) && is_string($this->main->__syncserver) && $this->main->__syncserver !== '') {
			$server = $this->main->__syncserver;
		}
		$driver = 'nginx';
		if (isset($gbl) && is_object($gbl) && method_exists($gbl, 'getSyncClass')) {
			$got = (string) $gbl->getSyncClass('localhost', $server, 'web');
			if ($got !== '') {
				$driver = $got;
			}
		}
		$domain = (string) $this->getDomainname();
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 0;
		// Panel PHP-FPM is lxlabs. nginx -t as non-root warns on "user" then
		// emergs on /var/log/nginx — same root hand-off as applyDomain.
		try {
			if ($euid !== 0 && function_exists('rl_exec_get')) {
				try {
					$got = rl_exec_get(null, $server, array('KloxoPhpfpm', 'checkWeb'), array($driver), false);
				} catch (lxException $e) {
					throw $e;
				} catch (Throwable $e) {
					throw new lxException('web config check failed: ' . $e->getMessage(), '', $domain);
				}
				if (!is_array($got) || empty($got['ok'])) {
					$why = 'kloxo-backend (127.0.0.1:7776) did not handle the request';
					if (is_array($got) && isset($got['error']) && (string) $got['error'] !== '' && (string) $got['error'] !== 'not root') {
						$why = (string) $got['error'];
					}
					throw new lxException($why, '', $domain);
				}

				return;
			}
			$got = KloxoPhpfpm::checkWeb($driver);
			if (!is_array($got) || empty($got['ok'])) {
				$why = (is_array($got) && isset($got['error'])) ? (string) $got['error'] : 'web config check failed';
				throw new lxException($why, '', $domain);
			}
		} catch (lxException $e) {
			self::rollbackDomainWebConf($domain);
			throw $e;
		} catch (Throwable $e) {
			self::rollbackDomainWebConf($domain);
			$msg = trim($e->getMessage());
			if ($msg === '') {
				$msg = 'web config check failed';
			}
			throw new lxException($msg, '', $domain);
		}
	}

	/**
	 * Drop the domain vhost just written when nginx/apache -t fails so a bad
	 * conf (or a star-ssl leftover) does not poison every later add.
	 */
	static function rollbackDomainWebConf($domainname)
	{
		$dom = is_string($domainname) ? trim($domainname) : '';
		if ($dom === '' || str_contains($dom, '/') || str_contains($dom, '..')
			|| !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $dom)) {
			return;
		}
		$list = function_exists('getAllRealWebDriverList') ? getAllRealWebDriverList() : array('nginx', 'apache');
		foreach ((array) $list as $l) {
			$l = preg_replace('/[^a-z0-9_-]/i', '', (string) $l);
			if ($l === '') {
				continue;
			}
			$path = "/opt/configs/{$l}/conf/domains/{$dom}.conf";
			if (is_file($path)) {
				@unlink($path);
			}
		}
	}

	static function addPhpFpmConfig($user)
	{
		// MR -- that mean 'ini' type config
		$cfgmain = getLinkCustomfile("/opt/configs/php-fpm/etc", "php53-fpm.conf");
		lxfile_cp($cfgmain, "/etc/php-fpm.conf");

		$tplsource = getLinkCustomfile("/opt/configs/php-fpm/tpl", "php53-fpm-pool.conf.tpl");
		$tpl = file_get_contents($tplsource);

		$input['user'] = $user;
		$tpltarget = "/etc/php-fpm.d/{$user}.conf";
		$tplparse = getParseInlinePhp($tpl, $input);

		if (!file_exists($tpltarget)) {
			file_put_contents($tpltarget, $tplparse);
		}
	}

	static function delPhpFpmConfig($user)
	{
		$user = (string) $user;
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $user) !== 1) {
			return;
		}
		$tpltarget = "/etc/php-fpm.d/{$user}.conf";

		if (file_exists($tpltarget) && function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('rm', '-f', '--', $tpltarget));
		}
	}

	function createPhpFpmConfig($forwhat = null, $foruser = null)
	{
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_ipaddr.php';
		if (KloxoIpaddr::isUbuntu()) {
			$this->syncUbuntuPhpPool();
			return;
		}

		$input = array();

		$input['userlist'] = $this->getUserList();

		if (version_compare(getPhpVersion(), "5.3.3", "<")) {
			// MR -- that mean 'xml' type config
			$tplsource = getLinkCustomfile("/opt/configs/php-fpm/tpl", "php-fpm.conf.tpl");
			$tpltarget = "/etc/php-fpm.conf";
			$tpl = file_get_contents($tplsource);
			$tplparse = getParseInlinePhp($tpl, $input);
			file_put_contents($tpltarget, $tplparse);
		} else {
			if ($forwhat === 'add') {
				self::addPhpFpmConfig($foruser);

				return;
			}

			if ($forwhat === 'delete') {
				self::delPhpFpmConfig($foruser);

				return;
			}

			// MR -- make simple, delete all .conf files first (no shell glob; security FF4).
			foreach (glob('/etc/php-fpm.d/*.conf') ?: array() as $oldConf) {
				@unlink($oldConf);
			}
			// MR -- that mean 'ini' type config
			$cfgmain = getLinkCustomfile("/opt/configs/php-fpm/etc", "php53-fpm.conf");
			lxfile_cp($cfgmain, "/etc/php-fpm.conf");

			$tplsource = getLinkCustomfile("/opt/configs/php-fpm/tpl", "php53-fpm-pool.conf.tpl");
			$tpl = file_get_contents($tplsource);

			foreach ($input['userlist'] as &$user) {
				// MR - for 'real' users
				$input['user'] = $user;
				$tpltarget = "/etc/php-fpm.d/{$user}.conf";
				$tplparse = getParseInlinePhp($tpl, $input);

				file_put_contents($tpltarget, $tplparse);
			}

			// MR - for 'default' user
			$input['user'] = 'apache';
			$tpltarget = "/etc/php-fpm.d/default.conf";
			$tplparse = getParseInlinePhp($tpl, $input);
			file_put_contents($tpltarget, $tplparse);

			if (file_exists("/etc/php-fpm.d/www.conf")) {
				lxfile_mv("/etc/php-fpm.d/www.conf", "/etc/php-fpm.d/www.nonconf");
			}
		}
	}


// MR -- (2) call by 'related to create conf file' (1)

	static function getPhptype()
	{
		global $login;

		$data = db_get_value("serverweb", "pserver-" . $login->syncserver, "php_type");

		return $data;
	}

	function getDomainname()
	{
		$ret = (isset($this->main->nname)) ? $this->main->nname : null;

		return $ret;
	}

	function getUser()
	{
		$ret = (isset($this->main->customer_name)) ? $this->main->customer_name : null;

		return $ret;
	}

	function getUserList()
	{
		$clist = rl_exec_get('localhost', 'localhost', 'getAllClientList', array($this->main->__syncserver));

		$users = array();

		foreach ($clist as &$n) {
			$userinfo = function_exists('posix_getpwnam') ? @posix_getpwnam($n) : false;
			if (!is_array($userinfo) || !isset($userinfo['uid'])) {
				continue;
			}
			// Empty-string uid is string+int on PHP 8 (delete client mid-pass).
			$fpmport = 50000 + (int) $userinfo['uid'];

			if ($fpmport === 50000) { continue; }

			$users[] = $n;
		}

		return $users;
	}

	function getWebmailInfo($for)
	{
		$domainname = $this->getDomainname();

		// MR -- look like not work calling $this->main->__var_mmaillist
		// so, taken from database directly

		$string = "syncserver = '{$this->main->__syncserver}'";
		$mmaildb = new Sqlite(null, 'mmail');
	//	$mlist = $this->main->__var_mmaillist;
		$mlist = $mmaildb->getRowsWhere($string, array('nname', 'parent_clname', 'webmailprog', 'webmail_url', 'remotelocalflag'));

		// --- for the first time domain create
		$list = array('nname' => $domainname, 'parent_clname' => 'domain-'.$domainname,
			'webmailprog' => '', 'webmail_url' => '', 'remotelocalflag' => 'local');

		if ($mlist) {
			foreach ($mlist as $m) {
				if ($m['nname'] === $domainname) {
					$list = $m;
					break;
				}
			}
		}

		$r = null;

		if ($for === 'remote') {
			if ($list['remotelocalflag'] === 'remote') {
				$r = $list['webmail_url'];
			}

		} elseif ($for === 'app') {
			if ($list['remotelocalflag'] !== 'remote') {
				if (($list['webmailprog'] === '--system-default--') || ($list['webmailprog'] === '')) {
					$r = self::getWebmailAppDefault();
				} else {
					if ($list['webmailprog'] === '--chooser--') {
						$r = 'roundcube';
					} else {
						$r = $list['webmailprog'];
					}
				}
			}
		}

		return $r;
	}

	static function setCreateConfFile($input)
	{
		$conffile = $conftpl = $conftype = null;

		if (array_key_exists('setdefaults', $input)) {
			$conftype = $conftpl = 'defaults';
			$conffile = "{$input['setdefaults']}.conf";
		} else {
			if (array_key_exists('setdomains', $input)) {
				$conftype = 'domains';
				$conftpl = 'domains';
				$conffile = $input['domainname'] . '.conf';
			}
		}

		$input['reverseproxy'] = isWebProxy();

		// Web cache in front: TLS names + certificate of this domain (see install-webcache).
		if ($conftype === 'domains' && class_exists('KloxoWebcache')) {
			KloxoWebcache::writeRecord($input);
		}

		$list = getAllRealWebDriverList();

		$input['webdriverlist'] = $list;

		// Domain vhosts are written under /opt/configs/nginx. Ubuntu nginx only
		// serves them after conf.d/zz-kloxo.conf exists and the distro default
		// site is gone. Do that before nginx -t, or the check passes against
		// the stock site and every Host keeps serving /var/www/html.
		if (in_array('nginx', $list, true)) {
			$webphp = dirname(__DIR__, 2) . '/lib/php/kloxo_web.php';
			if (is_readable($webphp)) {
				include_once $webphp;
			}
		}
		if (is_file('/etc/debian_version') && in_array('nginx', $list, true)) {
			if (function_exists('kloxo_nginx_ubuntu_prepare')) {
				kloxo_nginx_ubuntu_prepare();
			}
			if (function_exists('kloxo_nginx_ensure_generated_globals')) {
				kloxo_nginx_ensure_generated_globals();
			}
		}

		foreach ($list as &$l) {
			if (is_string($conftpl) && $conftpl !== '') {
				self::syncWebTplFromProgram($l, "{$conftpl}.conf.tpl");
			}
			$tplsource = getLinkCustomfile("/opt/configs/{$l}/tpl", "{$conftpl}.conf.tpl");

			if (($l === 'hiawatha') && ($conftype === 'domains')) {
				$types = array('domains' => false, 'proxies' => true);

				foreach ($types as $k => $v) {
					$tpltarget = "/opt/configs/{$l}/conf/{$k}";
					$input['reverseproxy'] = $v;

					$tpl = file_get_contents($tplsource);

					$tplparse = getParseInlinePhp($tpl, $input);

					if (is_string($tplparse) && $tplparse !== '') {
						file_put_contents("{$tpltarget}/{$conffile}", $tplparse);
					}
				}
			} else {
				$tpltarget = "/opt/configs/{$l}/conf/{$conftype}";

				$tpl = file_get_contents($tplsource);

				$tplparse = getParseInlinePhp($tpl, $input);

				$nginxDomain = ($l === 'nginx' && $conftype === 'domains');
				$usable = is_string($tplparse) && $tplparse !== '';
				if ($usable && $nginxDomain && function_exists('kloxo_nginx_domain_conf_has_server')
					&& !kloxo_nginx_domain_conf_has_server($tplparse, (string) ($input['domainname'] ?? ''))) {
					$usable = false;
				}
				if ($usable) {
					file_put_contents("{$tpltarget}/{$conffile}", $tplparse);
				} elseif ($nginxDomain) {
					$bad = "{$tpltarget}/{$conffile}";
					if (is_file($bad) && function_exists('kloxo_nginx_domain_conf_has_server')) {
						$old = (string) @file_get_contents($bad);
						if (!kloxo_nginx_domain_conf_has_server($old, (string) ($input['domainname'] ?? ''))) {
							@unlink($bad);
						}
					}
				}
			}

			if ($conftype === 'domains') {
				if ($l === 'lighttpd') {
				//	self::setLighttpdPerlSuexec($input);
				}

				if ($l === 'nginx') {
				//	self::setNginxCgibinPhp();
				}
			}

			if ($conftype === 'defaults') {
				if ($l === 'hiawatha') {
					$tplsource = getLinkCustomfile("/opt/configs/{$l}/tpl", "cgi-wrapper.conf.tpl");
					$tpltarget = "/etc/hiawatha/cgi-wrapper.conf";

					$tpl = file_get_contents($tplsource);

					$tplparse = getParseInlinePhp($tpl, $input);

					if (is_string($tplparse) && $tplparse !== '') {
						file_put_contents("{$tpltarget}", $tplparse);
					}
				}
			}
		}
	}

	function setRemoveAllDomainConfigs()
	{
		if (class_exists('KloxoWebcache')) {
			KloxoWebcache::removeAllRecords();
		}

		$list = getAllWebDriverList();

		foreach ($list as &$l) {
			// argv find+rm — no shell globs (security DD4).
			$l = (string) $l;
			if (preg_match('/^[A-Za-z0-9_-]+$/', $l) !== 1 || !function_exists('kloxo_exec_argv')) {
				continue;
			}
			foreach (array('domains', 'proxies') as $sub) {
				kloxo_exec_argv(array(
					'find', "/opt/configs/{$l}/conf/{$sub}",
					'-maxdepth', '1', '-type', 'f', '-name', '*.conf',
					'-exec', 'rm', '-f', '--', '{}', ';',
				));
			}
		}
	}

	function AddExtraBaseDir()
	{
		$extrabasedir = ($this->main->__var_extrabasedir) ? $this->main->__var_extrabasedir : '';

		return trim($extrabasedir);
	}

	function getBlockIP()
	{
		$tblockip = $this->main->text_blockip;

		$t = trimSpaces($tblockip);
		$t = trim($t);

		if ($t) {
			$t = explode(" ", $t);
		} else {
			$t = null;
		}

		return $t;
	}

	function getPhpCgiType()
	{
		$ret = ($this->main->priv->isOn('phpfcgi_flag')) ? 'fastcgi' : 'suexec';

		return $ret;
	}

	function getFastcgiMaxProcs()
	{
		$n = ($this->main->priv->phpfcgiprocess_num) ?	$this->main->priv->phpfcgiprocess_num : "0";

		if (($n === 'Unlimited') || ($n === '-')) {
			$n = '0';
		}

		$ret = ($this->main->isOn('fcgi_children')) ? "1" : $n;

		return $ret;
	}

	function getFastcgiChildren()
	{
		$n = ($this->main->priv->phpfcgiprocess_num) ?
			$this->main->priv->phpfcgiprocess_num : "0";

		if (($n === 'Unlimited') || ($n === '-')) {
			$n = '0';
		}

		$ret = ($this->main->isOn('fcgi_children')) ? $n : "1";

		return $ret;
	}

	function getEnableCGI()
	{
		$ret = ($this->main->priv->isOn('cgi_flag')) ? true : false;

		return $ret;
	}

	function getEnablePhp()
	{
		$ret = ($this->main->priv->isOn('php_flag')) ? true : false;

		return $ret;
	}

	function getEnableSsl()
	{
		$ret = ($this->main->priv->isOn('ssl_flag')) ? true : false;

		return $ret;
	}

	function getEnableStats()
	{
		$ret = ($this->main->priv->isOn('awstats_flag')) ? true : false;

		return $ret;
	}

	function getDomainSslIpList()
	{
		$domainname = $this->getDomainname();

		$domainipaddress = (isset($this->main->__var_domainipaddress)) ?
			$this->main->__var_domainipaddress : null;

		if ($domainipaddress) {
			$list = array();

			foreach ($domainipaddress as $ip => $dom) {
				if ($dom === $domainname) {
					$list[] = $ip;
				}
			}

			$ret = $list;
		} else {
			$ret = null;
		}

		return $ret;
	}

	function getSslCertNameList($targetip = null)
	{
		$ipssllist = $this->main->__var_ipssllist;
		$domipssllist = $this->getDomainSslIpList();

		$ret = null;

		if ($ipssllist) {
			foreach ((array)$ipssllist as $ipssl) {
				if ($targetip) {
					if ($targetip === 'all') {
						$ret[$ipssl['ipaddr']] = sslcert::getSslCertnameFromIP($ipssl['nname']);
					} elseif ($targetip === '*') {
						$ipnonssllist = $this->getNonSslIpList();

						// MR -- use first ip of non exclusive ip
						if ($ipnonssllist[0] === $ipssl['ipaddr']) {
							$ret['*'] = sslcert::getSslCertnameFromIP($ipssl['nname']);
						}
					} elseif ($targetip === 'free') {
						$ipnonssllist = $this->getNonSslIpList();

						foreach ($ipnonssllist as &$ipnossl) {
							$ret[$ipnossl] = sslcert::getSslCertnameFromIP($ipssl['nname']);
						}
					} else {
						if ($targetip === $ipssl['ipaddr']) {
							$ret[$targetip] = sslcert::getSslCertnameFromIP($ipssl['nname']);
						}
					}
				} else {
					if ($domipssllist) {
						foreach ($domipssllist as &$ip) {
							if ($ip === $ipssl['ipaddr']) {
								$ret[$ip] = sslcert::getSslCertnameFromIP($ipssl['nname']);
							}
						}
					}
				}
			}
		}

		return $ret;
	}

	function getNonSslIpList()
	{
		$ipssllist = $this->main->__var_ipssllist;

		$domipssllist = $this->main->__var_domainipaddress;

		$ret = null;

		foreach ($ipssllist as $ipssl) {
			// MR -- it's bug when only declate 'as' without '=>'
			foreach ($domipssllist as $ip => $dom) {
				if ($ipssl['ipaddr'] !== $ip) {
					$ret[] = $ipssl['ipaddr'];
				}
			}
		}

		// MR -- usually happen when declare exclusive ip on 1 ip system
		if (!$ret) {
			foreach ($ipssllist as $ipssl) {
				$ret[] = $ipssl['ipaddr'];
				break;
			}
		}

		return $ret;
	}

	function getDirprotect()
	{
		$dirprotect = (isset($this->main->__var_dirprotect)) ?
			$this->main->__var_dirprotect : null;

		$input = array();

		if ($dirprotect) {
			$input = array();

			foreach ((array)$dirprotect as $prot) {
				if (!$prot->isOn('status') || $prot->isDeleted()) {
					continue;
				}

				$input[] = array('authname' => $prot->authname,
					'path' => $prot->path, 'file' => $prot->getFileName());
			}
		}

		return $input;
	}

	function getDirIndex()
	{
		if (isset($this->main->webmisc_b->dirindex)) {
			$s = $this->main->webmisc_b;

			if ($s->dirindex === 'on') {
				$dirindex = true;
			} else {
				$dirindex = false;
			}
		} else {
			$dirindex = false;
		}

		return $dirindex;
	}

	function getIndexFileOrder()
	{
		if ($this->main->indexfile_list) {
			$list = $this->main->indexfile_list;
		} else {
		//	$list = $this->main->__var_index_list;
			$list = self::getIndexFileOrderDefault();
		}

		if ($list) {
			$string = $list;
		} else {
			$string = array();
		}

		return $string;
	}

	static function getIndexFileOrderDefault()
	{
		return web::getIndexOrderDefault();
	}

	function isWildcards()
	{
		$serveralias = (isset($this->main->server_alias_a)) ?
			$this->main->server_alias_a : null;

		foreach ($serveralias as $val) {
			if ($val->nname === '*') {
				return true;
			}
		}

		return false;
	}

	function getServerAliases()
	{
		$serveralias = (isset($this->main->server_alias_a)) ?	$this->main->server_alias_a : null;

		$list = array();

		if ($serveralias) {
			$list = array();

			foreach ($serveralias as $val) {
				if ($val->nname !== '*') {
					$list[] = $val->nname . '.' . $this->getDomainname();
				}
			}
		}

		return $list;
	}

	function getParkDomains()
	{
		$addonlist = (isset($this->main->__var_addonlist)) ?
			$this->main->__var_addonlist : null;

		$list = array();

		if ($addonlist) {
			$list = array();

			foreach ((array)$addonlist as $val) {
				if ($val->ttype === 'redirect') {
					continue;
				}

				$list[] = array('parkdomain' => $val->nname, 'mailflag' => $val->mail_flag);
			}
		}

		return $list;
	}

	function getRedirectDomains()
	{
		$addonlist = (isset($this->main->__var_addonlist)) ? $this->main->__var_addonlist : null;

		$list = array();

		if ($addonlist) {
			$list = array();

			foreach ((array)$addonlist as $val) {
				if ($val->ttype !== 'redirect') {
					continue;
				}

				$list[] = array('redirdomain' => $val->nname, 'redirpath' => $val->destinationdir,
					'mailflag' => $val->mail_flag);
			}
		}

		return $list;
	}

	function getStats()
	{
		$prog = ($this->main->__var_statsprog) ? $this->main->__var_statsprog : 'awstats';

		// MR -- back to original code but add random password in domainlib.php (add new website)
	/*
		// MR -- by default stats dir always protected
		if (!$this->main->stats_password) {
			$this->main->stats_password = randomString(8);
		}
	*/
		$prot = ($this->main->stats_password) ? $this->main->stats_password : null;

		return array('app' => $prog, 'protect' => $prot);
	}

	function getWwwRedirect()
	{
		if ($this->main->isOn('force_www_redirect')) {
			$ret = true;
		} else {
			$ret = false;
		}

		return $ret;
	}

	function getHttpsRedirect()
	{
		if ($this->main->isOn('force_https_redirect')) {
			$ret = true;
		} else {
			$ret = false;
		}

		return $ret;
	}

	function getWebSelected()
	{
		if (!isset($this->main->web_selected) || (!$this->main->web_selected)) {
			$ret = 'back-end';
		} else {
			$ret = $this->main->web_selected;
		}

		return $ret;
	}

	function getPhpSelected()
	{
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpver.php';
		if ((!isset($this->main->php_selected)) || (!$this->main->php_selected) || (strtolower($this->main->php_selected) === '--default--')) {
			$ret = KloxoPhpver::activeId();
		} else {
			$ret = $this->main->php_selected;
		}
	
		// MR -- convert
		if (strpos(strtolower($ret), 'php used') !== false) {
			$ret = KloxoPhpver::activeId();
		}

		return $ret;
	}

	function getWebTimeout()
	{
		if ((!isset($this->main->time_out)) || (!$this->main->time_out) || (strtolower($this->main->time_out) === '300')) {
			$ret = '300';
		} else {
			$ret = $this->main->time_out;
		}

		return $ret;
	}

	function getMicrocacheTime()
	{
		if ((!isset($this->main->microcache_time)) || (!$this->main->microcache_time) || (strtolower($this->main->microcache_time) === '5')) {
			$ret = $this->main->getMicrocacheTimeDefault();
		} else {
			$ret = $this->main->microcache_time;
		}

		return $ret;
	}

	function getMicrocacheInsertInto()
	{
		if ((!isset($this->main->microcache_insert_into)) || (!$this->main->microcache_insert_into) || (strtolower($this->main->microcache_insert_into) === '/index.php')) {
			$ret = $this->main->getMicrocacheInsertIntoDefault();
		} else {
			$ret = $this->main->microcache_insert_into;
		}

		return $ret;
	}

	function getGeneralHeader()
	{
		if ((!isset($this->main->general_header)) || (!$this->main->general_header)) {
			$ret = $this->main->getGeneralHeaderDefault();
		} else {
			$ret = $this->main->general_header;
		}

		return $ret;
	}

	function getHttpsHeader()
	{
		if ((!isset($this->main->https_header)) || (!$this->main->https_header)) {
			$ret = $this->main->getHttpsHeaderDefault();
		} else {
			$ret = $this->main->https_header;
		}

		return $ret;
	}

	function getStaticFilesExpire()
	{
		if ((!isset($this->main->static_files_expire)) || (!$this->main->static_files_expire)) {
			$ret = $this->main->getStaticFilesExpireDefault();
		} else {
			$ret = $this->main->static_files_expire;
		}

		return $ret;
	}

	function getDisablePagespeed()
	{
		if ($this->main->isOn('disable_pagespeed')) {
			$ret = true;
		} else {
			$ret = false;
		}

		return $ret;
	}

	function getPagespeedReady()
	{
		if (file_exists("../etc/flag/use_pagespeed.flg")) {
			$ret = true;
		} else {
			$ret = false;
		}

		return $ret;
	}

	function getApacheExtraText()
	{
		if ($this->main->text_extra_tag) {
			$ret = $this->main->text_extra_tag;
		} else {
			$ret = null;
		}

		return $ret;
	}

	function getLighttpdExtraText()
	{
		$ret = null;

		if ($this->main->text_lighty_rewrite) {
			$ret .= $this->main->text_lighty_rewrite;
		}

	/*
		if ($this->main->customerror_b->url_404) {
			$ret .= $this->main->customerror_b->url_404;
		}
	*/
		return $ret;
	}

	function getNginxExtraText()
	{
		return null;
	}

	function getRedirectionLocal()
	{
		$list = array();

		foreach((array) $this->main->redirect_a as $red) {
			$rednname = remove_extra_slash("/{$red->nname}");

			if ($red->ttype === 'local') {
				$list[] = array($rednname, $red->redirect);
			}
		}

		return $list;
	}

	function getRedirectionRemote()
	{
		$list = array();

		foreach((array) $this->main->redirect_a as $red) {
			$rednname = remove_extra_slash("/{$red->nname}");

			if ($red->ttype !== 'local') {
				$list[] = array($rednname, $red->redirect, $red->httporssl);
			}
		}

		return $list;
	}

	function getDisabled()
	{
		if ($this->main->isOn('status')) {
			$ret = false;
		} else {
			$ret = true;
		}

		return $ret;
	}

	static function setLighttpdPerlSuexec($input)
	{
		$domainname = $input['domainname'];

		$tplsource = getLinkCustomfile("/opt/configs/lighttpd/tpl", "perlsuexec.sh.tpl");

		$tpltarget = "/home/httpd/{$domainname}/perlsuexec.sh";

		$tpl = file_get_contents($tplsource);

		$tplparse = getParseInlinePhp($tpl, $input);

		if ($tplparse) {
			file_put_contents($tpltarget, $tplparse);

			lxfile_unix_chmod($tpltarget, '755');
		}
	}

	static function setNginxCgibinPhp()
	{
		lxfile_cp(getLinkCustomfile("/opt/configs/nginx/tpl", "cgi-bin.php"), "/home/httpd/cgi-bin.php");
	}

	// MR -- not need this function because using php-cgi directly
	// for multiple php, also create php*m-cgi using phpm-installer
	static function setHttpdFcgid($input)
	{
		$tplsource = getLinkCustomfile("/opt/configs/apache/tpl", "php.fcgi.tpl");

		$input['phpinipath'] = "/home/kloxo/client/{$input['user']}";

		$input['phpcginame'] = (version_compare(getPhpVersion(), "5.3.0", "<")) ? 'php-cgi_pure' : 'php-cgi';

		$tpltarget = "/home/kloxo/client/{$input['user']}/php.fcgi";

		$tpl = file_get_contents($tplsource);

		$tplparse = getParseInlinePhp($tpl, $input);

		if ($tplparse) {
			file_put_contents($tpltarget, $tplparse);

			lxfile_generic_chmod($tpltarget, "755");
		}

		$input['pathinipath'] = "/etc";

		$tpltarget = "/home/kloxo/client/php.fcgi";

		$tpl = file_get_contents($tplsource);

		$tplparse = getParseInlinePhp($tpl, $input);

		file_put_contents($tpltarget, $tplparse);

		lxfile_generic_chmod($tpltarget, "755");
	}

// MR -- (3) target to .httaccess or php.ini or log

	function setLogfile()
	{
		global $sgbl;

		$domainname = $this->getDomainname();

		$web_home = $sgbl->__path_httpd_root;
		$log_path = "{$web_home}/{$domainname}/stats";

		if (!file_exists($log_path)) {
			lxfile_mkdir("$log_path");
		}

		lxfile_unix_chown_rec("{$log_path}", "apache:apache");
	}

	function setPhpIni()
	{
		$domainname = $this->getDomainname();
		$username = $this->getUser();

		lxfile_unix_chown("/home/httpd/{$domainname}", "{$username}:apache");
		lxfile_unix_chmod("/home/httpd/{$domainname}", "0775");

		// MR -- change to user-level php
		if (!lxfile_exists("/home/kloxo/client/{$username}/php.ini")) {
			// MR -- issue #650 - lxuser_cp does not work and change to lxfile_cp;
			// lighttpd use lxfile_cp
			lxfile_cp("/etc/php.ini", "/home/kloxo/client/{$username}/php.ini");
		}
	}

	function createHotlinkHtaccess()
	{
		$string = $this->hotlink_protection();
		$stlist[] = "### Kloxo CP Hotlink Protection";
		$endlist[] = "### End Kloxo CP Hotlink Protection";
		$startstring = $stlist[0];
		$endstring = $endlist[0];
		$htfile = "{$this->main->getFullDocRoot()}/.htaccess";

		file_put_between_comments($this->getUser(), $stlist, $endlist,
			$startstring, $endstring, $htfile, $string);
	}

	function hotlink_protection()
	{
		if (!$this->main->isOn('hotlink_flag')) {
			return null;
		}

		$allowed_domain_string = $this->main->text_hotlink_allowed;
		$allowed_domain_string = trim($allowed_domain_string);
		$allowed_domain_string = str_replace("\r", "", $allowed_domain_string);
		$allowed_domain_list = explode("\n", $allowed_domain_string);

		$string = null;
		$string .= "\tRewriteEngine on\n";
		$string .= "\tRewriteCond %{HTTP_REFERER} !^$\n";

		$ht = trim($this->main->hotlink_redirect, "/");
		$ht = "/$ht";

		foreach ($allowed_domain_list as $al) {
			$al = trim($al);

			if (!$al) {
				continue;
			}
			$string .= "\tRewriteCond %{HTTP_REFERER} !^http://.*{$al}.*$ [NC]\n";
			$string .= "\tRewriteCond %{HTTP_REFERER} !^https://.*{$al}.*$ [NC]\n";
		}

		$l = $this->getDomainname();

		$string .= "\tRewriteCond %{HTTP_REFERER} !^http://.*{$l}.*$ [NC]\n";
		$string .= "\tRewriteCond %{HTTP_REFERER} !^https://.*{$l}.*$ [NC]\n";
		$string .= "\tRewriteRule .*[JrRjP][PpdDAa][GfFgrR]$|.*[Gg][Ii][Ff]$ {$ht} [L]\n";

		return $string;
	}

// MR -- (4) call to 'related to create conf file' and others

	function clearDomainIpAddress()
	{
		$iplist = os_get_allips();

		foreach ($this->main->__var_domainipaddress as $ip => $dom) {
			if (!array_search_bool($ip, $iplist)) {
				unset($this->main->__var_domainipaddress[$ip]);
			}
		}
	}

	function delDomain()
	{
		$domainname = $this->getDomainname();

		// Very important. If the nname is null,
		// then the "rm - rf" command will delete all the domains.
		// So please be careful here. Must find a better way to delete stuff.
		if (!$domainname) {	return null;	}

		if (class_exists('KloxoWebcache')) {
			KloxoWebcache::removeRecord((string) $domainname);
		}
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_ipaddr.php';
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpfpm.php';
		if (KloxoIpaddr::isUbuntu() && $domainname) {
			try {
				KloxoPhpfpm::removeDomain((string) $domainname);
			} catch (Throwable $e) {
				log_log('error', 'php-fpm pool remove: ' . $e->getMessage());
			}
		}
		$cgiLib = dirname(__DIR__, 2) . '/lib/php/kloxo_cgi.php';
		if (is_readable($cgiLib)) {
			include_once $cgiLib;
		}
		if (class_exists('KloxoCgi', false) && is_string($domainname)) {
			KloxoCgi::remove($domainname);
		}

		$list = getAllWebDriverList();

		foreach ($list as &$l) {
			$dfile = "/opt/configs/{$l}/conf/domains/{$domainname}.conf";
			$pfile = "/opt/configs/{$l}/conf/proxy/{$domainname}.conf";

			if (file_exists($dfile)) {
				unlink($dfile);
			}

			if (file_exists($pfile)) {
				unlink($pfile);
			}
		}

		$this->main->deleteDir();
	}

	function addDomain()
	{
		$this->main->createDir();
		$this->main->createPhpInfo();

		$this->createConfFile();
	}

	function dbactionAdd()
	{
		$this->addDomain();
	}

	function dbactionDelete()
	{
		$this->delDomain();
	}

	function dosyncToSystemPost()
	{
		// After delete the domain is gone — do not rebuild static config
		// (getUserList / FPM ports used to TypeError on a removed Unix user).
		$dbaction = isset($this->main->dbaction) ? (string) $this->main->dbaction : '';
		if ($dbaction !== 'delete' && $dbaction !== 'syncdelete') {
			$this->dbactionUpdate("static_config_update");
		}

		createRestartFile("restart-web");
	}

	function fixDomainSSLPath()
	{
		$uname = $this->getUser();

		$spath="/home/{$uname}/ssl";
		$dpath="/home/kloxo/ssl";

		// Validated paths + argv mv (security HH4).
		if (file_exists($spath) && is_string($uname)
			&& preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $uname) === 1
			&& function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('mv', '-f', '--', $spath, $dpath));
		}
	}

	function fullUpdate()
	{
		global $sgbl;

		$domname = $this->getDomainname();

		$hroot = $sgbl->__path_httpd_root;

		$this->fixDomainSSLPath();

		$this->createConfFile();

		$this->main->createPhpInfo();

	/*
		$uname = $this->getUser();
		$droot = $this->main->getFullDocRoot();

		// MR -- disabled because make slower; use fix-chownchmod for this purpose
		lxfile_unix_chown_rec("{$droot}/", "{$uname}:{$uname}");
		lxfile_unix_chmod("{$droot}", "0755");
		lxfile_unix_chown("{$hroot}/{$domname}", "{$uname}:apache");
	*/
	}

	function skeletonUpdate()
	{
		$droot = $this->main->getFullDocRoot();

		$this->main->getAndUnzipSkeleton($droot);
	}

	function phpUpdate()
	{
		// MR -- no need for it except .htaccess per-domain!
		$uname = $this->getUser();

		// argv fixphp (security DD4).
		if (is_string($uname) && preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $uname) === 1
			&& function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', '/script/fixphp', "--client={$uname}"));
		}
	}

	function htaccessUpdate()
	{
		// MR -- no need for it except .htaccess per-domain!
		$domain = $this->getDomainname();
	//	$uname = $this->getUser();

		if (is_string($domain) && preg_match('/^[A-Za-z0-9.-]+$/', $domain) === 1
			&& function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', '/script/fixphp', "--domain={$domain}"));
		}

	}

	function dbactionUpdate($subaction)
	{
		$domname = $this->getDomainname();
		$uname = $this->getUser();

		$ret = null;

		if (!$uname) {
			log_log("critical", "Lack customername for web: {$domname}");

			return $ret;
		} else {
			switch ($subaction) {
				case "full_update":
					$this->fullUpdate();
					break;

				case "changeowner":
					$this->main->webChangeOwner();
					$this->main->ftpChangeOwner();
					$this->createConfFile();
					break;

				case "create_config":
				case "addondomain":
				case "webfeatures":
					$this->createConfFile();
					break;

				case "add_delete_dirprotect":
				case "extra_tag" :
				case "add_dirprotect" :
				case "custom_error":
				case "dirindex":
				case "docroot":
				case "ipaddress":
				case "blockip";
				case "add_redirect_a":
				case "delete_redirect_a":
				case "add_webindexdir_a":
				case "delete_webindexdir_a":
				case "add_server_alias_a" :
				case "delete_server_alias_a" :
				case "configure_misc":
					$this->createConfFile();
					break;

				case "redirect_domain" :
					$this->createConfFile();
					break;

				case "fixipdomain":
					$this->updateMainConfFile();
					$this->createConfFile();
					break;

				case "enable_php_manage_flag":
					$this->updateMainConfFile();
					$this->createConfFile();
					break;

				case "toggle_status" :
					$this->createConfFile();
					break;

				case "hotlink_protection":
					$hotServer = (is_object($this->main) && isset($this->main->syncserver)
						&& is_string($this->main->syncserver))
						? $this->main->syncserver : 'localhost';
					if (class_exists('Web', false) && method_exists('Web', 'hotlinkOnApache')
						&& Web::hotlinkOnApache($hotServer)) {
						$this->createHotlinkHtaccess();
					}
					break;

				case "enable_php_flag":
				case "enable_cgi_flag":
				case "enable_inc_flag":
				case "enable_ssl_flag" :
					$this->createConfFile();
					break;

				case "stats_protect":
					throw new lxException('This page has been removed.', '');

				case "default_domain":
					$this->main->setupDefaultDomain();
					break;

				case "graph_webtraffic":
					return rrd_graph_single("webtraffic (bytes)", $this->getDomainname(), $this->main->rrdtime);
					break;

				case "run_stats":
					$this->main->runStats();
					break;

				case "static_config_update":
					$this->updateMainConfFile();
					// MR -- only need if not set 'php configure'
					if (!file_exists("/etc/php-fpm.d/{$uname}.conf")) {
						$this->createPhpFpmConfig();
					}
					break;
				case "remove_all_domain_configs":
					$this->setRemoveAllDomainConfigs();
					break;
				case "skeleton_update":
					$this->skeletonUpdate();
					break;

				case "php_update":
					$this->phpUpdate();
					break;

				case "htaccess_update":
					$this->htaccessUpdate();
					break;

				case "fix_phpfpm":
					$this->createPhpFpmConfig();
					break;
			}
		}
	}

	function do_backup()
	{
		return $this->main->do_backup();
	}

	function do_restore($docd)
	{
		global $sgbl;

		$uname = $this->getUser();

		$fullpath = "{$sgbl->__path_customer_root}/{$uname}/";

		$this->main->do_restore($docd);

		lxfile_unix_chown_rec($fullpath, $uname);
	}
}
