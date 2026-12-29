<?php

include_once "lib/html/linuxlib.php";
include_once "lib/linuxproglib.php";

// Don't remove this. This is used for slave upgrade.
function remotetestfunc()
{
}

define('S_IFDIR', 00040000);
define('S_ISUID', 00004000);
define('S_ISGID', 00002000);

// This is the only function that exectues during the initialization... 
// The rest of the whle library exists as functions that can be called... 
// Nothing gets executed on their own... Execept this.. 
// So it makes this sort of special... very special..

init_global();

function init_global()
{
	global $gbl, $sgbl, $ghtml;
	global $g_demo;

	$sgbl = new Sgbl();
	$gbl = new Gbl();
	$gbl->get();

//
// Turn on demo version by putting a empty file called demo in the etc dir
//
	if (lfile_exists("__path_program_etc/demo")) {
		$g_demo = 1;
	}
//
// ### LxCenter
//

// Check for Development/Debug version
// If file not exists, Production mode (-1)
// If file exists it can have the following numbers to enable
// 1  = Debug mode 1
// 2  = Debug mode 2
// 3  = Debug mode 3
// 4  = Debug mode 4
// 5  = Debug mode 5
// -1 = Turn Off and go to production mode

	check_for_debug("/commands.php");

// Disabled by LxCenter, we are not at PHP version with number 1 at postition N ( x.N.x )
//  $v = explode(".", PHP_VERSION);
//  if ($v[1] == "1" && $sgbl->isDebug()) {
//      date_default_timezone_set("UTC");
//  }

	$sgbl->method = ($sgbl->dbg >= 1) ? "get" : "post";
}

function debug_for_backend()
{
	global $gbl, $sgbl, $login, $ghtml;
	check_for_debug("/commands.php");
	if ($sgbl->isDebug()) {
		return;
	}
	check_for_debug("/backend.php");
}

function check_for_debug($file)
{
	global $gbl, $sgbl, $login, $ghtml;
	if (file_exists(getreal($file))) {
		// MR -- fix if file have LF
		$content = file_get_contents(getreal($file));
		$sgbl->dbg = $content[0];
		if ($sgbl->dbg != "1" && $sgbl->dbg != "2" && $sgbl->dbg != "3" && $sgbl->dbg != "4" && $sgbl->dbg != "5") {
			$sgbl->dbg = -1;
		}
	} else {
		$sgbl->dbg = -1;
	}
	if ($sgbl->dbg > 0) {
		ini_set("error_reporting", (string) E_ALL);
		ini_set("display_errors", "On");
		ini_set("log_errors", "On");
	} else {
		ini_set("error_reporting", E_ERROR);
		ini_set("display_errors", "Off");
		ini_set("log_errors", "On");
	}
}

function isUpdating()
{
	return lx_core_lock_check_only("update.php");
}

class lxException extends Exception
{
	public $syncserver;
	public $class;
	public $variable;
	public $error;
	public $message;

	function getClass()
	{
		return lget_class($this);
	}

	function __construct($message, $variable = 'nname', $value = null)
	{
		// MR - as array if more then 1 declare in language files (example: for throw)
		if (is_array($message)) {
			$message = $message[0];
		}
		if (!is_string($message)) {
			$message = $message === null ? '' : (string)$message;
		}

		parent::__construct($message);

		$this->message = $message;
		$this->variable = $variable;
		$this->value = $value;
		$this->__full_message = "$message: $variable: $value";
		//log_log("exception", "$message: $variable: $value");
	}

	function getlMessage()
	{
		return "$this->message: $this->variable: $this->value";
	}
}

/**
 * Not a failure: a plain notice for the user ("First add some autoresponders").
 * Pages that catch lxException print it as a normal info message, not an error.
 */
class lxInfoException extends lxException
{
}

function getAllOperatingSystemDetails()
{
	$ret = findOperatingSystem();
	$ret['loadavg'] = os_getLoadAvg();
	dprintr($ret);
	return $ret;
}

function findOperatingSystem($type = null)
{
	$ret = array(
		'os' => find_os_distro(),
		'version' => find_os_release(),
		'pointversion' => find_os_pointversion(),
	);

	if (lxfile_exists("__path_program_etc/install_xen") || lxfile_exists("/proc/xen")) {
		$ret['vpstype'] = "xen";
		$ret['xenlocation'] = vg_complete();
	}

	if ($type) {
		return $ret[$type] ?? null;
	}

	return $ret;
}

function find_os_distro()
{
	return find_os_selecttype('distro');
}

function find_os_release()
{
	return find_os_selecttype('release');
}

function find_os_pointversion()
{
	return find_os_selecttype('pointversion');
}

function find_os_selecttype($select)
{
	// Ubuntu-only panel. Prefer /etc/os-release; never probe CentOS/RHEL release files.
	$id = 'ubuntu';
	$ver = 'unknown';
	$pretty = 'Ubuntu';
	if (is_readable('/etc/os-release')) {
		$vars = @parse_ini_file('/etc/os-release');
		if (is_array($vars)) {
			$id = strtolower((string) ($vars['ID'] ?? 'ubuntu'));
			$ver = (string) ($vars['VERSION_ID'] ?? 'unknown');
			$pretty = (string) ($vars['PRETTY_NAME'] ?? $pretty);
		}
	}
	if ($id !== 'ubuntu' && $id !== 'debian') {
		$id = 'ubuntu';
	}
	if ($select === 'distro') {
		return $id;
	}
	if ($select === 'release') {
		return $pretty;
	}
	if ($select === 'pointversion') {
		return $id . '-' . $ver;
	}

	return null;
}

function lscandir_without_dot($arg, $dotflag = false)
{
	$list = lscandir($arg);

	if (!$list) {
		return array();
	}

	foreach ($list as $k => $v) {
		if ($v === ".." || $v === "." || $v === '.svn') {
			unset($list[$k]);
		}
		if ($dotflag && csb($v, '.')) {
			unset($list[$k]);
		}
	}
	return $list;
}

function lscandir_without_dot_or_underscore($arg, $dotflag = false)
{
	$list = lscandir($arg);

	if (!$list) {
		return array();
	}

	foreach ($list as $k => $v) {
		if ($v === ".." || $v === "." || $v === '.svn') {
			unset($list[$k]);
		}
		if ($dotflag && csb($v, '.')) {
			unset($list[$k]);
		}
		if (csb($v, "__")) {
			unset($list[$k]);
		}
	}
	return $list;
}

function lscandir($arg)
{
	return lx_redefine_func("scandir", $arg);
}

function lunlink($arg)
{
	return lx_redefine_func("unlink", $arg);
}

function ltouch($arg)
{
	return lx_redefine_func("touch", $arg);
}

function lchdir($arg)
{
	return lx_redefine_func("chdir", $arg);
}

function takeToStartOfLine($fp)
{
	while (fgetc($fp) == "\n" && ftell($fp) != 1 && ftell($fp) != 0) {
		fseek($fp, -2, SEEK_CUR);
	}

	while (($c = fgetc($fp)) != "\n" && ftell($fp) != 1 && ftell($fp) != 0) {
		fseek($fp, -2, SEEK_CUR);
	}
}

function tail_func($file, $lines)
{
	$fp = fopen($file, "r");

	if (!$fp) {
		return null;
	}

	dprint("in Tail Func\n");

	fseek($fp, 0, SEEK_END);

	// Go back onece and read the line.
	takeToStartOfLine($fp);
	$arr[] = fgets($fp);

	$n = 0;
	while ($n < $lines && ftell($fp) !== 1) {
		$n++;
		//dprint($n . "\n");
		// You have to go back twice.
		print(' Before: ' . ftell($fp) . "\n");
		fseek($fp, -3, SEEK_CUR);
		takeToStartOfLine($fp);
		fseek($fp, -3, SEEK_CUR);
		print(' aaFter: ' . ftell($fp) . "\n");
		takeToStartOfLine($fp);
		print(' aaaaFter: ' . ftell($fp) . "\n");
		$arr[] = fgets($fp);
	}
	return implode("", array_reverse($arr));
}

function lfile_get_json_unserialize($file)
{
	if (!lxfile_exists($file)) {
		return null;
	}
	return json_decode(lfile_get_contents($file), true);
}

function lfile_put_json_serialize($file, $var)
{
	return lfile_put_contents($file, json_encode($var));
}

function lfile_get_unserialize($file)
{
	if (!lxfile_exists($file)) {
		return null;
	}
	$raw = lfile_get_contents($file);
	if (!is_string($raw) || $raw === '') {
		return null;
	}
	// Fail closed without the gadget helper (security W8).
	if (!function_exists('kloxo_unserialize_deny_gadgets')) {
		return null;
	}

	return kloxo_unserialize_deny_gadgets($raw);
}

function lfile_put_serialize($file, $var)
{
	return lfile_put_contents($file, serialize($var));
}

function lfile_get_contents($arg)
{
	return lx_redefine_func("file_get_contents", $arg);
}

function lrename($arg1, $arg2)
{
	return lx_redefine_func("rename", $arg1, $arg2);
}

function lfopen($arg1, $arg2)
{
	return lx_redefine_func("fopen", $arg1, $arg2);
}

function lfilesize($arg)
{
	return lx_redefine_func("filesize", $arg);
}

function ltempnam($arg1, $arg2)
{
	return lx_redefine_func("tempnam", $arg1, $arg2);
}

function lfile_write_content($file, $data, $user)
{
	if (csa($user, ":")) {
		$realuser = strtil($user, ":");
	} else {
		$realuser = $user;
	}

	if (!check_file_if_owned_by($file, $realuser)) {
		return;
	}
	lfile_put_contents($file, $data);
	lxfile_unix_chown($file, $user);
}

function check_file_if_owned_by_and_throw($filename, $username)
{
	global $login;

	if (!check_file_if_owned_by($filename, $username)) {
		throw new lxException($login->getThrow('file_exists_not_owned'), '', $filename);
	}
}

function lis_hardlink($file)
{
	$file = expand_real_root($file);
	if (is_dir($file)) {
		return false;
	}
	$stat = stat($file);
	if ($stat['nlink'] >= 2) {
		return true;
	}
	return false;
}

function is_soft_or_hardlink($file)
{
	if (!lxfile_exists($file)) {
		return false;
	}

	if (lis_link($file) || lis_hardlink($file)) {
		return true;
	}
	return false;
}

function new_process_mv_rec($user, $src, $dst)
{
	$src = expand_real_root($src);
	$dst = expand_real_root($dst);
	new_process_cmd($user, null, array('mv', '-f', '--', $src, $dst));
}

function new_process_chmod_rec($user, $file, $perm)
{
	$file = expand_real_root($file);
	$perm = (string) $perm;
	if (!preg_match('/^[0-7]{3,4}$/', $perm)) {
		log_log('user_cmd', "chmod refused invalid mode {$perm}");

		return 127;
	}
	new_process_cmd($user, null, array('chmod', '-R', $perm, '--', $file));
}

function new_process_cp_rec($user, $src, $dst)
{
	$src = expand_real_root($src);
	$dst = expand_real_root($dst);
	new_process_cmd($user, null, array('cp', '-a', '--', $src, $dst));
}

/**
 * Run a command as $user. Prefer an argv array.
 * Legacy string cmds are refused when they contain shell metacharacters;
 * otherwise they run as `sh -c` under the target uid (via phpexec argv).
 *
 * @param string|list<string> $cmd
 */
function new_process_cmd($user, $dir, $cmd)
{
	global $sgbl;
	// Prefer argv array / proc_open — never shell-rebuild phpexec (security CC3).

	if (csa($user, ':')) {
		list($user, $group) = explode(':', $user);
	} else {
		$group = $user;
	}

	if ($user === 'root') {
		$user = '__system__';
	}

	if (is_array($cmd)) {
		$argvCmd = array();
		foreach ($cmd as $a) {
			if (!is_string($a) || str_contains($a, "\0")) {
				log_log('user_cmd', 'refused non-string/null argv');

				return 127;
			}
			$argvCmd[] = $a;
		}
		if ($argvCmd === []) {
			return 127;
		}
		$logCmd = implode(' ', $argvCmd);
	} else {
		$cmd = is_string($cmd) ? $cmd : '';
		if ($cmd === '' || str_contains($cmd, "\0")
			|| preg_match('/[;&|`$<>\\\\\n\r]/', $cmd)) {
			log_log('user_cmd', "refused unsafe string cmd");

			return 127;
		}
		$argvCmd = array('sh', '-c', $cmd);
		$logCmd = $cmd;
	}

	if ($dir) {
		$olddir = getcwd();
		chdir($dir);
	}

	$desc = array(
		0 => array('file', '/dev/null', 'r'),
		1 => array('pipe', 'w'),
		2 => array('pipe', 'w'),
	);
	$output = array();
	$retval = 127;

	if ($user !== '__system__') {
		$uid = is_numeric($user) ? (int) $user : os_get_uid_from_user($user);
		$gid = is_numeric($group) ? (int) $group : os_get_gid_from_user($user);
		$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
			? (string) $sgbl->__path_php_path
			: 'php';
		$phpexec = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
			? rtrim((string) $sgbl->__path_program_root, '/') . '/bin/phpexec.php'
			: dirname(__DIR__, 3) . '/bin/phpexec.php';
		$full = array_merge(array($php, $phpexec, (string) $uid, (string) $gid), $argvCmd);
		$p = @proc_open($full, $desc, $pipes);
	} else {
		$p = @proc_open($argvCmd, $desc, $pipes);
	}

	if (is_resource($p)) {
		$out = stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$retval = proc_close($p);
		if (is_string($out) && $out !== '') {
			$output = explode("\n", rtrim($out, "\n"));
		}
	}

	if ($dir) {
		chdir($olddir);
	}

	$joined = implode("\n", $output);
	log_log('user_cmd', "($dir) $user {$logCmd} {$joined}");

	return $retval;
}

function kloxo_php_error_log_path(): string
{
	global $sgbl;

	$root = (isset($sgbl) && !empty($sgbl->__path_program_root))
		? $sgbl->__path_program_root
		: dirname(__DIR__, 3);

	return rtrim((string) $root, '/') . '/log/php.err';
}

function lfile_put_contents($file, $data, $flag = 0)
{
	$flags = is_int($flag) ? $flag : 0;
	$file = expand_real_root($file);
	$norm = str_replace('\\', '/', (string) $file);
	if (preg_match('#(?:^|/)httpdocs/\.php\.err$#', $norm) || basename($norm) === '.php.err') {
		$file = kloxo_php_error_log_path();
	}

	if (is_soft_or_hardlink($file)) {
		log_log("link_error", "$file is hard or symlink. Not writing\n");

		return false;
	}

	if (char_search_a($data, "__path_")) {
		dprint("Warning : Trying to write __path into a file $file: $data <br> \n", 3);
	}

	$dir = dirname($file);
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}

	if (file_exists($file)) {
		if (!is_writable($file)) {
			return false;
		}
	} elseif (!is_dir($dir) || !is_writable($dir)) {
		return false;
	}

	$ok = @file_put_contents($file, $data, $flags);
	if ($ok === false) {
		return false;
	}

	return $ok;
}

/**
 * @return void
 * @param unknown
 * @param unknown
 * @desc Redefining php functions ... sort of.. Stupid php doesn't allow that. So we do the next best thing.. We add an 'l' to all system functions and then use these functions instead of the php ones... In a way, is a better idea too, since, there might always be some cases where we might want to override this crap. :-)
 */
function lmkdir($dir)
{
	return lx_redefine_func("mkdir", $dir);
}

function lis_executable($file)
{
	return lx_redefine_func("is_executable", $file);
}

function lis_readable($file)
{
	return lx_redefine_func("is_readable", $file);
}

function lreadlink($file)
{
	return lx_redefine_func("readlink", $file);
}

function lis_link($file)
{
	return lx_redefine_func("is_link", $file);
}

function lis_dir($file)
{
	return lx_redefine_func("is_dir", $file);
}

function cp_if_not_exists($src, $dst)
{
	if (lxfile_exists($dst)) {
		return;
	}
	if (!lxfile_exists($src)) {
		return;
	}
	lxfile_cp($src, $dst);
}

function cp_rec_if_not_exists($src, $dst)
{
	if (lxfile_exists($dst)) {
		return;
	}
	if (!lxfile_exists($src)) {
		return;
	}
	lxfile_cp_rec($src, $dst);
}

function mv_rec_if_not_exists($src, $dst)
{
	if (lxfile_exists($dst)) {
		return;
	}
	if (!lxfile_exists($src)) {
		return;
	}
	lxfile_mv_rec($src, $dst);
}

function llstat($file)
{
	return lx_redefine_func("lstat", $file);
}

function lx_merge_good($arg)
{
	global $gbl, $sgbl, $login, $ghtml;

	$start = 0;
	$transforming_func = null;

	//	$arglist = get_function_arglist($start, $transforming_func);

		$arglist = array();

		for ($i = $start; $i < func_num_args(); $i++) {
			$arglist[] = func_get_arg($i);
		}

	

	//dprintr($arglist);

	$list = $arglist;

	foreach ($list as &$l) {
		if (!$l) {
			$l = array();
		}
	}

	$ret = array();
	foreach ($list as $nl) {
		//dprintr($nl);
		if (is_array($nl)) {
			$ret = array_merge($ret, $nl);
		} else {
			$ret[] = $nl;
		}
	}
	return $ret;
}

function lx_array_merge($list)
{
	foreach ($list as &$l) {
		if (!$l) {
			$l = array();
		}
	}
	$ret = array();
	foreach ($list as $nl) {
		//dprintr($nl);
		if (is_array($nl)) {
			$ret = array_merge($ret, $nl);
		} else {
			$ret[] = $nl;
		}
	}
	return $ret;
}

function log_switch($mess, $id = 1)
{
	log_log('switch', $mess, $id);
}

function log_error($mess, $id = 1)
{
	log_log('error', $mess, $id);
}

function log_bdatabase($mess, $id = 1)
{
	log_log('bdatabase', $mess, $id);
}

function log_restore($mess, $id = 1)
{
	log_log('restore', $mess, $id);
}

function log_database($mess, $id = 1)
{
	log_log('database', $mess, $id);
}

function myPcntl_reaper()
{
	pcntl_wait($status, WNOHANG);
}

function myPcntl_wait()
{
	pcntl_wait($status);
}

function myPcntl_fork()
{
	global $gbl, $sgbl, $login, $ghtml;

	$pid = pcntl_fork();

	return $pid;
}

function log_log($file, $mess, $id = null)
{
	if (!is_string($mess)) {
		$mess = var_export($mess, true);
	}

	$mess = trim($mess);

	$rf = "__path_program_root/log/$file";

	lfile_put_contents($rf, @ date("H:i M/d/Y") . ": $mess" . PHP_EOL, FILE_APPEND);
}

function log_cleanup($mess, $nolog = null)
{
	// Function used in cleanup/upcp process
	//
	// logs to the file update and print to screen

	if (!is_string($mess)) {
		$mess = var_export($mess, true);
	}
	$mess = trim($mess);

	print( $mess . "\n" );

	if (!$nolog) {
		$rf = "__path_program_root/log/update";
		lfile_put_contents($rf, @ date("H:i M/d/Y") . ": $mess" . PHP_EOL, FILE_APPEND);
	}
}

function log_ajax($mess, $id = 1)
{
	log_log('ajax', $mess, $id);
}

function log_redirect($mess, $id = 1)
{
	log_log('redirect_error', $mess, $id);
}

function log_message($mess, $id = 1)
{
	log_log('message', $mess, $id);
}

function log_security($mess, $id = 1)
{
    // get IP
	if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
	    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
	}
    else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }

	$user_agent = $_SERVER["HTTP_USER_AGENT"];
	
	if (empty($_SERVER["HTTP_USER_AGENT"])) {
		$user_agent = "Not a browser";
	}

	log_log('security', $mess . " IP: $ip; User agent: $user_agent", $id);
}

function log_filesys_err($mess, $id = 1)
{
	log_log('filesyserr', $mess, $id);
}

function log_filesys($mess, $id = 1)
{
	global $global_dontlogshell;
	if ($global_dontlogshell) {
		log_log('nonfilesys', $mess, $id);
	} else {
		log_log('filesys', $mess, $id);
	}
}

function log_shell($mess, $id = 1)
{
	log_log('shell_exec', $mess, $id);
}

function log_shell_error($mess, $id = 1)
{
	log_log('shell_error', $mess, $id);
}

function lfile_trim($arg)
{
	$list = lfile($arg);

	foreach ($list as &$s) {
		$s = trim($s);
	}

	return $list;
}

function lcopy($src, $dst)
{
	return lx_redefine_func("copy", $src, $dst);
}

function lreadfile($file)
{
	return lx_redefine_func("readfile", $file);
}

function lmd5_file($file)
{
	return lx_redefine_func("md5_file", $file);
}

function lfile_exists($file)
{
	return lx_redefine_func("file_exists", $file);
}

function lsqlite_open($file)
{
	return lx_redefine_func("sqlite_open", $file);
}

/**
 * @return void
 * @param unknown
 * @param unknown
 * @desc This function is the core of the the path abstraction. It converts the paths of the form '__path.../dir' to '$sgbl->__path.../dir'. This is used in all the redefined functions to convert their arguments.
 */
function expand_real_root($root)
{
	global $gbl, $sgbl, $login, $ghtml;
	if (char_search_beg($root, "__path")) {
		if (char_search_a($root, "/")) {
			$var = substr($root, 0, strpos($root, "/"));
			$root = $sgbl->$var . "/" . substr($root, strpos($root, "/") + 1);
		} else {
			$root = $sgbl->$root;
		}
	}
	$root = remove_extra_slash($root);
	return $root;
}

/**
 * @return void
 * @param unknown
 * @param unknown
 * @desc the function that does the redefining of fundamental file access functions. Note the double use of 'eval'. hey hey, nothing is impossible in php. Never ever repeat the code; Make it unreadable instead. :-)
 */
function kill_and_save_pid($name)
{
	kill_pid($name);
	usleep(100);
	save_pid($name);
}

function save_pid($name)
{
	lfile_put_contents("__path_program_root/pid/$name.pid", os_getpid());
}

function kill_pid($name)
{
	$pid = lfile_get_contents("__path_program_root/pid/$name.pid");
	os_killpid($pid);
}

/************************************
 * HOW-TO GENERATE KEYPAIRS
 * //Passphrase is helloworld
 * $ openssl req -x509 -newkey rsa:1024 -keyout mykey.key -out mycert.crt
 */

function licenseDecrypt($license_content)
{
	global $gbl, $sgbl, $login, $ghtml;

	$fp = lfopen("__path_program_root/file/lprogram.crt", "r");
	$public_key = fread($fp, 8192);
	fclose($fp);

	openssl_get_publickey($public_key);

	$list = explode("\n", $license_content);

	// decrypt
	print_time('decrypt');
	$fullstring = null;
	foreach ($list as $l) {
		$l = trim($l);
		if (!$l) {
			continue;
		}
		$decrypted_string = null;
		openssl_public_decrypt(base64_decode($l), $decrypted_string, $public_key);
		//dprintr($decrypted_string . " $l<br> \n");
		$fullstring .= $decrypted_string;
	}
	print_time('decrypt', "Time Taken For decrypt:", 3);
	return $fullstring;
}

function lx_redefine_func($func)
{
	global $gbl, $sgbl, $login, $ghtml;

	$start = 1;
	$transforming_func = "expand_real_root";

	//	$arglist = get_function_arglist($start, $transforming_func);

		$arglist = array();

		for ($i = $start; $i < func_num_args(); $i++) {
				$arglist[] = $transforming_func(func_get_arg($i));
		}
	

	return call_user_func_array($func, $arglist);
}

function licenseEncrypt($string)
{
	global $gbl, $sgbl, $login, $ghtml;
	$file = "$sgbl->__path_program_root/file/license_privatekey.key";
	// Passphrase from env or sibling file — never hardcode (security Y9).
	$pass = getenv('KLOXO_LICENSE_KEY_PASS');
	if (!is_string($pass) || $pass === '') {
		$passFile = $file . '.pass';
		$pass = is_file($passFile) ? trim((string) @file_get_contents($passFile)) : '';
	}
	if ($pass === '') {
		throw new lxException('license_private_key_passphrase_required', '');
	}
	$result = openssl_get_privatekey(array("file://" . $file, $pass));
	if ($result === false) {
		throw new lxException('license_private_key_unreadable', '');
	}
	$ar = str_split($string, 100);
	$fullstring = null;
	foreach ($ar as $s) {
		openssl_private_encrypt($s, $encrypted_string, $result);
		$fullstring .= base64_encode($encrypted_string) . "\n";
	}

	return $fullstring;
}

function remove_unnecessary_stat(&$stat)
{
	foreach ($stat as $k => $v) {
		if (is_numeric($k)) {
			unset($stat[$k]);
		}
	}
}

/**
 * Build a proc_open argv array (security JJ1). Prefer this over getShellCommand.
 *
 * @param string|mixed $cmd
 * @param array $arglist
 * @return array<int, string>
 */
function kloxo_shell_argv($cmd, array $arglist = array())
{
	$bin = expand_real_root((string) $cmd);
	$bin = trim($bin, "'\"");
	if ($bin === '' || str_contains($bin, chr(0))) {
		return array();
	}
	$argv = array($bin);
	foreach ($arglist as $a) {
		if ($a === '' || $a === null) {
			continue;
		}
		if (is_array($a)) {
			foreach ($a as $aa) {
				if ($aa === '' || $aa === null) {
					continue;
				}
				$s = expand_real_root((string) $aa);
				if ($s === '' || str_contains($s, chr(0))) {
					return array();
				}
				$argv[] = $s;
			}
		} else {
			$s = expand_real_root((string) $a);
			if ($s === '' || str_contains($s, chr(0))) {
				return array();
			}
			$argv[] = $s;
		}
	}

	return $argv;
}

/**
 * Removed shell-string rebuild (security KK5). Use kloxo_shell_argv + argv proc_open.
 *
 * @deprecated
 * @return string Always empty
 */
function getShellCommand($cmd, $arglist)
{
	if (function_exists('log_shell')) {
		log_shell('getShellCommand refused — use kloxo_shell_argv (security KK5)');
	}

	return '';
}

#[AllowDynamicProperties]
class Remote
{
	/*
 public $ddata;
 public $message;
 public $exception;
 */
}

function dprintoa($var, $type = 0)
{
	global $sgbl, $login, $ghtml;
	if ($type > $sgbl->dbg) {
		return;
	}
	if (!is_array($var)) {
		return;
	}
	foreach ($var as $k => $v) {
		dprint("$k =>");
		dprinto($var, $type);
		dprint("\n");
	}
}

function dprinto($var, $type = 0)
{
	global $sgbl;

	if ($type > $sgbl->dbg) {
		return;
	}

	if (!is_object($var)) {
		return;
	}

	$newob = clone($var);
	$newob->__parent_o = null;
	dprintr($newob);
}

function dprintr($var, $type = 0)
{
	global $sgbl;

	if ($type > $sgbl->dbg) {
		return;
	}

	if (is_object($var) && method_exists($var, "clearChildrenAndParent")) {
		$newvar = myclone($var);
		lxclass::clearChildrenAndParent($newvar);
		$newvar->driverApp = 'unset for printing';
		$newvar->__parent_o = 'unset for printing';

		$class = $newvar->get__table();
		
		if (csb($class, "sp_")) {
			$bclass = strfrom($class, "sp_") . "_b";
			$newvar->$bclass->__parent_o = 'unset for printing';
		}
	} else {
		$newvar = $var;
	}

	if ($sgbl->__running_in_cli) {
		print("\n");
	} else {
		print("<pre>");
	}

	print_r($newvar);

	if ($sgbl->__running_in_cli) {
		print("\n");
	} else {
		print("</pre>");
	}
}

function dprint($var, $type = 0)
{
	global $sgbl;

	$isCliMode = is_cli();
	
	if ($type <= $sgbl->dbg) {
		if (is_string($var)) {
			if ($sgbl->__running_in_cli) {
				print("\n");
			} else {
				print("<pre>");
			}

			print($var);
			
			if ($sgbl->__running_in_cli) {
				print("\n");
			} else {
				print("</pre>");
			}
		}
	}
}

function dprint_r($var, $type = 0)
{
	global $sgbl;
	
	if ($type <= $sgbl->dbg) {
		if ($sgbl->__running_in_cli) {
			print("\n");
		} else {
			print("<pre>");
		}

		print_r($var);

		if ($sgbl->__running_in_cli) {
			print("\n");
		} else {
			print("</pre>");
		}
	}
}

