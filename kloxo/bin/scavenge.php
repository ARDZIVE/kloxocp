<?php
//
//	Kloxo CP, Hosting Panel
//
//	Copyright (C) 2000-2009	 LxLabs
//	Copyright (C) 2009-2010	 LxCenter
//
//	This program is free software: you can redistribute it and/or modify
//	it under the terms of the GNU Affero General Public License as
//	published by the Free Software Foundation, either version 3 of the
//	License, or (at your option) any later version.
//
//	This program is distributed in the hope that it will be useful,
//	but WITHOUT ANY WARRANTY; without even the implied warranty of
//	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//	GNU Affero General Public License for more details.
//
//	You should have received a copy of the GNU Affero General Public License
//	along with this program.  If not, see <http://www.gnu.org/licenses/>.
//
//  This is the scavenge file. It is a master cronjob that runs once every 24h (default at 3:57 AM)
//

include_once "lib/html/displayinclude.php";

exit_if_secondary_master();
exit_if_another_instance_running();
scavenge_main();
	
function scavenge_main() {
	global $gbl, $sgbl, $login, $ghtml;

	initProgramlib('admin');
	
	$starttime = date('Y/m/d H:i:s', time());

	log_shell("Scavenge: Start");
	// argv PHP runs — never passthru("$php …") shell string (security GG6).
	$php = isset($sgbl->__path_php_path) ? (string) $sgbl->__path_php_path : '';
	$runPhp = static function (string $script) use ($php): void {
		if ($php === '' || !is_file($php) || str_contains($php, "\0")
			|| str_contains($script, "\0") || !is_file($script)) {
			return;
		}
		$desc = array(
			0 => array('file', '/dev/null', 'r'),
			1 => array('file', 'php://stdout', 'w'),
			2 => array('file', 'php://stderr', 'w'),
		);
		$p = @proc_open(array($php, $script), $desc, $pipes);
		if (is_resource($p)) {
			proc_close($p);
		}
	};
	log_shell("Scavenge: Collect Traffic");
	$runPhp('../bin/gettraffic.php');
	log_shell("Scavenge: Collect Quota");
	$runPhp('../bin/collectquota.php');

/*
	// MR -- moving scavenge for backup to cron setting in /etc/cron.d/backup

	log_shell("Scavenge: Schedule backups");
	// $runPhp('../bin/common/schedulebackup.php');
	log_shell("Scavenge: Self backup");
	// $runPhp('../bin/common/mebackup.php');
*/
	log_shell("Scavenge: Clear Sessions");
	$runPhp('../bin/common/clearsession.php');

	log_shell("Scavenge: Check Cluster Disk Quota");
	checkClusterDiskQuota();

	$driverapp = $gbl->getSyncClass(null, 'localhost', 'web');
	// Lighttpd removed; never restart via system() (security FF6).
	// was: system("service lighttpd restart");
	log_shell("Scavenge: Fix log dir");
	$runPhp('../bin/common/fixlogdir.php');

	// EasyInstaller scavenge step removed (security PP5).

	log_shell("Scavenge: Watchdog checks");
	$rs = get_all_pserver();

	foreach ($rs as $r) {
	    watchdog::addDefaultWatchdog($r);
	}

	log_shell("Scavenge: Collect LxGuard info");
	lxguard::collect_lxguard();
	log_shell("Scavenge: Fix MySQL root password");
	fix_all_mysql_root_password();
	// Updates are handled by kloxo-selfupdate (Update page); only keep the panel timezone here.
	KloxoTimezone::apply();

	$endtime = date('Y/m/d H:i:s', time());

	$subj = "Scavenge has completed";

	$msg  = "Scavenge started: {$starttime}\n";
	$msg .= "Scavenge completed: {$endtime}";

	if (file_exists("/opt/kloxo/etc/flag/enablescavengesendmail.flg")) {
	//	lx_mail(null, $login->contactemail, $subj, $msg);
		callInBackground("lx_mail", array(null, $login->contactemail, $subj, $msg));
	}
}
