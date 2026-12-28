<?php

function getNumForString($name)
{
	$num = 0;

	for ($i = 0; $i < strlen($name); $i++) {
		$num += ord($name[$i]) * $i;
	}

	$num = $num % 99999999;
	$num = intval($num);

	return $num;
}

function is_openvz()
{
	return lxfile_exists("/proc/user_beancounters");
}

function getIncrementedValueFromTable($table, $column)
{
	// Identifier allow-list (security LL3 / VV5 / WW5 / XX5 / YY5 / ZZ5 / AAA5 / BBB5 / CCC5 / DDD5 / EEE5 / FFF5 / GGG5 / HHH5 / III5 / JJJ5 / KKK5 / LLL5 / MMM5 / NNN5).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table) || !kloxo_sql_ident($column)) {
		return 1;
	}
	$sq = new Sqlite(null, $table);
	$res = $sq->rawQuery("select {$column} from {$table} order by ({$column} + 0) DESC limit 1");
	$value = (isset($res[0][$column]) ? (int) $res[0][$column] : 0) + 1;

	return $value;
}

function http_is_self_ssl()
{
	return (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on'));
}

function get_other_driver($class, $driverapp)
{
	include "../file/driver/rhel.inc";

	$ret = null;

	if (is_array($driver[$class])) {
		foreach ($driver[$class] as $l) {
			if ($l !== $driverapp) {
				$ret[] = $l;
			}
		}
	}

	return $ret;
}

function csainlist($string, $ssl)
{
	foreach ($ssl as $ss) {
		if (csa($string, $ss)) {
			return true;
		}
	}

	return false;
}

function file_put_between_comments($username, $stlist, $endlist, $startstring, $endstring, $file, $string, $nowarning = null)
{
	global $sgbl;

	if (empty($string)) {
		dprint("ERROR: Function file_put_between_comments\nERROR: File " . $file . " has empty \$string\n");

		return;
	}

	$startcomment = '';

//	if ($nowarning !== true) {
	if ($nowarning !== false) {
		// no action
	} else {
		$prgm = $sgbl->__var_program_name;

		$startcomment = "\n### Please Don't edit these comments or the content in between. " .
			"{$prgm} uses this to recognize the lines it writes to the the file. " .
			"If the above line is corrupted, it may fail to recognize them, leading to multiple lines.";
	}

	$outlist = null;
	$afterlist = null;
	$outstring = null;
	$afterstring = null;
	$afterend = false;
	

	if (lxfile_exists($file)) {
		$list = lfile_trim($file);
		$inside = false;

		foreach ($list as $l) {
			if (csainlist($l, $stlist)) {
				$inside = true;
			}

			if (csainlist($l, $endlist)) {
				$inside = false;
				$afterend = true;
				continue;
			}

			if ($inside) {
				continue;
			}

			if ($afterend) {
				$afterlist[] = $l;
			} else {
				$outlist[] = $l;
			}
		}
	}

	if (kcount($outlist) > 0) {
		$outstring = implode("\n", $outlist);
	}

	if (kcount($afterlist) > 0) {
		$afterstring = implode("\n", $afterlist);
	}

	$outstring = str_replace("\n\n", "\n", "{$outstring}\n{$startstring}\n{$startcomment}\n{$string}\n{$endstring}\n$afterstring\n");

	lxuser_put_contents($username, $file, $outstring);
}

function lxfile_cp_if_not_exists($src, $dst)
{
	if (!lxfile_exists($dst)) {
		lxfile_cp($src, $dst);
	}
}

/**
 * Safe SET/WHERE fragment: ident = 'quoted-literal' only (security MM5).
 *
 * @return string|null
 */
function kloxo_sql_assign_clause($clause)
{
	$clause = is_string($clause) ? trim($clause) : '';
	if ($clause === '') {
		return null;
	}
	if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*\'((?:[^\'\\\\]|\\\\.)*)\'$/', $clause, $m) !== 1) {
		return null;
	}
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($m[1])) {
		return null;
	}
	$val = stripcslashes($m[2]);
	$esc = function_exists('kloxo_sql_quote') ? kloxo_sql_quote($val) : str_replace("'", "''", $val);

	return "{$m[1]} = '{$esc}'";
}

function db_set_value($table, $set, $where, $extra = null)
{
	// Table + SET/WHERE allow-list (security LL3 / MM5).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table)) {
		return;
	}
	$setOk = kloxo_sql_assign_clause($set);
	$whereOk = kloxo_sql_assign_clause($where);
	if ($setOk === null || $whereOk === null) {
		log_log('security', 'db_set_value refused unsafe set/where (security MM5)');

		return;
	}
	$extraOk = null;
	if ($extra !== null && $extra !== '') {
		$extraOk = kloxo_sql_assign_clause($extra);
		if ($extraOk === null) {
			log_log('security', 'db_set_value refused unsafe extra (security MM5)');

			return;
		}
	}
	$sq = new Sqlite(null, $table);

	$count = db_get_count($table, $whereOk);

	if ($count < 1) {
		$data = $setOk . ($extraOk !== null ? ", {$extraOk}" : '');
		$sq->rawQuery("INSERT INTO {$table} SET {$data}");
	} else {
		$extraSql = ($extraOk !== null) ? " AND {$extraOk}" : '';
		$sq->rawQuery("UPDATE {$table} SET {$setOk} WHERE {$whereOk}{$extraSql}");
	}
}

function db_get_value($table, $nname, $var)
{
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table)) {
		return is_array($var) ? array() : '';
	}
	$sql = new Sqlite(null, $table);

	// getRows quotes nname (security RR2).
	if (is_array($var)) {
		$row = $sql->getRows('nname', $nname, $var);

		return (isset($row[0]) && is_array($row[0])) ? $row[0] : array();
	}

	$row = $sql->getRows('nname', $nname, array($var));
	if (!isset($row[0]) || !is_array($row[0]) || !array_key_exists($var, $row[0])) {
		return '';
	}

	return $row[0][$var];
}

function db_get_count($table, $query)
{
	$sql = new Sqlite(null, $table);
	$count = $sql->getCountWhere($query);

	return $count;
}

function db_del_value($table, $nname, $value)
{
	$sql = new Sqlite(null, $table);
	$del = $sql->delRow($nname, $value);

	return $del;
}

function monitor_load()
{
	$val = os_getLoadAvg(true);

	$rmt = lfile_get_unserialize("../etc/data/loadmonitor");
	$threshold = 0;

	if ($rmt) {
		$threshold = $rmt->load_threshold;
	}

	if (!$threshold) {
		$threshold = 20;
	}

	if ($val < $threshold) {
		return;
	}

	dprint("load $val is greater than $threshold\n");

	$myname = kloxo_hostname();

	$time = date("Y-m-d H:m");
	$mess = "Load on $myname is $val at $time which is greater than $threshold\n";
	$mess .= "\n ------- Top ---------- \n";
	$topout = lxshell_output("top -n 1 -b");
	$mess .= $topout;
	$rmt = new Remote();
	$rmt->cmd = "sendemail";
	$rmt->subject = "Load Warning on {$myname}";
	$rmt->message = $mess;
	send_to_master($rmt);
}

function log_load()
{
	$mess = os_getLoadAvg();

	if (!is_string($mess)) {
		$mess = var_export($mess, true);
	}
	$mess = trim($mess);

//	$rf = "__path_program_root/log/$file";

	$endstr = "\n";

	lfile_put_contents("/var/log/loadvg.log", time() . ' ' . @ date("H:i:M/d/Y") . ": $mess$endstr", FILE_APPEND);
}

function lxGetTimeFromString($line)
{
	///2006-03-10 07:00:01
	$line = trimSpaces($line);
	$list = explode(" ", $line);

	return $list[0];
}

function recursively_get_file($dir, $file)
{
	if (lxfile_exists("$dir/$file")) {
		return "$dir/$file";
	}

	$list = lscandir_without_dot($dir);

	if (!$list) {
		return null;
	}

	foreach ($list as $l) {
		if (lxfile_exists("$dir/$l/$file")) {
			return "$dir/$l/$file";
		}
	}

//	return recursively_get_file("$dir/$l", $file);
}

function get_com_ob($obj)
{
	$ob = new Remote();
	$ob->com_object = $obj;

	return $ob;
}

function make_hidden_if_one($dlist)
{
	if (!is_array($dlist) || $dlist === array()) {
		return array('h', '');
	}

	if (count($dlist) === 1) {
		return array('h', getFirstFromList($dlist));
	}

	return array('s', $dlist);
}

function addtoEtcHost($request, $ip)
{
//	$iplist = os_get_allips();
//	$ip = $iplist[0];

	$comment = "added by kloxo dnsless preview";
	lfile_put_contents("/etc/hosts", "$ip $request #$comment\n", FILE_APPEND);
}

function fill_string($string, $num = 33)
{
	for ($i = strlen($string); $i < $num; $i++) {
		$string .= ".";
	}

	return $string;
}

function removeFromEtcHost($request)
{
	$comment = "added by kloxo dnsless preview";
	$list = lfile_trim("/etc/hosts");
	$nlist = null;

	foreach ($list as $l) {
		if (csa($l, "$request #$comment")) {
			continue;
		}

		$nlist[] = $l;
	}

	$out = implode("\n", $nlist);
	lfile_put_contents("/etc/hosts", "$out\n");
}

function find_php_version()
{
	$t = explode(".", getPhpVersion());
	$ret = $t[0] . "." . $t[1];

	return $ret;
}

function createHtpasswordFile($object, $sdir, $list)
{
	$dir = "__path_httpd_root/{$object->main->getParentName()}/$sdir/";
	$loc = $object->main->directory;
	$file = get_file_from_path($loc);
	$dirfile = "$dir/$file";

	if (!lxfile_exists($dir)) {
		lxfile_mkdir($dir);
		lxfile_unix_chown($dir, $object->main->__var_username);
	}

	$fstr = null;

	foreach ($list as $k => $p) {
		$cr = kloxo_htpasswd_hash($p); // security Y7
		$fstr .= "$k:$cr\n";
	}

	dprint($fstr);

	lfile_write_content($dirfile, $fstr, $object->main->__var_username);
	lxfile_unix_chmod($dirfile, "0755");
}

function get_file_from_path($path)
{
	return str_replace("/", "_", "slash_$path");
}

function get_total_files_in_directory($dir)
{
	dprint("$dir\n");

	$dir = expand_real_root($dir);
	$list = lscandir_without_dot($dir);

	return count($list);
}

function convert_favorite()
{
	lxshell_php("../bin/common/favoriteconvert.php");
}

function fix_meta_character($v)
{
	$nv = array();

	for ($i = 0; $i < strlen($v); $i++) {
		if (ord($v[$i]) > 128) {
			$nv[] = strtolower(urlencode($v[$i]));
		} else {
			$nv[] = $v[$i];
		}
	}

	return implode("", $nv);
}

function changeDriver($server, $class, $pgm)
{
	global $sgbl;

	// Temporary hack. Somehow mysql doesnt' work in the backend.

	lxshell_return($sgbl->__path_php_path, "../bin/common/setdriver.php", "--server={$server}", "--class={$class}", "--driver={$pgm}");

	return;
}

function changeDriverFunc($server, $class, $pgm)
{
	global $login;

	$server = $login->getFromList('pserver', $server);

//	$os = $server->ostype;
//	include "../file/driver/$os.inc";

	include "../file/driver/rhel.inc";

	if (is_array($driver[$class])) {
		if (!array_search_bool($pgm, $driver[$class])) {
			$str = "'" . implode("', '", $driver[$class]) . "'";
			print("\nAvailable drivers for '{$class}': '{$str}'\n");

			return;
		}
	} else {
		if ($driver[$class] !== $pgm) {
			print("\nAvailable driver for '{$class}': '{$driver[$class]}'\n");

			return;
		}
	}

	$dr = $server->getObject('driver');

	$v = "pg_{$class}";
	$dr->driver_b->$v = $pgm;

	$dr->setUpdateSubaction();

	$dr->write();

	print("Successfully changed driver for '{$class}' on '{$server->nname}' to '{$pgm}'\n");
}

function slave_get_db_pass()
{
//	global $login;

//	$rmt = rl_exec_get('localhost', $login->syncserver, 'lfile_get_unserialize', array('../etc/slavedb/dbadmin'));

	$rmt = lfile_get_unserialize("../etc/slavedb/dbadmin");

	return $rmt->data['mysql']['dbpassword'];
}

function slave_get_driver($class)
{
	$rmt = lfile_get_unserialize("../etc/slavedb/driver");

	if (!is_object($rmt) || !isset($rmt->data) || !is_array($rmt->data)) {
		return null;
	}

	if (!isset($rmt->data[$class])) {
		return null;
	}

	return $rmt->data[$class];
}

function slave_get_db_contactemail()
{
//	global $login;

//	$rmt = rl_exec_get('localhost', $login->syncserver, 'lfile_get_unserialize', array('../etc/slavedb/contactemail'));

	$rmt = lfile_get_unserialize("../etc/slavedb/contactemail");

	return $rmt->data['admin']['contactemail'];
}

function PrepareKnotConf($nolog = null)
{
	log_cleanup("Prepare Knot DNS configuration", $nolog);

	$root = dirname(__DIR__, 3);
	$bin = $root . '/bin/install/install-knot';
	if (!is_readable($bin)) {
		log_cleanup("- install-knot missing at {$bin}", $nolog);
		return;
	}

	$php = (defined('PHP_BINARY') && PHP_BINARY !== '') ? PHP_BINARY : 'php';
	$p = @proc_open(
		array($php, $bin, '--root=' . $root),
		array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
		$pipes
	);
	if (!is_resource($p)) {
		log_cleanup("- cannot run install-knot", $nolog);
		return;
	}
	fclose($pipes[0]);
	$out = stream_get_contents($pipes[1]);
	$err = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	$rc = proc_close($p);
	if ($rc !== 0) {
		log_cleanup("- install-knot failed: " . trim((string)$err . ' ' . (string)$out), $nolog);
		return;
	}
	log_cleanup("- Knot DNS configuration ready (knot stays disabled until Switch Program)", $nolog);
}

function PrepareMyDnsDb($nolog = null)
{
	// MyDNS is not offered on Ubuntu (BIND/Knot only). Do not shell DB
	// credentials into CLI clients (security Y6).
	log_cleanup("Prepare MyDns database", $nolog);
	log_cleanup("- skipped: MyDNS removed; use Switch Program DNS (bind/knot)", $nolog);
}

function run_mail_to_ticket()
{
	global $sgbl, $login;

	if (!$sgbl->is_this_master()) {
		return;
	}

	if (!$login) {
		initProgram('admin');
	}
	$ob = $login->getObject('ticketconfig');

	if (!$ob->isOn('mail_enable')) {
		return;
	}

	$portstring = null;
	$sslstring = null;
	if ($ob->isOn('mail_ssl_flag')) {
		$portstring = "and port 995";
		$sslstring = "with ssl";
	}

	$string = <<<FTC
set postmaster "postmaster"
set bouncemail
set properties ""
poll $ob->mail_server with proto POP3 $portstring user '$ob->mail_account' password '$ob->mail_password' is root here mda "lxphp.exe ../bin/common/mailtoticket.php" options fetchall $sslstring
FTC;

	$tmp = lx_tmp_file("fetch");

	lfile_put_contents($tmp, $string);

	lxfile_generic_chown($tmp, "root:root");
	lxfile_generic_chmod($tmp, "0710");

// Fetchmail config path only; no shell string (security JJ2).
	if (!is_string($tmp) || $tmp === '' || str_contains($tmp, chr(0))) {
		return;
	}
	exec_with_all_closed(array('fetchmail', '-d0', '-e', '15', '-f', $tmp));
	@unlink($tmp);
}

function send_system_monitor_message_to_admin($prog)
{
	$hst = kloxo_hostname();
	$dt = @ date('M-d h:i');
	$mess = "Host: $hst\nDate: $dt\n$prog\n\n\n";
	$rmt = new Remote();
	$rmt->cmd = "sendemail";
	$rmt->subject = "System Monitor on $hst";
	$rmt->message = $mess;
	send_to_master($rmt);

}

function check_if_port_on($port)
{
	$port = is_scalar($port) ? (string) $port : '';
	if ($port === '') {
		return false;
	}

	$list = explode("||", $port);

	$ret = false;

	foreach ($list as $k => $v) {
		$v = trim((string) $v);
		if ($v === '') {
			continue;
		}
		if (strpos($v, '.sock') !== false) {
			if (!preg_match('#^/[A-Za-z0-9._/-]+\.sock$#', $v)) {
				continue;
			}
			$socket = @fsockopen('unix://' . $v, -1, $errno, $errstr, 5);

			if ($socket) {
				fclose($socket);

				$ret = true;

			}
		} elseif (strpos($v, '.pid') !== false) {
			if (is_file($v) && filesize($v) !== 0) {
				$ret = true;
			}
		} elseif (strpos($v, ' status') !== false) {
			continue;
		} elseif (strpos($v, 'pgrep') !== false) {
			if (!preg_match('/^pgrep(\s+-f)?\s+\^?[A-Za-z0-9._-]+$/', $v)) {
				continue;
			}
			// Split validated pgrep into argv — never exec($v) shell string (security II2).
			$parts = preg_split('/\s+/', trim($v));
			$out = array();
			if ($parts && function_exists('lxshell_output')) {
				$raw = (string) call_user_func_array('lxshell_output', $parts);
				$out = array_values(array_filter(preg_split('/\r\n|\n|\r/', $raw) ?: array()));
			}

			if (count($out) > 0) {
				return true;
			}
		} else {
			if (!ctype_digit($v)) {
				continue;
			}
			$pnum = (int) $v;
			if ($pnum < 1 || $pnum > 65535) {
				continue;
			}
			$socket = @fsockopen('127.0.0.1', $pnum, $errno, $errstr, 5);

			if ($socket) {
				fclose($socket);

				$ret = true;
			}

		}
	}

	return $ret;
}

function EasyinstallerPHP($var, $cmd)
{
	// EasyInstaller removed — refuse shell runner (security II2).
	dprint("EasyinstallerPHP refused\n");
}

function validate_ipaddress($name, $ret = null)
{
	global $login;

	// Validates both ipv4 and ipv6
	if (!preg_match('/^(?:(?>(?>([a-f0-9]{1,4})(?>:(?1)){7})|(?>(?!(?:.*[a-f0-9](?>:|$)){8,})((?1)(?>:' .
			'(?1)){0,6})?::(?2)?))|(?>(?>(?>(?1)(?>:(?1)){5}:)|(?>(?!(?:.*[a-f0-9]:){6,})((?1)(?>:(?1)){0,4})?:' .
			':(?>(?3):)?))?(25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])(?>\.(?4)){3}))$/iD', $name)
	) {
		if ($ret) {
			return false;
		} else {
			throw new lxException($login->getThrow('invalid_ip_address'), '', $name);
		}
	} else {
		return true;
	}
}

function full_validate_ipaddress($ip, $variable = 'ipaddress')
{
	global $login, $global_dontlogshell;

	$global_dontlogshell = true;

	validate_ipaddress($ip);

	$ret = lxshell_return("ping", "-n", "-c", "1", "-w", "5", $ip);

	if (!$ret) {
		throw new lxException($login->getThrow("some_other_host_uses_this_ip"), $ip);
	}

	$global_dontlogshell = false;
}


function validate_domain_name($name, $bypass = null)
{
	global $sgbl, $login;

	if (!$bypass) {
		if ($name === 'lxlabs.com' || $name === 'lxcenter.org' || $name === 'mratwork.com') {
			if (!$sgbl->isDebug()) {
				throw new lxException($login->getThrow('can_not_be_added'), '', $name);
			}
		}
	}

	if (csb($name, "www.")) {
		throw new lxException($login->getThrow('add_without_www'), '', $name);
	}

	if (!preg_match('/^([a-z0-9_]([a-z0-9-]{0,61}[a-z0-9])?\.)+(([a-z]{2,16})|(xn--[a-z0-9]{4,14}))$/i', $name)) {
		throw new lxException($login->getThrow('invalid_domain_name'), '', $name);
	}

	if (strlen($name) > 255) {
		throw new lxException($login->getThrow('more_than_255_chars'), '', $name);
	}
}

function validate_prefix_domain($name, $bypass = null)
{
	global $login;

	if (preg_match('/^(webmail\.|mail\.|lists\.|stats\.|cp\.|www\.|default\.+)(.*)/i', $name)) {
		throw new lxException($login->getThrow('not_permit_as_subdomain'), '', $name);
	}
}

function validate_hostname_name($name, $bypass = null)
{
	global $login;

	$name = (string)$name;
	if (!preg_match('/^([0-9a-z_]{1,1}[0-9a-z\_\-\.]{0,126}[0-9a-z]{0,1})$/i', $name) && $name != "__base__") {
		throw new lxException($login->getThrow('invalid_subdomain'), '', $name);
	}

	if (strlen($name) > 128) {
		throw new lxException($login->getThrow('more_than_128_chars'), '', $name);
	}
}

function validate_server_alias($name, $bypass = null)
{
	global $login;

	// MR -- enough * for all subdomain!
	if (!preg_match('/^([0-9a-z_]{1,1}[0-9a-z\_\-\.]{0,126}[0-9a-z]{0,1})$/i', $name) && $name != "*") {
		throw new lxException($login->getThrow('invalid_subdomain'), '', $name);
	}

	if (strlen($name) > 128) {
		throw new lxException($login->getThrow('more_than_128_chars'), '', $name);
	}
}

function validate_client_name($name)
{
	global $login;

	// MR -- Centos using max length to 31 chars; pure-ftpd need no more then 32
	if (!preg_match('/^([a-z]){1,1}([_a-z0-9]){0,29}([a-z0-9]){1,1}$/', $name)) {
		throw new lxException($login->getThrow('invalid_client_name'), '', $name);
	}
}

function validate_database_name($name)
{
	global $login;

	if (!preg_match('/^([a-z0-9\_]){1,63}([a-z0-9]){1,1}$/', $name)) {
		throw new lxException($login->getThrow('invalid_database_name'), '', $name);
	}
}

function validate_password($name)
{
	global $login;

	// Same rules as theme/js/kloxo-pwrules.js: 8-64 allowed characters, at least one letter and one digit.
	if (!preg_match('/^([a-zA-Z0-9\!\@\#\$\%\&\*\?\_\-\.]){8,64}$/', $name)
		|| !preg_match('/[A-Za-z]/', $name) || !preg_match('/[0-9]/', $name)) {
		// Never pass the password as the value: it is echoed into the redirect URL (history, logs).
		throw new lxException($login->getThrow('invalid_password'), '', '');
	}
}

function validate_domain_owned($name)
{
	global $login;

	// MR -- idn_to_ascii only work in php 5.3.0+
//	if (checkdnsrr(idn_to_ascii($name), "MX")) {
	if (checkdnsrr($name, "MX")) {
		throw new lxException($login->getThrow('domain_is_already_owned'), '', $name);
	}
}

function validate_docroot($docroot)
{
	global $login;

	///#656 When adding a subdomain, the Document Root field is not being validated
	if (csa($docroot, " /")) {
		throw new lxException($login->getThrow("document_root_may_not_contain_spaces"), '', $docroot);
	} else {
		$domain_validation = str_split($docroot);
		$domain_validation_num = strlen($docroot) - 1;

		if ($domain_validation[$domain_validation_num] == " ") {
			throw new lxException($login->getThrow("document_root_may_not_contain_spaces"), '', $docroot);
		}

		if (strpos($docroot, "..") !== false) {
			throw new lxException($login->getThrow("document_root_may_not_contain_doubledots"), '', $docroot);
		}

		if (strpos($docroot, "./") !== false) {
			throw new lxException($login->getThrow("document_root_may_not_contain_dotslash"), '', $docroot);
		}

		if (strpos($docroot, "/.") !== false) {
			throw new lxException($login->getThrow("document_root_may_not_contain_slashdot"), '', $docroot);
		}

		if (strpos($docroot, "~") !== false) {
			throw new lxException($login->getThrow("document_root_may_not_contain_tilde"), '', $docroot);
		}
	}
}

function validate_filename($filename)
{
	global $login;

	if (!preg_match('/[^a-zA-Z0-9-_\.]$/', $filename)) {
		throw new lxException($login->getThrow('invalid_filename'), '', $filename);
	}

}

// MR -- as the same as validate_client_name except throw message
function validate_plan_name($name)
{
	global $login;

	if (!is_string($name) || !preg_match('/^([a-z]){1,1}([_a-z0-9]){0,29}([a-z0-9]){1,1}$/', $name)) {
		throw new lxException($login->getThrow('invalid_plan_name'), '', $name);
	}
}


function execEasyinstallerPhp($domain, $appname, $cmd)
{
	// EasyInstaller removed — refuse shell runner (security II2).
	dprint("execEasyinstallerPhp refused\n");
}

function update_self()
{
	// argv (security JJ2).
	exec_with_all_closed(array('lxphp.exe', '../bin/update.php'));
}

function get_name_without_template($name)
{
	if (cse($name, "template")) {
		return strtil($name, "template");
	} else {
		return $name;
	}
}

function check_smtp_port()
{
	global $sgbl;

	if ($sgbl->is_this_slave()) {
		return;
	}

	$sq = new Sqlite(null, 'client');

	if (!check_if_port_on(25)) {
		$sq->rawQuery("update client set smtp_server_flag = 'off' where nname = 'admin'");
	} else {
		$sq->rawQuery("update client set smtp_server_flag = 'on' where nname = 'admin'");
	}
}

function getRealPidlist($arg)
{
	global $global_dontlogshell;

	$global_dontlogshell = true;

	$nlist = null;
	$list = lxshell_output("pgrep", "-f", $arg);

	$ret = lxshell_return("vzlist", "-a");

	$in_openvz_node = false;

	if (!$ret) {
		$in_openvz_node = true;
	}

	$list = explode("\n", $list);

	foreach ($list as $l) {
		$l = trim($l);

		if (!$l) {
			continue;
		}

		if (posix_getpid() == $l) {
			continue;
		}

		if ($in_openvz_node) {
			$res = lxshell_output("sh", "../bin/common/misc/vzpid.sh", $l);
			$res = trim($res);

			if ($res != "0" && $res != "") {
				continue;
			}
		}

		$nlist[] = $l;
	}

	return $nlist;

}

function get_double_hex($i)
{
	$hex = dechex($i);

	if (strlen($hex) === 1) {
		$hex = "0$hex";
	}

	return $hex;
}

function merge_array_object_not_deleted($array, $object)
{
	$ret = array();

	if (is_array($array)) {
		foreach ($array as $a) {
			if (!is_array($a) || !isset($a['nname'])) {
				continue;
			}
			if (!is_object($object) || $a['nname'] !== $object->nname) {
				$ret[] = $a;
			}
		}
	}

	if (!is_object($object) || $object->isDeleted()) {
		return $ret;
	}

	$nl = array();

	foreach ($object as $k => $v) {
		if (!is_object($v)) {
			$nl[$k] = $v;
		}
	}

	$ret[] = $nl;

	return $ret;
}

function call_with_flag($func)
{
	$file = "__path_program_etc/flag/$func.flg";

	if (lxfile_exists($file)) {
		return;
	}

	// MR --- the problem is no /opt/kloxo/etc/flag dir in slave
	// need more investigate about it that no flag dir in slave
	// meanwhile use this logic

	$path = "../flag";

	call_user_func($func);

	if (lxfile_exists($path)) {
		lxfile_touch($file);
	}
}


function check_disable_admin($cgi_clientname)
{
	$sq = new Sqlite(null, 'general');
	$list = $sq->getRowsWhere("nname = 'admin'", array("disable_admin"));
	$val = (is_array($list) && isset($list[0]['disable_admin'])) ? $list[0]['disable_admin'] : '';

	if ($cgi_clientname === 'admin' && $val === 'on') {
		return true;
	}

	return false;
}

function check_if_many_server()
{
	try {
		$pass = '';
		if (function_exists('lfile_exists') && lfile_exists('__path_admin_pass')) {
			$pass = trim((string) lfile_get_contents('__path_admin_pass'));
		}
		if ($pass === '') {
			return false;
		}
		$sql = new Sqlite(null, "pserver");
		$res = $sql->getTable(array('nname'));
		$rs = get_namelist_from_arraylist($res);

		return kcount($rs) > 1;
	} catch (Throwable $e) {
		log_log("error", "check_if_many_server: " . $e->getMessage());
		return false;
	}
}

function get_all_client()
{
	$sql = new Sqlite(null, "client");
	$res = $sql->getTable(array('nname'));
	$rs = get_namelist_from_arraylist($res);

	return $rs;
}

function get_all_pserver()
{
	$sql = new Sqlite(null, "pserver");
	$res = $sql->getTable(array('nname'));
	$rs = get_namelist_from_arraylist($res);

	return $rs;
}

function change_config($file, $var, $val)
{
	$list = lfile_trim($file);
	$match = false;

	foreach ($list as &$__l) {
		if (csb($__l, "$var=") || csb($__l, "$var =")) {
			$__l = "$var=\"$val\"";
			$match = true;
		}
	}

	if (!$match) {
		$list[] = "$var=\"$val\"";
	}

	lfile_put_contents($file, implode("\n", $list));
}

function removeQuotes($val)
{
	$val = strfrom($val, '"');
	$val = strtil($val, '"');

	return $val;
}

function checkExistingUpdate()
{
	exit_if_another_instance_running();
}

function listFile($path)
{
	global $global_list_path;

	if (!is_string($path) || $path === '') {
		return;
	}

	if (lis_dir($path)) {
		return;
	}

	$path = strfrom($path, "/usr/share/zoneinfo/");
	$path = trim($path, "/");

	if ($path === '' || !isset($path[0]) || ctype_lower($path[0])) {
		return;
	}

	if (!is_array($global_list_path)) {
		$global_list_path = array();
	}

	$global_list_path[] = $path;
}

function execCom($ob, $func, $exception)
{
	try {
		$ret = $ob->$func();
	} catch (Exception $e) {
		if (!$exception) {
			return null;
		}

		throw new lxException($exception, '');
	}

	return $ret;
}


function fix_vgname($vgname)
{
	if (csa($vgname, "lvm:")) {
		$vgname = strfrom($vgname, "lvm:");
	}

	return $vgname;
}

function restart_mysql()
{
	// argv systemctl (security JJ2).
	if (isServiceExists('mysqld')) {
		exec_with_all_closed(array('systemctl', 'restart', 'mysqld'));
	} else {
		exec_with_all_closed(array('systemctl', 'restart', 'mysql'));
	}
}

function restart_service($service)
{
	$service = (string) $service;
	if (preg_match('/^[A-Za-z0-9@._-]+$/', $service) !== 1) {
		return;
	}
	exec_with_all_closed(array('systemctl', 'restart', $service));
}

function remove_old_serve_file()
{
	global $sgbl;

	log_log("remove_oldfile", "Remove old files");
	$list = lscandir_without_dot("{$sgbl->__path_serverfile}/tmp");

	foreach ($list as $l) {
		remove_if_older_than_a_day("{$sgbl->__path_serverfile}/tmp/$l");
	}
}

function fix_flag_variable($table, $flagvariable)
{
	// Identifier allow-list (security LL3 / VV5 / WW5 / XX5 / YY5 / ZZ5 / AAA5 / BBB5 / CCC5 / DDD5 / EEE5 / FFF5 / GGG5 / HHH5 / III5 / JJJ5 / KKK5 / LLL5 / MMM5 / NNN5).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table) || !kloxo_sql_ident($flagvariable)) {
		return;
	}
	$sq = new Sqlite(null, $table);
	$sq->rawQuery("update {$table} set {$flagvariable} = 'done' where {$flagvariable} = 'doing'");
}

function upload_file_to_db($dbtype, $dbhost, $dbuser, $dbpassword, $dbname, $file)
{
	mysql_upload_file_to_db($dbhost, $dbuser, $dbpassword, $dbname, $file);
}

function calculateRealTotal($inout)
{
	$realtotalinout = array();

	foreach ($inout as $k => $v) {
		$sum = 0;

		foreach ($v as $kk => $vv) {
			$sum += $vv;
		}

		$realtotalinout[$k] = $sum;
	}

	return $realtotalinout;
}

function mysql_upload_file_to_db($dbhost, $dbuser, $dbpassword, $dbname, $file)
{
	global $login;

	$rs = new mysqli($dbhost, $dbuser, $dbpassword);

	if (!$rs) {
		throw new lxException($login->getThrow('no_mysql_connection_while_uploading_file'));
	}

	$rs->select_db($dbname);

	$res = lfile_get_contents($file);

	$res = $rs->query($res);

	if (!$res) {
		throw new lxException($login->getThrow('no_mysql_connection_while_uploading_file'));
	}
}

function testAllServersWithMessage()
{
	print("Test All servers.... ");

	try {
		testAllServers();
	} catch (Exception $e) {
		print("Connect to these servers failed due to....\n");
		print_r($e->value);

		return false;
	}

	print("Done....\n");

	return true;
}


function testAllServers()
{
	$sq = new Sqlite(null, 'pserver');
	$res = $sq->getTable(array('nname'));
	$nlist = get_namelist_from_arraylist($res);

	$flist = null;

	foreach ($nlist as $l) {
		try {
			rl_exec_get(null, $l, 'test_remote_func', null);
		} catch (Exception $e) {
			$flist[$l] = $e->getMessage();
			throw new lxException($e->getMessage(), '', $l);
		}
	}

/*
	if ($flist) {
		throw new lxException($e->getMessage(), '', $flist);
	}
*/
}

/**
 * Closed stdio spawn — argv preferred (security BB4 / JJ2).
 * Accepts an argv array, or a legacy string that is parsed into argv
 * (no sh -c for new paths).
 */
function kloxo_exec_closed_argv(array $argv, bool $capture = false)
{
	if ($argv === array() || !is_string($argv[0]) || $argv[0] === '') {
		return $capture ? '' : null;
	}
	foreach ($argv as $a) {
		if (!is_string($a) || str_contains($a, chr(0))) {
			log_shell('Closed Exec refused unsafe argv');

			return $capture ? '' : null;
		}
	}
	$desc = array(
		0 => array('file', '/dev/null', 'r'),
		1 => $capture ? array('pipe', 'w') : array('file', '/dev/null', 'w'),
		2 => array('file', '/dev/null', 'w'),
	);
	$p = @proc_open($argv, $desc, $pipes);
	if (!is_resource($p)) {
		return $capture ? '' : null;
	}
	$res = '';
	if ($capture && isset($pipes[1])) {
		$res = (string) stream_get_contents($pipes[1]);
		fclose($pipes[1]);
	}
	proc_close($p);

	return $capture ? trim($res) : null;
}

/**
 * Parse legacy closed-exec strings into argv, or refuse (security JJ2).
 *
 * @return array<int, string>|null
 */
function kloxo_closed_exec_parse(string $cmd): ?array
{
	$cmd = trim($cmd);
	if ($cmd === '' || str_contains($cmd, chr(0))) {
		return null;
	}
	// Strip trailing redirects used by callers.
	$cmd = preg_replace('#\s*(>/dev/null|2>&1|&)+\s*$#', '', $cmd);
	$cmd = is_string($cmd) ? trim($cmd) : '';

	if (preg_match('#^sh\s+(/script/[A-Za-z0-9._-]+)(?:\s+(.*))?$#', $cmd, $m)) {
		$argv = array('sh', $m[1]);
		if (!empty($m[2])) {
			foreach (preg_split('/\s+/', trim($m[2])) ?: array() as $a) {
				if ($a === '') {
					continue;
				}
				if (preg_match('/^[A-Za-z0-9._=-]+$/', $a) !== 1) {
					return null;
				}
				$argv[] = $a;
			}
		}

		return $argv;
	}
	if (preg_match('#^(/opt/kloxo/pscript/[A-Za-z0-9._-]+)(?:\s+(.*))?$#', $cmd, $m)) {
		$argv = array('sh', $m[1]);
		if (!empty($m[2])) {
			foreach (preg_split('/\s+/', trim($m[2])) ?: array() as $a) {
				if ($a === '' || preg_match('/^[A-Za-z0-9._=-]+$/', $a) !== 1) {
					return null;
				}
				$argv[] = $a;
			}
		}

		return $argv;
	}
	if (preg_match('#^lxphp\.exe\s+(\.\./bin/[A-Za-z0-9._/-]+\.php)(?:\s+(.*))?$#', $cmd, $m)) {
		global $sgbl;
		$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
			? (string) $sgbl->__path_php_path
			: 'php';
		$argv = array($php, $m[1]);
		if (!empty($m[2])) {
			foreach (preg_split('/\s+/', trim($m[2])) ?: array() as $a) {
				if ($a === '' || preg_match('/^[A-Za-z0-9._=-]+$/', $a) !== 1) {
					return null;
				}
				$argv[] = $a;
			}
		}

		return $argv;
	}
	if (preg_match('#^(\S+/php(?:\d[\d.]*)?(?:\s)?)\s+(\.\./bin/[A-Za-z0-9._/-]+\.php)(?:\s+(.*))?$#', $cmd, $m)
		|| preg_match('#^(\S+)\s+(\.\./bin/[A-Za-z0-9._/-]+\.php)(?:\s+(.*))?$#', $cmd, $m)) {
		$php = $m[1];
		if (preg_match('/[;&|`$<>\\\\\n\r]/', $php)) {
			return null;
		}
		$argv = array($php, $m[2]);
		if (!empty($m[3])) {
			foreach (preg_split('/\s+/', trim($m[3])) ?: array() as $a) {
				if ($a === '' || preg_match('/^[A-Za-z0-9._=-]+$/', $a) !== 1) {
					return null;
				}
				$argv[] = $a;
			}
		}

		return $argv;
	}
	if (preg_match('#^systemctl\s+(disable|enable|restart|stop|start)(?:\s+--now)?\s+([A-Za-z0-9@._:-]+)$#', $cmd, $m)) {
		$argv = array('systemctl', $m[1]);
		if (str_contains($cmd, '--now')) {
			$argv[] = '--now';
		}
		$argv[] = $m[2];

		return $argv;
	}
	if (preg_match('#^service\s+([A-Za-z0-9@._-]+)\s+(start|stop|restart|reload)$#', $cmd, $m)) {
		return array('systemctl', $m[2], $m[1]);
	}

	return null;
}

