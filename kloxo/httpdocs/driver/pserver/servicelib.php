<?php

include_once __DIR__ . '/service__linuxlib.php';

class Service extends Lxdb
{
	static $__desc = array("", "", "service");

	static $__desc_nname = array("", "", "name");
	static $__desc_servicename = array("", "", "name");
	static $__desc_install_state = array("e", "", "i");
	static $__desc_install_state_v_on = array("", "", "installed");
	static $__desc_install_state_v_dull = array("", "", "not_installed");
	static $__desc_syncserver = array("", "", "server_name");
	static $__desc_description = array("", "", "description");
	static $__desc_grepstring = array("", "", "grep:string_to_search_in_process_list");
	static $__desc_boot_state = array("e", "", "sb:boot_status", "a=update&sa=toggle_boot_state");
	static $__desc_boot_state_v_on = array("", "", "service_started_at_boot");
	static $__desc_boot_state_v_off = array("", "", "service_not_started_at_boot");
	static $__desc_boot_state_v_dull = array("", "", "service_not_installed");

	static $__desc_state = array("e", "", "state", URL_TOGGLE_STATE);
	static $__desc_status_f = array("", "", "status");
	static $__desc_button_stop_f = array("b", "", "stop", "a=update&sa=stop");
	static $__desc_button_restart_f = array("b", "", "restart", "a=update&sa=restart");
	static $__desc_button_start_f = array("b", "", "start", "a=update&sa=start");

	static $__desc_state_v_on = array("", "", "running");
	static $__desc_state_v_off = array("", "", "stopped");
	static $__desc_state_v_dull = array("", "", "not_installed");

	static $__acdesc_update_stop = array("", "", "stop");
	static $__acdesc_update_start = array("", "", "start");
	static $__acdesc_update_restart = array("", "", "restart");

	static $__rewrite_nname_const = Array("servicename", "syncserver");

	//// These functions shouldn't exist. This is very wrong.

	function update($subaction, $param)
	{
		if (!is_array($param)) {
			$param = array();
		}
		$param['non_f'] = 'hello';

		return $param;
	}

	/**
	 * Icon actions (start/stop/restart/Sb/State) have no form fields.
	 * Return an empty vlist so do_update's security_check does not treat the
	 * request as accessing unsettable variables.
	 */
	function updateform($subaction, $param)
	{
		switch ((string) $subaction) {
			case 'start':
			case 'stop':
			case 'restart':
			case 'toggle_state':
			case 'toggle_boot_state':
				return array('non_f' => array('h', null));
		}

		return parent::updateform($subaction, $param);
	}

	/**
	 * Read the real unit state from systemd. The service table has no state or
	 * boot_state columns, so an object loaded for an icon click starts with the
	 * defaults ('off'); the State / Sb toggles then picked the wrong command
	 * (clicking a running unit sent `start`, an enabled one `enable`) and
	 * nothing visibly happened. Local systemd units only.
	 */
	function refreshLiveState()
	{
		$server = (isset($this->syncserver) && is_string($this->syncserver) && $this->syncserver !== '')
			? $this->syncserver : 'localhost';
		if (!isLocalhost($server)) {
			return false;
		}
		$svc = isset($this->servicename) ? (string) $this->servicename : '';
		$live = self::probeLiveState($svc);
		if ($live === null) {
			return false;
		}
		$this->install_state = 'on';
		$this->state = $live['state'];
		$this->boot_state = $live['boot_state'];
		if (isset($live['active_state'])) {
			$this->active_state = $live['active_state'];
		}
		if (isset($live['sub_state'])) {
			$this->sub_state = $live['sub_state'];
		}
		$this->status_f = Service__Linux::formatStatus(
			isset($this->active_state) ? (string) $this->active_state : '',
			isset($this->sub_state) ? (string) $this->sub_state : '',
			true
		);

		return true;
	}

	/** Set by tests to replace the systemd probe (callable(string): ?array). */
	public static $liveStateProbe = null;

	/** @return array{state:string,boot_state:string,active_state?:string,sub_state?:string}|null */
	static function probeLiveState($svc)
	{
		if (is_callable(self::$liveStateProbe)) {
			return call_user_func(self::$liveStateProbe, $svc);
		}
		if (!Service__Linux::hasSystemd() || Service__Linux::systemctlBin() === '') {
			return null;
		}
		$unit = Service__Linux::resolveInstalledUnit($svc);
		if ($unit === '') {
			return null;
		}
		// One systemctl show for the live fields (cached with resolveInstalledUnit).
		$props = Service__Linux::systemdShowProps($unit, array(
			'ActiveState', 'SubState', 'UnitFileState', 'SourcePath', 'LoadState',
		));
		$active = isset($props['ActiveState']) ? (string) $props['ActiveState'] : '';

		return array(
			'state' => $active === 'active' ? 'on' : 'off',
			'boot_state' => Service__Linux::bootStateOn($unit) ? 'on' : 'off',
			'active_state' => $active,
			'sub_state' => isset($props['SubState']) ? (string) $props['SubState'] : '',
		);
	}

