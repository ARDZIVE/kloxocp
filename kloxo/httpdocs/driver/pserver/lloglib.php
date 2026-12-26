<?php

class Llog extends Lxclass {

	static $__desc = array("", "",  "log_manager");

	// Data
	static $__desc_nname = array("", "",  "server_name", "a=show");
	static $__acdesc_show = array("", "",  "log_manager", "a=show");
	static $__acdesc_update_retention = array("", "", "Log Retention");

	// Log Retention form: one value + unit per group of logs, see KloxoLogRetention::groups().
	static $__desc_lr_enabled = array("s", "", "Automatic Cleanup");
	static $__desc_lr_info = array("M", "", "Log Retention");
	static $__desc_lr_data = array("M", "", "Retention Data");
	static $__desc_lr_status = array("M", "", "On Disk Now");
	static $__desc_lr_last = array("M", "", "Last Cleanup");
	static $__desc_lr_domains_value = array("", "", "Website Logs - Keep For");
	static $__desc_lr_domains_unit = array("s", "", "Website Logs - Unit");
	static $__desc_lr_webserver_value = array("", "", "Web Server Logs - Keep For");
	static $__desc_lr_webserver_unit = array("s", "", "Web Server Logs - Unit");
	static $__desc_lr_mail_value = array("", "", "Mail Logs - Keep For");
	static $__desc_lr_mail_unit = array("s", "", "Mail Logs - Unit");
	static $__desc_lr_panel_value = array("", "", "Panel Logs - Keep For");
	static $__desc_lr_panel_unit = array("s", "", "Panel Logs - Unit");
	static $__desc_lr_system_value = array("", "", "System And Service Logs - Keep For");
	static $__desc_lr_system_unit = array("s", "", "System And Service Logs - Unit");
	static $__desc_lr_journal_value = array("", "", "System Journal - Keep For");
	static $__desc_lr_journal_unit = array("s", "", "System Journal - Unit");


	static $__desc_ffile_l = array('v', '', '', '');

	function get() {}
	function write() {}

	static function initThisObjectRule($parent, $class, $name = null)
	{
		return $parent->getClName();
	}

	function getId()
	{
		return $this->getSpecialname();
	}

	function createShowPropertyList(&$alist)
	{
		$alist['property'][] = 'a=show';
		$alist['property'][] = 'a=updateform&sa=retention';
	}

	function isSync()
	{
		return false;
	}

	/** Log Retention is the administrator's. */
	function assertAdmin()
	{
		global $login;

		if (is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin()) {
			return;
		}
		$msg = (is_object($login) && method_exists($login, 'getThrow'))
			? $login->getThrow('only_admin_can_access') : 'only_admin_can_access';
		throw new lxException($msg);
	}

	function syncServerName()
	{
		$parent = null;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}
		if (is_object($parent) && isset($parent->nname) && is_string($parent->nname) && $parent->nname !== '') {
			return $parent->nname;
		}