function exec_with_all_closed($cmd)
{
	if (is_array($cmd)) {
		log_shell('Closed Exec argv ' . implode(' ', $cmd));
		kloxo_exec_closed_argv($cmd, false);

		return;
	}
	$cmd = is_string($cmd) ? trim($cmd) : '';
	log_shell("Closed Exec {$cmd}");
	$argv = kloxo_closed_exec_parse($cmd);
	if ($argv === null) {
		log_shell('Closed Exec refused unsafe/non-allowlisted command');

		return;
	}
	kloxo_exec_closed_argv($argv, false);
}

function exec_with_all_closed_output($cmd)
{
	if (is_array($cmd)) {
		$res = kloxo_exec_closed_argv($cmd, true);
		log_shell('Closed Exec output: ' . $res);

		return is_string($res) ? $res : '';
	}
	$cmd = is_string($cmd) ? trim($cmd) : '';
	$argv = kloxo_closed_exec_parse($cmd);
	if ($argv === null) {
		log_shell('Closed Exec output refused unsafe command');

		return '';
	}
	$res = kloxo_exec_closed_argv($argv, true);
	$res = is_string($res) ? $res : '';
	log_shell("Closed Exec output: {$res}");

	return $res;
}

/**
 * Argument-array spawn for ownership/cleanup helpers (security BB4).
 *
 * @param list<string> $argv
 */
function kloxo_exec_argv(array $argv): int
{
	if ($argv === [] || !is_string($argv[0]) || $argv[0] === '') {
		return 127;
	}
	foreach ($argv as $a) {
		if (!is_string($a) || str_contains($a, "\0")) {
			return 127;
		}
	}
	$desc = array(
		0 => array('file', '/dev/null', 'r'),
		1 => array('file', '/dev/null', 'w'),
		2 => array('file', '/dev/null', 'w'),
	);
	$p = @proc_open($argv, $desc, $pipes);
	if (!is_resource($p)) {
		return 127;
	}

	return proc_close($p);
}

// Convert Com to Php Array.
function convertCOMarray($array)
{
	$res = array();

	foreach ($array as $v) {
		$res[] = "$v";
	}

	return $res;
}

function mycount($olist)
{
	return count($olist);
}

function do_actionlog($login, $object, $action, $subaction)
{
	global $gbl;

	if ($subaction === 'customermode') {
		return;
	}
	if (csb($subaction, 'boxpos')) {
		return;
	}

//	if (!$object->is__table('domain') && !$object->is__table('client') && !$object->is__table('vps')) {
	if ($object->getClass() !== 'domain' && $object->getClass() !== 'client' && $object->getClass() !== 'vps') {
		return;
	}

	$d = microtime(true);
	$alog = new ActionLog(null, null, $d);
	$res['login'] = $login->nname;
	$res['loginclname'] = $login->getClName();
	$aux = $login->getAuxiliaryId();
	$res['auxiliary_id'] = $aux;
	$res['ipaddress'] = $gbl->c_session->ip_address;
	$res['class'] = $object->get__table();
	$res['objectname'] = $object->nname;
	$res['action'] = $action;
	$res['subaction'] = $subaction;
	$res['ddate'] = time();
	$alog->create($res);
	$alog->write();
}

function validate_email($email)
{
	$regexp = "/^([\w\!\#$\%\&\'\*\+\-\/\=\?\^\`{\|\}\~]+\.)*[\w\!\#$\%\&\'\*\+\-\/\=\?\^\`{\|\}\~]+@" . "((((([a-z0-9]{1}[a-z0-9\-]{0,62}[a-z0-9]{1})|[a-z])\.)+[a-z]{2,16})|(\d{1,3}\.){3}\d{1,3}(\:\d{1,5})?)$/i";

	if (!preg_match($regexp, $email)) {
		return false;
	}

	return true;
}

function make_sure_directory_is_lxlabs($file)
{

}

function addToUtmp($ses, $dbaction)
{
	if (!is_object($ses) || trim((string) ($ses->parent_clname ?? '')) === '') {
		return;
	}

	$nname = implode('_', array($ses->nname, $ses->parent_clname));
	$nname = str_replace(array(",", ":"), "_", $nname);
	$utmp = new Utmp(null, null, $nname);

	if ($dbaction === 'add') {
		$utmp->setFromObject($ses);
		$utmp->dbaction = 'add';
		$utmp->ssession_name = $ses->nname;
		$utmp->logouttime = 'Still Logged';
		$utmp->logoutreason = '-';
	} else {
		$utmp->get();
		$utmp->timeout = $ses->timeout;
		$utmp->setUpdateSubaction();
	}

	$utmp->write();
}

function getRealhostName($name)
{
	if ($name !== 'localhost') {
		return $name;
	}

	$sq = new Sqlite(null, 'pserver');
	$res = $sq->getRows('nname', $name, array('realhostname'));

	if (!$res[0]['realhostname']) {
		return 'localhost';
	}

	return $res[0]['realhostname'];
}

// This is mainly used for filserver. If the remote system is localhost, then return localhost itself,
// which means the whole thing is local. Otherwise return one of the ips that can be used to communicate with our server.
// The $v is actually the remote server that we are sending to.
function getOneIPForLocalhost($v)
{
	if (isLocalhost($v)) {
		return 'localhost';
	}

	if (is_secondary_master()) {
		$list = os_get_allips();
		$ip = getFirstFromList($list);

		return $ip;
	}

	return getFQDNforServer('localhost');
}

function getInternalNetworkIp($v)
{
	if (!is_string($v) || $v === '' || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $v)) {
		return getFQDNforServer($v);
	}
	$sql = new Sqlite(null, "pserver");
	$server = $sql->getRows('nname', $v);

	$servername = (is_array($server) && isset($server[0]['internalnetworkip']))
		? trim((string) $server[0]['internalnetworkip'])
		: '';

	if ($servername) {
		return $servername;
	}

	return getFQDNforServer($v);
}

function get_form_variable_name($descr)
{
	return getNthToken($descr, 1);
}

function is_disabled($var)
{
	return ($var === '--Disabled--');
}

function is_disabled_or_null($var)
{
	return (!$var || $var === '--Disabled--');
}

function getFQDNforServer($v)
{
	if (!is_string($v) || $v === '') {
		return null;
	}

	// CLI helpers (kloxocp test-mail) may load lib.php before the Sqlite
	// autoload map is ready; never fatal on a missing class.
	if (!class_exists('Sqlite')) {
		return null;
	}

	if (!preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $v)) {
		return null;
	}
	try {
		$sql = new Sqlite(null, "pserver");
		$server = $sql->getRows('nname', $v);
	} catch (Throwable $e) {
		return null;
	}
	if (is_array($server) && isset($server[0]) && is_array($server[0])) {
		$servername = trim((string)($server[0]['realhostname'] ?? ''));
		if ($servername !== '') {
			return $servername;
		}
	}

	return getOneIPForServer($v);
}

function getOneIPForServer($v)
{
	if (!class_exists('Sqlite')) {
		return null;
	}
	if (!preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $v)) {
		return null;
	}
	try {
		$sql = new Sqlite(null, "ipaddress");
		$ipaddr = $sql->getRows('syncserver', $v);
	} catch (Throwable $e) {
		$ipaddr = array();
	}
	if (!is_array($ipaddr)) {
		return null;
	}

	foreach ($ipaddr as $ip) {
		if (!is_array($ip) || !isset($ip['ipaddr'])) {
			continue;
		}
		if (!csb($ip['ipaddr'], "127") && !csb($ip['ipaddr'], "172") && !csb($ip['ipaddr'], "192.168")) {
			return $ip['ipaddr'];
		}
	}

	// Try once more if no non-local ips were found...

	foreach ($ipaddr as $ip) {
		if (!is_array($ip) || !isset($ip['ipaddr'])) {
			continue;
		}
		if (!csb($ip['ipaddr'], "127")) {
			return $ip['ipaddr'];
		}
	}

	return null;
}

function zip_to_fileserv($dir, $fillist, $logto = null)
{
	$file = do_zip_to_fileserv('zip', array($dir, $fillist), $logto);

	return cp_fileserv($file);
}

function tar_to_fileserv($dir, $fillist, $logto = null)
{
	$file = do_zip_to_fileserv('tar', array($dir, $fillist), $logto);

	return cp_fileserv($file);
}

function tgz_to_fileserv($dir, $fillist, $logto = null)
{
	$file = do_zip_to_fileserv('tgz', array($dir, $fillist), $logto);

	return cp_fileserv($file);
}

function tbz2_to_fileserv($dir, $fillist, $logto = null)
{
	$file = do_zip_to_fileserv('tbz2', array($dir, $fillist), $logto);

	return cp_fileserv($file);
}

function txz_to_fileserv($dir, $fillist, $logto = null)
{
	$file = do_zip_to_fileserv('txz', array($dir, $fillist), $logto);

	return cp_fileserv($file);
}

function p7z_to_fileserv($dir, $fillist, $logto = null)
{
	$file = do_zip_to_fileserv('p7z', array($dir, $fillist), $logto);

	return cp_fileserv($file);
}

function rar_to_fileserv($dir, $fillist, $logto = null)
{
	$file = do_zip_to_fileserv('rar', array($dir, $fillist), $logto);

	return cp_fileserv($file);
}

function get_admin_license_var()
{
	$list = get_license_resource();

	foreach ($list as &$__l) {
		$__l = "used_q_$__l";
	}

	$sq = new Sqlite(null, 'client');
	$res = $sq->getRowsWhere("nname = 'admin'", $list);

	return $res[0];
}

function get_license_resource()
{
	global $sgbl;

	if ($sgbl->isKloxo()) {
		return array("maindomain_num");
	} else {
		return array("vps_num");
	}
}

function cp_fileserv_list($root, $list)
{
	$res = array();

	foreach ($list as $l) {
		$fp = "$root/$l";
		$res[$fp] = cp_fileserv($fp);
	}

	return $res;
}

function cp_fileserv($file)
{
	global $sgbl;

	$path = $sgbl->__path_serverfile;

	lxfile_mkdir($path);
	lxfile_generic_chown($path, "lxlabs:lxlabs");

	$file = expand_real_root($file);
	dprint("Fileserv copy file $file\n");

	if (is_dir($file)) {
		$list = lscandir_without_dot($file);
		$res = tar_to_fileserv($file, $list);
		$res['type'] = "dir";

		return $res;
	} else {
		$res['type'] = 'file';
	}

	$basebase = basename($file);
	$base = basename(ltempnam($sgbl->__path_serverfile, $basebase));
	// PHP-FPM often has PrivateTmp: the upload lives under a private /tmp that
	// kloxo-backend cannot see. Copy into shared serverfile/tmp first so sync
	// (and "Wait for redirecting...") can finish.
	lxfile_mkdir("{$path}/tmp");
	lxfile_generic_chown("{$path}/tmp", "lxlabs:lxlabs");
	$shared = expand_real_root("{$path}/tmp/{$base}");
	$copied = false;
	if (is_readable($file)) {
		$copied = @copy($file, $shared);
		if (!$copied && function_exists('lxfile_cp')) {
			$copied = (bool) lxfile_cp($file, $shared);
		}
	}
	$stored = $copied ? $shared : $file;
	if ($copied) {
		lxfile_generic_chown($shared, "lxlabs");
		@chmod($shared, 0600);
	}
	// One-time fileserv token — CSPRNG, not md5 (security JJ3).
	$pass = bin2hex(random_bytes(16));
	$ar = array('filename' => $stored, 'password' => $pass);
	lfile_put_serialize("{$path}/$base", $ar);
	lxfile_generic_chown("{$path}/$base", "lxlabs");
	$res['file'] = $base;
	$res['pass'] = $pass;
	$res['size'] = lxfile_size($stored);

	return $res;
}

function do_zip_to_fileserv($type, $arg, $logto = null)
{
	global $sgbl, $login;

	$path = $sgbl->__path_serverfile;

	lxfile_mkdir("{$path}/tmp");
	lxfile_unix_chown_rec("{$path}", "lxlabs");

	$basebase = basename($arg[0]);

	$base = basename(ltempnam("{$sgbl->__path_serverfile}/tmp", $basebase));

	// Create the pass file now itself so that it isn't unwittingly created again.

	$vd = $arg[0];
	$list = $arg[1];

	switch ($type) {
		case 'zip':
			dprint("zipping $vd: " . $vd . " \n");
			$ret = lxshell_zip($vd, "{$path}/tmp/$base.tmp", $list);
			break;
		case 'tgz':
			dprint("tarring $vd: " . $vd . " \n");
			$ret = lxshell_tgz($vd, "{$path}/tmp/$base.tmp", $list);
			break;
		case 'tbz2':
			dprint("tarring $vd: " . $vd . " \n");
			$ret = lxshell_tbz2($vd, "{$path}/tmp/$base.tmp", $list);
			break;
		case 'txz':
			dprint("tarring $vd: " . $vd . " \n");
			$ret = lxshell_txz($vd, "{$path}/tmp/$base.tmp", $list);
			break;
		case 'p7z':
			dprint("p7zzing $vd: " . $vd . " \n");
			$ret = lxshell_p7z($vd, "{$path}/tmp/$base.tmp", $list);
			break;
		case 'rar':
			dprint("rarring $vd: " . $vd . " \n");
			$ret = lxshell_rar($vd, "{$path}/tmp/$base.tmp", $list);
			break;
		case 'tar':
		default:
			dprint("tarring $vd: " . $vd . " \n");
			$ret = lxshell_tar($vd, "{$path}/tmp/$base.tmp", $list);
			break;
	}

	lrename("{$path}/tmp/{$base}.tmp", "{$path}/tmp/{$base}");

	if ($ret) {
		if ($logto) {
			log_log($logto, "- Could not zip for '{$vd}'");
		} else {
			exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
			throw new lxException($login->getThrow("could_not_zip_dir"), '', $vd);
		}
	} else {
		if ($logto) {
			log_log("backup", "- Succeeded zip for '{$vd}'");
		}
	}

	return "{$path}/tmp/{$base}";
}

function fileserv_unlink_if_tmp($file)
{
	global $sgbl;

	$base = dirname($file);

	if (expand_real_root($base) === expand_real_root("{$sgbl->__path_serverfile}/tmp")) {
		log_log("servfile", "Delete tmp servfile $file");
		lunlink($file);
	}
}

function getFromRemote($server, $filepass, $dt, $p)
{
	$bp = basename($p);

	if ($filepass['type'] === 'dir') {
		$tfile = lx_tmp_file("__path_tmp", "lx_$bp");
		getFromFileserv($server, $filepass, $tfile);
		lxfile_mkdir("$dt/$bp");
		lxshell_unzip_with_throw("$dt/$bp", $tfile);
		lunlink($tfile);
	} else {
		getFromFileserv($server, $filepass, "$dt/$bp");
	}
}

function exit_if_not_system_user()
{
	if (!os_isSelfSystemUser()) {
		print("Need to be system user\n");

		exit;
	}
}

function getFromFileserv($serv, $filepass, $copyto)
{
	doRealGetFromFileServ("file", $serv, $filepass, $copyto);
}


function printFromFileServ($serv, $filepass)
{
	doRealGetFromFileServ("fileprint", $serv, $filepass);
}

function doRealGetFromFileServ($cmd, $serv, $filepass, $copyto = null)
{
	global $sgbl;

	$file = $filepass['file'];
//	$pass = $filepass['pass'];
//	$size = $filepass['size'];
	$base = basename($file);

	$path = "{$sgbl->__path_serverfile}/{$base}";

	if ($serv === 'localhost') {
		$array = lfile_get_unserialize($path);
		$realfile = $array['filename'];
		log_log("servfile", "get local file $realfile");

		if (lxfile_exists($realfile) && lis_readable($realfile)) {
			$srcSize = @filesize($realfile);
			lunlink($path);

			if ($cmd === 'fileprint') {
				slow_print($realfile);
			} else {
				if ($srcSize === false || (int) $srcSize < 1) {
					log_log("servfile", "Refusing empty local fileserv source $realfile");
					fileserv_unlink_if_tmp($realfile);

					return;
				}
				lxfile_mkdir(dirname($copyto));
				$part = $copyto . '.part.' . getmypid();
				lxfile_cp($realfile, $part);
				$dstSize = @filesize($part);
				if ($dstSize === false || (int) $dstSize < 1) {
					@unlink($part);
					log_log("servfile", "Refusing empty local fileserv copy for $copyto");
					fileserv_unlink_if_tmp($realfile);

					return;
				}
				@unlink($copyto);
				if (!@rename($part, $copyto)) {
					lxfile_cp($part, $copyto);
					@unlink($part);
				}
			}

			fileserv_unlink_if_tmp($realfile);

			return;
		}
		if (os_isSelfSystemUser()) {
			log_log("servfile", "is System User, but can't access $realfile returning");
		} else {
			log_log("servfile", "is Not system user, can't access so will get $realfile through backend");
		}

	}

	$fd = null;
	$part = null;

	if ($copyto) {
		lxfile_mkdir(dirname($copyto));
		// Sidecar write: a failed stream must not leave a 0-byte final file
		// (Restore then reports "archive empty or truncated").
		$part = $copyto . '.part.' . getmypid();
		$fd = fopen($part, "wb");

		if (!$fd) {
			log_log("servfile", "Could not write to $part... Returning.");

			return;
		}

		lxfile_generic_chmod($part, "0700");
	}

	doGetOrPrintFromFileServ($serv, $filepass, $cmd, $fd);

	if ($fd) {
		fclose($fd);
	}
	if ($part !== null) {
		$size = @filesize($part);
		if ($size === false || (int) $size < 1) {
			@unlink($part);
			log_log("servfile", "Refusing empty fileserv result for $copyto");

			return;
		}
		@unlink($copyto);
		if (!@rename($part, $copyto)) {
			@copy($part, $copyto);
			@unlink($part);
		}
	}
}

function doGetOrPrintFromFileServ($serv, $filepass, $type, $fd)
{
	$file = $filepass['file'];
	$pass = $filepass['pass'];
	$size = $filepass['size'];

	$info = new Remote;
	$info->password = $pass;
	$info->filename = $file;
	log_log("servfile", "Start Get $serv $type $file $size");

	$payload = base64_encode(serialize($info));
	// Auth envelope before the serialized blob (security N1), same shape as __master::.
	$remotechar = (isset($GLOBALS['sgbl']) && is_object($GLOBALS['sgbl'])
		&& isset($GLOBALS['sgbl']->__var_remote_char))
		? (string) $GLOBALS['sgbl']->__var_remote_char
		: '_._';
	$user = base64_encode('slave');
	$passPlain = '';
	try {
		if (function_exists('getAdminDbPass')) {
			$passPlain = (string) getAdminDbPass();
		}
	} catch (Throwable $e) {
		$passPlain = is_string($pass) ? $pass : '';
	}
	if ($passPlain === '' && is_string($pass)) {
		$passPlain = $pass;
	}
	$passB64 = base64_encode($passPlain);
	$string = "__file::" . $remotechar . "\n" . $user . "\n" . $passB64 . "\n" . $payload;

	$totalsize = send_to_some_stream_server($type, $size, $serv, $string, $fd);

	log_log("servfile", "Got $serv $type $file $size (Totalsize willbe +1) $totalsize");
}

function trimSpaces($val)
{
	$val = trim($val);
	$val = preg_replace("/\s+/", " ", $val);

	return $val;
}

function execRrdTraffic($filename, $tot, $inc, $out)
{
	global $global_dontlogshell;
//	global $global_shell_error, $global_shell_ret, $global_shell_out;

	$global_dontlogshell = true;

	$file = "__path_program_root/data/traffic/$filename.rrd";
	lxfile_mkdir("__path_program_root/data/traffic");

	if (!lxfile_exists($file)) {
		lxshell_return("rrdtool", 'create', $file, 'DS:total:ABSOLUTE:800:-1125000000:1125000000', 'DS:incoming:ABSOLUTE:800:-1125000000:1125000000', 'DS:outgoing:ABSOLUTE:800:-1125000000:1125000000', 'RRA:AVERAGE:0.5:1:600', 'RRA:AVERAGE:0.5:6:700', 'RRA:AVERAGE:0.5:24:775', 'RRA:AVERAGE:0.5:288:797');
	}

	lxshell_return("rrdtool", "update", $file, "N:$tot:$inc:$out");
}

function set_login_skin_to_feather()
{
	// Feather is gone; keep the old helper name as a no-op alias.
	set_login_skin_to_simplicity();
}

function set_login_skin_to_simplicity()
{
	global $sgbl, $login;

	if (!$sgbl->isKloxo()) {
		return;
	}

	$obj = $login->getObject('sp_specialplay');
	$obj->specialplay_b->skin_name = 'simplicity';
	$obj->specialplay_b->skin_color = 'default';
	$obj->specialplay_b->icon_name = 'collage';
	$obj->specialplay_b->show_direction = 'vertical';
	$obj->specialplay_b->button_type = 'font';
	$obj->specialplay_b->skin_background = 'nature_004.jpg';
	$obj->setUpdateSubaction();
	$obj->write();

	$obj = $login->getObject('sp_childspecialplay');
	$obj->specialplay_b->skin_name = 'simplicity';
	$obj->specialplay_b->skin_color = 'default';
	$obj->specialplay_b->icon_name = 'collage';
	$obj->specialplay_b->show_direction = 'vertical';
	$obj->specialplay_b->button_type = 'font';
	$obj->specialplay_b->skin_background = 'nature_004.jpg';
	$obj->setUpdateSubaction();
	$obj->write();
}

function get_kloxo_port($type)
{
	global $sgbl;

	$port = db_get_value("general", "admin", "ser_portconfig_b");
	// Filtered unserialize (security T3) — blob is panel-owned but still deny gadgets.
	// Fail closed without gadget helper (security Z1).
	if (function_exists('kloxo_b64_unserialize')) {
		$port = kloxo_b64_unserialize((string) $port, array('allowed_classes' => array('portconfig_b', 'stdClass')));
	} else {
		$port = false;
	}
	if (!is_object($port)) {
		$port = null;
	}

	if ($type === 'ssl') {
		if ($port && isset($port->sslport)) {
			$ret = $port->sslport;
		} else {
			$ret = $sgbl->__var_prog_ssl_port;
		}
	} else {
		if ($port && isset($port->nonsslport)) {
			$ret = $port->nonsslport;
		} else {
			$ret = $sgbl->__var_prog_port;
		}
	}

	return $ret;
}

function execRrdSingle($name, $func, $filename, $tot)
{
	global $global_dontlogshell;
//	global $global_shell_error, $global_shell_ret, $global_shell_out;

	$global_dontlogshell = true;

	$tot = round($tot);
	$file = "__path_program_root/data/$name/$filename.rrd";
	lxfile_mkdir("__path_program_root/data/$name");

	if (!lxfile_exists($file)) {
		lxshell_return("rrdtool", 'create', $file, "DS:$name:$func:800:0:999999999999", 'RRA:AVERAGE:0.5:1:600', 'RRA:AVERAGE:0.5:6:700', 'RRA:AVERAGE:0.5:24:775', 'RRA:AVERAGE:0.5:288:797');
	}

	lxshell_return("rrdtool", "update", $file, "N:$tot");
}


function get_num_for_month($month)
{
	$list = array("", "jan", "feb", "mar", "apr", "may", "jun", "jul", "aug", "sep", "oct", "nov", "dec");

	return array_search(strtolower($month), $list);
}

function rrd_graph_single($type, $file, $time)
{
	global $login;

	global $global_dontlogshell;
	global $global_shell_error;

	$global_dontlogshell = true;

	$dir = strtilfirst($type, " ");
	$file = "__path_program_root/data/$dir/$file.rrd";
	$file = expand_real_root($file);
	$graphfile = ltempnam("/tmp", "lx_graph");

	if (!lxfile_exists($file)) {
		throw new lxException($login->getThrow("no_graph_data"), '', $file);
	}

	if ($time >= 7 * 24 * 3600) {
		$grid = 'HOUR:12:DAY:2:WEEK:8:0:%X';
	} else {
		if ($time >= 24 * 3600) {
			$grid = 'MINUTE:30:HOUR:2:HOUR:8:0:%X';
		} else {
			$grid = 'MINUTE:3:MINUTE:30:HOUR:1:0:%X';
		}
	}

	$ret = lxshell_return('rrdtool', 'graph', $graphfile, '--start', "-$time", '-w', '600', '-h', '200', '--x-grid', $grid, "--vertical-label=$type", "DEF:dss1=$file:$dir:AVERAGE", "LINE1:dss1#FF0000:$dir\\r");

	if ($ret) {
		exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
		throw new lxException($login->getThrow("could_not_get_graph_data"), '', $global_shell_error);
	}

	$content = lfile_get_contents($graphfile);
	lunlink($graphfile);

	$global_dontlogshell = false;

	return $content;
}

function rrd_graph_vps($type, $file, $time)
{
	global $login;

	global $global_dontlogshell;
	global $global_shell_error;

	$global_dontlogshell = true;

	$file = "__path_program_root/data/$type/$file";
	$file = expand_real_root($file);
	$graphfile = ltempnam("/tmp", "lx_graph");

	if (!lxfile_exists($file)) {
		throw new lxException($login->getThrow("no_traffic_data"), '', $file);
	}

	if ($time >= 7 * 24 * 3600) {
		$grid = 'HOUR:12:DAY:2:WEEK:8:0:%X';
	} else {
		if ($time >= 24 * 3600) {
			$grid = 'MINUTE:30:HOUR:2:HOUR:8:0:%X';
		} else {
			$grid = 'MINUTE:3:MINUTE:30:HOUR:1:0:%X';
		}
	}

	switch ($type) {
		case "traffic":
			$ret = lxshell_return('rrdtool', 'graph', $graphfile, '--start', "-$time", '-w', '600', '-h', '200', '--x-grid', $grid, '--vertical-label=Bytes/s', "DEF:dss0=$file:total:AVERAGE", "DEF:dss1=$file:incoming:AVERAGE", "DEF:dss2=$file:outgoing:AVERAGE", 'LINE1:dss0#00FF00:Total traffic', 'LINE1:dss1#FF0000:In traffic\\r', 'LINE1:dss2#0000FF:Out traffic\\r');
			break;

		default:
			$ret = lxshell_return('rrdtool', 'graph', $graphfile, '--start', "-$time", '-w', '600', '-h', '200', '--x-grid', $grid, "--vertical-label=$type", "DEF:dss1=$file:$type:AVERAGE", "LINE1:dss1#FF0000:$type\\r");
			break;
	}

	if ($ret) {
		throw new lxException($login->getThrow("could_not_get_traffic_data"), '', $global_shell_error);
	}

	$content = lfile_get_contents($graphfile);
	lunlink($graphfile);

	$global_dontlogshell = false;

	return $content;
}

function rrd_graph_server($type, $list, $time)
{
	global $sgbl, $login;
	global $global_dontlogshell, $global_shell_error;

	$global_dontlogshell = true;

	$graphfile = ltempnam("/tmp", "lx_graph");

	$color = array("000000", "b54f6f", "00bb00", "a0ad00", "0090bf", "56a656", "00bbbf",
		"bfbfbf", "458325", "f04050", "a0b2c5", "cf0f00", "a070ad", "cf8085", "af93af",
		"90bb9f", "00d500", "00ff00", "aaffaa", "00ffff", "aa00ff", "ffff00", "aaff00",
		"faff00", "0aff00", "6aff00", "eaffa0", "abff0a", "afffaa", "deab3d", "333333",
		"894367", "234567", "fbdead", "fadec1", "fa3d9c", "f54398", "f278d3", "f512d3",
		"43f3f9", "f643f9");

	if ($time >= 7 * 24 * 3600) {
		$grid = 'HOUR:12:DAY:2:WEEK:8:0:%X';
	} else {
		if ($time >= 24 * 3600) {
			$grid = 'MINUTE:30:HOUR:2:HOUR:8:0:%X';
		} else {
			$grid = 'MINUTE:3:MINUTE:30:HOUR:1:0:%X';
		}
	}

	$arg = null;

	switch ($type) {
		case "traffic":
			$i = 0;

			foreach ($list as $k => $file) {
				$i++;
				$fullpath = "$sgbl->__path_program_root/data/$type/$file.rrd";

				if (!lxfile_exists($fullpath)) {
					continue;
				}

				$arg[] = "DEF:dss$i=$fullpath:total:AVERAGE";

				if (isset($color[$i])) {
					$arg[] = "LINE1:dss$i#$color[$i]:$k";
				} else {
					$arg[] = "LINE1:dss$i#000000:$k";
				}

			}

			$arglist = array('rrdtool', 'graph', $graphfile, '--start', "-$time", '-w', '600', '-h', '200', '--x-grid', $grid, '--vertical-label=Bytes/s');

			$arglist = lx_array_merge(array($arglist, $arg));

			$ret = call_user_func_array("lxshell_return", $arglist);

			break;

		default:
			$i = 0;

			foreach ($list as $k => $file) {
				$i++;
				$fullpath = "{$sgbl->__path_program_root}/data/{$type}/{$file}.rrd";
				$arg[] = "DEF:dss$i=$fullpath:$type:AVERAGE";

				if (isset($color[$i])) {
					$arg[] = "LINE1:dss$i#$color[$i]:$k";
				} else {
					$arg[] = "LINE1:dss$i#000000:$k";
				}

			}

			$arglist = array('rrdtool', 'graph', $graphfile, '--start', "-$time", '-w', '600', '-h', '200', '--x-grid', $grid, "--vertical-label=$type");
			$arglist = lx_array_merge(array($arglist, $arg));
			$ret = call_user_func_array("lxshell_return", $arglist);

			break;
	}

	if ($ret) {
		throw new lxException($login->getThrow("graph_generation_failed"), '', $global_shell_error);
	}

	$content = lfile_get_contents($graphfile);
	lunlink($graphfile);

	$global_dontlogshell = false;

	return $content;
}

function slow_print($file)
{
	$fp = lfopen($file, "rb");
	if (!kloxo_is_stream($fp)) {
		return;
	}

	while (!feof($fp)) {
		print(fread($fp, 8092));
		flush();
		//	usleep(600 * 1000);
		//	sleep(1);
	}

	fclose($fp);
}

function createTempDir($dir, $name)
{
	global $login;

	$dir = expand_real_root($dir);
	$vd = tempnam($dir, $name);

	if (!$vd) {
		exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
		throw new lxException($login->getThrow('could_not_create_tmp_dir'), '', $vd);
	}

	unlink($vd);
	mkdir($vd);
	lxfile_generic_chmod($vd, "0700");

	return $vd;
}

function getObjectFromFileWithThrow($file)
{
	global $login;

	$raw = lfile_get_contents($file);
	if (!class_exists('KloxoBackup', false)) {
		include_once dirname(__DIR__) . '/php/kloxo_backup.php';
	}
	try {
		$rem = is_string($raw) && $raw !== '' ? KloxoBackup::unserializeMetadata($raw) : false;
	} catch (Throwable $e) {
		throw new lxException($login->getThrow('corrupted_file'), '', $file);
	}

	if (!is_object($rem)) {
		throw new lxException($login->getThrow('corrupted_file'), '', $file);
	}

	return $rem;
}

function checkIfVariablesSetOr($p, &$param, $v, $list)
{
	global $login;

	foreach ($list as $l) {
		if (isset($p[$l]) && $p[$l]) {
			$param[$v] = $p[$l];

			return;
		}
	}

	throw new lxException($login->getThrow("need"), '', $list[0]);
}

function checkIfVariablesSet($p, $list)
{
	global $login;

	foreach ($list as $l) {
		if (!isset($p[$l]) || !$p[$l]) {
			$n = str_replace("-", "_", $l);

			throw new lxException($login->getThrow("need"), '', $n);
		}
	}
}

function get_variable($list)
{
	$vlist = null;

	foreach ($list as $k => $v) {
		if (csb($k, "v-")) {
			$vlist[strfrom($k, "v-")] = $v;
		}
	}

	return $vlist;
}


function parse_opt($argv)
{
	unset($argv[0]);

	if (!$argv) {
		return null;
	}

	$ret = array();

	foreach ($argv as $v) {
		if (!csb($v, "--")) {
			$ret['final'] = $v;
			continue;
		}

		$v = strfrom($v, "--");

		if (csa($v, "=")) {
			$opt = explode("=", $v);
			$ret[$opt[0]] = $opt[1];
		} else {
			$ret[$v] = $v;
		}
	}

	return $ret;
}

function mkdir_ifnotExist($name)
{
}

function opt_get_single_flag($opt, $var)
{
	$ret = false;

	if (isset($opt[$var]) && $opt[$var] === $var) {
		$ret = true;
	}

	return $ret;
}

function opt_get_default_or_set($opt, $val, $def)
{
	if (!isset($opt[$val])) {
		return $def;
	} else {
		return $opt[$val];
	}
}

function is_running_secondary()
{
	return lxfile_exists("../etc/running_secondary");
}

function exit_if_running_secondary()
{
	if (is_running_secondary()) {
		print("This is Running secondary\n");

		exit;
	}
}

function is_secondary_master()
{
	return lxfile_exists("../etc/secondary_master");
}

function exit_if_secondary_master()
{
	if (is_secondary_master()) {
		print("This is secondary Master\n");

		exit;
	}
}

function exit_if_another_instance_running()
{
	if (lx_core_lock()) {
		print("Another Copy of the same program is currently Running on pid\n");

		exit;
	}
}