	/**
	 * Run systemctl now for icon clicks. List children can miss login->was()
	 * sync; clearing subaction afterwards lets write() persist state without a
	 * second systemctl. If the driver is not loaded in this process (tests or
	 * missing pg_service), fall back to setUpdateSubaction for was()/rl_exec.
	 */
	function runServiceControl($subaction)
	{
		if ($this->runDirect($subaction)) {
			return;
		}
		$this->createSyncClass();
		$drv = (isset($this->driverApp) && is_object($this->driverApp))
			? get_class($this->driverApp) : '';
		if ($drv === '' || strcasecmp($drv, 'LxaClass') === 0) {
			$this->setUpdateSubaction($subaction);

			return;
		}
		$this->subaction = $subaction;
		if ($this->dbaction === 'clean') {
			$this->dbaction = 'update';
		}
		$this->syncToSystem();
		// State/boot flags still need write(); skip a second sync in was().
		$this->subaction = null;
	}

	/**
	 * Local systemd unit: run systemctl as root through kloxo-backend now and
	 * wait for the unit, instead of serializing this object to the backend
	 * (any failure there silently fell back to the non-root panel user).
	 * Returns false when it does not apply (remote server, no systemd, unit
	 * not installed): the caller then uses the generic driver sync.
	 */
	function runDirect($subaction)
	{
		$subaction = (string) $subaction;
		if (!in_array($subaction, array('start', 'stop', 'restart', 'toggle_state', 'toggle_boot_state'), true)) {
			return false;
		}
		$server = (isset($this->syncserver) && is_string($this->syncserver) && $this->syncserver !== '')
			? $this->syncserver : 'localhost';
		if (!isLocalhost($server) || !Service__Linux::hasSystemd() || Service__Linux::systemctlBin() === '') {
			return false;
		}
		$svc = isset($this->servicename) ? (string) $this->servicename : '';
		$unit = Service__Linux::resolveInstalledUnit($svc);
		if ($unit === '') {
			return false;
		}

		switch ($subaction) {
			case 'toggle_state':
				$act = $this->isOn('state') ? 'start' : 'stop';
				break;
			case 'toggle_boot_state':
				$act = $this->isOn('boot_state') ? 'enable' : 'disable';
				break;
			default:
				$act = $subaction;
		}

		$res = Service__Linux::controlUnit($act, $unit, 'localhost');
		if (empty($res['ok'])) {
			$why = trim(preg_replace('/\s+/', ' ', (string) ($res['err'] !== '' ? $res['err'] : $res['out'])) ?? '');
			if (strlen($why) > 500) {
				$why = substr($why, 0, 500);
			}
			throw new lxException('Could not ' . $act . ' service ' . $svc . ($why !== '' ? ': ' . $why : ''), '', $svc);
		}
		Service__Linux::waitForUnit($unit, $act);
		Service__Linux::clearShowCache();

		$this->state = Service__Linux::systemdShow($unit, 'ActiveState') === 'active' ? 'on' : 'off';
		$this->boot_state = Service__Linux::bootStateOn($unit) ? 'on' : 'off';
		if ($this->dbaction === 'clean') {
			$this->dbaction = 'update';
		}
		// write() persists state; nothing left for was() to sync.
		$this->subaction = null;

		return true;
	}

	static function createListAlist($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$alist[] = "a=list&c=$class";
		
		return $alist;
	}

	static function createListNlist($parent, $view)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$driverapp = $gbl->getSyncClass($parent->__masterserver, $parent->__readserver, 'service');

	//	$nlist["install_state"] = "5%";
		$nlist["boot_state"] = "5%";
		$nlist["state"] = "5%";
		$nlist["status_f"] = "12%";
	//	$nlist["nname"] = "10%";
	//	$nlist["syncserver"] = "10%";
		$nlist["servicename"] = "10%";

		$nlist["button_start_f"] = '5%';
		$nlist["button_stop_f"] = '5%';
		$nlist["button_restart_f"] = '5%';
		$nlist["description"] = "60%";