function debug_print($var, $note = null)
{
	global $sgbl;

	if ($type <= $sgbl->dbg) {
		if ($sgbl->__running_in_cli) {
			print("\n---begin xprint---\n");
			if ($note) {
				print("* Note: {$note}");
			}
			print("\n");
		} else {
			print("<pre>---begin xprint---\n");
			if ($note) {
				print("* Note: {$note}");
			}
			print("<pre>");
		}

	//	if (is_object($var) && method_exists($var, "clearChildrenAndParent")) {
		if (is_object($var)) {
			$newvar = myclone($var);

			if (method_exists($var, "clearChildrenAndParent")) {
				lxclass::clearChildrenAndParent($newvar);
				$newvar->driverApp = 'unset for printing';
				$newvar->__parent_o = 'unset for printing';

				$class = $newvar->get__table();

				if (csb($class, "sp_")) {
					$bclass = strfrom($class, "sp_") . "_b";
					$newvar->$bclass->__parent_o = 'unset for printing';
				}
			}

			print_r($newvar);
		} else {
			if (is_array($var)) {
				print_r($var);
			} else {
				print($var);
			}
		}

		if ($sgbl->__running_in_cli) {
			print("\n---end xprint---\n");
			print("\n");
		} else {
			print("\n---end xprint---</pre>");
			print("</pre>");
		}
	}
}

function get_debug_print($var, $note = null)
{
	ob_start();
	// Capture debug_print output — never eval (security FF5).
	debug_print($var, $note);
	$x = ob_get_contents();
	ob_end_clean();

	return $x;
}

function lx_local_socket_read($socket)
{
	return @ socket_read($socket, 2048);
	//$res=socket_recv($MsgSock,$buffer,1024,0);
}

function csa($haystack, $needle, $insensitive = 0)
{
	return char_search_a($haystack, $needle, $insensitive);
}

function char_search_a($haystack, $needle, $insensitive = 1)
{

	if (is_array($haystack)) {
		//dprint("Got array in Char Search ");
		//dprintr($haystack);
	}

	if (is_object($haystack)) {
		$v = debugBacktrace(true);
		log_log("error", $v);
		return false;
	}
	if (is_array($haystack)) {
		return false;
	}
	$haystack = (string) $haystack;
	$needle = (string) $needle;
	if ($insensitive) {
		return (false !== stristr($haystack, $needle)) ? true : false;
	} else {
		return (false !== strpos($haystack, $needle)) ? true : false;
	}
}

function strtil($string, $needle)
{
	if (strrpos($string, $needle) !== false) {
		return substr($string, 0, strrpos($string, $needle));
	} else {
		return $string;
	}
}

function strtilfirst($string, $needle)
{
	if (strpos($string, $needle)) {
		return substr($string, 0, strpos($string, $needle));
	} else {
		return $string;
	}
}

function strfrom($string, $needle)
{
	if (!csa($string, $needle)) {
		return $string;
	}
	return substr($string, strpos($string, $needle) + strlen($needle));
}

function array_push_unique($array, $value)
{
	if (!$array) {
		$array = array();
	}
	foreach ($array as $var) {
		if ($var === $value) {
			return $array;
		}
	}
	$array[] = $value;
	return $array;
}

function array_remove($array, $element)
{
	$ret = null;
	foreach ($array as $value) {
		if ($value !== $element) {
			$ret[] = $value;
		}
	}
	return $ret;
}

function csb($haystack, $needle, $insensitive = 1)
{ # Char Search Begin
	return char_search_beg($haystack, $needle, $insensitive);
}

function char_search_beg($haystack, $needle, $insensitive = 1)
{
	if (is_array($haystack) || is_object($haystack) || $haystack === null) {
		return false;
	}
	$haystack = (string) $haystack;
	$needle = (string) $needle;
	if ($needle === '') {
		return true;
	}
	if (strpos($haystack, $needle) === 0) {
		return true;
	}
	return false;
}

function cse($haystack, $needle, $insensitive = 1)
{ # Char Search End
	return char_search_end($haystack, $needle, $insensitive);
}

function char_search_end($haystack, $needle, $insensitive = 1)
{
	if (is_array($haystack) || is_object($haystack) || $haystack === null) {
		return false;
	}
	$haystack = (string) $haystack;
	$needle = (string) $needle;
	if ($needle === '') {
		return true;
	}
	if (strpos($haystack, $needle) === false) {
		return false;
	}

	if ((strrpos($haystack, $needle) + strlen($needle)) === strlen($haystack)) {
		return true;
	} else {
		return false;
	}
}

function array_search_bool($needle, $haystack, $str=false)
{
	if (!$haystack) {
		return false;
	}

	if(!is_array($haystack)) {
		return false;
	}

	if (array_search($needle, $haystack, $str) !== false) {
		return true;
	}

	return false;
}

function isLicensed($var)
{
	global $gbl, $sgbl, $login, $ghtml;

	if ($var == 'lic_client') {
		return true;
	}

	$lic = $login->getObject('license')->licensecom_b;
	if (!isset($lic->$var)) {
		return false;
	}
	return isOn($lic->$var);
}

function is_composite($class)
{
	return false;
	return csa($class, "__");
}

function get_composite($class)
{
	return array(null, null, $class);

	$list = explode("__", $class);

	if (count($list) === 2) {
		return array($list[0], null, $list[1]);
	}

	return array($list[0], $list[1], $list[2]);
}

function setLicenseTodefault()
{
	global $gbl, $sgbl, $login, $ghtml;
	$license = $login->getObject('license');
	$license->parent_clname = $login->getClName();
	$lic = $license->licensecom_b;
	$def = array("maindomain_num" => "Unlimited", "vps_num" => "Unlimited", "pserver_num" => "Unlimited", "client_num" => "Unlimited");
	$list = get_license_resource();
	foreach ($list as $l) {
		$licv = "lic_$l";
		$lic->$licv = $def[$l];
	}
	$license->setUpdateSubaction();
	$license->write();
}

function decodeAndStoreLicense($ip, $license_content)
{
	global $gbl, $sgbl, $login, $ghtml;

	$license = $login->getObject('license');
	$license->parent_clname = $login->getClName();
	$lic = $license->licensecom_b;
	$get = licenseDecrypt($license_content);
	$license->text_license_content = $license_content;

	if (!$get) {
		throw new lxException($login->getThrow("could_not_decrypt_license"));
	}
	$get = 'licence.php?' . $get;
	$ghtml->get_post_from_get($get, $path, $post);

	if (!isset($post['maindomain_num'])) {
		$post['maindomain_num'] = $post['domain_num'];
	}

	if ($sgbl->isDebug()) {
		$post['maindomain_num'] = '1000';
	}

	foreach ($post as $k => $v) {
		$var = "lic_" . $k;
		$lic->$var = $v;
	}

	$lic->lic_ipaddress .= " ($ip)";

	$prilist = $login->getQuotaVariableList();

	foreach ($prilist as $k => $v) {
		if (cse($k, "_flag")) {
			$login->priv->$k = 'On';
		} else if (cse($k, "_usage")) {
			$login->priv->$k = 'Unlimited';
		} else if (cse($k, "_num")) {
			$login->priv->$k = 'Unlimited';
		}
	}

	$login->priv->client_num = $post['client_num'];

	if (isset($post['maindomain_num'])) {
		$login->priv->maindomain_num = $post['maindomain_num'];
	}

	if (isset($post['vps_num'])) {
		$login->priv->vps_num = $post['vps_num'];
	}

	$login->priv->pserver_num = $post['pserver_num'];
	$login->setUpdateSubaction();
	$login->write();

	$license->setUpdateSubaction();
	$license->write();
}

function remove_dot_dot($list)
{
	foreach ($list as $k => $v) {
		if ($v === "." || $v === "..") {
			unset($list[$k]);
		}
	}
	return $list;
}

function lx_tmp_file($file)
{
	global $gbl, $sgbl, $login, $ghtml;
	$file = expand_real_root($file);
	$n = preg_replace("+/+i", "_", $file);
	return tempnam("$sgbl->__path_tmp/", "lxtmp_$n");
	//return "/tmp/" . $n;
}

function lx_array_keys($list)
{
	if (!$list) {
		$list = array();
	}
	return array_keys($list);
}

function array_filter_key($full, $need)
{
	if (!$need) {
		return $full;
	}

	foreach ($full as $key => $value) {
		if (array_search_bool($key, $need)) {
			$ret[$key] = $value;
		}
	}
	return $ret;
}

function gethtmllibversion()
{
}

function isOn($var)
{
	return (($var === 'on') || ($var === 'On')) ? true : false;
}

// Function that is called to test whther the remote server is working fine or not. Used while adding.
function test_remote_func()
{
	return true;
}

function log_clicks($mess, $id = 1)
{
	global $gbl, $sgbl, $login, $ghtml;

	$ip = $gbl->c_session->ip_address;
	$mess = trim($mess);
	$file = "__path_program_root/log/clicks";
	lfile_put_contents($file, "$id: $ip: " . @date("H:i:s M/d/Y") . ": $mess\n", FILE_APPEND);
}

# Version Comparison Returns 1 if version1 is greater, and -1 if version2 is greater.
function version_cmp($version1, $version2)
{
	$l1 = explode(".", $version1);
	$l2 = explode(".", $version2);

	for ($i = 0; $i < 3; $i++) {
		if ($l2[$i] === $l1[$i]) {
			continue;
		}
		if ($l1[$i] > $l2[$i]) {
			return 1;
		}
		if ($l1[$i] < $l2[$i]) {
			return -1;
		}
	}
}

function app_version_cmp($version1, $version2)
{
	$l1 = explode(".", $version1);
	$l2 = explode(".", $version2);

	for ($i = 0; $i < 4; $i++) {
		if (!isset($l2[$i])) {
			$l2[$i] = 0;
		}
		if (!isset($l1[$i])) {
			$l1[$i] = 0;
		}
	}

	//dprintr($l1);
	//dprintr($l2);

	for ($i = 0; $i < 4; $i++) {
		if ($l2[$i] === $l1[$i]) {
			continue;
		}
		if ($l1[$i] > $l2[$i]) {
			return 1;
		}
		if ($l1[$i] < $l2[$i]) {
			return -1;
		}
	}
}

function fput_content_with_lock($file, $string)
{
	lfile_put_contents($file, $string);
}

function filter_object_list($list, $rule)
{
	$nlist = null;
	foreach ((array) $list as $o) {
		if ($o->eeval($rule)) {
			$nlist[$o->nname] = $o;
		}
	}
	return $nlist;
}

function is_assoc_array($var)
{
	if (!is_array($var)) {
		return false;
	}
	return array_keys($var) !== range(0, sizeof($var) - 1);
}

function kloxo_refuse_removed_page($class)
{
	$c = strtolower((string) $class);
	static $gone = array(
		'lxguard' => true,
		'hostdeny' => true,
		'lxguardhit' => true,
		'lxguardhitdisplay' => true,
		'rawlxguardhit' => true,
		'lxguardwhitelist' => true,
		'sendmailban' => true,
		'domaindefault' => true,
	);
	if (isset($gone[$c])) {
		throw new lxException('This page has been removed.', '');
	}
}

function kloxo_refuse_stats_protect($subaction = null)
{
	$sa = strtolower(trim((string) $subaction));
	if ($sa === '' && isset($GLOBALS['ghtml']) && is_object($GLOBALS['ghtml'])
		&& isset($GLOBALS['ghtml']->frm_subaction)) {
		$sa = strtolower(trim((string) $GLOBALS['ghtml']->frm_subaction));
	}
	if ($sa === 'stats_protect') {
		throw new lxException('This page has been removed.', '');
	}
}

function kloxo_skip_find_class($class)
{
	$c = strtolower((string)$class);
	static $skip = array(
		'llog', 'driver', 'phpini', 'lxbackup', 'serverweb', 'serverftp',
		'sshconfig', 'ufwfirewall', 'fail2ban', 'logwatch', 'sshclient', 'ffile', 'ticket', 'notification',
		'lxupdate', 'dns', 'dnstemplate', 'dns_record_a', 'web', 'mmail', 'servermail', 'mail_graylist_wlist_a',
		'mailqueue', 'traceroute',
		'dbadmin',
	);

	return in_array($c, $skip, true);
}

/**
 * Pages that drop the left Find box on their own show page only (their list
 * pages and child lists keep the search toolbar, unlike kloxo_skip_find_class).
 */
function kloxo_skip_find_show_class($class)
{
	static $skip = array('mailaccount', 'smessage', 'auxiliary', 'sslcert', 'mysqldb');

	return in_array(strtolower((string)$class), $skip, true);
}

/**
 * Toast type for a panel message key: info, success, warning, or error.
 * $channel is 'info' / 'success' / 'warning' / 'error' / 'alert' (alias of error)
 * or 's' (frm_smessage) / 'e' (frm_emessage).
 */
function kloxo_toast_kind($key, $channel = 'info')
{
	$k = strtolower(trim((string) $key));
	$ch = strtolower(trim((string) $channel));
	if ($ch === 'alert' || $ch === 'e') {
		$ch = 'error';
	} elseif ($ch === 's') {
		$ch = 'info';
	}
	if (preg_match('/success|successfully|added_successfully|deleted_successfully|enabled_successfully|disabled_successfully|restarted_successfully|backup_completed|backup_scheduled|restore_completed|restore_started|file_uploaded|file_zipped|ufw_rule_added|f2b_whitelisted|deleted|updated|created|completed|logwatch_report_emailed|logwatch_settings_saved|password_sent|mis_changed|switch_done/', $k) === 1) {
		return 'success';
	}
	if (preg_match('/warn|not_set|not_correct|expire|license_will_expire|security_warning|limit|mail_setup_required|upload_file_too_large|upload_saving_refresh/', $k) === 1) {
		return 'warning';
	}
	if (preg_match('/upload_failed|upload_failed_use_scp/', $k) === 1) {
		return 'error';
	}
	if (in_array($ch, array('success', 'warning', 'error', 'info'), true) && $k === '') {
		return $ch;
	}
	if ($ch === 'error') {
		return 'error';
	}
	if ($ch === 'success' || $ch === 'warning') {
		return $ch;
	}

	return 'info';
}

/**
 * Turn a language key or free-form redirect text into a short toast label.
 */
function kloxo_toast_humanize_key(string $key): string
{
	$k = trim($key);
	if ($k === '') {
		return 'Done.';
	}
	$lower = strtolower($k);
	if (preg_match('/successfully\s+updated/i', $lower) === 1) {
		return 'Settings saved.';
	}
	if (preg_match('/successfully\s+deleted/i', $lower) === 1) {
		return 'Deleted.';
	}
	if (preg_match('/successfully\s+added/i', $lower) === 1) {
		return 'Added.';
	}
	if (preg_match('/file\s+uploaded\s+successfully/i', $lower) === 1) {
		return 'File uploaded.';
	}
	if (preg_match('/^[a-z][a-z0-9_]*$/i', $k) === 1 && str_contains($k, '_')) {
		$words = str_replace('_', ' ', strtolower($k));

		return ucfirst($words) . '.';
	}

	return $k;
}

/**
 * Resolve a desclib / acdesc keyword (password, switch_program) to a short title.
 */
function kloxo_toast_resolve_label($raw): string
{
	global $g_language_desc, $login;

	$k = trim((string) $raw, "_\n \t");
	if ($k === '') {
		return '';
	}
	if (isset($g_language_desc) && is_object($g_language_desc)
		&& isset($g_language_desc->__description[$k])
		&& is_array($g_language_desc->__description[$k])
		&& isset($g_language_desc->__description[$k][0])) {
		$t = trim((string) $g_language_desc->__description[$k][0]);
		if ($t !== '') {
			return $t;
		}
	}
	if (is_object($login) && method_exists($login, 'getKeyword')) {
		$kw = $login->getKeyword($k);
		if (is_string($kw) && $kw !== '' && strtolower($kw) !== strtolower($k)) {
			return ucwords(str_replace('_', ' ', $kw));
		}
	}
	if (preg_match('/^[a-z][a-z0-9_]*$/i', $k) === 1) {
		return ucwords(str_replace('_', ' ', strtolower($k)));
	}

	return $k;
}

/**
 * Short "what" for update/delete toasts: form/action title, not bare nname
 * (avoids "admin saved" / "localhost saved").
 *
 * @param object|null $object
 * @param string|null $subaction
 * @param string|null $listClass child class when updating a list under $object
 */
function kloxo_toast_update_what($object = null, $subaction = null, $listClass = null): string
{
	global $ghtml;

	$sa = is_string($subaction) ? trim($subaction) : '';
	if ($sa === '' && is_object($ghtml) && isset($ghtml->frm_subaction)
		&& is_string($ghtml->frm_subaction)) {
		$sa = trim($ghtml->frm_subaction);
	}

	$class = '';
	if (is_string($listClass) && $listClass !== '') {
		$class = strtolower($listClass);
	} elseif (is_object($object)) {
		if (function_exists('lget_class')) {
			$class = strtolower((string) lget_class($object));
		} elseif (method_exists($object, 'getClass')) {
			$class = strtolower((string) $object->getClass());
		}
	}

	$label = '';
	if ($sa !== '' && $class !== '' && function_exists('get_classvar_description')) {
		$udesc = get_classvar_description($class, '__acdesc_update_' . $sa);
		if (is_array($udesc) && isset($udesc[2])) {
			$label = trim((string) $udesc[2]);
		}
	}
	if ($label === '' && $sa !== '') {
		$label = str_replace('-', '_', $sa);
	}
	if ($label === '' && $class !== '' && function_exists('get_description')) {
		$d = get_description($class);
		if (is_string($d) && trim($d) !== '') {
			$label = trim($d);
		}
	}
	if ($label === '') {
		$label = 'Settings';
	}

	// get_classvar_description may already have resolved; still humanize keywords.
	if (preg_match('/^[a-z][a-z0-9_]*$/i', $label) === 1) {
		$resolved = kloxo_toast_resolve_label($label);
		if ($resolved !== '') {
			$label = $resolved;
		}
	}

	$label = preg_replace('/\s+/', ' ', $label) ?? $label;
	$label = trim($label);
	if ($label === '') {
		$label = 'Settings';
	}

	// Append a resource name when it helps (example.com), never admin/localhost
	// on settings forms (password, information, hostname, …).
	$nname = (is_object($object) && isset($object->nname))
		? trim((string) $object->nname) : '';
	$settingsSa = array(
		'password', 'information', 'mailsetup', 'hostname', 'switchprogram',
		'general', 'update', 'limit', 'skeleton', 'mis', 'logo', 'skin',
		'disable_policy', 'notification', 'ssh_config', 'sshconfig',
		'ftp_config', 'webfeature', 'phpini', 'extraedit',
	);
	$entityClass = array(
		'domain', 'subdomain', 'client', 'mysqldb', 'mailaccount', 'sslcert',
		'dnstemplate', 'service', 'ipaddress', 'cron', 'phpmodule', 'ffile',
	);
	if ($nname !== ''
		&& !in_array(strtolower($nname), array('localhost', 'admin', 'client-admin'), true)
		&& stripos($label, $nname) === false
		&& in_array($class, $entityClass, true)
		&& !in_array($sa, $settingsSa, true)) {
		$label .= ' (' . $nname . ')';
	}

	return $label;
}

/**
 * Toast key + data for an update: enable/disable/restart get verb keys;
 * everything else uses updated_successfully with the form title.
 *
 * @return array{0:string,1:string} [message_key, data]
 */
function kloxo_toast_update_pair($object = null, $subaction = null, $listClass = null): array
{
	$sa = is_string($subaction) ? strtolower(trim($subaction)) : '';
	if ($sa === 'enable' || $sa === 'disable' || $sa === 'restart') {
		$entity = '';
		if (is_object($object) && isset($object->modulename)
			&& is_string($object->modulename) && trim($object->modulename) !== '') {
			$entity = trim($object->modulename);
		} elseif (is_object($object) && isset($object->nname)
			&& is_string($object->nname) && trim($object->nname) !== '') {
			$nn = trim($object->nname);
			if (!in_array(strtolower($nn), array('localhost', 'admin', 'client-admin'), true)) {
				$entity = preg_replace('/___.+$/', '', $nn) ?? $nn;
			}
		}
		$class = is_string($listClass) && $listClass !== ''
			? strtolower($listClass)
			: (is_object($object) && function_exists('lget_class')
				? strtolower((string) lget_class($object)) : '');
		if ($entity === '' && $class !== '' && function_exists('get_description')) {
			$entity = kloxo_toast_resolve_label((string) get_description($class));
		}
		if ($entity === '' || preg_match('/^(enable|disable|restart)d?$/i', $entity) === 1) {
			$entity = 'Item';
		}
		if ($sa === 'enable') {
			return array('enabled_successfully', $entity);
		}
		if ($sa === 'disable') {
			return array('disabled_successfully', $entity);
		}

		return array('restarted_successfully', $entity);
	}

	return array('updated_successfully', kloxo_toast_update_what($object, $subaction, $listClass));
}

/**
 * Plain toast copy: resolve messagelib keys, strip HTML/links, keep the full text.
 * $max is ignored (kept for call-site compatibility); messages are not ellipsized.
 * Always returns a non-empty string when $message is non-empty.
 */
function kloxo_toast_plain($message, $value = '', int $max = 0): string
{
	global $g_language_mes;

	$key = trim(kloxo_string($message));
	if ($key === '') {
		return '';
	}

	$text = $key;
	if (isset($g_language_mes) && is_object($g_language_mes)
		&& isset($g_language_mes->__emessage) && is_array($g_language_mes->__emessage)
		&& isset($g_language_mes->__emessage[$key])) {
		$text = (string) $g_language_mes->__emessage[$key];
	} else {
		$text = kloxo_toast_humanize_key($key);
	}

	$text = preg_replace('/<url:[^>]*>.*?<\/url>/is', '', $text) ?? $text;
	$text = preg_replace('/<a\s[^>]*>.*?<\/a>/is', '', $text) ?? $text;
	$text = preg_replace('/<[^>]+>/', '', $text) ?? $text;
	$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$text = preg_replace('/\s+/', ' ', $text) ?? $text;
	$text = trim($text);

	$val = '';
	if (is_string($value) || is_numeric($value)) {
		$val = trim((string) $value);
	}
	if ($val !== '') {
		$val = preg_replace('/\s+/', ' ', $val) ?? $val;
		$val = preg_replace('/<[^>]+>/', '', $val) ?? $val;
		// The redirect carries the value HTML-escaped (HtmlLib::redirectQueryValue), so a tool's own quotes
		// showed up as &quot; / &#039;. Decode once, then drop angle brackets: the result is plain text
		// that every consumer escapes or JSON-encodes, and no tag can be rebuilt from an entity.
		$val = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$val = str_replace(array('<', '>'), '', $val);
		$val = trim($val);
		if (str_contains($text, '[%s]') || str_contains($text, '[%cs]')) {
			$text = str_replace(array('[%s]', '[%cs]'), $val, $text);
		} elseif ($val !== '' && !str_contains($text, $val)) {
			$text = rtrim($text, " \t.:") . ': ' . $val;
		}
	} else {
		// Prefer a clear fallback over a lone "saved." / "Saved:"
		if (str_contains($text, '[%s]') || str_contains($text, '[%cs]')) {
			if (preg_match('/\bsaved\b/i', $text) === 1) {
				$text = 'Settings saved.';
			} elseif (preg_match('/\bdeleted\b/i', $text) === 1) {
				$text = 'Deleted.';
			} elseif (preg_match('/\badded\b/i', $text) === 1) {
				$text = 'Added.';
			} elseif (preg_match('/\bfailed\b/i', $text) === 1) {
				$text = 'Update failed.';
			} else {
				$text = str_replace(array('[%s]', '[%cs]'), '', $text);
			}
		}
	}

	$text = preg_replace('/\s+/', ' ', $text) ?? $text;
	$text = trim($text, " \t:-");
	if ($text === '') {
		$text = kloxo_toast_humanize_key($key);
	}

	return $text;
}

function kloxo_string($value)
{
	if (is_string($value)) {
		return $value;
	}
	if ($value === null || $value === false) {
		return '';
	}
	if (is_scalar($value)) {
		return (string)$value;
	}

	return '';
}

function kloxo_implode($separator, $list)
{
	$sep = is_string($separator) ? $separator : ',';
	if (is_array($list)) {
		return implode($sep, $list);
	}
	if ($list === null || $list === false) {
		return '';
	}

	return (string)$list;
}

function kloxo_list_total_pages(int $total, int $pagesize): int
{
	$pagesize = max(1, $pagesize);
	$total = max(0, $total);
	if ($total === 0) {
		return 1;
	}

	return (int) ceil($total / $pagesize);
}

/**
 * Page numbers for a list pager. 0 is a gap.
 *
 * @return list<int>
 */
function kloxo_pager_window(int $current, int $total): array
{
	$total = max(1, $total);
	$current = min($total, max(1, $current));
	if ($total <= 9) {
		return range(1, $total);
	}
	$pages = array(1);
	$start = max(2, $current - 2);
	$end = min($total - 1, $current + 2);
	if ($start > 2) {
		$pages[] = 0;
	}
	for ($i = $start; $i <= $end; $i++) {
		$pages[] = $i;
	}
	if ($end < $total - 1) {
		$pages[] = 0;
	}
	$pages[] = $total;

	return $pages;
}

function kloxo_list_from($v)
{
	if (is_array($v)) {
		$out = array();
		foreach ($v as $p) {
			if (is_string($p) || is_numeric($p)) {
				$p = trim((string)$p);
				if ($p !== '') {
					$out[] = $p;
				}
			}
		}

		return $out;
	}
	if (!is_string($v) || trim($v) === '') {
		return array();
	}
	$out = array();
	foreach (explode(',', str_replace(' ', '', $v)) as $p) {
		$p = trim($p);
		if ($p !== '') {
			$out[] = $p;
		}
	}

	return $out;
}

function get_namelist_from_objectlist($ol, $key = null, $val = null)
{
	if (!is_array($ol) && !($ol instanceof Traversable)) {
		return array();
	}

	$name = array();
	if (!$key) {
		$key = "nname";
	}

	if ($val === null) {
		$val = $key;
	}

	foreach ($ol as $o) {
		if (!is_object($o)) {
			continue;
		}
		$name[$o->$key] = $o->display($val);
	}
	return $name;
}

function convert_to_associate($ar)
{
	foreach ($ar as $k => $v)  $ret[$v] = $v;
	return $ret;
}

function get_namelist_from_arraylist($ol, $key = null, $val = null)
{
	$name = array();
	if (!$key) {
		$key = "nname";
	}

	if ($val === null) {
		$val = $key;
	}

	foreach ((array) $ol as $o) $name[$o[$key]] = $o[$val];

	return $name;
}

function getNumericValue($var)
{
	// MR -- back to calculate

	$list = array("GB" => 1048576, "MB" => 1024, "KB" => 1, "%" => 1);

	foreach ($list as $k => $v) {
		if (strpos($var, " {$k}") !== false) {
			$var = (float)$var * $v;
			return $var;
		}
	}

	return $var;
}

/**
 * Quota counters (priv/used) are stored as strings: '', 'Unlimited', '10', '1024 MB'.
 * PHP 8 throws "Unsupported operand types: string + int" for '' + 1, so every
 * arithmetic on a quota value goes through this. Non-numeric text counts as 0.
 *
 * @param mixed $v
 * @return int|float
 */
function kloxo_quota_num($v)
{
	if (is_int($v) || is_float($v)) {
		return $v;
	}

	if (is_bool($v)) {
		return $v ? 1 : 0;
	}

	if (!is_string($v)) {
		return 0;
	}

	$v = trim($v);

	if ($v === '') {
		return 0;
	}

	if (!is_numeric($v)) {
		$v = getNumericValue($v);
		if (!is_int($v) && !is_float($v) && !is_numeric($v)) {
			return 0;
		}
	}

	$n = $v + 0;

	return $n;
}

/**
 * Limit fields that stay stored but are no longer offered on Resource Plan,
 * client Limit, or Add Client. PHP, SSL, statistics and CGI stay on as defaults
 * when a new plan or account does not carry them. A missing inode count
 * defaults to Unlimited; the quota collector does not read inode usage.
 *
 * @return list<string>
 */
function kloxo_limit_hidden_fields(): array
{
	return array(
		'mailinglist_num',
		'phpfcgiprocess_num',
		'totalinode_usage',
		'runstats_flag',
		'cgi_flag',
		'php_flag',
		'awstats_flag',
	);
}

/**
 * @param mixed $list
 * @return array<string, mixed>
 */
function kloxo_limit_form_list($list): array
{
	if (!is_array($list)) {
		return array();
	}
	foreach (kloxo_limit_hidden_fields() as $k) {
		unset($list[$k]);
	}

	return $list;
}

/**
 * Fill hidden site permissions and leftover counts when they were not posted.
 * An explicit stored value is left alone.
 *
 * @param mixed $priv
 */
