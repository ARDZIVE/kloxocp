<?php

class sshclient extends lxclass
{
	static $__desc = array("", "", "ssh_client");
	static $__desc_nname = array("", "", "ssh_client");

	static $__acdesc_show = array("", "",  "ssh_terminal");

	function get() {}
	function write() {}

	function createShowPropertyList(&$alist)
	{
		$alist['property'][] = 'a=show';
	}

	function getSelfList()
	{
		global $login;

		if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
			return null;
		}

		$list = null;
		try {
			if (method_exists($login, 'getList')) {
				$list = $login->getList('pserver');
			}
		} catch (Throwable $e) {
			$list = null;
		}

		$out = array();
		if (is_array($list)) {
			foreach ($list as $k => $p) {
				if (is_object($p) && method_exists($p, 'getId')) {
					$out[(string)$k] = $p;
				}
			}
		}

		if ($out === array()) {
			$parent = $this->getParentO();
			if (is_object($parent) && method_exists($parent, 'getClass')
				&& $parent->getClass() === 'pserver' && method_exists($parent, 'getId')) {
				$n = isset($parent->nname) ? (string)$parent->nname : 'localhost';
				$out[$n] = $parent;
			}
		}

		return $out !== array() ? $out : null;
	}

	function showRawPrint($subaction = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
			$msg = (is_object($login) && method_exists($login, 'getThrow'))
				? $login->getThrow("only_admin_can_access")
				: "only_admin_can_access";
			throw new lxException($msg);
		}

		$command = '';
		if (isset($_POST['frm_sshclient_command'])) {
			$command = kloxo_string($_POST['frm_sshclient_command']);
		}

		$hist = self::loadHistory();
		$cwd = self::loadCwd();
		$user = self::promptUser();
		if ($command !== '') {
			$server = 'localhost';
			$parent = $this->getParentO();
			if (is_object($parent) && isset($parent->nname) && is_string($parent->nname) && $parent->nname !== '') {
				$server = $parent->nname;
			}
			if (in_array(strtolower(trim($command)), array('clear', 'reset'), true)) {
				$hist = array();
			} else {
				$res = self::runTerminal($command, $cwd, $server);
				$hist[] = array('cmd' => $command, 'out' => $res['out'], 'cwd' => $cwd, 'user' => $res['user']);
				$cwd = $res['cwd'];
				$user = $res['user'];
				self::saveCwd($cwd);
			}
			$hist = self::trimHistory($hist);
			self::saveHistory($hist);
		} elseif ($hist) {
			$last = end($hist);
			if (is_array($last) && !empty($last['user'])) {
				$user = (string)$last['user'];
			}
		}

		$host = self::promptHost();
		$psuf = self::promptSuffix($user);
		$euser = htmlspecialchars($user, ENT_QUOTES);
		$ehost = htmlspecialchars($host, ENT_QUOTES);
		$esuf = htmlspecialchars($psuf, ENT_QUOTES);
		$epath = htmlspecialchars(self::promptPath($cwd), ENT_QUOTES);
		$token = htmlspecialchars(function_exists('getCSRFToken') ? (string)getCSRFToken() : '', ENT_QUOTES);
?>
<div class="kloxo-ssh-terminal" style="padding:8px 16px 24px;">
	<div style="background:#000; color:#aaa; font-family:Consolas,'Courier New',monospace; font-size:14px; line-height:1.35; padding:18px 22px 28px; min-height:420px; overflow:auto;">
		<pre style="margin:0 0 8px; color:#ddd; font-size:13px; line-height:1.1;"> __        __   _      ____                      _
 \ \      / /__| |__  / ___|___  _ __  ___  ___ | | ___
  \ \ /\ / / _ \ '_ \| |   / _ \| '_ \/ __|/ _ \| |/ _ \
   \ V  V /  __/ |_) | |__| (_) | | | \__ \ (_) | |  __/
    \_/\_/ \___|_.__/ \____\___/|_| |_|___/\___/|_|\___|</pre>
		<div style="margin:0 0 18px;"><a href="http://web-console.org" target="_blank" rel="noopener noreferrer" style="color:#4ea3ff;">http://web-console.org</a></div>