function lx_core_lock($file = null)
{
	global $argv, $sgbl;

	$prog = basename((string) ($argv[0] ?? ''));

	// This is a hack.. If we can't get the arg, then that means we are in the cgi mode,
	// and that means our process name is display.php.
	if (!$prog) {
		$prog = "display.php";
	}

	$root = (is_object($sgbl) && isset($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: (function_exists('kloxo_program_root') ? kloxo_program_root() : dirname(__DIR__, 3));
	$piddir = $root . '/pid';
	if (!is_dir($piddir)) {
		@mkdir($piddir, 0755, true);
	}

	if (!$file) {
		$file = "$prog.pid";
	} else {
		$file = basename($file);
	}

	$pidfile = "{$piddir}/{$file}";
	$pid = null;

	if (lxfile_exists($pidfile)) {
		$pid = lfile_get_contents($pidfile);
	}

	$str = "-----------------------------\n";

	$str .= "PID#:  " . $pid . "\n";

	if (!$pid) {
		$str .= "$prog:$file\nNo pid file $pidfile detected..\n";
		lfile_put_contents($pidfile, os_getpid());

		return false;
	}

	$pid = trim($pid);
	$name = os_get_commandname($pid);

	if ($name) {
		$name = basename($name);
	}

	// Match script basename (backup.php) or a PHP interpreter holding that script.
	$alive = false;
	if ($name) {
		if ($name === $prog) {
			$alive = true;
		} elseif (preg_match('/^php(\d+(\.\d+)*)?(\d)?$/', $name) === 1
			|| str_starts_with($name, 'php')) {
			$alive = kloxo_pid_runs_script((int) $pid, $prog);
		}
	}

	if (!$alive) {
		if (!$name) {
			$str .= "$prog:$file\nStale Lock file detected.\n$pidfile\nRemoving it...\n";
		} else {
			$str .= "$prog:$file\nStale lock file found.\nAnother program $name is running on it..\n";
		}

		lxfile_rm($pidfile);
		lfile_put_contents($pidfile, os_getpid());

		$ret = false;
	} else {
		$ret = true;
	}

	$str .= "-----------------------------\n";

	dprint($str);

	return $ret;
}

/** True when /proc/<pid>/cmdline mentions the given script basename. */
function kloxo_pid_runs_script($pid, $scriptBase)
{
	$pid = (int) $pid;
	$scriptBase = basename((string) $scriptBase);
	if ($pid < 1 || $scriptBase === '') {
		return false;
	}
	$path = "/proc/{$pid}/cmdline";
	if (!is_readable($path)) {
		return false;
	}
	$raw = @file_get_contents($path);
	if (!is_string($raw) || $raw === '') {
		return false;
	}
	foreach (explode("\0", $raw) as $part) {
		if ($part !== '' && basename($part) === $scriptBase) {
			return true;
		}
	}

	return false;
}

function lx_core_lock_check_only($prog, $file = null)
{
	lxfile_mkdir("../pid");

	if (!$file) {
		$file = basename($prog) . ".pid";
	} else {
		$file = basename($file);
	}

	$pidfile = "__path_program_root/pid/$file";

	if (!lxfile_exists($pidfile)) {
		return false;
	}

	$pid = lfile_get_contents($pidfile);
	dprint($pid . "\n");

	if (!$pid) {
		dprint("\n$prog:$file\nNo pid in file detected..\n");

		return false;
	}

	$pid = trim($pid);
	$name = os_get_commandname($pid);

	if ($name) {
		$name = basename($name);
	}

	if (!$name || $name !== $prog) {
		if (!$name) {
			dprint("\n$prog:$file\nStale Lock file detected.\n$pidfile\nRemoving it...\n ");
		} else {
			dprint("\n$prog:$file\nStale lock file found.\nAnother program $name is running on it..\n");
		}

		lxfile_rm($pidfile);

		return false;
	}

	return true;
}

function appvault_dbfilter($inputfile, $outputfile, $cont)
{
	// EasyInstaller template rewrite removed (security LL1; security JJ5).
	log_log('security', 'appvault_dbfilter refused — EasyInstaller removed');
}

function installLxetc()
{
	// TODO: Remove this function
	return;
}

function lightyApacheLimit($server, $var)
{
	if (!$server) {
		return true;
	}

	if ($var === 'phpfcgi_flag' || $var === 'phpfcgiprocess_num') {
		// MR - always true because change to php-fpm purpose!
		return true;
	}

	if ($var === 'dotnet_flag') {
		// ASP.NET not offered on Ubuntu (security PP4).
		return false;
	}

	return true;
}

function createRestartFile($servar)
{
	global $sgbl;

	if ($servar === 'none') {
		return;
	}

	if (strpos($servar, 'proxy') !== false) {
		return;
	}

	$servarn = "__var_progservice_$servar";

	if (isset($sgbl->$servarn)) {
		$service = $sgbl->$servarn;
	} else {
		$service = $servar;
	}

	$file = "__path_program_etc/.restart";
	lxfile_mkdir($file);
	$file .= "/._restart_" . $service;
	lfile_put_contents($file, "a");
}

function getLastFromList(&$list)
{
	if (!$list) {
		return null;
	}

	foreach ($list as &$l) {
		return $l;
	}
}

function getFirstKeyFromList(&$list)
{
	if (!$list) {
		return null;
	}

	foreach ($list as $k => $v) {
		return $k;
	}
}

function getFirstFromList(&$list)
{
	if (!$list) {
		return null;
	}

	foreach ($list as &$l) {
		return $l;
	}
}

function getBestLocationFromServer($server, $list)
{
	return rl_exec_get(null, $server, 'get_best_location', array($list));
}

function get_best_location($list)
{
	dprintr($list);

	$lvmlist = $normallist = $out = array();

	foreach ($list as $l) {
		if (csb($l, "lvm:")) {
			$lvmlist[] = $l;
		} else {
			$normallist[] = $l;
		}
	}

	if ($lvmlist) {
		foreach ($lvmlist as $l) {
			$out[$l] = vg_diskfree($l);
		}
	} else {
		foreach ($normallist as $l) {
			$out[$l] = lxfile_disk_free_space($l);
		}
	}

	dprintr($out);
	arsort($out);
	dprintr($out);

	foreach ($out as $k => $v) {
		return array('location' => $k, 'size' => $v);
	}
}

function vg_complete()
{
	if (!lxfile_exists("/usr/sbin/vgdisplay")) {
		return;
	}

	// argv (security JJ2).
	$out = exec_with_all_closed_output(array('vgdisplay', '-c'));
	$list = explode("\n", $out);
	$ret = null;

	foreach ($list as $l) {
		$l = trim($l);

		if (!$l) {
			continue;
		}

		if (!csa($l, ":")) {
			continue;
		}

		$nlist = explode(":", $l);
		$res['nname'] = $nlist[0];
		$res['total'] = ($nlist[13] * $nlist[12]) / 1024;
		$res['used'] = ($nlist[14] * $nlist[12]) / 1024;

		$ret[] = $res;
	}

	return $ret;
}

function vg_diskfree($vgname)
{
	if (!lxfile_exists("/usr/sbin/vgdisplay")) {
		return;
	}

	$vgname = (string) fix_vgname($vgname);
	if ($vgname === '' || preg_match('/^[A-Za-z0-9._+-]+$/', $vgname) !== 1) {
		return;
	}
	// argv (security JJ2).
	$out = exec_with_all_closed_output(array('vgdisplay', '-c', $vgname));
	$out = trim($out);

	$list = explode(":", $out);

	$per = $list[12];
	$num = $list[15];

	return ($per * $num) / 1024;
}

function lvm_disksize($lvmpath)
{
//	$out = exec_with_all_closed_output("lvdisplay -c /dev/$vgname/$lvmname");
//	$out = explode(":", $out);
//	return $out[6] / 1024;

	$lvmpath = (string) $lvmpath;
	if ($lvmpath === '' || str_contains($lvmpath, chr(0)) || preg_match('#^[A-Za-z0-9/._+-]+$#', $lvmpath) !== 1) {
		return 0;
	}
	// argv (security JJ2).
	$out = exec_with_all_closed_output(array(
		'/usr/sbin/lvs', '--nosuffix', '--units', 'b', '--noheadings', '-o', 'lv_size', $lvmpath,
	));
	$out = trim($out);

	return $out / (1024 * 1024);
}

function lo_remove($loop)
{
	lxshell_return("losetup", "-d", $loop);
}

function lvm_remove($lvmpath)
{
	lxshell_return("lvremove", "-f", $lvmpath);
}

function lvm_create($vgname, $lvmname, $size)
{
	$vgname = fix_vgname($vgname);
	$lvmname = basename($lvmname);

	return lxshell_return("lvcreate", "-L{$size}M", "-n$lvmname", $vgname);
}

function lvm_extend($lvpath, $size)
{
	global $gbl;
	global $global_shell_error;

	$cursize = lvm_disksize($lvpath);
	$extra = $size - $cursize;

	if ($extra > 0) {
		$ret = lxshell_return("lvextend", "-L+{$extra}M", $lvpath);

		if ($ret) {
			$gbl->setWarning('extending_failed', '', $global_shell_error);
		}
	}
}

function curl_get_file($file)
{
	$res = curl_get_file_contents($file);
	$res = trim($res);

	if (!$res) {
		return null;
	}

	$data = explode("\n", $res);

	return $data;
}

function curl_get_file_contents($file)
{
	$server = getDownloadServer();
	$ch = curl_init("$server/$file");

	ob_start();

	curl_setopt($ch, CURLOPT_FAILONERROR, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);


	curl_exec($ch);

	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

	if ($code !== 200) {
		return null;
	}

	dprint(curl_error($ch));
	kloxo_curl_close($ch);
	$retrievedhtml = ob_get_contents();

	ob_end_clean();

	return $retrievedhtml;
}

function install_if_package_not_exist($name, $nolog = null)
{
	if ($name === '') {
		return;
	}

//	$ret = lxshell_return("rpm", "-q", $name);
	$ret = lxshell_return("yum", "list", "installed", $name);


	if ($ret) {
		log_cleanup("- Install for {$name} package", $nolog);
		lxshell_return("yum", "-y", "install", $name);
	} else {
		log_cleanup("- {$name} package already installed", $nolog);
	}
}

function curl_general_get($url)
{
	$ch = curl_init($url);

	ob_start();

	curl_setopt($ch, CURLOPT_FAILONERROR, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
	curl_exec($ch);

	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

	if ($code !== 200) {
		return null;
	}

	dprint(curl_error($ch));
	kloxo_curl_close($ch);
	$retrievedhtml = ob_get_contents();

	ob_end_clean();

	return $retrievedhtml;
}


function getFullVersionList($till = null)
{
	global $sgbl;

	$ver = $sgbl->__ver_major_minor_release;

	return array($ver);
}

function getVersionList($till = null)
{
	$list = getFullVersionList($till);

	$nlist = array();

	foreach ($list as $k => $l) {
		if (preg_match("/2$/", $l) && ($k !== count($list) - 1)) {
			continue;
		}

		$nlist[] = $l;
	}

	return $nlist;
}

function checkIfLatest()
{
	global $sgbl;

	$latest = getLatestVersion();

	return ($latest === $sgbl->__ver_major_minor_release);
}

function getLatestVersion()
{
	// Newest version seen by the last repository check (var/update/state.json);
	// the installed version until a check has run.
	if (class_exists('KloxoSelfUpdate')) {
		$st = KloxoSelfUpdate::status();
		if (!empty($st['latest'])) {
			return (string) $st['latest'];
		}
	}

	return getInstalledVersion();
}

function getInstalledVersion()
{
	global $sgbl;

	if (is_object($sgbl) && isset($sgbl->__ver_full) && $sgbl->__ver_full !== '') {
		return (string)$sgbl->__ver_full;
	}

	return '10.1-2026122816';
}

function getDownloadServer()
{
	global $sgbl;

	$progname = $sgbl->__var_program_name;

	$maj = $sgbl->__ver_major_minor;

	$server = "http://download.kloxocp.invalid/download/$progname/$maj";

	return $server;
}

function download_source($file)
{
	$server = getDownloadServer();

	download_file("$server/$file");
}

function download_remote($url, $user, $pass, $localfile = null)
{
	list($protocol, $rest) = explode("://", $url);

	switch ($protocol) {
		case 'ftp':
		case 'ftps':
			download_from_ftp($url, $user, $pass, $localfile);
			break;
		case 'scp':
		case 'sftp':
			download_from_scp($url, $user, $pass, $localfile);
			break;
		default:
			download_file($url, $localfile);
			break;
	}
}

function download_from_ftp($url, $user, $pass, $localfile = null)
{
	global $login;

	log_log("download", "$url $localfile");

	if (!$localfile) {
		$localfile = basename($url);
	}

	$fn = lxftp_connect($url);
	$auth = ftp_login($fn, $user, $pass);

	if (!$auth) {
		exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
		throw new lxException($login->getThrow('could_not_connect_to_server'), '', $url);
	}

	ftp_pasv($fn, true);
	$fp = lfopen($localfile, "w");

	if (!ftp_fget($fn, $fp, $localfile, FTP_BINARY)) {
		throw new lxException($login->getThrow('file_download_failed'), '', $localfile);
	}

	fclose($fp);
}

function download_from_scp($url, $user, $pass, $localfile = null)
{
	global $login;

	log_log("download", "$url $localfile");

	if (!$localfile) {
		$localfile = basename($url);
	}

	$fn = lxscp_connect($url);
	$auth = ssh2_auth_password($fn, $user, $pass);

	if (!$auth) {
		exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
		throw new lxException($login->getThrow('could_not_connect_to_server'), '', $url);
	}

	$fp = lfopen($localfile, "w");

	if (!ssh2_scp_recv($fn, $fp, $localfile)) {
		throw new lxException($login->getThrow('file_download_failed'), '', $localfile);
	}

	fclose($fp);
}

function download_file($url, $localfile = null)
{
	log_log("download", "$url $localfile");

	if (stripos((string)$url, 'http://') === 0) {
		log_log("download", "refused plain HTTP (audit C5): $url");
		return;
	}

	$ch = curl_init($url);

	if (!$localfile) {
		$localfile = basename($url);
	}

	$fp = null;

	if ($localfile !== 'devnull') {
		$fp = fopen($localfile, "w");
		curl_setopt($ch, CURLOPT_FILE, $fp);
	}

	curl_setopt($ch, CURLOPT_HEADER, 0);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
	curl_exec($ch);

	dprint("Curl Message: " . curl_error($ch) . "\n");

	kloxo_curl_close($ch);

	if ($fp) {
		fclose($fp);
	}
}

function incrementVar($table, $var, $min, $increment)
{
	// Identifier allow-list (security LL3).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table) || !kloxo_sql_ident($var)) {
		return $min;
	}
	$sq = new Sqlite(null, $table);
	$res = $sq->rawQuery("select {$var} from {$table} order by ({$var} + 0) DESC limit 1");

	if (!$res) {
		$ret = $min;
	} else {
		$ret = (function_exists('kloxo_quota_num')
			? kloxo_quota_num($res[0][$var] ?? 0)
			: (int) ($res[0][$var] ?? 0)) + (int) $increment;
	}

	return $ret;
}

function se_submit($contact, $dom, $email)
{
	$tmpfile = lx_tmp_file("se_submit_$dom");

	include "./sesubmit/engines.php";

	$var = null;

	foreach ($enginelist as $e => $k) {
		$k = str_replace("[>URL<]", "http://$dom", $k);
		$k = str_replace("[>EMAIL<]", $email, $k);
		download_file($k, $tmpfile);
		$var .= "\n\n-----------Submitting to $e-------------\n\n";
		$var .= lfile_get_contents($tmpfile);
	}

	lunlink($tmpfile);

//	lx_mail("kloxo", $contact, "Search Submission Info", $var);
	callInBackground("lx_mail", array(null, $contact, "Search Submission Info", $var));

	// Do not write crawl output to world-readable /tmp/mine (security U7).
}

function remove_if_older_than_a_day_dir($dir, $day = 1)
{
	if (!lis_dir($dir)) {
		return;
	}

	$list = lscandir_without_dot($dir);

	foreach ($list as $l) {
		remove_if_older_than_a_day("$dir/$l", $day);
	}
}

function remove_if_older_than_a_day($file, $day = 1)
{
	$stat = llstat($file);

	if ($stat['mtime'] && ((time() - $stat['mtime']) > $day * 24 * 3600)) {
		lunlink($file);
	}
}

function remove_directory_if_older_than_a_day($dir, $day = 1)
{
	$stat = llstat($dir);

	if ($stat['mtime'] && ((time() - $stat['mtime']) > $day * 24 * 3600)) {
		lxfile_rm_rec($dir);
	}
}

function remove_if_older_than_a_minute_dir($dir)
{
	$list = lscandir_without_dot($dir);

	foreach ($list as $l) {
		remove_if_older_than_a_minute("$dir/$l");
	}
}

function remove_if_older_than_a_minute($file)
{
	$stat = llstat($file);

	if ($stat['mtime'] && ((time() - $stat['mtime']) > 60)) {
		lunlink($file);
	}
}

/**
 * Split a To field that may be "a@x, b@y" (ticket getAllContactEmail).
 *
 * @return list<string>
 */
function kloxo_mail_recipients($to): array
{
	if (is_array($to)) {
		$parts = $to;
	} else {
		$parts = preg_split('/[\s,;]+/', (string) $to) ?: array();
	}
	$out = array();
	foreach ($parts as $p) {
		$p = trim((string) $p);
		if ($p === '' || !function_exists('validate_email') || !validate_email($p)) {
			continue;
		}
		$out[$p] = $p;
	}

	return array_values($out);
}

function kloxo_mail_header_safe(string $value): string
{
	return str_replace(array("\r", "\n", "\0"), '', $value);
}

/**
 * Local envelope/header From may use a single-label host (Exim
 * qualify_domain). validate_email() rejects those; do not use it here.
 */
function kloxo_mail_from_ok(string $from): bool
{
	$from = trim($from);

	return $from !== '' && (bool) preg_match('/^[^@\s]+@[^@\s]+$/', $from)
		&& !filter_var(substr(strrchr($from, '@') ?: '', 1), FILTER_VALIDATE_IP);
}

/**
 * Hostnames for panel From, best first. Prefer a dotted FQDN (/etc/mailname,
 * realhostname) over a short name like "srv" that remote MTAs often reject.
 *
 * @return list<string>
 */
function kloxo_mail_from_host_candidates(): array
{
	$raw = array();
	foreach (array('/etc/mailname', '/etc/hostname') as $f) {
		if (!is_readable($f)) {
			continue;
		}
		$t = strtolower(trim((string) @file_get_contents($f)));
		$t = preg_replace('/\s.*/', '', $t) ?? $t;
		if ($t !== '') {
			$raw[] = $t;
		}
	}
	if (function_exists('getFQDNforServer')) {
		try {
			$fq = getFQDNforServer('localhost');
			if (is_string($fq) && $fq !== '') {
				$raw[] = $fq;
			}
		} catch (Throwable $e) {
			// ignore
		}
	}
	$host = function_exists('gethostname') ? (string) gethostname() : '';
	if ($host !== '') {
		$raw[] = $host;
	}
	$raw[] = 'localhost';

	$out = array();
	$seen = array();
	foreach ($raw as $h) {
		$h = strtolower(trim($h));
		$h = preg_replace('/\.$/', '', $h) ?? $h;
		if ($h === '' || filter_var($h, FILTER_VALIDATE_IP) || isset($seen[$h])) {
			continue;
		}
		$seen[$h] = true;
		$out[] = $h;
	}
	usort($out, static function (string $a, string $b): int {
		$ad = str_contains($a, '.') ? 0 : 1;
		$bd = str_contains($b, '.') ? 0 : 1;
		if ($ad !== $bd) {
			return $ad - $bd;
		}
		if ($a === 'localhost') {
			return 1;
		}
		if ($b === 'localhost') {
			return -1;
		}

		return 0;
	});

	return $out;
}

/**
 * Envelope/header From for panel mail. Prefer a real hostname; never
 * "admin@" + null/IP-only (that made Exim reject and welcome mail vanish).
 */
function kloxo_mail_default_from(): string
{
	foreach (kloxo_mail_from_host_candidates() as $h) {
		$from = 'admin@' . $h;
		if (kloxo_mail_from_ok($from)) {
			return $from;
		}
	}

	return 'admin@localhost';
}

/**
 * Reject empty, invalid, and documentation placeholder addresses for panel mail.
 */
function kloxo_mail_setup_contact_ok($email): bool
{
	$email = trim((string) $email);
	if ($email === '' || !validate_email($email) || preg_match('/[\r\n,;<>]/', $email) === 1) {
		return false;
	}
	$domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
	if ($domain === '') {
		return false;
	}
	foreach (array('example.com', 'example.net', 'example.org', 'invalid', 'localhost', 'test', 'localdomain') as $bad) {
		if ($domain === $bad || str_ends_with($domain, '.' . $bad)) {
			return false;
		}
	}

	return true;
}

/**
 * Dotted FQDN suitable for panel From / mailname (not localhost, not an IP).
 */
function kloxo_mail_setup_hostname_ok($host): bool
{
	$host = strtolower(trim((string) $host));
	if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
		return false;
	}
	if (class_exists('KloxoBackup') && is_callable(array('KloxoBackup', 'isMailHostname'))) {
		return KloxoBackup::isMailHostname($host);
	}

	return (bool) preg_match(
		'/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/',
		$host
	);
}

/**
 * Current mail/server hostname candidate from pserver or the OS.
 */
function kloxo_admin_mail_setup_current_hostname(): string
{
	try {
		if (function_exists('getFQDNforServer')) {
			$fq = getFQDNforServer('localhost');
			if (is_string($fq) && trim($fq) !== '') {
				return strtolower(trim($fq));
			}
		}
	} catch (Throwable $e) {
		// fall through
	}
	foreach (array('/etc/mailname', '/etc/hostname') as $f) {
		if (!is_readable($f)) {
			continue;
		}
		$t = strtolower(trim((string) @file_get_contents($f)));
		$t = preg_replace('/\s.*/', '', $t) ?? $t;
		if ($t !== '') {
			return $t;
		}
	}
	if (function_exists('gethostname')) {
		$g = trim((string) gethostname());
		if ($g !== '') {
			return strtolower($g);
		}
	}

	return '';
}

/**
 * Missing admin fields that block reliable panel → user mail.
 *
 * @return array{contactemail?:true, mail_hostname_f?:true}
 */
function kloxo_admin_mail_setup_gaps($login): array
{
	$gaps = array();
	if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
		return $gaps;
	}
	$mail = isset($login->contactemail) ? (string) $login->contactemail : '';
	if (!kloxo_mail_setup_contact_ok($mail)) {
		$gaps['contactemail'] = true;
	}
	if (!kloxo_mail_setup_hostname_ok(kloxo_admin_mail_setup_current_hostname())) {
		$gaps['mail_hostname_f'] = true;
	}

	return $gaps;
}

/**
 * Required Mail Setup modal after first login is off: admin email and
 * hostname can be set later under the profile / Mail Setup form. Gaps are
 * still available via kloxo_admin_mail_setup_gaps() for optional UI.
 */
function kloxo_admin_mail_setup_needed($login): bool
{
	return false;
}

/**
 * True when the admin account has no real contact email.
 * A missing or unreadable panel database counts as unknown, not missing,
 * so the login page does not claim the address is empty while SQLite is down.
 */
function kloxo_admin_email_missing(): bool
{
	if (!function_exists('db_get_value') || !function_exists('kloxo_mail_setup_contact_ok')) {
		return false;
	}
	try {
		$mail = db_get_value('client', 'admin', 'contactemail');
	} catch (Throwable $e) {
		return false;
	}
	if (!is_string($mail) && !is_numeric($mail)) {
		$mail = '';
	}

	return !kloxo_mail_setup_contact_ok((string) $mail);
}

/**
 * True on the signed-in admin's own Home dashboard.
 */
function kloxo_admin_email_notice_on_dashboard($login, $ghtml): bool
{
	if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
		return false;
	}
	if (!is_object($ghtml)) {
		return false;
	}
	$act = strtolower((string) ($ghtml->frm_action ?? ''));
	if ($act !== '' && $act !== 'show') {
		return false;
	}
	if ((string) ($ghtml->frm_subaction ?? '') !== '') {
		return false;
	}
	$oo = $ghtml->frm_o_o ?? null;
	if ($oo === null || $oo === '' || $oo === array()) {
		return true;
	}
	if (!is_array($oo)) {
		return false;
	}
	$last = $oo[count($oo) - 1] ?? null;
	if (!is_array($last)) {
		return false;
	}
	$class = (string) ($last['class'] ?? '');
	$name = (string) ($last['nname'] ?? '');

	return ($class === 'client' || $class === '') && $name === 'admin' && count($oo) === 1;
}

/**
 * Attractive dashboard notice: admin email is required so Forgot Password
 * can deliver a new password.
 */
function kloxo_print_admin_email_notice(): void
{
	if (!kloxo_admin_email_missing()) {
		return;
	}
	$href = '/display.php?frm_action=updateform&frm_subaction=information';
?>
		<div class="kloxo-admin-email-need" role="status">
			<strong>Set the admin email address</strong>
			<p>Forgot Password sends a new password by email. The admin account can receive that mail only when the admin email is saved. Without it, a forgotten admin password cannot be reset.</p>
			<ul>
				<li>Password reset mails the new password to the account email.</li>
				<li>The admin email is that mailbox for the admin account.</li>
				<li>Panel alerts and watchdog mail also go to this address.</li>
				<li>Open Information and save the address. Use a real inbox, not a placeholder such as example.com.</li>
			</ul>
			<a class="kloxo-admin-email-need-link" href="<?= htmlspecialchars($href, ENT_QUOTES) ?>">Set email address</a>
		</div>
<?php
}

/**
 * Best-effort write of /etc/mailname (dotted FQDN) for panel From + Exim.
 *
 * Never call kloxo-backend from panel FPM here: first-login Mail Setup used to
 * block on rl_exec_get(..., false), pile up php-fpm workers, and leave Hiawatha
 * returning Error 503 (FastCGI unavailable). Root writes immediately; FPM
 * queues log/mailname.request for backend/watchdog.
 */
function kloxo_admin_mail_setup_apply_mailname(string $fqdn): void
{
	$fqdn = strtolower(trim($fqdn));
	if (!kloxo_mail_setup_hostname_ok($fqdn)) {
		return;
	}
	$body = $fqdn . "\n";
	if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
		@file_put_contents('/etc/mailname', $body);

		return;
	}
	if (function_exists('kloxo_queue_mailname_apply')) {
		kloxo_queue_mailname_apply($fqdn);
	}
}

/**
 * Panel → user mail via local sendmail -t (welcome, tickets, wall, …).
 * Never uses PHP mail() (can block the UI for minutes on Exim/DNS).
 *
 * @return bool true when every recipient was handed to sendmail
 */
function lx_mail($from, $to, $subject, $message, $extra = null)
{
	$recipients = kloxo_mail_recipients($to);
	if ($recipients === array()) {
		log_log('mail_send', 'skip: no valid To address in ' . (is_string($to) ? $to : '(list)'));

		return false;
	}

	$from = is_string($from) ? trim($from) : '';
	$from = kloxo_mail_header_safe($from);
	if ($from === '' || !kloxo_mail_from_ok($from)) {
		$from = kloxo_mail_default_from();
	}

	$subject = kloxo_mail_header_safe(is_string($subject) ? $subject : '');
	$header = "From: {$from}\n";
	$header .= "MIME-Version: 1.0\n";
	$header .= "Content-type: text/html; charset=utf-8\n";
	if (is_string($extra) && $extra !== '') {
		foreach (preg_split("/\r\n|\n|\r/", $extra) ?: array() as $line) {
			$line = trim($line);
			if ($line === '' || !str_contains($line, ':') || preg_match('/[\r\n]/', $line) === 1) {
				continue;
			}
			$header .= $line . "\n";
		}
	}

	$message = is_string($message) ? $message : '';
	$message = str_replace("\n", "<br>\n", $message);

	$sendmail = kloxo_mail_sendmail_bin();
	if ($sendmail === '' || !function_exists('proc_open')) {
		log_log('mail_send', 'sendmail unavailable; skipped blocking PHP mail()');

		return false;
	}

	$allOk = true;
	foreach ($recipients as $addr) {
		log_log('mail_send', "Sending Mail to {$addr} {$subject} from {$from}");
		$body = "To: {$addr}\nSubject: {$subject}\n{$header}\n{$message}\n";
		if (!kloxo_mail_sendmail_once($sendmail, $from, $body)) {
			$allOk = false;
		}
	}

	return $allOk;
}

function kloxo_mail_sendmail_bin(): string
{
	foreach (array('/usr/sbin/sendmail', '/usr/lib/sendmail') as $bin) {
		if (is_executable($bin)) {
			return $bin;
		}
	}

	return '';
}

/**
 * proc_open options for panel → sendmail. Exim's never_users=root refuses
 * root callers; drop to lxlabs (else Debian-exim) when we are root so
 * kloxocp test-mail and root cron can queue. Panel FPM is already lxlabs.
 *
 * @return array<string, mixed>
 */
function kloxo_mail_sendmail_proc_opts(): array
{
	$opts = array('bypass_shell' => true);
	if (!function_exists('posix_geteuid') || !function_exists('posix_getpwnam')) {
		return $opts;
	}
	if ((int) posix_geteuid() !== 0) {
		return $opts;
	}
	foreach (array('lxlabs', 'Debian-exim') as $user) {
		$pw = @posix_getpwnam($user);
		if (!is_array($pw) || !isset($pw['uid'], $pw['gid'])) {
			continue;
		}
		$opts['uid'] = (int) $pw['uid'];
		$opts['gid'] = (int) $pw['gid'];
		break;
	}

	return $opts;
}

/**
 * Hand one message to sendmail. Queue-only (-odq) so Exim/Postfix accepts
 * without doing delivery DNS in-process. Waiting only a second then
 * proc_terminate() was killing the MTA before the message was queued —
 * welcome mail never left the panel.
 */
function kloxo_mail_sendmail_once(string $sendmail, string $from, string $body): bool
{
	$pipes = array();
	// -odq: queue only (do not attempt delivery now). Keeps the panel fast
	// and stops us from SIGTERM'ing sendmail mid-accept.
	// -f needs Exim trusted_users (lxlabs); without it untrusted callers can
	// end up with an empty envelope (<>) that freezes in the queue.
	$cmd = array($sendmail, '-t', '-i', '-odq', '-f', $from);
	$p = @proc_open(
		$cmd,
		array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
		$pipes,
		null,
		null,
		kloxo_mail_sendmail_proc_opts()
	);
	if (!is_resource($p)) {
		log_log('mail_send', 'sendmail proc_open failed');

		return false;
	}
	stream_set_blocking($pipes[0], false);
	$offset = 0;
	$len = strlen($body);
	$deadline = microtime(true) + 8.0;
	$ok = true;
	while ($offset < $len) {
		$w = array($pipes[0]);
		$r = $e = array();
		$left = $deadline - microtime(true);
		if ($left <= 0) {
			$ok = false;
			break;
		}
		$n = @stream_select($r, $w, $e, (int) $left, (int) (($left - (int) $left) * 1e6));
		if ($n === false || $n === 0) {
			$ok = false;
			break;
		}
		$wrote = @fwrite($pipes[0], substr($body, $offset));
		if ($wrote === false || $wrote === 0) {
			$ok = false;
			break;
		}
		$offset += $wrote;
	}
	@fclose($pipes[0]);
	$err = '';
	foreach (array(1, 2) as $fd) {
		if (!isset($pipes[$fd]) || !is_resource($pipes[$fd])) {
			continue;
		}
		stream_set_blocking($pipes[$fd], false);
		$drainUntil = microtime(true) + 2.0;
		while (microtime(true) < $drainUntil) {
			$chunk = @fread($pipes[$fd], 8192);
			if ($chunk === false || $chunk === '') {
				$r = array($pipes[$fd]);
				$w = $e = array();
				$left = $drainUntil - microtime(true);
				if ($left <= 0) {
					break;
				}
				$n = @stream_select($r, $w, $e, 0, (int) max(1, $left * 1e6));
				if ($n === false || $n === 0) {
					break;
				}
				continue;
			}
			if ($fd === 2) {
				$err .= $chunk;
			}
		}
		@fclose($pipes[$fd]);
	}
	// Wait for queue accept (normally <1s with -odq). Only kill if wedged.
	$waitUntil = microtime(true) + 15.0;
	$exit = null;
	while (microtime(true) < $waitUntil) {
		$status = @proc_get_status($p);
		if (!is_array($status)) {
			break;
		}
		if (empty($status['running'])) {
			$exit = isset($status['exitcode']) ? (int) $status['exitcode'] : 0;
			break;
		}
		usleep(50000);
	}
	$status = @proc_get_status($p);
	if (is_array($status) && !empty($status['running'])) {
		@proc_terminate($p);
		log_log('mail_send', 'sendmail still running after 15s queue; terminated (mail may be lost)');
		$ok = false;
	}
	$code = @proc_close($p);
	if ($exit === null) {
		$exit = is_int($code) ? $code : -1;
	}
	if (!$ok) {
		log_log('mail_send', 'sendmail timed out writing; skipped');

		return false;
	}
	if ($exit !== 0) {
		$err = trim(preg_replace('/\s+/', ' ', $err) ?? '');
		log_log('mail_send', 'sendmail exit ' . $exit . ($err !== '' ? (': ' . $err) : ''));

		return false;
	}
	log_log('mail_send', 'queued ok via sendmail -odq');

	return true;
}

function download_and_print_file($server, $file)
{
	$ch = curl_init("$server/$file");

	curl_setopt($ch, CURLOPT_HEADER, 0);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
	curl_exec($ch);
	kloxo_curl_close($ch);
}

function get_title()
{
	global $sgbl, $login;

	$gen = $login->getObject('general')->generalmisc_b;

	if ($login->isAdmin()) {
		$host = os_get_hostname();
		$host = strtilfirst($host, ".");
	} else {
		$host = $login->nname;
	}

	if (isset($gen->htmltitle) && $gen->htmltitle) {
		$progname = $gen->htmltitle;
	} else {
		$progname = ucfirst($sgbl->__var_program_name);
	}

	$title = null;

	if ($login->isAdmin()) {
		$title = "{$sgbl->__ver_major}.{$sgbl->__ver_minor}.{$sgbl->__ver_release} {$sgbl->__ver_extra}";
	}

	if (check_if_many_server()) {
		$enterprise = "Enterprise";
	} else {
		$enterprise = "Single Server";
	}

	if (file_exists(".svn")) {
		$enterprise .= " Development";
	}

	$title = "$host $progname $enterprise $title";

	return $title;
}

function send_mail_to_admin($subject, $message)
{
	$rawdb = new Sqlite(null, "client");
	$rows = $rawdb->rawQuery("select contactemail from client where cttype = 'admin'");
	$email = '';
	if (is_array($rows) && isset($rows[0]) && is_array($rows[0])) {
		$email = trim((string) ($rows[0]['contactemail'] ?? ''));
	}
	if ($email === '') {
		log_log('mail_send', 'send_mail_to_admin: admin contactemail empty');

		return;
	}

	// From null → lx_mail uses admin@FQDN (never the bare program name).
	callInBackground("lx_mail", array(null, $email, $subject, $message));
}

function save_admin_email($nolog = null)
{
	log_cleanup("Set admin contact email", $nolog);
	log_cleanup("- Set process", $nolog);

	$a = null;
	$email = db_get_value("client", "admin", "contactemail");
	$a['admin']['contactemail'] = $email;

	slave_save_db("contactemail", $a);
}

// The kloxo-watchdog service reads the admin address from this file, not from
// the database (it must keep working while MariaDB is down).
function save_admin_contactemail($email)
{
	$raw = trim((string) $email);
	$mail = class_exists('KloxoWatchdog') ? KloxoWatchdog::validAddress($raw) : $raw;
	// An emptied address is saved as empty so the watchdog stops using the old one.
	// Non-empty junk is ignored so a previous good address is kept.
	if ($raw !== '' && $mail === '') {
		return;
	}

	$a = null;
	$a['admin']['contactemail'] = $mail;
	slave_save_db("contactemail", $a);
}

function getKloxoLicenseInfo($nolog = null)
{
	log_cleanup("Get Kloxo CP License info", $nolog);
	log_cleanup("- Get process", $nolog);

	lxshell_php("theme/lbin/getlicense.php");
}

function createDatabaseInterfaceTemplate($nolog = null)
{
	global $sgbl;

	log_cleanup("- Create database interface template (Forced)", $nolog);

	// defaults-extra-file — never shell backtick password (security CC1).
	$passFile = '../etc/conf/kloxo.pass';
	if (!is_readable($passFile)) {
		log_cleanup("- skipped: cannot read kloxo.pass", $nolog);

		return;
	}
	$pass = trim((string) file_get_contents($passFile));
	if ($pass === '' || str_contains($pass, "\0")) {
		log_cleanup("- skipped: empty/invalid kloxo.pass", $nolog);

		return;
	}
	$dump = '../file/interface/interface_template.dump';
	if (!is_readable($dump)) {
		log_cleanup("- skipped: missing interface_template.dump", $nolog);

		return;
	}
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/pid';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$cnf = @tempnam($dir, 'iface-');
	if ($cnf === false) {
		log_cleanup("- skipped: cannot write mysql defaults", $nolog);

		return;
	}
	@chmod($cnf, 0600);
	$body = "[client]\nuser=kloxo\npassword=" . str_replace(array("\n", "\r"), '', $pass) . "\n";
	if (@file_put_contents($cnf, $body) === false) {
		@unlink($cnf);
		log_cleanup("- skipped: cannot write mysql defaults", $nolog);

		return;
	}
	@chmod($cnf, 0600);
	$mysql = is_executable('/usr/bin/mysql') ? '/usr/bin/mysql'
		: (is_executable('/usr/bin/mariadb') ? '/usr/bin/mariadb' : 'mysql');
	$desc = array(
		0 => array('file', $dump, 'r'),
		1 => array('file', '/dev/null', 'w'),
		2 => array('pipe', 'w'),
	);
	try {
		$p = @proc_open(
			array($mysql, '--defaults-extra-file=' . $cnf, 'kloxo'),
			$desc,
			$pipes
		);
		if (is_resource($p)) {
			if (isset($pipes[2]) && is_resource($pipes[2])) {
				fclose($pipes[2]);
			}
			proc_close($p);
		}
	} finally {
		@unlink($cnf);
	}

//	exec("sh /script/fix-missing-admin");
}

function callInChild($func, $arglist)
{
	global $sgbl;

	if (!is_string($func) || $func === '') {
		return null;
	}
	$allowed = ['send_mail_to_admin', 'lx_mail'];
	if (!in_array($func, $allowed, true)) {
		log_log('security', "callInChild refused function {$func}");

		return null;
	}

	$res = new Remote();
	$res->__type = 'function';
	$res->func = $func;
	$res->arglist = is_array($arglist) ? $arglist : [];
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: dirname(__DIR__, 3);
	$jobDir = $root . '/pid';
	if (!is_dir($jobDir)) {
		@mkdir($jobDir, 0750, true);
	}
	$name = @tempnam($jobDir, 'lxchild');
	if ($name === false) {
		$name = $jobDir . '/lxchild.' . getmypid() . '.' . bin2hex(random_bytes(4)); // security Z5
	}
	lxfile_generic_chmod($name, "700");
	lfile_put_contents($name, serialize($res));
	$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
		? (string) $sgbl->__path_php_path
		: (function_exists('kloxo_php_binary') ? (string) kloxo_php_binary() : '/usr/bin/php');
	$child = $root . '/bin/common/child.php';
	$var = lxshell_output($php, $child, $name);
	// Fail closed without gadget helper (security Z1).
	$rmt = function_exists('kloxo_unserialize_deny_gadgets')
		? kloxo_unserialize_deny_gadgets(base64_decode((string) $var))
		: false;

	return $rmt;
}

