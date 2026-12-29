<?php

include_once dirname(__FILE__) . '/remote_auth_gate.php';

/**
 * True for panel → kloxo-backend on this host (null/empty/"localhost"/loopback).
 * Used so Backup/Restore never hit the slave_upgrading version gate.
 */
function kloxo_remote_is_localhost($machine): bool
{
	if ($machine === null) {
		return true;
	}
	if (!is_string($machine)) {
		return false;
	}
	$m = strtolower(trim($machine));
	if ($m === '' || $m === 'localhost' || $m === '127.0.0.1' || $m === '::1') {
		return true;
	}

	return function_exists('isLocalhost') && isLocalhost($machine);
}

function do_remote($rmt)
{
	if ($rmt->action === 'set') {
		$robject = $rmt->robject;

		if (is_array($robject->subaction)) {
			$sub = implode(",", $robject->subaction);
		} else {
			$sub = $robject->subaction;
		}

		log_message("Remote Object: {$robject->get__table()}:{$robject->nname}:{$robject->dbaction}:$sub\n");
		$driver = get_class($robject->driverApp);
		dprint("Remote Object: {$robject->get__table()}:$driver:{$robject->nname}:{$robject->dbaction}:$sub\n");
	} else {
		if (is_array($rmt->func)) {
			$f = implode("::", $rmt->func);
		} else {
			$f = $rmt->func;
		}

		dprint("Get Action: $f\n");
	}

//	dprintr($rmt);

	$res = check_for_remote($rmt);
	dprint("\nDone....\n-------------\n");
	$res->message = "none";

//	dprintr($res);
	return $res;
}


function update_from_master($rmt)
{
	global $gbl, $sgbl, $login, $ghtml;

	$ver = $rmt->version;
//	lxfile_rm("lib/gbl.php");
//	lxshell_return("cvs", "up");
	if (!lx_core_lock_check_only('update.php')) {
		// argv PHP path + validated version (security JJ2).
		$php = (string) $sgbl->__path_php_path;
		$ver = (string) $ver;
		if ($php === '' || str_contains($php, chr(0))
			|| preg_match('/^[A-Za-z0-9._+-]+$/', $ver) !== 1) {
			return;
		}
		exec_with_all_closed(array($php, '../bin/update.php', "--till-version={$ver}"));
	}

}

function do_do_the_action($rmt)
{
	global $gbl, $sgbl, $login, $ghtml;

	return do_local_action($rmt);

	// This code never gets executed
	if ($rmt->action == "set" || $rmt->action == 'get') {
		if (isLocalhost($rmt->slaveserver)) {
		} else {
		//	return rl_exec(null, $rmt->slaveserver, $rmt);
		}
	} else {
		if ($rmt->action == 'dowas') {
			$object = $rmt->robject;
			$object->__masterserver = null;
			dprint("in dowas\n");

			return $object->doWas();
		}
	}
}

function do_the_action($rmt, $res)
{
	try {
		$ddata = do_do_the_action($rmt);
	//	fprint("in do the action");
	//	fprint($ddata);
		$res->ddata = $ddata;
	} catch (Throwable $e) {
		if ($e instanceof lxexception) {
			$res->exception = $e;
		} else {
			$code = null;

			if ($e instanceof com_exception) {
				$code = $e->getCode();
				dprint($e->getCode() . "\n");
			}

			dprint($e->getMessage());
			dprint($e->getTraceAsString());

			$msg = trim($e->getMessage());
			$res->exception = new lxException($msg !== '' ? $msg : 'backend_action_failed', $code);
		}

		$res->ddata = null;
	}

	return $res;
}