<?php
		foreach ($hist as $row) {
			if (!is_array($row)) {
				continue;
			}
			$pcmd = htmlspecialchars(kloxo_string($row['cmd'] ?? ''), ENT_QUOTES);
			$ruser = htmlspecialchars(kloxo_string($row['user'] ?? $user), ENT_QUOTES);
			$rpath = htmlspecialchars(self::promptPath(kloxo_string($row['cwd'] ?? '')), ENT_QUOTES);
			$rsuf = htmlspecialchars(self::promptSuffix(kloxo_string($row['user'] ?? $user)), ENT_QUOTES);
			$pout = htmlspecialchars(kloxo_string($row['out'] ?? ''), ENT_QUOTES);
?>
		<div><span style="color:#e36;"> <?= $ruser ?></span><span style="color:#ddd;">@</span><span style="color:#e36;"><?= $ehost ?></span><span style="color:#ddd;"> <?= $rpath ?><?= $rsuf ?> </span><span style="color:#ddd;"><?= $pcmd ?></span></div>
<?php
			if ($pout !== '') {
?>
		<pre style="margin:2px 0 10px; white-space:pre-wrap; word-break:break-word; color:#ccc; font-family:inherit; font-size:inherit;"><?= $pout ?></pre>
<?php
			}
		}
?>
		<form method="post" action="/display.php" accept-charset="utf-8" style="margin:0;">
			<input type="hidden" name="frm_token" value="<?= $token ?>">
			<input type="hidden" name="frm_action" value="show">
<?php
		if (is_object($ghtml) && method_exists($ghtml, 'print_input_vars')) {
			$post = array();
			if (isset($ghtml->__http_vars['frm_o_o'])) {
				$post['frm_o_o'] = $ghtml->__http_vars['frm_o_o'];
			}
			if (isset($ghtml->__http_vars['frm_consumedlogin'])) {
				$post['frm_consumedlogin'] = $ghtml->__http_vars['frm_consumedlogin'];
			}
			$ghtml->print_input_vars($post);
		}
?>
			<div style="display:flex; align-items:baseline; gap:0;">
				<span style="color:#e36; white-space:nowrap;"> <?= $euser ?></span><span style="color:#ddd;">@</span><span style="color:#e36;"><?= $ehost ?></span><span style="color:#ddd; white-space:nowrap;"> <?= $epath ?><?= $esuf ?>&nbsp;</span>
				<input id="kloxo-ssh-cmd" type="text" name="frm_sshclient_command" autocomplete="off" spellcheck="false" style="flex:1; min-width:0; background:#000; color:#ddd; border:0; outline:0; font:inherit; padding:0;">
			</div>
		</form>
	</div>