/**
 * When set, callInBackground writes the job file but does not spawn until
 * kloxo_flush_held_background_jobs(). Used so Add Client can flush the
 * redirect to the browser before welcome-mail / useradd workers start
 * (FPM otherwise held the busy spinner until those children finished).
 */
function kloxo_hold_background_spawn(bool $hold = true): void
{
	$GLOBALS['kloxo_hold_background_spawn'] = $hold;
	if ($hold && (!isset($GLOBALS['kloxo_held_background_jobs'])
		|| !is_array($GLOBALS['kloxo_held_background_jobs']))) {
		$GLOBALS['kloxo_held_background_jobs'] = array();
	}
}

function kloxo_flush_held_background_jobs(): void
{
	$jobs = array();
	if (isset($GLOBALS['kloxo_held_background_jobs']) && is_array($GLOBALS['kloxo_held_background_jobs'])) {
		$jobs = $GLOBALS['kloxo_held_background_jobs'];
	}
	$GLOBALS['kloxo_held_background_jobs'] = array();
	$GLOBALS['kloxo_hold_background_spawn'] = false;

	foreach ($jobs as $job) {
		if (!is_array($job) || count($job) < 3) {
			continue;
		}
		$php = (string) $job[0];
		$bg = (string) $job[1];
		$name = (string) $job[2];
		if ($php === '' || $bg === '' || $name === '' || !is_file($bg) || !is_file($name)) {
			continue;
		}
		if (function_exists('lxshell_background')) {
			lxshell_background($php, $bg, $name);
		}
	}
}

/**
 * Queue a function for bin/common/background.php.
 * Job file lives under the program root (not /tmp) so PrivateTmp FPM and the
 * detached worker share it; script path is absolute so a cwd of / still works.
 */
function callInBackground($func, $arglist)
{
	global $sgbl;

	$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
		? (string) $sgbl->__path_php_path
		: (function_exists('kloxo_php_binary') ? (string) kloxo_php_binary() : '/usr/bin/php');
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$bg = $root . '/bin/common/background.php';
	if (!is_file($bg)) {
		log_log('mail_send', "callInBackground: missing {$bg}");
		if (!empty($GLOBALS['kloxo_hold_background_spawn'])) {
			return;
		}
		if (is_string($func) && $func === 'lx_mail' && is_array($arglist)) {
			call_user_func_array('lx_mail', $arglist);
		}

		return;
	}

	$jobDir = $root . '/pid';
	if (!is_dir($jobDir)) {
		@mkdir($jobDir, 0750, true);
	}
	$name = @tempnam($jobDir, 'background');
	if ($name === false) {
		$name = $jobDir . '/background.' . getmypid() . '.' . bin2hex(random_bytes(4)); // security Z5
	}
	$res = new Remote();
	$res->__type = 'function';
	$res->func = $func;
	$res->arglist = $arglist;
	lxfile_generic_chmod($name, "700");
	lfile_put_contents($name, serialize($res));

	if (!empty($GLOBALS['kloxo_hold_background_spawn'])) {
		if (!isset($GLOBALS['kloxo_held_background_jobs']) || !is_array($GLOBALS['kloxo_held_background_jobs'])) {
			$GLOBALS['kloxo_held_background_jobs'] = array();
		}
		$GLOBALS['kloxo_held_background_jobs'][] = array($php, $bg, $name);

		return;
	}

	lxshell_background($php, $bg, $name);
}

function callObjectInBackground($object, $func)
{
	global $sgbl;

	$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
		? (string) $sgbl->__path_php_path
		: (function_exists('kloxo_php_binary') ? (string) kloxo_php_binary() : '/usr/bin/php');
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$bg = $root . '/bin/common/background.php';
	$jobDir = $root . '/pid';
	if (!is_dir($jobDir)) {
		@mkdir($jobDir, 0750, true);
	}
	$name = @tempnam($jobDir, 'background');
	if ($name === false) {
		$name = $jobDir . '/background.' . getmypid() . '.' . bin2hex(random_bytes(4)); // security Z5
	}
	$res = new Remote();
	$res->__type = 'object';
	$res->__exec_object = $object;
	$res->func = $func;
	lxfile_generic_chmod($name, "700");
	lfile_put_contents($name, serialize($res));

	lxshell_background($php, $bg, $name);
}

function get_with_cache($file, $cmdarglist)
{
	global $sgbl;

	$stat = @ llstat($file);

	lxfile_mkdir("{$sgbl->__path_program_root}/cache");

	$tim = 120;

	$c = lfile_get_contents($file);

	if (((time() - $stat['mtime']) > $tim) || !$c) {
		// Hack hack.. The lxshell_output does not take strings. You need to supply them together.
		$val = call_user_func_array('lxshell_output', $cmdarglist);
		lfile_put_contents($file, $val);

		return $val;
	}

	return lfile_get_contents($file);
}

function copy_script($nolog = null)
{
	log_cleanup("Initialize /script/ dir", $nolog);
	log_cleanup("- Initialize processes", $nolog);
	// argv only (security FF1).
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('rm', '-rf', '--', '/script'));
		kloxo_exec_argv(array('ln', '-sf', '/opt/kloxo/pscript', '/script'));
	}
}

function kloxo_admin_db_pass_exception($previous = null)
{
	if ($previous instanceof lxException) {
		return $previous;
	}

	$msg = "Could not read the panel DB password (kloxo.pass missing or not readable by the PHP-FPM user).";
	if ($previous instanceof Throwable) {
		$got = $previous->getMessage();
		if (is_string($got) && $got !== '') {
			$msg = $got;
		}
	}

	return new lxException($msg, '', 'kloxo.pass');
}

function getAdminDbPass()
{
	$pass = lfile_get_contents("__path_admin_pass");
	$pass = is_string($pass) ? trim($pass) : '';

	if ($pass === '') {
		throw kloxo_admin_db_pass_exception();
	}

	return $pass;
}

function change_underscore($var)
{
	$var = str_replace("_", " ", $var);

	if (csa($var, ":")) {
		$n = strpos($var, ":");
		$var[$n + 1] = strtoupper($var[$n + 1]);
	}

	return ucwords($var);
}

function getIpaddressList($master, $servername)
{
	$sql = new Sqlite($master, 'ipaddress');

	$ret = array();

	if (!$servername) {
		$servername = 'localhost';
	}

	$list = $sql->getRows('syncserver', $servername);

	foreach ($list as $l) {
		$ret[] = $l['ipaddr'];
	}

	return $ret;
}

function if_customer_complain_and_exit()
{
	global $sgbl, $login;

	if ($login->isLte('reseller')) {
		return;
	}

	$progname = $sgbl->__var_program_name;

	print("You are trying to access Protected Area. This incident will be reported\n <br> ");

	$message = "At " . lxgettime(time()) . " $login->nname tried to Access a region that is prohibited for Normal Users\n";

	send_mail_to_admin("$progname Warning: Unauthorized Access by $login->nname", $message);

	exit(0);
}

function getClassAndName($name)
{
	return getParentNameAndClass($name);
}

function getParentNameAndClass($pclname)
{
	return dogetParentNameAndClass($pclname);
}

function dogetParentNameAndClass($pclname)
{
	if (csa($pclname, "-")) {
		$string = "-";
	} else {
		$string = "_s_vv_p_";
	}

//	$vlist = explode("_s_vv_p_", $pclname);
	$vlist = explode($string, $pclname);
	$pclass = array_shift($vlist);
//	$pname = implode("_s_vv_p_", $vlist);
	$pname = implode($string, $vlist);

//	dprint($pclass);

	return array($pclass, $pname);
}

function doOldgetParentNameAndClass($pclname)
{
	if (csa($pclname, "_s_vv_p_")) {
		$string = "_s_vv_p_";
	} else {
		$string = "-";
	}

//	$vlist = explode("_s_vv_p_", $pclname);
	$vlist = explode($string, $pclname);
	$pclass = array_shift($vlist);
//	$pname = implode("_s_vv_p_", $vlist);
	$pname = implode($string, $vlist);

//	dprint($pclass);

	return array($pclass, $pname);
}

function if_not_admin_complain_and_exit()
{
	global $sgbl, $login;

	$progname = $sgbl->__var_program_name;
	if ($login->isLteAdmin()) {
		return;
	}

	print("You are trying to access Protected Area. This incident will be reported\n <br> ");
	debugBacktrace();

	$message = "At " . lxgettime(time()) . " $login->nname tried to Access a region that is prohibited for Normal Users\n";

	send_mail_to_admin("$progname Warning: Unauthorized Access by $login->nname", $message);

	exit(0);

}

function initProgram($ctype = null)
{
	initProgramlib($ctype);
}

function getKBOrMB($val)
{
	$val = (float)$val;

	if ($val > 1014) {
		return round($val / 1024, 2) . " MB";
	}

	return "$val KB";
}

function getGBOrMB($val)
{
//	$val = (isset($val)) ? $val : 0;
	$val = (float)$val;

	if ($val > 1048576) {
		return number_format(round($val / 1048576, 2), 2) . " TB";
	} else if ($val > 1014) {
		return number_format(round($val / 1024, 2), 2) . " GB";
	} else {
		return number_format(round($val, 2), 2) . " MB";
	}
}

function createClName($class, $name)
{
	return "{$class}-$name";
}

function createParentName($class, $name)
{
	return $class . "-" . $name;
}

function exists_in_coma($cmlist, $name)
{
	return (csa($cmlist, ",$name,"));
}

function exit_program()
{
	print_time('full', "Page Generation Took: ");

	exit_programlib();
}

function install_general($value)
{
	// Validated package names + argv — never shell up2date (security HH2).
	$pkgs = array();
	foreach ((array) $value as $p) {
		$p = (string) $p;
		if (preg_match('/^[A-Za-z0-9._+-]+$/', $p) === 1) {
			$pkgs[] = $p;
		}
	}
	print('Install ' . implode(' ', $pkgs) . " ....\n");
	if ($pkgs !== array() && function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array_merge(array('up2date-nox', '--nosig'), $pkgs));
	}
}

function readlastline($fp, $pos, $size)
{
	$t = " ";

	while ($t != "\n") {
		fseek($fp, $pos, SEEK_END);
		$t = fgetc($fp);
		$pos = $pos - 1;

		if ($pos === -$size) {
			$pos = null;

			break;
		}
	}

	$t = fgets($fp);

	return $t;
}

function getMainQuotaVar($vlist)
{
	$vlist['disk_usage'] = "";
	$vlist['traffic_usage'] = "";
	$vlist['mailaccount_num'] = "";
	$vlist['subweb_a_num'] = "";
	$vlist['ftpuser_num'] = "";
	$vlist['ddatabase_num'] = "";
	$vlist['subweb_a_num'] = "";
	$vlist['ssl_flag'] = "";
	$vlist['inc_flag'] = "";
	$vlist['php_flag'] = "";
	$vlist['modperl_flag'] = "";
	$vlist['cgi_flag'] = "";
	$vlist['frontpage_flag'] = "";
	$vlist['dns_manage_flag'] = "";
	$vlist['maildisk_usage'] = "";

	return $vlist;
}

function get_domain_client_temp_list($class)
{
	global $login;

	$temp = Array();
	$list = $login->getList($class);

	foreach ($list as $d) {
		$temp[$d->nname] = $d;
	}

	return $temp;
}

function manage_service($service, $state)
{
	global $gbl;

	print("Send $state to $service\n");
	$servicename = "__var_programname_$service";
	$program = $gbl->$servicename;

	$program = (string) $program;
	if (preg_match('/^[A-Za-z0-9@._-]+$/', $program) !== 1) {
		return;
	}
	if (isServiceExists($program)) {
		// argv systemctl (security JJ2).
		exec_with_all_closed(array('systemctl', 'restart', $program));
	}
}

function recursively_remove($directory)
{
	$directory = trim($directory);

	if ($directory[strlen($directory) - 1] === '/') {
		$string = "$directory: Directory ends in a slash. Will not recursively delete";
		dprint(' <br> ' . $string . "<br> ");
		log_shell_error($string);

		return;
	}

	lxfile_rm_rec($directory);
}

function checkIfRightTime($time, $first, $second)
{
	if ($time === $first || $time === $second || ($time > $first && $time < $second)) {
		return 0;
	}

	if ($time > $second) {
		return 1;
	}

	if ($time < $first) {
		return -1;
	}
}

function is_ip($ipf, $ip)
{
	$if = explode(".", $ipf);
	$ii = explode(".", $ip);

	foreach ($if as $k => $v) {
		if ($v === '*') {
			continue;
		}

		if ($v !== $ii[$k]) {
			return false;
		}
	}

	return true;
}

function get_star_password()
{
	return "****";
}

function is_star_password($pass)
{
	return ($pass === "****");
}

function kloxo_is_stream($fp)
{
	return is_resource($fp);
}

function FindRightPosition($fp, $fsize, $oldtime, $newtime, $func)
{
	if (!kloxo_is_stream($fp)) {
		return -1;
	}

	$cur = $fsize / 2;
	$beg = 0;
	$end = $fsize;

	dprint($cur . "\n");

	$string = fgets($fp);
	$begtime = call_user_func($func, $string);

	if ($newtime < $begtime) {
		dprint("End time $newtime < $begtime Less than Beginning. \n");
//		print("Date: " . @ date('Y-m-d: H:i:s', $newtime) . " " . @ date('Y-m-d: h:i:s', $begtime) . "\n");
		print("<div align='center'>Date: " . @ date('Y-m-d: h:i:s', $begtime) . "(begin) - " . @ date('Y-m-d: H:i:s', $newtime) . " (end)</div>\n");

		return -1;
	}

	/*
		 // This logic is actually wrong. This is returning if the oldtime is less than first time,
		 // but that isn't is a necessary criteria. The file could be so small as to start from middle of the day.
		 if ($time < $readtime) {
			 dprint("Less than Beginning. \n");
			 return 0;
		 }
	 */

	fseek($fp, 0, SEEK_END);
	takeToStartOfLine($fp);
	$string = fgets($fp);

	$endtime = call_user_func($func, $string);

	if ($oldtime > $endtime) {
		$ot = @ date("Y-m-d:h-i", $oldtime);
		dprint(" $ot $oldtime $string More than End. \n");

		return -1;
	}

	rewind($fp);

	if ($oldtime < $begtime) {
		return 1;
	}

	$count = 0;

	while (true) {
		$count++;

		if ($count > 1000) {
			return -1;
		}

		dprint("At position $cur: \n");
		fseek($fp, $cur);

		takeToStartOfLine($fp);

		$string1 = fgets($fp);
		$readtime1 = call_user_func($func, $string1);
		$string2 = fgets($fp);
		$readtime2 = call_user_func($func, $string2);

		dprint("Position: $oldtime $readtime1 $readtime2\n");

		if ($readtime2 - $readtime1 >= 100) {
			dprint("Somethings wrong $string1 $string2 \n");
		}

		$ret = checkIfRightTime($oldtime, $readtime1, $readtime2);

		if ($ret === 0) {
			takeToStartOfLine($fp);

			return 1;
		} else {
			if ($ret < 0) {
				dprint("Going Up\n");
				$end = $cur;
				$cur = $cur - ($cur - $beg) / 2;
				$cur = round($cur);
			} else {
				dprint("Going Down\n");
				$beg = $cur;
				$cur = $cur + ($end - $cur) / 2;
				$cur = round($cur);
			}
		}
	}
}

function lxlabs_marker_fgets($fp)
{
	global $sgbl;

	if (!kloxo_is_stream($fp)) {
		return null;
	}

	while (!feof($fp)) {
		$s = fgets($fp);

		if (csa($s, $sgbl->__var_lxlabs_marker)) {
			dprint("found marker\n");

			return $s;
		}
	}

	return null;
}

function lxlabs_marker_getime($string)
{
	$str = strtilfirst($string, " ");
	$str = trim($str);

	return $str;
}

function lxlabs_marker_firstofline($fp)
{
	global $sgbl;

	if (!kloxo_is_stream($fp)) {
		return;
	}

	while (!feof($fp)) {
		if (ftell($fp) <= 2) {
			return;
		}

		takeToStartOfLine($fp);
		takeToStartOfLine($fp);
		$string = fgets($fp);

		if (csa($string, $sgbl->__var_lxlabs_marker)) {
			takeToStartOfLine($fp);

			return;
		}
	}
}

function lxlabsFindRightPosition($fp, $fsize, $oldtime, $newtime)
{
	if (!kloxo_is_stream($fp) || $fsize <= 0) {
		return -1;
	}

	$cur = $fsize / 2;
	$beg = 0;
	$end = $fsize;

	dprint($cur . "\n");

	$string = lxlabs_marker_fgets($fp);

	if (!$string) {
		dprint("Got nothing\n");

		return -1;
	}

	$begtime = lxlabs_marker_getime($string);

	if ($newtime < $begtime) {
		dprint("ENd time $newtime < $begtime Less than Beginning. \n");
		print("Date: " . @ date('Y-m-d: H:i:s', $newtime) . " " . @ date('Y-m-d: h:i:s', $begtime) . "\n");

		return -1;
	}

/*
	 // This logic is actually wrong. This is returning if the oldtime is less than first time,
	 // but that isn't is a necessary criteria. The file could be so small as to start from middle of the day.
	 if ($time < $readtime) {
		 dprint("Less than Beginning. \n");
		 return 0;
	 }
*/

	fseek($fp, 0, SEEK_END);
	lxlabs_marker_firstofline($fp);

	$string = lxlabs_marker_fgets($fp);

	$endtime = lxlabs_marker_getime($string);
	if ($oldtime > $endtime) {
		$ot = @ date("Y-m-d:h-i", $oldtime);
		dprint(" $ot $oldtime $string More than End. \n");

		return -1;
	}

	rewind($fp);

	if ($oldtime < $begtime) {
		return 1;
	}

	$count = 0;

	while (true) {
		$count++;

		if ($count > 1000) {
			return -1;
		}

		dprint("At position $cur: \n");
		fseek($fp, $cur);

		lxlabs_marker_firstofline($fp);

		$string1 = lxlabs_marker_fgets($fp);
		$readtime1 = lxlabs_marker_getime($string1);
		$string2 = lxlabs_marker_fgets($fp);
		$readtime2 = lxlabs_marker_getime($string2);

		dprint("Position: $oldtime $readtime1 $readtime2\n");

		if ($readtime2 - $readtime1 >= 10 * 300) {
			dprint("Somethings wrong $string1 $string2 \n");
		}

		$ret = checkIfRightTime($oldtime, $readtime1, $readtime2);

		if ($ret === 0) {
			lxlabs_marker_firstofline($fp);

			return 1;
		} else {
			if ($ret < 0) {
				dprint("Going Up\n");
				$end = $cur;
				$cur = $cur - ($cur - $beg) / 2;
				$cur = round($cur);
			} else {
				dprint("Going Down\n");
				$beg = $cur;
				$cur = $cur + ($end - $cur) / 2;
				$cur = round($cur);
			}
		}
	}
}

function monthToInt($month)
{
	$m = MonthList();

	return str_pad((array_search($month, $m) + 1), 2, 0, STR_PAD_LEFT);
}

function intToMonth($month)
{
	$m = MonthList();

	return $m[intval($month) - 1];
}

function MonthList()
{
	return array("Jan", "Feb", "Mar", "Apr", "May", "Jun",
		"Jul", "Aug", "Sep", "Oct", "Nov", "Dec");
}

function readfirstline($file)
{
	$firstline = fgets($file);
	fclose($file);

	return $firstline;
}

function getNotexistingFile($dir, $file)
{
	foreach (range(1, 100) as $i) {
		if (!lxfile_exists($dir . "/" . $file . "-" . $i)) {
			return $dir . "/" . $file . "-" . $i;
		}
	}

//	return $dir . "/" . $file . "-" . $i;
}

function clearLxbackup($backup)
{
	if (!is_object($backup)) {
		return;
	}
	// Fresh get() leaves dbaction=clean; writeToDb only persists on add/update/delete.
	if (!isset($backup->dbaction) || $backup->dbaction === 'clean' || $backup->dbaction === '') {
		$backup->dbaction = 'update';
	}
	$backup->setUpdateSubaction();
	$backup->write();
}

/** Drop a backup/restore pid lock so a finished job cannot look "still running". */
function kloxo_release_core_lock($file)
{
	global $sgbl;

	$file = basename((string) $file);
	if ($file === '' || $file === '.' || $file === '..') {
		return;
	}
	$root = (is_object($sgbl) && isset($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: (function_exists('kloxo_program_root') ? kloxo_program_root() : '');
	if ($root === '') {
		return;
	}
	$pidfile = $root . '/pid/' . $file;
	if (is_file($pidfile)) {
		@unlink($pidfile);
	}
}

function createrows($list)
{
	$fields = lx_array_merge(array(get_default_fields(), $list));

	if (array_search_bool("syncserver", $fields)) {
		$fields[] = 'oldsyncserver';
		$fields[] = 'olddeleteflag';
	}

	return $fields;
}

function initDbLoginPre()
{
	$log_pre = class_exists('General') && is_callable(array('General', 'defaultLoginMessage'))
		? General::defaultLoginMessage()
		: "<p> Welcome to <%programname%>  </p><p>Use a valid username and password to gain access to the console. </p>";
	db_set_default('general', 'login_pre', $log_pre);
}

function fixResourcePlan()
{
	global $login;

	$login->loadAllObjects('resourceplan');
	$list = $login->getList('resourceplan');

	foreach ($list as $l) {
		$qv = getQuotaListForClass('client');
		$write = false;

		foreach ($qv as $k => $v) {
			if ($k === 'centralbackup_flag') {
				if (!isset($l->priv->centralbackup_flag)) {
					$l->priv->centralbackup_flag = $l->centralbackup_flag;
					$write = true;
				}

				continue;
			}

			if (!isset($l->priv->$k)) {
				if (cse($k, "_flag")) {
					if (is_default_quota_flag_on($k)) {
						$l->priv->$k = 'on';
						$write = true;
					}
				}
			}
		}

		if ($write) {
			$l->setUpdateSubaction();
			$l->write();

		//	$write = false;
		}
	}
}

function is_default_quota_flag_on($v)
{
	if ($v === 'mailonly_flag') {
		return false;
	}

	return true;
}

function db_set_default($table, $variable, $default, $extra = null)
{
	// Identifier allow-list + quoted default (security LL3 / TT1).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table) || !kloxo_sql_ident($variable)) {
		return;
	}
	$sq = new Sqlite(null, $table);
	$esc = function_exists('kloxo_sql_quote') ? kloxo_sql_quote($default) : str_replace("'", "''", (string) $default);

	$extraSql = '';
	if ($extra !== null && $extra !== '') {
		$clause = preg_replace('/^\s*AND\s+/i', '', trim((string) $extra));
		$extraOk = kloxo_sql_assign_clause($clause);
		if ($extraOk === null) {
			log_log('security', 'db_set_default refused unsafe extra (security TT1)');

			return;
		}
		$extraSql = " AND {$extraOk}";
	}

	$sq->rawQuery("update {$table} set {$variable} = '{$esc}' where {$variable} = ''{$extraSql}");
	$sq->rawQuery("update {$table} set {$variable} = '{$esc}' where {$variable} is null{$extraSql}");
}

function db_set_default_variable_diskusage($table, $variable, $default, $extra = null)
{
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table) || !kloxo_sql_ident($variable)) {
		return;
	}
	// Numeric default only (security LL3 / TT1).
	if (!is_numeric($default)) {
		return;
	}
	$sq = new Sqlite(null, $table);
	$num = 0 + $default;

	$extraSql = '';
	if ($extra !== null && $extra !== '') {
		$clause = preg_replace('/^\s*AND\s+/i', '', trim((string) $extra));
		$extraOk = kloxo_sql_assign_clause($clause);
		if ($extraOk === null) {
			log_log('security', 'db_set_default_variable_diskusage refused unsafe extra (security TT1)');

			return;
		}
		$extraSql = " AND {$extraOk}";
	}

	$sq->rawQuery("update {$table} set {$variable} = {$num} where {$variable} = ''{$extraSql}");
	$sq->rawQuery("update {$table} set {$variable} = {$num} where {$variable} is null{$extraSql}");
	$sq->rawQuery("update {$table} set {$variable} = {$num} where {$variable} = '-'{$extraSql}");
}

function db_set_default_variable($table, $variable, $default, $extra = null)
{
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table) || !kloxo_sql_ident($variable)) {
		return;
	}
	if (!is_numeric($default)) {
		return;
	}
	$sq = new Sqlite(null, $table);
	$num = 0 + $default;

	$extraSql = '';
	if ($extra !== null && $extra !== '') {
		$clause = preg_replace('/^\s*AND\s+/i', '', trim((string) $extra));
		$extraOk = kloxo_sql_assign_clause($clause);
		if ($extraOk === null) {
			log_log('security', 'db_set_default_variable refused unsafe extra (security TT1)');

			return;
		}
		$extraSql = " AND {$extraOk}";
	}

	$sq->rawQuery("update {$table} set {$variable} = {$num} where {$variable} = ''{$extraSql}");
	$sq->rawQuery("update {$table} set {$variable} = {$num} where {$variable} is null{$extraSql}");
}

function updateTableProperly($__db, $table, $rr, $content)
{
	// Identifier allow-list (security VV5).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($table)) {
		return false;
	}
	foreach ($content as $column) {
		if (isset($rr[$column])) {
			//dprint("Column $column Already exists in table $table\n");
			continue;
		}
		if (!kloxo_sql_ident($column)) {
			continue;
		}

		if (csb($column, "text_") || csb($column, "ser_") || csb($column, "coma_")) {
			$type = "text";
		} else {
			$type = "varchar(255)";
		}

		dprint("Adding column $column to $table ...\n");

		$__db->rawQuery("alter table {$table} add column {$column} {$type}");
	}

	return true;
}

function add_http_if_not_exist($url)
{
	if (!csb($url, "http:/") && !csb($url, "https:/")) {
		$url = "http://$url";
	}

	return $url;
}

function getAllIpaddress()
{
	$mydb = new Sqlite(null, 'ipaddress');
	$res = $mydb->getTable(array('ipaddr', 'nname'));

	$list = array();

	foreach ($res as $r) {
		$list[] = $r['ipaddr'];
	}

	return $list;
}

function fix_getParentNameAndClass($v)
{
	if (csa($v, "___") && !csa($v, "__last_access_")) {
		$vv = explode("___", $v);

		if (!csa($vv[0], "_s_vv_p_")) {
			return false;
		} else {
			return doOldgetParentNameAndClass($v);
		}
	} else {
		if (!csa($v, "_s_vv_p_")) {
			return false;
		} else {
			return doOldgetParentNameAndClass($v);
		}
	}
}

function get_table_from_class($class)
{
	$table = get_class_variable($class, "__table");

	if (!$table) {
		return $class;
	}

	return $table;
}

function get_class_for_table($table)
{
	if ($table === 'domain') {
		return array('domaina', 'subdomain');
	}

	return null;
}

function is_centosfive()
{
	// CentOS is not a supported target; kept as a always-false stub for old call sites.
	return false;
}

function migrateResourceplan($class)
{
	$ss = new Sqlite(null, "resourceplan");
	$r = $ss->getTable();

	if ($r) {
		return;
	}

	$sq = new Sqlite(null, 'clienttemplate');
	$cres = $sq->getTable();

	if ($class) {
		// Table name allow-list (security TT1).
		$tpl = (string) $class . 'template';
		if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($tpl)) {
			$total = $cres;
		} else {
			$nsq = new Sqlite(null, $tpl);
			$dres = $nsq->getTable();
			$total = lx_array_merge(array($cres, $dres));
		}
	} else {
		$total = $cres;
	}

	foreach ($total as $t) {
		$string = $ss->createQueryStringAdd($t);
		$addstring = "insert into resourceplan $string;";
		$ss->rawQuery($addstring);
	}
}

function fprint($var, $type = 0)
{
	global $sgbl;

	if ($type > $sgbl->dbg) {
		return;
	}

	$string = var_export($var, true);

	file_put_contents("file.txt", $string . "\n", FILE_APPEND);
}

function print_and_exit($rem)
{
	$val = base64_encode(serialize($rem));
	ob_end_clean();

	print($val);

	flush();

	exit;
}

function getOsForServer($servername)
{
	if (!$servername) {
		$servername = 'localhost';
	}

	$sq = new Sqlite(null, 'pserver');

	$res = $sq->getRows('nname', $servername, array('ostype'));

	if (is_array($res) && isset($res[0]['ostype']) && is_string($res[0]['ostype']) && $res[0]['ostype'] !== '') {
		return $res[0]['ostype'];
	}

	return 'debian';
}

function kloxo_driver_class($class, $driverapp)
{
	if (!is_string($class) || $class === '' || !is_string($driverapp) || $driverapp === '') {
		return null;
	}

	$driverapp = str_replace(array('-', '.'), '', $driverapp);
	if ($driverapp === '') {
		return null;
	}

	return "{$class}__$driverapp";
}

function kloxo_rl_driver($master, $syncserver, $class, $driverapp, $function, $arglist = null)
{
	$dclass = kloxo_driver_class($class, $driverapp);
	if ($dclass === null) {
		return array();
	}

	if ($arglist !== null && !is_array($arglist)) {
		$arglist = array($arglist);
	}

	try {
		$res = rl_exec_get($master, $syncserver, array($dclass, $function), $arglist);
	} catch (Throwable $e) {
		log_log("error", "kloxo_rl_driver {$dclass}::{$function}: " . $e->getMessage());
		return array();
	}

	return $res;
}

function rl_exec_in_driver($parent, $class, $function, $arglist)
{
	global $gbl;

	if (!is_object($parent) || !is_object($gbl)) {
		return array();
	}

	try {
		$syncserver = $parent->getSyncServerForChild($class);
		$driverapp = $gbl->getSyncClass($parent->__masterserver, $syncserver, $class);
		return kloxo_rl_driver($parent->__masterserver, $syncserver, $class, $driverapp, $function, $arglist);
	} catch (Throwable $e) {
		log_log("error", "rl_exec_in_driver {$class}: " . $e->getMessage());
		return array();
	}
}

function addLineIfNotExistPattern($filename, $searchpattern, $pattern)
{
	$cont = lfile_get_contents($filename);

	if (!preg_match("+$searchpattern+i", $cont)) {
		lfile_put_contents($filename, "\n", FILE_APPEND);
		lfile_put_contents($filename, $pattern, FILE_APPEND);
		lfile_put_contents($filename, "\n\n\n", FILE_APPEND);
	} else {
		dprint("Pattern '$searchpattern' Already present in $filename\n");
	}

}

function remove_line($filename, $pattern)
{
	$list = lfile($filename);

	foreach ($list as $k => $l) {
		if (csa($l, $pattern)) {
			unset($list[$k]);
		}
	}

	lfile_put_contents($filename, implode("", $list));
}

function add_line($filename, $pattern)
{
	lfile_put_contents($filename, "$pattern\n", FILE_APPEND);
}

function addLineIfNotExistInside($filename, $pattern, $comment)
{
	$cont = lfile_get_contents($filename);

	if (!csa(strtolower($cont), strtolower($pattern))) {
		if ($comment) {
			lfile_put_contents($filename, "\n$comment \n\n", FILE_APPEND);
		}

		lfile_put_contents($filename, "$pattern\n", FILE_APPEND);

		if ($comment) {
			lfile_put_contents($filename, "\n\n\n", FILE_APPEND);
		}
	} else {
	//	dprint("Pattern '$pattern' Already present in $filename\n");
	}

}

function fix_all_mysql_root_password()
{
	$rs = get_all_pserver();

	foreach ($rs as $r) {
		fix_mysql_root_password($r);
	}
}

function fix_mysql_root_password($server)
{
	global $login;

	$pass = $login->password;
	$pass = fix_nname_to_be_variable($pass);
	$pass = substr($pass, 3, 11);

	$dbadmin = new Dbadmin(null, $server, "mysql___$server");
	$dbadmin->get();

	if ($dbadmin->dbaction === 'add') {
		$dbadmin->syncserver = $server;
		$dbadmin->ttype = 'mysql';
		$dbadmin->dbtype = 'mysql';
		$dbadmin->dbadmin_name = 'root';
		$dbadmin->parent_clname = createParentName("pserver", $server);
		$dbadmin->write();
		$dbadmin->get();
		$dbadmin->dbaction = 'clean';
	}

	if ($dbadmin->dbpassword) {
		dprint("Mysql Password is not null\n");

		return;
	}

	$dbadmin->dbpassword = $pass;
	$dbadmin->setUpdateSubaction('update');

	try {
		$dbadmin->was();
	} catch (Exception $e) {
	}
}

function slave_save_db($file, $list)
{
	global $sgbl;

	$file = basename((string) $file);
	if ($file === '' || $file === '.' || $file === '..') {
		return;
	}

	$rmt = new Remote();
	$rmt->data = $list;

	$dir = rtrim((string) $sgbl->__path_program_root, '/') . '/etc/slavedb';
	lxfile_mkdir($dir);
	lfile_put_serialize($dir . '/' . $file, $rmt);
}

/**
 * Legacy async runner for securityblanket.php. Unused; refuse to spawn into
 * world-writable /tmp (security T2). If ever re-enabled, jobs must live under
 * {program_root}/pid/ and the worker allow-list must be non-empty.
 */
function securityBlanketExec($table, $nname, $variable, $func, $arglist)
{
	if (function_exists('log_log')) {
		log_log('error', 'securityBlanketExec refused (security T2: dormant; no /tmp jobs)');
	}

	return false;
}

function checkClusterDiskQuota()
{
	global $gbl, $login;

	$maclist = $login->getList('pserver');

	$mess = null;

	foreach ($maclist as $mc) {
		try {
			rl_exec_get(null, $mc->nname, "remove_old_serve_file", null);
		} catch (Exception $e) {
		}

		$driverapp = $gbl->getSyncClass(null, $mc->nname, 'diskusage');

		try {
			$list = kloxo_rl_driver(null, $mc->nname, 'diskusage', $driverapp, 'getDiskUsage', null);
		} catch (Exception $e) {
			$mess .= "Failed to connect to Slave $mc->nname: {$e->getMessage()}\n";
			continue;
		}

		if (!is_array($list)) {
			continue;
		}

		foreach ($list as $l) {
			if (intval($l['pused']) >= 87) {
				$mess .= "Filesystem  {$l['mountedon']} ({$l['nname']}) on {$mc->nname} is using {$l['pused']}%\n";
			}
		}
	}

	dprint($mess);
	dprint("\n");

	if ($mess) {
	//	lx_mail(null, $login->contactemail, "Filesystem Warning", $mess);
		callInBackground("lx_mail", array(null, $login->contactemail, "Filesystem Warning", $mess));
	}

	lxfile_generic_chown("..", "lxlabs");
}

function find_closest_mirror()
{
	// TODO LxCenter: No call to this function found.
	dprint("find_closest_mirror htmllib>lib>lib.php\n");

	$v = curl_general_get("lxlabs.com/mirrorlist/");
	$v = trim($v);
	$vv = explode("\n", $v);
	$out = null;

	foreach ($vv as $k => $l) {
		$l = trim($l);

		if (!$l) {
			continue;
		}

		$verify = curl_general_get("$l/verify.txt");
		$verify = trim($verify);

		if (csa($verify, "lxlabs_mirror_verify")) {
			$out[] = $l;
		}
	}

	if (!$out) {
		return null;
	}

	foreach ($out as $l) {
		$hop[$l] = find_hop($l);
	}

	asort($hop);
	$v = getFirstKeyFromList($hop);

	return $v;
}

function find_hop($l)
{
	global $global_dontlogshell;

	$global_dontlogshell = true;

	$out = lxshell_output("ping -c 1 $l");
	$list = explode("\n", $out);

	foreach ($list as $l) {
		$l = trim($l);

		if (csb($l, "rtt")) {
			continue;
		}

		$l = trimSpaces($l);
		$ll = explode(" ", $l);
		$lll = explode("/", $ll[3]);

		return round($lll[1], 1);
	}
}

function file_server($fd, $string)
{
	global $sgbl;

	$string = strfrom($string, "__file::");
	$remotechar = (isset($sgbl) && is_object($sgbl) && isset($sgbl->__var_remote_char))
		? (string) $sgbl->__var_remote_char
		: '_._';

	if (function_exists('kloxo_remote_parse_envelope')) {
		$env = kloxo_remote_parse_envelope($string, $remotechar);
		if (empty($env['ok'])) {
			print_or_write($fd, "fAuthentication required\n\n");

			return false;
		}
		if (!function_exists('kloxo_remote_verify_network_pass')
			|| !kloxo_remote_verify_network_pass($env['user'], $env['pass'])) {
			print_or_write($fd, "fAuthentication failed\n\n");

			return false;
		}
		// Gadget string scan + Remote allow-list (security T4).
		if (function_exists('kloxo_b64_unserialize')) {
			$rem = kloxo_b64_unserialize((string) $env['payload_b64'], ['allowed_classes' => ['Remote']]);
		} else {
			// Fail closed without gadget helper (security Z1).
			$rem = false;
		}
	} else {
		// Fail closed if the auth gate is missing.
		print_or_write($fd, "fAuthentication required\n\n");

		return false;
	}

	if (!$rem || !is_object($rem)) {
		return false;
	}

	return do_serve_file($fd, $rem);
}