function kloxo_limit_apply_hidden_defaults($priv): void
{
	if (!is_object($priv)) {
		return;
	}
	foreach (array('php_flag', 'ssl_flag', 'awstats_flag', 'cgi_flag') as $k) {
		if (!isset($priv->$k) || $priv->$k === '' || $priv->$k === null) {
			$priv->$k = 'on';
		}
	}
	foreach (array('mailinglist_num', 'phpfcgiprocess_num', 'totalinode_usage') as $k) {
		if (!isset($priv->$k) || $priv->$k === '' || $priv->$k === null) {
			$priv->$k = 'Unlimited';
		}
	}
}

/** Usage as a percentage of the limit, or null when the limit does not apply. */
function kloxo_quota_usage_percent($used, $priv): ?float
{
	if (is_unlimited($priv)) {
		return null;
	}
	$p = kloxo_quota_num($priv);
	if ($p <= 0) {
		return null;
	}

	return (kloxo_quota_num($used) / $p) * 100.0;
}

function kloxo_generalmisc_value(string $key, $default)
{
	try {
		global $login;
		if (!is_object($login) || !method_exists($login, 'getObject')) {
			return $default;
		}
		$g = $login->getObject('general');
		if (!is_object($g) || !isset($g->generalmisc_b) || !is_object($g->generalmisc_b)) {
			return $default;
		}
		$b = $g->generalmisc_b;
		if (!isset($b->$key) || $b->$key === '' || $b->$key === null) {
			return $default;
		}

		return $b->$key;
	} catch (Throwable $e) {
		return $default;
	}
}

/** Select values for Disable Percentage / Disable When Usage Reaches. */
function kloxo_disable_policy_choices(): array
{
	return array('off', '90', '95', '100', '105', '110', '120', '130', '150', '175', '200', '300');
}

/** 'off' or a positive integer string, or null when the value is not usable. */
function kloxo_disable_policy_normalize($value): ?string
{
	if ($value === null) {
		return null;
	}
	$raw = strtolower(trim((string) $value));
	if ($raw === 'off') {
		return 'off';
	}
	if ($raw === '' || !is_numeric($raw)) {
		return null;
	}
	$n = (int) $raw;

	return $n > 0 ? (string) $n : null;
}

/** General Disable Policy (normal 110). null when auto-disable is off. */
function kloxo_disable_policy_default(): ?int
{
	$raw = kloxo_disable_policy_normalize(kloxo_generalmisc_value('dpercentage', 110));
	if ($raw === null) {
		return 110;
	}
	if ($raw === 'off') {
		return null;
	}

	return (int) $raw;
}

/** Persist General Disable Percentage (`dpercentage`). */
function kloxo_disable_policy_save($value): void
{
	global $login;

	$store = kloxo_disable_policy_normalize($value);
	if ($store === null) {
		return;
	}
	try {
		if (!is_object($login) || !method_exists($login, 'getObject')) {
			return;
		}
		$g = $login->getObject('general');
		if (!is_object($g)) {
			return;
		}
		if (!isset($g->generalmisc_b) || !is_object($g->generalmisc_b)) {
			$g->generalmisc_b = class_exists('generalmisc_b')
				? new generalmisc_b(null, null, 'general')
				: new stdClass();
		}
		$g->generalmisc_b->dpercentage = $store;
		if (method_exists($g, 'setUpdateSubaction')) {
			$g->setUpdateSubaction();
		}
		if (method_exists($g, 'write')) {
			$g->write();
		}
	} catch (Throwable $e) {
		throw new lxException('could_not_save_file', '', 'dpercentage');
	}
}

/** General Notify Policy (normal 90). */
function kloxo_notify_policy_percent(): int
{
	$n = (int) kloxo_quota_num(kloxo_generalmisc_value('npercentage', 90));

	return $n > 0 ? $n : 90;
}

/**
 * Percentage at which this account is disabled, or null when auto-disable is off.
 * Per-account Disable When Usage Reaches overrides General Disable Percentage.
 */
function kloxo_disable_policy_percent($object): ?int
{
	if (is_object($object) && isset($object->disable_per) && $object->disable_per !== null
		&& $object->disable_per !== '') {
		$raw = $object->disable_per;
		if (is_string($raw) && strtolower(trim($raw)) === 'off') {
			return null;
		}
		if (is_numeric($raw)) {
			$n = (int) $raw;

			return $n > 0 ? $n : null;
		}
	}

	return kloxo_disable_policy_default();
}

/**
 * @return array{percent:?float, warn:bool, disable:bool}
 */
function kloxo_quota_policy_check($object, $used, $priv): array
{
	$percent = kloxo_quota_usage_percent($used, $priv);
	if ($percent === null) {
		return array('percent' => null, 'warn' => false, 'disable' => false);
	}
	$limit = kloxo_disable_policy_percent($object);

	return array(
		'percent' => $percent,
		'warn' => $percent >= kloxo_notify_policy_percent(),
		'disable' => ($limit !== null && $percent >= $limit),
	);
}

function kloxo_quota_notify_flag_paths(): array
{
	return array(
		'../etc/flag/disablenotifyforquota.flg',
		'../etc/flag/disablesendnotifyforquota.flg',
	);
}

function kloxo_quota_notify_suppressed(): bool
{
	foreach (kloxo_quota_notify_flag_paths() as $f) {
		if (is_file($f)) {
			return true;
		}
	}

	return false;
}

function kloxo_quota_notify_set(bool $suppress): void
{
	foreach (kloxo_quota_notify_flag_paths() as $f) {
		$dir = dirname($f);
		if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		if ($suppress) {
			@touch($f);
		} elseif (is_file($f)) {
			@unlink($f);
		}
	}
}

function isQuotaGreaterThanOrEq($used, $priv)
{
	if (is_unlimited($priv)) {
		return false;
	}
	if (is_unlimited($used)) {
		return true;
	}
	if (isOn($priv)) {
		return false;
	}
	if (isOn($used)) {
		return true;
	}

	$used = getNumericValue($used);
	$priv = getNumericValue($priv);

	return ((float)$used >= (float)$priv) ? true : false;
}

function isQuotaGreaterThan($used, $priv)
{
	if (is_unlimited($priv)) {
		return false;
	}
	if (is_unlimited($used)) {
		return true;
	}
	if (isOn($priv)) {
		return false;
	}
	if (isOn($used)) {
		return true;
	}

	$used = getNumericValue($used);
	$priv = getNumericValue($priv);

	return ((float)$used > (float)$priv) ? true : false;
}

function is_unlimited($val)
{
	if (is_array($val) || is_object($val) || $val === null || $val === '') {
		return false;
	}
	$s = strtolower(trim((string) $val));

	return ($s === 'unlimited' || $s === 'na');
}

function if_demo_throw()
{
	global $login;

	if (if_demo()) {
		throw new lxException ($login->getThrow("demo"));
	}
}

function if_demo()
{
	global $gbl, $sgbl, $g_demo;
	return $g_demo;
}

function lx_phpdebug()
{
	global $gbl, $sgbl;

	if ($sgbl->dbg <= 0) {
		return;
	}
	if (!lfile_exists("/tmp/.php_debug")) {
		return;
	}

	$fp = lfopen("/tmp/.php_debug", "r");
	$s = fgets($fp, 1024);
	fclose($fp);

	$s = preg_replace("/--noraise /i", "", $s);
	$arr = parse_url($s);
	parse_str($arr['query'], $out);

	$ghtml->print_input("hidden", "start_debug", "1");
	$ghtml->print_input("hidden", "debug_port", $out['debug_port']);
	$ghtml->print_input("hidden", "debug_text_mode", "1");
	$ghtml->print_input("hidden", "debug_no_cache", "1095197145");
}

function create_simpleObject($arglist)
{
	$obj = new Remote();

	foreach ($arglist as $k => $v) {
		$obj->$k = $v;
	}
	return $obj;
}

function lx_sync()
{
	global $gbl, $sgbl, $login;
	$login->was();
}

function get_current_file()
{
	$n = basename(dirname($_SERVER['PHP_SELF']));
	return $n;
}

function array_flatten($a, $pref = null)
{
	$ret = array();
	foreach ($a as $i => $j) {
		if (is_array($j)) {
			$ret = array_merge($ret, array_flatten($j, "$pref$i"));
		} else {
			$ret["$pref$i"] = $j;
		}
	}
	return $ret;
}

function get_general_image_path($v = null)
{

	return add_http_host("/theme/general/$v");
}

/**
 * @return void
 * @param
 * @param
 * @desc  part of the getting-image-through-http (to enable caching) madness.
 */
function add_http_host($elem)
{
	global $gbl, $sgbl, $login, $ghtml;
	return $elem;

	$host = $_SERVER['SERVER_NAME'];
	//$port = $sgbl->__var_prog_port;
	//$host = "http://" . $host . ":" .  "$port";
	//$host = "https://" . $host . ":" .  "$port";
	return $host . $elem;
}

function get_image_path($path = null)
{
	global $login;

	$icon = 'collage';
	try {
		if (is_object($login) && method_exists($login, 'getSpecialObject')) {
			$sp = $login->getSpecialObject('sp_specialplay');
			if (is_object($sp) && !empty($sp->icon_name)) {
				$icon = (string) $sp->icon_name;
			}
		}
	} catch (Throwable $e) {
	}
	$path = is_string($path) ? $path : '';

	return "/theme/icon/{$icon}/{$path}";
}

/**
 * Quote a value for legacy Sqlite rawQuery strings (security LL3 / MM6).
 * Prefer getRowsWhere/setRow; use this only when raw SQL is unavoidable.
 */
function kloxo_sql_quote($value): string
{
	return str_replace("'", "''", (string) $value);
}

/** True when $name is a safe SQL identifier (table/column). */
function kloxo_sql_ident($name): bool
{
	return is_string($name) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
}

/**
 * SQLite ORDER BY expression for a list sort key.
 * Quota columns live in used_q_*; list headers such as Plan and Parent are display fields.
 * Sorting by the header name itself makes SQLite fail and the list comes back empty.
 */
function kloxo_sqlite_order_expr($class, $sortby): string
{
	$sortby = is_string($sortby) ? $sortby : '';
	if (!kloxo_sql_ident($sortby)) {
		return 'nname';
	}

	$quota = false;
	if (function_exists('get_classvar_description') && is_string($class) && $class !== '') {
		$desc = get_classvar_description($class, $sortby);
		if (is_array($desc) && isset($desc[0]) && is_string($desc[0]) && strpos($desc[0], 'q') !== false) {
			$quota = true;
		}
	}
	$knownQuota = array(
		'client_num' => true,
		'maindomain_num' => true,
		'domain_num' => true,
		'traffic_usage' => true,
		'totaldisk_usage' => true,
		'maildisk_usage' => true,
		'mailaccount_num' => true,
		'mysqldb_num' => true,
		'ftpuser_num' => true,
		'subdomain_num' => true,
	);
	if ($quota || isset($knownQuota[$sortby])) {
		$col = 'used_q_' . $sortby;
		if (kloxo_sql_ident($col)) {
			return '(' . $col . ' + 0)';
		}
	}

	$map = array(
		'resourceplan_used_f' => 'resourceplan_used',
		'parent_name_f' => 'parent_clname',
		'parent_name' => 'parent_clname',
	);
	if (isset($map[$sortby]) && kloxo_sql_ident($map[$sortby])) {
		return $map[$sortby];
	}

	if (substr($sortby, -6) === '_per_f') {
		$base = substr($sortby, 0, -6);
		$col = 'used_q_' . $base;
		if (kloxo_sql_ident($base) && kloxo_sql_ident($col)) {
			return '(' . $col . ' + 0)';
		}
	}

	return $sortby;
}

/**
 * Build col = 'quoted' for legacy getRowsWhere (security RR2).
 * Prefer Sqlite::getRows($field, $value) for simple equality.
 */
function kloxo_sql_eq($field, $value): string
{
	if (!kloxo_sql_ident((string) $field)) {
		return '0 = 1';
	}

	return $field . " = '" . kloxo_sql_quote($value) . "'";
}

/**
 * AND of kloxo_sql_eq pairs (security RR2).
 *
 * @param array<string, mixed> $pairs
 */
function kloxo_sql_and_eq(array $pairs): string
{
	if ($pairs === array()) {
		return '0 = 1';
	}
	$parts = array();
	foreach ($pairs as $field => $value) {
		$parts[] = kloxo_sql_eq((string) $field, $value);
	}

	return implode(' AND ', $parts);
}

/**
 * LIKE clause with quoted value (security SS5 / SS1).
 * $mode: contains → %v%, csv → %,v,%, prefix → v%, suffix → %v
 *
 * `%` and `_` in the value are literal. They are escaped with `!` and the clause says `ESCAPE '!'`:
 * a backslash escape only works in MariaDB, SQLite ignores it without an ESCAPE clause, so a name such
 * as `client-jo_e` never matched (no unread message/ticket indicator, empty search results).
 */
function kloxo_sql_like($field, $value, string $mode = 'contains'): string
{
	if (!kloxo_sql_ident((string) $field)) {
		return '0 = 1';
	}
	$raw = str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), (string) $value);
	$q = kloxo_sql_quote($raw);
	switch ($mode) {
		case 'csv':
			$like = "LIKE '%," . $q . ",%'";
			break;
		case 'prefix':
			$like = "LIKE '" . $q . "%'";
			break;
		case 'suffix':
			$like = "LIKE '%" . $q . "'";
			break;
		case 'contains':
		default:
			$like = "LIKE '%" . $q . "%'";
			break;
	}

	return $field . ' ' . $like . " ESCAPE '!'";
}

/**
 * Intentional residual surfaces (security MM6; security NN6; security OO6;
 * security PP6; security QQ6; security RR6; security SS6; security TT6;
 * security UU6; security VV6; security WW6; security XX6; security YY6;
 * security ZZ6; security AAA6; security BBB6; security CCC6; security DDD6; security EEE6; security FFF6; security GGG6; security HHH6; security III6; security JJJ6; security KKK6; security LLL6; security MMM6; security NNN6): crypt() verify-only
 * in check_password; getShellCommand stub; SMTP/FormMail stubs; ExtJS retained
 * for UI; gated unserialize / allow-listed eeval; toast icon SVG via
 * allow-listed innerHTML. Do not mint new crypt/md5 password hashes.
 */

function randomString($length)
{
	// CSPRNG (security Y1) — used by getCSRFToken and password salts.
	$length = (int) $length;
	if ($length < 1) {
		return '';
	}
	$keys = array_merge(range(0, 9), range('a', 'z'), range('A', 'Z'));
	$max = count($keys) - 1;
	$key = '';
	for ($i = 0; $i < $length; $i++) {
		$key .= $keys[random_int(0, $max)];
	}

	return $key;
}

function DBG_GetBacktrace($traceArr)
{
	if ($sgbl->dbg < 0) {
		return;
	}

	$s = '';
	$MAXSTRLEN = 64;

	$s = '<pre align=left>';
	array_shift($traceArr);
	$tabs = sizeof($traceArr) - 1;
	foreach ($traceArr as $arr) {
		for ($i = 0; $i < $tabs; $i++) {
			$s .= ' &nbsp; ';
		}

		$tabs -= 1;
		if (isset($arr['class'])) {
			$s .= $arr['class'] . '.';
		}
		$args = array();
		foreach ((array) $arr['args'] as $v) {
			if (is_null($v)) {
				$args[] = 'null';
			} else {
				if (is_array($v)) {
					$args[] = 'Array[' . sizeof($v) . ']';
				} else {
					if (is_object($v)) {
						$args[] = 'Object:' . get_class($v);
					} else {
						if (is_bool($v)) {
							$args[] = $v ? 'true' : 'false';
						} else {
							$v = (string) @$v;
							$str = kloxo_html(substr($v, 0, $MAXSTRLEN));
							if (strlen($v) > $MAXSTRLEN) $str .= '...';
							$args[] = "\"" . $str . "\"";
						}
					}
				}
			}
		}
		$s .= $arr['function'] . '(' . implode(',', $args) . ')';
		$Line = (isset($arr['line']) ? $arr['line'] : "unknown");
		$File = (isset($arr['file']) ? $arr['file'] : "unknown");
		$s .= sprintf("# line %4d, file: <a href=\"file:/%s\">%s</a>", $Line, $File, $File);
		$s .= "\n";
	}
	$s .= '</pre>';
	return $s;
}

function getInfo($b)
{
	if (is_object($b) && is_subclass_of($b, 'lxclass')) {
		return $b->get__table() . ':' . $b->nname;
	} else {
		return $b;
	}
}

function backtrace_once()
{
	global $gbl, $sgbl, $login, $ghtml;
	if ($sgbl->dbg < 2) {
		return;
	}

	$v = debug_backtrace();
	$count = 0;
	$string = null;
	foreach ($v as $q) {
		$count++;
		if ($count === 1) {
			continue;
		}

		if ($count > 2) break;
		if ($count === 2 && (basename($q['file']) === 'sqlitelib.php')) {
			return null;
			continue;
		}
		$string .= $q['file'] . ":" . $q['line'] . ": " . $q['function'] . '(';
		if (isset($q['args'])) {
			foreach ($q['args'] as $a) {
				if (is_array($a)) {
					foreach ($a as $b) {
						if (is_array($b)) {
							foreach ($b as $c) {
								$string .= ', ' . getInfo($c);
							}
						} else {
							$string .= ', ' . getInfo($b);
						}
					}
				} else {
					$string .= $a;
				}
			}
		}
		$string .= ")<br>\n";
	}

	return $string;
}

function debugBacktrace($flag = false)
{
	global $gbl, $sgbl, $login, $ghtml;
	$string = null;

	if ($sgbl->dbg < 2) {
		return;
	}
	$v = debug_backtrace();
	foreach ($v as $q) {
		$string .= $q['file'] . ":" . $q['line'] . ": " . $q['function'] . '(';
		if (isset($q['args'])) {
			foreach ($q['args'] as $a) {
				if (is_array($a)) {
					foreach ($a as $b) {
						if (is_array($b)) {
							foreach ($b as $c) {
								$string .= ', ' . getInfo($c);
							}
						} else {
							$string .= ', ' . getInfo($b);
						}
					}
				} else {
					if (is_string($a)) {
						$string .= $a;
					}
				}
			}
		}
		$string .= ")<br>\n";
	}
	if ($flag) {
		return $string;
	}

	dprintr($string);
}

function lx_strip_tags($str)
{
	$nstr = strip_tags($str);

	$nstr = preg_replace("/\s+/", " ", $nstr);
	return $nstr;
}

class Language_Mes
{

}

function get_language()
{
	global $gbl, $sgbl, $login, $ghtml;
	if (is_object($login) && isset($login->getSpecialObject('sp_specialplay')->language)) {
		$lan = $login->getSpecialObject('sp_specialplay')->language;
	} else {
		$lan = 'en';
	}

	// MR -- change en to en-us
	if ($lan === 'en') { $lan = 'en-us'; }

	return $lan;
}

function get_charset()
{
	$lang = get_language();
	$charset = @ lfile_get_contents("lang/$lang/charset");
	$charset = trim($charset);
	return $charset;
}

function print_meta_lan()
{
	global $gbl, $sgbl, $login, $ghtml;
	$lan = get_language();
	$charset = @ lfile_get_contents("lang/$lan/charset");
	$charset = trim($charset);
//	print("<head>");
	if ($charset) {
		print("<meta http-equiv=\"Content-Type\" content=\"text/html; charset=$charset\" />");
	} else {
		print("<meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\" />");
	}
}

function init_language()
{
	global $gbl, $sgbl, $login, $ghtml;
	global $g_language_mes, $g_language_desc;

	$language = get_language();

	if (lxfile_exists("lang/$language/messagelib.php")) {
		include_once("lang/$language/messagelib.php");
	} else {
		include_once("lang/en-us/messagelib.php");
	}

	if (lxfile_exists("lang/$language/langfunctionlib.php")) {
		include_once("lang/$language/langfunctionlib.php");
	} else {
		include_once("lang/en-us/langfunctionlib.php");
	}

	if (lxfile_exists("lang/$language/langkeywordlib.php")) {
		include_once("lang/$language/langkeywordlib.php");
	} else {
		include_once("lang/en-us/langkeywordlib.php");
	}

	if (lxfile_exists("lang/$language/desclib.php")) {
		include_once("lang/$language/desclib.php");
	} else {
		include_once("lang/en-us/desclib.php");
	}

	$g_language_mes = new Language_Mes();
	$g_language_mes->__information = $__information;
	$g_language_mes->__emessage = $__emessage;
	$g_language_mes->__keyword = $__keyword;

/*
	$g_language_mes->__help = $__help;
	$g_language_mes->__helpvar = $__helpvar;
*/
	// __help and __helpvar until 6.1.6 doesn't exist, so make choice
	$g_language_mes->__help = (isset($__help)) ? $__help : '';
	$g_language_mes->__helpvar = (isset($__helpvar)) ? $__helpvar : '';

	$g_language_mes->__throw = $__throw;

	$g_language_desc = new Remote();
	$g_language_desc->__description = $__description;
}

/*
	MR - this function trouble if running on php 7.0+
	TODO: still using til Kloxo CP using php70s+
*/
function lx_error_handler($errno, $errstr, $file, $line)
{
	global $gbl, $sgbl, $login, $ghtml;
	global $last_error;

	$last_error = $errstr;

	if ($sgbl->dbg < 0) {
		return;
	}

	if (error_reporting() === 0) {
		return;
	}

	static $error = "";
	$pos = "$file:$line: $errstr";
	$error .= $pos . "\n";
	lfile_put_contents(kloxo_php_error_log_path(), $error);

	dprint("\n### PHP Error detected\n");
	dprint("### Notice: $errstr\n");
       dprint("### File:$file\n");
       dprint("### Line number: $line\n");
	dprint("### End PHP Error information\n\n");
}

/**
 * @return void
 * @param
 * @param
 * @desc Truly random and insane way to encrypt the image/form names so that hackers won't easily understand teh program structure, (which is clearly visible in these names...)
 */
function createEncName($name)
{
	global $gbl;

	return $name;

	if ($sgbl->dbg > 0) {
		return $name;
	}

	$name = str_replace("_", "", $name);
	$name = str_replace("php", "", $name);
	$name = str_replace("a", "r", $name);
	$name = str_replace("e", "z", $name);
	$name = str_replace("i", "q", $name);
	$name = str_replace("o", "j", $name);
	$name = str_replace("t", "y", $name);
	$name = str_replace("s", "x", $name);
	$name = str_replace("r", "p", $name);

	return $name;
}

/**
 * Path to the AES key used to seal realpass at rest (security X1).
 */
function kloxo_realpass_key_path()
{
	global $sgbl;

	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';

	return $root . '/etc/conf/realpass.key';
}

/** 32-byte key material, or '' if missing. */
function kloxo_realpass_key_bytes()
{
	static $cached = null;
	if ($cached !== null) {
		return $cached;
	}
	$path = kloxo_realpass_key_path();
	if (!is_file($path) || !is_readable($path)) {
		$cached = '';

		return $cached;
	}
	$raw = trim((string) @file_get_contents($path));
	if ($raw === '') {
		$cached = '';

		return $cached;
	}
	// Accept hex (64 chars) or raw/base64.
	if (preg_match('/^[0-9a-fA-F]{64}$/', $raw)) {
		$cached = hex2bin($raw);

		return is_string($cached) ? $cached : '';
	}
	$bin = base64_decode($raw, true);
	if (is_string($bin) && strlen($bin) === 32) {
		$cached = $bin;

		return $cached;
	}
	if (strlen($raw) === 32) {
		$cached = $raw;

		return $cached;
	}
	$cached = hash('sha256', $raw, true);

	return $cached;
}

/**
 * Seal plaintext realpass for DB storage. Prefer AES-256-GCM (__lxen2:);
 * fall back to legacy __lxen: base64 only when no key exists yet.
 */
function kloxo_realpass_seal($plain)
{
	$plain = is_string($plain) ? $plain : '';
	$key = kloxo_realpass_key_bytes();
	if ($key === '' || !function_exists('openssl_encrypt')) {
		return '__lxen:' . base64_encode($plain);
	}
	$iv = random_bytes(12);
	$tag = '';
	$ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
	if (!is_string($ct) || $ct === '' || !is_string($tag) || strlen($tag) !== 16) {
		return '__lxen:' . base64_encode($plain);
	}

	return '__lxen2:' . base64_encode($iv . $tag . $ct);
}

/** Open a sealed or legacy realpass value to plaintext. */
function kloxo_realpass_open($stored)
{
	$stored = is_string($stored) ? $stored : '';
	if ($stored === '') {
		return '';
	}
	if (str_starts_with($stored, '__lxen2:')) {
		$key = kloxo_realpass_key_bytes();
		$raw = base64_decode(substr($stored, 8), true);
		if ($key === '' || !is_string($raw) || strlen($raw) < 28 || !function_exists('openssl_decrypt')) {
			return '';
		}
		$iv = substr($raw, 0, 12);
		$tag = substr($raw, 12, 16);
		$ct = substr($raw, 28);
		$pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

		return is_string($pt) ? $pt : '';
	}
	if (str_starts_with($stored, '__lxen:')) {
		$pt = base64_decode(substr($stored, 7), true);

		return is_string($pt) ? $pt : '';
	}

	return $stored;
}

function kloxo_password_hash($plain)
{
	if (!is_string($plain) || $plain === '') {
		return '';
	}
	// Argon2id only — no PASSWORD_DEFAULT / crypt fallback (security LL6; security Y7).
	if (!defined('PASSWORD_ARGON2ID')) {
		return '';
	}
	$h = password_hash($plain, PASSWORD_ARGON2ID);
	if (is_string($h) && $h !== '') {
		return $h;
	}
	// Fail closed — never mint MD5-crypt (security Y7).

	return '';
}

/**
 * Bcrypt for htpasswd / dir-protect files (security W1).
 * Apache 2.4 and nginx auth_basic accept $2y$; Argon2id does not.
 */
function kloxo_htpasswd_hash($plain)
{
	if (!is_string($plain) || $plain === '') {
		return '';
	}
	$h = password_hash($plain, PASSWORD_BCRYPT);
	if (is_string($h) && $h !== '') {
		return $h;
	}

	return kloxo_password_hash($plain);
}

/** True when a stored hash should be upgraded to Argon2id (security W2). */
function kloxo_password_needs_rehash($enc)
{
	if (!is_string($enc) || $enc === '') {
		return true;
	}
	// Argon2id only (security LL6) — legacy hashes always need rehash.
	if (!defined('PASSWORD_ARGON2ID')) {
		return true;
	}
	$info = function_exists('password_get_info') ? password_get_info($enc) : null;
	if (is_array($info) && isset($info['algo']) && $info['algo'] !== 0 && $info['algo'] !== null) {
		return password_needs_rehash($enc, PASSWORD_ARGON2ID);
	}

	return true;
}

function check_password($unenc, $enc)
{
	if (!is_string($unenc) || !is_string($enc) || $unenc === '' || $enc === '') {
		return false;
	}
	$info = function_exists('password_get_info') ? password_get_info($enc) : null;
	if (is_array($info) && isset($info['algo']) && $info['algo'] !== 0 && $info['algo'] !== null) {
		return password_verify($unenc, $enc);
	}
	// Legacy MD5-crypt / DES verify only — never mint new crypt hashes (security KK6).
	return hash_equals($enc, (string) crypt($unenc, $enc));
}
/*
	MR - this function trouble if running on php 7.0+
	TODO: still using til Kloxo CP using php70s+
*/
function lx_exception_handler($e)
{
	global $gbl, $sgbl, $login, $ghtml;

	// MariaDB down: point at the recovery console (it needs no database)
	// instead of a bare "No such file or directory".
	if (class_exists('KloxoRecovery', false) && KloxoRecovery::isDatabaseDown($e)
		&& PHP_SAPI !== 'cli' && !headers_sent()) {
		http_response_code(503);
		header('Cache-Control: no-store');
		print(KloxoRecovery::databaseDownHtml());
		return;
	}

	$var = (is_object($e) && isset($e->variable)) ? $e->variable : '';
	$val = (is_object($e) && isset($e->value)) ? $e->value : '';
	print("Error message: {$e->getMessage()} {$var} {$val}\n");

	if ($sgbl->dbg <= 0) {
		return;
	}
	$tr = $e->getTrace();
	$trace = "";
	foreach ($tr as $a) {
		$trace .= $a["file"] . ":" . $a["line"] . ":";
		if (isset($a["class"])) {
			$trace .= $a["class"] . ":";
		}
		$trace .= $a["function"] . "(";
		$trace .= ")\n";
	}
	lfile_put_contents(kloxo_php_error_log_path(), $trace);
}