function check_for_remote($rmt)
{
	global $gbl, $sgbl, $login, $ghtml;

	$res = new Remote();
	$res->exception = null;

	// Never trust $rmt->authenticated alone (HTTP remote_main / forged payloads).
	// Always verify the password against the admin/slave secret.
	$pass = (isset($rmt->password) && is_string($rmt->password)) ? $rmt->password : '';
	$user = (isset($rmt->remote_login) && is_string($rmt->remote_login)) ? $rmt->remote_login : 'slave';
	$ok = false;
	if ($pass !== '' && function_exists('kloxo_remote_verify_network_pass')) {
		$ok = kloxo_remote_verify_network_pass($user, $pass);
	}
	if (!$ok && $pass !== '' && function_exists('getAdminDbPass')) {
		try {
			$admin = getAdminDbPass();
			$ok = is_string($admin) && $admin !== '' && (
				(function_exists('kloxo_remote_hash_equals') && kloxo_remote_hash_equals(trim($admin), $pass))
				|| $pass === $admin
				|| (function_exists('check_password') && check_password($pass, $admin))
			);
		} catch (Throwable $e) {
			$ok = false;
		}
	}
	if (!$ok) {
		log_message("Failed remote access to " . (isset($rmt->remote_login) ? $rmt->remote_login : '') .
			" from " . (isset($rmt->machine) ? $rmt->machine : ''));
		$res->exception = new lxException("login_failed", isset($rmt->machine) ? $rmt->machine : '');

		return $res;
	}

	// Password-verified local-style calls skip the slave version gate below
	// only when the target is this host (see localhostCall).
	$local = !empty($rmt->authenticated) ? false : true;

	if (!$local) {
		log_message("Successful Access access to $rmt->remote_login from $rmt->machine");
	}

	$machine = (isset($rmt->machine) && is_string($rmt->machine)) ? $rmt->machine : '';
	// C1 always authenticates localhost envelopes, so $local is false for
	// panel → kloxo-backend. Version skew after upcp used to hit the slave
	// upgrade gate (slave_upgrading_please_try_after_a_few_minutes) and
	// blocked Backup / Restore / Fail2Ban / UFW. Localhost shares one tree:
	// skip that gate and run the action. (upcp try-restarts kloxo-backend.)
	$localhostCall = $local
		|| (function_exists('kloxo_remote_is_localhost') && kloxo_remote_is_localhost($machine))
		|| (function_exists('isLocalhost') && isLocalhost($machine));
	if ($localhostCall) {
		if ($local) {
			$memCmp = version_cmp($rmt->version, (string) $sgbl->__ver_major_minor_release);
			if ($memCmp > 0) {
				$res->exception = new lxException("backend_server_restarting", $machine);
				os_restart_program();

				return $res;
			}
		}
		do_the_action($rmt, $res);
		$res->state = 'success';

		return $res;
	}

	if (function_exists('kloxo_refresh_sgbl_version')) {
		kloxo_refresh_sgbl_version();
	}
	$vercmp = version_cmp($rmt->version, $sgbl->__ver_major_minor_release);

//	dprintr($rmt);

	if ($vercmp < 0) {
		$res->state = 'version_greater';
		print("Version Greater <br> \n");
		$res->exception = new lxException("slave_version_higher._please_update_master_to_the_latest_version", $rmt->machine);

		return $res;
	}

	if ($vercmp > 0) {
		update_from_master($rmt);
	//	$res->state = 'upgrade';
		$res->exception = new lxException("slave_upgrading_please_try_after_a_few_minutes", 'machine', $rmt->machine);
		print("Version Lesser <br> \n");

		return $res;
	}

	do_the_action($rmt, $res);

	$res->state = 'success';

	return $res;
}


function do_remote_exec($machine, $rmt, $cmdtype, $nname, $dbaction)
{
	global $gbl, $sgbl, $login, $ghtml;

	if (!isset($rmt)) {
		$rmt = new Remote();
	}

	$remotechar = $sgbl->__var_remote_char;

	if ($login && $login->isSuperClient()) {
		$table = 'node';
		$class = 'admin';
	} else {
		$table = 'pserver';
		$class = 'slave';
	}

	if (!isLocalhost($machine)) {

		$var = $table . "_password";

		if (isset($gbl->$var) && $gbl->$var) {
			$password = $gbl->$var;
		} else {
			if (!is_string($machine) || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $machine)
				|| !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
				throw new lxException($login->getThrow("machine_does_not_exist_in_db"), '', $machine);
			}
			$ssm = new Sqlite(null, $table);
			$res = $ssm->getRows('nname', $machine);

			if ($res && isset($res[0]['realpass'])) {
				$password = $res[0]['realpass'];
			} else {
				throw new lxException($login->getThrow("machine_does_not_exist_in_db"), '', $machine);
			}
		}
	} else {
		try {
			$password = getAdminDbPass();
		} catch (Throwable $e) {
			throw kloxo_admin_db_pass_exception($e);
		}
		$machine = 'localhost';
	}

	$port = $sgbl->__var_prog_port;

	$rmt->version = $sgbl->__ver_major_minor_release;

	$rmt->machine = $machine;
	$rmt->remote_login = $class;
	$rmt->password = $password;
	$rmt->master_c = getOneIPForLocalhost($machine);

	$var = base64_encode(serialize($rmt));

	// Always send credentials in the envelope. The old localhost path sent a
	// naked serialized object and process_server_input unserialized it before
	// any password check (audit C1).
	$user = base64_encode('slave');
	$pass = base64_encode($rmt->password);
	$var = $remotechar . "\n" . $user . "\n" . $pass . "\n" . $var;

	$totalout = send_to_some_server($machine, $var);

	// Fail closed without gadget helper (security X5).
	$res = function_exists('kloxo_b64_unserialize')
		? kloxo_b64_unserialize((string) $totalout)
		: false;

	if (!$res || !is_object($res)) {
		exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
		throw new lxException($login->getThrow('could_not_connect_to_server'), '', $machine);
	}

//	dprint($res->message);

	if ($res->exception) {
		throw $res->exception;
	}

//	dprint($res->message);

//	print_time('server', "remote $raddress: $size KB", 2);

	// We have only return values. The output of the command is discarded.
	// This leads to tremendous savings of bandwidth; makes the communication almost one way.
	// If you want to get the output, you have to use the lxshell_output function and give your command as the argument.
	// This function changes the output as a return value which is then returned back.
	// The whole concept is about function execution, and returning the ret value of the function.

	$err = $res ? 3 : 2;

	dprint("Remote: $machine, $cmdtype, $nname, $dbaction\n", $err);

	if (!$res) {
		dprint("Got Error:$res\n", $err);
	//	$ser = base64_decode($res);
	//	dprint($ser);
	} else {
		dprint("\nMessage: " . $res->message . "\n", $err);
	}

	dprint("\n", $err);

	if (!$res) {
		dprint("Warning\n");
	}

	if ($res->__this_warning) {
		$gbl->__this_warning = $res->__this_warning;
	}

	return $res;
}