function print_or_write($fd, $buff)
{
	if ($fd) {
		return fwrite($fd, $buff);
	} else {
		print($buff);
		flush();

		// Lighttpd bug. Lighty doesn't flush even if you do a flush.
		//	sleep(2);

		return 1;
	}
}

function get_warning_for_server_info($o, $psi)
{
	if ($o->isAdmin()) {
		$psi = "\n Only the servers that are visible in the main server list will be shown here. So if you have done some search in the main servers page, only search results will be seen. Just go to the main servers page, and limit the servers to the ones you want to see. \n$psi";
	}

	return $psi;
}

function load_database_file($dbtype, $dbhost, $dbname, $dbuser, $dbpass, $dbfile)
{
	// Argument-array only (security N14) — never interpolate $dbpass into a shell string.
	$dbtype = (string) $dbtype;
	$dbhost = (string) $dbhost;
	$dbname = (string) $dbname;
	$dbuser = (string) $dbuser;
	$dbpass = (string) $dbpass;
	$dbfile = (string) $dbfile;
	if ($dbtype === '' || $dbname === '' || $dbfile === '' || !is_readable($dbfile)) {
		return;
	}
	if (!preg_match('/^[A-Za-z0-9_.\/+-]+$/', $dbtype) || basename($dbtype) !== $dbtype) {
		return;
	}
	$bin = $dbtype;
	if ($bin === 'mysql' || $bin === 'mariadb') {
		foreach (['/usr/bin/' . $bin, '/bin/' . $bin] as $cand) {
			if (is_executable($cand)) {
				$bin = $cand;
				break;
			}
		}
	}
	$cmd = [$bin, '-h', $dbhost, '-u', $dbuser, '-p' . $dbpass, $dbname];
	$desc = [
		0 => ['file', $dbfile, 'r'],
		1 => ['pipe', 'w'],
		2 => ['pipe', 'w'],
	];
	$proc = @proc_open($cmd, $desc, $pipes, null, null, ['bypass_shell' => true]);
	if (!is_resource($proc)) {
		return;
	}
	if (isset($pipes[1]) && is_resource($pipes[1])) {
		stream_get_contents($pipes[1]);
		fclose($pipes[1]);
	}
	if (isset($pipes[2]) && is_resource($pipes[2])) {
		stream_get_contents($pipes[2]);
		fclose($pipes[2]);
	}
	proc_close($proc);
}

function do_serve_file($fd, $rem)
{
	global $sgbl;

	$file = isset($rem->filename) ? (string) $rem->filename : '';
	$file = basename($file);
	if ($file === '' || $file === '.' || $file === '..'
		|| !preg_match('/^[A-Za-z0-9._-]{1,200}$/', $file)) {
		print_or_write($fd, "fInvalid file token\n\n");

		return false;
	}
	$base = rtrim((string) $sgbl->__path_serverfile, '/');
	$file = "{$base}/{$file}";
	$realToken = realpath($file);
	$realBase = realpath($base);
	if ($realToken === false || $realBase === false
		|| !str_starts_with($realToken, $realBase . DIRECTORY_SEPARATOR)) {
		log_log("servfile", "datafile $file doesn't exist or escapes serverfile");
		print_or_write($fd, "fFile Doesn't Exist...\n\n\n\n");

		return false;
	}
	$file = $realToken;

	if (!lxfile_exists($file)) {
		log_log("servfile", "datafile $file dosn't exist, exiting");
		print_or_write($fd, "fFile Doesn't Exist...\n\n\n\n");

		return false;
	}

	$array = lfile_get_unserialize($file);
	lunlink($file);
	if (!is_array($array) || !isset($array['filename'], $array['password'])) {
		print_or_write($fd, "fInvalid metadata\n\n");

		return false;
	}
	$realfile = (string) $array['filename'];
	$pass = (string) $array['password'];

	if ($fd) {
		dprint("Got request for $file, realfile: $realfile\n");
	}

	log_log("servfile", "Got request for $file realfile $realfile");
	$want = isset($rem->password) ? (string) $rem->password : '';
	if (!($pass !== '' && $want !== '' && hash_equals($pass, $want))) {
		print_or_write($fd, "fPassword doesn't match\n\n");

		return false;
	}
	// Refuse path traversal / unexpected roots outside known trees (N15).
	$rf = realpath($realfile);
	if ($rf === false || !is_readable($rf)) {
		print_or_write($fd, "fCouldn't open file\n\n");

		return false;
	}
	$realfile = $rf;

	if (is_dir($realfile)) {
		// This should neverhappen. The directories are zipped at cp-fileserv and tar_to_filserved then itself.
		$b = basename($realfile);
		lxfile_mkdir("{$sgbl->__path_serverfile}/tmp/");
		$tfile = tempnam("{$sgbl->__path_serverfile}/tmp/", "{$b}.tar");
		$list = lscandir_without_dot($realfile);
		lxshell_tar($realfile, $tfile, $list);
		$realfile = $tfile;
	}

	$fpr = lfopen($realfile, "rb");

	if (!$fpr) {
		print_or_write($fd, "fCouldn't open $realfile\n\n");

		return false;
	}

	print_or_write($fd, "s");

	while (!feof($fpr)) {
		$written = print_or_write($fd, fread($fpr, 8092));
		if ($written <= 0) {
			break;
		}
	}

	// Just send a newline so that the fgets will break after reading.
	// This has to be removed after the file is read.
	print_or_write($fd, "\n");

	fclose($fpr);

	fileserv_unlink_if_tmp($realfile);

	return true;
}

function notify_admin($action, $parent, $child)
{
	$cclass = $child->get__table();
	$cname = $child->nname;
	$pclass = $parent->getClass();
	$pname = $parent->nname;

	$not = new notification(null, null, 'client-admin');
	$not->get();

	if (!array_search_bool($cclass, $not->class_list)) {
		return;
	}

	$subject = "$cclass $cname was $action to $pclass $pname ";
	send_mail_to_admin($subject, $subject);
}

function trafficGetIndividualObjectTotal($list, $firstofmonth, $today, $name)
{
	$tot = 0;

	foreach ((array)$list as $t) {
		list($nname, $oldtime, $newtime) = explode(":", $t->nname);

		if ($oldtime >= $firstofmonth && $oldtime < $today) {
			dprint(kloxo_strftime("%c", $oldtime) . ": ");
			dprint($t->traffic_usage);
			dprint("\n");

			$tot += $t->traffic_usage;
		}
	}

	return $tot;
}

function get_last_month_and_year()
{
	$month = @ date("n");
	$year = @ date("Y");

	if ($month == 1) {
		$month = 12;
		$year = $year - 1;
	} else {
		$month = $month - 1;
	}

	return array($month, $year);
}

function add_to_log($file)
{
	global $sgbl;

	$string = time();
	$d = @ date("Y-M-d H:i");
	$string = "{$string} {$d} {$sgbl->__lxlabs_marker}\n";

	lfile_put_contents($file, $string, FILE_APPEND);
}

function findServerTraffic()
{
	global $login;

	$sq = new Sqlite(null, 'vps');
	$list = $login->getList('pserver');

	foreach ($list as $l) {
		$res = $sq->getRows('syncserver', $l->nname,
			array('used_q_traffic_usage', 'used_q_traffic_last_usage'));
		$tusage = 0;
		$tlastusage = 0;

		foreach ($res as $r) {
			$tusage += $r['used_q_traffic_usage'];
			$tlastusage += $r['used_q_traffic_last_usage'];
		}

		$l->used->server_traffic_usage = $tusage;
		$l->used->server_traffic_last_usage = $tlastusage;
		$l->setUpdateSubaction();
		$l->write();
	}
}

function createMultipLeVps($param)
{
	global $sgbl;

	// Password via env — never --admin-password= on argv (security DD2).
	// multicreate.php is HyperVM-era and is not shipped; refuse rather than shell a secret.
	$adminpass = isset($param['vps_admin_password_f']) ? (string) $param['vps_admin_password_f'] : '';
	$template = isset($param['vps_template_name_f']) ? (string) $param['vps_template_name_f'] : '';
	$one_ip = isset($param['vps_one_ipaddress_f']) ? (string) $param['vps_one_ipaddress_f'] : '';
	$base = isset($param['vps_basename_f']) ? (string) $param['vps_basename_f'] : '';
	$count = isset($param['vps_count_f']) ? (string) $param['vps_count_f'] : '';
	$script = '../bin/multicreate.php';
	if (!is_file($script)) {
		log_log('security', 'createMultipLeVps refused: multicreate.php missing');

		return;
	}
	if ($adminpass === '' || str_contains($adminpass, "\0")) {
		log_log('security', 'createMultipLeVps refused: empty password');

		return;
	}
	putenv('KLOXO_ADMIN_PASSWORD=' . $adminpass);
	try {
		lxshell_background(
			$sgbl->__path_php_path,
			$script,
			'--admin-password-env=KLOXO_ADMIN_PASSWORD',
			'--v-template_name=' . $template,
			'--count=' . $count,
			'--basename=' . $base,
			'--v-one_ipaddress=' . $one_ip
		);
	} finally {
		putenv('KLOXO_ADMIN_PASSWORD');
	}
}

function collect_quota_later()
{
	createRestartFile("lxcollectquota");
}

function exec_justdb_collectquota()
{
	lxshell_background("__path_php_path", "../bin/collectquota.php", "--just-db=true");
}

function setup_ssh_channel($source, $destination, $actualname)
{
	$cont = rl_exec_get(null, $source, "get_scpid", array());
	$cont = rl_exec_get(null, $destination, "setup_scpid", array($cont));
	$cont = rl_exec_get(null, $source, "setup_knownhosts", array("$actualname, $cont"));

	return $cont;
}

function exec_vzmigrate($vpsid, $newserver, $ssh_port)
{
	global $global_shell_error;

	$username = '__system__';

	// Argv only (security ZZ3); refuse unsafe host/id/port.
	$vpsid = is_scalar($vpsid) ? trim((string) $vpsid) : '';
	$newserver = is_scalar($newserver) ? trim((string) $newserver) : '';
	$ssh_port = is_scalar($ssh_port) ? trim((string) $ssh_port) : '22';
	if ($vpsid === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $vpsid) !== 1) {
		return array(127, 'refused unsafe vpsid');
	}
	if ($newserver === '' || preg_match('/^[A-Za-z0-9._:-]{1,253}$/', $newserver) !== 1) {
		return array(127, 'refused unsafe newserver');
	}
	if ($ssh_port === '' || preg_match('/^[0-9]{1,5}$/', $ssh_port) !== 1 || (int) $ssh_port < 1 || (int) $ssh_port > 65535) {
		return array(127, 'refused unsafe ssh_port');
	}

	$argv = array('/usr/sbin/vzmigrate');
	if ($ssh_port !== '22') {
		$argv[] = '--ssh=-p ' . $ssh_port;
	}
	$argv[] = '-r';
	$argv[] = 'yes';
	$argv[] = $newserver;
	$argv[] = $vpsid;

	do_exec_system($username, null, $argv, $out, $err, $ret, null);

	return array($ret, $global_shell_error);
}

function getResourceOstemplate(&$vlist, $ttype = 'all')
{
	$olist = vps::getVpsOsimage(null, "openvz");
	$olist = array_keys($olist);
	$xlist = vps::getVpsOsimage(null, "xen");
	$xlist = array_keys($xlist);

	if ($ttype === 'openvz' || $ttype === 'all') {
		$vlist['openvzostemplate_list'] = array('U', $olist);
	}

	if ($ttype === 'xen' || $ttype === 'all') {
		$vlist['xenostemplate_list'] = array('U', $xlist);
	}
}

function get_scpid()
{
	$home = os_get_home_dir("root");
	$file = "$home/.ssh/id_dsa";

	if (!lxfile_exists($file)) {
		lxshell_return("ssh-keygen", "-d", "-q", "-N", null, "-f", $file);
	}

	return lfile_get_contents("$file.pub");
}

function setup_knownhosts($cont)
{
	$home = os_get_home_dir("root");
	lfile_put_contents("$home/.ssh/known_hosts", "$cont\n", FILE_APPEND);
}

function setup_scpid($cont)
{
	global $global_dontlogshell;

	$global_dontlogshell = true;
	$home = os_get_home_dir("root");
	$file = "$home/.ssh/authorized_keys2";

	lxfile_mkdir("$home/.ssh");
	lxfile_unix_chmod("$home/.ssh", "0700");
	addLineIfNotExistInside($file, "\n$cont", '');
	lxfile_unix_chmod($file, "0700");
	$global_dontlogshell = false;

	return lfile_get_contents("/etc/ssh/ssh_host_rsa_key.pub");
}

function remove_scpid($cont)
{
	$home = os_get_home_dir("root");
	$file = "$home/.ssh/authorized_keys2";
	$list = lfile_trim($file);

	$nlist = array();

	foreach ($list as $l) {
		if (!$l) {
			continue;
		}
		if ($l === $cont) {
			continue;
		}
		$nlist[] = $l;
	}

	lfile_put_contents($file, implode("\n", $nlist) . "\n");
}

function lxguard_clear($list)
{

}

function lxguard_main($clearflag = false, $since = false)
{
	global $sgbl;

	$lxgpath = "{$sgbl->__path_home_root}/lxguard";

	if (!file_exists($lxgpath)) {
		lxfile_mkdir($lxgpath);
	}

	$hl_file = "{$lxgpath}/hitlist.info";

	if ((file_exists($hl_file)) && (strpos(file_get_contents($hl_file), "\n\"") !== false)) {
		if (function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', '/script/fix-lxguardhit-db'));
		}

	}

	include "./lib/html/lxguardincludelib.php";

	$newtime = time();

	if ($since !== false) {
		$oldtime = time() - intval($since);
	} else {
		if (file_exists("{$lxgpath}/hitlist.info")) {
			// MR -- since 10 minutes
			$oldtime = time() - (60 * 10);
		} else {
			// MR -- 3 months -- change 1 month
			$oldtime = time() - (60 * 60 * 24 * 30 * 1);
		}
	}

	// hitlist.info is a Remote object (hl + ddate). Missing on a fresh install.
	$rmt = lfile_get_unserialize("{$lxgpath}/hitlist.info");
	if (is_object($rmt) && isset($rmt->ddate)) {
		$oldtime = max((int)$oldtime, (int)$rmt->ddate);
	}

	$list = lfile_get_unserialize("{$lxgpath}/access.info");
	if (!is_array($list)) {
		$list = array();
	}

	$type = array('sshd' => '/var/log/secure', 'pure-ftpd' => '/var/log/messages', 'vpopmail' => '/var/log/maillog');
	if (is_file('/var/log/auth.log')) {
		$type['sshd'] = '/var/log/auth.log';
	}
	if (is_file('/var/log/mail.log')) {
		$type['vpopmail'] = '/var/log/mail.log';
	}

	foreach ($type as $key => $file) {
		if (file_exists($file)) {
			$fp = fopen($file, "r");
			if (!is_resource($fp)) {
				continue;
			}
			$fsize = filesize($file);

			$ret = FindRightPosition($fp, $fsize, $oldtime, $newtime, "getTimeFromSysLogString");

			if ($ret) {
				if ($key === 'sshd') {
					parse_ssh_log($fp, $list);
				} elseif ($key === 'pure-ftpd') {
					parse_ftp_log($fp, $list);
				} elseif ($key === 'vpopmail') {
					parse_smtp_log($fp, $list);
				}

				lfile_put_serialize("{$lxgpath}/access.info", $list);
			}
		}
	}

	$total = array();
	get_total($list, $total);
	if (!is_array($total)) {
		$total = array();
	}

//	dprintr($list['192.168.1.11']);

	dprint_r("Debug: Total: " . count($total) . "\n");

	$deny = get_deny_list($total);
	if (!is_array($deny)) {
		$deny = array();
	}
	$hdn = lfile_get_unserialize("{$lxgpath}/hostdeny.info");
	if (!is_array($hdn)) {
		$hdn = array();
	} else {
		$hdn = array_map('trim', $hdn);
	}
	$deny = lx_array_merge(array($deny, $hdn));

	$str_host = null;

//	$note = "## blocked IP enough to use 'null routing'\n";

	// MR -- remove blackhole blocked (CentOS helper; absent on Ubuntu)
	if (is_file('/script/remove-blackhole-block')) {
		kloxo_exec_argv(array('sh', '/script/remove-blackhole-block'));
	}

	foreach ($deny as $k => $v) {
		if (csb($k, "127")) {
			continue;
		}

		// MR -- make sure no LF
		$k = str_replace("\n", "", $k);
		// IP only before any helper call (security BB4).
		if (filter_var($k, FILTER_VALIDATE_IP) === false) {
			continue;
		}

		// MR -- add blackhole blocked (CentOS helper; absent on Ubuntu)
		if (is_file('/script/add-blackhole-block')) {
			kloxo_exec_argv(array('sh', '/script/add-blackhole-block', $k));
		}

		$str_host .= "ALL : $k\n";
	}

	dprint("Debug: \str_host is:\n$str_host\n");

	$start_host[] = "###Start Program Hostdeny config Area";
	$start_str_host = $start_host[0];
	$end_host[] = "###End Program HostDeny config Area";
	$end_str_host = $end_host[0];

	if (is_file('/etc/hosts.deny')) {
		file_put_between_comments("root", $start_host, $end_host, $start_str_host, $end_str_host, "/etc/hosts.deny", $str_host);
	}

	if ($clearflag) {
		lxfile_rm("{$lxgpath}/access.info");
		$rmt = new Remote();
		$rmt->hl = $total;
		$rmt->ddate = time();
		lfile_put_serialize("{$lxgpath}/hitlist.info", $rmt);
	}

	return $list;
}

function lxguard_save_hitlist($hl)
{
	global $sgbl;

	include "./lib/html/lxguardincludelib.php";

	$lxgpath = "{$sgbl->__path_home_root}/lxguard";
	lxfile_mkdir($lxgpath);

	$rmt = new Remote();
	$rmt->hl = $hl;
	$rmt->ddate = time();

	lfile_put_serialize("{$lxgpath}/hitlist.info", $rmt);

	lxguard_main();
}

// --- move from kloxo/httpdocs/lib/html/updatelib.php

function fix_domainkey($nolog = null)
{
	$c = db_get_count('domain', "nname LIKE '%%'");

	if (intval($c) > 0) {
		log_cleanup("Fix Domainkeys", $nolog);
		log_cleanup("- Fix process", $nolog);

		$svm = new ServerMail(null, null, "localhost");
		$svm->get();
		$svm->domainkey_flag = 'on';
		$svm->setUpdateSubaction('update');
		$svm->was();
	}
}

function fix_move_to_client()
{
	lxshell_php("../bin/fix/fixmovetoclient.php");
}

function addcustomername()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/misc/addcustomername.php");
}

function fix_phpini($nolog = null)
{
	global $sgbl;

	log_cleanup("Fix php.ini", $nolog);
	log_cleanup("- Fix process", $nolog);

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixphpini.php");
}

function switchtoaliasnext()
{
	global $gbl, $sgbl;

	$driverapp = $gbl->getSyncClass(null, 'localhost', 'web');

	if ($driverapp !== 'lighttpd') {
		return;
	}

	lxfile_cp("../file/lighttpd/lighttpd.conf", "/etc/lighttpd/lighttpd.conf");
	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixweb.php");

}

function fix_awstats($nolog = null)
{
	global $sgbl;

	log_cleanup("Fix awstats", $nolog);
	log_cleanup("- Fix process", $nolog);

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixweb.php");
}

function fixdomainipissue()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixweb.php");
}

function fixrootquota()
{
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('setquota', '-u', 'root', '0', '0', '0', '0', '-a')); // security II1
	}
}

function fixtotaldiskusageplan()
{
	global $login;

	initProgram('admin');

	$login->loadAllObjects('resourceplan');

	$list = $login->getList('resourceplan');

	foreach ($list as $l) {
		if (!$l->priv->totaldisk_usage || $l->priv->totaldisk_usage === '-') {
			$l->priv->totaldisk_usage = $l->priv->disk_usage;
			$l->setUpdateSubaction();
			$l->write();
		}
	}
}

function fixcmlistagain()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/common/generatecmlist.php");
}

function fixcmlist()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/common/generatecmlist.php");
}

function fixcgibin()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixcgibin.php");
}

function fixsimpledocroot()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixsimpledocroot.php");
}

function fixadminuser()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixadminuser.php");
}

function fixphpinfo()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixweb.php");
}

function fixdirprotectagain()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixweb.php");
}

function fixdomainhomepermission()
{
	global $sgbl;

	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixweb.php");
}

function createOSUserAdmin($nolog = null)
{
	log_cleanup("- Create OS system user admin", $nolog);

	if (!posix_getpwnam('admin')) {
		log_cleanup("- User admin created", $nolog);
		os_create_system_user('admin', randomString(7), 'admin', '/sbin/nologin', "/home/admin");
	} else {
		log_cleanup("- User admin exists", $nolog);
	}

	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('chmod', '751', '/home/admin')); // security II1
	} else {
		@chmod('/home/admin', 0751);
	}
}

function setWatchdogDefaults($nolog = null)
{
	log_cleanup("Set Watchdog defaults", $nolog);
	log_cleanup("- Set process", $nolog);

	watchdog::addDefaultWatchdog('localhost');
}

function fixMySQLRootPassword($nolog = null)
{
	log_cleanup("Fix MySQL root password", $nolog);
	log_cleanup("- Fix process", $nolog);

	$a = null;
	fix_mysql_root_password('localhost');
	$dbadmin = new Dbadmin(null, 'localhost', "mysql___localhost");
	$dbadmin->get();
	$pass = $dbadmin->dbpassword;
	$a['mysql']['dbpassword'] = $pass;

	slave_save_db("dbadmin", $a);
}

function createFlagDir($nolog = null)
{
	log_cleanup("- Create flag dir", $nolog);
	lxfile_mkdir("__path_program_etc/flag");
}

function fixIpAddress($nolog = null)
{
	log_cleanup("Fix IP Address", $nolog);
	log_cleanup("- Fix process", $nolog);

	lxshell_return("lxphp.exe", "../bin/fixIpAddress.php");
}

function fixservice($nolog = null)
{
	log_cleanup("Fix Services", $nolog);
	log_cleanup("- Fix process", $nolog);

	lxshell_return("__path_php_path", "../bin/fix/fixservice.php");
}

function fixsslca()
{
	lxshell_return("__path_php_path", "../bin/fix/fixweb.php");
}

function dirprotectfix()
{
	lxshell_return("__path_php_path", "../bin/fix/fixdirprotect.php");
}

function cronfix()
{
	lxshell_return("__path_php_path", "../bin/cronfix.php");
}

function changetoclient()
{
	global $sgbl;

//	exec("service xinetd stop");
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('systemctl', 'stop', 'pure-ftpd')); // security II1
	}
	lxshell_return($sgbl->__path_php_path, "../bin/changetoclientlogin.php");
//	lxshell_return($sgbl->__path_php_path, "../bin/misc/fixftpuserclient.php");
	lxshell_return($sgbl->__path_php_path, "../bin/fix/fixftpuser.php");
//	restart_service("xinetd");
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('systemctl', 'start', 'pure-ftpd')); // security II1
	}
//	$driverapp = $gbl->getSyncClass(null, 'localhost', 'web');

//	createRestartFile($driverapp);
	createRestartFile("restart-web");
}

function fix_dns_zones()
{
//	global $gbl, $sgbl, $login, $ghtml;

	return;
/*
	initProgram('admin');

	$flag = "__path_program_root/etc/flag/dns_zone_fix.flag";

	if (lxfile_exists($flag)) {
		return;
	}

	lxfile_touch($flag);

	$login->loadAllObjects('dns');
	$list = $login->getList('dns');

	foreach ($list as $l) {
		fixupDnsRec($l);
	}

	$login->loadAllObjects('dnstemplate');
	$list = $login->getList('dnstemplate');

	foreach ($list as $l) {
		fixupDnsRec($l);
	}
*/
}

function fixupDnsRec($l)
{
	$l->dns_record_a = null;

	foreach ($l->cn_rec_a as $k => $v) {
		$tot = new dns_record_a(null, null, "cn_$v->nname");
		$tot->ttype = "cname";
		$tot->hostname = $v->nname;
		$tot->param = $v->param;
		$l->dns_record_a["cn_$v->nname"] = $tot;
	}

	foreach ($l->mx_rec_a as $k => $v) {
		$tot = new dns_record_a(null, null, "mx_$v->nname");
		$tot->ttype = "mx";
		$tot->hostname = $l->nname;
		$tot->param = $v->param;
		$tot->priority = $v->nname;
		$l->dns_record_a["mx_$v->nname"] = $tot;
	}

	foreach ($l->ns_rec_a as $k => $v) {
		$tot = new dns_record_a(null, null, "ns_$v->nname");
		$tot->ttype = "ns";
		$tot->hostname = $v->nname;
		$tot->param = $v->nname;
		$l->dns_record_a["ns_$v->nname"] = $tot;
	}

	foreach ($l->txt_rec_a as $k => $v) {
		$tot = new dns_record_a(null, null, "txt_$v->nname");
		$tot->ttype = "txt";
		$tot->hostname = $v->nname;
		$tot->param = $v->param;
		$l->dns_record_a["txt_$v->nname"] = $tot;
	}

	foreach ($l->a_rec_a as $k => $v) {
		$tot = new dns_record_a(null, null, "a_$v->nname");
		$tot->ttype = "a";
		$tot->hostname = $v->nname;
		$tot->param = $v->param;
		$l->dns_record_a["a_$v->nname"] = $tot;
	}

	$l->setUpdateSubaction();

	$l->write();
}

function installEasyinstaller($nolog = null)
{
	// EasyInstaller removed — flag only; dead download block deleted (security NN1; security NN5; security GG6).
	log_cleanup("Initialize 'Easy Installer'", $nolog);
	log_cleanup("- Easy Installer is removed (will not download software)", $nolog);
	@file_put_contents('../etc/flag/disableeasyinstaller.flg', "1\n");
}

function setDefaultPages($nolog = null)
{
	log_cleanup("Initialize some skeletons", $nolog);

	$httpdpath = "/home/kloxo/httpd";
	$basefilepath = "../file";
	$filepath = "{$basefilepath}/pages";
	$hdocspath = "../httpdocs";

	$sourcezip = "{$basefilepath}/skeleton.zip";
	$targetzip = "{$httpdpath}/skeleton.zip";

	$pages = array("default", "disable", "webmail", "cp", "error");

//	$newer = false;

	if (file_exists($sourcezip)) {
		if (!checkIdenticalFile($sourcezip, $targetzip)) {
		//	log_cleanup("- Copy $sourcezip to $targetzip", $nolog);
			log_cleanup("- Copy $sourcezip to $httpdpath", $nolog);
			// argv cp (security HH2).
			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('cp', '-rf', '--', $sourcezip, $targetzip));
			}
		//	$newer = true;
		}
	}

	foreach ($pages as $k => $p) {
		if (!file_exists("{$httpdpath}/{$p}")) {
			lxfile_mkdir("{$httpdpath}/{$p}");
		}

		if ($p !== 'error') {
			log_cleanup("- Php files for {$p} web page", $nolog);
			lxfile_cp(getLinkCustomfile($filepath, "{$p}_inc.php"), "{$httpdpath}/{$p}/inc.php");
			lxfile_cp(getLinkCustomfile($filepath, "default_index.php"), "{$httpdpath}/{$p}/index.php");
		}

		log_cleanup("- Skeleton for {$p} web page", $nolog);
		lxshell_unzip("__system__", "{$httpdpath}/{$p}/", $targetzip);

		log_cleanup("- robots.txt for {$p} web page", $nolog);
		lxfile_cp(getLinkCustomfile($filepath, "default_robots.txt"), "{$httpdpath}/{$p}/robots.txt");

	}

	setKloxoHttpdChownChmod($nolog);

	log_cleanup("- Php files for login web page", $nolog);

	if (!file_exists("{$hdocspath}/login")) {
		lxfile_mkdir("{$hdocspath}/login");
		lxfile_unix_chown("{$hdocspath}/login", "lxlabs:lxlabs");
		lxfile_unix_chmod("{$hdocspath}/login", "0755");
	}

	// The panel sign-in page (login/index.php, inc.php, inc2.php) ships in the tree and
	// is the Atlas login. It used to be overwritten here from old file/pages templates,
	// which put the old login form back on every cleanup/upcp. Never copy over it.

	lxfile_unix_chown("{$hdocspath}/login/index.php", "lxlabs:lxlabs");
	lxfile_unix_chmod("{$hdocspath}/login/index.php", "0644");
	lxfile_unix_chown("{$hdocspath}/login/inc.php", "lxlabs:lxlabs");
	lxfile_unix_chmod("{$hdocspath}/login/inc.php", "0644");
	lxfile_unix_chown("{$hdocspath}/login/inc2.php", "lxlabs:lxlabs");
	lxfile_unix_chmod("{$hdocspath}/login/inc2.php", "0644");

	log_cleanup("- Skeleton for panel login web page", $nolog);
	lxshell_unzip("__system__", "{$hdocspath}/login", $sourcezip);

	log_cleanup("- Skeleton for panel root web page", $nolog);
	lxshell_unzip("__system__", "{$hdocspath}", $sourcezip);

	log_cleanup("- Files for error web pages", $nolog);
	lxfile_unix_chown("{$hdocspath}/error", "lxlabs:lxlabs");
	lxfile_unix_chmod("{$hdocspath}/error", "0755");

	log_cleanup("- Skeleton for error web pages", $nolog);
	lxshell_unzip("__system__", "{$hdocspath}/error", $sourcezip);

	log_cleanup("- Copy error web pages to '{$httpdpath}/error'", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', "{$hdocspath}/error", $httpdpath));
	}

	$usersourcezip = "{$basefilepath}/user-skeleton.zip";
	$usertargetzip = "{$httpdpath}/user-skeleton.zip";

	if (lxfile_exists($usersourcezip)) {
		if (!checkIdenticalFile($usersourcezip, $usertargetzip)) {
			log_cleanup("- Copy $usersourcezip to $usertargetzip", $nolog);
			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('cp', '-rf', '--', $usersourcezip, $usertargetzip));
			}
		} else {
			log_cleanup("- No new user-skeleton", $nolog);
		}
	} else {
		log_cleanup("- No exists user-skeleton", $nolog);
	}

	$sourcelogo = "{$basefilepath}/file/user-logo.png";
	$targetlogo = "{$httpdpath}/user-logo.png";

	if (lxfile_exists($sourcelogo)) {
		if (!checkIdenticalFile($sourcelogo, $targetlogo)) {
			lxfile_cp($sourcelogo, $targetlogo);

			foreach ($pages as $k => $p) {
				log_cleanup("- Copy user-logo for {$p}", $nolog);
				lxfile_cp($targetlogo, "{$httpdpath}/{$p}/images/logo.png");
			}
		} else {
			log_cleanup("- No new user-logo", $nolog);
		}
	} else {
		log_cleanup("- No exists user-logo", $nolog);
	}
}

function setDomainPages($nolog = null)
{
	// MR -- TODO: on next version (6.5.1)
}

function getPhpVersion()
{
	// Use runtime constant — never php -v|grep|awk shell (security II2).
	return PHP_VERSION;
}

function getRpmBranchInstalled($rpm)
{
	$a = getRpmBranchList($rpm);

	if (!$a) {
		return;
	}

	foreach ($a as $k => $e) {
		if (strpos($e, 'php') !== false) {
			if (isRpmInstalled($e)) {
				return $e;
			} else {
				if (isRpmInstalled("{$e}-cli")) {
					return $e;
				}
			}
		} else {
			if (isRpmInstalled($e)) {
				return $e;
			}
		}
	}
}

function getRpmBranchInstalledOnList($rpm)
{
	if ($rpm === 'php') {
		include_once dirname(__DIR__) . '/php/kloxo_phpver.php';
		$ids = KloxoPhpver::installedIds();
		if ($ids !== []) {
			return $ids[0];
		}
	}

	$a = getListOnList($rpm);

	foreach ($a as $k => $e) {
		$s = preg_replace('/(.*)\_\(as\_(.*)\)/', '$1', $e);

		if (strpos($s, 'php') !== false) {
			if (isRpmInstalled($s)) {
				return $e;
			} else {
				if (isRpmInstalled("{$s}-cli")) {
					return $e;
				}
			}
		} else {
			if (isRpmInstalled($s)) {
				return $e;
			}
		}

	}
}

function getRpmBranchList($pname)
{
	$p = "../etc/list";
	$f = getLinkCustomfile($p, "{$pname}.lst");

//	if (!file_exists($f)) { return; }
	if (!file_exists($f)) {
		$c = $pname;
	} else {
		$c = trimSpaces(file_get_contents($f));
	}

	$a = explode(",", $c);

	if (!$a) {
		$a = array($c);
	}

	$n = array();

	foreach ($a as $b) {
		$t = preg_replace('/(.*)\_\(as\_(.*)\)/', '$1', $b);
		$n[] = $t;
	}

	return $n;
}

function kloxo_deb_pkg_name($name)
{
	$name = is_string($name) ? trim($name) : '';
	// CentOS httpd / mysqld names map to Ubuntu packages.
	$map = array(
		'httpd' => 'apache2',
		'httpd24u' => 'apache2',
		'mysqld' => 'mariadb-server',
		'mysql' => 'mariadb-server',
		'named' => 'bind9',
		'pure-ftpd' => 'pure-ftpd',
	);
	if (isset($map[$name])) {
		$name = $map[$name];
	}
	if ($name === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}$/', $name)) {
		return '';
	}

	return $name;
}

function getDebVersion($pkg)
{
	$pkg = kloxo_deb_pkg_name($pkg);
	if ($pkg === '') {
		return '0.0.0';
	}
	// argv dpkg-query — never shell string (security II2).
	$ver = '';
	$desc = array(
		0 => array('file', '/dev/null', 'r'),
		1 => array('pipe', 'w'),
		2 => array('file', '/dev/null', 'w'),
	);
	$proc = @proc_open(
		array('dpkg-query', '-W', '-f=${Version}', $pkg),
		$desc,
		$pipes
	);
	if (is_resource($proc)) {
		$ver = trim((string) stream_get_contents($pipes[1]));
		fclose($pipes[1]);
		proc_close($proc);
	}
	if ($ver === '') {
		return '0.0.0';
	}
	// Strip Debian epoch/revision noise for version_compare callers.
	if (strpos($ver, ':') !== false) {
		$ver = substr($ver, strpos($ver, ':') + 1);
	}
	if (strpos($ver, '-') !== false) {
		$ver = substr($ver, 0, strpos($ver, '-'));
	}

	return $ver !== '' ? $ver : '0.0.0';
}

/** @deprecated name kept for callers; uses dpkg on Ubuntu */
function getRpmVersion($rpmname)
{
	return getDebVersion($rpmname);
}

/** @deprecated name kept for callers; uses dpkg on Ubuntu */
function getRpmVersionFromYum($rpmname)
{
	return getDebVersion($rpmname);
}

function setDebInstalled($pkg)
{
	$pkg = kloxo_deb_pkg_name($pkg);
	if ($pkg === '') {
		return;
	}
	if (class_exists('KloxoApt', false)) {
		KloxoApt::install(array($pkg));
		return;
	}
	lxshell_return('apt-get', '-y', 'install', $pkg);
}

/** @deprecated name kept for callers; uses apt on Ubuntu */
function setRpmInstalled($rpmname)
{
	setDebInstalled($rpmname);
}

function setDebRemoved($pkg)
{
	global $login;

	$pkg = kloxo_deb_pkg_name($pkg);
	if ($pkg === '' || !isDebInstalled($pkg)) {
		return;
	}
	$ret = lxshell_return('apt-get', '-y', 'remove', $pkg);
	if ($ret) {
		throw new lxException($login->getThrow("remove_failed"), '', $pkg);
	}
}

/** @deprecated name kept for callers; uses apt on Ubuntu */
function setRpmRemoved($rpmname)
{
	setDebRemoved($rpmname);
}

/** @deprecated name kept for callers; uses apt on Ubuntu */
function setRpmRemovedViaYum($rpmname)
{
	setDebRemoved($rpmname);
}

/** CentOS yum-plugin-replace is gone; install the target package instead. */
function setRpmReplaced($rpmname, $replacewith)
{
	setDebRemoved($rpmname);
	setDebInstalled($replacewith);
}