</div>
<script>
(function () {
	var i = document.getElementById('kloxo-ssh-cmd');
	if (i) { i.focus(); }
})();
</script>
<?php
	}

	static function promptUser()
	{
		return 'root';
	}

	static function promptSuffix($user = 'root')
	{
		return $user === 'root' ? '#' : '$';
	}

	static function promptPath($cwd)
	{
		$cwd = is_string($cwd) ? $cwd : '';
		if ($cwd === '' || $cwd === '/root') {
			return '~';
		}

		return $cwd;
	}

	static function promptHost()
	{
		$host = function_exists('php_uname') ? php_uname('n') : '';
		if (is_string($host) && $host !== '') {
			return $host;
		}

		return 'localhost';
	}

	/** Output only (kept for callers/tests); see runTerminal(). */
	static function runAdminCommand($command, $forceLocal = false, $server = 'localhost')
	{
		$r = self::runTerminal($command, '', $server, $forceLocal);

		return $r['out'];
	}

	/**
	 * Run one command as root through kloxo-backend and report the directory it
	 * ended in, so `cd` sticks between commands like in a real shell. The panel
	 * user (lxlabs) is never used as a fallback: the prompt says root, so a
	 * command that cannot run as root is refused with the reason instead of
	 * running as the wrong user (that looked like "everything is permission denied").
	 * php-cli (tests / operator scripts) runs in-process.
	 *
	 * @return array{out:string,cwd:string,user:string}
	 */
	static function runTerminal($command, $cwd = '', $server = 'localhost', $forceLocal = false)
	{
		$command = str_replace("\0", '', kloxo_string($command));
		$command = trim($command);
		$cwd = self::cleanCwd($cwd);
		if ($command === '') {
			return array('out' => '', 'cwd' => $cwd, 'user' => self::promptUser());
		}
		if (strlen($command) > 4096) {
			$command = substr($command, 0, 4096);
		}

		$euid = function_exists('posix_geteuid') ? (int)posix_geteuid() : 0;
		$panel = function_exists('php_sapi_name') ? php_sapi_name() : 'cli';
		$useBackend = !$forceLocal && $euid !== 0 && $panel !== 'cli'
			&& function_exists('rl_exec_get');
		if ($useBackend) {
			$host = is_string($server) && $server !== '' ? $server : 'localhost';
			$why = '';
			try {
				// 5th arg false: never an in-process run as the panel user.
				$got = rl_exec_get(null, $host, array('sshclient', 'runTerminal'),
					array($command, $cwd, $host, true), false);
				if (is_array($got) && isset($got['out'])) {
					return array(
						'out' => kloxo_string($got['out']),
						'cwd' => self::cleanCwd($got['cwd'] ?? $cwd),
						'user' => (string)preg_replace('/[^A-Za-z0-9_.-]/', '', kloxo_string($got['user'] ?? 'root')) ?: 'root',
					);
				}
				$why = 'unexpected answer';
			} catch (Throwable $e) {
				$why = trim($e->getMessage());
			}

			return array(
				'out' => "kloxo-backend (root) did not answer" . ($why !== '' ? ": $why" : '')
					. "\nThe terminal runs commands as root only, so nothing was run."
					. "\nCheck on the server: systemctl status kloxo-backend\n",
				'cwd' => $cwd,
				'user' => self::promptUser(),
			);
		}

		$home = ($euid === 0 && is_dir('/root') && is_readable('/root')) ? '/root' : '/home/kloxo';
		if (!is_dir($home) || !is_readable($home)) {
			$tmp = function_exists('sys_get_temp_dir') ? sys_get_temp_dir() : '/tmp';
			$home = is_dir($tmp) ? $tmp : '/tmp';
		}
		if ($cwd === '' || !is_dir($cwd) || !is_readable($cwd)) {
			$cwd = $home;
		}
		$user = ($euid === 0) ? 'root' : 'lxlabs';
		if ($euid !== 0 && function_exists('posix_getpwuid')) {
			$pw = @posix_getpwuid($euid);
			if (is_array($pw) && !empty($pw['name'])) {
				$user = (string)$pw['name'];
			}
		}

		$spec = array(
			0 => array('pipe', 'r'),
			1 => array('pipe', 'w'),
			2 => array('pipe', 'w'),
			3 => array('pipe', 'w'),
		);
		$env = array(
			'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
			'HOME' => $home,
			'TERM' => 'dumb',
			'LANG' => 'C.UTF-8',
			'SHELL' => '/bin/bash',
			'USER' => $user,
			'KLOXO_TERM_CWD' => $cwd,
			'KLOXO_TERM_CMD' => $command,
		);
		// fd 3 reports the final directory (eval keeps it away from the user's command and its
		// background children); the exit code is kept so `$?` semantics are the shell's own.
		$script = 'cd -- "$KLOXO_TERM_CWD" 2>/dev/null || cd -- "$HOME"; eval "$KLOXO_TERM_CMD" 3>&-; __rc=$?; pwd -P >&3 2>/dev/null; exit $__rc';

		$proc = @proc_open(array('/bin/bash', '-lc', $script), $spec, $pipes, $home, $env);
		if (!is_resource($proc)) {
			return array('out' => "could not start shell\n", 'cwd' => $cwd, 'user' => $user);
		}

		fclose($pipes[0]);
		foreach (array(1, 2, 3) as $n) {
			stream_set_blocking($pipes[$n], false);
		}

		$out = '';
		$endCwd = '';
		$max = 65536;
		$deadline = microtime(true) + 15.0;
		while (microtime(true) < $deadline) {
			$status = proc_get_status($proc);
			$chunk = (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);
			$endCwd .= (string)stream_get_contents($pipes[3]);
			if ($chunk !== '') {
				$out .= $chunk;
				if (strlen($out) >= $max) {
					$out = substr($out, 0, $max) . "\n[output truncated]\n";
					break;
				}
			}
			if (empty($status['running'])) {
				$out .= (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);
				$endCwd .= (string)stream_get_contents($pipes[3]);
				break;
			}
			usleep(50000);
		}

		$status = proc_get_status($proc);
		if (!empty($status['running'])) {
			if (isset($status['pid']) && function_exists('posix_kill')) {
				@posix_kill((int)$status['pid'], 9);
			}
			proc_terminate($proc, 9);
			$out .= "\n[timed out after 15s]\n";
		}

		foreach (array(1, 2, 3) as $n) {
			fclose($pipes[$n]);
		}
		proc_close($proc);

		$endCwd = self::cleanCwd(trim($endCwd));

		return array('out' => $out, 'cwd' => $endCwd !== '' ? $endCwd : $cwd, 'user' => $user);
	}

	/** An absolute directory path without control characters, or ''. */
	static function cleanCwd($cwd)
	{
		$cwd = is_string($cwd) ? $cwd : '';
		if ($cwd === '' || $cwd[0] !== '/' || strlen($cwd) > 1024 || preg_match('/[\x00-\x1f]/', $cwd)) {
			return '';
		}

		return $cwd;
	}

	/** Keep the session small: it is rewritten on every page load of this admin login. */
	static function trimHistory($hist)
	{
		if (!is_array($hist)) {
			return array();
		}
		$hist = array_values($hist);
		if (count($hist) > 30) {
			$hist = array_slice($hist, -30);
		}
		foreach ($hist as $k => $row) {
			if (is_array($row) && isset($row['out']) && is_string($row['out']) && strlen($row['out']) > 16384) {
				$hist[$k]['out'] = substr($row['out'], 0, 16384) . "\n[earlier output shortened]\n";
			}
		}
		$total = 0;
		$keep = array();
		foreach (array_reverse($hist, true) as $k => $row) {
			$total += strlen(json_encode($row) ?: '');
			if ($total > 131072 && $keep !== array()) {
				break;
			}
			$keep[] = $row;
		}

		return array_reverse($keep);
	}

	static function loadCwd()
	{
		global $gbl;

		if (is_object($gbl) && isset($gbl->c_session) && is_object($gbl->c_session)
			&& isset($gbl->c_session->ssession_vars) && is_array($gbl->c_session->ssession_vars)
			&& isset($gbl->c_session->ssession_vars['sshclient_term_cwd'])) {
			return self::cleanCwd($gbl->c_session->ssession_vars['sshclient_term_cwd']);
		}

		return self::cleanCwd($_SESSION['sshclient_term_cwd'] ?? '');
	}

	static function saveCwd($cwd)
	{
		global $gbl;

		$cwd = self::cleanCwd($cwd);
		if (is_object($gbl) && method_exists($gbl, 'setSessionV')) {
			try {
				$gbl->setSessionV('sshclient_term_cwd', $cwd);
			} catch (Throwable $e) {
			}
		}
		$_SESSION['sshclient_term_cwd'] = $cwd;
	}

	static function hostForPserver($parent)
	{
		$fallback = 'localhost';
		if (!is_object($parent) || !isset($parent->nname)) {
			return $fallback;
		}
		$name = (string)$parent->nname;
		if ($name !== '' && $name !== 'localhost') {
			$fallback = $name;
		}
		try {
			$fqdn = getFQDNforServer($name);
		} catch (Throwable $e) {
			return $fallback;
		}
		if (is_string($fqdn) && $fqdn !== '') {
			return $fqdn;
		}

		return $fallback;
	}

	static function initThisObjectRule($parent, $class, $name = null) { return "sshclient"; }

	static function initThisObject($parent, $class, $name = null)
	{
		$obj = new sshclient($parent->__masterserver, $parent->__readserver, 'sshclient');
		$obj->get();

		return $obj;
	}

	static function loadHistory()
	{
		global $gbl;

		if (is_object($gbl) && isset($gbl->c_session) && is_object($gbl->c_session)
			&& isset($gbl->c_session->ssession_vars) && is_array($gbl->c_session->ssession_vars)
			&& isset($gbl->c_session->ssession_vars['sshclient_term_hist'])
			&& is_array($gbl->c_session->ssession_vars['sshclient_term_hist'])) {
			return $gbl->c_session->ssession_vars['sshclient_term_hist'];
		}
		if (isset($_SESSION['sshclient_term_hist']) && is_array($_SESSION['sshclient_term_hist'])) {
			return $_SESSION['sshclient_term_hist'];
		}

		return array();
	}

	static function saveHistory($hist)
	{
		global $gbl;

		if (!is_array($hist)) {
			$hist = array();
		}
		if (is_object($gbl) && method_exists($gbl, 'setSessionV')) {
			try {
				$gbl->setSessionV('sshclient_term_hist', $hist);
				if (isset($gbl->c_session) && is_object($gbl->c_session) && method_exists($gbl->c_session, 'write')) {
					$gbl->c_session->write();
				}
			} catch (Throwable $e) {
			}
		}
		$_SESSION['sshclient_term_hist'] = $hist;
	}
}