/**
 * Turn a local-action failure into lxException so the UI shows the real
 * reason. A RuntimeException used to be reported as "Could not connect to
 * server [localhost]".
 */
function kloxo_rethrow_local_action($e, $machine)
{
	global $login;

	if ($e instanceof lxException) {
		throw $e;
	}
	$msg = trim((string) $e->getMessage());
	if ($msg === '') {
		$msg = (is_object($login) && method_exists($login, 'getThrow'))
			? $login->getThrow('could_not_connect_to_server')
			: 'Could not connect to server';
	}
	if (function_exists('log_log')) {
		log_log('error', 'do_local_action: ' . $msg);
	}
	throw new lxException($msg, '', $machine);
}

/**
 * @return void
 * @param
 * @param
 * @desc Remote takes two type of command. When called as "get", it executes a given function in the The other machine and returns the return value.  When called as "set", it clones the third argument (an lxclass object), clears all the children And sends the object to the other end, where the 'dosynctosystem' method in the object Is executed.
 */
function remote_exec($machine, $cmd)
{
	global $gbl, $sgbl, $login, $ghtml;

	$version = $sgbl->__ver_major_minor_release;

	if (isLocalhost($machine) && is_secondary_master()) {
		throw new lxException($login->getThrow('on_secondary_master'), '', $machine);
	}

	$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 0;
	// Root (kloxo-backend) always runs in-process. Panel PHP-FPM is lxlabs:
	// File Manager and other privileged work go to loopback 7776, then fall
	// back to in-process so a down backend cannot blank the page.
	if (isLocalhost($machine) && $euid === 0) {
		try {
			return do_local_action($cmd);
		} catch (lxException $e) {
			throw $e;
		} catch (Throwable $e) {
			kloxo_rethrow_local_action($e, $machine);
		}
	}

	if ($cmd->action === "set" || $cmd->action === 'dowas') {
		$cmdtype = get_class($cmd->robject);
		$robject = $cmd->robject;
		$nname = $robject->nname;
		$dbaction = $robject->dbaction;
	} else {
		if ($cmd->action === 'get') {
			$cmdtype = $cmd->func;
			if (is_array($cmdtype)) {
				$cmdtype = implode("::", $cmdtype);
			}
			$nname = "";
			$dbaction = "";
		} else {
			$cmdtype = null;
			$nname = "";
			$dbaction = "";
		}
	}

	print_time('remote_exec');

	try {
		$rmt = do_remote_exec($machine, $cmd, $cmdtype, $nname, $dbaction);
	} catch (Throwable $e) {
		// File Manager and similar still fall back in-process so a down
		// backend cannot blank the page. Privileged work sets
		// no_local_fallback. Never fall back action=set as the panel user
		// (security S10) — that would sync as lxlabs instead of root.
		// action=get: refuse privileged callables as panel user (security T5).
		$canFallback = isLocalhost($machine)
			&& empty($cmd->no_local_fallback)
			&& !(isset($cmd->action) && $cmd->action === 'set')
			&& (!(isset($cmd->action) && $cmd->action === 'get')
				|| !function_exists('kloxo_localhost_get_fallback_allowed')
				|| kloxo_localhost_get_fallback_allowed($cmd->func ?? null));
		if ($canFallback) {
			log_log("error", "localhost backend: " . $e->getMessage());
			try {
				return do_local_action($cmd);
			} catch (lxException $le) {
				throw $le;
			} catch (Throwable $le) {
				kloxo_rethrow_local_action($le, $machine);
			}
		}
		throw $e;
	}
	$class = 'get_action';
	$subaction = "get";

	if ($cmd->action === 'set') {
		$class = $cmd->robject->get__table();
		$subaction = $cmd->robject->subaction;
	}

	print_time('remote_exec', "Remote Exec: $machine, type: $cmdtype, class: $class, name: " .
		"$nname, action: $dbaction, subaction: $subaction\n\n");

	if (!$rmt) {
		return null;
	}

	if ($rmt->exception) {
		$rmt->exception->syncserver = $machine;
		throw $rmt->exception;
	}

	return $rmt->ddata;
}

function get_from_master($variable)
{
	return send_to_master($variable);
}

function send_to_master($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	if ($sgbl->is_this_master()) {
		return master_get_data($object);
	}

	$res = new Remote();
	$res->var = $object;
	$payload = base64_encode(serialize($res));
	$rmt = lfile_get_unserialize("__path_slave_db");
	$raddress = is_object($rmt) && isset($rmt->master_c) ? $rmt->master_c : '';
	$password = (is_object($rmt) && isset($rmt->password) && is_string($rmt->password))
		? $rmt->password
		: '';
	$remotechar = $sgbl->__var_remote_char;
	$user = base64_encode('slave');
	$pass = base64_encode($password);
	// Auth envelope before the serialized payload (same shape as do_remote_exec).
	$var = "__master::" . $remotechar . "\n" . $user . "\n" . $pass . "\n" . $payload;
	$out = send_to_some_stream_server("cmd", null, $raddress, $var, null);
	// Fail closed without gadget helper (security X5).
	$rmt = function_exists('kloxo_b64_unserialize')
		? kloxo_b64_unserialize((string) $out)
		: false;
	if (!is_object($rmt)) {
		return null;
	}

	return $rmt->ddata;
}