function check_raw_password($class, $client, $pass)
{
	if (!$class || !$client || !$pass) {
		return false;
	}
	$class = (string) $class;
	$client = (string) $client;
	$pass = (string) $pass;
	// Table name whitelist only (security U1) — never interpolate into raw SQL.
	if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class)
		|| !preg_match('/^[A-Za-z0-9._@-]{1,64}$/', $client)) {
		return false;
	}

	$rawdb = new Sqlite(null, $class);
	$password = $rawdb->getRows('nname', $client);
	if (!is_array($password) || !isset($password[0]['password'])) {
		return false;
	}
	$enp = $password[0]['password'];

	if ($enp && check_password($pass, $enp)) {
		// Upgrade legacy MD5-crypt / weak hashes on successful login (security W2).
		if (function_exists('kloxo_password_needs_rehash') && kloxo_password_needs_rehash((string) $enp)) {
			$new = kloxo_password_hash($pass);
			if (is_string($new) && $new !== '') {
				// setRow path (security OO4) — same as forgot-password Y8; nname validated above.
				$rawdb->setRow('nname', $client, array(
					'nname' => $client,
					'password' => $new,
				));
			}
		}

		return true;
	}
	return false;
}

/**
 * @return void
 * @param
 * @param
 * @desc  Checks if the client is disabled and exits immedeiately showing a message.
 */
function check_if_disabled_and_exit()
{
	global $gbl, $sgbl, $login, $ghtml;

	$contact = "administrator";

	// Admin (by cttype or nname) is never blocked by cpstatus. A wiped cttype
	// after a bad partial UPDATE used to treat admin as a normal client.
	$isAdminLogin = is_object($login)
		&& ((method_exists($login, 'isAdmin') && $login->isAdmin())
			|| (isset($login->nname) && $login->nname === 'admin'));

	$disabled = false;
	if (is_object($login) && method_exists($login, 'isAuxiliary') && $login->isAuxiliary()
		&& isset($login->__auxiliary_object) && is_object($login->__auxiliary_object)
		&& !$login->__auxiliary_object->isOn('cpstatus')) {
		$disabled = true;
	} elseif (!$isAdminLogin) {
		$disabled = is_object($login) && !$login->isOn('cpstatus');
	}

	if (!$disabled) {
		return;
	}

	Utmp::updateUtmp($gbl->c_session->nname, $login, 'disabled');
	$ghtml->print_css_source("/theme/css/common.css");

	$msg = "This login has been Disabled. Please contact the $contact";
	if ($sgbl->isLxlabsClient()) {
		$msg = "This login has been Disabled due to non-payment. Please pay the invoice below, and your account will automatically get enabled.";
		$ghtml->__http_vars['frm_emessage'] = $msg;
		$ghtml->print_message();
		$login->print_invoice();
	} else {
		$ghtml->__http_vars['frm_emessage'] = $msg;
		$ghtml->print_message();
		// Simplicity only updates the status bar — print a visible page body too.
		$esc = htmlspecialchars($msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		echo '<div class="div_display_die" style="margin:2em;font:14px sans-serif">'
			. $esc . ' <a href="/lib/php/logout.php">Sign out</a></div>';
	}

	$gbl->c_session->delete();
	$gbl->c_session->was();
	exit(0);
}

/**
 * Session timeout in seconds for every account. The admin decides it for all
 * clients on the Login Options page (general > generalmisc_b > session_timeout);
 * an unset value falls back to the admin's own stored value, then 18000. Floor 100.
 */
function kloxo_session_timeout($account = null)
{
	global $login;

	$seconds = 0;

	try {
		$holder = is_object($login) ? $login : $account;
		if (is_object($holder)) {
			$gen = $holder->getObject('general')->generalmisc_b;
			$seconds = (int) ($gen->session_timeout ?? 0);
		}
	} catch (Throwable $e) {
		$seconds = 0;
	}

	if ($seconds <= 0 && is_object($account) && method_exists($account, 'isAdmin') && $account->isAdmin()) {
		try {
			$seconds = (int) $account->getSpecialObject('sp_specialplay')->ssession_timeout;
		} catch (Throwable $e) {
			$seconds = 0;
		}
	}

	if ($seconds <= 0) {
		$seconds = 18000;
	}

	return $seconds < 100 ? 100 : $seconds;
}

function delete_expired_ssessions()
{
	global $gbl, $sgbl, $login, $ghtml;

	$s_l = $login->getList("ssessionlist");

	if(!empty($s_l)){
		foreach ($s_l as $s) {
			if (!is_object($s)) {
				continue;
			}
			$timeout = (int) $s->last_access + kloxo_session_timeout($login);
			dprint($s->nname);
			if ($timeout < time()) {
				$s->delete();
				Utmp::updateUtmp($s->nname, $login, "Session Expired");
			}
		}
	}
}

function createTreeObject($name, $img, $imgstr, $url, $open, $help, $alt)
{
	static $val;

	// Do not str_replace("'", "\'") here. print_tree embeds these via
	// HtmlLib::jsString (json_encode). Pre-escaping broke restore checkboxes:
	// type=\'checkbox\' is not a valid HTML type, so the browser showed a
	// text field whose value was \'client-…\'.
	$val++;
	$name = $name . $val;
	$tobj = new Tree(null, null, $name);
	$tobj->img = $img;
	$tobj->imgstr = $imgstr;
	$tobj->url = $url;
	$tobj->open = $open;
	$tobj->help = $help;
	$tobj->alt = $alt;
	return $tobj;
}

/**
 * @return void
 * @param
 * @param
 * @desc A generic function, that can be used by all programs. Does all the basic login stuff.
 */
function initProgramlib($ctype = null)
{
	global $gbl, $sgbl, $login, $ghtml;

// /*
	// --- solution for some scripts running well in slave
	// REVERT - back to original
	if ($sgbl->is_this_slave()) {
		print("This is a Slave Server. Operate it at the Master server.\n");
		exit;
	}
// */
	static $var = 0;
	$var++;

	$progname = $sgbl->__var_program_name;
	// MR -- disable because trouble in php7
	set_exception_handler("lx_exception_handler");
//	xdebug_disable();
	// MR -- disable because trouble in php7
	set_error_handler("lx_error_handler");

//	setcookie("XDEBUG_SESSION", "sess");

	if ($var >= 2) {
		dprint("initProgramlib called twice \n <br> ");
	}

	if ($ctype === 'superadmin') {
		$sgbl->__var_dbf = $sgbl->__path_supernode_db;
		$sgbl->__path_admin_pass = $sgbl->__path_super_pass;
		$sgbl->__var_admin_user = $sgbl->__var_super_user;
		$login = new SuperClient(null, null, 'superadmin', 'login', 'forced');
		$login->get();
		return;
	} else if ($ctype === "guest") {
		$login = new Client(null, null, "____________", "guest");
		$login->get();
		return;
	} else if ($ctype != "") {
		$login = new Client(null, null, $ctype, "login", "forced");
		$login->get();
		return;
	}

	$sessobj = null;
	$cookiePrefix = $progname;
	if (is_object($ghtml) && $ghtml->frm_consumedlogin === 'true') {
		$cookiePrefix .= '-consumed';
	}
	$session_id = kloxo_cookie_string($cookiePrefix . '-session-id');
	if ($session_id !== '') {
		$clientname = kloxo_cookie_string($cookiePrefix . '-clientname');
		$classname = kloxo_cookie_string($cookiePrefix . '-classname');
		if ($classname === 'superclient') {
			$sgbl->__var_dbf = $sgbl->__path_supernode_db;
			$sgbl->__path_admin_pass = $sgbl->__path_super_pass;
			$sgbl->__var_admin_user = $sgbl->__var_super_user;
		}
		if ($classname === 'slave') {
			$sgbl->__var_dbf = $sgbl->__path_slave_db;
		}
		$sessobj = kloxo_restore_cookie_login($classname, $clientname, $session_id);
	}

	if (!$sessobj || $sessobj->dbaction === 'add') {
		// Legacy frm_ssl unserialize login removed (security N5).
		if (isset($ghtml->frm_ssl) && $ghtml->frm_ssl) {
			print("SSL Connection Failed <br> \n");
			exit;
		}
	}

	//get_savedlogin($classname, $clientname);
	//print_time('login_get', "Login Get");
	//dprintr($login);

   //avoid some php warnings
   if (isset($login)) {
      $gbl->client = $login->nname;
      $gbl->client_ttype = $login->cttype;
   }

	//dprintr($login->hpfilter);

	// This means the session object got created fresh.
	if (!$sessobj || $sessobj->dbaction === 'add') {
		dprint("Session id is empty. Clearing cookies and redirect to login.");
		clear_all_cookie();
		$ghtml->print_redirect_self("/login/");
	}

	$gbl->c_session = $sessobj;

	if (!empty($sessobj->__kloxo_load_failed)) {
		if (!headers_sent()) {
			http_response_code(503);
			header('Retry-After: 1');
			header('Content-Type: text/html; charset=utf-8');
		}
		echo '<p>The panel session was busy. Reload the page. If this stays, <a href="/login/">sign in</a> again.</p>';
		exit;
	}

	if ($login->getClName() !== $sessobj->parent_clname) {
		dprint_r($login->ssession_l);
		dprint(" <br> $session_id <br> <br> <br> ");
		print("Session error! Login again.");
		clear_all_cookie();
		$ghtml->print_redirect_self("/login/?frm_emessage=sessionname_not_client");
	}

	$gen = $login->getObject('general')->generalmisc_b;

	if (!$gen->isOn('disableipcheck') && $_SERVER['REMOTE_ADDR'] != $sessobj->ip_address) {
		$hostname = gethostbyaddr($_SERVER['REMOTE_ADDR']);
		log_message("An attempt to hack from $hostname (" . $_SERVER['REMOTE_ADDR'] . ") with sess $sessobj->nname, session ip: $sessobj->ip_address");

		if ($gen->isOn('disableipcheck')) {
		} else {
			clear_all_cookie();
			if ($gbl->c_session->ssl_param) {
				$sessobj->delete();
				$sessobj->write();
				$ghtml->print_redirect("{$gbl->c_session->ssl_param['backurl']}&frm_emessage=ipaddress_changed_amidst_session");
			} else {
				$ghtml->print_redirect_self("/login/?frm_emessage=ipaddress_changed_amidst_session");
			}
		}
	}

	// last_access is often a string from SQLite; PHP 8 throws
	// "Unsupported operand types: string + int" for '' + N.
	$timeout = (int) $sessobj->last_access + kloxo_session_timeout($login);
	$sessobj->timeout = $timeout;
	//$timeout  =  $sessobj->last_access + 4;
	$sessobj->last_access = time();
	$sessobj->setUpdateSubaction();

	if ($sessobj->auxiliary_id) {
		$aux = new Auxiliary(null, null, $sessobj->auxiliary_id);
		$aux->get();
		$login->__auxiliary_object = $aux;
	}

	if (time() > $timeout) {
		$sessobj->delete();
		$sessobj->write();
		//print("session error timeout");
		if ($gbl->c_session->ssl_param) {
			$ghtml->print_redirect("{$gbl->c_session->ssl_param['backurl']}&frm_emessage=session_timeout");
		} else {
			$ghtml->print_redirect_self("/login/?frm_emessage=session_timeout");
		}
	}

	addToUtmp($sessobj, 'update');
}

function clear_all_cookie()
{
	global $gbl, $sgbl, $login, $ghtml;
	$progname = $sgbl->__var_program_name;

	$search = $progname;
	if ($ghtml->frm_consumedlogin === 'true') {
		$search .= "-consumed";
	}

	foreach ($_COOKIE as $k => $v) {
		if (csb($k, $search)) {
			setcookie($k, "", time() - 360000000);
		}
	}
}

function checkPublicKey($string, $encrypted_string)
{
	$res = lfile_get_contents("__path_program_root/etc/authorized_keys");
	$public_key = $res;
	$pubkey_res = openssl_get_publickey($public_key);
	openssl_public_decrypt($encrypted_string, $decrypted_string, $public_key);
	if ($decrypted_string === $string) {
		return true;
	}

	return false;
}

function initSession($object, $ssl_param, $consuming_parent)
{
	global $gbl, $sgbl, $login, $ghtml;
	$progname = $sgbl->__var_program_name;

	$session = randomString(50);

	//clear_all_cookie();
	// Making cookie persistent, otherwise IE will not pass it to new windows. Needed in the file selector. Set the expiration to 10 years in the future. Needed for brain damaged ie, which cannot recognize server time.
	$cookietime = time() + 24 * 60 * 60 * 365 * 80;
	//$cookietime = 0;
	header('P3P: CP="CAO PSA OUR"');

	$ckstart = $progname;

	if ($consuming_parent) {
		$ckstart .= "-consumed";
	}

	if ($object->isAuxiliary()) {
		$name = $object->__auxiliary_object->nname;
		$class = $object->__auxiliary_object->getClass();
	} else {
		$name = $object->nname;
		$class = $object->getClass();
	}

	setcookie("$ckstart-clientname", $name, $cookietime, '/');
	setcookie("$ckstart-classname", $class, $cookietime, '/');
	setcookie("$ckstart-session-id", $session, $cookietime, '/');
	$object->__session_id = $session;

	dprint("Set cookies<br/>");

	$hostname = $_SERVER['REMOTE_ADDR'];

	$sessobj = new Ssession(null, null, $session);
	$sessa['nname'] = $session;
	$sessa['ip_address'] = $_SERVER['REMOTE_ADDR'];
	$sessa['cttype'] = $object->getLoginType();
	$sessa['hostname'] = $hostname;
	$sessa['tsessionid'] = randomString(30);
	// Login time is set to null. This is set to the correct time inside display.php. This allows us to figure out the first run of display.php.
	$sessa['logintime'] = time();
	$sessa['ssession_vars'] = array();
	$sessa['http_vars'] = array();
	$sessa['parent_clname'] = $object->getClName();
	$sessa['consuming_parent'] = $consuming_parent;
	$sessa['auxiliary_id'] = $object->getAuxiliaryId();
	$sessa['ssl_param'] = $ssl_param;

	$timeout = kloxo_session_timeout($object);

	$sessa['timeout'] = time() + $timeout;
	$sessa['last_access'] = time();
	$sessobj->create($sessa);
	return $sessobj;
}

function do_login($classname, $cgi_clientname, $ssl_param = null)
{
	global $gbl, $sgbl, $login, $ghtml;
	$url = "/display.php?frm_action=show";

	$progname = $sgbl->__var_program_name;

	if (!$classname) {
		$classname = 'client';
	}

	$sessobj = initSession($login, $ssl_param, null);

	$gbl->c_session = $sessobj;
	$login->addToList("ssession", $sessobj);
	$login->createSessionProperties();
	addToUtmp($sessobj, 'add');

	// frm_extra_var unserialize removed (security N5) — refuse client blobs.
	if (isset($ghtml->frm_extra_var) && $ghtml->frm_extra_var) {
		$gbl->setSessionV('extra_var', null);
	}
	//This is not the way. You have to periodically scan the utmp and delete eveyrthing that had expired.
	delete_expired_ssessions();
}

function ifSplashScreen()
{
	global $gbl, $sgbl, $login, $ghtml;
	if (array_search_bool(strtolower($ghtml->frm_action), array('show', 'updateform', 'addform', 'continue'))) {
		return true;
	}
	return false;
}

function isModifyAction()
{
	global $gbl, $sgbl, $login, $ghtml;
	if (array_search_bool(strtolower($ghtml->frm_action), array('show', 'updateform', 'addform', 'continue', 'list')) || array_search_bool($ghtml->frm_subaction, array("download"))) {
		return false;
	}
	return true;
}

/**
 * Class of the principle object for this request (mysqldb, lxbackup, …).
 */
function kloxo_request_object_class(): string
{
	global $gbl, $ghtml;

	if (is_object($gbl) && isset($gbl->__c_object) && is_object($gbl->__c_object)) {
		return strtolower((string) get_class($gbl->__c_object));
	}
	if (is_object($ghtml) && isset($ghtml->frm_o_o) && is_array($ghtml->frm_o_o)) {
		$last = end($ghtml->frm_o_o);
		if (is_array($last) && isset($last['class'])) {
			return strtolower((string) $last['class']);
		}
	}

	return '';
}

function kloxo_is_file_download(): bool
{
	global $ghtml;
	if (!is_object($ghtml)) {
		return false;
	}
	$action = strtolower((string) ($ghtml->frm_action ?? ''));
	$sub = strtolower((string) ($ghtml->frm_subaction ?? ''));
	if ($action !== 'update') {
		return false;
	}
	if ($sub === 'download') {
		return true;
	}
	// mysqldb (and domain/web content) Backup Now streams an attachment.
	// lxbackup Backup Now is a long job that redirects — not a download.
	if ($sub === 'backup') {
		return kloxo_request_object_class() !== 'lxbackup';
	}

	return false;
}

/**
 * Backup Now / Restore From File wait on kloxo-backend. Do not print the page
 * chrome first: zlib.output_compression + a late fatal left a blank page after
 * restore. Defer HTML until redirect (or error) so the response stays whole.
 * MySQL Database Backup Now is a download (see kloxo_is_file_download), not this.
 */
function kloxo_is_long_backend_update(): bool
{
	global $ghtml;
	if (!is_object($ghtml)) {
		return false;
	}
	$action = strtolower((string) ($ghtml->frm_action ?? ''));
	$sub = strtolower((string) ($ghtml->frm_subaction ?? ''));
	if ($action !== 'update') {
		return false;
	}
	// Account Backup/Restore only. MySQL Database backup/restore are local
	// dump/import (not the long lxbackup job that deferred chrome for).
	if (kloxo_request_object_class() !== 'lxbackup') {
		return false;
	}

	// Schedule Backup returns at once. Restore Next / Finish still wait.
	return in_array($sub, array('restore_confirm_confirm', 'restore_confirm', 'restore'), true);
}

/**
 * Restore Next / Finish (and Backup Now) read a multi-GB archive in the
 * panel worker. The pool caps that worker at 90s and 256M, so a large
 * client backup dies as Hiawatha's generic HTTP 500 card.
 */
function kloxo_is_restore_panel_request(): bool
{
	global $ghtml;
	if (!is_object($ghtml)) {
		return false;
	}
	$class = kloxo_request_object_class();
	if ($class !== '' && $class !== 'lxbackup') {
		return false;
	}
	$action = strtolower((string) ($ghtml->frm_action ?? ''));
	$sub = strtolower((string) ($ghtml->frm_subaction ?? ''));
	if ($action === 'update'
		&& in_array($sub, array('restore', 'restore_confirm', 'restore_confirm_confirm'), true)) {
		return $class === '' || $class === 'lxbackup';
	}
	if ($action === 'updateform'
		&& in_array($sub, array('restore_confirm', 'restore_confirm_confirm'), true)) {
		return $class === '' || $class === 'lxbackup';
	}

	return false;
}

function kloxo_prepare_restore_request(): void
{
	if (!kloxo_is_restore_panel_request()) {
		return;
	}
	if (function_exists('set_time_limit')) {
		@set_time_limit(0);
	}
	@ini_set('max_execution_time', '0');
	@ini_set('memory_limit', '1024M');
	@ini_set('default_socket_timeout', '86400');
	static $shutdown = false;
	if (!$shutdown) {
		$shutdown = true;
		register_shutdown_function('kloxo_restore_fatal_shutdown');
	}
}

/** Turn a restore/backup PHP fatal into a panel page instead of Hiawatha 500. */
function kloxo_restore_fatal_shutdown(): void
{
	$err = error_get_last();
	if (!is_array($err)) {
		return;
	}
	$type = (int) ($err['type'] ?? 0);
	if (!in_array($type, array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true)) {
		return;
	}
	$msg = trim((string) ($err['message'] ?? ''));
	if ($msg === '') {
		$msg = 'the restore process stopped';
	}
	if (function_exists('log_log')) {
		@log_log('restore', 'fatal: ' . $msg);
	}
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	if (!headers_sent()) {
		http_response_code(200);
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-store');
	}
	$safe = htmlspecialchars($msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Restore failed</title></head>'
		. '<body style="font-family:sans-serif;margin:2em">'
		. '<p>Restore failed: ' . $safe . '</p>'
		. '<p><a href="/display.php?frm_action=show">Back to Backup / Restore</a></p>'
		. '</body></html>';
}

/** Apps install (component packages and the app archive) needs a longer RPC window. */
function kloxo_is_apps_start_request(): bool
{
	$script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
	if (!str_ends_with($script, '/theme/lbin/click-install.php')) {
		return false;
	}
	if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
		return false;
	}
	$act = isset($_POST['act']) && is_string($_POST['act']) ? $_POST['act'] : '';

	// Backup copies the site files and dumps the database inside the same
	// request. The ordinary 5s local read window then says the backend did
	// not answer while the backup is still running.
	return in_array($act, array('start', 'backup', 'restore', 'upgrade', 'clone', 'remove'), true);
}

/** Switch Program (web/dns/mail apt + unit swap) needs a longer RPC window than page loads. */
function kloxo_is_switchprogram_update(): bool
{
	global $ghtml;
	if (!is_object($ghtml)) {
		return false;
	}
	$action = strtolower((string) ($ghtml->frm_action ?? ''));
	$sub = strtolower((string) ($ghtml->frm_subaction ?? ''));

	return $action === 'update' && $sub === 'switchprogram';
}

/**
 * Command Center (POST of `commandcenter`): Fix - ALL / Fix - Web and friends
 * run for tens of seconds; the 5s local read window made them fail with
 * "No socket connect to server" while the backend was still working.
 * The panel FPM kills a request at 600s, so stay just under it.
 */
function kloxo_is_commandcenter_update(): bool
{
	global $ghtml;
	if (!is_object($ghtml)) {
		return false;
	}
	$action = strtolower((string) ($ghtml->frm_action ?? ''));
	$sub = strtolower((string) ($ghtml->frm_subaction ?? ''));

	// The Execute button posts frm_action=updateform (not update); a plain GET
	// of the form must keep the short window.
	if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
		return false;
	}

	return in_array($action, array('update', 'updateform'), true) && $sub === 'commandcenter';
}

/**
 * Fail2Ban pages talk to kloxo-backend for overview and Reload.
 * overview() runs fail2ban-client once per jail; apply() may restart the
 * unit (startService waits up to 40s). The ordinary 5s local read window
 * then reports "No socket connect to server" while the backend is still
 * working, which is what Reload showed after a fresh install / during restore.
 */
function kloxo_is_fail2ban_request(): bool
{
	return function_exists('kloxo_request_object_class')
		&& kloxo_request_object_class() === 'fail2ban';
}

/**
 * Log Manager reads the whole log through kloxo-backend. A large file can
 * take longer than the ordinary 5s local read window.
 */
function kloxo_is_llog_request(): bool
{
	$script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
	if (str_ends_with($script, '/llog-download.php')) {
		return true;
	}

	return function_exists('kloxo_request_object_class')
		&& kloxo_request_object_class() === 'llog';
}

/**
 * Spam Training lists a mailbox through kloxo-backend. A real mailbox scan
 * can take longer than the ordinary 5s local read window.
 */
function kloxo_is_spam_training_request(): bool
{
	global $ghtml;

	if (function_exists('kloxo_request_object_class')
		&& kloxo_request_object_class() === 'mailcontent') {
		return true;
	}
	if (is_object($ghtml) && strtolower((string) ($ghtml->frm_o_cname ?? '')) === 'mailcontent') {
		return true;
	}

	return false;
}

/**
 * True when a Backup / Restore job file says work is still running.
 * Read-only: does not finish or rewrite the job.
 */
function kloxo_backup_job_is_running(): bool
{
	$files = array();
	$home = '/home/kloxo/client';
	if (is_dir($home)) {
		$got = glob($home . '/*/__backup/.kloxo-job.json');
		if (is_array($got)) {
			$files = $got;
		}
	}
	$root = '';
	if (function_exists('kloxo_program_root')) {
		$root = rtrim((string) kloxo_program_root(), '/');
	}
	if ($root === '' || !is_dir($root . '/httpdocs')) {
		$guess = dirname(__DIR__, 3);
		if (is_dir($guess . '/httpdocs')) {
			$root = $guess;
		}
	}
	if ($root !== '') {
		$fallback = glob($root . '/var/backup-job/*.json');
		if (is_array($fallback)) {
			$files = array_merge($files, $fallback);
		}
	}
	$now = time();
	foreach ($files as $path) {
		if (!is_string($path) || !is_readable($path)) {
			continue;
		}
		$raw = @file_get_contents($path);
		if (!is_string($raw) || $raw === '') {
			continue;
		}
		$job = json_decode($raw, true);
		if (!is_array($job)) {
			continue;
		}
		$stage = (string) ($job['stage'] ?? '');
		if ($stage !== 'doing' && $stage !== 'extract') {
			continue;
		}
		$pid = (int) ($job['pid'] ?? 0);
		$updated = (int) ($job['updated'] ?? 0);
		$alive = false;
		if ($pid > 0) {
			if (is_dir('/proc/' . $pid)) {
				$alive = true;
			} elseif (function_exists('posix_kill')) {
				$alive = @posix_kill($pid, 0);
			}
		}
		if ($alive) {
			return true;
		}
		if ($pid < 1 && $updated > 0 && ($now - $updated) < 90) {
			return true;
		}
	}

	return false;
}

/**
 * Connect and read timeouts (seconds) for kloxo-backend / slave RPC.
 * Normal page loads must not wait a day when the backend is wedged.
 *
 * @return array{0:int,1:int} connect timeout, read timeout
 */
function kloxo_backend_io_timeouts(string $raddress = 'localhost'): array
{
	global $gbl;

	$local = $raddress === '' || $raddress === 'localhost' || $raddress === '127.0.0.1'
		|| (function_exists('isLocalhost') && isLocalhost($raddress));
	$long = false;
	if (is_object($gbl) && !empty($gbl->__kloxo_defer_chrome)) {
		$long = true;
	} elseif (kloxo_is_long_backend_update()) {
		$long = true;
	}

	if ($long) {
		// Backup/Restore: keep a long read window; still bound connect.
		return array($local ? 10 : 30, 86400);
	}

	// Switch Program: installMe + fixweb/apt often exceeds the normal 5s local
	// read window; the UI then toasted a timeout while the backend still finished.
	if (function_exists('kloxo_is_switchprogram_update') && kloxo_is_switchprogram_update()) {
		return array($local ? 10 : 30, $local ? 300 : 600);
	}

	if (kloxo_is_commandcenter_update()) {
		return array($local ? 10 : 30, 540);
	}

	// Apps install, backup, restore, upgrade, clone and remove run in the backend request.
	if (function_exists('kloxo_is_apps_start_request') && kloxo_is_apps_start_request()) {
		return array($local ? 10 : 30, $local ? 540 : 600);
	}

	if (kloxo_is_fail2ban_request()) {
		// 16 jail status calls, fail2ban-client -t, and a unit restart.
		return array($local ? 10 : 30, $local ? 90 : 120);
	}

	if (function_exists('kloxo_is_llog_request') && kloxo_is_llog_request()) {
		return array($local ? 10 : 30, $local ? 90 : 120);
	}

	if (function_exists('kloxo_is_spam_training_request') && kloxo_is_spam_training_request()) {
		// Walking a large Maildir and reading one page of headers.
		return array($local ? 10 : 30, $local ? 90 : 120);
	}

	if (function_exists('kloxo_backup_job_is_running') && kloxo_backup_job_is_running()) {
		// Restore saturates disk; 2s connect / 5s read then miss a live backend.
		return array($local ? 10 : 30, $local ? 30 : 60);
	}

	// Keep short: a wedged sync must not leave the busy modal up after
	// SQLite already saved the change. Local backend: 2s connect / 5s read.
	return array($local ? 2 : 15, $local ? 5 : 60);
}

/**
 * Safe Backup / Restore landing URL: show of lxbackup, never the long
 * referer+emessage query that blanked the next page after meta refresh.
 */
function kloxo_backup_safe_continue_url(): string
{
	if (class_exists('lxbackup', false) && method_exists('lxbackup', 'backupShowUrl')) {
		try {
			$url = (string) lxbackup::backupShowUrl();
			if ($url !== '') {
				// Strip prior status query junk so Continue stays short and loadable.
				$parts = parse_url($url);
				if (is_array($parts)) {
					$path = $parts['path'] ?? '/display.php';
					$query = array();
					if (!empty($parts['query'])) {
						parse_str((string) $parts['query'], $query);
					}
					foreach (array_keys($query) as $k) {
						$lk = strtolower((string) $k);
						if (str_starts_with($lk, 'frm_emessage') || str_starts_with($lk, 'frm_smessage')
							|| str_starts_with($lk, 'frm_m_emessage') || str_starts_with($lk, 'frm_m_smessage')
							|| $lk === 'frm_ev_list') {
							unset($query[$k]);
						}
					}
					if (!isset($query['frm_action'])) {
						$query['frm_action'] = 'show';
					}
					$url = $path . '?' . http_build_query($query);
				}

				return $url;
			}
		} catch (Throwable $e) {
			// fall through
		}
	}

	return '/display.php?frm_action=show';
}

/**
 * Backup/Restore show URL with a Status toast query (frm_smessage / frm_emessage).
 * Detail for failures stays in Last Restore/Backup Status; toast data is capped.
 *
 * @param 'success'|'error' $kind
 */