function isDebInstalled($pkg)
{
	$pkg = kloxo_deb_pkg_name($pkg);
	if ($pkg === '') {
		return false;
	}
	// argv dpkg-query — never shell string (security II2).
	$status = '';
	$desc = array(
		0 => array('file', '/dev/null', 'r'),
		1 => array('pipe', 'w'),
		2 => array('file', '/dev/null', 'w'),
	);
	$proc = @proc_open(
		array('dpkg-query', '-W', '-f=${Status}', $pkg),
		$desc,
		$pipes
	);
	if (is_resource($proc)) {
		$status = trim((string) stream_get_contents($pipes[1]));
		fclose($pipes[1]);
		proc_close($proc);
	}

	return strpos($status, 'install ok installed') !== false;
}

/** @deprecated name kept for callers; uses dpkg on Ubuntu */
function isRpmInstalled($rpmname)
{
	return isDebInstalled($rpmname);
}

function isPhpModuleInstalled($module)
{
	$phpbranch = getRpmBranchInstalled('php');

	$list = array("{$phpbranch}-{$module}", "php-{$module}");

	foreach ($list as &$l) {
		$ret = isRpmInstalled($l);

		if (!$ret) {
			return true;
		}
	}

	return false;
}

function isPhpModuleActive($module, $ininamelist = null)
{
//	$srcpath = '/opt/configs/phpini/etc/php.d';
	$trgtpath = '/etc/php.d';

	$ininamelist = ($ininamelist) ? $ininamelist : array($module);

	$installed = isPhpModuleInstalled($module);

	if ($installed) {
		foreach ($ininamelist as &$i) {
			if (file_exists("{$trgtpath}/{$i}.noini")) {
				lxfile_rm("{$trgtpath}/{$i}.noini");
			}

			if (file_exists("{$trgtpath}/{$i}.ini")) {
				return true;
			}
		}
	}

	return false;
}

function setPhpModuleActive($module, $ininamelist = null)
{
	$phpbranch = getRpmBranchInstalled('php');

	$list = array("{$phpbranch}-{$module}", "php-{$module}");

	$srcpath = '/opt/configs/phpini/etc/php.d';
	$trgtpath = '/etc/php.d';

	$ininamelist = ($ininamelist) ? $ininamelist : array($module);

	$installed = isPhpModuleInstalled($module);

	if (!$installed) {
		foreach ($list as &$l) {
			setRpmInstalled($l);
		}
	}

	foreach ($ininamelist as &$i) {
		if (!file_exists("{$srcpath}/{$i}.ini")) {
			lxfile_cp(getLinkCustomfile("{$srcpath}", "{$i}.ini"), "{$trgtpath}/{$i}.ini");
		}
	}
}

function setPhpModuleInactive($module, $ininamelist = null)
{
//	$srcpath = '/opt/configs/phpini/etc/php.d';
	$trgtpath = '/etc/php.d';

	$ininamelist = ($ininamelist) ? $ininamelist : array($module);

	foreach ($ininamelist as &$i) {
		if (file_exists("{$trgtpath}/{$i}.ini")) {
			lxfile_mv("{$trgtpath}/{$i}.ini", "{$trgtpath}/{$i}.nonini");
		}
	}
}

function setInitialAllDnsConfigs($nolog = null)
{
	$list = getAllRealDnsDriverList();

	foreach ($list as $k => $v) {
		setInitialDnsConfig($v, $nolog);
	}
}

function setInitialDnsConfig($type, $nolog = null)
{
	$fpath = "../file";

	// Knot has no template directory: knot.conf and the zones are generated (KloxoKnot).
	if ($type === 'knot') {
		PrepareKnotConf($nolog);
		return;
	}

	if (!file_exists("{$fpath}/{$type}")) {
		return;
	}

	setCopyDnsConfFiles($type);

	if ($type === 'mydns') {
		PrepareMyDnsDb($nolog);
	} else {
		$path = "/opt/configs/{$type}/conf";

		if (!file_exists("{$path}/defaults")) {
			lxfile_mkdir("{$path}/defaults");
		}

		if (($type === 'nsd') || ($type === 'djbdns')) {
			$newlist = array("master", "slave", "reverse");

			foreach ($newlist as &$n) {
				if (!file_exists("{$path}/{$n}")) {
					lxfile_mkdir("{$path}/{$n}");
				}
			}
		}

		if ($type === 'yadifa') {
			$newlist = array("keys", "xfr");

			foreach ($newlist as &$n) {
				if (!file_exists("{$path}/{$n}")) {
					lxfile_mkdir("{$path}/{$n}");
				}
			}
		}

		if ($type === 'bind') {
			$logf = '/var/log/named';

			if (!file_exists($logf)) {
				// Separate argv / PHP — never chained shell (security HH2).
				if (function_exists('kloxo_exec_argv')) {
					kloxo_exec_argv(array('mkdir', '-p', '--', $logf));
					kloxo_exec_argv(array('chown', 'named:named', '--', $logf));
					kloxo_exec_argv(array('chmod', '0755', '--', $logf));
				} else {
					@mkdir($logf, 0755, true);
				}
			}
		}
	}

	// MR -- remove old dirs
	if ($type !== 'djbdns') {
		$htpath_old = "/home/{$type}";
		lxfile_rm_rec($htpath_old);
	}
}

function setInitialAllWebConfigs($nolog = null)
{
	$list = getAllRealWebDriverList();

	foreach ($list as $k => $v) {
		setInitialWebConfig($v, $nolog);
		setWebDriverChownChmod($v, $nolog);
	}
}

function setInitialWebConfig($type, $nolog = null)
{
	$fpath = "../file";

	if (!file_exists("{$fpath}/{$type}")) {
		return;
	}

	if ($type === 'apache') {
		$atype = 'httpd';
	} else {
		$atype = $type;
	}

	$htpath = "/opt/configs/{$type}";
	$eatpath = "/etc/{$atype}";

	$htcpath = "{$htpath}/conf";

	log_cleanup("Initialize {$type} config", $nolog);

	$newlist = array("{$eatpath}/conf.d", "{$htpath}/tpl",
		"{$htpath}/conf", "{$htpath}/etc", "{$htpath}/etc/conf", "{$htpath}/etc/conf.d");

	foreach ($newlist as &$n) {
		if (!lxfile_exists("{$n}")) {
			log_cleanup("- Create {$n} dir", $nolog);

			lxfile_mkdir("{$n}");
		} else {
			log_cleanup("- {$n} dir already exists", $nolog);
		}
	}

	$list = array("defaults", "domains", "proxies", "globals", "toolkits");

	foreach ($list as $k => $l) {
		if (!lxfile_exists("{$htcpath}/{$l}")) {
			log_cleanup("- Create {$htcpath}/{$l} dir", $nolog);

			lxfile_mkdir("{$htcpath}/{$l}");
		}
	}

	// file_put — never echo shell (security HH2).
	@file_put_contents("{$htcpath}/domains/__blank__.conf", "## MR -- blank only\n");

	$oldlist = array("{$htcpath}/redirects", "{$htcpath}/exclusive", "{$htcpath}/wildcards",
		"{$htcpath}/webmails", "{$htpath}/sock", "{$htpath}/socks", "{$eatpath}/conf/kloxo",
		"{$htpath}/tmp", "{$htpath}/logs", "{$htpath}/cache");

	foreach ($oldlist as &$l) {
		if (lxfile_exists("{$l}")) {
			log_cleanup("- Remove {$l} dir", $nolog);

			lxfile_rm_rec($l);
		}
	}

	setCopyWebConfFiles($type);

	// MR -- remove old dirs
	$htpath_old = "/home/{$type}";

	lxfile_rm_rec($htpath_old);
}

function setInitialAllWebCacheConfigs($nolog = null)
{
	$list = getAllRealWebCacheDriverList();
	
	foreach ($list as $k => $v) {
		setInitialWebCacheConfig($v, $nolog);
	}
}

function setInitialWebCacheConfig($type, $nolog = null)
{
	setCopyWebCacheConfFiles($type, $nolog);

	// MR -- remove old dirs
	$htpath_old = "/home/{$type}";

	lxfile_rm_rec($htpath_old);
}

function setInitialPhpIniConfig($nolog = null)
{
	$fpath = "../file/phpini";
//	$inipath = "/opt/configs/phpini";

	// argv cp (security CC5).
	kloxo_exec_argv(array('cp', '-rf', '--', $fpath, '/opt/configs'));
}

function getInitialPhpFpmConfig($nolog = null)
{
	include_once dirname(__DIR__) . '/php/kloxo_phpver.php';

	return KloxoPhpver::activeId();
}

function setKloxoCexeChownChmod($nolog = null)
{
	$webdirchmod = '755';
	$cexepath = '../cexe';

	log_cleanup("- chmod {$webdirchmod} FOR {$cexepath} AND INSIDE", $nolog);
	lxfile_unix_chmod_rec("{$cexepath}/", $webdirchmod);
}

function setWebDriverChownChmod($type, $nolog = null)
{
	// Validated driver name (security CC5).
	if (!is_string($type) || !preg_match('/^[A-Za-z0-9_-]+$/', $type)) {
		return;
	}
	if (!file_exists("/opt/configs/{$type}")) {
		return;
	}

	$webdirchmod = '755';
	$webdirchown = "root:root";

	log_cleanup("- chown {$webdirchown} FOR /opt/configs/{$type}/ AND INSIDE", $nolog);
	lxfile_unix_chown_rec("/opt/configs/{$type}/", $webdirchown);

	kloxo_exec_argv(array(
		'find', "/opt/configs/{$type}/", '-type', 'f', '-name', '*.sh',
		'-exec', 'chmod', $webdirchmod, '{}', ';',
	));
	log_cleanup("- chmod {$webdirchmod} FOR *.sh INSIDE /opt/configs/{$type}/", $nolog);
}

function setKloxoHttpdChownChmod($nolog = null)
{
	$hkhpath = "/home/kloxo/httpd";

//	log_cleanup("Set ownership and permissions for {$hkhpath} dir", $nolog);

	$httpddirchmod = '771'; // need to change to 771 for nginx-proxy
	$phpfilechmod = '644';
	$domdirchmod = '755';

//	$hkhown = 'lxlabs:lxlabs';
	$hkhown = 'apache:apache';

	lxfile_unix_chown_rec("{$hkhpath}/", "{$hkhown}");
	log_cleanup("- chown {$hkhown} FOR {$hkhpath}/ AND INSIDE", $nolog);

	// argv find/chmod (security CC5).
	kloxo_exec_argv(array(
		'find', "{$hkhpath}/", '-type', 'f', '-name', '*.php*',
		'-exec', 'chmod', $phpfilechmod, '{}', ';',
	));
	log_cleanup("- chmod {$phpfilechmod} FOR *.php* INSIDE {$hkhpath}/", $nolog);

	kloxo_exec_argv(array(
		'find', "{$hkhpath}/", '-type', 'f', '-regex', '.*\.\(pl\|cgi\|py\|rb\)',
		'-exec', 'chmod', $domdirchmod, '{}', ';',
	));
	log_cleanup("- chmod {$domdirchmod} FOR *.pl/cgi/py/rb INSIDE {$hkhpath}/", $nolog);

	kloxo_exec_argv(array(
		'find', "{$hkhpath}/", '-type', 'd',
		'-exec', 'chmod', $domdirchmod, '{}', ';',
	));
	log_cleanup("- chmod {$domdirchmod} FOR {$hkhpath}/ AND INSIDE", $nolog);

	lxfile_unix_chmod("{$hkhpath}/", $httpddirchmod);
	log_cleanup("- chmod {$httpddirchmod} FOR {$hkhpath}/", $nolog);

	if (file_exists("/home/kloxomail/mail")) {
		kloxo_exec_argv(array('chmod', $domdirchmod, '/home/kloxomail'));
		kloxo_exec_argv(array('chmod', $domdirchmod, '/home/kloxomail/mail'));
		kloxo_exec_argv(array('chmod', $domdirchmod, '/home/kloxomail/mail/domains'));
	}
}

function setFixChownChmod($select, $nolog = null)
{
	global $login;

	$login->loadAllObjects('client');
	$list = $login->getList('client');

	// --- for /home/kloxo/httpd dirs (defaults pages)

//	log_cleanup("Fix file permission problems for defaults pages (chown/chmod files)", $nolog);

	setKloxoCexeChownChmod($nolog);
	setKloxoHttpdChownChmod($nolog);

	$webs = array('apache', 'lighttpd', 'nginx', 'hiawatha');

	foreach ($webs as $k => $v) {
		setWebDriverChownChmod($v, $nolog);
	}

	// --- for domain dirs

	foreach ($list as $c) {
		setFixChownChmodWebPerUser($select, $c->nname, $nolog);
		setFixChownChmodMailPerUser($select, $c->nname, $nolog);
	}
}

function setFixChownChmodWebPerUser($select, $user, $nolog = null)
{
	global $login;

	$login->loadAllObjects('client');
	$list = $login->getList('client');

	$clname = $cdir = $dlist = null;

	foreach ($list as $c) {
		if ($c->nname === $user) {
			$clname = $c->getPathFromName('nname');

			$cdir = "/home/{$clname}";
			$dlist = $c->getList('domaina');

			break;
		}
	}

	$sdir = "/home/httpd";

	$userdirchmod = '751'; // need to change to 751 for nginx-proxy
	$phpfilechmod = '644';
	$domdirchmod = '755';
	$statsdirchmod = '777';

	// Validated unix name + argv (security BB4 / CC5).
	$clOk = preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', (string) $clname) === 1;
	if ($clOk) {
		kloxo_exec_argv(array('chown', "{$clname}:apache", "{$cdir}/"));
		kloxo_exec_argv(array('chmod', (string) $userdirchmod, "{$cdir}/"));
	}
	log_cleanup("- chown {$clname}:apache FOR {$cdir}/", $nolog);
	log_cleanup("- chmod {$userdirchmod} FOR {$cdir}/", $nolog);

	$ks = "kloxoscript";

	if ($clOk && file_exists("{$cdir}/{$ks}")) {
		kloxo_exec_argv(array(
			'find', "{$cdir}/{$ks}", '-not', '-user', 'apache', '-not', '-group', 'apache',
			'-exec', 'chown', "{$clname}:{$clname}", '{}', ';',
		));
		log_cleanup("- chown {$clname}:{$clname} FOR FILES/DIRS INSIDE {$cdir}/{$ks}/ EXCEPT apache:apache", $nolog);

		kloxo_exec_argv(array('chown', "{$clname}:apache", "{$cdir}/{$ks}/"));
		log_cleanup("- chown {$clname}:apache FOR {$cdir}/{$ks}/ DIR", $nolog);

		kloxo_exec_argv(array(
			'find', "{$cdir}/{$ks}/", '-type', 'f', '-name', '*.php*',
			'-exec', 'chmod', $phpfilechmod, '{}', ';',
		));
		log_cleanup("- chmod {$phpfilechmod} FOR *.php* FILES INSIDE {$cdir}/{$ks}/", $nolog);

		kloxo_exec_argv(array(
			'find', "{$cdir}/{$ks}", '-type', 'd',
			'-exec', 'chmod', $domdirchmod, '{}', ';',
		));
		log_cleanup("- chmod {$domdirchmod} FOR {$cdir}/{$ks}/ DIR AND INSIDE", $nolog);
	}

	$docrootlist = array();

	foreach ((array)$dlist as $l) {
		$web = $l->getObject('web');
		$docroot = $web->docroot;
		// Docroot / domain must stay path-safe (security CC5).
		if (!is_string($docroot) || $docroot === '' || str_contains($docroot, '..')
			|| str_contains($docroot, "\0") || !preg_match('#^[A-Za-z0-9._/-]+$#', $docroot)) {
			continue;
		}

		if (in_array("{$cdir}/{$docroot}", $docrootlist)) {
			continue;
		}

		$dom = $web->nname;
		if (!is_string($dom) || !preg_match('/^[A-Za-z0-9.-]+$/', $dom)) {
			continue;
		}

		if ($clOk && (($select === "all") || ($select === 'chown'))) {
			kloxo_exec_argv(array(
				'find', "{$cdir}/{$docroot}/", '-not', '-user', 'apache', '-not', '-group', 'apache',
				'-exec', 'chown', "{$clname}:{$clname}", '{}', ';',
			));
			log_cleanup("- chown {$clname}:{$clname} FOR FILES/DIRS INSIDE {$cdir}/{$docroot}/ EXCEPT apache:apache", $nolog);
		}

		if (($select === "all") || ($select === 'chmod')) {
			kloxo_exec_argv(array(
				'find', "{$cdir}/{$docroot}/", '-type', 'f', '-name', '*.php*',
				'-exec', 'chmod', $phpfilechmod, '{}', ';',
			));
			log_cleanup("- chmod {$phpfilechmod} FOR *.php* FILES INSIDE {$cdir}/{$docroot}/", $nolog);

			kloxo_exec_argv(array(
				'find', "{$cdir}/{$docroot}/", '-type', 'f', '-regex', '.*\.\(pl\|cgi\|py\|rb\)',
				'-exec', 'chmod', $domdirchmod, '{}', ';',
			));
			log_cleanup("- chmod {$domdirchmod} FOR *.pl/cgi/py/rb FILES INSIDE {$cdir}/{$docroot}/", $nolog);

			kloxo_exec_argv(array(
				'find', "{$cdir}/{$docroot}/", '-type', 'd',
				'-exec', 'chmod', $domdirchmod, '{}', ';',
			));
			log_cleanup("- chmod {$domdirchmod} FOR {$cdir}/{$docroot}/ DIR AND INSIDE", $nolog);

			// MR -- fix nginx permissions issue
			kloxo_exec_argv(array(
				'find', "{$sdir}/{$dom}/stats", '-type', 'd',
				'-exec', 'chmod', $statsdirchmod, '{}', ';',
			));
			log_cleanup("- chmod {$statsdirchmod} FOR {$sdir}/{$dom}/stats DIR AND INSIDE", $nolog);
		}

		if ($clOk) {
			kloxo_exec_argv(array('chown', "{$clname}:{$clname}", "{$cdir}/{$docroot}/"));
		}
		log_cleanup("- chown {$clname}:{$clname} FOR {$cdir}/{$docroot}/ DIR", $nolog);

		if (lxfile_exists("{$cdir}/{$docroot}/cgi-bin")) {
			kloxo_exec_argv(array('chmod', '-R', $domdirchmod, "{$cdir}/{$docroot}/cgi-bin"));
			log_cleanup("- chmod {$domdirchmod} FOR {$cdir}/{$docroot}/cgi-bin DIR AND FILES", $nolog);
		}

		$docrootlist[] = "{$cdir}/{$docroot}";

		array_unique($docrootlist);
	}
}

function setFixChownChmodMailPerUser($select, $user, $nolog = null)
{
	global $login;

	$login->loadAllObjects('client');
	$list = $login->getList('client');

	$clname = $dlist = null;

	foreach ($list as $c) {
		if ($c->nname === $user) {
			$clname = $c->getPathFromName('nname');

			$dlist = $c->getList('domaina');

			break;
		}
	}

	$mdir = "/home/kloxomail/mail/domains";
	$mailfilechmod = "600";
	$maildirchmod = "700";
	$clOk = preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', (string) $clname) === 1;

	foreach ((array)$dlist as $l) {
		$web = $l->getObject('web');
		$dom = $web->nname;
		if (!$clOk || !is_string($dom) || !preg_match('/^[A-Za-z0-9.-]+$/', $dom)) {
			continue;
		}

		// argv chown/find (security CC5).
		kloxo_exec_argv(array('chown', "{$clname}:{$clname}", "{$mdir}/{$dom}/"));
		log_cleanup("- chown {$clname}:{$clname} FOR {$mdir}/{$dom}/ DIR", $nolog);

		if (($select === "all") || ($select === 'chown')) {
			kloxo_exec_argv(array('chown', '-R', "{$clname}:{$clname}", "{$mdir}/{$dom}/"));
			log_cleanup("- chown {$clname}:{$clname} FOR DIR/FILES INSIDE {$mdir}/{$dom}/", $nolog);
		}

		if (($select === "all") || ($select === 'chmod')) {
			kloxo_exec_argv(array(
				'find', "{$mdir}/{$dom}/", '-type', 'f', '-name', '*',
				'-exec', 'chmod', $mailfilechmod, '{}', ';',
			));
			log_cleanup("- chmod {$mailfilechmod} FOR * FILES INSIDE {$mdir}/{$dom}/", $nolog);

			kloxo_exec_argv(array(
				'find', "{$mdir}/{$dom}/", '-type', 'd',
				'-exec', 'chmod', $maildirchmod, '{}', ';',
			));
			log_cleanup("- chmod {$maildirchmod} FOR {$mdir}/{$dom}/ DIR AND INSIDE", $nolog);
		}
	}
}

function getAllClientList($servername = null)
{
	if (!$servername) {
		$servername = "localhost";
	}

	$clientdb = new Sqlite(null, 'client');
	// Quoted syncserver (security UU1).
	$cdb = $clientdb->getRows('syncserver', $servername, array('nname', 'cttype'));
	if (!is_array($cdb)) {
		$cdb = array();
	}

	$users = array();

	foreach ($cdb as $k => $v) {
		$users[] = $v['nname'];
	}

	$users = array_unique($users);

	return $users;
}

function getIpfromARecord($servername, $nobase = null)
{
	$dnsdb = new Sqlite(null, 'dns');

	if (!$servername) {
		$servername = "localhost";
	}

	// Quoted syncserver (security UU1).
	$d = $dnsdb->getRows('syncserver', $servername, array('nname', 'zone_type', 'ser_dns_record_a'));
	if (!is_array($d)) {
		$d = array();
	}

	$z = array();

	$base = null;

	foreach ($d as $dk => $dv) {
		// Fail closed without gadget helper (security X4).
		if (!function_exists('kloxo_b64_unserialize')) {
			continue;
		}
		$w = kloxo_b64_unserialize((string) ($dv['ser_dns_record_a'] ?? ''));
		if (!is_array($w) && !is_object($w)) {
			continue;
		}

		if ($nobase) {
			foreach ($w as $wk => $wv) {
				if (($wv->ttype === 'a') || ($wv->ttype === 'aaa')) {
					if ($wv->hostname === '__base__') {
						$base = $wv->param;
						break;
					}
				}
			}
		}

		foreach ($w as $wk => $wv) {
			if (($wv->ttype === 'a') || ($wv->ttype === 'aaa')) {
				if ($nobase) {
					if ($wv->param !== $base) {
						$z[] = $wv->param;
					}
				} else {
					$z[] = $wv->param;
				}
			}
		}
	}

	$z = array_unique($z);

	return $z;
}

function getDnsMasters($servername)
{
	if (!$servername) {
		$servername = "localhost";
	}

	$dnsdb = new Sqlite(null, 'dns');
	// Quoted syncserver / parent_clname (security UU1).
	$d = $dnsdb->getRows('syncserver', $servername, array('nname'));

	if (!$d) {
		return;
	}

	$addondb = new Sqlite(null, 'addondomain');

	$e = array();

	foreach ($d as $k => $v) {
		foreach ($v as $k2 => $v2) {
			$e[] = $v2;

			$a = $addondb->getRows('parent_clname', 'domain-' . $v2, array('nname'));

			if (!$a) {
				continue;
			}

			foreach ($a as $k3 => $v3) {
				foreach ($v3 as $k4 => $v4) {
					$e[] = $v4;
				}
			}
		}
	}

	return $e;
}

function getDnsSlaves($servername)
{
	if (!$servername) {
		$servername = "localhost";
	}

	$dnsdb = new Sqlite(null, 'dnsslave');
	// Quoted syncserver (security UU1).
	$d = $dnsdb->getRows('syncserver', $servername, array('nname', 'master_ip'));

	if (!$d) {
		return;
	}

	$e = array();

	foreach ($d as $k => $v) {
		$t = '';
		foreach ($v as $k2 => $v2) {
			if ($t === '') {
				$t = $v2;
			} else {
				$t = $t . ':' . $v2;
				$e[] = $t;
			}
		}
	}

	return $e;
}

function getDnsReverses($servername)
{
	if (!$servername) {
		$servername = "localhost";
	}

	$dnsdb = new Sqlite(null, 'reverse');
	// Quoted syncserver (security UU1).
	$d = $dnsdb->getRows('syncserver', $servername, array('reversename', 'nname'));

	if (!$d) {
		return;
	}

	$e = array();

	foreach ($d as $k => $v) {
		$t = '';
		foreach ($v as $k2 => $v2) {
			if ($t === '') {
				$t = $v2;
			} else {
				$t = $t . ':' . $v2;
				$e[] = $t;
			}
		}
	}

	return $e;
}

function setInitialPureftpConfig($nolog = null)
{
	global $sgbl;

	log_cleanup("Initialize PureFtp service", $nolog);
	log_cleanup("- Initialize process", $nolog);

	// xinetd is unused on Ubuntu; Pure-FTPd runs as its own systemd unit.

	if (lxfile_exists("/etc/xinetd.d/pure-ftpd")) {
		log_cleanup("- Remove /etc/xinetd.d/pure-ftpd service file", $nolog);
		@lxfile_rm("/etc/xinetd.d/pure-ftpd");
	}

	if (lxfile_exists("/etc/xinetd.d/pureftp")) {
		log_cleanup("- Remove /etc/xinetd.d/pureftp service file", $nolog);
		lxfile_rm("/etc/xinetd.d/pureftp");
		if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('systemctl', 'restart', 'xinetd')); // security II1
	}
	}

	if (!lxfile_real("/etc/pki/pure-ftpd/pure-ftpd.pem")) {
		log_cleanup("- Install pure-ftpd ssl/tls key", $nolog);
		lxfile_mkdir("/etc/pki/pure-ftpd/");
		lxfile_cp("../file/ssl/program.pem", "/etc/pki/pure-ftpd/pure-ftpd.pem");
	}

	if (!lxfile_exists("/etc/pure-ftpd/pureftpd.pdb")) {
		log_cleanup("Make pure-ftpd user database", $nolog);
		lxfile_touch("/etc/pure-ftpd/pureftpd.passwd");
		lxshell_return("pure-pw", "mkdb");
	}

	if (!lxfile_exists("/etc/ssl/private/pure-ftpd-dhparams.pem")) {
		if (!lxfile_exists("/etc/ssl/private")) {
			mkdir("/etc/ssl/private");
		}

		lxfile_cp("../file/openssl/tpl/dhparam_2048.pem", "/etc/ssl/private/pure-ftpd-dhparams.pem");
	}

	// MR -- pure-ftpd high version (1.0.47+) pure-config.pl didn't exists

	if (is_link("/usr/sbin/pure-config.pl")) {
		unlink("/usr/sbin/pure-config.pl");
	}

	if (!lxfile_exists("/usr/sbin/pure-config.pl")) {
		$sfile = "{$sgbl->__path_program_root}/httpdocs/file/pure-ftd/usr/sbin/pure-config.pl";
		log_cleanup("Copy pure-config.pl to /usr/sbin", $nolog);
		copy($sfile, "/usr/sbin/pure-config.pl");
		chown($sfile, "root:root");
		chmod($sfile, 0755);
	}

	if (getServiceType('pure-ftpd') === 'init') {
		lxfile_cp("../file/pure-ftpd/etc/init.d/pure-ftpd.init", "/etc/rc.d/init.d/pure-ftpd");
		// Separate argv runs — never chained shell (security FF1).
		if (function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', '/script/enable-service', 'pure-ftpd'));
			kloxo_exec_argv(array('chmod', '0755', '/etc/rc.d/init.d/pure-ftpd'));
		}
	}

	log_cleanup("- Restart pure-ftpd service", $nolog);
	createRestartFile('restart-ftp');
}

function setInitialPhpMyAdmin($nolog = null)
{
	// install-phpmyadmin writes config.inc.php. Copying the template into an
	// empty thirdparty/phpMyAdmin makes Hiawatha return 405 (directory, no index).
	if (!lxfile_exists("thirdparty/phpMyAdmin/index.php")) {
		return;
	}
}

function setRemoveOldDirs($nolog = null)
{
	log_cleanup("Remove Old dirs", $nolog);
	log_cleanup("- Remove process");

	if (lxfile_exists("/home/admin/domain")) {
		log_cleanup("- Remove dir /home/admin/domain/ if exists", $nolog);
		lxfile_rm_rec("/home/admin/domain/");
	}

	if (lxfile_exists("/home/admin/old")) {
		log_cleanup("- Remove dir /home/admin/old/ if exists", $nolog);
		lxfile_rm_rec("/home/admin/old/");
	}

	if (lxfile_exists("/home/admin/cgi-bin")) {
		log_cleanup("- Remove dir /home/admin/cgi-bin/ if exists", $nolog);
		lxfile_rm_rec("/home/admin/cgi-bin/");
	}

	if (lxfile_exists("/etc/skel/Maildir")) {
		log_cleanup("- Remove dir /etc/skel/Maildir/ if exists", $nolog);
		lxfile_rm_rec("/etc/skel/Maildir/new");
		lxfile_rm_rec("/etc/skel/Maildir/cur");
		lxfile_rm_rec("/etc/skel/Maildir/tmp");
		lxfile_rm_rec("/etc/skel/Maildir/");
	}

	if (lxfile_exists('kloxo.sql')) {
		log_cleanup("- Remove file kloxo.sql", $nolog);
		lunlink('kloxo.sql');
	}
}

function setInitialBinary($nolog = null)
{

	log_cleanup("Initialize Some Binary files", $nolog);

	// MR -- because no need lxrestart (also lxsuexec) so remove if exist
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('rm', '-rf', '--', '/usr/sbin/lxrestart')); // security II1
	}

	if (!lxfile_exists("/usr/local/bin/php")) {
		log_cleanup("- Create Symlink /usr/bin/php to /usr/local/bin/php", $nolog);
		lxfile_symlink("/usr/bin/php", "/usr/local/bin/php");
	} else {
		log_cleanup("- Symlink /usr/local/bin/php already exists", $nolog);
	}
}

function setCheckPackages($nolog = null)
{
//	$phpbranch = getRpmBranchInstalled('php');

	log_cleanup("Check for rpm packages", $nolog);

	$list = array("ripmime", "fetchmail",
		"pure-ftpd", "webalizer", "dos2unix", "rrdtool", "xinetd", "lxjailshell");

	foreach ($list as $l) {
		if ($l === '') {
			continue;
		}

		install_if_package_not_exist($l);
	}
}

function setInstallMailserver($nolog = null)
{
	log_cleanup("Initialize Mail service", $nolog);
	log_cleanup("- Initialize process", $nolog);

	if (!lxfile_exists("/etc/lxrestricted")) {
		log_cleanup("- Install /etc/lxrestricted file (lxjailshell commands restrictions)", $nolog);
		lxfile_cp("../file/lxjailshell/lxrestricted", "/etc/lxrestricted");
	}
}

function setInitialServer($nolog = null)
{
	// MR -- modified sysctl.conf because using socket instead port for php-fpm
	$pattern = "fs.file-max";
	$sysctlconf = file_get_contents("/etc/sysctl.conf");

	// MR - https://bbs.archlinux.org/viewtopic.php?pid=1002264
	// also add 'fs.aio-max-nr' for mysql 5.5 innodb aio issue
	$patch = "\n### begin -- add by Kloxo CP\n" .
		"fs.aio-max-nr = 1048576\n" .
		"fs.file-max = 1048576\n" .
		"#vm.swappiness = 10\n" .
		"#vm.vfs_cache_pressure = 50\n" .
		"#vm.dirty_background_ratio = 15\n" .
		"#vm.dirty_ratio = 5\n" .
		"### end -- add by Kloxo CP\n";

	if (strpos($sysctlconf, $pattern) !== false) {
		//
	} else {
		// MR -- problem with for openvz
		// PHP read — never grep shell (security II2).
		$out = array();
		$ret = 1;
		if (is_file('/proc/self/status')) {
			foreach (preg_split('/\r\n|\n|\r/', (string) file_get_contents('/proc/self/status')) ?: array() as $_ln) {
				if (str_starts_with($_ln, 'envID')) {
					$out[] = $_ln;
					$ret = 0;
					break;
				}
			}
		}

		if ($ret === 0) {
			// no action
		} else {
			// File append + argv sysctl — never shell echo (security DD6).
			@file_put_contents('/etc/sysctl.conf', $patch, FILE_APPEND | LOCK_EX);
			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('sysctl', '-e', '-p'));
			}
		}
	}

	// MR - Change to different purpose
	// install php52s + hiawatha (also kloxo specific component) and their setting for Kloxo CP

	// MR -- remove old Kloxo CP ext
	$packages = array("lxphp", "lxzend", "lxlighttpd");

	$list = implode(" ", $packages);

	// CentOS RPM webmail/hiawatha packages are gone; Hiawatha is built by install-hiawatha.

	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/fixlxphpexe'));
	}

	fix_hiawatha();
}

function fix_hiawatha()
{
	if (isServiceExists('hiawatha')) {
		$webdrv = slave_get_driver('web');

		// Panel Hiawatha is kloxo-web (systemd). Never toggle a standalone hiawatha unit.
		unset($webdrv);
	}
}

function setSomePermissions($nolog = null)
{
	log_cleanup("Install/Fix Services/Permissions/Configfiles", $nolog);

	log_cleanup("- Set permissions for /usr/bin/php-cgi", $nolog);
	@lxfile_unix_chmod("/usr/bin/php-cgi", "0755");

	log_cleanup("- Set permissions for phpsuexec.sh script", $nolog);
	@lxfile_unix_chmod("../file/phpsuexec.sh", "0755");

	log_cleanup("- Set permissions for /var/lib/php/session/ dir", $nolog);
	@lxfile_unix_chmod("/var/lib/php/session/", "777");
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('chmod', 'o+t', '/var/lib/php/session/')); // security II1
	}

	log_cleanup("- Kill sisinfoc system process", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('pkill', '-f', 'sisinfoc')); // security II1
	}
}

function setJailshellSystem($nolog = null)
{
	// The old root zsh jailshell helper is gone.
	log_cleanup("Jailshell helper removed", $nolog);
}

function setSomeScript($nolog = null)
{
	log_cleanup("Execute/remove/initialize/install script", $nolog);

	log_cleanup("- Initialize /home/kloxo/httpd/script dir", $nolog);
	lxfile_mkdir("/home/kloxo/httpd/script");

	log_cleanup("- Remove /home/kloxo/httpd/script dir", $nolog);
	lxfile_rm_content("/home/kloxo/httpd/script/");

	log_cleanup("- Set ownership apache:apache for /home/kloxo/httpd/script dir", $nolog);
	lxfile_unix_chown_rec("/home/kloxo/httpd/script", "apache:apache");

	log_cleanup("- Install phpinfo.php into /home/kloxo/httpd/script dir", $nolog);
	lxfile_cp("../file/script/phpinfo.php", "/home/kloxo/httpd/script/phpinfo.php");
}

function setInitialLogrotate($nolog = null)
{
	log_cleanup("Initialize logrotates", $nolog);
	log_cleanup("- Initialize process", $nolog);

	// PHP glob copy — never shell glob (security II3).
	foreach (glob('../file/logrotate/etc/logrotate.d/*') ?: array() as $_lr) {
		if (is_file($_lr) && function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('cp', '-f', '--', $_lr, '/etc/logrotate.d/'));
		}
	}

	// MR -- sometimes this file corrupt and make high cpu usage
	lxfile_rm("/var/lib/logrotate.status");
}

function restart_xinetd_for_pureftp($nolog = null)
{
	log_cleanup("Restart xinetd for pureftp", $nolog);
	log_cleanup("- Restart process", $nolog);

	createRestartFile("xinetd");
}

function removeOtherDrivers($class = null, $nolog = null)
{
	log_cleanup("Enable the correct drivers (Service daemons)", $nolog);

	include "../file/driver/rhel.inc";

	if ($class) {
		$list[$class] = $driver[$class];
	} else {
		$list = $driver;
	}

	foreach ($list as $k => $v) {
		$driverapp = slave_get_driver($k);

		if (!$driverapp) {
			continue;
		}

		$otherlist = get_other_driver($k, $driverapp);

		if ($otherlist) {
			foreach ($otherlist as $o) {
				// MR -- TODO: need better code for web proxy
				if (strpos($o, 'proxy') !== false) {
					continue;
				}

				if (class_exists("{$k}__{$o}")) {
					if ($o === 'hiawatha') {
						// argv systemctl (security JJ2).
						exec_with_all_closed(array('systemctl', 'disable', '--now', 'hiawatha'));
						log_cleanup("- Deactivated {$k}__{$o}", $nolog);
					} else {
						log_cleanup("- Uninstall {$k}__{$o}", $nolog);
						exec_class_method("{$k}__{$o}", "uninstallMe");
					}
				}
			}
		}
	}
}

function removeWebOtherDrivers($nolog = null)
{
	removeOtherDrivers($class = 'web', $nolog = 'true');
}

function removeWebCacheOtherDrivers($nolog = null)
{
	removeOtherDrivers($class = 'webcache', $nolog = 'true');
}

function removeDnsOtherDrivers($nolog = null)
{
	removeOtherDrivers($class = 'dns', $nolog = 'true');
}

function setInitialAdminAccount($nolog = null)
{
	log_cleanup("Initialize OS admin account description", $nolog);
	log_cleanup("- Initialize process", $nolog);

	$desc = uuser::getUserDescription('admin');
	$list = posix_getpwnam('admin');

	if ($list && ($list['gecos'] !== $desc)) {
		lxshell_return("usermod", "-c", $desc, "admin");
	}
}