function send_to_some_server($raddress, $var)
{
	return send_to_some_stream_server("cmd", null, $raddress, $var, null);
}

function recall_send_to_some_stream_server($type, $size, $raddress, $var)
{
	send_to_some_stream_server($type, $size, $raddress, $var, $fd, true);
}

function send_to_some_stream_server($type, $size, $raddress, $var, $fd, $reexec = null)
{
	global $gbl, $sgbl, $login, $ghtml;

	$exitchar = $sgbl->__var_exit_char;
	$remotechar = $sgbl->__var_remote_char;
	$con = $sgbl->__var_connection_type;

	if ($raddress === "localhost") {
		$con = "tcp";
		$port = $sgbl->__var_local_port;
	} else {
		$con = "ssl";
		$port = $sgbl->__var_remote_port;
	}

	print_time('server');

	print_time('serverstart');
	$rraddress = $raddress;

	if (isLocalhost($raddress)) {
		$rraddress = "127.0.0.1";
	}

	// Connect/read timeouts: the old values (3e10s connect, 86400s read) left
	// the busy modal up for ages when kloxo-backend was slow or wedged.
	$timeouts = function_exists('kloxo_backend_io_timeouts')
		? kloxo_backend_io_timeouts((string) $raddress)
		: array(3, 60);
	$connectTimeout = (int) ($timeouts[0] ?? 3);
	$readTimeout = (int) ($timeouts[1] ?? 60);
	if ($connectTimeout < 1) {
		$connectTimeout = 3;
	}
	if ($readTimeout < 5) {
		$readTimeout = 60;
	}

	if ($raddress === "localhost") {
		$socket = stream_socket_client("{$con}://{$rraddress}:{$port}", $errno, $errstr, $connectTimeout);
		if ($socket <= 0) {
			usleep(250000);
			$socket = stream_socket_client("{$con}://{$rraddress}:{$port}", $errno, $errstr, $connectTimeout);
		}
	} else {
		// Per-install self-signed keys: verify the cert exists, allow self-signed
		// (mutual TLS / pinned CA not built yet). Better than verify_peer off (N9).
		// For raw-IP slaves, use pserver.realhostname as peer_name when set (W5).
		$peerHost = function_exists('kloxo_slave_tls_peer_name')
			? kloxo_slave_tls_peer_name((string) $raddress, (string) $rraddress)
			: ((string) (filter_var($rraddress, FILTER_VALIDATE_IP) ? '' : $raddress));
		$peerName = $peerHost !== '' && filter_var($peerHost, FILTER_VALIDATE_IP) === false;
		$opts = array(
			$con => array(
				'allow_self_signed' => true,
				'verify_peer' => true,
				'verify_peer_name' => $peerName,
				'peer_name' => $peerName ? $peerHost : '',
			)
		);

		$ctx = stream_context_create($opts);

		$socket = stream_socket_client("{$con}://{$rraddress}:{$port}", $errno, $errstr, $connectTimeout, STREAM_CLIENT_CONNECT, $ctx);
	}

//	$socket =  fsockopen("$con://$raddress", $port);
	print_time('serverstart', "Fsockopen");

	if ($socket <= 0) {
		if ($raddress === 'localhost' && !$sgbl->isDebug()) {
		//	lxshell_background("/usr/sbin/lxrestart", $sgbl->__var_program_name);

			exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
			usleep(400000);
			$socket = @stream_socket_client("{$con}://{$rraddress}:{$port}", $errno, $errstr, $connectTimeout);
		}
		if ($socket <= 0) {
			$msg = is_object($login) ? $login->getThrow('no_socket_connect_to_server') : 'no_socket_connect_to_server';
			throw new lxException($msg, '', $raddress);
		}
	}

	@stream_set_timeout($socket, $readTimeout);

	$in = $var;
	fwrite($socket, $in);
	$in = "\n";
	fwrite($socket, $in);
	$in = $exitchar;
	fwrite($socket, $in);
	$in = "\n";
	fwrite($socket, $in);

	$totalout = null;
	$totalsize = 0;

	while (true) {
		$out = fgets($socket, 8092);

		if (!$out) {
			$meta = @stream_get_meta_data($socket);
			if (is_array($meta) && !empty($meta['timed_out'])) {
				fclose($socket);
				$msg = is_object($login) ? $login->getThrow('no_socket_connect_to_server') : 'no_socket_connect_to_server';
				throw new lxException(
					$msg,
					'',
					$raddress . " (backend timed out after {$readTimeout}s)"
				);
			}
			if (!$totalout) {
				dprint("Got Nothing\n");
			}

			break;
		}

		if ($type === 'fileprint' || $type === 'file') {
			// The stream comes with a first and last character appended to it.
			if ($totalsize === 0 && $out[0] === 'f') {
				log_log("servfile", "Got failure from the servfile $out");

				break;
			}

			if ($totalsize === 0) {
				$out = substr($out, 1);
			}

			$totalsize += strlen($out);

			if ($totalsize >= $size + 1) {
				$out = substr($out, 0, strlen($out) - 1);
			}

			print_or_write($fd, $out);

			if ($totalsize >= $size + 1) {
				break;
			}
		} else {
		//	$out = trim($out);
			$totalout .= $out;

			if (csa($totalout, $exitchar)) {
				break;
			}
		}
	}
	fclose($socket);

	if ($type === 'file' || $type === 'fileprint') {
		return $totalsize;
	}

	if (!$totalout) {
		return null;
	}

	dprint("Got this much: " . strlen($totalout) . "\n\n");

//	dprint($totalout);

	$totalout = trim($totalout);
	// Drop the protocol end marker so callers decode pure base64.
	if (is_string($exitchar) && $exitchar !== '' && csa($totalout, $exitchar)) {
		$totalout = trim(str_replace($exitchar, '', $totalout));
	}
	$size = round(strlen($totalout) / 1024, 4);

//	dprint($totalout);
//	$ee = unserialize(base64_decode($totalout));

	return $totalout;

}