function kloxo_backup_result_url(string $kind, string $key, string $detail = ''): string
{
	$base = kloxo_backup_safe_continue_url();
	$key = trim($key);
	if ($key === '') {
		$key = ($kind === 'error') ? 'restore_failed' : 'restore_completed';
	}
	$sep = str_contains($base, '?') ? '&' : '?';
	if ($kind === 'success') {
		return $base . $sep . 'frm_smessage=' . rawurlencode($key);
	}
	$url = $base . $sep . 'frm_emessage=' . rawurlencode($key);
	$detail = trim($detail);
	if ($detail !== '') {
		if (strlen($detail) > 200) {
			$detail = substr($detail, 0, 200) . '…';
		}
		$url .= '&frm_m_emessage_data=' . rawurlencode($detail);
	}

	return $url;
}

/**
 * True when the panel Upload XHR (or similar) posted with X-Requested-With.
 */
function kloxo_is_xhr_request(): bool
{
	$h = '';
	if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && is_string($_SERVER['HTTP_X_REQUESTED_WITH'])) {
		$h = $_SERVER['HTTP_X_REQUESTED_WITH'];
	} elseif (function_exists('apache_request_headers')) {
		$all = apache_request_headers();
		if (is_array($all)) {
			foreach ($all as $k => $v) {
				if (strcasecmp((string) $k, 'X-Requested-With') === 0) {
					$h = (string) $v;
					break;
				}
			}
		}
	}

	return strcasecmp(trim($h), 'XMLHttpRequest') === 0;
}

/**
 * Absolute panel path for Location / location.replace (leading slash).
 */
function kloxo_redirect_abs_url(string $url): string
{
	$url = trim($url);
	if ($url === '') {
		$url = '/display.php?frm_action=show';
	}
	if (!str_starts_with($url, '/') && !preg_match('#^https?://#i', $url)) {
		$url = '/' . ltrim($url, '/');
	}

	return $url;
}

/**
 * Tiny HTML that clears the busy spinner flag and navigates. Meta Refresh alone
 * left Add Client stuck on "Please wait..." inside the panel frame.
 * Prefer this with HTTP 200 (no Location): a 303 makes the browser discard the
 * stub and open the next page with kloxo-busy still set, so the spinner stays
 * until that page's DOMContentLoaded (or forever if the list page is slow).
 */
function kloxo_redirect_stub_html(string $url): string
{
	$url = kloxo_redirect_abs_url($url);
	$esc = htmlspecialchars($url, ENT_QUOTES);
	$js = json_encode($url, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
	if (!is_string($js) || $js === '') {
		$js = '"' . addcslashes($url, "\\\"\0..\x1f") . '"';
	}

	// Keep kloxo-busy across the hop: clearing here made the spinner vanish
	// while the destination page was still loading. Toast URLs / DCL clear it.
	return '<!DOCTYPE html><html><head><meta charset="utf-8">'
		. '<meta http-equiv="Refresh" content="0;URL=' . $esc . '">'
		. '<title>Continue</title>'
		. '<script>(function(){try{var k="kloxo-busy";var raw=sessionStorage.getItem(k);'
		. 'var f=raw?JSON.parse(raw):{text:"Please wait...",shown:true};'
		. 'f.t=Date.now();f.shown=true;if(!f.text)f.text="Please wait...";'
		. 'sessionStorage.setItem(k,JSON.stringify(f));}catch(e){}'
		. 'var u=' . $js . ';'
		// Prefer mainframe; else parent (hidden download iframe); else self.
		. 'try{if(window.parent&&window.parent!==window){'
		. 'var mf=window.parent.frames&&window.parent.frames.mainframe;'
		. 'if(mf){mf.location.replace(u);}else{window.parent.location.replace(u);}}'
		. 'else{location.replace(u);}}'
		. 'catch(e2){try{location.replace(u);}catch(e3){location.href=u;}}})();</script>'
		. '</head><body data-kloxo-redirect="' . $esc . '">'
		. '<p style="font-family:sans-serif;margin:2em"><a href="' . $esc . '">click here</a></p>'
		. '<script type="application/json" id="kloxo-redirect-json">' . $js . '</script>'
		. '</body></html>';
}

/**
 * Tiny 200 response for Upload XHR. Never send Location — XMLHttpRequest
 * would follow it into a full File Manager page and sit on
 * "Wait for redirecting..." until that page finished (or timed out).
 */
function kloxo_xhr_redirect_response(string $url): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	@ini_set('zlib.output_compression', '0');
	$url = kloxo_redirect_abs_url($url);
	if (!headers_sent()) {
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-store, no-cache, must-revalidate');
		header('X-Kloxo-Redirect: ' . str_replace(array("\r", "\n"), '', $url));
		http_response_code(200);
	}
	echo kloxo_redirect_stub_html($url);
	exit(0);
}

/**
 * Deferred Add/Update/Backup redirect: 303 Location + stub that clears the
 * busy spinner and location.replace (meta Refresh alone stalled in-frame).
 */
function kloxo_backup_panel_redirect(string $url): void
{
	$url = trim($url);
	if ($url === '') {
		$url = kloxo_backup_safe_continue_url();
	}
	if (function_exists('kloxo_is_xhr_request') && kloxo_is_xhr_request()) {
		kloxo_xhr_redirect_response($url);
	}
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	@ini_set('zlib.output_compression', '0');
	$url = kloxo_redirect_abs_url($url);
	if (!headers_sent()) {
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-store, no-cache, must-revalidate');
		http_response_code(303);
		header('Location: ' . $url);
	}
	echo kloxo_redirect_stub_html($url);
	exit(0);
}

/** @deprecated Use kloxo_backup_panel_redirect — kept name for older call sites. */
function kloxo_print_backup_finished_page(string $title, string $message, string $continueUrl, string $kind = 'success'): void
{
	$key = ($kind === 'error')
		? (str_contains(strtolower($title), 'backup') ? 'backup_failed' : 'restore_failed')
		: (str_contains(strtolower($title), 'backup') ? 'backup_completed' : 'restore_completed');
	$detail = ($kind === 'error') ? $message : '';
	kloxo_backup_panel_redirect(kloxo_backup_result_url($kind === 'error' ? 'error' : 'success', $key, $detail));
}

function kloxo_download_filename(string $name): string
{
	$base = basename(str_replace("\0", '', $name));
	$base = str_replace(array("\r", "\n", '"', '\\'), '', $base);
	$base = trim($base);

	return $base !== '' ? $base : 'download';
}

function kloxo_send_download_headers(string $filename, int $size = 0): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	$filename = kloxo_download_filename($filename);
	header('Content-Type: application/octet-stream');
	header('X-Content-Type-Options: nosniff');
	header('Content-Transfer-Encoding: binary');
	header('Cache-Control: no-store');
	header('Content-Disposition: attachment; filename="' . $filename . '"');
	if ($size > 0) {
		header('Content-Length: ' . $size);
	}
}

function lget_class($object)
{
	if (!is_object($object)) {
		return '';
	}

	return strtolower(get_class($object));
}

function kcount($value): int
{
	return is_countable($value) ? count($value) : 0;
}

function kloxo_hostname(): string
{
	$h = function_exists('gethostname') ? gethostname() : php_uname('n');

	return (is_string($h) && $h !== '') ? $h : 'localhost';
}

function kloxo_machine(): string
{
	$m = php_uname('m');

	return is_string($m) ? $m : '';
}

function kloxo_curl_close($ch): void
{
	if ($ch === null) {
		return;
	}
	if (PHP_VERSION_ID < 80500 && function_exists('curl_close')) {
		curl_close($ch);
	}
}

function kloxo_html($value): string
{
	if (is_array($value) || is_object($value)) {
		$value = '';
	}

	return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function kloxo_strftime(string $format, $timestamp = null): string
{
	$ts = is_numeric($timestamp) ? (int) $timestamp : time();

	$map = array(
		'%c' => 'D M j H:i:s Y',
		'%m' => 'm',
		'%d' => 'd',
		'%Y' => 'Y',
		'%H' => 'H',
		'%M' => 'i',
		'%S' => 's',
		'%Y-%m-%d %H:%M:%S' => 'Y-m-d H:i:s',
	);
	if (isset($map[$format])) {
		return date($map[$format], $ts);
	}

	$php = strtr($format, array(
		'%Y' => 'Y',
		'%m' => 'm',
		'%d' => 'd',
		'%H' => 'H',
		'%M' => 'i',
		'%S' => 's',
		'%c' => 'D M j H:i:s Y',
	));

	return date($php, $ts);
}

function exit_programlib()
{
	global $gbl, $sgbl, $login, $ghtml;

	$refer = $gbl->getSessionV("lx_http_referer");
	$current_query_string = $ghtml->get_get_from_post(array('frm_ev_list'), $ghtml->__http_vars);
	$cur_url = $_SERVER['PHP_SELF'] . "?" . $current_query_string;

	if ($refer != $cur_url) {
		$gbl->setSessionV("lx_http_referer_parent", $refer);
		$gbl->setSessionV("lx_http_referer", $cur_url);
	}

	if ($ghtml->frm_hpfilter) {
		$gbl->setSessionV("lx_hpfilter", $ghtml->frm_hpfilter);
	}

	$gbl->setHistory();
	$gbl->c_session->was();
}

function getAllclients($cttype = null)
{
	$db = new Sqlite(null, 'client');

	$list = $db->getTable(array('nname', 'cttype'));

	return $list;
}

function delete_login()
{
	global $gbl, $sgbl, $login, $ghtml;
	$class = lget_class($login);
}

/**
 * @return void
 * @param
 * @param
 * @desc  Saves teh whole login info. Login is 'Was'ed; (Write and synced). Any exception is caught and the script is returned to the previous web page, with the error message string returned by the exception. Works EXceptionally well.. :-)
 */
function save_login()
{
	// Function removed by Ligesh earlier. (was saving login info)
	// Deleted the code after the first return.
	return;
}

/**
 * Mark this request so login->was() must not talk to kloxo-backend.
 * Prefer $GLOBALS: Gbllib::__get() returns false for unset props, so a
 * bare empty($gbl->__kloxo_skip_was) can look unset even after a write.
 */
function kloxo_skip_was_now(): void
{
	global $gbl;

	$GLOBALS['kloxo_skip_was'] = true;
	if (is_object($gbl)) {
		$gbl->__kloxo_skip_was = true;
		$gbl->__no_debug_redirect = true;
	}
}

function kloxo_should_skip_was(): bool
{
	global $gbl;

	if (!empty($GLOBALS['kloxo_skip_was'])) {
		return true;
	}
	if (is_object($gbl) && !empty($gbl->__kloxo_skip_was)) {
		return true;
	}

	return false;
}

/**
 * Close the FastCGI / HTTP client connection so the browser can navigate
 * while this PHP worker still has cleanup to do (background job spawn).
 */
function kloxo_close_client_connection(): void
{
	while (ob_get_level() > 0) {
		@ob_end_flush();
	}
	@flush();
	if (function_exists('fastcgi_finish_request')) {
		@fastcgi_finish_request();
	}
}

/**
 * Session + stub redirect. Always HTTP 200 + stub (no Location): a 303 makes
 * the browser discard the stub that clears kloxo-busy and load the next page
 * with the spinner still on. Does not exit.
 */
function kloxo_emit_local_redirect(): string
{
	global $gbl, $ghtml;

	kloxo_skip_was_now();
	$url = '/display.php?frm_action=show';
	if (is_object($gbl) && !empty($gbl->__this_redirect) && is_string($gbl->__this_redirect)) {
		$url = (string) $gbl->__this_redirect;
	}
	if (is_object($gbl)) {
		$gbl->__this_redirect = $url;
	}
	if (isset($gbl->c_session) && is_object($gbl->c_session) && method_exists($gbl->c_session, 'write')) {
		try {
			$gbl->c_session->write();
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'session write before local redirect: ' . $e->getMessage());
			}
		}
	}
	if (function_exists('save_login')) {
		try {
			save_login();
		} catch (Throwable $e) {
			// no-op helper
		}
	}

	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	@ini_set('zlib.output_compression', '0');

	$url = function_exists('kloxo_redirect_abs_url') ? kloxo_redirect_abs_url($url) : $url;
	if (!headers_sent()) {
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-store, no-cache, must-revalidate');
		header('X-Kloxo-Redirect: ' . str_replace(array("\r", "\n"), '', $url));
		http_response_code(200);
	}
	echo function_exists('kloxo_redirect_stub_html')
		? kloxo_redirect_stub_html($url)
		: ('<!DOCTYPE html><html><head><meta charset="utf-8">'
			. '<meta http-equiv="Refresh" content="0;URL=' . htmlspecialchars($url, ENT_QUOTES) . '">'
			. '</head><body><a href="' . htmlspecialchars($url, ENT_QUOTES) . '">Continue</a></body></html>');

	return $url;
}

/**
 * Panel-DB-only actions (DNS templates, password, local Backup Upload): the
 * SQLite row is already written. Flush the session and stub-redirect
 * immediately so the browser is not held on login->was() / kloxo-backend.
 * Always exits (never returns): a missing redirect URL falls back to Home.
 */
function kloxo_finish_local_redirect(): void
{
	kloxo_emit_local_redirect();
	exit(0);
}

/**
 * Create the client's Unix account via kloxo-backend (root) before the
 * browser can Add Domain / PHP-FPM. Panel FPM is lxlabs and cannot useradd.
 *
 * @return array{ok:bool,euid?:int,user?:string,created?:bool,error?:string}
 */
function kloxo_ensure_client_unix(string $nname): array
{
	$nname = trim($nname);
	if ($nname === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $nname) !== 1) {
		return array('ok' => false, 'error' => 'invalid client name');
	}
	if (!class_exists('KloxoClientUnix', false)) {
		$p = __DIR__ . '/kloxo_client_unix.php';
		if (is_file($p)) {
			include_once $p;
		}
	}
	$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
	if ($euid === 0 && class_exists('KloxoClientUnix', false)) {
		return KloxoClientUnix::ensure($nname);
	}
	if (!function_exists('rl_exec_get') || !class_exists('KloxoClientUnix', false)) {
		return array('ok' => false, 'error' => 'kloxo-backend ensure unavailable');
	}
	try {
		$got = rl_exec_get(null, 'localhost', array('KloxoClientUnix', 'ensure'), array($nname), false);
	} catch (Throwable $e) {
		return array('ok' => false, 'error' => $e->getMessage());
	}
	if (!is_array($got)) {
		return array('ok' => false, 'error' => 'kloxo-backend did not handle ensure');
	}

	return $got;
}

/**
 * Persist one unclean list child on the real parent. Admin → Clients →
 * mesrob → Add Database (etc.): $login->was() never walks mesrob's lists
 * when mesrob itself is still clean and client_l is readonly.
 */
function kloxo_finish_list_child_was(object $parent, string $class, string $nname): bool
{
	$class = trim($class);
	$nname = trim($nname);
	if ($class === '' || $nname === '' || !is_object($parent)) {
		return false;
	}
	$list = $class . '_l';
	$obj = null;
	if (isset($parent->{$list}) && is_array($parent->{$list})) {
		if (isset($parent->{$list}[$nname]) && is_object($parent->{$list}[$nname])) {
			$obj = $parent->{$list}[$nname];
		} else {
			$want = strtolower($nname);
			foreach ($parent->{$list} as $cand) {
				if (!is_object($cand) || !isset($cand->nname)) {
					continue;
				}
				if (strtolower((string) $cand->nname) === $want) {
					$obj = $cand;
					break;
				}
			}
		}
	}
	if (!is_object($obj) && method_exists($parent, 'getFromList')) {
		try {
			$obj = $parent->getFromList($class, $nname);
		} catch (Throwable $e) {
			$obj = null;
		}
	}
	if (!is_object($obj)) {
		return false;
	}
	try {
		if (method_exists($obj, 'was')) {
			$obj->was();
		} elseif (method_exists($obj, 'write')) {
			$obj->write();
		} else {
			return false;
		}

		return true;
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('error', "finish list child was {$class}/{$nname}: " . $e->getMessage());
		}
		// mysqldb must exist in MariaDB before the panel row is a success.
		// writeonly here was the "added successfully" toast with no DB.
		if ($class === 'mysqldb' || $class === 'mysqldbuser') {
			throw $e;
		}
		try {
			if (method_exists($obj, 'write')) {
				$obj->metadbaction = 'writeonly';
				$obj->write();

				return true;
			}
		} catch (Throwable $e2) {
			if (function_exists('log_log')) {
				log_log('error', "finish list child force {$class}/{$nname}: " . $e2->getMessage());
			}
		}
	}

	return false;
}

/**
 * Persist every newly-added child on a parent list (dbaction=add). Used after
 * Add Database / FTP / Mail / Cron / SSL / nested Client when the toast would
 * otherwise fire while $login->was() never wrote the row.
 */
function kloxo_finish_list_adds(object $parent, string $class): int
{
	$class = trim($class);
	if ($class === '' || !is_object($parent)) {
		return 0;
	}
	$list = $class . '_l';
	if (!isset($parent->{$list}) || !is_array($parent->{$list})) {
		return 0;
	}
	$n = 0;
	foreach ($parent->{$list} as $obj) {
		if (!is_object($obj) || !isset($obj->dbaction) || $obj->dbaction !== 'add') {
			continue;
		}
		$name = isset($obj->nname) ? (string) $obj->nname : '';
		if ($name === '') {
			continue;
		}
		if (kloxo_finish_list_child_was($parent, $class, $name)) {
			$n++;
		}
	}

	return $n;
}

/**
 * $login->was() never walks a non-login $cobject tree when that object is
 * still clean and sits on a readonly list (client_l RqdtLB). Call this before
 * $login->was() after any mutate on $cobject.
 */
function kloxo_persist_cobject_was($cobject): void
{
	global $login, $gbl;

	if (!is_object($cobject) || !is_object($login) || $cobject === $login
		|| !method_exists($cobject, 'was')) {
		return;
	}
	try {
		$cobject->was();
	} catch (Throwable $coEx) {
		if (function_exists('log_log')) {
			log_log('error', 'cobject was: ' . $coEx->getMessage());
		}
		if (function_exists('kloxo_skip_was_now')) {
			kloxo_skip_was_now();
		}
		try {
			$cobject->metadbaction = 'writeonly';
			$cobject->was();
		} catch (Throwable $coEx2) {
			if (function_exists('log_log')) {
				log_log('error', 'cobject writeonly was: ' . $coEx2->getMessage());
			}
		}
		$GLOBALS['kloxo_skip_was'] = false;
		if (is_object($gbl)) {
			$gbl->__kloxo_skip_was = false;
		}
	}
}

/**
 * Persist list deletes on the real parent object. Admin viewing Clients →
 * mesrob → Domains only runs $login->was() afterward; that never walks
 * mesrob's domain_l, so the toast said Deleted while SQLite kept the row.
 *
 * @param list<string>|array $names
 */
function kloxo_finish_list_delete(object $parent, string $class, array $names): void
{
	$class = trim($class);
	if ($class === '' || !is_object($parent)) {
		return;
	}
	$list = $class . '_l';
	foreach ($names as $name) {
		$name = trim((string) $name);
		if ($name === '') {
			continue;
		}
		$obj = null;
		if (isset($parent->{$list}) && is_array($parent->{$list})
			&& isset($parent->{$list}[$name]) && is_object($parent->{$list}[$name])) {
			$obj = $parent->{$list}[$name];
		} elseif (method_exists($parent, 'getFromList')) {
			try {
				$obj = $parent->getFromList($class, $name);
			} catch (Throwable $e) {
				$obj = null;
			}
		}
		if (!is_object($obj)) {
			// Last resort: load by nname and delete the SQLite row.
			try {
				if (class_exists($class, false) || class_exists($class)) {
					$obj = new $class(null, 'localhost', $name);
					if (method_exists($obj, 'get')) {
						$obj->get();
					}
				}
			} catch (Throwable $e) {
				$obj = null;
			}
		}
		if (!is_object($obj)) {
			continue;
		}
		try {
			if (!isset($obj->dbaction)
				|| ($obj->dbaction !== 'delete' && $obj->dbaction !== 'delete_done')) {
				if (method_exists($obj, 'delete')) {
					$obj->delete();
				} else {
					$obj->dbaction = 'delete';
				}
			}
			if (method_exists($obj, 'was')) {
				$obj->was();
			} elseif (method_exists($obj, 'write')) {
				$obj->write();
				$obj->dbaction = 'delete_done';
			}
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', "finish list delete {$class}/{$name}: " . $e->getMessage());
			}
			try {
				if (method_exists($obj, 'write')) {
					$obj->metadbaction = 'writeonly';
					$obj->dbaction = 'delete';
					$obj->write();
					$obj->dbaction = 'delete_done';
				}
			} catch (Throwable $e2) {
				if (function_exists('log_log')) {
					log_log('error', "finish list delete force {$class}/{$name}: " . $e2->getMessage());
				}
			}
		}
	}
}

/**
 * Delete mail accounts picked on Administration > All Mail Accounts.
 *
 * The rows of that list are `all_mailaccount` objects (a read-only view of the
 * mailaccount table), so deleting them as such never reached the real mailbox
 * driver. Each address is loaded as a real Mailaccount and deleted through its
 * own mmail parent, exactly like the per-domain Mail Accounts list. The
 * postmaster@ account created with a domain is refused, as in that list.
 *
 * @param list<string> $names
 */
function kloxo_delete_all_mailaccounts(array $names): void
{
	global $login;

	if (!is_object($login) || !$login->isAdmin()) {
		throw new lxException($login->getThrow('only_admin_can_access'), '', 'all_mailaccount');
	}

	$byParent = array();
	foreach ($names as $name) {
		$name = strtolower(trim((string) $name));
		if ($name === '') {
			continue;
		}
		if (!preg_match('/^[a-z0-9._%+\-]+@[a-z0-9.\-]+$/', $name)) {
			throw new lxException($login->getThrow('no_object'), '', $name);
		}
		if (str_starts_with($name, 'postmaster@')) {
			throw new lxException($login->getThrow('no_object'), '', $name);
		}
		$mail = new Mailaccount(null, 'localhost', $name);
		$mail->get();
		if (!$mail->parent_clname) {
			throw new lxException($login->getThrow('no_object'), '', $name);
		}
		$byParent[$mail->parent_clname][] = $name;
	}

	foreach ($byParent as $parentClname => $list) {
		[$pclass, $pname] = getParentNameAndClass($parentClname);
		$parent = new $pclass(null, 'localhost', $pname);
		$parent->get();
		do_desc_delete($parent, 'mailaccount', $list);
		kloxo_finish_list_delete($parent, 'mailaccount', $list);
	}
}

/**
 * Delete everything owned by a client (domains, DBs, ftp, mail, cron, SSL,
 * nested clients). Called from Client::deleteSpecific before the parent row
 * goes. Each child is deleted + written; failures are logged and the rest continue.
 */
function kloxo_client_cascade_delete(object $client): void
{
	if (!is_object($client) || !method_exists($client, 'getClName')) {
		return;
	}
	$classes = array(
		'domain', 'mysqldb', 'ftpuser', 'mailaccount', 'mailinglist',
		'cron', 'sslcert', 'client',
	);
	foreach ($classes as $class) {
		try {
			$list = method_exists($client, 'getList') ? $client->getList($class) : null;
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', "cascade getList {$class}: " . $e->getMessage());
			}
			$list = null;
		}
		foreach ((array) $list as $child) {
			if (!is_object($child) || !method_exists($child, 'delete')) {
				continue;
			}
			try {
				$child->delete();
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'cascade delete '
						. (isset($child->nname) ? (string) $child->nname : $class)
						. ': ' . $e->getMessage());
				}
			}
			try {
				if (method_exists($child, 'was')) {
					$child->metadbaction = 'writeonly';
					$child->was();
				} elseif (method_exists($child, 'write')) {
					$child->metadbaction = 'writeonly';
					$child->write();
				}
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'cascade write '
						. (isset($child->nname) ? (string) $child->nname : $class)
						. ': ' . $e->getMessage());
				}
				try {
					if (method_exists($child, 'write')) {
						$child->metadbaction = 'writeonly';
						$child->dbaction = 'delete';
						$child->write();
					}
				} catch (Throwable $e2) {
					if (function_exists('log_log')) {
						log_log('error', 'cascade force write: ' . $e2->getMessage());
					}
				}
			}
		}
	}

	// Belt-and-suspenders: remove any leftover SQLite rows still pointing at us.
	kloxo_purge_client_panel_orphans((string) $client->getClName(), isset($client->nname) ? (string) $client->nname : '');
}

/**
 * Remove panel.sqlite rows still owned by a deleted client (parent_clname).
 */
function kloxo_purge_client_panel_orphans(string $parentClName, string $nname = ''): void
{
	$parentClName = trim($parentClName);
	$nname = trim($nname);
	if ($parentClName === '' && $nname !== '' && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $nname) === 1) {
		$parentClName = 'client-' . $nname;
	}
	if ($parentClName === '' || !class_exists('Sqlite', false)) {
		return;
	}
	// Domain-owned tables are keyed by domain parent_clname; wipe those after
	// collecting domain nnames still pointing at this client.
	$domainNames = array();
	$tables = array(
		'domain', 'mysqldb', 'ftpuser', 'mailaccount', 'mailinglist',
		'cron', 'sslcert', 'client', 'addondomain', 'mailforward',
	);
	foreach ($tables as $table) {
		try {
			$db = new Sqlite(null, $table);
			if ($table === 'domain') {
				$rows = $db->getRows('parent_clname', $parentClName, array('nname'));
				foreach ((array) $rows as $r) {
					if (isset($r['nname']) && is_string($r['nname']) && $r['nname'] !== '') {
						$domainNames[] = $r['nname'];
					}
				}
			}
			if (method_exists($db, 'delRow')) {
				$db->delRow('parent_clname', $parentClName);
			} elseif (method_exists($db, 'rawQuery') && function_exists('kloxo_sql_eq')) {
				$db->rawQuery('DELETE FROM ' . $table . ' WHERE ' . kloxo_sql_eq('parent_clname', $parentClName));
			}
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', "purge panel orphans {$table}: " . $e->getMessage());
			}
		}
	}
	$domainNames = array_values(array_unique($domainNames));
	$childTables = array('web', 'mmail', 'dns', 'addondomain', 'dirprotect');
	foreach ($domainNames as $dom) {
		if (preg_match('/^[A-Za-z0-9.-]{1,253}$/', $dom) !== 1) {
			continue;
		}
		$domParent = 'domain-' . $dom;
		foreach ($childTables as $table) {
			try {
				$db = new Sqlite(null, $table);
				if (method_exists($db, 'delRow')) {
					$db->delRow('parent_clname', $domParent);
				} elseif (method_exists($db, 'rawQuery') && function_exists('kloxo_sql_eq')) {
					$db->rawQuery('DELETE FROM ' . $table . ' WHERE ' . kloxo_sql_eq('parent_clname', $domParent));
				}
				// Some tables use nname = domain.
				if (method_exists($db, 'delRow')) {
					$db->delRow('nname', $dom);
				}
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', "purge domain child {$table}/{$dom}: " . $e->getMessage());
				}
			}
		}
		try {
			$db = new Sqlite(null, 'domain');
			if (method_exists($db, 'delRow')) {
				$db->delRow('nname', $dom);
			}
		} catch (Throwable $e) {
			// already logged path above
		}
	}
}

/**
 * Remove orphan /home/<client> left after a DB-only delete so Add Client can
 * reuse the name. Panel FPM is lxlabs — must go through kloxo-backend as root.
 *
 * @return array{ok:bool,euid?:int,removed?:bool,error?:string}
 */
function kloxo_purge_client_leftover(string $nname): array
{
	$nname = trim($nname);
	if ($nname === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $nname) !== 1) {
		return array('ok' => false, 'error' => 'invalid client name');
	}
	if (!class_exists('KloxoClientUnix', false)) {
		$p = __DIR__ . '/kloxo_client_unix.php';
		if (is_file($p)) {
			include_once $p;
		}
	}
	$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
	if ($euid === 0 && class_exists('KloxoClientUnix', false)) {
		return KloxoClientUnix::purgeLeftover($nname);
	}
	if (!function_exists('rl_exec_get') || !class_exists('KloxoClientUnix', false)) {
		return array('ok' => false, 'error' => 'kloxo-backend purge unavailable');
	}
	try {
		$got = rl_exec_get(null, 'localhost', array('KloxoClientUnix', 'purgeLeftover'), array($nname), false);
	} catch (Throwable $e) {
		return array('ok' => false, 'error' => $e->getMessage());
	}
	if (!is_array($got)) {
		return array('ok' => false, 'error' => 'kloxo-backend did not handle purgeLeftover');
	}

	return $got;
}

/**
 * After client delete wrote SQLite: remove orphan /home/<nname> if sync did
 * not. Immediate rl_exec when possible; also drop a request for watchdog.
 */
