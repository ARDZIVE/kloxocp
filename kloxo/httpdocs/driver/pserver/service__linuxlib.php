<?php

class Service__Linux extends Lxlclass
{
	static function getServiceList()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
	//	$val = lscandir_without_dot("{$sgbl->__path_real_etc_root}/init.d");
	/*
		$val = array_remove($val, $sgbl->__var_programname_web);
		$val = array_remove($val, $sgbl->__var_programname_dns);
		$val = array_remove($val, $sgbl->__var_programname_imap);
		$val = array_remove($val, $sgbl->__var_programname_mmail);
	*/
		$val1 = array();
		$val2 = array();
		if (getServiceType() === 'systemd') {
			// argv + PHP parse — never awk|sed shell (security HH6).
			$raw = '';
			if (function_exists('lxshell_output')) {
				$raw = (string) lxshell_output(
					'systemctl', 'list-unit-files', '--type=service', '--no-legend', '--no-pager'
				);
			}
			foreach (preg_split('/\r\n|\n|\r/', $raw) ?: array() as $line) {
				$line = trim($line);
				if ($line === '') {
					continue;
				}
				$parts = preg_split('/\s+/', $line);
				$name = isset($parts[0]) ? (string) $parts[0] : '';
				if (str_ends_with($name, '.service')) {
					$name = substr($name, 0, -8);
				}
				if ($name !== '') {
					$val2[] = $name;
				}
			}
		}
		$val = lx_array_merge($val1, $val2);

		$nval = self::getMainServiceList();
		$nval = lx_array_merge(array($nval, $val));

		array_unique($nval);
		