		return $nlist;
	}

	function isAction($var)
	{
		if ($var === 'state' || $var === 'boot_state') {
			if ($this->install_state === 'dull') {
				return false;
			}
		}

		$svc = isset($this->servicename) ? (string) $this->servicename : '';
		// service__linuxlib.php is included above; always evaluate protection.
		$protected = Service__Linux::isProtectedUnit($svc)
			|| Service__Linux::isSwitchProgramOnlyUnit($svc);
		// Keep Start/Stop/Restart icons for every installed row (blank cells look broken).
		// Sb / State stay view-only for panel-critical and Switch-Program-only units;
		// Stop/Restart still refuse in updateStop/updateRestart via assertMayControl.
		if ($protected && ($var === 'state' || $var === 'boot_state')) {
			return false;
		}

		return true;
	}

	function assertMayControl($act)
	{
		global $login;

		$svc = isset($this->servicename) ? (string) $this->servicename : '';
		$unit = Service__Linux::resolveInstalledUnit($svc);
		if ($unit === '') {
			$unit = $svc;
		}
		if (Service__Linux::isRemovedSysvLeftover($unit)) {
			// e.g. Exim after Switch Program picked Postfix: the package is gone, only the row stays
			throw new lxException("{$svc} is not installed (it was replaced in Switch Program); select it there to install it again", '', $svc);
		}
		if (Service__Linux::resolveInstalledUnit($svc) === ''
			&& self::alwaysListedService($svc)
			&& (!isset($this->install_state) || $this->install_state !== 'on')) {
			throw new lxException("{$svc} is not installed", '', $svc);
		}
		if (Service__Linux::mayControlUnit($unit, (string) $act)) {
			return;
		}
		if (Service__Linux::isSwitchProgramOnlyUnit($unit) || Service__Linux::isSwitchProgramOnlyUnit($svc)) {
			$msg = (is_object($login) && method_exists($login, 'getThrow'))
				? $login->getThrow('rspamd_switch_program_only')
				: 'Rspamd can only be enabled or disabled in Switch Program (not from Services)';
			throw new lxException($msg, '', $svc !== '' ? $svc : $unit);
		}
		$msg = (is_object($login) && method_exists($login, 'getThrow'))
			? $login->getThrow('cannot_control_critical_service')
			: 'cannot_control_critical_service';
		throw new lxException($msg, '', $svc !== '' ? $svc : $unit);
	}

	static function add($parent, $class, $param)
	{
		$param['syncserver'] = $parent->nname;
		$param['boot_state'] = 'on';

		$param['state'] = 'off';
		
		return $param;
	}

	static function addform($parent, $class, $typetd = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$driverapp = $gbl->getSyncClass($parent->__masterserver, $parent->__readserver, 'service');

		$list = kloxo_rl_driver($parent->__masterserver, $parent->__readserver, 'service', $driverapp, 'getServiceList', null);

		if (!is_array($list) || $list === array()) {
			$list = array('httpd', 'lxmail');
		}

		$vlist['servicename'] = array('s', $list);
		$vlist['description'] = array('m', null);

		$ret['variable'] = $vlist;
		$ret['action'] = "add";

		return $ret;
	}

	static function searchVar()
	{
		return "description";
	}

	function display($var)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($var === 'status_f') {
			$installed = isset($this->install_state) && $this->install_state === 'on';
			$active = isset($this->active_state) ? (string) $this->active_state : '';
			$sub = isset($this->sub_state) ? (string) $this->sub_state : '';
			if ($active === '' && isset($this->state) && $this->state === 'on') {
				$active = 'active';
			}

			return Service__Linux::formatStatus($active, $sub, $installed);
		}
		if ($var === 'state' || $var === 'boot_state') {
			if ($this->install_state === 'dull') {
				return 'dull';
			}
		}

		return parent::display($var);
	}

	function updateToggle_State($param)
	{
		// Turning a running critical unit off would stop Hiawatha / panel PHP
		// and take the UI down. MariaDB is not critical (panel DB is SQLite).
		$this->refreshLiveState();
		$next = $this->isOn('state') ? 'off' : 'on';
		$this->assertMayControl($next === 'on' ? 'start' : 'stop');
		$this->state = $next;
		$this->runServiceControl('toggle_state');

		return null;
	}

	function updateToggle_boot_state($param)
	{
		$this->refreshLiveState();
		$next = $this->isOn('boot_state') ? 'off' : 'on';
		$this->assertMayControl($next === 'on' ? 'enable' : 'disable');
		$this->boot_state = $next;
		$this->runServiceControl('toggle_boot_state');

		return null;
	}

	function updateStart($param)
	{
		$this->assertMayControl('start');
		$this->state = 'on';
		$this->runServiceControl('start');

		return null;
	}

	function updateStop($param)
	{
		$this->assertMayControl('stop');
		$this->state = 'off';
		$this->runServiceControl('stop');

		return null;
	}

	function updateRestart($param)
	{
		$this->assertMayControl('restart');
		$this->runServiceControl('restart');

		return null;
	}

	static function canGetSingle()
	{
		return true;
	}

	static function parseServiceNname($name)
	{
		$name = (string) $name;
		if (preg_match('/^(.+)___(.+)$/', $name, $m)) {
			return array($m[1], $m[2]);
		}

		return array($name, 'localhost');
	}

	static function isSafeServiceId($name)
	{
		return is_string($name) && $name !== '' && preg_match('/^[A-Za-z0-9_.:@+-]+$/', $name);
	}

	static function serverForParent($parent)
	{
		if (is_object($parent) && method_exists($parent, 'getClass')
			&& strtolower((string) $parent->getClass()) === 'pserver'
			&& isset($parent->nname) && self::isSafeServiceId($parent->nname)) {
			return $parent->nname;
		}

		return 'localhost';
	}

	static function initThisListRule($parent, $class)
	{
	}

	static function initThisObject($parent, $class, $name = null)
	{
		list($svc, $server) = self::parseServiceNname($name);
		if (!self::isSafeServiceId($svc)) {
			$svc = 'unknown';
		}
		if (!self::isSafeServiceId($server)) {
			$server = 'localhost';
		}

		$master = is_object($parent) && isset($parent->__masterserver) ? $parent->__masterserver : null;
		$nname = $svc . '___' . $server;
		$ob = new Service($master, $server, $nname);
		$row = null;

		try {
			$sql = new Sqlite($master, 'service');
			$res = $sql->getRows('nname', $nname);
			if (is_array($res) && isset($res[0]) && is_array($res[0])) {
				$row = $res[0];
			}
		} catch (Throwable $e) {
			$row = null;
		}

		if (is_array($row)) {
			$ob->setFromArray($row);
		} else {
			$ob->nname = $nname;
			$ob->servicename = $svc;
			$ob->syncserver = $server;
			$ob->parent_clname = 'pserver-' . $server;
			$ob->description = $svc;
			$ob->boot_state = 'off';
			$ob->state = 'off';
			$installed = class_exists('Service__Linux')
				? (Service__Linux::resolveInstalledUnit($svc) !== '')
				: (function_exists('isServiceExists') && isServiceExists($svc));
			$ob->install_state = $installed ? 'on' : 'dull';
			$ob->dbaction = 'clean';
		}

		try {
			$ob->refreshLiveState();
		} catch (Throwable $e) {
		}

		return $ob;
	}

	static function defaultServiceList()
	{
		return array(
			'nginx', 'apache2', 'bind9', 'knot', 'exim4', 'postfix', 'dovecot',
			'rspamd', 'mariadb', 'php-fpm', 'kloxo-php', 'hiawatha', 'pure-ftpd',
			'fail2ban', 'ufw', 'redis-server', 'kloxo-webcache', 'kloxo-webproxy',
			'kloxo-backend', 'kloxo-watchdog', 'kloxo-filegator',
		);
	}

	static function catalogServiceNames()
	{
		$names = self::defaultServiceList();
		$php = class_exists('Service__Linux') ? Service__Linux::phpFpmUnitNames() : array();
		if (is_array($php) && $php !== array()) {
			$names = array_values(array_filter($names, function ($n) {
				return $n !== 'php-fpm';
			}));
			foreach ($php as $u) {
				if (is_string($u) && $u !== '' && !in_array($u, $names, true)) {
					$names[] = $u;
				}
			}
		}

		return $names;
	}

	static function serviceDescription($svc)
	{
		global $sgbl;

		$svc = (string) $svc;
		if (isset($sgbl) && is_object($sgbl) && isset($sgbl->__var_service_desc[$svc])
			&& is_string($sgbl->__var_service_desc[$svc]) && $sgbl->__var_service_desc[$svc] !== '') {
			return $sgbl->__var_service_desc[$svc];
		}
		if (preg_match('/^php[0-9.]+-fpm$/', $svc) === 1) {
			return 'Php Fastcgi Process Manager';
		}

		return $svc;
	}

	/**
	 * Catalog names that stay on the Services list even when the package is not
	 * installed (dull row), matching the recovery console. Icons refuse until
	 * the unit is installed (Switch Program for Postfix/Apache/Knot).
	 */
	static function alwaysListedService($svc)
	{
		$svc = (string) $svc;
		if (in_array($svc, self::defaultServiceList(), true)) {
			return true;
		}

		return preg_match('/^php[0-9.]+-fpm$/', $svc) === 1;
	}

	static function onlyInstalledRows($rows)
	{
		$out = array();
		if (!is_array($rows)) {
			return $out;
		}
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$svc = isset($row['servicename']) ? (string) $row['servicename'] : '';
			if ($svc === '' && isset($row['nname']) && is_string($row['nname'])) {
				$parts = explode('___', $row['nname'], 2);
				$svc = $parts[0];
			}
			if ((isset($row['install_state']) && $row['install_state'] === 'on')
				|| self::alwaysListedService($svc)) {
				$out[] = $row;
			}
		}

		return $out;
	}

	static function initThisList($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$server = self::serverForParent($parent);
		$pcl = 'pserver-' . $server;
		$parentCl = (is_object($parent) && method_exists($parent, 'getClname'))
			? (string) $parent->getClname() : $pcl;

		$list = array();
		try {
			$sql = new Sqlite(is_object($parent) ? $parent->__masterserver : null, 'service');
			// Quoted equality via kloxo_sql_eq (security TT2).
			$parts = array(kloxo_sql_eq('syncserver', $server));
			if ($parentCl !== '' && $parentCl !== $pcl) {
				$parts[] = kloxo_sql_eq('parent_clname', $parentCl);
			}
			$parts[] = kloxo_sql_eq('parent_clname', $pcl);
			$got = $sql->getRowsWhere(implode(' OR ', $parts));
			if (is_array($got)) {
				$list = $got;
			}
		} catch (Throwable $e) {
			$list = array();
		}

		$nlist = array();
		foreach ($list as $l) {
			if (!is_array($l) || !isset($l['servicename'])) {
				continue;
			}
			if (!isset($l['nname']) || $l['nname'] === '') {
				$l['nname'] = $l['servicename'] . '___' . $server;
			}
			if (!isset($l['syncserver']) || $l['syncserver'] === '') {
				$l['syncserver'] = $server;
			}
			$nlist[$l['servicename']] = $l;
		}

		foreach (self::catalogServiceNames() as $svc) {
			if (isset($nlist[$svc])) {
				continue;
			}
			$nlist[$svc] = array(
				'nname' => $svc . '___' . $server,
				'servicename' => $svc,
				'syncserver' => $server,
				'parent_clname' => $pcl,
				'description' => self::serviceDescription($svc),
				'grepstring' => class_exists('Service__Linux')
					? Service__Linux::unitName($svc) : $svc,
				'boot_state' => 'off',
				'state' => 'off',
				'install_state' => 'dull',
				'status_f' => 'not installed',
			);
		}

		$master = is_object($parent) && isset($parent->__masterserver) ? $parent->__masterserver : null;
		$read = is_object($parent) && isset($parent->__readserver) ? $parent->__readserver : $server;
		$driverapp = null;
		try {
			$driverapp = $gbl->getSyncClass($master, $read, 'service');
		} catch (Throwable $e) {
			$driverapp = null;
		}

		$probed = self::probeServiceDetailsList($nlist, $server, $master, $read, $driverapp);

		return self::onlyInstalledRows(array_values(is_array($probed) ? $probed : array()));
	}

	/**
	 * Resolve install/active/boot state for the Services list.
	 *
	 * Localhost always probes via Service__Linux in-process: systemctl show is
	 * readable without root, and relying on kloxo-backend left every row as
	 * "not installed" whenever the RPC returned empty (driver missing, backend
	 * down, or auth failure) because the catalog seed is a non-empty array and
	 * skipped the local fallback.
	 *
	 * @param array<string,array> $nlist
	 * @return array<string,array>
	 */
	static function probeServiceDetailsList($nlist, $server, $master, $read, $driverapp)
	{
		if (!is_array($nlist) || $nlist === array()) {
			return array();
		}

		$localOk = function_exists('isLocalhost') ? isLocalhost($server) : ((string) $server === '' || (string) $server === 'localhost');
		if ($localOk) {
			try {
				return Service__Linux::getServiceDetails($nlist);
			} catch (Throwable $e) {
				return $nlist;
			}
		}

		$probed = $nlist;
		if ($driverapp) {
			try {
				$res = kloxo_rl_driver($master, $read, 'service', $driverapp, 'getServiceDetails', array($nlist));
				if (is_array($res) && $res !== array()) {
					$probed = $res;
				}
			} catch (Throwable $e) {
				$probed = $nlist;
			}
		}
		// Remote RPC empty / failed: keep the seed (cannot see the slave's units).
		return is_array($probed) ? $probed : $nlist;
	}
}