/**
 * TLS 7779: loopback on a master; all interfaces on a slave so the master
 * panel can reach this host. Plaintext 7776 stays on 127.0.0.1.
 */
function kloxo_ssl_listen_address()
{
	global $gbl, $sgbl;

	$slave = false;
	if (is_object($gbl) && !empty($gbl->is_slave)) {
		$slave = true;
	} elseif (is_object($sgbl) && method_exists($sgbl, 'is_this_slave') && $sgbl->is_this_slave()) {
		$slave = true;
	}

	return $slave ? '0.0.0.0' : '127.0.0.1';
}

function createSslStream()
{
	global $gbl, $sgbl, $login, $ghtml;

	$pem = "{$sgbl->__path_program_root}/file/ssl/default.pem";
	if (!is_file($pem)) {
		die("TLS material missing ($pem). Run generate-tls-keys.\n");
	}

	$crypto = 0;
	if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_SERVER')) {
		$crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_SERVER;
	}
	if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_SERVER')) {
		$crypto |= STREAM_CRYPTO_METHOD_TLSv1_3_SERVER;
	}

	// security X6: this is the *server* TLS listener for kloxo-backend.
	// Client identity is the auth envelope (password), not a TLS CN; do not
	// require or pin a client certificate hostname here. Outbound slave
	// peer_name pinning is kloxo_slave_tls_peer_name() (W5).
	$opts = array(
		'ssl' => array(
			'local_cert' => $pem,
			'verify_peer' => false,
			'verify_peer_name' => false,
			'allow_self_signed' => true,
		),
	);
	if ($crypto) {
		$opts['ssl']['crypto_method'] = $crypto;
	}
	$ctx = stream_context_create($opts);
	$host = kloxo_ssl_listen_address();
	$sockr = stream_socket_server("ssl://{$host}:{$sgbl->__var_remote_port}", $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $ctx);

	if (!$sockr) {
		die("Could not bind Remote address on {$host}: {$errstr}\n");
	}

	return $sockr;
}

function createLocalStream()
{
	global $gbl, $sgbl, $login, $ghtml;
	$sockl = stream_socket_server("tcp://127.0.0.1:{$sgbl->__var_local_port}");

//	stream_set_timeout($sockl, 30000000);

	if (!$sockl) {
		die("Could not local bind address\n");
	}

	return $sockl;
}

function do_ssl()
{
	global $gbl, $sgbl, $login, $ghtml;

	$uid = posix_getpwnam("lxlabs");

	if (!$uid) {
		print("No lxlabs User... Cannot run Slave...\n");

		exit;
	}

	posix_setuid($uid['uid']);
	$sockr = createSslStream();

	do_socket(array($sockr), "process_nonlocal_input");
}

function do_local()
{
	global $gbl, $sgbl, $login, $ghtml;

	$sockl = createLocalStream();
	do_socket(array($sockl), "process_server_input");
}

function some_server()
{
/*
	 $pid = myPcntl_fork();

	 if (!$pid) {
		 do_ssl();
	 } else {
		 do_local();
	 }
*/
	$sockr = createSslStream();
	$sockl = createLocalStream();

	do_socket(array($sockr, $sockl), "process_server_input");
}