function kloxo_queue_client_home_purge(string $nname): void
{
	$nname = trim($nname);
	if ($nname === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $nname) !== 1) {
		return;
	}
	try {
		kloxo_purge_client_leftover($nname);
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('error', "client home purge {$nname}: " . $e->getMessage());
		}
	}
	global $sgbl;
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/log';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$path = $dir . '/client-home-purge.request';
	@file_put_contents($path, $nname . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Root / background: drain one client-home-purge.request name.
 */
function kloxo_client_home_purge(string $nname): void
{
	$got = kloxo_purge_client_leftover($nname);
	if ((!is_array($got) || empty($got['ok'])) && function_exists('log_log')) {
		$why = (is_array($got) && isset($got['error'])) ? (string) $got['error'] : 'purge failed';
		log_log('error', "kloxo_client_home_purge {$nname}: {$why}");
	}
}

/**
 * Append a client nname for kloxo-backend / watchdog to useradd (never spawn
 * from panel FPM — that held the busy spinner even after the SQLite write).
 */
function kloxo_queue_client_system_sync(string $nname): void
{
	$nname = trim($nname);
	if ($nname === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $nname) !== 1) {
		return;
	}
	global $sgbl;
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/log';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$path = $dir . '/client-sync.request';
	@file_put_contents($path, $nname . "\n", FILE_APPEND | LOCK_EX);
	@chmod($path, 0640);
	if (function_exists('log_log')) {
		log_log('info', "client add: queued system sync drop for {$nname}");
	}
}

/**
 * Move held background.php job paths to log/background.queue (root workers
 * run them). Does not spawn from this FPM request.
 */
function kloxo_release_held_background_to_queue(): void
{
	$jobs = array();
	if (isset($GLOBALS['kloxo_held_background_jobs']) && is_array($GLOBALS['kloxo_held_background_jobs'])) {
		$jobs = $GLOBALS['kloxo_held_background_jobs'];
	}
	$GLOBALS['kloxo_held_background_jobs'] = array();
	$GLOBALS['kloxo_hold_background_spawn'] = false;

	global $sgbl;
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/log';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$queue = $dir . '/background.queue';
	$lines = '';
	foreach ($jobs as $job) {
		if (!is_array($job) || count($job) < 3) {
			continue;
		}
		$name = (string) $job[2];
		if ($name !== '' && is_file($name)) {
			$lines .= $name . "\n";
		}
	}
	if ($lines !== '') {
		@file_put_contents($queue, $lines, FILE_APPEND | LOCK_EX);
		@chmod($queue, 0640);
	}
}

/**
 * Queue /etc/mailname for root (backend/watchdog). Panel FPM is lxlabs and
 * must not block first-login Mail Setup on rl_exec_get.
 */
function kloxo_queue_mailname_apply(string $fqdn): void
{
	$fqdn = strtolower(trim($fqdn));
	if ($fqdn === '' || !function_exists('kloxo_mail_setup_hostname_ok')
		|| !kloxo_mail_setup_hostname_ok($fqdn)) {
		return;
	}
	global $sgbl;
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/log';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$path = $dir . '/mailname.request';
	@file_put_contents($path, $fqdn . "\n", LOCK_EX);
	@chmod($path, 0640);
	if (function_exists('log_log')) {
		log_log('info', "mailsetup: queued /etc/mailname apply for {$fqdn}");
	}
}

/**
 * Root: apply a queued mailname.request (last line wins).
 */
function kloxo_drain_mailname_request(string $root): void
{
	$req = rtrim($root, '/') . '/log/mailname.request';
	if (!is_file($req) || !is_readable($req)) {
		return;
	}
	if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
		return;
	}
	$running = $req . '.running.' . getmypid();
	if (!@rename($req, $running)) {
		return;
	}
	$raw = (string) @file_get_contents($running);
	@unlink($running);
	$fqdn = '';
	foreach (preg_split('/\r\n|\n|\r/', $raw) ?: array() as $line) {
		$line = strtolower(trim($line));
		if ($line !== '' && (!function_exists('kloxo_mail_setup_hostname_ok')
			|| kloxo_mail_setup_hostname_ok($line))) {
			$fqdn = $line;
		}
	}
	if ($fqdn === '') {
		return;
	}
	@file_put_contents('/etc/mailname', $fqdn . "\n");
	if (function_exists('log_log')) {
		log_log('info', "mailsetup: wrote /etc/mailname={$fqdn}");
	}
}

/**
 * Append a domain nname for kloxo-backend / watchdog to sync web/DNS/mail
 * after Add Domain redirected (never block the busy spinner on nginx -t).
 */
function kloxo_queue_domain_system_sync(string $nname): void
{
	$nname = strtolower(trim($nname));
	if ($nname === '' || preg_match('/^[A-Za-z0-9._-]{1,253}$/', $nname) !== 1) {
		return;
	}
	global $sgbl;
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/log';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$path = $dir . '/domain-sync.request';
	@file_put_contents($path, $nname . "\n", FILE_APPEND | LOCK_EX);
	@chmod($path, 0640);
	if (function_exists('log_log')) {
		log_log('info', "domain add: queued system sync drop for {$nname}");
	}
}

/**
 * Drop-file paths drained by run-dropped-client-jobs / watchdog.
 *
 * @return list<string>
 */
function kloxo_dropped_client_job_paths(string $root): array
{
	$root = rtrim($root, '/');

	return array(
		$root . '/log/background.queue',
		$root . '/log/client-sync.request',
		$root . '/log/client-home-purge.request',
		$root . '/log/domain-sync.request',
		$root . '/log/mailname.request',
	);
}

/** True when at least one Add Client/Domain/mailname drop file exists. */
function kloxo_dropped_client_jobs_pending(string $root): bool
{
	foreach (kloxo_dropped_client_job_paths($root) as $path) {
		if (is_file($path)) {
			return true;
		}
	}

	return false;
}

/**
 * True when a drain runner already holds the lock / live pid, or a kick
 * stamped a spawn cooldown (closes the race before the runner flocks).
 * Prevents do_server_stuff (every accept + 30s) from fork-bombing PHP.
 */
function kloxo_dropped_client_jobs_busy(string $root): bool
{
	$root = rtrim($root, '/');
	$spawnFile = $root . '/pid/dropped-client-jobs.spawn';
	if (is_file($spawnFile)) {
		$age = time() - (int) @filemtime($spawnFile);
		// Runner should flock within a second; 20s covers a slow PHP start.
		if ($age >= 0 && $age < 20) {
			return true;
		}
		@unlink($spawnFile);
	}
	$pidFile = $root . '/pid/dropped-client-jobs.pid';
	if (is_file($pidFile)) {
		$pid = (int) trim((string) @file_get_contents($pidFile));
		if ($pid > 1) {
			$alive = false;
			if (function_exists('posix_kill')) {
				$alive = @posix_kill($pid, 0);
			} elseif (is_dir('/proc/' . $pid)) {
				$alive = true;
			}
			if ($alive) {
				return true;
			}
		}
		@unlink($pidFile);
	}
	$lockFile = $root . '/pid/dropped-client-jobs.lock';
	if (!is_file($lockFile)) {
		return false;
	}
	$fp = @fopen($lockFile, 'c+');
	if (!is_resource($fp)) {
		return false;
	}
	$got = @flock($fp, LOCK_EX | LOCK_NB);
	if ($got) {
		@flock($fp, LOCK_UN);
		@fclose($fp);

		return false;
	}
	@fclose($fp);

	return true;
}

/**
 * Root / backend: run dropped background.php jobs, client-sync, and domain-sync.
 * Single-flight via pid/dropped-client-jobs.lock (see run-dropped-client-jobs.php).
 */
function kloxo_run_dropped_client_jobs(): void
{
	global $sgbl;
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	if (!kloxo_dropped_client_jobs_pending($root)) {
		return;
	}
	$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
		? (string) $sgbl->__path_php_path
		: (function_exists('kloxo_php_binary') ? (string) kloxo_php_binary() : '/usr/bin/php');
	$bg = $root . '/bin/common/background.php';

	$queue = $root . '/log/background.queue';
	if (is_file($queue) && is_readable($queue)) {
		$running = $queue . '.running.' . getmypid();
		if (@rename($queue, $running)) {
			$raw = (string) @file_get_contents($running);
			@unlink($running);
			foreach (preg_split('/\r\n|\n|\r/', $raw) ?: array() as $job) {
				$job = trim($job);
				if ($job === '' || !is_file($job) || !is_file($bg)) {
					continue;
				}
				if (function_exists('lxshell_background')) {
					lxshell_background($php, $bg, $job);
				}
			}
		}
	}

	kloxo_drain_sync_request_file(
		$root . '/log/client-sync.request',
		$root,
		$php,
		$bg,
		'kloxo_client_system_sync',
		'/^[A-Za-z0-9._-]{1,64}$/'
	);
	kloxo_drain_sync_request_file(
		$root . '/log/client-home-purge.request',
		$root,
		$php,
		$bg,
		'kloxo_client_home_purge',
		'/^[A-Za-z0-9._-]{1,64}$/'
	);
	kloxo_drain_sync_request_file(
		$root . '/log/domain-sync.request',
		$root,
		$php,
		$bg,
		'kloxo_domain_system_sync',
		'/^[A-Za-z0-9._-]{1,253}$/'
	);
	kloxo_drain_mailname_request($root);
}

/**
 * Drain one *.request drop file. Prefer an in-process call when this runner
 * is already a detached CLI (watchdog / run-dropped-client-jobs); fall back to
 * background.php so an allow-listed worker can still run the sync.
 */
function kloxo_drain_sync_request_file(
	string $req,
	string $root,
	string $php,
	string $bg,
	string $func,
	string $nameRe
): void {
	if (!is_file($req) || !is_readable($req)) {
		return;
	}
	$running = $req . '.running.' . getmypid();
	if (!@rename($req, $running)) {
		return;
	}
	$raw = (string) @file_get_contents($running);
	@unlink($running);
	$seen = array();
	$direct = function_exists($func)
		&& (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg')
		&& function_exists('posix_geteuid')
		&& posix_geteuid() === 0;
	foreach (preg_split('/\r\n|\n|\r/', $raw) ?: array() as $nname) {
		$nname = trim($nname);
		if ($nname === '' || isset($seen[$nname]) || preg_match($nameRe, $nname) !== 1) {
			continue;
		}
		$seen[$nname] = true;
		if ($direct) {
			try {
				$func($nname);
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', "{$func} {$nname}: " . $e->getMessage());
				}
			}
			continue;
		}
		if (!is_file($bg)) {
			continue;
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
		$res->arglist = array($nname);
		if (function_exists('lxfile_generic_chmod')) {
			lxfile_generic_chmod($name, '700');
		}
		if (function_exists('lfile_put_contents')) {
			lfile_put_contents($name, serialize($res));
		} else {
			@file_put_contents($name, serialize($res));
		}
		if (function_exists('lxshell_background')) {
			lxshell_background($php, $bg, $name);
		}
	}
}

/**
 * After Add Client: write SQLite only, return a 200 stub (clears busy), and
 * queue useradd/mail for kloxo-backend/watchdog. Never Location-redirect and
 * never spawn workers from this FPM request.
 */
function kloxo_finish_client_add(string $nname, $parent = null): void
{
	global $login;

	if (function_exists('kloxo_hold_background_spawn')) {
		kloxo_hold_background_spawn(true);
	}
	kloxo_skip_was_now();

	$nname = trim($nname);
	$wrote = false;
	// Client client_l is readonly (RqdtLB): parent->was() never persists
	// nested customers. Admin → reseller → Add Client must write from the
	// reseller's list, not only $login->client_l.
	$owners = array();
	if (is_object($parent)) {
		$owners[] = $parent;
	}
	if (is_object($login) && (!is_object($parent) || $login !== $parent)) {
		$owners[] = $login;
	}
	foreach ($owners as $owner) {
		if ($nname === '' || !isset($owner->client_l) || !is_array($owner->client_l)
			|| !isset($owner->client_l[$nname]) || !is_object($owner->client_l[$nname])
			|| !method_exists($owner->client_l[$nname], 'was')) {
			continue;
		}
		try {
			$owner->client_l[$nname]->was();
			$wrote = true;
			break;
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'client add local write (child): ' . $e->getMessage());
			}
			try {
				$owner->client_l[$nname]->metadbaction = 'writeonly';
				$owner->client_l[$nname]->write();
				$wrote = true;
				break;
			} catch (Throwable $e2) {
				if (function_exists('log_log')) {
					log_log('error', 'client add force write: ' . $e2->getMessage());
				}
			}
		}
	}
	if (!$wrote && $nname !== '' && function_exists('kloxo_finish_list_child_was')) {
		foreach ($owners as $owner) {
			if (kloxo_finish_list_child_was($owner, 'client', $nname)) {
				$wrote = true;
				break;
			}
		}
	}
	if (!$wrote) {
		$writer = null;
		if (is_object($parent) && method_exists($parent, 'was')) {
			$writer = $parent;
		} elseif (is_object($login) && method_exists($login, 'was')) {
			$writer = $login;
		}
		if (is_object($writer)) {
			try {
				$writer->was();
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'client add local write: ' . $e->getMessage());
				}
			}
		}
	}

	if ($nname !== '' && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $nname) === 1) {
		// useradd must finish before redirect: a raced Add Domain hits
		// php-fpm -t "cannot get uid for user '<client>'". Full sync
		// (default domain / dirs) still goes through the drop-queue.
		$got = kloxo_ensure_client_unix($nname);
		if (!is_array($got) || empty($got['ok'])) {
			$why = (is_array($got) && isset($got['error'])) ? (string) $got['error'] : 'useradd failed';
			if (function_exists('log_log')) {
				log_log('error', "client add unix ensure {$nname}: {$why}");
			}
			global $gbl, $ghtml;
			if (is_object($gbl) && is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
				$text = 'Could not create system user ' . $nname . ': ' . $why;
				$msg = class_exists('HtmlLib', false)
					? HtmlLib::redirectQueryValue($text)
					: rawurlencode($text);
				$gbl->__this_redirect = '/' . $ghtml->getFullUrl("a=list&c=client")
					. "&frm_emessage={$msg}";
			}
		}
		kloxo_queue_client_system_sync($nname);
	}
	if (function_exists('kloxo_release_held_background_to_queue')) {
		kloxo_release_held_background_to_queue();
	}

	kloxo_emit_local_redirect();
	// Close the browser connection first, then kick the drop-queue for the
	// rest of client sync (dirs / default domain) after Unix ensure above.
	if (function_exists('kloxo_close_client_connection')) {
		kloxo_close_client_connection();
	}
	if (function_exists('kloxo_kick_dropped_client_jobs')) {
		kloxo_kick_dropped_client_jobs();
	}
	exit(0);
}

/**
 * Fire-and-forget: run-dropped-client-jobs.php as a detached process.
 * Safe after fastcgi_finish_request / emit — must not block the browser.
 *
 * Never spawn when idle or when a drain is already running. The backend
 * accept loop calls do_server_stuff on every connection and every 30s
 * timeout; an unconditional kick there fork-bombed PHP and OOM-killed
 * MariaDB on a 4 GB host.
 */
function kloxo_kick_dropped_client_jobs(): void
{
	global $sgbl;

	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	if (!kloxo_dropped_client_jobs_pending($root)) {
		return;
	}
	if (kloxo_dropped_client_jobs_busy($root)) {
		return;
	}
	$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
		? (string) $sgbl->__path_php_path
		: (function_exists('kloxo_php_binary') ? (string) kloxo_php_binary() : '/usr/bin/php');
	$runner = $root . '/bin/common/run-dropped-client-jobs.php';
	if (!is_file($runner)) {
		return;
	}
	$pidDir = $root . '/pid';
	if (!is_dir($pidDir)) {
		@mkdir($pidDir, 0750, true);
	}
	// Stamp before spawn so the next do_server_stuff accept cannot race
	// another PHP while this runner is still starting up.
	@file_put_contents($pidDir . '/dropped-client-jobs.spawn', (string) time());
	@chmod($pidDir . '/dropped-client-jobs.spawn', 0640);
	if (function_exists('lxshell_background')) {
		lxshell_background($php, $runner, '--root=' . $root);
	}
}

/**
 * Detached nginx vhost heal. The backend accept loop calls this often, so the
 * port-80 probe and the spawn are each limited to once a minute.
 */
function kloxo_kick_nginx_vhost_heal(): void
{
	global $sgbl;

	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$stamp = $root . '/pid/nginx-vhost-heal.stamp';
	if (is_file($stamp) && (time() - (int) @filemtime($stamp)) < 60) {
		return;
	}
	$lib = $root . '/httpdocs/lib/php/kloxo_web.php';
	if (!is_readable($lib)) {
		return;
	}
	include_once $lib;
	if (!function_exists('kloxo_nginx_ubuntu_needs_heal')
		&& (!function_exists('kloxo_nginx_ubuntu_needs_include')
			|| !function_exists('kloxo_nginx_serving_distro_default'))) {
		return;
	}
	$pidDir = $root . '/pid';
	if (!is_dir($pidDir)) {
		@mkdir($pidDir, 0750, true);
	}
	@touch($stamp);
	$need = function_exists('kloxo_nginx_ubuntu_needs_heal')
		? kloxo_nginx_ubuntu_needs_heal()
		: (!kloxo_nginx_ubuntu_needs_include() && !kloxo_nginx_serving_distro_default() ? false : true);
	if (!$need) {
		return;
	}
	$php = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_php_path))
		? (string) $sgbl->__path_php_path
		: '/usr/bin/php';
	$runner = $root . '/bin/common/run-nginx-vhost-heal.php';
	if (!is_file($runner) || !function_exists('lxshell_background')) {
		return;
	}
	lxshell_background($php, $runner, '--root=' . $root);
}

/**
 * Background worker: create the Unix user / default DB for a client that
 * was already written to panel.sqlite (see kloxo_finish_client_add).
 */
function kloxo_client_system_sync(string $nname): void
{
	$nname = trim($nname);
	if ($nname === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $nname) !== 1) {
		return;
	}
	if (!class_exists('Client', false) && function_exists('getClass')) {
		// Autoload via normal panel map when background.php included include.php.
	}
	if (!class_exists('Client')) {
		if (function_exists('log_log')) {
			log_log('error', 'client system sync: Client class missing');
		}

		return;
	}

	$GLOBALS['kloxo_skip_was'] = false;
	global $gbl;
	if (is_object($gbl)) {
		$gbl->__kloxo_skip_was = false;
	}

	try {
		$client = new Client(null, null, $nname);
		$client->get();
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('error', "client system sync get {$nname}: " . $e->getMessage());
		}

		return;
	}

	$client->dbaction = 'syncadd';
	if (method_exists($client, 'createSyncClass')) {
		$client->createSyncClass();
	}
	foreach (array('mysqldb', 'domain', 'mmail') as $listClass) {
		if (!method_exists($client, 'getList')) {
			break;
		}
		try {
			$list = $client->getList($listClass);
		} catch (Throwable $e) {
			continue;
		}
		foreach ((array) $list as $child) {
			if (!is_object($child)) {
				continue;
			}
			$child->dbaction = 'syncadd';
			if (method_exists($child, 'createSyncClass')) {
				try {
					$child->createSyncClass();
				} catch (Throwable $e) {
					// keep going
				}
			}
		}
	}

	try {
		$client->was();
		if (function_exists('log_log')) {
			log_log('info', "client system sync ok for {$nname}");
		}
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('error', "client system sync {$nname}: " . $e->getMessage());
		}
	}
}

/**
 * Parent domain of a new subdomain: the posted select, else the domain page
 * the form was opened under (its ".parent" is static text, nothing is posted).
 *
 * @param array       $param  Posted add parameters
 * @param object|null $parent Client or domain that owns the add form
 */
function kloxo_subdomain_parent_name($param, $parent = null): string
{
	$name = (is_array($param) && isset($param['subdomain_parent']) && is_string($param['subdomain_parent']))
		? strtolower(trim($param['subdomain_parent'])) : '';
	if ($name === '' && is_object($parent) && isset($parent->nname) && is_string($parent->nname)
		&& method_exists($parent, 'getClass') && strtolower((string) $parent->getClass()) === 'domain') {
		$name = strtolower(trim($parent->nname));
	}

	return $name;
}

/**
 * Full name of the domain/subdomain that an add just created. The posted
 * `nname` of a subdomain is only its first label; Domaind::add() appends the
 * parent on its own copy of the parameters, so the caller must do the same or
 * the new row is never found (toast "Subdomain added", empty list).
 *
 * @param string      $class  domain|subdomain
 * @param array       $param  Posted add parameters
 * @param object|null $parent Client or domain that owns the add form
 */
function kloxo_added_domain_name(string $class, $param, $parent = null): string
{
	$nname = (is_array($param) && isset($param['nname']) && is_string($param['nname']))
		? strtolower(trim($param['nname'])) : '';
	if ($class !== 'subdomain' || $nname === '') {
		return $nname;
	}
	$base = kloxo_subdomain_parent_name($param, $parent);
	if ($base === '') {
		return $nname;
	}
	$suffix = '.' . $base;
	if (strlen($nname) > strlen($suffix) && substr($nname, -strlen($suffix)) === $suffix) {
		return $nname;
	}

	return $nname . $suffix;
}

/**
 * After Add Domain: write SQLite only, return a 200 stub (clears busy), and
 * queue web/DNS/mail sync for kloxo-backend/watchdog. Waiting on login->was()
 * (nginx -t / fixdns) held Please wait... for a long time after the row existed.
 *
 * Important: Client::$__desc_domain_l is "RqdtB" (readonly). parent->was() →
 * writeAndSyncChildren skips domain children, so the toast fired with an empty
 * Domains list. Write the new domain/subdomain object itself (like Add Client).
 *
 * @param object|null $parent Client (or domain) that owns the new list entry
 */
function kloxo_finish_domain_add(string $nname, $parent = null): void
{
	global $login;

	if (function_exists('kloxo_hold_background_spawn')) {
		kloxo_hold_background_spawn(true);
	}
	kloxo_skip_was_now();

	$nname = strtolower(trim($nname));
	$wrote = false;
	// Client domain_l is readonly (RqdtB): parent->was() never persists domains.
	$owners = array();
	if (is_object($parent)) {
		$owners[] = $parent;
	}
	if (is_object($login) && (!is_object($parent) || $login !== $parent)) {
		$owners[] = $login;
	}
	foreach ($owners as $owner) {
		foreach (array('domain_l', 'subdomain_l', 'domaina_l', 'maindomain_l') as $listKey) {
			if (!isset($owner->$listKey) || !is_array($owner->$listKey)) {
				continue;
			}
			foreach ($owner->$listKey as $dom) {
				if (!is_object($dom) || !isset($dom->nname) || !method_exists($dom, 'was')) {
					continue;
				}
				if (strtolower((string) $dom->nname) !== $nname) {
					continue;
				}
				try {
					// skip_was → writeEntireObject only (no kloxo-backend / nginx -t).
					// Also force web/dns/mmail so the Domains list / Domain Home have
					// docroot and ftpusername even when sync is still queued.
					if (isset($dom->web_o) && is_object($dom->web_o)) {
						if ((!isset($dom->web_o->docroot) || $dom->web_o->docroot === '' || $dom->web_o->docroot === null)
							&& isset($dom->docroot) && is_string($dom->docroot) && $dom->docroot !== '') {
							$dom->web_o->docroot = $dom->docroot;
						}
						if ((!isset($dom->web_o->docroot) || $dom->web_o->docroot === '' || $dom->web_o->docroot === null)
							&& isset($dom->nname)) {
							$dom->web_o->docroot = (string) $dom->nname;
						}
						if ((!isset($dom->web_o->ftpusername) || $dom->web_o->ftpusername === '' || $dom->web_o->ftpusername === null)
							&& isset($dom->nname)) {
							$dom->web_o->ftpusername = substr((string) $dom->nname, 0, 31);
						}
					}
					foreach (array('web_o', 'dns_o', 'mmail_o') as $objKey) {
						if (!isset($dom->$objKey) || !is_object($dom->$objKey)
							|| !method_exists($dom->$objKey, 'was')) {
							continue;
						}
						try {
							$dom->$objKey->metadbaction = 'writeonly';
							$dom->$objKey->was();
						} catch (Throwable $eChild) {
							if (function_exists('log_log')) {
								log_log('error', "domain add local write ({$objKey}): " . $eChild->getMessage());
							}
						}
					}
					$dom->was();
					$wrote = true;
				} catch (Throwable $e) {
					if (function_exists('log_log')) {
						log_log('error', 'domain add local write (child): ' . $e->getMessage());
					}
				}
				break 2;
			}
		}
	}
	if (!$wrote) {
		$writer = null;
		if (is_object($parent) && method_exists($parent, 'was')) {
			$writer = $parent;
		} elseif (is_object($login) && method_exists($login, 'was')) {
			$writer = $login;
		}
		if (is_object($writer)) {
			try {
				$writer->was();
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'domain add local write: ' . $e->getMessage());
				}
			}
		}
	}

	if ($nname !== '' && preg_match('/^[A-Za-z0-9._-]{1,253}$/', $nname) === 1) {
		kloxo_queue_domain_system_sync($nname);
	}
	if (function_exists('kloxo_release_held_background_to_queue')) {
		kloxo_release_held_background_to_queue();
	}

	kloxo_emit_local_redirect();
	if (function_exists('kloxo_close_client_connection')) {
		kloxo_close_client_connection();
	}
	if (function_exists('kloxo_kick_dropped_client_jobs')) {
		kloxo_kick_dropped_client_jobs();
	}
	exit(0);
}

/**
 * Background worker: sync web / DNS / mail for a domain already in panel.sqlite.
 */
function kloxo_domain_system_sync(string $nname): void
{
	$nname = strtolower(trim($nname));
	if ($nname === '' || preg_match('/^[A-Za-z0-9._-]{1,253}$/', $nname) !== 1) {
		return;
	}
	if (!class_exists('domain') && !class_exists('Domain')) {
		if (function_exists('log_log')) {
			log_log('error', 'domain system sync: domain class missing');
		}

		return;
	}

	$GLOBALS['kloxo_skip_was'] = false;
	global $gbl;
	if (is_object($gbl)) {
		$gbl->__kloxo_skip_was = false;
	}

	$class = class_exists('domain') ? 'domain' : 'Domain';
	try {
		$dom = new $class(null, null, $nname);
		$dom->get();
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('error', "domain system sync get {$nname}: " . $e->getMessage());
		}

		return;
	}

	$dom->dbaction = 'syncadd';
	if (method_exists($dom, 'createSyncClass')) {
		try {
			$dom->createSyncClass();
		} catch (Throwable $e) {
			// keep going
		}
	}
	foreach (array('web', 'dns', 'mmail') as $childClass) {
		if (!method_exists($dom, 'getObject')) {
			break;
		}
		try {
			$child = $dom->getObject($childClass);
		} catch (Throwable $e) {
			continue;
		}
		if (!is_object($child)) {
			continue;
		}
		$child->dbaction = 'syncadd';
		if (method_exists($child, 'createSyncClass')) {
			try {
				$child->createSyncClass();
			} catch (Throwable $e) {
				// keep going
			}
		}
	}

	try {
		$dom->was();
		if (function_exists('log_log')) {
			log_log('info', "domain system sync ok for {$nname}");
		}
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('error', "domain system sync {$nname}: " . $e->getMessage());
		}
	}
}

function isLocalhost($var)
{
	if ($var && $var !== "localhost") {
		return false;
	}
	return true;
}

function get_savedlogin($classname, $clientname)
{
	global $gbl, $sgbl, $login, $ghtml;

	$path = "$sgbl->__path_program_etc/$classname:$clientname";

	if (file_exists($path)) {
		$raw = lfile_get_contents($path);
		// Fail closed without gadget helper (security W8).
		$login = (is_string($raw) && function_exists('kloxo_unserialize_deny_gadgets'))
			? kloxo_unserialize_deny_gadgets($raw)
			: false;
		if (!$login || !is_object($login)) {
			return 0;
		}

		$login->__parent_o = null;

		return 1;
	}
	return 0;
}

function kloxo_cookie_string($name)
{
	if (!isset($_COOKIE[$name])) {
		return '';
	}
	$v = $_COOKIE[$name];
	return is_string($v) ? $v : '';
}

function kloxo_login_class_allowed($classname)
{
	$c = strtolower((string) $classname);
	return in_array($c, array('client', 'mailaccount', 'auxiliary', 'domain', 'vps', 'superclient', 'slave'), true);
}

