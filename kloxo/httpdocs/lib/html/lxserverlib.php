<?php

function lxserver_main()
{
	global $gbl, $sgbl, $login, $ghtml;
	global $argv, $argc;

	// Set time limit to indefinite execution


	$mode = (isset($argv[1]) && is_string($argv[1])) ? $argv[1] : '';

	if ($mode === 'slave') {
		$login = new Client(null, null, 'slave');

		//Initthisdef uses the db to load the drivers. NO longer callable in slave.
	//	$login->initThisDef();
		$gbl->is_slave = true;
		$gbl->is_master = false;
		// Filtered load only (security U2) — no bare unserialize fallback.
		$rmt = function_exists('kloxo_load_slave_db') ? kloxo_load_slave_db() : false;
		if (!is_object($rmt) || !isset($rmt->password) || !is_string($rmt->password) || $rmt->password === '') {
			print("slave-db missing or unreadable\n");
			exit(1);
		}
		$login->password = $rmt->password;
		$argv[1] = "Running as Slave";
	} else if ($mode === 'master') {
		$login = new Client(null, null, 'admin');
		$gbl->is_master = true;
		$gbl->is_slave = false;
		// MariaDB down at start (reboot, crash): stay up anyway. The recovery
		// console (/recovery/) needs this backend to start MariaDB. Requests
		// authenticate from kloxo.pass, not from the database, and the object
		// is loaded as soon as the database answers (do_server_stuff).
		try {
			$login->get();
			$gbl->db_degraded = false;
		} catch (Throwable $e) {
			$gbl->db_degraded = true;
			print("Database not reachable ({$e->getMessage()}); backend runs without it until it is back\n");
		}
		$argv[1] = "Running as Master";
	} else {
		print("Wrong arguments\n");

		exit(1);
	}

	$login->cttype = 'admin';

//	set_error_handler("lx_error_handler");
//	set_exception_handler("lx_exception_handler");

	set_time_limit(0);

	some_server();
}

function do_server_stuff()
{
	global $gbl, $sgbl, $login, $ghtml;

	// Site PHP install/remove requests dropped by the panel (lxlabs cannot apt).
	if (function_exists('posix_geteuid') && posix_geteuid() === 0
		&& class_exists('KloxoPhpver', false) && method_exists('KloxoPhpver', 'runDroppedRequest')) {
		try {
			KloxoPhpver::runDroppedRequest();
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'sitephp job: ' . $e->getMessage());
			}
		}
	}

	// Add Client / Domain / mailname drop-files: never run sync inline in the
	// backend accept loop (nginx -t would stall every rl_exec). Kick only when
	// a drop file exists and no drain is already running — an unconditional
	// kick here (every accept + 30s select timeout) fork-bombed PHP to OOM.
	if (function_exists('posix_geteuid') && posix_geteuid() === 0
		&& function_exists('kloxo_kick_dropped_client_jobs')) {
		try {
			kloxo_kick_dropped_client_jobs();
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'client-sync job: ' . $e->getMessage());
			}
		}
	}

	// upcp restarts this backend, not nginx. If port 80 still serves the
	// Ubuntu default page, rebuild the Kloxo vhosts in a detached process.
	if (function_exists('posix_geteuid') && posix_geteuid() === 0
		&& function_exists('kloxo_kick_nginx_vhost_heal')) {
		try {
			kloxo_kick_nginx_vhost_heal();
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'nginx vhost heal: ' . $e->getMessage());
			}
		}
	}

//	dprint("in Do server stuff\n");

	try {
		timed_execution();

		if (!empty($gbl->db_degraded)) {
			// retry with a fresh object; keep serving requests meanwhile
			try {
				$fresh = new Client(null, null, 'admin');
				$fresh->get();
				$fresh->cttype = 'admin';
				$login = $fresh;
				$gbl->db_degraded = false;
				print("Database is back; backend loaded the panel data\n");
			} catch (Throwable $e) {
				return;
			}
		}

		if ($sgbl->is_this_master()) {
			$schour = null;
			$schour = $login->getObject('general')->generalmisc_b->scavengehour;
			$scminute = $login->getObject('general')->generalmisc_b->scavengeminute;

		//	dprint("Cron exec $schour, $scminute\n");

			if ($schour) {
				cron_exec($schour, $scminute, "exec_scavenge");
			} else {
				cron_exec("3", "57", "exec_scavenge");
			}
		}
	} catch (exception $e) {
		print("Caught Exception: ");
		print($e->getMessage());
		print("\n");
	}
}

function cron_exec($hour, $minute, $func)
{
	static $localvar;

//	dprint("in Cron exec\n");
//	dprintr($localvar);

	$time = mktime($hour, $minute, 0, date('n'), date('j'), date("Y"));
	$now = time();

	if (isset($localvar[$func]) && $localvar[$func]) {
	//	dprint("Already execed \n");

		if ($now > $time + 2 * 60) {
			$localvar[$func] = false;
		}
		return;

	}

	if ($now > $time && $now < $time + 2 * 60) {
		$localvar[$func] = true;
		log_log("cron_exec", "Execing $func");
		$func();
	}
}