function do_socket($socklist, $processfunc)
{
	global $gbl, $sgbl, $login, $ghtml;

	$client = null;
	$i = 0;

	while (true) {
		$read = null;

		foreach ($socklist as $sock) {
			$read[] = $sock;
		}

		$writea = null;
		$excpta = null;

		// Set up a blocking call to stream_select()
		$ready = stream_select($read, $writea, $excpta, 30);

		// Server stuff must be executed not merely when it is timed out. But always.
		if (os_isSelfSystemUser()) {
			do_server_stuff();
		}
		if ($ready === 0) {
			myPcntl_reaper();

			continue;
		}
		myPcntl_reaper();

		// This means that sock - which is our main master socket -
		// is ready for reading, which in turn signifies that a NEW connection has arrived.
		// The other members of the read array
		foreach ($socklist as $sock) {
			if (in_array($sock, $read)) {
			//	dprintr($sock);
				$pid = pcntl_fork();

				if ($pid === 0) {
					$childsock = stream_socket_accept($sock);
					if (!$childsock) {
						exit;
					}
					stream_set_timeout($childsock, 30000000);
					foreach ($socklist as $msock) {
						fclose($msock);
					}
					process_single_command($childsock, $processfunc);

					exit;
				} else {
					usleep(100 * 1000);
				//	fclose($c);

					// Parent...
				}
			}
		}
	} // end while

	// Close the master sockets
	fclose($sock);
}

function process_single_command($mchildsock, $processfunc)
{
	global $gbl, $sgbl, $login, $ghtml;

	$exitchar = $sgbl->__var_exit_char;

	$total = null;

	while (true) {
		$input = fgets($mchildsock, 10);

		if ($input == null) {
		//	fclose($mchildsock);

			break;
		}

	//	dprintr($input . "\n");

		$total .= $input;

		if (csa($total, $exitchar)) {
			if (csa($total, "__file::")) {
				$ret = file_server($mchildsock, $total);
			} else {
				if (csa($total, "__master::")) {
					$out = process_in_master($total);
					fwrite($mchildsock, $out);
					fwrite($mchildsock, "\n");
					fwrite($mchildsock, $exitchar);
					fwrite($mchildsock, "\n");
					$ret = true;
				} else {
					$out = $processfunc($total);
					fwrite($mchildsock, $out);
					fwrite($mchildsock, "\n");
					fwrite($mchildsock, $exitchar);
					fwrite($mchildsock, "\n");
					$ret = true;
				}
			}

			// dummy read but only if there was something written to the socket.
			if ($ret) {
				stream_set_timeout($mchildsock, 15);
				fgets($mchildsock, 200);
			}

		//	fclose($mchildsock);

			break;
		}
	}
}

function process_nonlocal_input($total)
{
	return send_to_some_server("localhost", $total);
}

function save_slave_name($o)
{
	if (!lxfile_exists("__path_slave_db")) {
		return;
	}

	$rmt = lfile_get_unserialize("__path_slave_db");

	if (($o->machine && $rmt->myname !== $o->machine) || ($o->master_c && $rmt->master_c !== $o->master_c)) {
		dprint("Saving slave info..\n");
		$rmt->myname = $o->machine;
		$rmt->master_c = $o->master_c;
		lfile_put_serialize("__path_slave_db", $rmt);
	}
}

function process_in_master($total)
{
	global $gbl, $sgbl, $login, $ghtml;

	$remotechar = $sgbl->__var_remote_char;

	$total = strfrom($total, "__master::");
	$env = kloxo_remote_parse_envelope($total, $remotechar);
	if (empty($env['ok'])) {
		return process_server_auth_fail(isset($env['reason']) ? $env['reason'] : 'authentication_required');
	}
	if (!kloxo_remote_verify_network_pass($env['user'], $env['pass'])) {
		return process_server_auth_fail('remote_authentication_failed');
	}

	$payloadRaw = base64_decode($env['payload_b64'], true);
	// Fail closed without gadget helper (security Y2).
	$rmt = (is_string($payloadRaw) && function_exists('kloxo_unserialize_deny_gadgets'))
		? kloxo_unserialize_deny_gadgets($payloadRaw)
		: false;
	$res = new Remote();
	$res->message = "Master info";
	$res->exception = null;
	if (!is_object($rmt) || !isset($rmt->var)) {
		$res->ddata = null;
		$res->exception = new lxException('got_error_from_ur_end', '');

		return base64_encode(serialize($res));
	}
	$vv = master_get_data($rmt->var);
	$res->ddata = $vv;
	$out = base64_encode(serialize($res));

	return $out;

}

function master_get_data($rmt)
{
	dprint("Got master request for {$rmt->cmd}\n");

	if ($rmt->cmd === 'sendemail') {
		callInChild("send_mail_to_admin", array($rmt->subject, $rmt->message));
	}
}

function do_master_get_data($var)
{
	switch ($var) {
		case "contactemail":
			$sq = new Sqlite(null, 'client', true);
			$vv = $sq->getRowsWhere("nname = 'admin'", array("contactemail"));
			return $vv[0]['contactemail'];
	}

	return null;
}

function process_server_auth_fail($reason)
{
	$res = new Remote();
	$res->message = "Remote Authentication failed";
	$res->exception = new lxException($reason, '');
	$res->ddata = null;

	return base64_encode(serialize($res));
}