function kloxo_restore_cookie_login($classname, $clientname, $session_id)
{
	global $login;

	$classname = is_string($classname) ? strtolower(trim($classname)) : '';
	$clientname = is_scalar($clientname) ? (string) $clientname : '';
	$session_id = is_string($session_id) ? $session_id : '';

	if ($classname === '' || $session_id === '' || !kloxo_login_class_allowed($classname)) {
		return null;
	}

	$login = null;
	try {
		get_login($classname, $clientname);
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('login', 'cookie login: ' . $e->getMessage());
		}
		$login = null;
		return null;
	}
	if (!is_object($login)) {
		return null;
	}
	$login->__session_id = $session_id;
	try {
		$sess = $login->getObject('ssession');
	} catch (Throwable $e) {
		if (function_exists('log_log')) {
			log_log('login', 'cookie session: ' . $e->getMessage());
		}
		return null;
	}
	return is_object($sess) ? $sess : null;
}

function get_login($classname, $clientname)
{
	global $gbl, $sgbl, $login, $ghtml;

	$classname = strtolower(trim((string) $classname));
	$clientname = is_scalar($clientname) ? (string) $clientname : '';

	if ($classname === '' || !kloxo_login_class_allowed($classname) || !class_exists($classname)) {
		return 0;
	}

	$object = new $classname(null, null, $clientname, 'login');

	$ret = $object->get();

	if ($classname === 'auxiliary') {
		if (!$ret) {
			return 0;
		}
		$parent = $object->getParentO();
		if (!is_object($parent)) {
			return 0;
		}
		$login = $parent;
		$login->__auxiliary_object = $object;
	} else {
		$login = $object;
	}

	if (is_object($login)) {
		$login->__parent_o = null;
	}
	return $ret;
}

function create_name($word)
{
	$word = str_replace("_", $word);
	return $word;
}

/**
 * @return void
 * @param
 * @param
 * @desc  Remove unsavoury characters from a string so that it can be used as a variable.
 */
function fix_nname_to_be_variable($var)
{
	if (!$var) {
		return;
	}
	if (is_numeric($var[0])) {
		$var[0] = 'd';
	}
	$var = strtolower($var);
	return preg_replace("/[-\W ]/i", "_", $var);
}

function fix_nname_to_be_variable_without_lowercase($var)
{
	if (!$var) {
		return;
	}
	if (is_numeric($var[0])) {
		$var[0] = 'd';
	}
	return preg_replace("/[-\W ]/i", "_", $var);
}

function get_description($stuff)
{
	if (is_object($stuff)) {
		$class = lget_class($stuff);
	} else {
		$class = $stuff;
	}

	$descr = get_classvar_description($class);
	return $descr[2];
}

function get_classvar_description($class, $var = null)
{
	global $gbl, $sgbl, $login, $ghtml;

	global $g_language_desc;
	global $g_language_mes;

	//$var = fix_nname_to_be_variable($var);
	if (!is_string($var) || $var === '') {
		$dvar = "__desc";
	} elseif (csb($var, "__")) {
		$dvar = $var;
	} else {
		$dvar = "__desc_$var";
	}

	$rvar = strfrom($dvar, "__desc_");
	$rvar = strfrom($rvar, "__acdesc_");

	$class = strtolower((string) $class);
	$ret = get_real_class_variable($class, $dvar);

	if (!is_array($ret)) {
		return null;
	}
	if (!isset($ret[2]) || $ret[2] === null || $ret[2] === '') {
		// Icon/button columns (type "b") with no label must stay blank. Filling
		// the class name made four Domains stubs print "domain" before Domain Name.
		if (isset($ret[0]) && is_string($ret[0]) && csa($ret[0], 'b')) {
			$ret[2] = '';
		} else {
			$ret[2] = $class !== '' ? $class : $rvar;
		}
	}
	$ret['help'] = $ret[2];
	if (cse($dvar, "_o") || cse($dvar, "_l")) {
		return $ret;
	}
	if (!$g_language_desc) {
		return $ret;
	}

/*
	 if ($login->getSpecialObject('sp_specialplay')->isCoreLanguage()) {
		 return $ret;
	 }
*/

	$k = trim((string) $ret[2], "_\n ");
	if ($k !== '' && isset($g_language_desc->__description[$k])) {
		$ret[2] = $g_language_desc->__description[$k][0];
		if (isset($g_language_mes->__helpvar[$rvar])) {
			$ret['help'] = $g_language_mes->__helpvar[$rvar];
		} else if (isset($g_language_mes->__help[$dvar])) {
			$ret['help'] = $g_language_desc->__help[$k];
		} else {
			$ret['help'] = $ret[2];
		}
	}
	return $ret;
}

function get_var_help($var)
{
	global $g_language_mes, $g_language_desc;
	$cvar = strtolower($var);
	if (isset($g_language_mes->__help[$cvar])) {
		return $g_language_mes->__help[$cvar];
	}
	return $var;
}

function get_real_class_variable($class, $var)
{
	//$var = fix_nname_to_be_variable($var);
	//list($iclass, $mclass, $rclass) = get_composite($class);
	$rclass = is_string($class) ? strtolower($class) : '';
	if ($rclass === '' || !is_string($var) || $var === '') {
		return null;
	}
	if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $rclass)
		|| !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $var)) {
		return null;
	}

	try {
		if (!class_exists($rclass)) {
			dprint("$rclass doesn't exist\n");
			return null;
		}
		$ref = new ReflectionClass($rclass);
		if (!$ref->hasProperty($var)) {
			return null;
		}
		$prop = $ref->getProperty($var);
		if (!$prop->isStatic()) {
			return null;
		}
		return $prop->getValue();
	} catch (Throwable $e) {
		return null;
	}
}

function kloxo_url_subaction($url)
{
	if (!is_string($url) || $url === '') {
		return '';
	}
	$q = $url;
	$qpos = strpos($q, '?');
	if ($qpos !== false) {
		$q = substr($q, $qpos + 1);
	}
	$p = array();
	parse_str($q, $p);
	if (isset($p['frm_subaction']) && is_string($p['frm_subaction']) && $p['frm_subaction'] !== '') {
		return $p['frm_subaction'];
	}
	if (isset($p['sa']) && is_string($p['sa']) && $p['sa'] !== '') {
		return $p['sa'];
	}

	return '';
}

function kloxo_url_action($url)
{
	if (!is_string($url) || $url === '') {
		return '';
	}
	$q = $url;
	$qpos = strpos($q, '?');
	if ($qpos !== false) {
		$q = substr($q, $qpos + 1);
	}
	$p = array();
	parse_str($q, $p);
	if (isset($p['frm_action']) && is_string($p['frm_action']) && $p['frm_action'] !== '') {
		return strtolower($p['frm_action']);
	}
	if (isset($p['a']) && is_string($p['a']) && $p['a'] !== '') {
		return strtolower($p['a']);
	}

	return '';
}

function kloxo_url_dttype_val($url)
{
	if (!is_string($url) || $url === '') {
		return '';
	}
	$q = $url;
	$qpos = strpos($q, '?');
	if ($qpos !== false) {
		$q = substr($q, $qpos + 1);
	}
	$p = array();
	parse_str($q, $p);
	if (isset($p['frm_dttype']['val']) && is_string($p['frm_dttype']['val']) && $p['frm_dttype']['val'] !== '') {
		return strtolower($p['frm_dttype']['val']);
	}
	if (isset($p['dta']['val']) && is_string($p['dta']['val']) && $p['dta']['val'] !== '') {
		return strtolower($p['dta']['val']);
	}

	return '';
}

function kloxo_url_has_object_class($url, $class)
{
	if (!is_string($url) || $url === '' || !is_string($class) || $class === '') {
		return false;
	}
	// Decode so frm_o_o%5B1%5D%5Bclass%5D=foo matches frm_o_o[1][class]=foo.
	$url = urldecode($url);
	$q = preg_quote($class, '/');

	return preg_match('/(?:frm_o_o\[\d+\]\[class\]|l\[class\]|frm_o_cname|cname|\[class\]|\bo|\bc)='
		. $q . '(?:&|$)/i', $url) === 1;
}

function kloxo_url_has_dns($url)
{
	return kloxo_url_has_object_class($url, 'dns');
}

function kloxo_url_has_sslcert($url)
{
	return kloxo_url_has_object_class($url, 'sslcert');
}

function kloxo_ssl_upload_label($val)
{
	static $map = array(
		'file' => 'Add SSL File',
		'text' => 'Add SSL Text',
		'letsencrypt' => "Add Let's Encrypt",
		'startapi' => 'Add StartAPI',
		'link' => 'Add SSL Link',
	);
	$v = strtolower(trim((string)$val));

	return isset($map[$v]) ? $map[$v] : '';
}

function kloxo_dns_record_type_label($val)
{
	static $map = array(
		'ns' => 'NS',
		'a' => 'A',
		'aaaa' => 'AAAA',
		'cname' => 'CNAME',
		'fcname' => 'FCNAME',
		'mx' => 'MX',
		'txt' => 'TXT',
		'caa' => 'CAA',
		'srv' => 'SRV',
	);
	$v = strtolower(trim((string)$val));

	return isset($map[$v]) ? $map[$v] : '';
}

function kloxo_url_has_ffile($url)
{
	return kloxo_url_has_object_class($url, 'ffile');
}

function kloxo_url_has_sshconfig($url)
{
	return kloxo_url_has_object_class($url, 'sshconfig');
}

function kloxo_url_has_serverftp($url)
{
	return kloxo_url_has_object_class($url, 'serverftp');
}

function kloxo_url_has_phpini($url)
{
	return kloxo_url_has_object_class($url, 'phpini');
}

function kloxo_url_has_ufwfirewall($url)
{
	return kloxo_url_has_object_class($url, 'ufwfirewall');
}

function kloxo_url_has_fail2ban($url)
{
	return kloxo_url_has_object_class($url, 'fail2ban');
}

function kloxo_fail2ban_action_label($sa)
{
	static $map = array(
		'banned' => 'Banned IPs',
		'whitelists' => 'Whitelist',
		'activity' => 'Recent Activity',
		'ban' => 'Ban IP',
		'whitelist' => 'Add Whitelist',
		'settings' => 'Settings',
		'editjail' => 'Edit Jail',
	);
	$s = strtolower(trim((string) $sa));

	return isset($map[$s]) ? $map[$s] : '';
}

function kloxo_url_has_servermail($url)
{
	return kloxo_url_has_object_class($url, 'servermail')
		|| kloxo_url_has_object_class($url, 'mail_graylist_wlist_a');
}

function kloxo_servermail_page_tab_label($str, $url)
{
	$url = is_string($url) ? urldecode($url) : '';
	$str = is_string($str) ? $str : '';
	$sa = kloxo_url_subaction($url);
	$act = kloxo_url_action($url);
	$isMail = kloxo_url_has_servermail($url);
	$isGrayList = (strpos($url, 'mail_graylist_wlist_a') !== false)
		&& ($act === 'list' || $act === 'add' || $act === 'addform');
	$cur = '';
	if (isset($GLOBALS['gbl']) && is_object($GLOBALS['gbl'])
		&& isset($GLOBALS['gbl']->__c_object) && is_object($GLOBALS['gbl']->__c_object)
		&& method_exists($GLOBALS['gbl']->__c_object, 'getClass')) {
		try {
			$cur = strtolower((string) $GLOBALS['gbl']->__c_object->getClass());
		} catch (Throwable $e) {
			$cur = '';
		}
	}
	// Current object only fills a bare page URL (no class). Menu titles are
	// resolved with frm_o_o cleared, so their own URLs must keep their labels
	// while the open page is Mail Server Settings / SMTP Protection / Whitelist.
	$urlNamesClass = $url !== '' && preg_match(
		'/(?:frm_o_o\[\d+\]\[class\]|l\[class\]|frm_o_cname|\[class\]|\bo=|\bc=)/i',
		$url
	) === 1;
	$bareMailPage = !$urlNamesClass && ($act === 'show' || $act === '') && $sa === ''
		&& ($cur === 'servermail' || $cur === 'mail_graylist_wlist_a');
	$onMail = $isMail || $bareMailPage;
	static $mailStr = array(
		'server_mail_settings' => true,
		'Mail Server Settings' => true,
		'servermail' => true,
		'Servermail' => true,
		'spamdyke' => true,
		'Spamdyke' => true,
		'whitelist_ip' => true,
		'whitelist_ips' => true,
		'Whitelist IPs' => true,
		'Whitelist IP' => true,
		'mail_graylist_wlist_a' => true,
		'Update_spamdyke' => true,
		'Update _spamdyke' => true,
	);
	if (!$onMail && !$isGrayList && !isset($mailStr[$str])) {
		return '';
	}
	if ($sa === 'spamdyke' || $str === 'spamdyke' || $str === 'Spamdyke'
		|| $str === 'Update_spamdyke' || $str === 'Update _spamdyke') {
		return 'SMTP Protection';
	}
	if ($isGrayList || $str === 'whitelist_ip' || $str === 'whitelist_ips'
		|| $str === 'Whitelist IPs' || $str === 'Whitelist IP'
		|| $str === 'mail_graylist_wlist_a') {
		return 'Whitelist IPs';
	}
	if ($onMail || $str === 'server_mail_settings' || $str === 'Mail Server Settings'
		|| $str === 'servermail' || $str === 'Servermail') {
		return 'Mail Server Settings';
	}

	return '';
}

function kloxo_ufw_action_label($sa)
{
	// Form section titles on the single UFW Firewall show page (not beige tabs).
	static $map = array(
		'ufwenable' => 'Enable',
		'ufwdisable' => 'Disable',
		'ufwdefaults' => 'Default Policies',
		'addrule' => 'Add Rule',
		'editrule' => 'Edit',
		'deleterule' => 'Delete Rule',
	);
	$s = strtolower(trim((string) $sa));

	return isset($map[$s]) ? $map[$s] : '';
}

function kloxo_url_has_lxbackup($url)
{
	return kloxo_url_has_object_class($url, 'lxbackup');
}

function kloxo_ffile_is_backup_list($parent)
{
	if (!is_object($parent)) {
		return false;
	}
	$base = isset($parent->base) ? (string) $parent->base : '';
	$root = isset($parent->root) ? (string) $parent->root : '';
	if ($base === '__backup' || basename(rtrim($root, '/')) === '__backup') {
		return true;
	}
	try {
		$po = method_exists($parent, 'getParentO') ? $parent->getParentO() : null;
		if (is_object($po) && method_exists($po, 'isClass') && $po->isClass('lxbackup')) {
			return true;
		}
	} catch (Throwable $e) {
	}

	return function_exists('kloxo_object_is_backup_page') && kloxo_object_is_backup_page($parent);
}

function kloxo_object_is_backup_page($object)
{
	if (!is_object($object)) {
		return false;
	}
	$c = '';
	try {
		$c = strtolower((string) $object->getClass());
	} catch (Throwable $e) {
		return false;
	}
	if ($c === 'lxbackup') {
		return true;
	}
	if ($c !== 'ffile') {
		return false;
	}
	try {
		$p = method_exists($object, 'getParentO') ? $object->getParentO() : null;
		if (is_object($p) && method_exists($p, 'getClass')
			&& strtolower((string) $p->getClass()) === 'lxbackup') {
			return true;
		}
	} catch (Throwable $e) {
	}
	$root = isset($object->root) ? (string) $object->root : '';
	$base = isset($object->base) ? (string) $object->base : '';

	return ($base === '__backup' || basename(rtrim($root, '/')) === '__backup');
}

function kloxo_backup_action_label($sa)
{
	static $map = array(
		'ftp_conf' => 'FTP Configuration',
		'schedule_conf' => 'Schedule Configuration',
		'backup' => 'Schedule Backup',
		'restore' => 'Restore',
		'restore_from_file' => 'Restore From File',
		'restore_from_ftp' => 'Restore From FTP',
	);

	return (is_string($sa) && isset($map[$sa])) ? $map[$sa] : '';
}

function kloxo_backup_page_tab_label($str, $url)
{
	$url = is_string($url) ? urldecode($url) : '';
	$str = is_string($str) ? $str : '';
	$sa = kloxo_url_subaction($url);
	$act = kloxo_url_action($url);
	$isBackupUrl = kloxo_url_has_lxbackup($url);
	static $backupStr = array(
		'backup' => true,
		'Backup' => true,
		'Backup / Restore' => true,
		'lxbackup' => true,
		'Lxbackup' => true,
		'ftp_conf' => true,
		'ftp_configuration' => true,
		'FTP Configuration' => true,
		'Update_ftp_conf' => true,
		'Update _ftp_conf' => true,
		'schedule_conf' => true,
		'schedule_configuration' => true,
		'Schedule Configuration' => true,
		'Update_schedule_conf' => true,
		'Update _schedule_conf' => true,
	);
	if (!$isBackupUrl && !isset($backupStr[$str]) && $sa !== 'ftp_conf' && $sa !== 'schedule_conf') {
		return '';
	}
	$isFfile = kloxo_url_has_ffile($url);
	if ($isFfile && ($sa === 'upload' || $sa === 'upload_s')) {
		return 'Upload';
	}
	if ($isFfile && ($act === 'show' || $act === '' || $sa === '')) {
		return 'File Manager';
	}
	if ($sa === 'ftp_conf' || $str === 'ftp_conf' || $str === 'ftp_configuration'
		|| $str === 'Update_ftp_conf' || $str === 'Update _ftp_conf' || $str === 'FTP_config') {
		return 'FTP Configuration';
	}
	if ($sa === 'schedule_conf' || $str === 'schedule_conf' || $str === 'schedule_configuration'
		|| $str === 'Update_schedule_conf' || $str === 'Update _schedule_conf') {
		return 'Schedule Configuration';
	}
	if ($sa === 'restore_from_file' || $str === 'restore_from_file') {
		return 'Restore From File';
	}
	if ($sa === 'restore_from_ftp' || $str === 'restore_from_ftp') {
		return 'Restore From FTP';
	}
	if ($sa === 'backup' && $act !== 'show' && $act !== '') {
		return 'Schedule Backup';
	}
	if ($isBackupUrl && !$isFfile && ($act === 'show' || $act === '') && ($sa === '' || $sa === 'show')) {
		return 'Backup / Restore';
	}
	if (isset($backupStr[$str]) && ($sa === '' || $act === 'show' || $act === '')
		&& $sa !== 'ftp_conf' && $sa !== 'schedule_conf') {
		return 'Backup / Restore';
	}

	return kloxo_backup_action_label($sa);
}

function kloxo_ffile_action_label($sa)
{
	static $map = array(
		'perm' => 'Permissions',
		'own' => 'Ownership',
		'diskspace' => 'Disk Usage',
		'upload' => 'Upload',
		'upload_s' => 'Upload',
		'thumbnail' => 'Thumbnail',
		'rename' => 'Rename',
		'toggle_dot' => 'T Hidden',
		'newdir' => 'New dir',
		'newfile' => 'New file',
		'copy' => 'Copy',
		'cut' => 'Cut',
		'paste' => 'Paste',
		'paste_inactive' => 'Paste',
		'filedelete' => 'Trash',
		'filerealdelete' => 'Remove',
		'zip_file' => 'Zip',
		'unzip' => 'Unzip',
		'download' => 'Download',
		'convert_image' => 'Convert Format',
		'content' => 'Contents',
		'archive' => 'Browse Archive',
		'zipextract' => 'Extract Archive',
		'go_home' => 'Home',
		'go_up' => 'Up',
		'restore_trash' => 'Restore',
		'clear_trash' => 'Clear',
		'download_from_url' => 'Upload From Url',
		'download_from_http' => 'Upload (http)',
		'download_from_ftp' => 'Upload (ftp)',
		'backupftpupload' => 'FTP Upload',
		'fancyedit' => 'Html Edit',
	);

	return (is_string($sa) && isset($map[$sa])) ? $map[$sa] : '';
}

function kloxo_content_tab_label($str, $url = '')
{
	$url = is_string($url) ? urldecode($url) : '';
	$mailPage = kloxo_servermail_page_tab_label(is_string($str) ? $str : '', $url);
	if ($mailPage !== '') {
		return $mailPage;
	}
	$bkPage = kloxo_backup_page_tab_label(is_string($str) ? $str : '', $url);
	if ($bkPage !== '') {
		return $bkPage;
	}
	$sa = kloxo_url_subaction($url);
	$ff = kloxo_ffile_action_label($sa);
	if ($ff !== '') {
		return $ff;
	}
	$bk = kloxo_backup_action_label($sa);
	if ($bk !== '') {
		return $bk;
	}
	$urlStr = $url;
	$dt = kloxo_url_dttype_val($urlStr);
	$dnsDt = kloxo_dns_record_type_label($dt);
	if ($dnsDt !== '') {
		return $dnsDt;
	}
	$sslTab = kloxo_ssl_upload_label($dt);
	if ($sslTab !== '' && kloxo_url_has_sslcert($urlStr)) {
		return $sslTab;
	}
	$isFfile = kloxo_url_has_ffile($urlStr);
	if ($isFfile && $sa === 'edit') {
		return 'Edit';
	}
	$act = kloxo_url_action($urlStr);
	if ($isFfile && $sa === 'diskspace') {
		return 'Disk Usage';
	}
	if ($isFfile && ($act === 'show' || $act === '')) {
		return 'File Manager';
	}
	if (kloxo_url_has_lxbackup($urlStr) && !$isFfile
		&& ($act === 'show' || $act === '')) {
		return 'Backup / Restore';
	}
	if (kloxo_url_has_dns($urlStr) && !$isFfile
		&& ($act === 'show' || $act === '')) {
		return 'Manage DNS';
	}
	if (kloxo_url_has_sslcert($urlStr) && !$isFfile
		&& ($act === 'list' || $act === 'show' || $act === '')) {
		return 'SSL Certificates';
	}
	if (kloxo_url_has_serverftp($urlStr) && !$isFfile
		&& ($act === 'show' || $act === 'list' || $act === '' || $act === 'updateform' || $act === 'update')) {
		return 'FTP Configure';
	}
	if (kloxo_url_has_sshconfig($urlStr) && !$isFfile
		&& ($act === 'show' || $act === 'list' || $act === '' || $act === 'updateform' || $act === 'update')) {
		return 'SSH Configure';
	}
	if (kloxo_url_has_phpini($urlStr) && !$isFfile) {
		// One merged page now (PHP Configure + Advanced PHP Configure): every phpini URL has this name.
		// show / edit / extraedit / Home / plain updateform: never leave a parent "Home" label
		return 'Advanced PHP Configure';
	}
	if (kloxo_url_has_ufwfirewall($urlStr) && !$isFfile) {
		$ufwTab = kloxo_ufw_action_label($sa);
		if ($ufwTab !== '') {
			return $ufwTab;
		}
		if ($act === 'show' || $act === '' || $act === 'updateform' || $act === 'update'
			|| $str === 'Home') {
			return 'UFW Firewall';
		}
	}
	if (kloxo_url_has_fail2ban($urlStr) && !$isFfile) {
		$f2bTab = kloxo_fail2ban_action_label($sa);
		if ($f2bTab !== '') {
			return $f2bTab;
		}
		if ($act === 'show' || $act === '' || $act === 'updateform' || $act === 'update'
			|| $str === 'Home') {
			return 'Fail2Ban';
		}
	}
	if ($sa === 'rebuild') {
		return 'Rebuild';
	}
	if ($sa === 'parameter') {
		return 'General Settings';
	}
	if ($act === 'hardrefresh') {
		return 'Hardrefresh';
	}
	if ($act === 'refresh') {
		return 'Refresh';
	}
	if ($sa === 'switchprogram') {
		return 'Switch Program';
	}
	if ($sa === 'information') {
		return 'Personal Information';
	}
	if ($sa === 'business') {
		return 'Business Information';
	}
	if ($sa === 'reboot') {
		return 'Reboot';
	}
	if ($sa === 'poweroff') {
		return 'Poweroff';
	}
	if ($sa === 'extraedit') {
		return 'Advanced PHP Configure';
	}
	if ($sa === 'phpinfo') {
		return 'PHPinfo';
	}
	if ($sa === 'changeowner') {
		return 'Change Owner';
	}
	if (!is_string($str) || $str === '') {
		if ($sa === 'edit') {
			return 'Advanced PHP Configure';
		}

		return $sa !== '' ? ucfirst($sa) : '';
	}
	if ($str === 'UFW Firewall' || $str === 'ufwfirewall' || $str === 'ufw_firewall'
		|| strcasecmp($str, 'ufw firewall') === 0) {
		return 'UFW Firewall';
	}
	if ($str === 'Update_ufwenable' || $str === 'Update _ufwenable' || $str === 'ufwenable') {
		return 'Enable';
	}
	if ($str === 'Update_ufwdisable' || $str === 'Update _ufwdisable' || $str === 'ufwdisable') {
		return 'Disable';
	}
	if ($str === 'Update_addrule' || $str === 'Update _addrule') {
		return 'Add Rule';
	}
	if ($str === 'Update_deleterule' || $str === 'Update _deleterule') {
		return 'Delete Rule';
	}
	if ($str === 'reboot') {
		return 'Reboot';
	}
	if ($str === 'poweroff') {
		return 'Poweroff';
	}
	if ($str === 'switch_program' || $str === 'switchprogram' || $str === 'Switchprogram'
		|| $str === 'Update _switchprogram' || strcasecmp($str, 'switch program') === 0) {
		return 'Switch Program';
	}
	if ($str === 'FTP_config' || $str === 'ftp_config' || $str === 'FTP_Config'
		|| $str === 'ftpconfigure' || $str === 'Ftp_config'
		|| strcasecmp($str, 'ftp configure') === 0) {
		return 'FTP Configure';
	}
	static $ffileKeys = array(
		'change_permissions' => 'Permissions',
		'change_ownership' => 'Ownership',
		'disk_usage' => 'Disk Usage',
		't_hidden' => 'T Hidden',
		'newdir' => 'New dir',
		'newfile' => 'New file',
		'file_manager' => 'File Manager',
		'Update_perm' => 'Permissions',
		'Update_own' => 'Ownership',
		'Update_diskspace' => 'Disk Usage',
		'Update_upload' => 'Upload',
		'Update_thumbnail' => 'Thumbnail',
		'Update_toggle_dot' => 'T Hidden',
		'Update_newdir' => 'New dir',
		'Update_newfile' => 'New file',
		'Update_copy' => 'Copy',
		'Update_cut' => 'Cut',
		'Update_paste' => 'Paste',
		'Update_paste_inactive' => 'Paste',
		'Update_filedelete' => 'Trash',
		'Update_filerealdelete' => 'Remove',
		'Update_zip_file' => 'Zip',
		'Update _perm' => 'Permissions',
		'Update _own' => 'Ownership',
		'Update _diskspace' => 'Disk Usage',
		'Update _upload' => 'Upload',
		'Update _thumbnail' => 'Thumbnail',
		'Update _toggle_dot' => 'T Hidden',
		'Update _newdir' => 'New dir',
		'Update _newfile' => 'New file',
		'Update _copy' => 'Copy',
		'Update _cut' => 'Cut',
		'Update _paste' => 'Paste',
		'Update _paste_inactive' => 'Paste',
		'Update _filedelete' => 'Trash',
		'Update _filerealdelete' => 'Remove',
		'Update _zip_file' => 'Zip',
	);
	if (isset($ffileKeys[$str])) {
		return $ffileKeys[$str];
	}
	static $backupKeys = array(
		'backup' => 'Backup / Restore',
		'backup_now' => 'Schedule Backup',
		'schedule_backup' => 'Schedule Backup',
		'ftp_configuration' => 'FTP Configuration',
		'schedule_configuration' => 'Schedule Configuration',
		'restore_from_file' => 'Restore From File',
		'restore_from_ftp' => 'Restore From FTP',
		'Update_ftp_conf' => 'FTP Configuration',
		'Update_schedule_conf' => 'Schedule Configuration',
		'Update_backup' => 'Schedule Backup',
		'Update_restore' => 'Restore',
		'Update_restore_from_file' => 'Restore From File',
		'Update_restore_from_ftp' => 'Restore From FTP',
		'Update _ftp_conf' => 'FTP Configuration',
		'Update _schedule_conf' => 'Schedule Configuration',
		'Update _backup' => 'Schedule Backup',
		'Update _restore' => 'Restore',
		'Update _restore_from_file' => 'Restore From File',
		'Update _restore_from_ftp' => 'Restore From FTP',
	);
	if (isset($backupKeys[$str])) {
		return $backupKeys[$str];
	}
	if (preg_match('/^add\s+(ns|a|aaaa|cname|fcname|mx|txt|caa|srv)$/i', $str, $m) === 1) {
		$typed = kloxo_dns_record_type_label($m[1]);
		if ($typed !== '') {
			return $typed;
		}
	}
	static $dnsKeys = array(
		'manage_dns' => 'Manage DNS',
		'Manage DNS' => 'Manage DNS',
		'general_settings' => 'General Settings',
		'General Settings' => 'General Settings',
		'rebuild' => 'Rebuild',
		'Rebuild' => 'Rebuild',
		'Update_rebuild' => 'Rebuild',
		'Update_parameter' => 'General Settings',
		'Update _rebuild' => 'Rebuild',
		'Update _parameter' => 'General Settings',
	);
	if (isset($dnsKeys[$str])) {
		return $dnsKeys[$str];
	}
	if ($str === 'SSH_config' || $str === 'ssh_config' || $str === 'SSH Configure'
		|| $str === 'sshconfig' || $str === 'Sshconfig') {
		return 'SSH Configure';
	}
	if ($str === 'PHP_config' || $str === 'php_configuration' || $str === 'php_config'
		|| $str === 'PHP_configuration' || $str === 'configure_php' || $str === 'PHP Configure') {
		return 'Advanced PHP Configure';
	}
	if ($str === 'advanced_PHP_config' || $str === 'Extraedit' || $str === 'extraedit'
		|| $str === 'Update_extraedit' || $str === 'Update _extraedit'
		|| $str === 'Advanced PHP Configure') {
		return 'Advanced PHP Configure';
	}
	// Bare a=show after a bad menu_title left no object in the tab URL: use current object.
	if (($str === 'Home' || $str === 'Show') && ($act === 'show' || $act === '') && $sa === ''
		&& $urlStr !== '' && !preg_match('/\[class\]=/', $urlStr)
		&& isset($GLOBALS['gbl']) && is_object($GLOBALS['gbl'])
		&& isset($GLOBALS['gbl']->__c_object) && is_object($GLOBALS['gbl']->__c_object)
		&& method_exists($GLOBALS['gbl']->__c_object, 'getClass')) {
		try {
			$cur = strtolower((string) $GLOBALS['gbl']->__c_object->getClass());
			if ($cur === 'phpini') {
				return 'Advanced PHP Configure';
			}
			if ($cur === 'lxbackup') {
				return 'Backup / Restore';
			}
			if ($cur === 'servermail') {
				return 'Mail Server Settings';
			}
			if ($cur === 'ffile') {
				return 'File Manager';
			}
		} catch (Throwable $e) {
		}
	}
	static $sslKeys = array(
		'ssl_certificate' => 'SSL Certificates',
		'ssl_certificates' => 'SSL Certificates',
		'SSL Certificate' => 'SSL Certificates',
		'SSL Certificates' => 'SSL Certificates',
		'ssl_file' => 'Add SSL File',
		'Add ssl_file' => 'Add SSL File',
		'Add SSL File' => 'Add SSL File',
		'ssl_text' => 'Add SSL Text',
		'Add ssl_text' => 'Add SSL Text',
		'Add SSL Text' => 'Add SSL Text',
		'ssl_letsencrypt' => "Add Let's Encrypt",
		'Add ssl_letsencrypt' => "Add Let's Encrypt",
		"Add Let's Encrypt" => "Add Let's Encrypt",
		'ssl_link' => 'Add SSL Link',
		'Add ssl_link' => 'Add SSL Link',
		'Add SSL Link' => 'Add SSL Link',
	);
	if (isset($sslKeys[$str])) {
		return $sslKeys[$str];
	}

	return $str;
}

