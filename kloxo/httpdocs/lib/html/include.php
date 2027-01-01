<?php 

$path = __FILE__;
$dir = dirname(dirname(dirname($path)));
include_once "$dir/lib/html/includecore.php";

print_time("include");
include_once "$dir/lib/php/lxclass.php"  ;
include_once "$dir/lib/html/commonfslib.php";
include_once "$dir/lib/html/objectactionlib.php";
include_once "$dir/lib/html/commandlinelib.php";
include_once "$dir/lib/sgbl.php";
include_once "$dir/lib/gbl.php";
include_once "$dir/lib/html/lib.php";
include_once "$dir/lib/php/lxlib.php" ;
include_once "$dir/lib/php/kloxo_pma.php";
include_once "$dir/lib/php/kloxo_ufw.php";
include_once "$dir/lib/php/kloxo_selfupdate.php";
include_once "$dir/lib/php/kloxo_releasenotes.php";
include_once "$dir/lib/php/kloxo_fail2ban.php";
include_once "$dir/lib/php/kloxo_ssl.php";
include_once "$dir/lib/php/kloxo_stats.php";
include_once "$dir/lib/php/kloxo_timezone.php";
include_once "$dir/lib/php/kloxo_logwatch.php";
include_once "$dir/lib/php/kloxo_hostname.php";
include_once "$dir/lib/php/kloxo_authlog.php";
include_once "$dir/lib/php/kloxo_apt.php";
include_once "$dir/lib/php/kloxo_sqlite.php";
include_once "$dir/lib/php/storage/bootstrap.php";
KloxoTimezone::apply(); // panel timezone (Server > Timezone) for every date the panel prints
include_once "$dir/lib/php/kloxo_mta.php";
include_once "$dir/lib/php/kloxo_webcache.php";
include_once "$dir/lib/php/kloxo_phpver.php";
include_once "$dir/lib/php/kloxo_ftptest.php";
include_once "$dir/lib/php/kloxo_logretention.php";
include_once "$dir/lib/php/kloxo_phpfpm.php";
include_once "$dir/lib/php/kloxo_client_unix.php";
include_once "$dir/lib/php/kloxo_apps_db.php";
include_once "$dir/lib/php/kloxo_apps_jobs.php";
include_once "$dir/lib/php/kloxo_mailpolicy.php";
include_once "$dir/lib/php/kloxo_mail.php";
include_once "$dir/lib/php/kloxo_backup.php";
include_once "$dir/lib/php/kloxo_backup_queue.php";
include_once "$dir/lib/php/kloxo_cpanel.php";
include_once "$dir/lib/php/kloxo_mailview.php";
include_once "$dir/lib/php/kloxo_notifyinbox.php";
include_once "$dir/lib/php/kloxo_mailusage.php";
include_once "$dir/lib/php/kloxo_customicon.php";
include_once "$dir/lib/php/kloxo_filegator.php";
include_once "$dir/lib/php/kloxo_watchdog.php";
include_once "$dir/lib/php/kloxo_recovery.php";
include_once "$dir/lib/php/common.inc";
include_once "$dir/lib/html/remotelib.php";
include_once "$dir/lib/php/lxdb.php";
include_once "$dir/lib/define.php";
include_once "$dir/lib/driver_define.php";
include_once "$dir/lib/sgbl.php";
//include_once "$dir/lib/common.inc";//include_once "$dir/lib/html/xmlinclude.php";
// This is the program specific common lib. There is no need dump everything lib/html/lib.php which has become too large.
// include_once "$dir/lib/programlib.php";

// that mean no Localize before 6.2.x
if (file_exists("$dir/l18n/l18n.php")) {
	// New Localize system (Kloxo 6.2.x) Issue #397
	include_once "$dir/l18n/l18n.php";
}


if (lxfile_exists("../etc/classdefine")) {
	$list = lscandir_without_dot("../etc/classdefine");
	foreach($list as $l) {
		if (cse($l, "phps")) {
			include_once "../etc/classdefine/$l";
		}
	}
}

//print_time("include", "include");