function process_server_input($total)
{
	global $gbl, $sgbl, $login, $ghtml;

	$remotechar = $sgbl->__var_remote_char;

	$env = kloxo_remote_parse_envelope($total, $remotechar);
	if (empty($env['ok'])) {
		return process_server_auth_fail($env['reason']);
	}

	if (is_object($login)) {
		reload_slave_password();
	}

	if (!kloxo_remote_verify_network_pass($env['user'], $env['pass'])) {
		return process_server_auth_fail('remote_authentication_failed');
	}

	$payloadRaw = base64_decode($env['payload_b64'], true);
	// Fail closed without gadget helper (security Y2).
	$rmt = (is_string($payloadRaw) && function_exists('kloxo_unserialize_deny_gadgets'))
		? kloxo_unserialize_deny_gadgets($payloadRaw)
		: false;
	if ($rmt) {
		$rmt->authenticated = true;
		save_slave_name($rmt);
		try {
			$res = do_remote($rmt);
		} catch (Throwable $e) {
			$res = new Remote();
			$res->message = $e->getMessage();
			$res->exception = ($e instanceof lxException)
				? $e
				: new lxException(trim($e->getMessage()) !== '' ? $e->getMessage() : 'backend_action_failed', '');
			$res->ddata = null;
		}
	} else {
		$res = new Remote();
		$res->message = "Got Error From Your End";
		// Payload failed the panel class allow-list (or was empty). Log the
		// rejected class names so Add Domain is not a blind toast.
		if (is_string($payloadRaw) && $payloadRaw !== ''
			&& function_exists('log_log')
			&& preg_match_all('/O:\\d+:"([^"]+)"/', $payloadRaw, $cm)) {
			$rej = array();
			foreach (array_unique($cm[1]) as $cn) {
				if (!function_exists('kloxo_unserialize_panel_class_ok')
					|| !kloxo_unserialize_panel_class_ok($cn)) {
					$rej[] = $cn;
				}
			}
			if ($rej !== array()) {
				log_log('error', 'backend sync payload rejected classes: ' . implode(',', $rej));
			} else {
				log_log('error', 'backend sync payload unserialize failed (no rejected class names)');
			}
		}
		$res->exception = new lxException("got_error_from_ur_end", '');
		$res->ddata = null;
	}

	$res->__this_warning = null;

	if ($gbl->__this_warning) {
		$res->__this_warning = $gbl->__this_warning;
	}

	$out = base64_encode(serialize($res));

	return $out;
}


function do_local_action($rmt)
{
/*
	$sudoClass= array("ffile");

	if (isset($rmt->robject)) {
		$class  = lget_class($rmt->robject);
		log_log("classes_called_remote", $class);

		if(in_array($class, $sudoClass)) {
			switch($class) {
				case "ffile":
					return callWithSudo($rmt, $rmt->robject->__username_o);
				default:
					return callWithSudo($rmt);
			}
		}
	} else {
		return callWithSudo($rmt);
	}

	// This code never executes
*/
	if ($rmt->action === "set") {
		$object = isset($rmt->robject) ? $rmt->robject : null;
		if (!is_object($object) || !($object instanceof lxclass)) {
			throw new lxException('backend_set_refused', '');
		}
		$table = method_exists($object, 'get__table') ? (string) $object->get__table() : '';
		if ($table === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
			throw new lxException('backend_set_refused', '');
		}
		return $object->doSyncToSystem();
	} else {
		if ($rmt->action === "get") {
			// workaround for the following php bug:
			//   http://bugs.php.net/bug.php?id=47948
			//   http://bugs.php.net/bug.php?id=51329
			if (is_array($rmt->func) && count($rmt->func) > 0) {
				$class = $rmt->func[0];
				if (!class_exists($class, false)) {
					global $gl_class_array;
					$key = strtolower((string) $class);
					if (isset($gl_class_array[$key])) {
						$path = function_exists('getreal') ? getreal($gl_class_array[$key]) : $gl_class_array[$key];
						if (is_string($path) && $path !== '' && is_readable($path)) {
							include_once $path;
						}
					}
				}
				class_exists($class);
			}

			// Since php 5.3 this won't take NULL
			if(!$rmt->arglist) {
				$rmt->arglist=array();
			}

			// Deny shell/RCE builtins and unsafe callables (security R3 / C2 slice).
			if (!function_exists('kloxo_backend_callable_allowed')
				|| !kloxo_backend_callable_allowed($rmt->func)) {
				throw new lxException('backend_callable_refused', '');
			}

			return call_user_func_array($rmt->func, $rmt->arglist);
		}
	}
}

function rl_exec_get($masterserver, $slaveserver, $func, $arglist = null, $local_fallback = true)
{
	global $gbl, $sgbl, $login, $ghtml;

	$rmt = new Remote();
	$rmt->action = 'get';
	$rmt->func = $func;
	$rmt->arglist = $arglist;
	if (!$local_fallback) {
		$rmt->no_local_fallback = true;
	}

	return rl_exec($masterserver, $slaveserver, $rmt);
}

function rl_exec_set($masterserver, $slaveserver, $object)
{
	$rmt = new Remote();
	$rmt->action = 'set';
	$rmt->robject = $object;

	return rl_exec($masterserver, $slaveserver, $rmt);
}

// CLone is fucking buggy. SO now just serializing and unserializing the object.