function timed_exec($time, $func)
{
	$v = "global_v$func";
	global $$v;

	$ct = time();

	if (($ct - $$v) >= $time * 30) {
	//	dprint("Executing at $ct {$$v} rd time $func\n");
		$$v = $ct;
		$func();
	}
}

function exec_scavenge()
{
	global $gbl, $sgbl, $login, $ghtml;

	dprint("Execing collect quota\n");

	$olddir = getcwd();
	lchdir("__path_program_htmlbase");

	// argv PHP path (security JJ2).
	$php = (string) $sgbl->__path_php_path;
	if ($php !== '' && !str_contains($php, chr(0))) {
		exec_with_all_closed(array($php, '../bin/scavenge.php'));
	}

	lchdir($olddir);
}

function checkRestart()
{
	global $gbl, $sgbl, $login, $ghtml;

	$res = lscandir_without_dot("{$sgbl->__path_program_etc}/.restart");

	if ($res === false) {
		dprint(".restart does not exist... Creating\n");
		lxfile_mkdir("__path_program_etc/.restart");
		lxfile_generic_chown("{$sgbl->__path_program_etc}/.restart", "lxlabs");
	}

	foreach ((array)$res as $r) {
		if (csb($r, "._restart_")) {
			$cmd = strfrom($r, "._restart_");
		}

		lunlink("__path_program_etc/.restart/$r");
		dprint("Restarting $cmd\n");

		// THe 3,4 etc are the tcp ports of this program, and it should be closed, else some programs will grab it.
		//exec("/etc/init.d/$cmd restart  </dev/null >/dev/null 2>&1 3</dev/null 4</dev/null 5</dev/null 6</dev/null &");
		switch ($cmd) {
			case 'lxcollectquota':
				exec_justdb_collectquota();
				break;

			case 'openvz_tc':
				exec_openvz_tc();
				break;

			default:
				// MR -- temporary solution because this process always get 'nginxproxy'
				// if nginxproxy as webserver -- look like get info from slavedb

				if (strpos($cmd, 'proxy') !== false) {
					$t = str_replace('proxy', '', $cmd);
					$cmdlist = array($t, 'httpd');
				} else {
					$cmdlist = array($cmd);
				}

				foreach ($cmdlist as $key => $cmd) {
					$l = getLinkCustomfile("{$sgbl->__path_program_etc}/process", $cmd);
					
					$c = null;
					
					if (file_exists($l)) {
						$c = file_get_contents($l);
					}

					if ($c) {
						// Process file must be allowlisted argv form (security JJ2).
						exec_with_all_closed($c);
					} else {
						$cmd = (string) $cmd;
						if (preg_match('/^[A-Za-z0-9._-]+$/', $cmd) !== 1) {
							continue;
						}
						if (strpos($cmd, 'restart-') !== false || $cmd === 'restart') {
							exec_with_all_closed(array('sh', "/script/{$cmd}", '-y'));
						} else {
							exec_with_all_closed(array('systemctl', 'restart', $cmd));
						}
					}
				}

				break;
		}
	}
}

function exec_openvz_tc()
{
	lxshell_background("sh", "__path_program_etc/openvz_tc.sh");
}

function special_bind_restart($cmd)
{
	global $gbl, $sgbl, $login, $ghtml;

	// argv-only systemctl — never shell-interpolate $cmd (security DD5).
	$cmd = is_string($cmd) ? $cmd : '';
	if ($cmd === '' || preg_match('/^[A-Za-z0-9_.:@+-]+$/', $cmd) !== 1) {
		return;
	}
	$bin = is_executable('/bin/systemctl') ? '/bin/systemctl'
		: (is_executable('/usr/bin/systemctl') ? '/usr/bin/systemctl' : '');
	if ($bin === '') {
		return;
	}

	if (myPcntl_fork() === 0) {
		if (isset($sgbl->__local_socket) && is_resource($sgbl->__local_socket)) {
			socket_close($sgbl->__local_socket);
		}
		$desc = array(
			0 => array('file', '/dev/null', 'r'),
			1 => array('file', '/dev/null', 'w'),
			2 => array('file', '/dev/null', 'w'),
		);
		$p = @proc_open(
			array($bin, '--system', '--no-block', 'restart', $cmd),
			$desc,
			$pipes
		);
		if (is_resource($p)) {
			proc_close($p);
		}
		exit;
	} else {
		myPcntl_wait();
	}
}

function reload_lxserver_password()
{
	global $gbl, $sgbl, $login, $ghtml;

	static $time;

	$stat = llstat("__path_admin_pass");
	$cur = $stat['mtime'];

	if ($cur > $time) {
		$rmt = lfile_get_contents("__path_admin_pass");
		$login->password = $rmt;
		$time = $cur;
	}

}

function root_main($d)
{
	reload_lxserver_password();

	try {
		$res = do_root_main($d);
		$res->exception = null;
	} catch (exception $e) {
		dprint("Coaught Execption: " . $e->getMessage());
		$res = new Remote();
		$res->ret = -1;
		$res->exception = $e;
	}

	return $res;
}

function do_root_main($data)
{
	dprintr("Remote: ");
	dprintr($data);

	return do_remote($data);
}

