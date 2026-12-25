<?php

class Lxupdate extends lxClass
{
	static $__ttype = "permanent";
	static $__desc = array("S", "",  "update");

	// Mysql
	static $__desc_nname = array("n", "",  "_version", "a=show");
	static $__desc_state = array("e", "",  "state", "a=show");
	static $__desc_schedule = array("n", "",  "_schedule_update_later", "a=show");

	static $__desc_detected_version_f = array("", "",  "detected_version");
	static $__desc_installed_rpm_version_f = array("", "",  "installed_version");
	static $__desc_latest_rpm_version_f = array("", "",  "latest_version_in_repository");
	static $__desc_lastchecked_f = array("", "",  "last_checked");
	static $__desc_updatestate_f = array("", "",  "update_status");
	static $__desc_autoupdate = array("f", "",  "automatic_updates");
	// Posted by the Update Now button (a settable variable, or the form is refused).
	static $__desc_installnow = array("", "",  "update_now");
	// Posted when the Nightly switch is saved on its own (no repository check).
	static $__desc_saveauto = array("", "",  "save_auto");
	// Posted by Roll back: the snapshot stamp chosen on the Update page.
	static $__desc_rollbackstamp = array("h", "",  "rollback_stamp");
	static $__desc_rollbacknow = array("", "",  "rollback_now");

	static $__desc_buglist_f = array("T", "",  "bugs_in_this_version");

	// MR -- add new var
	static $__desc_stamp_f = array("", "",  "stamp");
	static $__desc_step_f = array("", "",  "step");
	static $__desc_name_f = array("", "",  "Name");
	static $__desc_note_f = array("", "",  "Note");

	static $__desc_updatewarning_f = array("", "",  "Attention");

	static $__acdesc_update_lxupdateinfo = array("", "",  "update");
	static $__acdesc_update_bugs = array("", "",  "bugs");

	static $__desc_releasenote_l = array("", "",  "");

	public $autoupdate = 'on';

	function get(){}
	function write(){}

	function showRawPrint($subaction = null)
	{
		self::printShowExtra();
	}

	/**
	 * JSON island for theme/js/atlas-update.js (plain data, JSON_HEX_* so it cannot close the script tag).
	 */
	static function printShowExtra()
	{
		global $sgbl;

		$st = self::selfUpdateStatus();
		$job = is_array($st['job']) ? $st['job'] : array();
		$data = array(
			'name' => (isset($sgbl->__ver_name) ? (string) $sgbl->__ver_name : ''),
			'note' => (isset($sgbl->__ver_note) ? (string) $sgbl->__ver_note : ''),
			'detected' => (isset($sgbl->__ver_full) ? (string) $sgbl->__ver_full : ''),
			'installed' => (string) $st['installed'],
			'latest' => (string) $st['latest'],
			'checked_at' => (int) $st['checked_at'],
			'available' => !empty($st['available']),
			'major' => !empty($st['major']),
			'auto' => !empty($st['auto']),
			'check_error' => (string) $st['check_error'],
			'running' => (isset($job['state']) && $job['state'] === 'running'),
			'from' => isset($job['from']) ? (string) $job['from'] : '',
			'to' => isset($job['to']) ? (string) $job['to'] : '',
			'trigger' => isset($job['trigger']) ? (string) $job['trigger'] : '',
			'snapshots' => self::rollbackSnapshots(),
		);
		$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
		if (!is_string($json)) {
			return;
		}
		echo '<script type="application/json" id="kloxo-up-board">' . $json . '</script>';
		if (!empty($data['running'])) {
			echo '<meta http-equiv="refresh" content="8">';
		}
	}

	function createShowPropertyList(&$alist)
	{
		$alist['property'][] = 'a=show';
		$alist['property'][] = "a=list&c=releasenote";
	}

	function createShowAlist(&$alist, $subaction = null)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		return $alist;
		