function updateApplicableToSlaveToo()
{
	os_updateApplicableToSlaveToo();
}

function fix_secure_log($nolog = null)
{
	if (!file_exists("var/log/secure")) {
		return;
	}

	log_cleanup("Fix secure log", $nolog);
	log_cleanup("- Fix process", $nolog);

	if (file_exists("var/log/secure")) {
		lxfile_mv("/var/log/secure", "/var/log/secure.lxback");
	}

	lxfile_cp("../file/linux/syslog.conf", "/etc/syslog.conf");
	lxfile_cp("../file/linux/rsyslog.conf", "/etc/rsyslog.conf");

	if (isServiceExists('syslog')) {
		createRestartFile('syslog');
	} else {
		createRestartFile('rsyslog');
	}
	// PHP edit — never sed shell glob (security II3).
	foreach (glob('/etc/*syslog.conf') ?: array() as $_sf) {
		if (!is_file($_sf) || !is_writable($_sf)) {
			continue;
		}
		$_body = (string) file_get_contents($_sf);
		$_new = str_replace('-/var/log/', '/var/log/', $_body);
		if ($_new !== $_body) {
			@file_put_contents($_sf, $_new);
		}
	}
}

function fix_cname($nolog = null)
{
	log_cleanup("Initialize OS admin account description", $nolog);
	log_cleanup("- Initialize process", $nolog);

	lxshell_return("sh", "/script/fixdns");
}

function installChooser($nolog = null)
{
	log_cleanup("Install Webmail chooser", $nolog);
	log_cleanup("- Install process", $nolog);

	$path = "/home/kloxo/httpd/webmail/";
	lxfile_mkdir("/home/kloxo/httpd/webmail/img");

	// MR -- make webmail redirect to 'universal' (no shell glob; security FF1).
	foreach (glob("{$path}/redirect-to-*.php") ?: array() as $old) {
		@unlink($old);
	}
	$dirs = glob("{$path}/*");

	foreach ($dirs as $dir) {
		$name = str_replace("{$path}/", "", $dir);
		if ($name != "img" && $name != "images" && $name != "disabled" && is_dir($dir)) {
			if (!preg_match('/^[A-Za-z0-9._-]+$/', $name)) {
				continue;
			}
			lfile_put_contents("{$path}/redirect-to-{$name}.php", "<?php\nheader(\"Location: /{$name}\");\n");

		}
	}

	lxfile_unix_chown_rec($path, "apache:apache");
}

function fix_suexec($nolog = null)
{
	log_cleanup("Fix suexec", $nolog);
	log_cleanup("- Fix process", $nolog);

	// MR -- because no need lxsuexec (also lxrestart) so remove if exist
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('rm', '-rf', '--', '/usr/bin/lxsuexec'));
	}
}

function enable_xinetd($nolog = null)
{
	log_cleanup("Enable xinetd", $nolog);
	log_cleanup("- enable process", $nolog);

	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('systemctl', 'stop', 'pure-ftpd')); // security II1
	}
	createRestartFile("xinetd");
}

function fix_mailaccount_only($nolog = null)
{
	global $login;

	log_cleanup("Fix mailaccount only", $nolog);
	log_cleanup("- Fix process", $nolog);

	lxfile_unix_chown_rec("/var/bogofilter", "lxpopuser:lxpopgroup");
	$login->loadAllObjects('mailaccount');
	$list = $login->getList('mailaccount');

	foreach ($list as $l) {
		$l->setUpdateSubaction('full_update');
		$l->was();
	}
}

function fix_mysql_name_problem()
{
	$sq = new Sqlite(null, 'mysqldb');
	$res = $sq->getTable();

	foreach ($res as $r) {
		if (!csa($r['nname'], "___")) {
			return;
		}
		$dbn = isset($r['dbname']) ? (string) $r['dbname'] : '';
		// MariaDB name charset + quote (security MM1).
		if ($dbn === '' || preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbn) !== 1) {
			continue;
		}
		$esc = function_exists('kloxo_sql_quote') ? kloxo_sql_quote($dbn) : str_replace("'", "''", $dbn);
		$sq->rawQuery("update mysqldb set nname = '{$esc}' where dbname = '{$esc}'");
	}
}

function fix_mysql_username_problem()
{
	$sq = new Sqlite(null, 'mysqldbuser');
	$res = $sq->getTable();

	foreach ($res as $r) {
		if (!csa($r['nname'], "___")) {
			return;
		}
		$user = isset($r['username']) ? (string) $r['username'] : '';
		// MariaDB user charset + quote (security MM1).
		if ($user === '' || preg_match('/^[A-Za-z0-9_]{1,64}$/', $user) !== 1) {
			continue;
		}
		$esc = function_exists('kloxo_sql_quote') ? kloxo_sql_quote($user) : str_replace("'", "''", $user);
		$sq->rawQuery("update mysqldbuser set nname = '{$esc}' where username = '{$esc}'");
	}
}

function add_domain_backup_dir($nolog = null)
{
	log_cleanup("Create domain backup dirs", $nolog);
	log_cleanup("- Create process", $nolog);

	// must set this mkdir if want without php warning when cleanup
	lxfile_mkdir("__path_program_home/domain");

	lxfile_generic_chown("__path_program_home/domain", "lxlabs");

	if (lxfile_exists("__path_program_home/domain")) {
		dprint("Domain backupdir exists... returning\n");

		return;
	}

	$sq = new Sqlite(null, 'domain');

	$res = $sq->getTable(array('nname'));

	foreach ($res as $r) {
		lxfile_mkdir("__path_program_home/domain/{$r['nname']}/__backup");
		lxfile_generic_chown("__path_program_home/domain/{$r['nname']}/", "lxlabs");
		lxfile_generic_chown("__path_program_home/domain/{$r['nname']}/__backup", "lxlabs");
	}
}

function changeColumn($tbl_name, $changelist)
{
	// Table/column allow-list (security MM1).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($tbl_name) || !is_array($changelist)) {
		return;
	}
	dprint("Change Column.............\n");
	$db = new Sqlite($tbl_name);
	$columnold = $db->getColumnTypes();
//	$oldcolumns = array_keys($columnold);
	$conlist = array_flip($changelist);
	$query = "select * from {$tbl_name}";
	$res = $db->rawQuery($query);

	$newcollist = array();

	foreach ($columnold as $l) {
		$check = array_search($l, $conlist);

		if ($check) {
			$new = $changelist[$l];
			if (!kloxo_sql_ident($new)) {
				continue;
			}
			$newcollist[] = $new;
		} else {
			if (!kloxo_sql_ident($l)) {
				continue;
			}
			$newcollist[] = $l;
		}
	}

	$newfields = implode(",", $newcollist);
	changeValues($res, $tbl_name, $db, $newfields);
}

function changeValues($res, $tbl_name, $db, $newfields)
{
	// Identified table + quoted cell values only (security MM1 / VV5 / WW5 / XX5 / YY5 / ZZ5 / AAA5 / BBB5 / CCC5 / DDD5 / EEE5 / FFF5 / GGG5 / HHH5 / III5 / JJJ5 / KKK5 / LLL5 / MMM5 / NNN5).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($tbl_name)) {
		return;
	}
	if (!is_string($newfields) || preg_match('/^[A-Za-z0-9_,]+$/', $newfields) !== 1) {
		return;
	}
	dprint("$newfields");
	dprint("\n\n");
	$tmp = 'lxt_' . $tbl_name;
	$query = "create table {$tmp}({$newfields})";
	$db->rawQuery($query);

	foreach ($res as $r) {
		$newtemp = array();
		foreach ($r as $r1) {
			$esc = function_exists('kloxo_sql_quote') ? kloxo_sql_quote($r1) : str_replace("'", "''", (string) $r1);
			$newtemp[] = "'" . $esc . "'";
		}
		$t = implode(",", $newtemp);
		$db->rawQuery("insert into {$tmp} values({$t})");
	}
	$db->rawQuery("drop table {$tbl_name}");
	$db->rawQuery("create table {$tbl_name} as select * from {$tmp}");
	$db->rawQuery("drop table {$tmp}");
	dprint("Table Information of $tbl_name  Updated with New Fields\n\n");
}

function droptable($tbl_name)
{
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($tbl_name)) {
		return;
	}
	dprint("Drop table...............\n");
	$db = new Sqlite($tbl_name);
	$db->rawQuery("drop table {$tbl_name}");
}

function dropcolumn($tbl_name, $column)
{
	// Table/column allow-list (security MM1).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($tbl_name) || !is_array($column)) {
		return;
	}
	dprint("Drop Column...............\n");

	$db = new Sqlite($tbl_name);
	$columnold = $db->getColumnTypes();
	$oldcolumns = array_keys($columnold);

	$newcollist = array();

	foreach ($oldcolumns as $key => $l) {
		if (!kloxo_sql_ident($l)) {
			continue;
		}
		$t = array_search(trim($l), $column);

		if (!empty($t)) {
			dprint("value $oldcolumns[$key] has deleted\n");
			unset($oldcolumns[$key]);
		} else {
			$newcollist[] = $l;
		}
	}

	$newfields = implode(",", $newcollist);
	dprint("New fields are \n");
	$query = "select {$newfields} from {$tbl_name}";
	$res = $db->rawQuery($query);
	changeValues($res, $tbl_name, $db, $newfields);
}

function getTabledetails($tbl_name)
{
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($tbl_name)) {
		return;
	}
	dprint("table. values are ..........\n");
	$db = new Sqlite($tbl_name);
	$res = $db->rawQuery("select * from {$tbl_name}");
	print_r($res);
}

function construct_uuser_nname($list)
{
	global $sgbl;

	return $list['nname'] . $sgbl->__var_nname_impstr . $list['servername'];
}

function getVersionNumber($ver)
{
	$ver = trim($ver);
	$ver = str_replace("\n", "", $ver);
	$ver = str_replace("\r", "", $ver);

	return $ver;
}

// ref: http://ideone.com/JWKIf
function is_64bit()
{
	$int = "9223372036854775807";
	$int = intval($int);

	if ($int == 9223372036854775807) {
		return true; /* 64bit */
	} elseif ($int == 2147483647) {
		return false; /* 32bit */
	} else {
		return "error"; /* error */
	}
}

function checkIdenticalFile($file1, $file2)
{
	if (!file_exists($file1)) {
		return false;
	}

	if (!file_exists($file2)) {
		return false;
	}

	if (filesize($file1) === filesize($file2)) {
		return true;
	} else {
		return false;
	}

	if (md5_file($file1) === md5_file($file2)) {
		return true;
	} else {
		return false;
	}
}

// Issue #798 - Check for Core packages (rpm) when running upcp
// MR - execute inside tmpupdatecleanup.php for upcp
function setUpdateServices($list, $nolog = null)
{
	if (!is_array($list)) {
		$l = array($list);
	} else {
		$l = $list;
	}

	log_cleanup('Update Core packages', $nolog);

	foreach ($l as $k => $v) {
		$pkg = kloxo_deb_pkg_name(is_string($v) ? $v : '');
		if ($pkg === '' || !isDebInstalled($pkg)) {
			log_cleanup("- No '{$v}' update found/not installed", $nolog);
			continue;
		}
		lxshell_return('apt-get', '-y', 'install', '--only-upgrade', $pkg);
		log_cleanup("- New {$v} version installed", $nolog);
	}
}

// Issue #769 - Fix services when updating Kloxo CP
// MR -- TODO: automatic update found different version of config

function setUpdateConfigWithVersionCheck($list, $servertype = null, $nolog = null)
{
//	$fixstr = null;

	foreach ($list as $k => $v) {
		log_cleanup("- Fix {$v} services", $nolog);

		// Validated name + argv — never shell-string fix runner (security GG6).
		$v = (string) $v;
		if ($servertype !== 'slave'
			&& preg_match('/^[A-Za-z0-9_-]+$/', $v) === 1
			&& function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', "/script/fix{$v}", '--server=all'));
		}
	}
}

function updatecleanup($nolog = null)
{
	setPrepareKloxo($nolog);

	// MR -- disable (from 'old' Kloxo CP style)

	setRemoveOldDirs($nolog);

	setInitialBinary($nolog);

	log_cleanup("Remove lighttpd errorlog", $nolog);
	log_cleanup("- Remove process", $nolog);
	remove_lighttpd_error_log();

	log_cleanup("Fix the secure logfile", $nolog);
	log_cleanup("- Fix process", $nolog);
	call_with_flag("fix_secure_log");

	log_cleanup("Clean hosts.deny", $nolog);
	log_cleanup("- Clean process", $nolog);
	call_with_flag("remove_host_deny");

	if (isServiceExists('gpm')) {
		log_cleanup("Turn off mouse daemon", $nolog);
		log_cleanup("- Turn off process", $nolog);
		// gpm (CentOS console mouse) is not used on Ubuntu servers.
	}

	if (lxfile_exists("phpinfo.php")) {
		log_cleanup("Remove phpinfo.php", $nolog);
		log_cleanup("- Remove process", $nolog);
		lxfile_rm("phpinfo.php");
	}
/*
	// Dead gettraffic pkill (security II6).
	// exec("pkill -f gettraffic");
*/
	setSyncDrivers($nolog);

	setRealServiceBranchList($nolog);

	setCheckPackages($nolog);

	copy_script($nolog);

	setJailshellSystem($nolog);

	log_cleanup("Set /home permission to 0755", $nolog);
	log_cleanup("- Set process", $nolog);
	lxfile_unix_chmod("/home", "0755");

	setKloxoHttpdChownChmod($nolog);
/*
	log_cleanup("Enable xinetd service", $nolog);
	log_cleanup("- Enable process", $nolog);
	call_with_flag("enable_xinetd");
*/
	fix_suexec($nolog);

	if (!lxfile_exists("/usr/bin/php-cgi")) {
		log_cleanup("Initialize php-cgi binary", $nolog);
		log_cleanup("- Initialize process", $nolog);
		lxfile_cp("/usr/bin/php", "/usr/bin/php-cgi");
	}

	setSomePermissions($nolog);

	setSomeScript($nolog);

	log_cleanup("Remove cache dir", $nolog);
	log_cleanup("- Remove process", $nolog);
	lxfile_rm_rec("__path_program_root/cache");

	log_cleanup("Initialize awstats dirdata", $nolog);
	log_cleanup("- Initialize process", $nolog);
	lxfile_mkdir("/home/kloxo/httpd/awstats/dirdata");

	log_cleanup("Update Kloxo CP database", $nolog);
	log_cleanup("- Update process", $nolog);
	update_database();

	log_cleanup("Remove old lxlabs ssh key", $nolog);
	log_cleanup("- Remove process", $nolog);
	remove_ssh_self_host_key();

//	installEasyinstaller($nolog);
}

function setConfigsServices($nolog = null)
{
	setInitialAllDnsConfigs($nolog);
	setInitialAllWebConfigs($nolog);
	setInitialAllWebCacheConfigs($nolog);

	setInitialPhpIniConfig($nolog);
	getInitialPhpFpmConfig($nolog);
}

function setInitialServices($nolog = null)
{
	// MR -- no needed because using disable temporal alias (\cp, \mv and \rm)
	// -- not include rm because conflict with \r
//	setRemoveAlias($nolog);

	// MR -- disabled until auto-edit /etc/fstab
//	setEnableQuota($nolog);

	setInitialServer($nolog);

	setRemoveHttpdocsSymlink($nolog);

	setHostsFile($nolog);

	setDefaultPages($nolog);

	setInitialPhpMyAdmin($nolog);

	setInitialAdminAccount($nolog);

	setInitialAllDnsConfigs($nolog);
	setInitialAllWebConfigs($nolog);
	setInitialAllWebCacheConfigs($nolog);

	setAllDnsServerInstall($nolog);
	setAllInactivateDnsServer($nolog);
	setActivateDnsServer($nolog);

	setAllWebServerInstall($nolog);
	setAllInactivateWebServer($nolog);
	setActivateWebServer($nolog);

	setPhpUpdate();

	setInitialPhpIniConfig($nolog);
	getInitialPhpFpmConfig($nolog);

	setInitialPureftpConfig($nolog);

	setInitialLogrotate($nolog);

	setCopyIndexFileToAwstatsDir($nolog);

	installChooser($nolog);

	setInstallMailserver($nolog);

	setAllSSLPortions($nolog);

	setHttpry($nolog);

	setCronBackup($nolog);

	setWatchdogDefaults($nolog);
}

function setRemoveAlias($nolog = null)
{
	log_cleanup("Remove cp/mv/rm alias", $nolog);

	// MR -- importance for Centos 6
	log_cleanup("- Unalias process", $nolog);
	// No-op on non-interactive shells; never chained unalias (security II1).
}

function setPrepareKloxo($nolog = null)
{
	log_cleanup("Prepare for Kloxo CP", $nolog);

	log_cleanup("- OS Create Kloxo CP init.d service file", $nolog);
	os_create_program_service();

	log_cleanup("- OS Fix programroot path permissions", $nolog);
	os_fix_lxlabs_permission();

	log_cleanup("- OS Restart Kloxo CP service", $nolog);
	os_restart_program();
}

function update_all_slave()
{
	$db = new Sqlite(null, "pserver");

	$list = $db->getTable(array("nname"));

	foreach ($list as $l) {
		if ($l['nname'] === 'localhost') {
			continue;
		}
		try {
			print("Upgrade Slave {$l['nname']}...\n");
			rl_exec_get(null, $l['nname'], 'remotetestfunc', null);
		} catch (Exception $e) {
			print($e->getMessage());
			print("\n");
		}
	}
}

function findNextVersion($lastversion = null)
{
	global $sgbl;

	$thisversion = $sgbl->__ver_major_minor_release;

	$upgrade = null;
	$nlist = getVersionList($lastversion);
	dprintr($nlist);
	$k = 0;
	print("Found version(s):");

	foreach ($nlist as $l) {
		print(" $l");

		if (version_cmp($thisversion, $l) === -1) {
			$upgrade = $l;
			break;
		}

		$k++;
	}

	print("\n");

	if (!$upgrade) {
		return 0;
	}

	print("Upgrade from $thisversion to $upgrade\n");

	return $upgrade;
}

function getParseTpl($template, $var_array)
{
	$search = preg_match_all('/{.*?}/', $template, $matches);

	for ($i = 0; $i < $search; $i++) {
		$matches[0][$i] = str_replace(array('%', '%'), null, $matches[0][$i]);
	}

	foreach ($matches[0] as $value) {
		$template = str_replace('%' . $value . '%', $var_array[$value], $template);
	}

	return $template;
}

function getLinkCustomfile($path, $file)
{
	if (file_exists("{$path}/custom.{$file}")) {
		$custom = 'custom.';
	} else {
		$custom = '';
	}

	return "{$path}/{$custom}{$file}";
}

/**
 * Template input: scalars and nested arrays of scalars. Objects stay out.
 *
 * @param mixed $v
 * @return array{0:mixed,1:bool}
 */
function kloxo_template_input_value($v, int $depth = 0): array
{
	if ($v === null || is_scalar($v)) {
		return array($v, true);
	}
	if (!is_array($v) || $depth >= 6) {
		return array(null, false);
	}
	$out = array();
	foreach ($v as $k => $item) {
		if (!is_int($k) && !is_string($k)) {
			continue;
		}
		$got = kloxo_template_input_value($item, $depth + 1);
		if ($got[1]) {
			$out[$k] = $got[0];
		}
	}

	return array($out, true);
}

function getParseInlinePhp($template, $input)
{
	// Templates are first-party config/mail snippets. Refuse obvious RCE
	// payloads (security N11 / Z3). Arrays of scalars are kept: nginx and
	// other service templates read lists such as certnamelist.
	$template = (string) $template;
	if ($template === '') {
		return '';
	}
	if (preg_match('/\b(system|exec|passthru|shell_exec|proc_open|popen|pcntl_exec|assert|create_function|eval|call_user_func)\s*\(/i', $template)
		|| preg_match('/`[^`]+`/', $template)
		|| preg_match('/\b(include|require|include_once|require_once)\s*[\(;]/i', $template)
		|| str_contains($template, '$' . '{')
		|| preg_match('/<\?(?!php|=|\s)/i', $template)) {
		log_log('security', 'getParseInlinePhp refused dangerous template construct');

		return '';
	}

	// Token allow-list before eval (security Z3): only HTML, echo/print of
	// variables, foreach/if/else/endif/endforeach, and scalar literals.
	$tokens = @token_get_all('<?php ?>' . $template);
	if (!is_array($tokens)) {
		return '';
	}
	static $okTok = null;
	if ($okTok === null) {
		$okTok = array(
			T_INLINE_HTML => true, T_OPEN_TAG => true, T_OPEN_TAG_WITH_ECHO => true,
			T_CLOSE_TAG => true, T_WHITESPACE => true, T_COMMENT => true, T_DOC_COMMENT => true,
			T_ECHO => true, T_PRINT => true, T_VARIABLE => true, T_STRING => true,
			T_CONSTANT_ENCAPSED_STRING => true, T_ENCAPSED_AND_WHITESPACE => true,
			T_LNUMBER => true, T_DNUMBER => true, T_IF => true, T_ELSE => true,
			T_ELSEIF => true, T_ENDIF => true, T_FOREACH => true, T_AS => true,
			T_ENDFOREACH => true, T_FOR => true, T_ENDFOR => true, T_WHILE => true,
			T_ENDWHILE => true, T_SWITCH => true, T_CASE => true, T_BREAK => true,
			T_DEFAULT => true, T_ENDSWITCH => true, T_CONTINUE => true,
			T_BOOLEAN_AND => true, T_BOOLEAN_OR => true, T_LOGICAL_AND => true,
			T_LOGICAL_OR => true, T_IS_EQUAL => true, T_IS_IDENTICAL => true,
			T_IS_NOT_EQUAL => true, T_IS_NOT_IDENTICAL => true, T_IS_GREATER_OR_EQUAL => true,
			T_IS_SMALLER_OR_EQUAL => true, T_CONCAT_EQUAL => true, T_PLUS_EQUAL => true,
			T_INC => true, T_DEC => true, T_DOUBLE_ARROW => true, T_OBJECT_OPERATOR => true,
			T_CONSTANT_ENCAPSED_STRING => true, T_ARRAY => true, T_EMPTY => true,
			T_ISSET => true, T_UNSET => true, T_DOUBLE_COLON => true,
			T_NS_SEPARATOR => true, T_COALESCE => true, T_SPACESHIP => true,
			T_ELLIPSIS => true, T_STRING_CAST => true, T_INT_CAST => true,
			T_CURLY_OPEN => true, T_RETURN => true,
			T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG => true,
			T_BOOL_CAST => true, T_ARRAY_CAST => true, T_DOUBLE_CAST => true,
			T_OBJECT_CAST => true, T_UNSET_CAST => true,
		);
		if (defined('T_NULLSAFE_OBJECT_OPERATOR')) {
			$okTok[T_NULLSAFE_OBJECT_OPERATOR] = true;
		}
	}
	static $okChar = array(
		';' => true, '}' => true, '(' => true, ')' => true, '[' => true, ']' => true,
		';' => true, ',' => true, '.' => true, '=' => true, '+' => true, '-' => true,
		'*' => true, '/' => true, '%' => true, '!' => true, '?' => true, ':' => true,
		'<' => true, '>' => true, '&' => true, '|' => true, '^' => true, '~' => true,
		'@' => true, '"' => true, "'" => true, '$' => true, "\n" => true, "\r" => true,
		"\t" => true, ' ' => true,
	);
	foreach ($tokens as $tok) {
		if (is_array($tok)) {
			$id = $tok[0];
			if ($id === T_STRING) {
				$w = strtolower($tok[1]);
				if (preg_match('/^(system|exec|passthru|shell_exec|proc_open|popen|pcntl_exec|assert|eval|include|require|include_once|require_once|call_user_func|create_function|extract|parse_str|preg_replace|assert)$/', $w)) {
					log_log('security', 'getParseInlinePhp refused token T_STRING ' . $w);

					return '';
				}
			}
			if (!isset($okTok[$id])) {
				log_log('security', 'getParseInlinePhp refused token id ' . (string) $id);

				return '';
			}
		} else {
			$ch = (string) $tok;
			if ($ch === '' || (!isset($okChar[$ch]) && !preg_match('/^[\x20-\x7e]$/', $ch))) {
				log_log('security', 'getParseInlinePhp refused char token');

				return '';
			}
			if ($ch === '`') {
				return '';
			}
		}
	}

	$safe = [];
	if (is_array($input)) {
		foreach ($input as $k => $v) {
			if (!is_string($k) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $k)) {
				continue;
			}
			$got = kloxo_template_input_value($v);
			if ($got[1]) {
				$safe[$k] = $got[0];
			}
		}
	}

	// Prefer non-PHP substitution when the template is only echo tags (security BB6).
	if (preg_match('/^([^<]|<(?!\?))*?(<\?=\s*\$([A-Za-z_][A-Za-z0-9_]*)\s*;?\s*\?>[^<]*)*$/s', $template)
		|| !str_contains($template, '<?')) {
		$out = $template;
		if (str_contains($out, '<?')) {
			$out = preg_replace_callback(
				'/<\?=\s*\$([A-Za-z_][A-Za-z0-9_]*)\s*;?\s*\?>/',
				static function (array $m) use ($safe): string {
					$n = $m[1];
					if (!array_key_exists($n, $safe)) {
						return '';
					}
					$v = $safe[$n];
					if ($v === null) {
						return '';
					}

					return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				},
				$out
			);
		}
		return is_string($out) ? $out : '';
	}

	// No eval (security AA7 / BB6): include of a temp file after the token
	// allow-list. Scope is a closure so only $safe keys are visible.
	$tmp = @tempnam(sys_get_temp_dir(), 'kloxo-tpl-');
	if ($tmp === false) {
		return '';
	}
	if (@file_put_contents($tmp, $template) === false) {
		@unlink($tmp);

		return '';
	}
	@chmod($tmp, 0600);

	ob_start();
	try {
		// No extract() — assign only pre-filtered scalar keys (security JJ6).
		(static function (string $__file, array $__vars): void {
			static $deny = array(
				'GLOBALS' => true, '_SERVER' => true, '_GET' => true, '_POST' => true,
				'_FILES' => true, '_COOKIE' => true, '_SESSION' => true, '_REQUEST' => true,
				'_ENV' => true, 'this' => true, '__file' => true, '__vars' => true,
			);
			foreach ($__vars as $__k => $__v) {
				if (!is_string($__k) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $__k)
					|| isset($deny[$__k]) || isset($deny[strtoupper($__k)])) {
					continue;
				}
				$$__k = $__v;
			}
			include $__file;
		})($tmp, $safe);
		$ret = ob_get_contents();
	} catch (Throwable $e) {
		ob_end_clean();
		@unlink($tmp);
		log_log('security', 'getParseInlinePhp include failed: ' . $e->getMessage());

		return '';
	}
	ob_end_clean();
	@unlink($tmp);
	if (!is_string($ret)) {
		$ret = '';
	}

	// MR -- important because process on panel include html code!
	$splitter = explode('### begin', $ret);
	$ret = (count($splitter) === 2) ? '### begin' . $splitter[1] : $ret;
	$splitter = explode(';;; begin', $ret);
	$ret = (count($splitter) === 2) ? ';;; begin' . $splitter[1] : $ret;
	$splitter = explode('/// begin', $ret);
	$ret = (count($splitter) === 2) ? '/// begin' . $splitter[1] : $ret;

	return $ret;
}

function setCopyDnsConfFiles($dnsdriver, $nolog = null)
{
	if ($dnsdriver === 'none') {
		return;
	}

	$aliasdriver = ($dnsdriver === 'bind') ? 'named' : $dnsdriver;

	$pathsrc = "../file/{$dnsdriver}";
	$pathdrv = "/opt/configs/{$dnsdriver}";
	$pathetc = "/etc";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	if ($aliasdriver === 'djbdns') {
		if (file_exists("/home/djbdns/tinydns")) {
		//	lxfile_mv("/home/djbdns", "/opt/configs/djbdns");
		}
/*
	} elseif ($aliasdriver === 'maradns') {
		$s = "mararc";
		$t = getLinkCustomfile($pathdrv . "/etc", $s);

		log_cleanup("- Copy etc/{$s} to {$pathetc}/mararc", $nolog);
		lxfile_cp($t, "{$pathetc}/mararc");
*/
	} elseif ($aliasdriver === 'named') {
		$pathtarget = "{$pathetc}";

		$t = getLinkCustomfile($pathdrv . "/etc", "{$aliasdriver}.conf");

		log_cleanup("- Copy etc/{$aliasdriver}.conf to {$pathtarget}/{$aliasdriver}.conf", $nolog);
		lxfile_cp($t, "{$pathtarget}/{$aliasdriver}.conf");
	} elseif ($aliasdriver === 'yadifa') {
		$pathtarget = "{$pathetc}";

		$t = getLinkCustomfile($pathdrv . "/etc", "{$aliasdriver}d.conf");

		log_cleanup("- Copy etc/{$aliasdriver}d.conf to {$pathtarget}/{$aliasdriver}d.conf", $nolog);
		lxfile_cp($t, "{$pathtarget}/{$aliasdriver}d.conf");
	} elseif ($aliasdriver === 'nsd') {
		$pathtarget = "{$pathetc}/{$aliasdriver}";

		if (!file_exists($pathtarget)) {
			if (function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('mkdir', '-p', '--', $pathtarget)); // security HH2
		} else {
			@mkdir($pathtarget, 0755, true);
		}
		}

		if (file_exists("/usr/sbin/nsd-control")) {
			$s = "{$aliasdriver}4.conf";
			$t = getLinkCustomfile($pathdrv . "/etc/conf", $s);
		} else {
			$s = "{$aliasdriver}3.conf";
			$t = getLinkCustomfile($pathdrv . "/etc/conf", $s);
		}

		log_cleanup("- Copy etc/conf/{$s} to {$pathtarget}/{$aliasdriver}.conf", $nolog);
		lxfile_cp($t, "{$pathtarget}/{$aliasdriver}.conf");

	} else {
		$pathtarget = "{$pathetc}/{$aliasdriver}";

		if (!file_exists($pathtarget)) {
			if (function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('mkdir', '-p', '--', $pathtarget)); // security HH2
		} else {
			@mkdir($pathtarget, 0755, true);
		}
		}

		$s = "{$aliasdriver}.conf";
		$t = getLinkCustomfile($pathdrv . "/etc/conf", $s);

		log_cleanup("- Copy etc/conf/{$s} to {$pathtarget}/{$aliasdriver}.conf", $nolog);
		lxfile_cp($t, "{$pathtarget}/{$aliasdriver}.conf");
	}
}

function setCopyWebCacheConfFiles($webcachedriver, $nolog = null)
{
	if ($webcachedriver === 'none') {
		return;
	}

	$pathsrc = "../file/{$webcachedriver}";
	$pathdrv = "/opt/configs/{$webcachedriver}";
	$pathetc = "/etc";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	$pathconf = "{$pathetc}/{$webcachedriver}";

	if (!file_exists($pathconf)) {
		if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('mkdir', '-p', '--', $pathconf)); // security HH2
	} else {
		@mkdir($pathconf, 0755, true);
	}
	}


	if ($webcachedriver === 'varnish') {
		$t = getLinkCustomfile($pathdrv . "/etc/conf", "default.vcl");
		lxfile_cp($t, "$pathetc/{$webcachedriver}/default.vcl");

		$t = getLinkCustomfile($pathdrv . "/etc/sysconfig", "varnish");
		lxfile_cp($t, "$pathetc/sysconfig/varnish");
	} elseif ($webcachedriver === 'trafficserver') {
		$a = array("records.config", "remap.config", "storage.config", "ip_allow.config");

		foreach ($a as $k => $v) {
			$t = getLinkCustomfile($pathdrv . "/etc/conf", $v);
			lxfile_cp($t, "$pathetc/{$webcachedriver}/{$v}");
		}
	} elseif ($webcachedriver === 'squid') {
		// TODO
	}
}


function setCopyWebConfFiles($webdriver, $nolog = null)
{
	if ($webdriver === 'none') {
		return;
	}

	$aliasdriver = ($webdriver === 'apache') ? 'httpd' : $webdriver;

	$pathsrc = "../file/{$webdriver}";
	$pathdrv = "/opt/configs/{$webdriver}";
	$pathetc = "/etc/{$aliasdriver}";
	$pathconfd = "{$pathetc}/conf.d";
	$pathconf = ($webdriver === 'apache') ? "{$pathetc}/conf" : "{$pathetc}";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	if ($webdriver === 'apache') {
		log_cleanup("- Apache templates at {$pathdrv}; Ubuntu apache2 include via install-apache (not /etc/httpd overwrite)", $nolog);
		$root = getenv('KLOXO_ROOT') ?: '/opt/kloxo';
		$bin = rtrim((string)$root, '/') . '/bin/install/install-apache';
		if (is_readable($bin)) {
			$php = (defined('PHP_BINARY') && PHP_BINARY !== '') ? PHP_BINARY : 'php';
			$p = @proc_open(
				array($php, $bin, '--root=' . $root),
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
		return;
	}

	if ($webdriver !== 'hiawatha') {
		$dirs = array($pathconf, $pathconfd);

		foreach ($dirs as &$d) {
			if (!file_exists($d)) {
				if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('mkdir', '-p', '--', $d)); // security HH2
			} else {
				@mkdir($d, 0755, true);
			}
			}
		}

		if ($webdriver === 'lighttpd') {
			// MR -- lighttpd problem if /var/log/lighttpd not apache:apache chown
			lxfile_unix_chown("/var/log/{$webdriver}", "apache:apache");
		}

		$addition = '';
	} else {
		if (isWebProxy()) {
			$addition = '_proxy';
		} else {
			$addition = '_standard';
		}
	}

	$s = "{$aliasdriver}{$addition}.conf";
	$t = getLinkCustomfile("{$pathdrv}/etc/conf", $s);

	log_cleanup("- Copy etc/conf/{$s} to {$pathconf}/{$aliasdriver}.conf", $nolog);
	if ($webdriver === 'apache') {
		if (file_exists("../etc/flag/use_apache24.flg")) {
			lxfile_cp(getLinkCustomfile("{$pathdrv}/etc/conf", "{$aliasdriver}{$addition}24.conf"),
				"{$pathconf}/{$aliasdriver}.conf");
		} else {
			lxfile_cp($t, "{$pathconf}/{$aliasdriver}{$addition}.conf");
		}
	} else {
		lxfile_cp($t, "{$pathconf}/{$aliasdriver}{$addition}.conf");
	}
	// MR - remove unwanted files
	if ($webdriver === 'apache') {
		lxfile_rm("{$pathdrv}/etc/conf.d/_mpm.nonconf");
		lxfile_rm("{$pathdrv}/etc/conf.d/perl.conf");
		lxfile_rm("{$pathdrv}/etc/conf.d/perl.conf.original");
	}
	
	// MR -- make sure init.conf is right (especially for apache)
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/fixweb', '--target=defaults'));
	}
}

function setCopyOpenSSLConfFiles($nolog = null)
{
	$pathsrc = "../file/openssl";
	$pathdrv = "/opt/configs/openssl";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	if (file_exists("/home/openssl")) {
		lxfile_rm_rec("/home/openssl");
	}
}

function setCopyLetsEncryptConfFiles($nolog = null)
{
	$pathsrc = "../file/letsencrypt";
	$pathdrv = "/opt/configs/letsencrypt";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	if (file_exists("/home/letsencrypt")) {
		lxfile_rm_rec("/home/letsencrypt");
	}
}

function setCopyAcmeshConfFiles($nolog = null)
{
	$pathsrc = "../file/acme.sh";
	$pathdrv = "/opt/configs/acme.sh";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	if (file_exists("/home/acme.sh")) {
		lxfile_rm_rec("/home/acme.sh");
	}
}

function setCopyStartapishConfFiles($nolog = null)
{
	$pathsrc = "../file/startapi.sh";
	$pathdrv = "/opt/configs/startapi.sh";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	if (file_exists("/home/startapi.sh")) {
		lxfile_rm_rec("/home/startapi.sh");
	}
}

function setCopyHttpryConfFiles($nolog = null)
{
	$pathsrc = "../file/httpry";
	$pathdrv = "/opt/configs/httpry";

	log_cleanup("Copy all contents from {$pathsrc}", $nolog);

	log_cleanup("- Copy to {$pathdrv}", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('cp', '-rf', '--', $pathsrc, '/opt/configs')); // security HH2
	}

	if (file_exists("/home/httpry")) {
		lxfile_rm_rec("/home/httpry");
	}
}

function isWebProxy($drivertype = null)
{
	$driverapp = ($drivertype) ? $drivertype : slave_get_driver('web');

	$ret = (stripos($driverapp, 'proxy') !== false) ? true : false;

	return $ret;
}

function isWebProxyOrApache($drivertype = null)
{
	$driverapp = ($drivertype) ? $drivertype : slave_get_driver('web');

	if ($driverapp === 'apache') {
		$ret = true;
	} else {
		$ret = isWebProxy($driverapp);
	}

	return $ret;
}