function myclone($object)
{
	return clone $object;

	if (!is_subclass_of($object, "lxclass")) {
		return clone $object;
	}
	$class = $object->get__table();

	$newobject = new $class($object->__masterserver, $object->__readserver, $object->nname);

	foreach ($object as $k => $v) {
	/*
		 if (is_object($v)) {
			 continue;
		 }
	*/
		$newobject->$k = $v;
	}

	return $newobject;
}

/**
 * @return void
 * @param
 * @param
 * @desc Remote or local exec. Either exectues it locally or calles remote exec depending on whether $syncserver is localhost or not.
 */
function rl_exec($masterserver, $slaveserver, $cmd)
{

	global $gbl, $sgbl, $login, $ghtml;

	// Convert to driverapp here. Only here do we have the full information (masterserver/syncserver) to
	// to get the syntosystem class properly.

	if ($cmd->action === "set" || $cmd->action === 'dowas') {
		$robject = $cmd->robject;
		$clo = myclone($robject);
	//	dprint("Just before $robject {$robject->nname} " . $robject->domain_l . "\n");
		lxclass::clearChildrenAndParent($clo);
		$clo->syncserver = $slaveserver;
		$clo->createSyncClass();
	//	dprint("Just after $robject {$robject->nname} " . $robject->domain_l . "\n");
		$cmd->robject = $clo;
	}

	if (!$masterserver || $masterserver === "localhost") {
		$cmd->slaveserver = null;

		if (!isset($gbl->pserver_password) && isset($cmd->slave_password)) {
			$gbl->pserver_password = $cmd->slave_password;
		}

		$result = remote_exec($slaveserver, $cmd);
	} else {
		$cmd->slaveserver = $slaveserver;
		$result = remote_exec($masterserver, $cmd);
	}

	return $result;
}

function reload_slave_password()
{
	global $gbl, $sgbl, $login, $ghtml;

	static $time = 0;

	// process_single.php (C daemon) never sets $login. Writing through a null
	// object fatals on PHP 8 and was a warning on PHP 5. Password fallback in
	// kloxo_remote_verify_network_pass() reads slave_db itself when needed.
	if (!is_object($login)) {
		return;
	}

	if (!lxfile_exists('__path_slave_db')) {
		return;
	}

	$stat = llstat("__path_slave_db");
	$cur = $stat['mtime'];

	if ($cur > $time) {
		// Filtered load only (security U2) — no bare unserialize fallback.
		$rmt = function_exists('kloxo_load_slave_db') ? kloxo_load_slave_db() : false;
		if (is_object($rmt) && isset($rmt->password)) {
			$login->password = $rmt->password;
		}
		$time = $cur;
	}

}

function remote_main()
{
	global $gbl, $sgbl, $login, $ghtml, $g_dbf;

	global $argv;

	ob_start();
	$args = parse_opt($argv);

	$gbl->is_master = false;
	$gbl->is_slave = false;

	if (isset($args['install-type']) && $args['install-type'] === 'master') {
		$login = new Client(null, null, 'master');
		$gbl->is_master = true;
		$login->get();
	} else {
		$login = new Client(null, null, 'slave');
		$gbl->is_slave = true;
		if (lxfile_exists('__path_slave_db')) {
			// Filtered load only (security U2).
			$sdb = function_exists('kloxo_load_slave_db') ? kloxo_load_slave_db() : false;
			if (is_object($sdb) && isset($sdb->password)) {
				$login->password = $sdb->password;
			}
		}
	}

	$login->cttype = 'admin';

	// Auth BEFORE unserialize: credentials must arrive outside the serialized blob
	// (forged $rmt->authenticated alone must never skip the password check).
	$user = isset($ghtml->frm_remote_user) ? (string) $ghtml->frm_remote_user : '';
	$pass = isset($ghtml->frm_remote_pass) ? (string) $ghtml->frm_remote_pass : '';
	if ($user === '' || $pass === '' || !kloxo_remote_verify_network_pass($user, $pass)) {
		while (@ob_end_clean()) {
			;
		}
		$fail = new Remote();
		$fail->exception = new lxException('remote_authentication_failed', '');
		$fail->ddata = null;
		$fail->message = 'authentication_required';
		print(base64_encode(serialize($fail)));
		exit;
	}

	$blob = isset($ghtml->frm_rmt) ? (string) $ghtml->frm_rmt : '';
	$payloadRaw = ($blob !== '') ? base64_decode($blob, true) : false;
	// Fail closed without gadget helper (security Y2).
	$rmt = (is_string($payloadRaw) && function_exists('kloxo_unserialize_deny_gadgets'))
		? kloxo_unserialize_deny_gadgets($payloadRaw)
		: false;
	if (!is_object($rmt)) {
		while (@ob_end_clean()) {
			;
		}
		$fail = new Remote();
		$fail->exception = new lxException('got_error_from_ur_end', '');
		$fail->ddata = null;
		print(base64_encode(serialize($fail)));
		exit;
	}

	$rmt->password = $pass;
	$rmt->remote_login = $user;
	$rmt->authenticated = true;

	$res = do_remote($rmt);
	print_time('full', 'timing');

	$res->message = ob_get_contents();
	$val = base64_encode(serialize($res));

	while (@ob_end_clean()) {
		;
	}

	print($val);

	exit;

}