		return $nval;
	}

	static function getMainServiceList()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$nval['httpd'] = 'httpd';
		$nval['apache2'] = 'apache2';
		$nval['lighttpd'] = 'lighttpd';
		$nval['nginx'] = 'nginx';
		$nval['hiawatha'] = 'hiawatha';
	//	$nval['openlitespeed'] = 'lsws';
	//	$nval['monkey'] = 'monkey';

		$nval['kloxo-webcache'] = 'kloxo-webcache';
		$nval['kloxo-webproxy'] = 'kloxo-webproxy';
		$nval['webcache'] = 'kloxo-webcache';
		$nval['webproxy'] = 'kloxo-webproxy';
		$nval['varnish'] = 'varnish';
		$nval['squid'] = 'squid';
		$nval['trafficserver'] = 'trafficserver';

		$nval['php-fpm'] = 'php-fpm';
		$nval['mariadb'] = 'mariadb';
		$nval['dovecot'] = 'dovecot';
		$nval['rspamd'] = 'rspamd';

		$nval['named'] = 'named';
		$nval['bind9'] = 'bind9';
		$nval['djbdns'] = "tinydns";
	//	$nval['maradns'] = "maradns";
		$nval['knot'] = "knot";
		$nval['nsd'] = "nsd";
	//	$nval['mydns'] = "mydns";
		$nval['yadifad'] = "yadifad";

		$nval['exim4'] = 'exim4';
		$nval['exim'] = 'exim';
		$nval['postfix'] = 'postfix';
	//	$nval['courier-imap'] = 'courier';
	//	$nval['spamassassin'] = 'spamassassin';
	//	$nval['dovecot'] = 'dovecot';

		$nval['pure-ftpd'] = 'pure-ftpd';
		$nval['kloxo-php'] = 'kloxo-php';
		$nval['kloxo-web'] = 'kloxo-web';
		$nval['kloxo-backend'] = 'kloxo-backend';
		$nval['kloxo-watchdog'] = 'kloxo-watchdog';
		$nval['redis-server'] = 'redis-server';
		$nval['redis'] = 'redis-server';

		$nval['iptables'] = "iptables";
		$nval['firewalld'] = "firewalld";
		$nval['ufw'] = 'ufw';
		$nval['fail2ban'] = 'fail2ban';

		return $nval;
	}

	static function isSafeUnit($name)
	{
		return is_string($name) && $name !== '' && preg_match('/^[A-Za-z0-9_.:@+-]+$/', $name) === 1;
	}

	/**
	 * Units the panel must not stop/disable/restart: killing them takes the
	 * control panel down (Hiawatha, panel PHP/backend, or the panel SQLite
	 * file). MariaDB is not on this list: the panel database is SQLite.
	 *
	 * @return list<string>
	 */
	static function protectedUnits()
	{
		return array(
			'kloxo-php', 'kloxo-web', 'kloxo-backend', 'kloxo-wrap', 'hiawatha',
			'sqlite', 'sqlite3',
		);
	}

	/**
	 * Units that Switch Program alone may start/stop/enable/disable (not Services).
	 * Rspamd is the mail spam filter; toggling it outside Switch Program would
	 * bypass the POP3/SMTP security gate.
	 *
	 * @return list<string>
	 */
	static function switchProgramOnlyUnits()
	{
		return array('rspamd');
	}

	static function isProtectedUnit($name)
	{
		$name = strtolower((string) $name);
		if ($name === '' || !self::isSafeUnit($name)) {
			return true;
		}
		if (in_array($name, self::protectedUnits(), true)) {
			return true;
		}
		$prefer = strtolower(self::preferredServiceName($name));

		return in_array($prefer, self::protectedUnits(), true);
	}

	static function isSwitchProgramOnlyUnit($name)
	{
		$name = strtolower((string) $name);
		if ($name === '' || !self::isSafeUnit($name)) {
			return false;
		}
		if (in_array($name, self::switchProgramOnlyUnits(), true)) {
			return true;
		}
		$prefer = strtolower(self::preferredServiceName($name));

		return in_array($prefer, self::switchProgramOnlyUnits(), true);
	}

	/**
	 * Whether systemctl $act is allowed for $unit.
	 * start/enable always OK for installed units; stop/disable/restart blocked for protected.
	 * Switch-Program-only units (Rspamd) refuse every act from Services.
	 */
	static function mayControlUnit($unit, $act)
	{
		$unit = (string) $unit;
		$act = (string) $act;
		if (!self::isSafeUnit($unit)
			|| !in_array($act, array('start', 'stop', 'restart', 'enable', 'disable'), true)) {
			return false;
		}
		if (self::isSwitchProgramOnlyUnit($unit)) {
			return false;
		}
		if (in_array($act, array('start', 'enable'), true)) {
			return true;
		}
		// stop / disable / restart of panel-critical units take the UI down.
		return !self::isProtectedUnit($unit);
	}

	static function hasSystemd()
	{
		return is_dir('/run/systemd/system');
	}

	/** Absolute systemctl binary, or empty if missing. */
	static function systemctlBin()
	{
		foreach (array('/bin/systemctl', '/usr/bin/systemctl') as $bin) {
			if (is_executable($bin)) {
				return $bin;
			}
		}

		return '';
	}

	/**
	 * Drain a pipe with a short timeout so a stuck systemctl cannot hang the panel.
	 *
	 * @param resource $pipe
	 */
	static function readPipeLimited($pipe, $seconds = 5)
	{
		$out = '';
		if (!is_resource($pipe)) {
			return $out;
		}
		stream_set_blocking($pipe, false);
		$deadline = microtime(true) + (float) $seconds;
		while (!feof($pipe) && microtime(true) < $deadline) {
			$chunk = fread($pipe, 8192);
			if ($chunk === false || $chunk === '') {
				usleep(50000);
				continue;
			}
			$out .= $chunk;
			if (strlen($out) > 65536) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Run systemctl with an argument array (no shell string).
	 * Uses --no-block for start/stop/restart so the request cannot hang waiting
	 * on a unit (or deadlock when controlling kloxo-backend itself).
	 *
	 * @return int process exit code, or -1 on failure / refused
	 */
	/** Absolute journalctl binary, or empty if missing. */
	static function journalctlBin()
	{
		foreach (array('/usr/bin/journalctl', '/bin/journalctl') as $bin) {
			if (is_executable($bin)) {
				return $bin;
			}
		}

		return '';
	}

	/** Last journal lines of a unit (needs root to see system units). */
	static function journalTail($unit, $lines = 12)
	{
		$bin = self::journalctlBin();
		if ($bin === '' || !self::isSafeUnit((string) $unit)) {
			return '';
		}
		$p = @proc_open(
			array($bin, '-u', (string) $unit, '-n', (string) (int) $lines, '--no-pager', '-o', 'cat'),
			array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('file', '/dev/null', 'w')),
			$pipes
		);
		if (!is_resource($p)) {
			return '';
		}
		$out = self::readPipeLimited($pipes[1], 5);
		fclose($pipes[1]);
		proc_close($p);

		return trim((string) $out);
	}

	/** Absolute ss binary, or empty if missing. */
	static function ssBin()
	{
		foreach (array('/usr/bin/ss', '/bin/ss', '/usr/sbin/ss') as $bin) {
			if (is_executable($bin)) {
				return $bin;
			}
		}

		return '';
	}

	/** Port a "bind ... Address already in use" journal line is about, or 0. */
	static function portInUseFromJournal($journal)
	{
		foreach (preg_split('/\r\n|\r|\n/', (string) $journal) ?: array() as $l) {
			if (stripos($l, 'already in use') !== false && preg_match('/:(\d{2,5})[\'":\s]/', $l, $m) === 1) {
				$port = (int) $m[1];

				return ($port > 0 && $port < 65536) ? $port : 0;
			}
		}

		return 0;
	}

	/**
	 * Who listens on a port, from `ss -lnutp` output: "127.0.0.53%lo:53 (systemd-resolve)".
	 *
	 * @return list<string>
	 */
	static function parsePortHolders($ssOutput)
	{
		$seen = array();
		foreach (preg_split('/\r\n|\r|\n/', (string) $ssOutput) ?: array() as $l) {
			$f = preg_split('/\s+/', trim($l)) ?: array();
			if (count($f) < 5 || !in_array($f[0], array('udp', 'tcp'), true)) {
				continue;
			}
			$proc = preg_match('/\(\("([^"]+)"/', $l, $m) === 1 ? $m[1] : 'unknown process';
			$seen[$f[4] . ' (' . $proc . ')'] = true;
		}

		return array_keys($seen);
	}

	/** @return list<string> */
	static function portHolders($port)
	{
		$bin = self::ssBin();
		$port = (int) $port;
		if ($bin === '' || $port < 1 || $port > 65535) {
			return array();
		}
		$p = @proc_open(
			array($bin, '-H', '-l', '-n', '-u', '-t', '-p', 'sport', '=', ':' . $port),
			array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('file', '/dev/null', 'w')),
			$pipes
		);
		if (!is_resource($p)) {
			return array();
		}
		$out = self::readPipeLimited($pipes[1], 5);
		fclose($pipes[1]);
		proc_close($p);

		return self::parsePortHolders($out);
	}

	/**
	 * Text for a unit that did not reach `active` after start/restart.
	 * `systemctl --no-block start` returns 0 at once even when the daemon then
	 * dies (port 53 taken, bad config, no database), so this is the only place
	 * the reason can be shown.
	 */
	static function describeStartFailure($unit, $state, $journal)
	{
		$lines = preg_split('/\r\n|\r|\n/', trim((string) $journal)) ?: array();
		$lines = array_values(array_filter(array_map('trim', $lines), 'strlen'));
		// A restart loop repeats the same lines; the cause is usually an error-looking
		// line before the last one, so list those first, then the final lines.
		$hits = array();
		foreach ($lines as $l) {
			if (preg_match('/fatal|error|unable|cannot|can\'t|couldn\'t|failed|denied|already in use|refused|exiting|abort|not found|no such/i', $l) === 1) {
				$hits[] = $l;
			}
		}
		$hits = array_slice(array_values(array_unique($hits)), -4);
		$last = array_slice($lines, -3);
		$tail = implode(' | ', array_values(array_unique(array_merge($hits, $last))));
		$txt = $unit . ' is ' . ($state !== '' ? $state : 'not running') . ' after start';
		if ($tail !== '') {
			$txt .= ': ' . $tail;
		} else {
			$txt .= '; see "journalctl -u ' . $unit . ' -n 50" on the server';
		}

		return $txt;
	}

	static function systemctlRun($act, $unit)
	{
		$d = self::systemctlRunDetail($act, $unit);

		return (int) $d['rc'];
	}

	/**
	 * Same as systemctlRun but returns what happened. Runs in whatever process
	 * calls it: only root can stop units, and `euid` says who that was.
	 *
	 * @return array{rc:int,out:string,err:string,euid:int}
	 */
	static function systemctlRunDetail($act, $unit)
	{
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
		$res = array('rc' => -1, 'out' => '', 'err' => '', 'euid' => $euid);
		$bin = self::systemctlBin();
		$act = (string) $act;
		$unit = (string) $unit;
		if ($bin === '') {
			$res['err'] = 'systemctl not found';

			return $res;
		}
		if (!self::isSafeUnit($unit)
			|| !in_array($act, array('start', 'stop', 'restart', 'enable', 'disable'), true)
			|| !self::mayControlUnit($unit, $act)) {
			$res['err'] = 'refused';

			return $res;
		}
		$args = array($bin, '--system');
		if (in_array($act, array('start', 'stop', 'restart'), true)) {
			$args[] = '--no-block';
		}
		$args[] = $act;
		// enable/disable refuse an alias name ("Refusing to operate on alias name or linked
		// unit file", e.g. bind9 -> named): act on the real unit.
		$target = $unit;
		if (in_array($act, array('enable', 'disable'), true)) {
			$id = self::systemdShow($unit, 'Id');
			if ($id !== '' && self::isSafeUnit($id)) {
				$target = $id;
			}
		}
		$args[] = $target;
		try {
			$p = @proc_open($args, array(
				0 => array('file', '/dev/null', 'r'),
				1 => array('pipe', 'w'),
				2 => array('pipe', 'w'),
			), $pipes, null, self::systemctlEnv());
		} catch (Throwable $e) {
			$res['err'] = 'cannot run systemctl';

			return $res;
		}
		if ($p === false || $p === null) {
			$res['err'] = 'cannot run systemctl';

			return $res;
		}
		if (isset($pipes[1])) {
			$res['out'] = self::readPipeLimited($pipes[1], 5);
			fclose($pipes[1]);
		}
		if (isset($pipes[2])) {
			$res['err'] = self::readPipeLimited($pipes[2], 5);
			fclose($pipes[2]);
		}
		$rc = -1;
		$status = @proc_get_status($p);
		if (is_array($status)) {
			if (!empty($status['running'])) {
				@proc_terminate($p);
			} elseif (isset($status['exitcode']) && (int) $status['exitcode'] >= 0) {
				// proc_close() returns -1 once proc_get_status() has reaped the child.
				$rc = (int) $status['exitcode'];
			}
		}
		$closed = (int) proc_close($p);
		$res['rc'] = $rc >= 0 ? $rc : $closed;

		// The start was accepted; make sure the daemon actually stays up.
		if ($res['rc'] === 0 && in_array($act, array('start', 'restart'), true)) {
			self::waitForUnit($unit, $act);
			$state = (string) self::systemdShow($unit, 'ActiveState');
			$sub = (string) self::systemdShow($unit, 'SubState');
			// `activating` (slow start) is not a failure; a dead or restart-looping daemon is.
			if ($state === 'failed' || $state === 'inactive'
				|| ($state === 'activating' && $sub === 'auto-restart')) {
				$res['rc'] = 1;
				$journal = self::journalTail($unit, 30);
				$res['err'] = self::describeStartFailure($unit, $state, $journal);
				$port = self::portInUseFromJournal($journal);
				if ($port > 0) {
					$who = self::portHolders($port);
					$res['err'] .= ' | port ' . $port . ' is held by: '
						. ($who === array() ? 'unknown (run: ss -lnutp sport = :' . $port . ')' : implode(', ', $who));
				}
			}
		}

		// Tell the watchdog: a unit stopped here on purpose stays stopped,
		// a unit started here is watched again. Only the root backend can write.
		if ($res['rc'] === 0 && $euid === 0 && class_exists('KloxoWatchdog', false)) {
			$id = (string) preg_replace('/\.service$/', '', (string) self::systemdShow($unit, 'Id'));
			$root = class_exists('KloxoRecovery', false) ? KloxoRecovery::rootDir() : '/opt/kloxo';
			foreach (array_unique(array_filter(array((string) preg_replace('/\.service$/', '', $unit), $id))) as $n) {
				if (in_array($act, array('stop', 'disable'), true)) {
					KloxoWatchdog::hold($n, $root);
				} elseif (in_array($act, array('start', 'restart'), true)) {
					KloxoWatchdog::release($n, $root);
				}
			}
		}

		return $res;
	}

	/**
	 * Run systemctl as root for the panel. Panel PHP-FPM is not root, so a
	 * request goes to kloxo-backend (loopback 7776) explicitly. remote_exec()
	 * falls back to running in-process when the backend fails; that would be a
	 * silent no-op as the panel user, so the caller sees `euid` and an error.
	 *
	 * @return array{ok:bool,rc:int,out:string,err:string,euid:int}
	 */
	static function controlUnit($act, $unit, $server = 'localhost')
	{
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
		$fail = array('ok' => false, 'rc' => -1, 'out' => '', 'err' => '', 'euid' => $euid);
		if (!self::mayControlUnit((string) $unit, (string) $act)) {
			$fail['err'] = 'refused';

			return $fail;
		}
		if ($euid !== 0 && function_exists('rl_exec_get') && php_sapi_name() !== 'cli') {
			try {
				$got = rl_exec_get(null, $server, array('Service__Linux', 'systemctlRunDetail'), array($act, $unit));
			} catch (Throwable $e) {
				$fail['err'] = 'kloxo-backend: ' . $e->getMessage();

				return $fail;
			}
			if (!is_array($got) || !isset($got['rc'])) {
				$fail['err'] = 'kloxo-backend gave no answer';

				return $fail;
			}
		} else {
			$got = self::systemctlRunDetail($act, $unit);
		}
		$got['out'] = isset($got['out']) ? (string) $got['out'] : '';
		$got['err'] = isset($got['err']) ? (string) $got['err'] : '';
		$got['euid'] = isset($got['euid']) ? (int) $got['euid'] : -1;
		$got['ok'] = ((int) $got['rc'] === 0);
		if (!$got['ok'] && $got['euid'] > 0) {
			$got['err'] = 'systemctl ran as uid ' . $got['euid'] . ', not root: kloxo-backend '
				. '(127.0.0.1:7776) did not handle the request. ' . $got['err'];
		}
		if (in_array((string) $act, array('start', 'stop', 'restart', 'enable', 'disable'), true)) {
			self::clearShowCache();
		}

		return $got;
	}

	/**
	 * systemctl --no-block returns at once; wait until the unit reaches the
	 * state the page will show.
	 */
	static function waitForUnit($unit, $act, $seconds = 6)
	{
		if (!in_array((string) $act, array('start', 'stop', 'restart'), true)) {
			return;
		}
		$deadline = microtime(true) + (float) $seconds;
		// A restart may still read `active` before the stop begins.
		if ($act === 'restart') {
			usleep(300000);
		}
		do {
			self::clearShowCache();
			$s = self::systemdShow($unit, 'ActiveState');
			if ($act === 'stop' && $s !== 'active' && $s !== 'deactivating') {
				return;
			}
			if ($act !== 'stop' && ($s === 'active' || $s === 'failed')) {
				return;
			}
			usleep(200000);
		} while (microtime(true) < $deadline);
	}

	static function unitName($servicename)
	{
		$servicename = (string) $servicename;
		$map = self::getMainServiceList();
		if (isset($map[$servicename]) && is_string($map[$servicename]) && $map[$servicename] !== '') {
			return $map[$servicename];
		}

		return $servicename;
	}

	/**
	 * Preferred panel name for a systemd unit (Debian/Ubuntu names).
	 * Collapses RHEL aliases (httpd/named/mysqld) onto one list row.
	 */
	static function preferredServiceName($name)
	{
		$name = (string) $name;
		$map = array(
			'httpd' => 'apache2',
			'apache2' => 'apache2',
			'named' => 'bind9',
			'bind9' => 'bind9',
			'mysqld' => 'mariadb',
			'mysql' => 'mariadb',
			'mariadb' => 'mariadb',
			'knot' => 'knot',
			'exim' => 'exim4',
			'exim4' => 'exim4',
			'postfix' => 'postfix',
			'postfix@-' => 'postfix',
			'postfix@' => 'postfix',
			'redis' => 'redis-server',
			'redis-server' => 'redis-server',
			'kloxo-web' => 'hiawatha',
			'hiawatha' => 'hiawatha',
		);

		return isset($map[$name]) ? $map[$name] : $name;
	}

	/** True when two unit names share the same systemd unit file (alias). */
	static function unitsAreSameDaemon($a, $b)
	{
		$a = (string) $a;
		$b = (string) $b;
		if ($a === '' || $b === '') {
			return false;
		}
		if ($a === $b) {
			return true;
		}
		$fa = self::systemdShow($a, 'FragmentPath');
		$fb = self::systemdShow($b, 'FragmentPath');

		return $fa !== '' && $fa === $fb;
	}


	static function phpFpmUnitNames()
	{
		$out = array();
		foreach (array('/lib/systemd/system', '/usr/lib/systemd/system', '/etc/systemd/system') as $dir) {
			$found = @glob($dir . '/php*-fpm.service');
			if (!is_array($found)) {
				continue;
			}
			foreach ($found as $f) {
				$base = basename((string)$f, '.service');
				if (self::isSafeUnit($base) && !in_array($base, $out, true)) {
					$out[] = $base;
				}
			}
		}
		sort($out, SORT_NATURAL);

		return $out;
	}

	static function unitCandidates($servicename)
	{
		$name = self::unitName($servicename);
		$map = array(
			'php-fpm' => array('php-fpm'),
			'bind9' => array('bind9', 'named'),
			'named' => array('named', 'bind9'),
			'httpd' => array('httpd', 'apache2'),
			'apache2' => array('apache2', 'httpd'),
			'mariadb' => array('mariadb', 'mysql', 'mysqld', 'mariadbd'),
			'mysql' => array('mysql', 'mariadb', 'mysqld', 'mariadbd'),
			'mysqld' => array('mysqld', 'mariadb', 'mysql', 'mariadbd'),
			'knot' => array('knot'),
			'exim4' => array('exim4', 'exim'),
			'exim' => array('exim', 'exim4'),
			'postfix' => array('postfix', 'postfix@-'),
			'pure-ftpd' => array('pure-ftpd', 'pure-ftpd-mysql'),
			'redis-server' => array('redis-server', 'redis'),
			'redis' => array('redis', 'redis-server'),
			'hiawatha' => array('hiawatha', 'kloxo-web'),
			'kloxo-web' => array('kloxo-web', 'hiawatha'),
		);
		$cands = isset($map[$name]) ? $map[$name] : array($name);
		if ($name === 'php-fpm' || preg_match('/^php[0-9.]+-fpm$/', $name) === 1) {
			$cands = array_merge($cands, self::phpFpmUnitNames());
		}

		$out = array();
		foreach ($cands as $u) {
			if (self::isSafeUnit($u) && !in_array($u, $out, true)) {
				$out[] = $u;
			}
		}

		return $out;
	}

	/** Set by tests: callable(string $unit, string $prop): string replacing `systemctl show`. */
	public static $showProbe = null;

	/** Request-scoped cache: Services list used to call systemctl dozens of times. */
	/** @var array<string, array<string, string>> */
	private static $showCache = array();

	/** @return array<string,string> */
	static function systemctlEnv()
	{
		$prev = getenv();
		$env = is_array($prev) ? $prev : array();
		$env['PATH'] = '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin';
		$env['LC_ALL'] = 'C';
		$env['LANG'] = 'C';
		$env['SYSTEMD_COLORS'] = '0';
		$env['SYSTEMD_PAGER'] = '';
		unset($env['DBUS_SESSION_BUS_ADDRESS'], $env['XDG_RUNTIME_DIR']);

		return $env;
	}

	/** Clear the per-request systemctl show cache (tests). */
	static function clearShowCache()
	{
		self::$showCache = array();
	}

	/**
	 * One systemctl show for several properties (cached per unit for this request).
	 *
	 * @param list<string> $props
	 * @return array<string, string>
	 */
	static function systemdShowProps($unit, array $props)
	{
		$unit = (string) $unit;
		$want = array();
		foreach ($props as $p) {
			$p = (string) $p;
			if (self::isSafeUnit($p)) {
				$want[$p] = true;
			}
		}
		if ($unit === '' || $want === array() || !self::isSafeUnit($unit)) {
			return array();
		}

		$out = array();
		$missing = array();
		foreach (array_keys($want) as $p) {
			if (isset(self::$showCache[$unit][$p])) {
				$out[$p] = self::$showCache[$unit][$p];
			} else {
				$missing[] = $p;
			}
		}
		if ($missing === array()) {
			return $out;
		}

		if (is_callable(self::$showProbe)) {
			foreach ($missing as $p) {
				$r = call_user_func(self::$showProbe, $unit, $p);
				$v = is_string($r) ? trim($r) : '';
				self::$showCache[$unit][$p] = $v;
				$out[$p] = $v;
			}

			return $out;
		}
		if (!self::hasSystemd()) {
			return $out;
		}
		$bin = self::systemctlBin();
		if ($bin === '') {
			return $out;
		}

		$argv = array($bin, '--system', 'show', '--no-pager');
		foreach ($missing as $p) {
			$argv[] = '-p';
			$argv[] = $p;
		}
		$argv[] = $unit;

		try {
			$proc = @proc_open($argv, array(
				0 => array('file', '/dev/null', 'r'),
				1 => array('pipe', 'w'),
				2 => array('pipe', 'w'),
			), $pipes, null, self::systemctlEnv());
		} catch (Throwable $e) {
			return $out;
		}
		if ($proc === false || $proc === null) {
			return $out;
		}
		$raw = '';
		if (isset($pipes[1])) {
			$raw = self::readPipeLimited($pipes[1], 2);
			fclose($pipes[1]);
		}
		if (isset($pipes[2])) {
			self::readPipeLimited($pipes[2], 1);
			fclose($pipes[2]);
		}
		$status = @proc_get_status($proc);
		if (is_array($status) && !empty($status['running'])) {
			@proc_terminate($proc);
		}
		proc_close($proc);

		$parsed = array();
		foreach (preg_split("/\r\n|\n|\r/", (string) $raw) as $line) {
			$line = trim((string) $line);
			if ($line === '' || !str_contains($line, '=')) {
				continue;
			}
			$eq = strpos($line, '=');
			$key = substr($line, 0, $eq);
			if (isset($want[$key])) {
				$parsed[$key] = substr($line, $eq + 1);
			}
		}
		foreach ($missing as $p) {
			$v = isset($parsed[$p]) ? (string) $parsed[$p] : '';
			self::$showCache[$unit][$p] = $v;
			$out[$p] = $v;
		}

		return $out;
	}

	static function systemdShow($unit, $prop)
	{
		$props = self::systemdShowProps((string) $unit, array((string) $prop));

		return isset($props[$prop]) ? (string) $props[$prop] : '';
	}

	/** Prefix for the file checks below; tests point it at a throw-away tree. */
	public static $fsRoot = '';

	/** Set by tests: callable(string $path): ?string, dpkg status ('ii', 'rc', ...) of the package owning $path. */
	public static $pkgStateProbe = null;

	/** dpkg status abbreviation of the package that owns $path ('' = unknown / not a dpkg host). */
	static function packageStateOfFile($path)
	{
		if (is_callable(self::$pkgStateProbe)) {
			$r = call_user_func(self::$pkgStateProbe, (string) $path);

			return is_string($r) ? $r : '';
		}
		$bin = is_executable('/usr/bin/dpkg-query') ? '/usr/bin/dpkg-query' : '';
		if ($bin === '' || strpos((string) $path, "\0") !== false) {
			return '';
		}
		$run = static function (array $argv) {
			$p = @proc_open($argv, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
			if (!is_resource($p)) {
				return '';
			}
			$out = (string) stream_get_contents($pipes[1]);
			stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			proc_close($p);

			return trim($out);
		};
		$owner = $run(array($bin, '-S', (string) $path));
		if (preg_match('/^([a-z0-9][a-z0-9.+-]*)(?::[a-z0-9]+)?: /', $owner, $m) !== 1) {
			return '';
		}

		return substr($run(array($bin, '-W', '-f=${db:Status-Abbrev}', $m[1])), 0, 2);
	}

	/**
	 * A SysV script that is all that remains of a removed package (`apt remove` keeps
	 * conffiles such as /etc/init.d/exim4 and its rc links): systemd still generates a
	 * unit from it, but nothing is installed. True only when there is no native unit
	 * file and dpkg says the owning package is not installed. The Services list keeps
	 * such a row (the MTA Switch Program replaced stays visible) but it always reads
	 * State off and Sb off, and its icons refuse to act.
	 */
	static function isRemovedSysvLeftover($unit)
	{
		if (!self::isSafeUnit($unit)) {
			return false;
		}
		$root = self::$fsRoot;
		$script = '/etc/init.d/' . $unit;
		if (!is_file($root . $script)) {
			return false;
		}
		if (self::unitFileExists($unit)) {
			return false;
		}
		$state = self::packageStateOfFile($script);

		return $state !== '' && $state !== 'ii' && $state !== 'hi';
	}

	/** SysV runlevel links: enabled when an S link exists in runlevels 2-5 (update-rc.d disable turns S into K). */
	static function sysvLinksEnabled($unit)
	{
		if (!self::isSafeUnit($unit)) {
			return false;
		}
		foreach (array(2, 3, 4, 5) as $lvl) {
			$found = @glob(self::$fsRoot . '/etc/rc' . $lvl . '.d/S[0-9][0-9]' . $unit);
			if (is_array($found) && $found !== array()) {
				return true;
			}
		}

		return false;
	}

	static function unitIsInstalled($unit)
	{
		if (!self::isSafeUnit($unit)) {
			return false;
		}
		if (self::$fsRoot === '' && function_exists('isServiceExists') && isServiceExists($unit)) {
			return true;
		}
		if (self::unitFileExists($unit)) {
			return true;
		}
		$load = self::systemdShow($unit, 'LoadState');

		return in_array($load, array('loaded', 'masked', 'alias', 'stub', 'merged'), true);
	}

	/**
	 * Native unit file, including Ubuntu Postfix's instance template
	 * (`postfix.service` is often an alias of `postfix@-.service`; the file on
	 * disk is `postfix@.service`).
	 */
	static function unitFileExists($unit)
	{
		if (!self::isSafeUnit($unit)) {
			return false;
		}
		$names = array($unit . '.service');
		if (strpos($unit, '@') !== false) {
			$names[] = preg_replace('/@.*$/', '@', $unit) . '.service';
		} else {
			$names[] = $unit . '@.service';
		}
		$root = self::$fsRoot;
		foreach (array('/lib/systemd/system', '/usr/lib/systemd/system', '/etc/systemd/system') as $dir) {
			foreach ($names as $n) {
				if ($n !== '.service' && file_exists($root . $dir . '/' . $n)) {
					return true;
				}
			}
		}

		return false;
	}

	static function resolveInstalledUnit($servicename)
	{
		$installed = array();
		foreach (self::unitCandidates($servicename) as $u) {
			if (self::unitIsInstalled($u)) {
				$installed[] = $u;
			}
		}
		if ($installed === array()) {
			return '';
		}
		foreach ($installed as $u) {
			if (self::systemdShow($u, 'ActiveState') === 'active') {
				return $u;
			}
		}
		$plain = array();
		foreach ($installed as $u) {
			if (strpos($u, '@') === false) {
				$plain[] = $u;
			}
		}
		if ($plain !== array()) {
			return $plain[count($plain) - 1];
		}

		return $installed[0];
	}

	static function bootStateOn($unit)
	{
		if (self::isRemovedSysvLeftover($unit)) {
			return false;
		}
		$en = self::systemdShow($unit, 'UnitFileState');
		if ($en === 'generated') {
			// A unit systemd generated from a SysV script: UnitFileState is always
			// "generated" and says nothing about boot. The rc links decide.
			$src = self::systemdShow($unit, 'SourcePath');
			if ($src === '/etc/init.d/' . $unit || $src === '/etc/rc.d/init.d/' . $unit) {
				return self::sysvLinksEnabled($unit);
			}
		}

		return in_array($en, array(
			'enabled', 'enabled-runtime', 'static', 'indirect', 'generated', 'alias',
		), true);
	}

	static function checkService($name)
	{
		$unit = self::resolveInstalledUnit($name);
		if ($unit === '') {
			$unit = self::isSafeUnit((string)$name) ? (string)$name : '';
		}
		if ($unit === '') {
			return 'off';
		}
		if (self::hasSystemd()) {
			return self::systemdShow($unit, 'ActiveState') === 'active' ? 'on' : 'off';
		}

		return self::processIsRunning($unit) ? 'on' : 'off';
	}

	static function processIsRunning($name)
	{
		if (!self::isSafeUnit($name)) {
			return false;
		}
		$names = array($name);
		$alias = array(
			'mariadb' => array('mariadbd', 'mysqld'),
			'mysql' => array('mysqld', 'mariadbd'),
			'mysqld' => array('mysqld', 'mariadbd'),
			'bind9' => array('named'),
			'named' => array('named'),
			'knot' => array('knotd'),
			'apache2' => array('apache2', 'httpd'),
			'exim4' => array('exim4', 'exim'),
			'postfix' => array('master', 'postfix'),
		);
		if (isset($alias[$name])) {
			$names = array_merge($names, $alias[$name]);
		}
		foreach ($names as $n) {
			if (!self::isSafeUnit($n)) {
				continue;
			}
			try {
				$out = lxshell_output('pgrep', '-x', $n);
			} catch (Throwable $e) {
				$out = '';
			}
			if (is_string($out) && trim($out) !== '') {
				return true;
			}
		}

		return false;
	}

	static function getRunLevel()
	{
		$v = trim((string) lxshell_output("runlevel"));
		$v = explode(" ", $v);
		
		return isset($v[1]) ? $v[1] : '3';
	}

	static function checkServiceOn($service)
	{
		$unit = self::resolveInstalledUnit($service);
		if ($unit === '') {
			$unit = self::isSafeUnit((string)$service) ? (string)$service : '';
		}
		if ($unit === '') {
			return false;
		}
		if (self::hasSystemd()) {
			return self::bootStateOn($unit);
		}

		return false;
	}

	/** systemd ActiveState only: "active" / "inactive" / "not installed". */
	static function formatStatus($active, $sub, $installed)
	{
		unset($sub);
		if (!$installed) {
			return 'not installed';
		}

		return is_string($active) && $active !== '' ? $active : 'unknown';
	}

	static function getServiceDetails($list)
	{
		if (!is_array($list)) {
			return array();
		}

		// Key by preferred family (bind9/named → bind9) so systemd aliases of the
		// same daemon do not produce two installed rows.
		$byFamily = array();

		foreach ($list as $key => &$__l) {
			if (!is_array($__l)) {
				continue;
			}
			$__l['install_state'] = 'dull';
			$__l['state'] = 'off';
			$__l['boot_state'] = 'off';
			$__l['active_state'] = '';
			$__l['sub_state'] = '';
			$__l['status_f'] = 'not installed';

			$svc = isset($__l['servicename']) ? (string) $__l['servicename'] : '';
			$unit = self::resolveInstalledUnit($svc);
			if ($unit === '') {
				continue;
			}

			// Ubuntu default SQL is MariaDB. Hide mysqld/mysql only when they are
			// the same systemd unit/alias as mariadb. A distinct mysql-server
			// package (different FragmentPath) stays listed and can be started
			// from Services after install left it stopped.
			if (in_array($svc, array('mysql', 'mysqld'), true)) {
				$mariaUnit = self::resolveInstalledUnit('mariadb');
				if ($mariaUnit !== '' && self::unitsAreSameDaemon($unit, $mariaUnit)) {
					continue;
				}
			}

			// Family key: named+bind9 → bind9, httpd+apache2 → apache2, even when
			// systemd LoadState is true for both the real unit and its alias.
			$family = self::preferredServiceName($unit);
			if ($family === $unit) {
				$family = self::preferredServiceName($svc);
			}
			if (isset($byFamily[$family])) {
				$prevKey = $byFamily[$family];
				$prevSvc = isset($list[$prevKey]['servicename']) ? (string) $list[$prevKey]['servicename'] : '';
				// Prefer the Debian/Ubuntu catalog name (bind9, apache2, mariadb).
				if ($svc === $family && $prevSvc !== $family) {
					$list[$prevKey]['install_state'] = 'dull';
					$list[$prevKey]['state'] = 'off';
					$list[$prevKey]['boot_state'] = 'off';
					$byFamily[$family] = $key;
				} else {
					continue;
				}
			} else {
				$byFamily[$family] = $key;
			}

			$__l['install_state'] = 'on';
			if (self::hasSystemd() || is_callable(self::$showProbe)) {
				$__l['active_state'] = self::systemdShow($unit, 'ActiveState');
				$__l['sub_state'] = self::systemdShow($unit, 'SubState');
				$__l['state'] = $__l['active_state'] === 'active' ? 'on' : 'off';
				$__l['boot_state'] = self::bootStateOn($unit) ? 'on' : 'off';
			} else {
				$__l['boot_state'] = self::checkServiceOn($unit) ? 'on' : 'off';
				$grep = isset($__l['grepstring']) ? (string) $__l['grepstring'] : $unit;
				$__l['state'] = (self::processIsRunning($unit) || self::processIsRunning($grep)) ? 'on' : 'off';
				$__l['active_state'] = $__l['state'] === 'on' ? 'active' : 'inactive';
			}
			$__l['status_f'] = self::formatStatus($__l['active_state'], $__l['sub_state'], true);
		}
		unset($__l);

		return $list;
	}
}