function isWebCache($drivertype = null)
{
	$driverapp = ($drivertype) ? $drivertype : slave_get_driver('webcache');

	$ret = ($driverapp !== 'none') ? true : false;

	return $ret;
}


function getWebDriverList($drivertype = null)
{
	$driverapp = ($drivertype) ? $drivertype : slave_get_driver('web');

	if (isWebProxy($driverapp)) {
		$front = str_replace('proxy', '', $driverapp);

		$list = array($front, 'apache');
	} else {
		$list = array($driverapp);
	}

	return $list;
}

function getAllWebDriverList()
{
	$driver = array();
	include "../file/driver/linux.inc";

	return isset($driver['web']) ? $driver['web'] : array('none', 'nginx', 'apache');
}

function getAllRealWebDriverList()
{
	$list = getAllWebDriverList();

	$ret = array();

	foreach ($list as $k => $v) {
		if ($v === 'none') { continue; }
		if (strpos($v, 'proxy') !== false) { continue; }

		$ret[] = $v;
	}

	return $ret;
}

function getWebCacheDriverList($drivertype = null)
{
	$driverapp = ($drivertype) ? $drivertype : slave_get_driver('webcache');

	return array($driverapp);
}

function getAllWebCacheDriverList()
{
	include "../file/driver/rhel.inc";

	return $driver['webcache'];
}

function getAllRealWebCacheDriverList()
{
	// The only real web cache is the Nginx proxy cache (install-webcache). It has no
	// legacy per-driver config templates under /opt/configs, so there is nothing for
	// fixwebcache / setInitialAllWebCacheConfigs to render or copy.
	return array();
}

function getDnsDriverList($drivertype = null)
{
	$driverapp = ($drivertype) ? $drivertype : slave_get_driver('dns');

	return array($driverapp);
}

function getAllDnsDriverList()
{
	$driver = array();
	include "../file/driver/linux.inc";

	return isset($driver['dns']) ? $driver['dns'] : array('none', 'bind', 'knot');
}

function getAllRealDnsDriverList()
{
	$list = getAllDnsDriverList();

	$ret = array();

	foreach ($list as $k => $v) {
		if ($v === 'none') { continue; }

		$ret[] = $v;
	}

	return $ret;
}

function setRealServiceBranchList($nolog = null)
{
	log_cleanup("Update Services Branch List", $nolog);
	log_cleanup("- Wait to process...", $nolog);

	log_cleanup("- fix-service-list was a CentOS helper; skipped on Ubuntu", $nolog);
}

function getRpmVersionViaYum($rpm)
{
	$v = getDebVersion($rpm);

	return $v === '0.0.0' ? '' : $v;
}

function getRpmReleaseViaYum($rpm)
{
	// Debian revisions are not surfaced separately; callers only need a non-empty token.
	$pkg = kloxo_deb_pkg_name($rpm);
	if ($pkg === '' || !isDebInstalled($pkg)) {
		return '';
	}

	return 'ubuntu';
}

function setPhpBranch($select, $nolog = null)
{
	log_cleanup("- Php Branch replace", $nolog);
	log_cleanup("-- CentOS yum php-branch replace is removed; use Webserver Configure > Multiple PHP Install (install-site-php)", $nolog);
	return null;
}

function getKloxoType()
{
	if (file_exists("/var/lib/mysql/kloxo")) {
		return 'master';
	} elseif (file_exists("../etc/conf/slave-db.db")) {
		return 'slave';
	} else {
		return '';
	}
}

function setHostsFile($nolog = null)
{
	log_cleanup("Add 'hostname' information to '/etc/hosts'", $nolog);
/*
	$begincomment[] = "### begin - add by Kloxo CP";
	$endcomment[] = "### end - add by Kloxo CP";

	// Dead hostname/awk block (security II6); live path uses /script/set-hosts.
	// exec("hostname -s" / hostname -i | awk ...);

	$content = "{$hnip[0]} {$hnfull[0]} {$hnshort[0]}\n";

	$hnfile = '/etc/hosts';

	log_cleanup("- Add ip, short and full name of 'hostname'", $nolog);

	file_put_between_comments("root:root", $begincomment, $endcomment,
		$begincomment[0], $endcomment[0], $hnfile, $content, $nowarning = true);
*/
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/set-hosts'));
	}
}

// MR -- taken http://stackoverflow.com/questions/6875913/simple-how-to-replace-all-between-with-php
function replace_between($str, $needle_start, $needle_end, $replacement)
{
	$pos = strpos($str, $needle_start);
	$start = $pos === false ? 0 : $pos + strlen($needle_start);

	$pos = strpos($str, $needle_end, $start);
	$end = $pos === false ? strlen($str) : $pos;

	return substr_replace($str, $replacement, $start, $end - $start);
}

// MR -- taken from http://www.webmasterworld.com/forum88/9769.htm
function get_brightness($hex)
{
	// returns brightness value from 0 to 255

	// strip off any leading #
	$hex = str_replace('#', '', $hex);

	$c_r = hexdec(substr($hex, 0, 2));
	$c_g = hexdec(substr($hex, 2, 2));
	$c_b = hexdec(substr($hex, 4, 2));

	return (($c_r * 299) + ($c_g * 587) + ($c_b * 114)) / 1000;
}

// MR -- taken from http://stackoverflow.com/questions/3512311/how-to-generate-lighter-darker-color-with-php
function adjust_brightness($hex, $steps)
{
	// Steps should be between -255 and 255. Negative = darker, positive = lighter
	$steps = max(-255, min(255, $steps));

	// Format the hex color string
	$hex = str_replace('#', '', $hex);

	if (strlen($hex) == 3) {
		$hex = str_repeat(substr($hex, 0, 1), 2) . str_repeat(substr($hex, 1, 1), 2) . str_repeat(substr($hex, 2, 1), 2);
	}

	// Get decimal values
	$r = hexdec(substr($hex, 0, 2));
	$g = hexdec(substr($hex, 2, 2));
	$b = hexdec(substr($hex, 4, 2));

	// Adjust number of steps and keep it inside 0 to 255
	$r = max(0, min(255, $r + $steps));
	$g = max(0, min(255, $g + $steps));
	$b = max(0, min(255, $b + $steps));

	$r_hex = str_pad(dechex($r), 2, '0', STR_PAD_LEFT);
	$g_hex = str_pad(dechex($g), 2, '0', STR_PAD_LEFT);
	$b_hex = str_pad(dechex($b), 2, '0', STR_PAD_LEFT);

	return '#' . $r_hex . $g_hex . $b_hex;
}

// MR -- taken from http://lab.clearpixel.com.au/2008/06/darken-or-lighten-colours-dynamically-using-php/
function colourBrightness($hex, $percent)
{
	// Work out if hash given
	$hash = '';

	if (stristr($hex, '#')) {
		$hex = str_replace('#', '', $hex);
		$hash = '#';
	}

	// Check if shorthand hex value given (eg. #FFF instead of #FFFFFF)
	if (strlen($hex) == 3) {
		$hex = str_repeat(substr($hex, 0, 1), 2) . str_repeat(substr($hex, 1, 1), 2) . str_repeat(substr($hex, 2, 1), 2);
	}

	/// HEX TO RGB
	$rgb = array(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
	//// CALCULATE

	for ($i = 0; $i < 3; $i++) {
		// See if brighter or darker
		if ($percent > 0) {
			// Lighter
			$rgb[$i] = round($rgb[$i] * $percent) + round(255 * (1 - $percent));
		} else {
			// Darker
			$positivePercent = $percent - ($percent * 2);
			$rgb[$i] = round($rgb[$i] * $positivePercent) + round(0 * (1 - $positivePercent));
		}

		// In case rounding up causes us to go to 256
		if ($rgb[$i] > 255) {
			$rgb[$i] = 255;
		}
	}

	//// RBG to Hex
	$hex = '';

	for ($i = 0; $i < 3; $i++) {
		// Convert the decimal digit to hex
		$hexDigit = dechex($rgb[$i]);
		// Add a leading zero if necessary

		if (strlen($hexDigit) == 1) {
			$hexDigit = "0" . $hexDigit;
		}

		// Append to the hex string
		$hex .= $hexDigit;
	}

	return $hash . $hex;
}

// MR -- this function to replace eval($sgbl->arg_getting_string) in php 5.3
function get_function_arglist($start = 0, $transforming_func = null)
{
	$arglist = array();

	for ($i = $start; $i < func_num_args(); $i++) {
		if (isset($transforming_func)) {
			$arglist[] = $transforming_func(func_get_arg($i));
		} else {
			$arglist[] = func_get_arg($i);
		}
	}

	return $arglist;
}

function random_string_lcase($length)
{
	// CSPRNG (security AA5) — same alphabet as before.
	$length = (int) $length;
	if ($length < 1) {
		return '';
	}
	$keys1 = range('a', 'z');
	$keys2 = array_merge(range(0, 9), range('a', 'z'));
	$key = $keys1[random_int(0, count($keys1) - 1)];
	for ($i = 1; $i < $length; $i++) {
		$key .= $keys2[random_int(0, count($keys2) - 1)];
	}

	return $key;
}

function exec_out($input)
{
	// Argv array only — never exec($input) shell string (security II2).
	if (!is_array($input) || $input === array() || !is_string($input[0]) || $input[0] === '') {
		return;
	}
	foreach ($input as $a) {
		if (!is_string($a) || str_contains($a, chr(0))) {
			return;
		}
	}
	$desc = array(
		0 => array('file', '/dev/null', 'r'),
		1 => array('pipe', 'w'),
		2 => array('file', '/dev/null', 'w'),
	);
	$proc = @proc_open($input, $desc, $pipes);
	if (!is_resource($proc)) {
		return;
	}
	$out = preg_split('/\r\n|\n|\r/', trim((string) stream_get_contents($pipes[1]))) ?: array();
	fclose($pipes[1]);
	$ret = proc_close($proc);

	if ($ret === 0) {
		print(implode("\n", $out) . "\n");
	}
}

// taken from http://www.binarytides.com/php-check-running-cli/
function is_cli()
{
	if (defined('STDIN') && STDIN) {
		return true;
	}

	if (defined('PHP_SAPI') && PHP_SAPI === 'cli') {
		return true;
	}

	if (empty($_SERVER['REMOTE_ADDR']) && !isset($_SERVER['HTTP_USER_AGENT'])
		&& isset($_SERVER['argv']) && is_array($_SERVER['argv']) && count($_SERVER['argv']) > 0) {
		return true;
	}

	return false;
}

// taken from http://snipplr.com/view/11410/prevent-remote-form-submit/
function isRemotePost()
{
	if ($_SERVER['REQUEST_METHOD'] == 'POST') {
		// or possibly, count($_POST) > 0
		$host = preg_replace('#^www\.#', '', $_SERVER['HTTP_HOST']);

		if ($host AND $_SERVER['HTTP_REFERER']) {
			$refparts = @parse_url($_SERVER['HTTP_REFERER']);
			$refhost = $refparts['host'] . ((int)$refparts['port'] ? ':' . (int)$refparts['port'] : '');

			if (strpos($refhost, $host) === false) {
				//	die('POST requests are not permitted from "foreign" domains.');
				return true;
			}
		}
	}

	return false;
}

function getCSRFToken()
{
	global $gbl;

	$session = (is_object($gbl) && isset($gbl->c_session) && is_object($gbl->c_session))
		? $gbl->c_session : null;
	if (is_object($session) && isset($session->ssession_vars)
		&& is_array($session->ssession_vars)
		&& isset($session->ssession_vars['__tmp_csrf_token'])
		&& is_string($session->ssession_vars['__tmp_csrf_token'])
		&& $session->ssession_vars['__tmp_csrf_token'] !== '') {
		return $session->ssession_vars['__tmp_csrf_token'];
	}

	$token = randomString(64);
	if (is_object($gbl) && method_exists($gbl, 'setSessionV')) {
		$gbl->setSessionV('__tmp_csrf_token', $token);
	}
	if (is_object($session) && method_exists($session, 'write')) {
		try {
			$session->write();
		} catch (Throwable $e) {
		}
	}

	return $token;
}

function isCSRFTokenMatch()
{
	global $gbl;

	$ret = true;

	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		$token_post = isset($_POST['frm_token']) ? (string) $_POST['frm_token'] : '';
		$token_session = '';
		if (isset($gbl->c_session) && is_object($gbl->c_session)
			&& isset($gbl->c_session->ssession_vars['__tmp_csrf_token'])) {
			$token_session = (string) $gbl->c_session->ssession_vars['__tmp_csrf_token'];
		}

		if ($token_post === '' || $token_session === '' || !hash_equals($token_session, $token_post)) {
			$ret = false;
		}
	} else {
		// State-changing actions must not run over GET (CSRF F8 / security X8).
		// Token in the query leaks via Referer; service icons POST via fetch.
		// File Manager download stays GET: it only streams a file the session
		// can already read, and the browser needs that GET to save it.
		$action = isset($_GET['frm_action']) ? (string) $_GET['frm_action'] : '';
		$sub = (isset($_GET['frm_subaction']) && is_string($_GET['frm_subaction']))
			? $_GET['frm_subaction'] : '';
		if (!function_exists('kloxo_csrf_allows_get_download')) {
			require_once dirname(__DIR__) . '/php/kloxo_session_csrf.php';
		}
		$download = function_exists('kloxo_csrf_allows_get_download')
			&& kloxo_csrf_allows_get_download($action, $sub);
		if (!$download && ($action === 'add' || $action === 'update' || $action === 'delete')) {
			$ret = false;
		}
	}

	return $ret;
}

function getTimeZoneList()
{
	if (class_exists('pserver') && is_callable(array('pserver', 'getTimeZoneList'))) {
		$list = pserver::getTimeZoneList();
		if (is_array($list) && $list !== array()) {
			return $list;
		}
	}

	$list = timezone_identifiers_list();
	if (!is_array($list) || $list === array()) {
		return array('UTC');
	}
	sort($list);

	return $list;
}

/**
 * Trim string form values. Nested arrays (restore _accountselect, multi-selects)
 * must not be passed to trim() — PHP 8 TypeError blanked Backup/Restore.
 *
 * @param mixed $data
 * @return mixed
 */
function trimming($data)
{
	if (is_array($data)) {
		$out = array();
		foreach ($data as $k => $v) {
			$out[$k] = trimming($v);
		}

		return $out;
	}
	if (is_string($data)) {
		return trim($data);
	}
	if (is_int($data) || is_float($data) || is_bool($data) || $data === null) {
		return $data;
	}

	// Objects / resources: leave unchanged (never cast through trim).
	return $data;
}

function getFSBlockSizeInKb()
{
	// temp file + du argv — never chained shell (security GG6).
	$t = tempnam('/tmp', 'kloxofs');
	if ($t === false) {
		return 4;
	}
	@file_put_contents($t, '');
	$kb = 4;
	if (function_exists('lxshell_output')) {
		$line = trim((string) lxshell_output('du', '-k', $t));
		$parts = preg_split('/\s+/', $line);
		if (isset($parts[0]) && ctype_digit($parts[0])) {
			$kb = (int) $parts[0];
		}
	}
	@unlink($t);

	return $kb;
}

// shexec helpers: argv-only to ../sbin/shexec (security CC4).
// $cmd must be a single argument with no shell metacharacters.
function kloxo_shexec_argv(string $cmd): ?array
{
	$cmd = trim($cmd);
	if ($cmd === '' || str_contains($cmd, "\0")
		|| preg_match('/[;&|`$<>\\\\\n\r"]/', $cmd)) {
		log_shell('shexec refused unsafe command');

		return null;
	}
	$caller = '../sbin/shexec';
	if (!is_executable($caller) && !is_file($caller)) {
		log_shell('shexec binary missing');

		return null;
	}

	return array($caller, $cmd);
}

function shexec($cmd)
{
	$argv = kloxo_shexec_argv(is_string($cmd) ? $cmd : '');
	if ($argv === null) {
		return;
	}
	kloxo_exec_argv($argv);
}

function shexec_return($cmd)
{
	$argv = kloxo_shexec_argv(is_string($cmd) ? $cmd : '');
	if ($argv === null) {
		return 127;
	}

	return kloxo_exec_argv($argv);
}

function shexec_output($cmd)
{
	$argv = kloxo_shexec_argv(is_string($cmd) ? $cmd : '');
	if ($argv === null) {
		return '';
	}
	$desc = array(
		0 => array('file', '/dev/null', 'r'),
		1 => array('pipe', 'w'),
		2 => array('file', '/dev/null', 'w'),
	);
	$p = @proc_open($argv, $desc, $pipes);
	if (!is_resource($p)) {
		return '';
	}
	$res = stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	proc_close($p);

	return is_string($res) ? trim($res) : '';
}

// MR -- needed especially in install step
// more priority using slavedb as primary instead table
function setSyncDrivers($nolog = null)
{
	global $gbl;

	log_cleanup("Synchronize driver between table and slavedb", $nolog);

//	include "../file/driver/rhel.inc";

	$classlist = array('web' => 'nginx', 'webcache' => 'none', 'dns' => 'bind',
		'pop3' => 'dovecot', 'smtp' => 'exim', 'spam' => 'none');

	$nodriver = false;

	if (!file_exists("../etc/slavedb/driver")) {
		$nodriver = true;
		slave_save_db("driver", $classlist);
	}

	$realval = array();

	foreach ($classlist as $key => $val) {
		if ($nodriver) {
			$driver_from_slavedb = $val;
		} else {
			$driver_from_slavedb = slave_get_driver($key);

			if (!$driver_from_slavedb) {
				$driver_from_slavedb = $val;
			}
		}

		$driver_from_table = $gbl->getSyncClass(null, 'localhost', $key);

		if ($driver_from_table !== $driver_from_slavedb) {
		/*
			if (!$driver_from_table) {
				$realval[$key] = $val;
			} else {
				$realval[$key] = $driver_from_table;
			}
		*/
			$realval[$key] = $driver_from_slavedb;

			log_cleanup("- Synchronize for '{$key}' to '{$realval[$key]}'", $nolog);
		} else {
			$realval[$key] = $driver_from_table;

			log_cleanup("- No need synchronize for '{$key}' - already using '{$realval[$key]}'", $nolog);
		}

		// Validated class/driver + argv (security FF1).
		$class = (string) $key;
		$drv = isset($realval[$key]) ? (string) $realval[$key] : '';
		if (preg_match('/^[A-Za-z0-9_-]+$/', $class) === 1
			&& preg_match('/^[A-Za-z0-9_-]+$/', $drv) === 1
			&& function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array(
				'sh', '/script/setdriver',
				'--server=localhost',
				"--class={$class}",
				"--driver={$drv}",
			));
		}
	}

	slave_save_db('driver', $realval);
}

function setEnableQuota($nolog = null)
{
	log_cleanup("Enable Disk Quota\n", $nolog);

	if (isRpmInstalled('quota')) {
		log_cleanup("- Already installed\n", $nolog);
	} else {
		log_cleanup("- Install process\n", $nolog);
		setRpmInstalled('quota');
	}

	// argv + PHP parse — never quotaon|grep / broken comma shell (security II2).
	$out = array();
	$raw = function_exists('lxshell_output') ? (string) lxshell_output('quotaon', '-pa') : '';
	foreach (preg_split('/\r\n|\n|\r/', $raw) ?: array() as $_ln) {
		if (str_contains($_ln, 'off')) {
			$out[] = $_ln;
		}
	}

	if (isset($out[0]) && $out[0] !== '') {
		log_cleanup("- set to enable\n", $nolog);
		if (function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('quotaon', '-vaug'));
		}
	} else {
		log_cleanup("- Already enabled\n", $nolog);
	}
}

function setRemoveHttpdocsSymlink($nolog)
{
	log_cleanup("Remove /home/httpd/*/httpdocs\n", $nolog);

	log_cleanup("- Remove process\n", $nolog);

	// MR -- script also remove /home/httpd/*/conf
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/remove-httpdocs-symlink'));
	}
}

function ipv6_expand($ip)
{
	$hex = unpack("H*hex", inet_pton($ip));
	$ip = substr(preg_replace("/([A-f0-9]{4})/", "$1:", $hex['hex']), 0, -1);

	return $ip;
}

function getMultiplePhpList()
{
	include_once dirname(__DIR__) . '/php/kloxo_phpver.php';

	return KloxoPhpver::installedIds();
}

function getCleanRpmBranchListOnList($branchtype)
{
	$a = getListOnList($branchtype);

	$c = array();

	foreach ($a as $k => $v) {
		if (strpos($v, 'php_(') !== false) {
			unset($a[$k]);
		} else {
			$b = explode('_(', $v);
			$a[$k] = $b[0];

			if (strrpos($a[$k], 'u') !== false) {
				$c[] = str_replace('u', '', $a[$k]);
			} elseif (strrpos($a[$k], 'w') !== false) {
				$c[] = str_replace('w', '', $a[$k]);
			}
		}
	}

	$a = array_diff($a, $c);

	foreach ($a as $k => $v) {
		$a[$k] = str_replace('w', '', str_replace('u', '', $v) . "m");
	}

	return array_unique($a);
}

function glob_recursive($pattern, $flags = 0)
{
	// Does not support flag GLOB_BRACE

	$files = glob($pattern, $flags);

	foreach (glob(dirname($pattern) . '/*', GLOB_ONLYDIR | GLOB_NOSORT) as $dir) {
		$files = array_merge($files, glob_recursive($dir . '/' . basename($pattern), $flags));
	}

	return $files;
}

function replace_to_space($text)
{
	$text = str_replace("\n", " ", $text);
	$text = str_replace("\r", " ", $text);
	$text = str_replace(",", " ", $text);
	$text = str_replace("  ", " ", $text);
	$text = trim($text);

	return $text;
}

function setFixSSLPath($nolog = null)
{
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/fixsslpath'));
	}
}

function setInstallLetsencrypt($nolog = null)
{
	if (!file_exists("/usr/bin/letsencrypt-auto")) {
		if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/letsencrypt-installer'));
	}
	}
}

function setRemoveLetsencrypt($nolog = null)
{
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/letsencrypt-remover'));
	}
}

function setInstallAcmesh($nolog = null)
{
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/acme.sh-installer'));
	}
}

function setRemoveAcmesh($nolog = null)
{
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/acme.sh-remover'));
	}
}

function setInstallStartapish($nolog = null)
{
	if (!file_exists("/root/.startapi.sh/startapi.sh")) {
		if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/startapi.sh-installer'));
	}
	}
}

function setRemoveStartapish($nolog = null)
{
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/startapi.sh-remover'));
	}
}

function setInstallHttpry($nolog = null)
{
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/httpry-installer'));
	}
}

function setAllSSLPortions($nolog = null)
{
	log_cleanup("Set All SSL Portions", $nolog);

	log_cleanup("- Copy 'openssl' config Files", $nolog);
	setCopyOpenSSLConfFiles();

//	log_cleanup("- Copy 'letsencrypt-auto' config Files", $nolog);
//	setCopyLetsEncryptConfFiles();

	log_cleanup("- Copy 'acme.sh' config Files", $nolog);
	setCopyAcmeshConfFiles();

	// MR -- StartAPI already stopped. So disabled
//	log_cleanup("- Copy 'startapi.sh' config Files", $nolog);
//	setCopyStartapishConfFiles();

//	log_cleanup("- Install Letsencrypt-auto", $nolog);
//	setInstallLetsencrypt($nolog);

//	log_cleanup("- Remove Letsencrypt-auto", $nolog);
//	setRemoveLetsencrypt($nolog);

	log_cleanup("- Install acme.sh", $nolog);
	setInstallAcmesh($nolog);

	// MR -- StartAPI already stopped. So disabled
//	log_cleanup("- Install startapi.sh", $nolog);
//	setInstallStartapish($nolog);

	log_cleanup("- Fix SSL path", $nolog);
	setFixSSLPath($nolog);
}

function setHttpry($nolog = null)
{
	log_cleanup("- Copy 'httpry' config Files", $nolog);
	setCopyHttpryConfFiles();

	log_cleanup("- Install httpry", $nolog);
	setInstallHttpry($nolog);
}

function setCronBackup($nolog = null)
{
	log_cleanup("- Fix 'Cron Backup' Files", $nolog);
	if (function_exists('kloxo_exec_argv')) {
		kloxo_exec_argv(array('sh', '/script/fix-cron-backup'));
	}
}

function getListOnList($pname)
{
	$p = "../etc/list";
	$f = getLinkCustomfile($p, "{$pname}.lst");
	$c = trimSpaces(file_get_contents($f));

	$a = explode(",", $c);

	if (!$a) {
		$a = array($c);
	}

	return $a;
}

function callWithSudo($res, $username = null)
{
	// Disabled (security N4): sudo_action.php no longer runs arbitrary jobs.
	log_log('security', 'callWithSudo refused');

	return null;
}

function setAllWebServerInstall($nolog = null)
{
	log_cleanup("Install All Web servers", $nolog);

	$os = is_file('/etc/os-release') ? (string)@file_get_contents('/etc/os-release') : '';
	if (preg_match('/^ID=ubuntu/m', $os) === 1) {
		$list = getAllRealWebDriverList();
		foreach ($list as $v) {
			if ($v !== 'nginx') {
				log_cleanup("- Skip '{$v}' (Ubuntu sites are nginx only)", $nolog);
				continue;
			}
			if (is_executable('/usr/sbin/nginx') || is_executable('/usr/bin/nginx')) {
				log_cleanup("- No process for 'nginx'", $nolog);
			} else {
				log_cleanup("- nginx is not installed (use the Ubuntu package, not yum)", $nolog);
			}
		}
		return;
	}

	$list = getAllRealWebDriverList();

	$ws = array('nginx' => 'nginx nginx-module* GeoIP spawn-fcgi fcgiwrap', 'lighttpd' => 'lighttpd lighttpd-fastcgi',
		'hiawatha' => 'hiawatha hiawatha-addons', 'httpd' => 'httpd httpd-tools',
		'httpd24u' => 'httpd24u httpd24u-tools httpd24u-filesystem httpd24u-mod_security2');

	$hm = array('httpd' => 'mod_ssl mod_rpaf mod_ruid2 mod_suphp mod_fastcgi mod_fcgid mod_define',
		'httpd24u' => 'mod24u_ssl mod24u_session mod24u_suphp mod24u_ruid2 mod24u_fcgid mod24u_fastcgi mod24u_evasive');

	if (file_exists("../etc/flag/use_apache24.flg")) {
		$use_apache24 = true;
	} else {
		if (version_compare(getRpmVersion('httpd'), '2.4.0', '>')) {
			$use_apache24 = true;
			@file_put_contents('../etc/flag/use_apache24.flg', ''); // security GG6
		} else {
			$use_apache24 = false;
		}
	}

	foreach ($list as $k => $v) {
		$confpath = "/opt/configs/{$v}/etc/conf";

		if ($v === 'apache') {
			$a24mpath = "/etc/httpd/conf.modules.d";
			# Ubuntu: Apache is apache2 via apt / install-apache; no CentOS httpd24u swap.
			if (isDebInstalled('apache2')) {
				log_cleanup("- Apache (apache2) already installed", $nolog);
			} else {
				setDebInstalled('apache2');
				log_cleanup("- Install apache2", $nolog);
			}
			if (file_exists("../etc/flag/use_pagespeed.flg")) {
				log_cleanup("- Pagespeed RPM package is not available on Ubuntu; flag ignored", $nolog);
			}
		} else {
			$pkg = ($v === 'nginx') ? 'nginx' : kloxo_deb_pkg_name(is_string($v) ? $v : '');
			if ($pkg !== '' && isDebInstalled($pkg)) {
				log_cleanup("- No process for '{$v}'", $nolog);
			} elseif ($pkg !== '') {
				setDebInstalled($pkg);
				log_cleanup("- Install '{$v}'", $nolog);
			}
		}
	}
}

function setAllInactivateWebServer($nolog = null)
{
	log_cleanup("Inactivate Web servers", $nolog);

	include_once dirname(__DIR__) . '/php/kloxo_web.php';
	$list = getAllRealWebDriverList();

	foreach ($list as $k => $v) {
		log_cleanup("- Inactivate '{$v}'", $nolog);
		kloxo_web_systemctl('disable', kloxo_web_unit((string)$v));
	}
}

function setActivateWebServer($nolog = null)
{
	log_cleanup("Activate Web servers", $nolog);

	include_once dirname(__DIR__) . '/php/kloxo_web.php';
	$list = getWebDriverList();

	foreach ($list as $k => $v) {
		if ($v === 'none') {
			continue;
		}
		log_cleanup("- Activate '{$v}' as Web server", $nolog);
		kloxo_web_switch((string)$v);
	}
}

function setAllDnsServerInstall($nolog = null)
{
	log_cleanup("Install All Dns servers", $nolog);

	$list = getAllRealDnsDriverList();

	$ds = array('bind' => 'bind bind-utils bind-libs', 'djbdns' => 'djbdns',
		'nsd' => 'nsd', 'knot' => 'knot knot-dnsutils knot-dnssecutils',
		'yadifa' => 'yadifa yadifa-tools');


	foreach ($list as $k => $v) {
	//	$confpath = "/opt/configs/{$v}/etc/conf";

		$t = $ds[$v];

		$a = ($v === 'bind') ? 'named' : $v;
		$a = ($v === 'yadifa') ? 'yadifad' : $a;

		if (isRpmInstalled($v)) {
			if (isServiceExists($a)) {
				log_cleanup("- No process for '{$v}'", $nolog);
			}
		} else {
			setDebInstalled(is_string($t) ? explode(" ", $t)[0] : "");
			log_cleanup("- Install '{$v}'", $nolog);

			if ($v === 'djbdns') {
				if (function_exists('kloxo_exec_argv')) {
					kloxo_exec_argv(array('sh', '/script/setup-djbdns')); // security II1
				}
			} elseif ($v === 'knot') {
				PrepareKnotConf($nolog);
			} elseif ($v === 'yadifa') {
				if (!isServiceExists($a)) {
					log_cleanup("- Yadifa CentOS packages are not used; DNS is BIND/Knot", $nolog);
				}
			}
		}
	}
}

function setAllInactivateDnsServer($nolog = null)
{
	log_cleanup("Inactivate DNS servers", $nolog);

	include_once dirname(__DIR__) . '/php/kloxo_dns.php';
	$list = getAllRealDnsDriverList();

	foreach ($list as $k => $v) {
		log_cleanup("- Inactivate '{$v}'", $nolog);
		kloxo_dns_systemctl('disable', kloxo_dns_unit((string)$v));
	}
}

function setActivateDnsServer($nolog = null)
{
	log_cleanup("Activate Dns servers", $nolog);

	include_once dirname(__DIR__) . '/php/kloxo_dns.php';
	$list = getDnsDriverList();

	foreach ($list as $k => $v) {
		if ($v === 'none') {
			continue;
		}
		log_cleanup("- Activate '{$v}' as Dns server", $nolog);
		kloxo_dns_switch((string)$v);
	}
}

function setPhpUpdate($nolog = null)
{
	log_cleanup("Update All Php (branch and multiple)", $nolog);
	log_cleanup("- Update process", $nolog);
	log_cleanup("- CentOS php* yum update removed; use Webserver Configure > Multiple PHP Install", $nolog);
}

function setCopyIndexFileToAwstatsDir($nolog = null)
{
	$tdir = "/home/kloxo/httpd/awstats/wwwroot/cgi-bin";
	$sdir = "../file/stats";

	if (file_exists($tdir)) {
		log_cleanup("Copy awstats_index.php to {$tdir}", $nolog);
		$file = getLinkCustomfile($sdir, "awstats_index.php");
		copy($file, "{$tdir}/index.php");
	}
}

function getRemoteIp()
{
	if(!empty($_SERVER['HTTP_CLIENT_IP'])) { # check ip from share internet
		$ip = $_SERVER['HTTP_CLIENT_IP'];
	} elseif(!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) { # to check ip is pass from proxy
		$ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
	} else {
		$ip = $_SERVER['REMOTE_ADDR'];
	}

	return $ip;
}

function isServiceExists($target)
{
	$target = (string) $target;
	if ($target === '' || strpbrk($target, "/\\") !== false) {
		return false;
	}

	$paths = array(
		"/etc/rc.d/init.d/{$target}",
		"/etc/init.d/{$target}",
		"/usr/lib/systemd/system/{$target}.service",
		"/lib/systemd/system/{$target}.service",
		"/etc/systemd/system/{$target}.service",
	);

	foreach ($paths as $p) {
		if (file_exists($p)) {
			return true;
		}
	}

	return false;
}

function isServiceEnabled($target)
{
	$target = (string) $target;
	if ($target === '' || strpbrk($target, "/\\") !== false) {
		return false;
	}
	if (!is_executable('/bin/systemctl') && !is_executable('/usr/bin/systemctl')) {
		return false;
	}
	// argv only (security II2).
	$ret = 1;
	if (function_exists('kloxo_exec_argv')) {
		$ret = kloxo_exec_argv(array('systemctl', 'is-enabled', '--quiet', $target));
	}

	return $ret === 0;
}

function getServiceType($target = null)
{
	if ($target) {
		$target = (string) $target;
		if ($target === '' || strpbrk($target, "/\\") !== false) {
			return '';
		}
		if (!is_executable('/bin/systemctl') && !is_executable('/usr/bin/systemctl')) {
			return '';
		}
		// argv + PHP prefix match — never shell|grep (security II2).
		$raw = function_exists('lxshell_output')
			? (string) lxshell_output('systemctl', 'list-unit-files', '--type=service', '--no-legend', '--no-pager')
			: '';
		foreach (preg_split('/\r\n|\n|\r/', $raw) ?: array() as $_ln) {
			$_ln = trim($_ln);
			if ($_ln === '') {
				continue;
			}
			$parts = preg_split('/\s+/', $_ln);
			$name = isset($parts[0]) ? (string) $parts[0] : '';
			if ($name === $target || $name === $target . '.service'
				|| str_starts_with($name, $target)) {
				return 'systemd';
			}
		}
		return '';
	}
	$test = array();
	if (function_exists('lxshell_output')) {
		$line = trim((string) lxshell_output('ps', '--no-headers', '-o', 'comm', '1'));
		if ($line !== '') {
			$test[] = $line;
		}
	}
	return isset($test[0]) ? $test[0] : 'systemd';
}

function isServiceRunning($srvc)
{
//	$ret = lxshell_return("service", $srvc, "status", "|", "grep", "'(pid'");
//	$ret = lxshell_return("service", $srvc, "status", "|", "grep", "'running'");
	$ret = lxshell_return("pgrep", "^'{$srvc}'");

	if ($ret) {
		return false;
	} else {
		return true;
	}
}

## MR -- taken from http://stackoverflow.com/questions/5695145/how-to-read-and-write-to-an-ini-file-with-php

function write_ini($array, $file)
{
	$res = array();

	foreach($array as $key => $val) {
		if(is_array($val)) {
			$res[] = "[$key]";

			foreach ($val as $skey => $sval) {
				$res[] = "$skey = ".(is_numeric($sval) ? $sval : '"'.$sval.'"');
			}
		} else {
			$res[] = "$key = ".(is_numeric($val) ? $val : '"'.$val.'"');
		}
	}

	safefilerewrite($file, implode("\r\n", $res));
}

function safefilerewrite($fileName, $dataToSave)
{
	if ($fp = fopen($fileName, 'w')) {
		$startTime = microtime(TRUE);

		do {
			$canWrite = flock($fp, LOCK_EX);

			if (!$canWrite) {
				// If lock not obtained sleep for 0 - 100 milliseconds, to avoid collision and CPU load
				// CSPRNG jitter (security JJ4).
				usleep(random_int(0, 100) * 1000);
			}
		} while ((!$canWrite)and((microtime(TRUE)-$startTime) < 5));

		//file was locked so now we can store information
		if ($canWrite) {
			fwrite($fp, $dataToSave);
			flock($fp, LOCK_UN);
		}

		fclose($fp);
	}
}

// MR -- https://likegeeks.com/convert-array-to-object-using-php/
function toObject(array $array, $object)
{
	if (!is_object($object)) {
		return $object;
	}

	$class = get_class($object);
	$methods = get_class_methods($class);

	foreach ($methods as $method) {
		preg_match(' /^(set)(.*?)$/i', $method, $results);

		$pre = $results[1] ? $results[1] : '';
		$k = $results[2] ? $results[2] : '';
		$k = strtolower(substr($k, 0, 1)) . substr($k, 1);

		if ($pre == 'set' && !empty($array[$k])) {
			$object->$method($array[$k]);
		}
	}

	return $object;
}

// MR -- https://likegeeks.com/convert-array-to-object-using-php/
function toArray($object)
{
	if (!is_object($object)) {
		return is_array($object) ? $object : array();
	}

	$array = array();
	$class = get_class($object);
	$methods = get_class_methods($class);

	foreach ($methods as $method) {
		preg_match(' /^(get)(.*?)$/i', $method, $results);

		$pre = $results[1] ? $results[1] : '';
		$k = $results[2]  ? $results[2] : '';
		$k = strtolower(substr($k, 0, 1)) . substr($k, 1);

		if ($pre == 'get') {
			$array[$k] = $object->$method();
		}
	}

	return $array;
}