function kloxo_menu_title($url)
{
	global $ghtml;

	$fallback = is_string($url) ? $url : 'Item';
	$out = $fallback;
	try {
		if (isset($ghtml) && is_object($ghtml) && method_exists($ghtml, 'getTitleOnly')) {
			// Do not assign $ghtml->frm_o_o: that creates a real property and
			// permanently shadows __get/__http_vars, so content tabs lose the
			// object path (PHP Configure becomes "Home" with a bare a=show URL).
			$savedHttp = null;
			$clearedHttp = false;
			if (isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)
				&& array_key_exists('frm_o_o', $ghtml->__http_vars)) {
				$savedHttp = $ghtml->__http_vars['frm_o_o'];
				$ghtml->__http_vars['frm_o_o'] = array();
				$clearedHttp = true;
			}
			$hadProp = array_key_exists('frm_o_o', get_object_vars($ghtml));
			$savedProp = $hadProp ? $ghtml->frm_o_o : null;
			if ($hadProp) {
				unset($ghtml->frm_o_o);
			}
			try {
				$t = $ghtml->getTitleOnly($url);
			} finally {
				if ($clearedHttp) {
					$ghtml->__http_vars['frm_o_o'] = $savedHttp;
				}
				if ($hadProp) {
					$ghtml->frm_o_o = $savedProp;
				} elseif (array_key_exists('frm_o_o', get_object_vars($ghtml))) {
					unset($ghtml->frm_o_o);
				}
			}
			if (is_string($t) && $t !== '') {
				$out = $t;
			}
		}
	} catch (Throwable $e) {
		log_log('error', 'menu title: ' . $e->getMessage());
	}

	// HTML-escaped for menu link text (security NNN4 / NNN).
	return htmlspecialchars((string) $out, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function get_class_variable($class, $var)
{
	$var = fix_nname_to_be_variable($var);
	$class = is_string($class) ? ucfirst($class) : '';
	$var = is_string($var) ? $var : '';
	// Reflection only — no eval (security W3).
	if ($class === '' || $var === ''
		|| !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class)
		|| !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $var)
		|| !class_exists($class)) {
		return null;
	}
	try {
		$ref = new ReflectionClass($class);
		if (!$ref->hasProperty($var)) {
			return null;
		}
		$prop = $ref->getProperty($var);
		if (!$prop->isStatic()) {
			return null;
		}
		$prop->setAccessible(true);

		return $prop->getValue();
	} catch (Throwable $e) {
		return null;
	}
}

function set_class_variable($class, $var, $val)
{
	$var = fix_nname_to_be_variable($var);
	$class = is_string($class) ? ucfirst($class) : '';
	$var = is_string($var) ? $var : '';
	// Reflection only — no eval (security W3).
	if ($class === '' || $var === ''
		|| !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class)
		|| !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $var)
		|| !class_exists($class)) {
		return null;
	}
	try {
		$ref = new ReflectionClass($class);
		if (!$ref->hasProperty($var)) {
			return null;
		}
		$prop = $ref->getProperty($var);
		if (!$prop->isStatic()) {
			return null;
		}
		$prop->setAccessible(true);
		$prop->setValue(null, $val);

		return $val;
	} catch (Throwable $e) {
		return null;
	}
}

function createZeroString($n)
{
	$string = "";
	for ($i = 0; $i < $n; $i++) {
		$string .= "0";
	}
	return $string;
}

/**
 * @return void
 * @param
 * @param
 * @desc  Execs a method inside a class. Passes all the variables to it. See the use of 2 evals.. Check documentation for lx_redefine_func;
 */
function exec_class_method($class, $func)
{
	global $gbl, $sgbl, $login, $ghtml;

	//list($iclass, $mclass, $rclass) = get_composite($class);
	$rclass = $class;

	$class = strtolower($class);

	//Arg getting string is a function that needs $start to be set.
	$start = 2;
	$transforming_func = null;

	//	$arglist = get_function_arglist($start, $transforming_func);

		$arglist = array();

		for ($i = $start; $i < func_num_args(); $i++) {
			$arglist[] = func_get_arg($i);
		}

	

	// workaround for the following php bug:
	//   http://bugs.php.net/bug.php?id=47948
	//   http://bugs.php.net/bug.php?id=51329
	class_exists($class);
	// ---
	// PHP 8: call_user_func_array TypeErrors if the class or method is missing
	// (dns__none was skipped by autoload; Lxupdate had no initThisObject).
	if (!class_exists($class, false)) {
		global $gl_class_array;
		if (isset($gl_class_array[$class])) {
			$path = function_exists('getreal') ? getreal($gl_class_array[$class]) : $gl_class_array[$class];
			if (is_string($path) && $path !== '' && file_exists($path)) {
				include_once $path;
			}
		}
	}
	if (!is_callable(array($class, $func))) {
		return null;
	}

	return call_user_func_array(array($class, $func), $arglist);
}

function lxgettimewithoutyear($time)
{
	$curd = @ getdate(time());
	$date = @ getdate($time);

	//$month = ($date['month'] === $curd['month'])? "this Month": $date['month'];
	$month = substr($date['month'], 0, 3);

	if ($date['hours'] > 12) {
		$sess = "pm";
		//$hour = $date['hours'] - 12;
		$hour = $date['hours'];
	} else {
		$sess = "am";
		$hour = $date['hours'];
	}

	$minutes = $date['minutes'];

	if ($minutes < 10) {
		$minutes = "0" . $minutes;
	}

	$string = "$hour:$minutes {$date['mday']} $month";

	return $string;
}

function lxgettime($time)
{
	$curd = @ getdate(time());
	$date = @ getdate($time);
/*
	$year = ($date['year'] === $curd['year']) ? "" : $date['year'];
	$year = $date['year'];
	//$month = ($date['month'] === $curd['month'])? "this Month": $date['month'];
	$month = substr($date['month'], 0, 3);

	if ($date['hours'] > 12) {
		$sess = "pm";
		//$hour = $date['hours'] - 12;
		$hour = $date['hours'];
	} else {
		$sess = "am";
		$hour = $date['hours'];
	}

	$minutes = $date['minutes'];

	if ($minutes < 10) {
		$minutes = "0" . $minutes;
	}

	$string = $hour . ":" . $minutes . " " . $date['mday'] . " " . $month . " " . $year;
*/
	$year = $date['year'];
	$month = ($date['mon'] < 10) ? "0" . $date['mon'] : $date['mon'];
	$day = ($date['mday'] < 10) ? "0" . $date['mday'] : $date['mday'];

	$hour = ($date['hours'] < 10) ? "0" . $date['hours'] : $date['hours'];
	$minute = ($date['minutes'] < 10) ? "0" . $date['minutes'] : $date['minutes'];
	$second = ($date['seconds'] < 10) ? "0" . $date['seconds'] : $date['seconds'];

	$string = "{$year}/{$month}/{$day} {$hour}:{$minute}:{$second}";

	return $string;
}

function if_search_continue($obj)
{
	global $gbl, $sgbl, $ghtml;
	if ($ghtml->iset("frm_searchstring") && !stristr($obj->{$obj->searchVar()}, $ghtml->frm_searchstring)) {
		return 1;
	} else {
		return 0;
	}
}

function add_select_one($list)
{
	$newlist[] = "--Select One--";
	$newlist = lx_array_merge(array($newlist, $list));
	return $newlist;
}

function add_disabled($list)
{
	$newlist[] = "--Disabled--";
	$newlist = lx_merge_good($newlist, $list);
	return $newlist;
}

function fix_disabled($value, $disabled_val)
{
	if ($value === "--Disabled--") {
		return $disabled_val;
	} else {
		return $value;
	}
}

function array_remove_assoc(&$array, $element)
{
	foreach ($array as $key => $value) {
		if ($value === $element)
			unset($array[$key]);
	}
}

function array_remove_object($objectlist, $variable, $value)
{
	foreach ($objectlist as $object) {
		if ($object->$variable != $value) {
			$ret[$object->nname] = $object;
		}
	}
	return $ret;
}

function add_superadmin($pass)
{
	global $gbl, $sgbl, $login, $ghtml;

	$client = new SuperClient(null, null, 'superadmin');
	$client->initThisDef();

	$ddb = new Sqlite(null, "superclient");
	if (!$ddb->existInTable("nname", 'superclient')) {
		$res['password'] = kloxo_password_hash($pass); // security Y7
		$res['cttype'] = 'superadmin';
		$res['cpstatus'] = 'on';
		if (if_demo()) {
			$res['email'] = "admin@example.org";
		}
		$client->create($res);
		$client->write();
	}
}

function add_slave($pass)
{
	global $gbl, $sgbl, $login, $ghtml;

	$client = new Slave(null, null, 'slave');
	$client->initThisDef();

	$ddb = new Sqlite(null, "slave");
	if (!$ddb->existInTable("nname", 'slave')) {
		$res['password'] = $pass;
		$res['cttype'] = 'slave';
		if (if_demo()) {
			$res['email'] = "admin@example.org";
		}
		$client->create($res);
		$client->write();
	}
}

function init_supernode($pass)
{
	global $gbl, $sgbl, $login, $ghtml;

	sql_main();
	add_superadmin($pass);
}

function init_slave($pass)
{
	global $gbl, $sgbl, $login, $ghtml;

	$rm = new Remote();
	$rm->password = kloxo_password_hash($pass);
	lfile_put_contents($sgbl->__path_slave_db, serialize($rm));
	if (function_exists('lxfile_generic_chmod')) {
		lxfile_generic_chmod($sgbl->__path_slave_db, '0600');
	}
}

function lx_socket_read($socket)
{
	//$res=socket_recv($MsgSock,$buffer,1024,0);
}

function pad_to_length($var, $len)
{
	$times = round(strlen($var) / $len) + 1;
	$in = str_pad($var, 2048 * $times - strlen($var));
	return $in;
}

function remote_http_exec($server, $port, $rmt)
{
	$var = base64_encode(serialize($rmt));
	$user = (isset($rmt->remote_login) && is_string($rmt->remote_login) && $rmt->remote_login !== '')
		? $rmt->remote_login
		: 'slave';
	$pass = (isset($rmt->password) && is_string($rmt->password)) ? $rmt->password : '';
	$res = send_to_some_http_server($server, "", $port, $var, $user, $pass);

	$raw = base64_decode((string) $res, true);
	// Fail closed without gadget helper (security W8).
	$obj = (is_string($raw) && function_exists('kloxo_unserialize_deny_gadgets'))
		? kloxo_unserialize_deny_gadgets($raw, ['allowed_classes' => ['Remote', 'lxException', 'lxexception']])
		: false;

	if (!is_object($obj)) {
		throw new lxException('got_error_from_ur_end', '');
	}
	if (isset($obj->exception) && $obj->exception) {
		throw $obj->exception;
	}
	return $obj->ddata;
}

function send_to_some_http_server($raddress, $socket_type, $port, $var, $user = '', $pass = '')
{
	global $gbl, $sgbl, $login, $ghtml;

	print_time('server');

	// Prefer HTTPS (security R2). Cleartext HTTP only for loopback.
	$host = (string) $raddress;
	$port = (int) $port;
	$loop = ($host === '127.0.0.1' || $host === 'localhost' || $host === '::1');
	$scheme = $loop ? 'http' : 'https';
	$url = "{$scheme}://{$host}:{$port}/lbin/remote.php";

	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_POST, true);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $loop ? 0 : 2);
	$fields = 'frm_rmt=' . rawurlencode((string) $var)
		. '&frm_remote_user=' . rawurlencode((string) $user)
		. '&frm_remote_pass=' . rawurlencode((string) $pass);
	curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);

	$totalout = curl_exec($ch);
	dprint(curl_error($ch));
	$totalout = trim((string) $totalout);
	return $totalout;
}

function check_remote_pass($user, $pass)
{
	global $gbl, $sgbl, $login, $ghtml;
	return check_password($pass, $login->password);
}

function lfile($arg)
{
	return lx_redefine_func("file", $arg);
}

function getNthToken($string, $num, $delim = ':')
{
	if (csa($string, $delim)) {
		$_tlist = explode($delim, $string);
		return $_tlist[$num];
	}
	return $string;
}

/**
 * @return void
 * @param unknown
 * @param unknown
 * @desc Recurses a dir tree and execs the '$func' on all the files AND the directories.
 */
function recurse_dir($dir, $func, $arglist = null)
{
	$list = lscandir($dir);
	if (!$list) {
		return;
	}
	foreach ($list as $file) {
		if ($file === "." || $file === "..") {
			continue;
		}
		$path = $dir . "/" . $file;
		if (lis_dir($path)) {
			recurse_dir($path, $func, $arglist);
		}
		/// After a successfuul recursion, you have to call the $func on the directory itself. So $func is called whether $path is both directory OR a file.
		$narglist[] = $path;
		foreach ((array) $arglist as $a) {
			$narglist[] = $a;
		}
		call_user_func_array($func, $narglist);
	}
}

function do_recurse_dir($dir, $func)
{
	$list = lscandir($dir);
	if (!$list) {
		return;
	}
	foreach ($list as $file) {
		if ($file === "." || $file === "..") {
			continue;
		}
		$path = $dir . "/" . $file;
		if (lis_dir($path)) {
			do_recurse_dir($path, $func);
		}
		$func($path);
	}
}

function getFromAny($list, $class, $name)
{
	$v = null;
	foreach ($list as $ob) {
		if (!$ob) {
			continue;
		}
		try {
			$v = $ob->getFromList($class, $name);
			return $v;
		} catch (Throwable $e) {
		}
	}
	return $v;
}

function arrayGetFirstObject($list)
{
	foreach ($list as $k => $v) break;
	return $list[$k];
}

function array_get_object($objectlist, $variable, $value)
{
	foreach ($objectlist as $object)
		if ($object->$variable === $value) {
			return $object;
		}

	return NULL;
}

function getBasicServiceList()
{
	global $gbl, $sgbl, $login, $ghtml;
	$serv[] = $sgbl->__var_programname_web;
	$descr[$sgbl->__var_programname_web] = "Web Server";
	$serv[] = $sgbl->__var_programname_dns;
	$descr[$sgbl->__var_programname_dns] = "Name Server";
	$serv[] = "lxmail";
	$descr['lxmail'] = "Mail Server";
	return array($serv, $descr);
}

function getDbvariable($listvar, $mainvar)
{
	static $var;

	if (!$var) {
	//	$var = unserialize(lfile_get_contents("__path_dbschema"));
		include_once "../file/sql/db_schema.php";
	}

	if (isset($var[$listvar][$mainvar])) {
		return $var[$listvar][$mainvar];
	} else {
		dprint("NO schema for $listvar $mainvar <br> \n");
		return null;
	}

}

function check_file_if_owned_by($file, $user)
{
	if (!lxfile_exists($file)) {
		return true;
	}

	if (csa($user, ":")) {
		$ruser = strtil($user, ":");
	} else {
		$ruser = $user;
	}
	$stat = lxfile_stat($file, false);
	$uid = $stat['uid'];
	$name = os_get_user_from_uid($uid);
	if ($name === $ruser) {
		return true;
	}
	log_log("file_check", "$file not owned by $ruser");
	return false;
}

function critical_change_db_pass()
{
	$c = trim(lfile_get_contents("__path_admin_pass"));
	if ($c == "21232f297a") {
		try {
			change_db_pass();
		} catch (exception $e) {
		}
	}
}

function change_db_pass()
{
	global $gbl, $sgbl, $login, $ghtml;

	$pass = randomString(10);
	$newp = client::createDbPass($pass);
	$user = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__var_program_name))
		? (string) $sgbl->__var_program_name
		: 'kloxo';

	if (!class_exists('KloxoMariadb', false)) {
		$mariadbLib = __DIR__ . '/kloxo_mariadb.php';
		if (is_file($mariadbLib)) {
			include_once $mariadbLib;
		}
	}
	if (!class_exists('KloxoMariadb', false)) {
		throw new lxException($login->getThrow('could_not_change_admin_pass'), '', 'KloxoMariadb missing');
	}

	try {
		$db = KloxoMariadb::connectAdmin();
		$db->setProgramAccountPassword($newp, $user);
	} catch (Throwable $e) {
		log_log('admin_error', 'mysql change password Failed ' . $e->getMessage());
		throw new lxException($login->getThrow('could_not_change_admin_pass'), '', $e->getMessage());
	}

	$return = lfile_put_contents("__path_admin_pass", $newp);

	if (!$return) {
		log_log('admin_error', 'Admin pass change failed writing kloxo.pass');
		throw new lxException($login->getThrow('could_not_change_admin_pass'), '', 'kloxo.pass');
	}
}

function kloxo_split_sql_statements($sql)
{
	$sql = preg_replace('/^\s*--.*$/m', '', $sql);
	$out = array();

	foreach (explode(';', (string)$sql) as $chunk) {
		$stmt = trim($chunk);
		if ($stmt === '') {
			continue;
		}
		if (preg_match('/^(CREATE\s+DATABASE|USE\s+|SET\s+|\/\*!)/i', $stmt)) {
			continue;
		}
		$out[] = $stmt;
	}

	return $out;
}

function kloxo_import_sql_file($path)
{
	global $gbl, $sgbl, $login, $ghtml;

	if (!is_file($path)) {
		print("SQL file missing: {$path}\n");
		return false;
	}

	$sql = (string) file_get_contents($path);
	if ($sgbl->__var_database_type === 'sqlite') {
		if (!class_exists('KloxoSqlite', false)) {
			include_once __DIR__ . '/kloxo_sqlite.php';
		}
		try {
			$pdo = KloxoSqlite::open((string) $sgbl->__var_dbf, false);
			$errors = KloxoSqlite::applyScript($pdo, $sql);
		} catch (Throwable $e) {
			print($e->getMessage() . "\n");
			return false;
		}
		foreach ($errors as $err) {
			print("SQL warning ({$path}): {$err}\n");
		}

		return $errors === array();
	}

	$user = $sgbl->__var_admin_user;
	$db = $sgbl->__var_dbf;
	try {
		$pass = getAdminDbPass();
	} catch (Throwable $e) {
		print($e->getMessage() . "\n");
		return false;
	}
	$mysqli = new mysqli('localhost', $user, $pass, $db);

	if ($mysqli->connect_error) {
		print("Could not connect as {$user} to {$db}: {$mysqli->connect_error}\n");
		return false;
	}

	$ok = true;

	foreach (kloxo_split_sql_statements($sql) as $stmt) {
		if (!$mysqli->query($stmt)) {
			print("SQL warning ({$path}): {$mysqli->error}\n");
			$ok = false;
		}
	}

	return $ok;
}

function create_database()
{
	global $gbl, $sgbl, $login, $ghtml;

	// Synchronous import (the old background mysql import raced create_general
	// / add_admin and left a half-empty schema on Ubuntu). Prefer the panel
	// DB user created by create_mysql_db. The slavedb file is empty on a
	// first install, so do not read a slave DB password here.
	$base = "{$sgbl->__path_program_root}/file/sql/db-structure-base.sql";
	if (!is_file($base)) {
		$base = '../file/sql/db-structure-base.sql';
	}

	return kloxo_import_sql_file($base);
}

function update_database()
{
	global $gbl, $sgbl, $login, $ghtml;

	$upd = "{$sgbl->__path_program_root}/file/sql/db-structure-update.sql";
	if (!is_file($upd)) {
		$upd = '../file/sql/db-structure-update.sql';
	}

	if (!is_file($upd)) {
		return true;
	}

	return kloxo_import_sql_file($upd);
}

function get_default_fields()
{
	$fields = array("nname", "parent_clname", "parent_cmlist");
	return $fields;
}

function create_table_with_drop($tbl_name, $list)
{
	global $gbl, $sgbl, $login, $ghtml;
	// Identifier allow-list (security TT1 / VV5 / WW5 / XX5 / YY5 / ZZ5 / AAA5 / BBB5 / CCC5 / DDD5 / EEE5 / FFF5 / GGG5 / HHH5 / III5 / JJJ5 / KKK5 / LLL5 / MMM5 / NNN5).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident((string) $tbl_name)) {
		return;
	}
	$__db = new Sqlite(null, 'sqlite');
	$__db->rawQuery("drop table {$tbl_name}");
	create_table($__db, $tbl_name, $list);
}

function create_table($__db, $tbl_name, $list)
{
	global $gbl, $sgbl, $login, $ghtml;
	// Identifier allow-list (security TT1).
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident((string) $tbl_name) || !is_array($list)) {
		return;
	}
	$__db = new Sqlite(null, 'sqlite');

	// For mssql you can talk of primary key initially itself nad not wait till the end of the fields.
	if ($sgbl->__var_database_type === 'mysql') {
		$primary_key = "not null";
	} else {
		$primary_key = "PRIMARY KEY";
	}

	foreach ($list as &$__tl) {
		$col = (string) $__tl;
		if (!kloxo_sql_ident($col)) {
			$__tl = null;
			continue;
		}
		if (csb($col, "nname")) {
			$__tl = "$col varchar(255) $primary_key";
		} else if (csb($col, "ser_")) {
			$__tl = "$col longtext";
		} else if (csb($col, "coma_")) {
			$__tl = "$col text";
		} else if (csb($col, "text_")) {
			$__tl = "$col longtext";
		} else if (csb($col, "parent_cmlist")) {
			$__tl = "$col text";
		} else {
			// Why this madness... How can the general type be varchar. What will happen to all the text messages?
			$__tl = "$col varchar(255)";
		}
	}
	unset($__tl);
	$list = array_values(array_filter($list, static function ($v) {
		return is_string($v) && $v !== '';
	}));
	if ($list === array()) {
		return;
	}

	if ($sgbl->__var_database_type === 'mysql') {
		mysql_do_create_table($__db, $tbl_name, $list);
	} else {
		sqlite_do_create_table($__db, $tbl_name, $list);
	}
}

function sqlite_do_create_table($__db, $tbl_name, $fields)
{
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident((string) $tbl_name)) {
		return;
	}
	$fields = implode(', ', $fields);

	$query = "create table {$tbl_name} ({$fields});";
	print("Creating table $tbl_name....\n");
	$ret = $__db->rawQuery($query);

	$query = "insert into {$tbl_name} (nname) values ('__dummy__dummy__')";
	$__db->rawQuery($query);
}

function mysql_do_create_table($__db, $tbl_name, $fields)
{
	if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident((string) $tbl_name)) {
		return;
	}
	$fields = implode(', ', $fields);
	$query = "create table {$tbl_name} ({$fields}, primary key (nname (255)));";
	print("Creating table $tbl_name....\n");
	$ret = $__db->rawQuery($query);

	if (!$ret) {
		//print("\nerror: " . mysql_error() . "\n\n");
	}

	$query = "create index parent_clname_{$tbl_name} on {$tbl_name} (parent_clname (255));";
	$__db->rawQuery($query);
}

// string_main();

function getQuotaListForClass($stuff, $res = null)
{
	if (is_object($stuff)) {
		$ob = $stuff;
	} else {
		$class = $stuff;
		$name = '__dummy__dummy__';
		$ob = new $class(null, null, $name);
		if (is_array($res)) {
			if (isset($res['cttype']) && $res['cttype'] !== '') {
				$ob->cttype = $res['cttype'];
			}
			if (isset($res['nname']) && $res['nname'] !== '') {
				$ob->nname = $res['nname'];
			}
		}
		$ob->priv = new Priv(null, null, $name);
		$ob->priv->__parent_o = $ob;
	}
	try {
		$list = $ob->getQuotaVariableList();
	} catch (Throwable $e) {
		$list = array();
	}
	return kloxo_limit_form_list(is_array($list) ? $list : array());
}

function lx_xdebug_break()
{
	if (function_exists('xdebug_break')) {
		xdebug_break();
	}
}

function remove_extra_slash($file)
{
	return preg_replace("/\/+/", "/", $file);
}

function if_demo_throw_exception($where = null)
{
	global $gbl, $sgbl, $login, $ghtml;
	
	if (!$where) {
		$where = $login->nname;
	}

	if ($sgbl->dbg < 0) {
		$where = null;
	}

	if (if_demo()) {
		throw new lxException($login->getThrow("not_allowed_in_demo_version"), '', $where);
	}
}

function get_package_version($name)
{
	return '';
}

function getClassFromName($cgi_clientname)
{
	$classname = "client";
	$name = (string) $cgi_clientname;

	if (csa($name, "@")) {
		$classname = "mailaccount";
	} elseif (cse($name, ".vps") || cse($name, ".vm")) {
		$classname = "vps";
	} elseif (cse($name, ".aux")) {
		$classname = "auxiliary";
	}

	return $classname;
}

function kloxo_auxiliary_may_delete($login = null): bool
{
	if ($login === null) {
		global $login;
	}
	if (!is_object($login) || !method_exists($login, 'isAuxiliary')) {
		return true;
	}
	if (method_exists($login, 'canAuxiliaryDelete')) {
		return $login->canAuxiliaryDelete();
	}
	if (!$login->isAuxiliary()) {
		return true;
	}
	$aux = isset($login->__auxiliary_object) ? $login->__auxiliary_object : null;

	return is_object($aux) && method_exists($aux, 'isOn') && $aux->isOn('delete_flag');
}

function kloxo_assert_auxiliary_may_delete(): void
{
	global $login;

	if (kloxo_auxiliary_may_delete($login)) {
		return;
	}
	$msg = is_object($login) && method_exists($login, 'getThrow')
		? $login->getThrow('auxiliary_does_not_have_delete_privilege')
		: 'auxiliary_does_not_have_delete_privilege';
	throw new lxException($msg);
}

function kloxo_filter_auxiliary_delete_blist($blist)
{
	if (kloxo_auxiliary_may_delete()) {
		return $blist;
	}
	$out = array();
	foreach ((array) $blist as $b) {
		$url = is_array($b) ? (isset($b[0]) ? $b[0] : '') : $b;
		if (is_string($url) && strpos($url, 'a=delete') !== false) {
			continue;
		}
		$out[] = $b;
	}

	return $out;
}