		// MR -- still used?
		if (checkIfLatest() && !if_demo()) {
			return null;
		}
	}

	function createShowUpdateform()
	{
		$uflist['lxupdateinfo'] = null;
		
		return $uflist;
	}

	function updateform($subaction, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$maj = $sgbl->__ver_major;

		switch($subaction) {
			case "lxupdateinfo":
				$st = Lxupdate::selfUpdateStatus();

				$vlist['name_f'] = array('M', $sgbl->__ver_name);
				$vlist['note_f'] = array('M', $sgbl->__ver_note);

				$vlist['detected_version_f'] = array('M', $sgbl->__ver_full);
				$vlist['installed_rpm_version_f'] = array('M', $st['installed'] !== '' ? $st['installed'] : getInstalledVersion());
				$vlist['latest_rpm_version_f'] = array('M', $st['latest'] !== '' ? $st['latest'] : 'not checked yet');
				$vlist['lastchecked_f'] = array('M', $st['checked_at'] > 0 ? date('Y-m-d H:i:s', (int) $st['checked_at']) : 'never');
				if ($st['check_error'] !== '') {
					$vlist['updatestate_f'] = array('M', 'Could not check the repository: ' . $st['check_error']);
				} elseif ($st['job']['state'] === 'running') {
					$vlist['updatestate_f'] = array('M', 'Updating ' . $st['job']['from'] . ' to ' . $st['job']['to'] . ' in the background...');
				} elseif ($st['available'] && !empty($st['major'])) {
					$vlist['updatestate_f'] = array('M', 'Major update ' . $st['latest'] . ' is available (manual only: press Update Now)');
				} elseif ($st['available']) {
					$vlist['updatestate_f'] = array('M', 'A new version is available: ' . $st['latest'] . ' (installed automatically tonight, or press Update Now)');
				} else {
					$vlist['updatestate_f'] = array('M', 'Up to date');
				}
				$this->autoupdate = $st['auto'] ? 'on' : 'off';
				$vlist['autoupdate'] = null;
				$vlist['saveauto'] = array('h', '');

				// Always print both so Atlas can show/hide them as live status changes
				// (a Check that finds a version, or a job that finishes, without a reload).
				$vlist['__v_button'] = "Check For Update";
				$vlist['rollbackstamp'] = array('h', '');
				$vlist['__v_extra_buttons'] = array(
					array('name' => 'frm_lxupdate_c_installnow', 'label' => 'Update Now'),
					array('name' => 'frm_lxupdate_c_rollbacknow', 'label' => 'Roll back'),
				);

				return $vlist;
			case "bugs":
				$file = "bugs/bugs-{$sgbl->__ver_major_minor_release}.txt";
				$content = curl_get_file_contents($file);
				$content = trim($content);
				
				if (!$content) {
					$content = "There are no Bugs Reported for this Version";
				}
				
				$vlist['buglist_f'] = array('t', $content);
				
				return $vlist;
		}
	}

	/**
	 * Read-only view of var/update/state.json (written by kloxo-selfupdate, as root).
	 *
	 * @return array{installed:string,latest:string,available:bool,checked_at:int,check_error:string,auto:bool,job:array}
	 */
	static function selfUpdateStatus()
	{
		$st = is_callable(array('KloxoSelfUpdate', 'status')) ? KloxoSelfUpdate::status() : array();
		$job = isset($st['job']) && is_array($st['job']) ? $st['job'] : array('state' => 'idle', 'from' => '', 'to' => '');

		return array(
			'installed' => isset($st['installed']) ? (string) $st['installed'] : '',
			'latest' => isset($st['latest']) ? (string) $st['latest'] : '',
			'available' => !empty($st['available']),
			'major' => !empty($st['major']),
			'checked_at' => isset($st['checked_at']) ? (int) $st['checked_at'] : 0,
			'check_error' => isset($st['check_error']) ? (string) $st['check_error'] : '',
			'auto' => !array_key_exists('auto', $st) || !empty($st['auto']),
			'job' => $job,
			'snapshots' => self::rollbackSnapshots(),
		);
	}

	/**
	 * Kept panel snapshots for the Update page. Prefer a local read. The snapshot
	 * tree is created as 0750 root:root, so the panel user often cannot even
	 * stat the directory (`is_dir` is then false). Ask kloxo-backend whenever
	 * the local list is empty and the panel user cannot confirm the directory
	 * is readable.
	 *
	 * @return list<array<string,mixed>>
	 */
	static function rollbackSnapshots()
	{
		$local = is_callable(array('KloxoSelfUpdate', 'snapshots')) ? KloxoSelfUpdate::snapshots() : array();
		if ($local !== array()) {
			return $local;
		}
		$dir = is_callable(array('KloxoSelfUpdate', 'snapDir')) ? KloxoSelfUpdate::snapDir() : '';
		if ($dir !== '') {
			clearstatcache(true, $dir);
		}
		$needBackend = true;
		if ($dir !== '' && is_dir($dir) && is_readable($dir)) {
			$needBackend = false;
			foreach (scandir($dir) ?: array() as $n) {
				if (preg_match('/^[0-9]{14,17}$/', $n) !== 1 || !is_dir($dir . '/' . $n)) {
					continue;
				}
				$stamp = $dir . '/' . $n;
				$mf = $stamp . '/MANIFEST.json';
				clearstatcache(true, $stamp);
				clearstatcache(true, $mf);
				if (!is_readable($stamp) || !is_readable($mf)) {
					$needBackend = true;
					break;
				}
			}
		}
		if (!$needBackend) {
			return $local;
		}
		try {
			$got = self::selfUpdateCall('snapshots');
		} catch (Throwable $e) {
			return array();
		}
		if (is_array($got) && ($got === array() || isset($got[0]))) {
			return $got;
		}

		return array();
	}

	/** Backend call as root; never falls back to running as the panel user. */
	static function selfUpdateCall($method, $args = array())
	{
		$got = rl_exec_get(null, 'localhost', array('KloxoSelfUpdate', $method), $args, false);

		return is_array($got) ? $got : array('ok' => false, 'error' => 'kloxo-backend did not answer (is the kloxo-backend service running?)');
	}

	function updateLxupdateInfo($param)
	{
		global $login;

		if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
			throw new lxException($login->getThrow('not_admin'), '', 'kloxocp update');
		}

		$auto = is_array($param) && isset($param['autoupdate']) && $param['autoupdate'] === 'on';
		$r = self::selfUpdateCall('setAuto', array($auto));
		if (empty($r['ok'])) {
			throw new lxException((string) ($r['error'] ?? 'could not save'), '', 'kloxocp update');
		}

		$install = is_array($param) && isset($param['installnow']) && $param['installnow'] !== '';
		$rollback = is_array($param) && isset($param['rollbacknow']) && $param['rollbacknow'] !== '';
		$saveAuto = is_array($param) && isset($param['saveauto']) && $param['saveauto'] !== '' && $param['saveauto'] !== '0';

		if ($saveAuto && !$install && !$rollback) {
			$this->redirectBack('update_autosaved', $auto ? 'on' : 'off');

			return null;
		}

		if ($rollback) {
			$stamp = is_array($param) && isset($param['rollbackstamp']) ? (string) $param['rollbackstamp'] : '';
			$r = self::selfUpdateCall('startRollback', array($stamp));
			if (empty($r['ok'])) {
				throw new lxException((string) ($r['error'] ?? 'could not start the rollback'), '', 'kloxocp rollback');
			}
			$this->redirectBack('update_rollback_started', ($r['from'] ?? '') . ' to ' . ($r['to'] ?? ''));

			return null;
		}

		if ($install) {
			// Update Now: start `kloxocp upcp` in the background (start() checks the repository again).
			$r = self::selfUpdateCall('start', array('manual'));
			if (empty($r['ok'])) {
				throw new lxException((string) ($r['error'] ?? 'could not start the update'), '', 'kloxocp update');
			}
			$this->redirectBack('update_started', $r['from'] . ' to ' . $r['to']);

			return null;
		}

		// Check For Update: refresh Latest Version / Last Checked; nothing is installed.
		$r = self::selfUpdateCall('check');
		if (!empty($r['check_error'])) {
			throw new lxException('Could not check the repository: ' . $r['check_error'], '', 'kloxocp update');
		}
		if (!empty($r['available'])) {
			$this->redirectBack('update_available', (string) $r['latest']);
		} else {
			$this->redirectBack('update_uptodate', (string) ($r['installed'] ?? ''));
		}

		return null;
	}

	/** Back to the Update page with a Status toast (message key from lang messagelib). */
	function redirectBack($msgKey, $data = '')
	{
		global $gbl, $ghtml;

		if (!is_object($gbl) || !is_object($ghtml) || !method_exists($ghtml, 'getFullUrl')) {
			return;
		}
		try {
			$url = $ghtml->getFullUrl('a=show');
		} catch (Throwable $e) {
			return;
		}
		if (!is_string($url) || $url === '') {
			return;
		}
		$tail = '&frm_smessage=' . preg_replace('/[^a-z0-9_]/', '', strtolower((string) $msgKey));
		if ((string) $data !== '') {
			$tail .= '&frm_m_smessage_data=' . rawurlencode(htmlspecialchars((string) $data, ENT_QUOTES));
		}
		$gbl->__this_redirect = $url . $tail;
	}

	static function execUpdate()
	{
		return;
	}

	static function initThisObjectRule($parent, $class, $name = null)
	{
		$upversion = getLatestVersion();
		if ($upversion === null || $upversion === '') {
			$upversion = getInstalledVersion();
		}

		return ($upversion !== '') ? $upversion : '10.1-2026122512';
	}

	static function initThisObject($parent, $class, $name = null)
	{
		$n = ($name !== null && $name !== '') ? $name : self::initThisObjectRule($parent, $class, $name);
		$obj = new Lxupdate($parent->__masterserver, $parent->__readserver, $n);
		$obj->get();

		return $obj;
	}
}