		return 'localhost';
	}

	function urlFor($act)
	{
		global $ghtml;

		if (is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
			try {
				$url = $ghtml->getFullUrl($act);
				if (is_string($url) && $url !== '') {
					return $url;
				}
			} catch (Throwable $e) {
			}
		}

		return '/display.php?frm_action=updateform&frm_subaction=retention';
	}

	/**
	 * Run a KloxoLogRetention method as root (kloxo-backend). No fallback as the panel user: it
	 * could not delete or rotate the files anyway. php-cli (tests) runs in-process.
	 *
	 * @return mixed
	 */
	function execRetention($method, $args = array())
	{
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_logretention.php';
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 0;
		$panel = function_exists('php_sapi_name') ? php_sapi_name() : 'cli';
		if ($euid === 0 || $panel === 'cli' || !function_exists('rl_exec_get')) {
			return call_user_func_array(array('KloxoLogRetention', $method), $args);
		}
		try {
			return rl_exec_get(null, $this->syncServerName(), array('KloxoLogRetention', $method), $args, false);
		} catch (Throwable $e) {
			log_log('error', 'log retention ' . $method . ': ' . $e->getMessage());

			return null;
		}
	}

	/** Field value from $param (the posted form), else the raw request. */
	function retentionField($param, $name)
	{
		if (is_array($param) && isset($param[$name]) && is_scalar($param[$name])) {
			return trim((string) $param[$name]);
		}
		$k = 'frm_llog_c_' . $name;
		if (isset($_REQUEST[$k]) && is_scalar($_REQUEST[$k])) {
			return trim((string) $_REQUEST[$k]);
		}

		return '';
	}

	function updateform($subaction, $param)
	{
		$vlist = array();
		if ($subaction !== 'retention') {
			return $vlist;
		}
		try {
			$this->assertAdmin();
		} catch (Throwable $e) {
			$vlist['lr_info'] = array('M', 'Only the administrator can change log retention.');
			$vlist['__v_button'] = array();

			return $vlist;
		}
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_logretention.php';

		$cfg = $this->execRetention('loadConfig');
		if (!is_array($cfg)) {
			$cfg = KloxoLogRetention::defaults();
		}
		$sum = $this->execRetention('summary');
		$last = $this->execRetention('lastRun');

		$this->lr_enabled = !empty($cfg['enabled']) ? 'on' : 'off';
		$units = array('days' => 'Days', 'weeks' => 'Weeks', 'months' => 'Months');
		$vlist['lr_info'] = array('M', 'Old log files are deleted automatically every night, once they are older than the time you set here. '
			. 'Only rotated copies (access.log.1, error.log-20261201.gz) and dated reports are deleted; the log a service is writing now '
			. 'is never touched. Leave a value empty (or 0) to keep the system default for that group. '
			. 'Panel logs are also compressed and restarted weekly so they cannot grow without limit. '
			. 'The System Journal is trimmed with journalctl, so it keeps at most this long.');
		$vlist['lr_enabled'] = array('A', array('on' => 'On', 'off' => 'Off'));
		foreach (KloxoLogRetention::groups() as $id => $meta) {
			$g = $cfg['groups'][$id] ?? array('value' => 0, 'unit' => 'days');
			$vk = 'lr_' . $id . '_value';
			$uk = 'lr_' . $id . '_unit';
			$this->$vk = ((int) $g['value']) > 0 ? (string) (int) $g['value'] : '';
			$this->$uk = isset($units[(string) $g['unit']]) ? (string) $g['unit'] : 'days';
			$vlist[$vk] = null;
			$vlist[$uk] = array('A', $units);
		}

		if (is_array($sum) && isset($sum['groups'])) {
			$lines = array();
			foreach ($sum['groups'] as $id => $row) {
				if ($id === 'journal') {
					continue;
				}
				$lines[] = (string) $row['label'] . ': ' . (int) $row['files'] . ' old file(s), ' . KloxoLogRetention::bytes((int) $row['bytes'])
					. ((int) $row['expired'] > 0 ? ' (' . (int) $row['expired'] . ' older than the limit, '
					. KloxoLogRetention::bytes((int) $row['expired_bytes']) . ')' : '');
			}
			$vlist['lr_status'] = array('M', implode('; ', $lines));
		} else {
			$vlist['lr_status'] = array('M', 'Not available (the panel back end did not answer).');
		}
		if (is_array($last) && isset($last['time'])) {
			$del = 0;
			$freed = 0;
			foreach ((array) ($last['groups'] ?? array()) as $row) {
				$del += (int) ($row['deleted'] ?? 0);
				$freed += (int) ($row['freed'] ?? 0);
			}
			$vlist['lr_last'] = array('M', date('Y-m-d H:i', (int) $last['time']) . ': deleted ' . $del . ' file(s), freed '
				. KloxoLogRetention::bytes($freed) . (!empty($last['ok']) ? '.' : '; with errors, see the cleanup log (Panel logs).'));
		} else {
			$vlist['lr_last'] = array('M', 'Not run yet (it runs every night at 03:27).');
		}
		// Data for the dashboard drawn over this form by theme/js/kloxo-logretention.js (the plain
		// form underneath still works without it).
		$data = array('now' => time(), 'enabled' => !empty($cfg['enabled']), 'available' => is_array($sum),
			'last' => null, 'groups' => array());
		if (is_array($last) && isset($last['time'])) {
			$del = 0;
			$freed = 0;
			foreach ((array) ($last['groups'] ?? array()) as $row) {
				$del += (int) ($row['deleted'] ?? 0);
				$freed += (int) ($row['freed'] ?? 0);
			}
			$data['last'] = array('time' => (int) $last['time'], 'deleted' => $del, 'freed' => $freed, 'ok' => !empty($last['ok']));
		}
		foreach (KloxoLogRetention::groups() as $id => $meta) {
			$row = (is_array($sum) && isset($sum['groups'][$id])) ? $sum['groups'][$id] : array();
			$data['groups'][$id] = array(
				'label' => (string) $meta['label'],
				'hint' => (string) $meta['hint'],
				'files' => (int) ($row['files'] ?? 0),
				'bytes' => (int) ($row['bytes'] ?? 0),
				'ages' => isset($row['ages']) && is_array($row['ages']) ? $row['ages'] : new stdClass(),
				'default' => (int) $meta['default'],
			);
		}
		$vlist['lr_data'] = array('M', 'LRJSON:' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		$vlist['__v_button'] = 'Update';

		return $vlist;
	}

	/** Save the retention settings; "Clean Now" is a separate button on the same form. */
	function updateRetention($param)
	{
		global $gbl;

		$this->assertAdmin();
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_logretention.php';

		$in = array('enabled' => $this->retentionField($param, 'lr_enabled') === 'on');
		foreach (array_keys(KloxoLogRetention::groups()) as $id) {
			$in[$id . '_value'] = $this->retentionField($param, 'lr_' . $id . '_value');
			$in[$id . '_unit'] = $this->retentionField($param, 'lr_' . $id . '_unit');
		}
		$v = KloxoLogRetention::validate($in);
		if (!$v['ok']) {
			throw new lxException(implode(' ', $v['errors']));
		}
		$saved = $this->execRetention('saveConfig', array($v['config']));
		if (!is_array($saved) || empty($saved['ok'])) {
			throw new lxException('Could not save log retention: ' . (is_array($saved) ? (string) ($saved['error'] ?? '') : 'the panel back end did not answer'));
		}

		// Apply the new limits right away so the effect is visible.
		$run = $this->execRetention('runNow');
		$tail = '&frm_smessage=log_retention_saved';
		if (is_array($run) && !empty($run['enabled'])) {
			$del = 0;
			foreach ((array) $run['groups'] as $row) {
				$del += (int) ($row['deleted'] ?? 0);
			}
			$tail = '&frm_smessage=log_retention_cleaned&frm_m_smessage_data=' . rawurlencode((string) $del);
		}
		if (is_object($gbl)) {
			$gbl->__this_redirect = $this->urlFor('a=updateform&sa=retention') . $tail;
		}

		return null;
	}

	function createShowAlist(&$alist, $subaction = null)
	{
		return $alist;
	}

	function getSelfList()
	{
		$parent = null;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}
		$current = (is_object($parent) && method_exists($parent, 'getClass')
			&& $parent->getClass() === 'pserver')
			? $parent : $this;
		$canDb = function_exists('lfile_exists') && lfile_exists('__path_admin_pass')
			&& trim((string) lfile_get_contents('__path_admin_pass')) !== '';
		$out = array();
		if ($canDb && class_exists('pserver') && is_callable(array('pserver', 'adminServerSwitchList'))) {
			try {
				$got = pserver::adminServerSwitchList($current);
				if (is_array($got)) {
					foreach ($got as $k => $p) {
						if (is_object($p) && method_exists($p, 'getId')) {
							$out[(string) $k] = $p;
						}
					}
				}
			} catch (Throwable $e) {
				$out = array();
			}
		}
		if ($out === array() && is_object($current) && method_exists($current, 'getId')) {
			$n = (isset($current->nname) && is_string($current->nname) && $current->nname !== '')
				? $current->nname : 'localhost';
			$out[$n] = $current;
		}

		return $out !== array() ? $out : null;
	}

	function getFfileFromVirtualList($name)
	{
		if (substr($name, 0, 1) !== '/') {
			$name = '/var/log/' . $name;
		}

		$ffile = new Ffile($this->__masterserver, $this->__readserver, "/", $name, $this->getParentO()->username);

		$ffile->__parent_o = $this;
		$ffile->get();
		$ffile->readonly = 'on';

		return $ffile;
	}

	/**
	 * Applications shown in the first Log Manager dropdown.
	 * Each app lists one or more absolute path patterns (glob) for rotated files.
	 *
	 * @return array<string,array{label:string,patterns:list<string>,hint?:string}>
	 */
	static function logApps()
	{
		$apps = array(
			'syslog' => array(
				'label' => 'Syslog',
				'patterns' => array('/var/log/syslog*'),
			),
			'auth' => array(
				'label' => 'Auth (SSH)',
				'patterns' => array('/var/log/auth.log*'),
			),
			'dpkg' => array(
				'label' => 'Package (dpkg)',
				'patterns' => array('/var/log/dpkg.log*'),
			),
			'exim' => array(
				'label' => 'Exim',
				'patterns' => array('/var/log/exim4/mainlog*', '/var/log/exim4/rejectlog*', '/var/log/exim4/paniclog*'),
			),
			'mail' => array(
				'label' => 'Mail (syslog)',
				'patterns' => array('/var/log/mail.log*', '/var/log/mail.err*'),
			),
			'nginx' => array(
				'label' => 'Nginx',
				'patterns' => array('/var/log/nginx/access.log*', '/var/log/nginx/error.log*'),
			),
			'apache' => array(
				'label' => 'Apache',
				'patterns' => array('/var/log/apache2/access.log*', '/var/log/apache2/error.log*', '/var/log/apache2/other_vhosts_access.log*'),
			),
			'hiawatha' => array(
				'label' => 'Panel Hiawatha',
				'patterns' => array(
					'/opt/kloxo/log/hiawatha-system.log*',
					'/opt/kloxo/log/hiawatha-error.log*',
					'/opt/kloxo/log/hiawatha-access.log*',
					'/opt/kloxo/log/hiawatha-exploit.log*',
					'/opt/kloxo/log/hiawatha-garbage.log*',
				),
			),
			'mariadb' => array(
				'label' => 'MariaDB',
				'patterns' => array('/var/log/mysql/error.log*', '/var/log/mysql/mysql-slow.log*'),
			),
			'pureftpd' => array(
				'label' => 'Pure-FTPd',
				'patterns' => array('/var/log/pureftpd.log*'),
			),
			'dovecot' => array(
				'label' => 'Dovecot',
				'patterns' => array('/var/log/dovecot.log*', '/var/log/mail.log*'),
			),
			'rspamd' => array(
				'label' => 'Rspamd',
				'patterns' => array('/var/log/rspamd/rspamd.log*'),
			),
			'bind9' => array(
				'label' => 'BIND',
				'patterns' => array('/var/log/named/named.log*', '/var/log/syslog*'),
			),
			'knot' => array(
				'label' => 'Knot DNS',
				'patterns' => array('/var/log/knot/knotd.log*', '/var/log/syslog*'),
			),
			'fail2ban' => array(
				'label' => 'Fail2Ban',
				'patterns' => array('/var/log/fail2ban.log*'),
			),
			'redis' => array(
				'label' => 'Redis',
				'patterns' => array('/var/log/redis/redis-server.log*', '/var/log/redis/redis.log*'),
			),
			'letsencrypt' => array(
				'label' => "Let's Encrypt",
				'patterns' => array('/var/log/letsencrypt/letsencrypt.log*'),
			),
			'panel' => array(
				'label' => 'Panel (PHP / Watchdog)',
				'patterns' => array(
					'/opt/kloxo/log/php.err*',
					'/opt/kloxo/log/php-fpm-error.log*',
					'/opt/kloxo/log/php-fpm-slow.log*',
					'/opt/kloxo/log/watchdog.log*',
					'/opt/kloxo/log/auth-failures.log*',
					'/opt/kloxo/log/logclean.log*',
				),
			),
			'webfront' => array(
				'label' => 'Web Cache / Proxy',
				'patterns' => array(
					'/var/log/kloxo/webcache.error.log*',
					'/var/log/kloxo/webcache.access.log*',
					'/var/log/kloxo/webproxy.error.log*',
					'/var/log/kloxo/webproxy.access.log*',
				),
			),
			'phpfpm' => array(
				'label' => 'PHP-FPM (sites)',
				'patterns' => array('/var/log/php*-fpm.log*', '/var/log/php/slow.log*'),
			),
			'logwatch' => array(
				'label' => 'LogWatch',
				'patterns' => array('/var/log/logwatch/logwatch-*'),
				'hint' => 'Reports from Security → LogWatch. Enable a schedule there; files are stored in /var/log/logwatch/.',
			),
		);

		return $apps;
	}

	/**
	 * Flat catalog kept for tests / legacy absolute keys.
	 *
	 * @return array<string,string>
	 */
	static function logCatalog()
	{
		$out = array();
		foreach (self::logApps() as $app => $meta) {
			$out[$app] = (string) ($meta['label'] ?? $app);
		}

		return $out;
	}

	/**
	 * @param mixed $app
	 */
	static function isValidLogApp($app)
	{
		return is_string($app) && $app !== '' && array_key_exists($app, self::logApps());
	}

	/**
	 * @param mixed $path
	 */
	static function isSafeLogPath($path)
	{
		if (!is_string($path) || $path === '' || $path[0] !== '/') {
			return false;
		}
		if (strpos($path, "\0") !== false || strpos($path, '..') !== false) {
			return false;
		}
		foreach (self::logApps() as $meta) {
			foreach ((array) ($meta['patterns'] ?? array()) as $pat) {
				if (self::pathMatchesPattern($path, (string) $pat)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param string $path
	 * @param string $pattern glob with optional trailing *
	 */
	static function pathMatchesPattern($path, $pattern)
	{
		if ($pattern !== '' && substr($pattern, -1) === '*') {
			$prefix = substr($pattern, 0, -1);

			return strpos($path, $prefix) === 0;
		}

		return $path === $pattern;
	}

	/**
	 * List existing files for an application (root / backend).
	 *
	 * @param string $app
	 * @return list<array{path:string,label:string,mtime:int,size:int}>
	 */
	static function listAppFiles($app)
	{
		if (!self::isValidLogApp($app)) {
			return array();
		}
		$apps = self::logApps();
		$meta = $apps[$app];
		$files = array();
		$seen = array();
		foreach ((array) ($meta['patterns'] ?? array()) as $pat) {
			$pat = (string) $pat;
			foreach (glob($pat) ?: array() as $f) {
				if (!is_string($f) || isset($seen[$f]) || !is_file($f)) {
					continue;
				}
				if (!self::isSafeLogPath($f)) {
					continue;
				}
				$seen[$f] = true;
				$files[] = array(
					'path' => $f,
					'label' => basename($f),
					'mtime' => (int) (@filemtime($f) ?: 0),
					'size' => (int) (@filesize($f) ?: 0),
				);
			}
		}
		usort($files, static function ($a, $b) {
			return ($b['mtime'] <=> $a['mtime']);
		});

		return $files;
	}

	/**
	 * Currently selected application id.
	 *
	 * @return string
	 */
	static function selectedLogApp()
	{
		global $ghtml;

		$req = '';
		if (is_object($ghtml)) {
			$v = null;
			if (isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)
				&& isset($ghtml->__http_vars['frm_llog_app'])) {
				$v = $ghtml->__http_vars['frm_llog_app'];
			} else {
				$v = $ghtml->frm_llog_app;
			}
			if (is_string($v)) {
				$req = trim($v);
			}
		}
		if (self::isValidLogApp($req)) {
			return $req;
		}

		return '';
	}

	/**
	 * Currently selected absolute log path (validated against the app).
	 *
	 * @return string
	 */
	static function selectedLogKey()
	{
		global $ghtml;

		$req = '';
		if (is_object($ghtml)) {
			$v = null;
			if (isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)
				&& isset($ghtml->__http_vars['frm_llog_file'])) {
				$v = $ghtml->__http_vars['frm_llog_file'];
			} else {
				$v = $ghtml->frm_llog_file;
			}
			if (is_string($v)) {
				$req = trim($v);
			}
		}
		if ($req === '' || !self::isSafeLogPath($req)) {
			return '';
		}
		$app = self::selectedLogApp();
		if ($app === '') {
			return self::isSafeLogPath($req) ? $req : '';
		}
		foreach (self::listAppFiles($app) as $row) {
			if (($row['path'] ?? '') === $req) {
				return $req;
			}
		}
		// File may have been pruned; still allow if pattern matches the app.
		$apps = self::logApps();
		foreach ((array) ($apps[$app]['patterns'] ?? array()) as $pat) {
			if (self::pathMatchesPattern($req, (string) $pat)) {
				return $req;
			}
		}

		return '';
	}

	/**
	 * Path to show: explicit selection, else the newest file for the app.
	 *
	 * @param list<array{path?:string}> $files
	 */
	static function effectiveLogKey($files = array())
	{
		$key = self::selectedLogKey();
		if ($key !== '') {
			return $key;
		}
		if (!is_array($files) || $files === array()) {
			return '';
		}
		$first = $files[0];
		if (is_array($first) && isset($first['path']) && self::isSafeLogPath((string) $first['path'])) {
			return (string) $first['path'];
		}

		return '';
	}

	/** Human size for the file list and viewer header. */
	static function formatBytes($bytes)
	{
		$n = (float) $bytes;
		if ($n < 0) {
			$n = 0;
		}
		$units = array('B', 'KB', 'MB', 'GB');
		$i = 0;
		while ($n >= 1024 && $i < count($units) - 1) {
			$n /= 1024;
			$i++;
		}
		if ($i === 0) {
			return ((int) $n) . ' B';
		}

		return sprintf('%.1f %s', $n, $units[$i]);
	}

	/** Short relative age for mtime. */
	static function formatAge($mtime)
	{
		$t = (int) $mtime;
		if ($t <= 0) {
			return '';
		}
		$sec = max(0, time() - $t);
		if ($sec < 60) {
			return $sec . 's ago';
		}
		if ($sec < 3600) {
			return (int) floor($sec / 60) . 'm ago';
		}
		if ($sec < 86400) {
			return (int) floor($sec / 3600) . 'h ago';
		}
		if ($sec < 86400 * 14) {
			return (int) floor($sec / 86400) . 'd ago';
		}

		return date('Y-m-d', $t);
	}

	/**
	 * Option label: basename + size + age.
	 *
	 * @param array{path?:string,label?:string,mtime?:int,size?:int} $row
	 */
	static function fileOptionLabel($row)
	{
		if (!is_array($row)) {
			return '';
		}
		$name = (string) ($row['label'] ?? basename((string) ($row['path'] ?? '')));
		$size = self::formatBytes((int) ($row['size'] ?? 0));
		$age = self::formatAge((int) ($row['mtime'] ?? 0));
		$bits = array($name, $size);
		if ($age !== '') {
			$bits[] = $age;
		}

		return implode(' · ', $bits);
	}

	/** @deprecated */
	static function isValidLogKey($key)
	{
		return self::isSafeLogPath($key) || self::isValidLogApp($key);
	}

	static function resolveLogPath($key)
	{
		if (!is_string($key) || $key === '') {
			return '';
		}
		if (substr($key, 0, 1) === '/') {
			return $key;
		}

		return '/var/log/' . $key;
	}

	static function catalogKeyFromPath($path)
	{
		$path = (string) $path;
		if (self::isSafeLogPath($path)) {
			return $path;
		}

		return '';
	}

	/**
	 * List files for an app via kloxo-backend when the panel is not root.
	 *
	 * @param string $app
	 * @return list<array{path:string,label:string,mtime:int,size:int}>
	 */
	function listAppFilesLive($app)
	{
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 0;
		$panel = function_exists('php_sapi_name') ? php_sapi_name() : 'cli';
		$useBackend = $euid !== 0 && $panel !== 'cli' && function_exists('rl_exec_get');
		if (!$useBackend) {
			return self::listAppFiles($app);
		}
		try {
			$server = 'localhost';
			$parent = null;
			try {
				$parent = $this->getParentO();
			} catch (Throwable $e) {
				$parent = null;
			}
			if (is_object($parent) && isset($parent->nname) && is_string($parent->nname) && $parent->nname !== '') {
				$server = $parent->nname;
			}
			$got = rl_exec_get(null, $server, array('Llog', 'listAppFiles'), array($app), false);
			if (is_array($got)) {
				return $got;
			}
		} catch (Throwable $e) {
			log_log('error', 'llog listAppFiles: ' . $e->getMessage());
		}

		return array();
	}

	/**
	 * @param string $path absolute
	 * @return array{key:string,label:string,path:string,content:string,truncated:bool,missing:bool,binary:bool,size:int,mtime:int,error:string}
	 */
	function readLogView($path)
	{
		$out = array(
			'key' => (string) $path,
			'label' => basename((string) $path),
			'path' => (string) $path,
			'content' => '',
			'truncated' => false,
			'missing' => true,
			'binary' => false,
			'size' => 0,
			'mtime' => 0,
			'error' => '',
		);
		if (!self::isSafeLogPath($path)) {
			$out['error'] = 'Invalid log file.';

			return $out;
		}

		try {
			$got = self::fetchLogFile((string) $path, isset($this->__readserver) ? (string) $this->__readserver : 'localhost');
			$out['binary'] = !empty($got['binary']);
			$out['content'] = $out['binary'] ? '' : (string) ($got['content'] ?? '');
			$out['missing'] = !empty($got['missing']);
			$out['size'] = (int) ($got['size'] ?? 0);
			$out['mtime'] = (int) ($got['mtime'] ?? 0);
			if (!$out['missing'] && $out['size'] === 0 && $out['content'] === '' && !$out['binary']) {
				$out['missing'] = false;
			}
		} catch (Throwable $e) {
			$out['error'] = $e->getMessage();
		}

		return $out;
	}

	/**
	 * Read one catalog log as root through kloxo-backend.
	 *
	 * @return array{path:string,name:string,size:int,mtime:int,missing:bool,binary:bool,content:string}
	 */
	static function fetchLogFile(string $path, string $server = 'localhost'): array
	{
		if (!class_exists('coreFfile')) {
			include_once dirname(__DIR__, 2) . '/lib/php/coreffilelib.php';
		}
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 0;
		$panel = function_exists('php_sapi_name') ? php_sapi_name() : 'cli';
		if ($euid === 0 || $panel === 'cli' || !function_exists('rl_exec_get')) {
			$got = coreFfile::readLogFile($path);
		} else {
			$got = rl_exec_get(null, $server !== '' ? $server : 'localhost', array('coreFfile', 'readLogFile'), array($path));
		}
		if (!is_array($got)) {
			throw new lxException('', '', 'Could not read the log file.');
		}

		return $got;
	}

	function createShowSclist()
	{
		// Triggers the on-page picker in do_select_list (does not navigate away).
		return array('ffile' => self::logCatalog());
	}
}
