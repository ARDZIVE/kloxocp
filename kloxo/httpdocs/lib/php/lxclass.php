<?php

class lxbackupmisc_b extends lxaclass
{
}

class vpsipaddress extends lxclass
{
	function get() { }

	function write() { }
}

#[AllowDynamicProperties]
abstract class Lxclass
{
	public $nname;

	public $__list_list;
	public $__virtual_list;
	public $__object_list;
	public $subaction;
	public $__session_id;

	public $dbaction = "clean";
	public $metadbaction = "all";

	static $__desc_parent_name_change = array("", "", "owner");
	static $__acdesc_update_commandcenter = array("", "", "command_center");
	static $__desc_ccenter_command = array("", "", "ccenter_command");
	static $__desc_confirm_f = array("", "", "Confirm");
	// "t" = named textarea (values round-trip on the form). Output/Error are
	// filled after Execute from stdout/stderr; kept as plain textareas.
	static $__desc_ccenter_output = array("t", "", "ccenter_output");
	static $__desc_ccenter_error = array("t", "", "ccenter_error");
	static $__acdesc_update_toggle_status = array("", "", "status");
	static $__acdesc_update_disable = array("", "", "disable");
	static $__acdesc_update_enable = array("", "", "enable");
	static $__acdesc_update_switchserver = array("", "", "switch_server");
	static $__acdesc_update_changeowner = array("", "", "change_owner");
	static $__acdesc_update_backup = array("", "", "get_backup");
	static $__acdesc_update_restore = array("", "", "restore");
	static $__acdesc_update_logout = array("", "", "logout");
	static $__acdesc_update_changenname = array("", "", "change_name");
	static $__desc_switch_happening_f = array("", "", "switch_status");
	static $__desc_server_detail_f = array("", "", "server_details");
	static $__desc_parent_clname = array("", "", "owner");
	static $__desc_license_o = array("", "", "owner");
	static $__desc_ddate = array("", "", "date");
	static $__desc_filter_view_quota = array("", "", "quota_view");
	static $__desc_filter_view_normal = array("", "", "normal_view");

	static $__desc_ccenter_standard = array("", "", "ccenter_standard");
	static $__desc_ccenter_restart = array("", "", "ccenter_restart");

	function __construct($masterserver, $readserver, $key)
	{
		global $login;

		$key = trim((string) $key);
		// FIXME
		$this->__virtual_list = array();

		if ($key === "") {
			$key = "______________";
		}

		$this->__class = strtolower(get_class($this));

		// Remove the ',' character, since it is used to separate teh delete list in forms. 
		// This is a hack, but there is no other way.. If ',' is left as it is, 
		// it becomes impossible to delete this element..... (later) throw an exception. 
		// If a variable is changed silently like this, it can cause unexpected sideffects.

		if (!csb($this->__class, "ffile") && !csb($this->__class, 'mailcontent')) {
			if (char_search_a($key, ",")) {
				throw new lxException($login->getThrow('name_can_not_contain_comma'), '', $key);
			}
			if (char_search_a($key, "'")) {
				throw new lxException($login->getThrow('name_can_not_contain_single_quote'), '', $key);
			}
			if (char_search_a($key, ")")) {
				throw new lxException($login->getThrow('name_can_not_contain_bracket'), '', $key);
			}

			if (char_search_a($key, "(")) {
				throw new lxException($login->getThrow('name_can_not_contain_bracket'), '', $key);
			}
			if (char_search_a($key, "+")) {
				throw new lxException($login->getThrow('name_can_not_contain_plus'), '', $key);
			}
			if (char_search_a($key, "&")) {
				throw new lxException($login->getThrow('name_can_not_contain_lessthan_greaterthan_or_and'), '', $key);
			}
			if (char_search_a($key, "<")) {
				throw new lxException($login->getThrow('name_can_not_contain_lessthan_greaterthan_or_and'), '', $key);
			}
			if (char_search_a($key, ">")) {
				throw new lxException($login->getThrow('name_can_not_contain_lessthan_greaterthan_or_and'), '', $key);
			}
		}

		if (!$readserver) {
			$readserver = 'localhost';
		}

		$this->cttype = strtolower(get_class($this));
		$this->nname = $key;
		$this->__masterserver = $masterserver;
		$this->__readserver = $readserver;
		$this->syncserver = $readserver;
	}

	function createDriverAppSpecific()
	{
		return false;
	}

	function getSyncServerForChild($class)
	{
		return $this->syncserver;
	}

	function inheritSyncServer($parent)
	{
		if ($this->inheritSynserverFromParent() && $parent) {
			if (!$this->isClass('ssession')) {
				$this->syncserver = $parent->getSyncServerForChild($this->getClass());
				log_log("syncserveriherit", "Adding syncserver $this->syncserver to $this->nname ".
					"{$this->getclass()} from {$parent->getClName()}");
			}
		}
	}

	static function isDatabase() { return false; }

	function createSyncClass()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$login) {
			return;
		}

		if (csa($this->syncserver, ",")) {
			return;
		}

		if ($sgbl->__var_no_sync) {
			return;
		}

		if ($this->get__table() === 'pserver') {
		//	debugBacktrace();
		}

		if (isLocalhost($this->__masterserver) && is_object($login)
			&& method_exists($login, 'isSuperClient') && $login->isSuperClient()) {
			return;
		}

		if ($this->createDriverAppSpecific()) {
			return;
		}

		$class = $this->get__table();

		$syncclass = $gbl->getSyncClass($this->__masterserver, $this->syncserver, $class);

		if ($syncclass) {
			$this->__driverappclass = $syncclass;
			$syncclass = $class . "__" . $syncclass;

			if (class_exists($syncclass)) {
				$this->driverApp = new $syncclass(null, null, $this->nname);
				$this->driverApp->main = $this;
			} else {
				// Driver removed (qmail/courier/ezmlm) or not written yet (Exim UI
				// drivers): a no-op driver, so do_remote never sees a missing driverApp.
				dprint("No driverApp class for {$class} {$syncclass}\n");
				$this->driverApp = new LxaClass(null, null, $this->nname);
				$this->driverApp->main = $this;
			}
		} else {
			$this->driverApp = new LxaClass(null, null, $this->nname);
			$this->driverApp->main = $this;
		}

	}

	abstract protected function get();

	abstract protected function write();

	function dosyncToSystem()
	{
		if (!isset($this->driverApp) || !is_object($this->driverApp)) {
			return;
		}

		return $this->driverApp->doSyncToSystem();
	}

	function setUpdateSubaction($val = null)
	{
		if ($this->dbaction === 'clean') {
			$this->dbaction = 'update';
			$this->subaction = $val;
		}

		if (!$val) {
			return;
		}

		if ($this->dbaction === 'update') {
			if (!$this->subaction) {
			//	dprint("Overwriting Old NULL subaction\n");
				$this->subaction = $val;
			} else {
			//	dprint("Old subaction {$this->subaction}.. Turning into array\n");
				if (!is_array($this->subaction)) {
					if ($this->subaction != $val) {
						$oldval = $this->subaction;
						$newar[] = $oldval;
						$newar[] = $val;
						$this->subaction = $newar;
					}
				} else {
					$this->subaction = array_push_unique($this->subaction, $val);
				}
			}
		}
	}

	function getPathFromName($var = 'nname')
	{
		return str_replace(" ", "", $this->$var);
	}

	function getQuotaAddList($k) { return null; }

	function getTitleWithSync($class = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($class) {
			$obj = $this->getObject($class);
		} else {
			$obj = $this;
			$class = $this->get__table();
		}

		if (!isset($obj->__driverappclass) || (string) $obj->__driverappclass === '') {
			try {
				$obj->createSyncClass();
			} catch (Throwable $e) {
				// title only
			}
		}

		$switch = '';
		if (isset($obj->olddeleteflag) && $obj->olddeleteflag === 'on') {
			$switch = '(Switching)';
		}

		$desc = function_exists('get_description') ? (string) get_description($class) : (string) $class;
		$desc = trim($desc);
		if ($desc === '') {
			$desc = (string) $class;
		}

		$driver = isset($obj->__driverappclass) ? trim((string) $obj->__driverappclass) : '';
		// Plain text only: section headers are htmlspecialchars()'d in
		// print_action_block. The old <span>… markup (and a mistyped </span>)
		// showed up as literal "Server <span title=…> » linux" on admin.
		$out = $desc;
		if ($switch !== '') {
			$out .= ' ' . $switch;
		}
		if ($driver !== '') {
			$where = '';
			if (function_exists('check_if_many_server') && check_if_many_server()
				&& isset($obj->syncserver) && (string) $obj->syncserver !== '') {
				$where = ' on ' . trim((string) $obj->syncserver);
			}
			$out .= ' » ' . $driver . $where;
		}

		return $out;
	}

	function substr($var, $a, $b) { return substr($this->$var, $a, $b); }

	function getShowInfo() { return null; }

	/**
	 * Safe predicate for filter_object_list (security F13).
	 * Only allow-listed $this->method("arg") forms — no arbitrary eval.
	 */
	function eeval($rule)
	{
		if (!is_string($rule)) {
			return false;
		}
		$rule = trim($rule);
		if (preg_match('/^\$this->(isOn|isOff)\("([A-Za-z0-9_]+)"\)$/', $rule, $m)) {
			$method = $m[1];
			return (bool) $this->$method($m[2]);
		}

		return false;
	}

	function syncToSystemCommon()
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Domain/Client Home show sets __var_no_sync so login->was() after
		// tiles must not rl_exec (that hung FPM until OOM). createSyncClass
		// already honored this flag; syncToSystem did not — until now.
		if (is_object($sgbl) && !empty($sgbl->__var_no_sync)) {
			dprint("Global __var_no_sync: not syncing {$this->get__table()}\n");

			return false;
		}

		// Don't sync if there is no subactiion for update..
		if ($this->dbaction === 'update' && !$this->subaction) {
			dprint("No subaction for update not syncing anymore {$this->get__table()}\n");
			return false;
		}

		if (lfile_exists("__path_program_etc/.writeonly")) {
			dprintr("Global Writonly Mode... Not syncing... \n");
			return false;
		}


		if ($this->isDisabled('syncserver')) {
			dprint("syncserver disabled syncing anymore\n");
			return false;
		}

		return $this->isSync();
	}

	// This should work for all normal purposes., 
	// If there is some multi server syncing for a single object like that what happens in dns and domainbackup, 
	// you can redefine sysnctosyste. Just call the common function at the beginning.
	function syncToSystem()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->syncToSystemCommon()) {
			$synclist = explode(",", $this->syncserver);

			foreach ($synclist as $s) {
				$s = trim($s);

				if ($s) {
					dprint("doing the real sync this {$this->nname} on server {$s}\n");
					$this->__var_syncserver = $s;
					$res = rl_exec_set(null, $s, $this);
				} else {
					$res = rl_exec_set(null, 'localhost', $this);
				}
			}

			return $res;
		}
	}

	function getCommandResource($resource)
	{
		return null;
	/*
		global $login;

		$list = $this->getList($resource);

		if (!$list) {
			throw new lxException($login->getThrow('no_resourceplan'), '', $resource);
		}

		$array = get_namelist_from_objectlist($list);

		return $array;
	*/
	}

	static function switchDriver($class, $old, $new)
	{
		//MR -- must be change because problem with template-based web config
		$oldc = kloxo_driver_class($class, $old);
		$newc = kloxo_driver_class($class, $new);
		if ($oldc !== null) {
			exec_class_method($oldc, "uninstallMe");
		}
		if ($newc !== null) {
			exec_class_method($newc, "installMe");
		}
	}

	function doCustomAction()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->isClass('ssession')) {
			return;
		}

		if ($this->isClass('general')) {
			return;
		}

		if ($this->isClass('sp_specialplay')) {
			return;
		}

		if ($this->isClass('sp_childspecialplay')) {
			return;
		}

		if ($this->isClass('notification')) {
			return;
		}

		if ($this->isClass('resourceplan')) {
			return;
		}

		$acto = $login->getObject('general')->customaction_b;

		$avar = array();

		if (!is_array($this->subaction)) {
			$avar[] = $this->subaction;
		} else {
			$avar = $this->subaction;
		}

		foreach($avar as $key => $value) {
			$var = "{$this->get__table()}__{$this->dbaction}__{$value}";

			if (isset($acto->$var) && $acto->$var) {
				$action = $acto->$var;
				// Argv arrays only — string shell lines refused (security VV4).
				if (is_array($action)) {
					lxshell_direct($action);
				} else {
					log_log('security', 'customaction general string exec refused (security VV4)');
				}
			}

			if (!$this->isClass('vps')) {
				return;
			}

			$sq = new Sqlite(null, 'customaction');

			// Quoted equality via kloxo_sql_and_eq (security UU2).
			if ($this->dbaction === 'add') {
				$query = kloxo_sql_and_eq(array(
					'action' => $this->dbaction,
					'class' => $this->getClass(),
				));
			} else {
				$query = kloxo_sql_and_eq(array(
					'action' => $this->dbaction,
					'subaction' => $this->subaction,
					'class' => $this->getClass(),
				));
			}

			$this->__var_custom_exec = null;

			dprint($query . "\n");

			$list = $sq->getRowsWhere($query);

			if (!$list) {
				return;
			}

			dprintr($list . "\n");

			foreach ($list as $k => $l) {
				$ex = $l['exec'] ?? null;
				// Argv arrays only — string shell lines refused (security VV4).
				if (!is_array($ex)) {
					log_log('security', 'customaction row string exec refused (security VV4)');
					continue;
				}
				if ($l['where_to_exec'] === 'master') {
					lxshell_direct($ex);
				} else {
					$this->__var_custom_exec = $ex;
				}
			}
		}
	}

	function isDisabled($var)
	{
		return (!$this->$var || $this->$var === '--Disabled--');
	}

	function displaySet($var, $val)
	{
		$this->$var = $val;
	}

	function getUSlashP($v)
	{
		$u = (isset($this->used) && is_object($this->used)) ? $this->used->$v : '0';
		$p = (isset($this->priv) && is_object($this->priv)) ? $this->priv->$v : 'Unlimited';
		if ($u === null || $u === '') {
			$u = '0';
		}
		if ($p === null || $p === '') {
			$p = 'Unlimited';
		}

		return "{$u}/{$p}";
	}

	function moreNotification()
	{
		return false;
	}

	function checkButton($var)
	{
		if (!isset($this->priv)) {
			return true;
		}

		return $this->priv->isOn($var);
	}

	function isSync()
	{
		if ($this->dbaction === 'update' && $this->subaction === 'collectquotaupdate') {
			return false;
		}

		return true;
	}

	function isParentList() { return false; }

	static function isHardRefresh() { return false; }

	static function isdefaultHardRefresh() { return false; }

	static function getDefaultValue($var)
	{
		if ($var === 'phpfcgi_flag' || strpos($var, 'easyinstaller') !== false) {
			return "Off";
		}

		return "On";
	}

	function checkIfSomeParent($clname)
	{
		if ($clname === 'client-admin') {
			return true;
		}

		$p = $this->getParentO();
		$pp = $p;

		while ($pp) {
			if ($pp->getClName() === $clname) {
				return true;
			}
			$pp = $pp->getParentO();
		}

		return false;
	}


	function isLogin()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this === $login) {
			return true;
		}

		return false;
	}


	final static function calldriverappFunc($class, $func)
	{
		global $gbl, $sgbl;

		print("I shouldn't get called\n");
		debugBacktrace();

		exit;

		$driverapp = $gbl->getSyncClass(null, null, $class);

		if (!$driverapp) {
			dprint("NO driverapp class for {$class}\n");

			return;
		}
		$class = $class . "_" . $driverapp;

		$start = 2;
		$transforming_func = null;
	
		//	$arglist = get_function_arglist($start, $transforming_func);

			$arglist = array();

			for ($i = $start; $i < func_num_args(); $i++) {
				$arglist[] = func_get_arg($i);
			}

		

		return call_user_func_array(array($class, $func), $arglist);
	}


	function createShowTypeList()
	{
		$list = null;

		if (isset($this->cttype)) {
			$list['cttype'] = null;
		}

		return $list;
	}

	function getVarDescrList($i = null)
	{
		$class = lget_class($this);
		$r = new ReflectionClass($class);

		// First pass to isolate teh _v_ variable
		$ret = null;

		foreach ($r->getProperties() as $s) {
			if (!csb($s->name, "__desc_")) {
				continue;
			}

			$descr = get_classvar_description($class, $s->name);
			$name = substr($s->name, 7);

			if ($i === null) {
				$ret[$name] = $descr;
			} else {
				$ret[$name] = $descr[$i];
			}

		}

		return $ret;
	}

	final function initThisDef()
	{
		$class = lget_class($this);

		// First pass to isolate _v_ variable
		$list = $this->getVarDescrList();
		$this->dbaction = 'add';

		foreach ((array)$list as $nname => $desc) {
			if (!csa($nname, "_v_")) {
				continue;
			}

			$name = substr($nname, 0, strpos($nname, "_v_"));

			if (isset($value[$name])) {
				continue;
			}

			$value[$name] = substr($nname, strpos($nname, "_v_") + 3);
		}

		foreach ((array)$list as $name => $descr) {
			if (cse($name, "_o")) {
				continue;
			}

			if (cse($name, "_l")) {
				continue;
			}

			if (cse($name, "_f")) {
				continue;
			}

			if (csa($name, "_v_")) {
				continue;
			}

			if (isset($this->$name)) {
				continue;
			}

			if (cse($name, "_b")) {
				$this->$name = new $name(null, null, $this->nname);
				$this->{$name}->initThisdef();

				continue;
			}

			if (cse($name, "_a")) {
				$this->$name = array();

				continue;
			}

			if (isset($value[$name])) {
				$this->$name = $value[$name];
			} else {
				if ($name === 'ddate') {
					$this->$name = time();
				} else {
					$des = $name;
					$desc = get_classvar_description($class, $des);

					if (is_array($desc) && isset($desc[0]) && csa($desc[0], 'q', 0)) {
						if (!isset($this->priv)) {
							$this->priv = new priv(null, null, $this->nname);
							$this->priv->__parent_o = $this;
						}

						if (!isset($this->used)) {
							$this->used = new Used(null, null, $this->nname);
							$this->used->__parent_o = $this;
						}
						if (cse($name, "_flag")) {
							$this->used->$name = '-';
							$this->priv->$name = 'on';
						} else {
							$this->priv->$name = 'Unlimited';
							$this->used->$name = 0;
						}
					} else if (is_array($desc) && isset($desc[0]) && csa($desc[0], 'Q')) {
						if (!isset($this->listpriv) || !is_object($this->listpriv)) {
							$this->listpriv = new ListPriv(null, null, $this->nname);
							$this->listpriv->__parent_o = $this;
						}
					} else {
						$this->$name = $this->defaultValue($name);
					}
				}
			}
		}

		// If it is pserver, then when it is initialized don't create the driver,
		// since the driver system is not in place at all.
		if ($this->get__table() !== 'pserver') {
			if ($this->hasDriverClass()) {
				$this->createSyncClass();
			}
		}

	//	print_time($this->get__table(), $this->get__table() . "jdflk");
	}

	final function isLocalhost($var = "syncserver")
	{
		global $gbl, $sgbl, $login, $ghtml;

		$cl = $this->get__table();

		if (isset($this->$var) && $this->$var && $this->$var !== "localhost") {
			return false;
		} else {
			return true;
		}
	}


	function fixSyncServer()
	{
		if (!$this->syncserver) {
			$this->syncserver = 'localhost';
		}
	}

	function getRealPserverList($role = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$list = $this->getVirtualList('pserver', $count);

		foreach ($list as $k => $l) {
			$pslist = get_namelist_from_objectlist($l->psrole_a);
			if ($role === 'dns') {
				if ($role && !array_search_bool('reversedns', $pslist) && !array_search_bool('dns', $pslist)) {
					unset($list[$k]);
				}
			} else {
				if ($role && !array_search_bool($role, $pslist)) {
					unset($list[$k]);
				}
			}
		}

		return $list;
	}

	function syncEntireObject()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->preSync();
		$this->doCustomAction();

		if ($this->isUnclean()) {

			$this->createExtraVariables();

			// Restore persists SQLite first. createExtraVariables can load
			// spam_o (and similar) after the tree was marked writeonly; a
			// backend sync of that child used to abort the domain write.
			// applyAfterRestore rebuilds web, DNS and mail.
			$restoreWrite = !empty($gbl->__restore_flag)
				|| $this->metadbaction === "writeonly";
			if (!$restoreWrite) {
				try {
					$res = $this->syncToSystem();
				} catch (Throwable $e) {
					throw $e;
				}

				// This is used in web to get the iis is which is generated only 
				// when you create the domain.
				$this->AddSyncReturn($res);
			}
		}

		// the children should only be synced AFTER the parent. 
		// This is actually self-evident now, especially since when we backup, a domain would be fully formed,
		// and thus adding spam BEFORE the mail is added is absurd.... 
		// But when deleting, it is the other way round. First the children should be deleted, 
		// and deleting the parent before the children can lead to some issues.

		foreach ((array)$this->__object_list as $variable) {
			$objname = "{$variable}_o";
			$obj = $this->$objname;

		//	dprint("my parent: {$this->__parent_o->nname}\n");

			// Big hack. When restoring parent_o is getting lost...

			if (!isset($obj->__parent_o) || !$obj->__parent_o) {
				$obj->__parent_o = $this;
			}
			if (is_object($obj) && $obj->metadbaction !== 'writeonly'
				&& empty($gbl->__restore_flag)) {
				$obj->syncEntireObject();
			}
		}

		$this->postSync();
	}

	function postSync() { }

	function preSync() { }

	function getAllDrivers()
	{
		$driverapp = $gbl->getSyncClass(null, $this->syncserver, $this->get__table());

		$driver = $gbl->driver['localhost'][$this->syncserver];

		$this->__var_driver_stuff = $driver;
	}

	// Adds the return of the synctosystem to $this...
	function AddSyncReturn($res)
	{
		if (!is_array($res)) {
			return;
		}

		foreach ($res as $k => $v) {
			if (csb($k, "__syncv_")) {
				$rk = strfrom($k, "__syncv_");
				$this->$rk = $v;
			}
		}
	}

	// The "if (!$var)" was removed because it was evaled as true when $var was 0.
	function setDefaultValue($var, $val)
	{
		if ($this->$var === "" || $this->$var === NULL) {
			$this->$var = $val;
		}
	}

	function writeEntireObject()
	{
		foreach ((array)$this->__object_list as $variable) {
			$objname = $variable . "_o";
			$obj = $this->$objname;

			if ($obj) {
				$obj->writeEntireObject();
			}
		}

		if ($this->get__table() === 'driver') {
			dprint("Driver {$this->dbaction}\n");
		}
		if ($this->isUnclean()) {
			dprint("Really Writing {$this->get__table()} {$this->nname}...dbaction... {$this->dbaction}\n");
			$this->write();
		}

		$this->writeAndSyncChildren();

		if ($this->dbaction === 'add') {
			try {
				$this->changeUsedFromParentAll();
			} catch (Throwable $e) {
				log_log('error', 'changeUsedFromParentAll after add: ' . $e->getMessage());
			}
		}

		// Quota used counters are strings in the DB; a TypeError here used to
		// toast after the row was already gone (delete client "worked" but
		// Admin Home showed Unsupported operand types: string + int).
		if ($this->dbaction === 'delete' && !$this->isClass('ssession')) {
			try {
				$this->changeUsedFromParentAll(-1);
			} catch (Throwable $e) {
				log_log('error', 'changeUsedFromParentAll after delete: ' . $e->getMessage());
			}
		}

		// Client delete wrote SQLite; if sync skipped (writeonly / backend
		// down), /home/<nname> would block recreating the same name. Queue a
		// leftover purge for kloxo-backend/watchdog (best-effort).
		if (($this->dbaction === 'delete' || $this->dbaction === 'delete_done')
			&& $this->isClass('client')
			&& function_exists('kloxo_queue_client_home_purge')) {
			try {
				kloxo_queue_client_home_purge((string) $this->nname);
			} catch (Throwable $e) {
				log_log('error', 'queue client home purge: ' . $e->getMessage());
			}
		}

		if ($this->dbaction !== "delete" && $this->dbaction !== "delete_done") {
			$this->dbaction = "clean";
		} else {
			$this->dbaction = "delete_done";
		}
	}

	function doWas()
	{
		$this->syncEntireObject();
		$this->writeEntireObject();
	}

	function isUnclean()
	{
		return !($this->dbaction === "clean" || $this->dbaction === "delete_done");
	}

	function checkNotSame($var, $list)
	{
		global $login;

		foreach ($list as $l) {
			if ($this->$l === $var[$l]) {
				throw new lxException($login->getThrow('no_change'), '', $var[$l]);
			}
		}
	}

	final function was()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->dbaction === "screwed") {
			return;
		}

		// Panel-DB-only actions (DNS template, password, …) already wrote
		// SQLite and set kloxo_skip_was. Never talk to kloxo-backend here —
		// that was the 20s busy-modal hang after a successful local save.
		if (function_exists('kloxo_should_skip_was') && kloxo_should_skip_was()) {
			try {
				$this->metadbaction = 'writeonly';
				$this->writeEntireObject();
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'skip-was local write: ' . $e->getMessage());
				}
			}
			$this->metadbaction = 'all';

			return;
		}

	//	dprint("Master: {$this->dbaction}: {$this->nname} {$this->getParentO()->nname} {$this->get__table()}\n");

		try {
			$this->doWas();
		} catch (Throwable $e) {
			$this->dbaction = "screwed";
			throw $e;
		}

		$this->metadbaction = 'all';
	}

	static function verify($var, $val)
	{
		dprint("{$var} {$val}\n");

		return $val;

	}

	static function defaultSortDir() { return "asc"; }

	static function defaultSort() { return "nname"; }

	function createExtraVariables() { }

	function getSortTop($direction) { return NULL; }

	static function perPage()
	{
		global $gbl, $sgbl, $login;

		return "20";
	}

	function isClient()
	{
		return (lget_class($this) === 'client');
	}

	function isGte($type)
	{
		global $gbl, $sgbl, $login, $ghtml;

	//	dprint($this->cttype.  "\n" . $type . "\n");

		if (!isset($sgbl->__var_cttype[$this->cttype])) {
			return true;
		} else {
			return ($sgbl->__var_cttype[$this->cttype] >= $sgbl->__var_cttype[$type]);
		}
	}

	function isGt($type)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!isset($sgbl->__var_cttype[$this->cttype])) {
			return true;
		} else {
			return ($sgbl->__var_cttype[$this->cttype] > $sgbl->__var_cttype[$type]);
		}
	}

	// Less than or equal to Admin...

	function isLteAdmin()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!isset($sgbl->__var_cttype[$this->cttype])) {
			return false;
		} else {
			return ($sgbl->__var_cttype[$this->cttype] <= $sgbl->__var_cttype['admin']);
		}
	}

	function isLte($type)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!isset($sgbl->__var_cttype[$this->cttype])) {
			return false;
		} else {
			return ($sgbl->__var_cttype[$this->cttype] <= $sgbl->__var_cttype[$type]);
		}
	}

	function isEq($type)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!isset($sgbl->__var_cttype[$this->cttype])) {
			return false;
		} else {
			return ($sgbl->__var_cttype[$this->cttype] === $sgbl->__var_cttype[$type]);
		}
	}

	function isWholeSale()
	{
		return $this->isLte('wholesale');
	}

	function isSuperClient()
	{
		return ($this->cttype === 'superclient');
	}

	function isSuperAdmin()
	{
		return ($this->cttype === 'superadmin');
	}

	function isAdmin()
	{
		return ($this->cttype === 'admin');
	}

	function isAdminReseller()
	{
		return ($this->cttype === "wholereseller" || $this->cttype === 'admin');
	}

	function isNotCustomer()
	{
		return $this->isLte('reseller');
	}

	function isCustomer()
	{
		return ($this->cttype === 'customer');
	}

	static function searchVar()
	{
		return "nname";
	}

	function isButton($name)
	{
		return true;

	}

	function isSelect()
	{
		return true;
	}

	// I am making it true for everything. That is, if an object is displayed on the system, it is selectable.
	function isTreeSelect()
	{
		return true;
	}

	final protected function initObjectIfUndef($class)
	{
		if (function_exists('kloxo_refuse_removed_page')) {
			kloxo_refuse_removed_page($class);
		}

		$objectname = $class . "_o";

		$this->__object_list = array_push_unique($this->__object_list, $class);

		if (isset($this->$objectname) && $this->$objectname != NULL) {
			return 0;
		}

		try {
			$name = exec_class_method($class, 'initThisObjectRule', $this, $class);

			if ($name) {
				$obj = new $class($this->__masterserver, $this->__readserver, $name);
				$obj->get();
			} else {
				$obj = exec_class_method($class, 'initThisObject', $this, $class);
			}
		} catch (Throwable $e) {
			log_log("error", "initThisObject {$class}: " . $e->getMessage());
			$obj = null;
			$name = null;
		}

		// If the object doesn't exist and is newly created, then assign it fully to the current guy.
		// Without this, it becomes impossible to delete the object if it doesn't exist in the db.
		if (!$obj) {
			$obj = new $class($this->__masterserver, $this->__readserver, $name);
			$obj->get();
		}

		// Just forcibly set the syncserver...
		$obj->inheritSyncServer($this);

		if ($obj->dbaction === 'add') {
			$obj->parent_clname = $this->getClName();

			if ($obj->nname !== '__tmp_lx_name__') {
				dprintr("Getobject Created the {$class} {$obj->nname} object fresh in {$this->getClName()} ...\n");
				debugBacktrace();
			}

			$obj->inheritSyncServer($this);
		}

		if ($obj) {
			$obj->__parent_o = $this;
		}

		$this->$objectname = $obj;
	}

	function getDbOrderLimit($filter, $count)
	{
		// Integer pages + sort allow-list (security VV2).
		$pagesize = isset($filter['pagesize']) ? (int) $filter['pagesize'] : 20;
		$pagenum = isset($filter['pagenum']) ? (int) $filter['pagenum'] : 1;
		if ($pagesize < 1) {
			$pagesize = 20;
		}
		if ($pagenum < 1) {
			$pagenum = 1;
		}
		$skiprows = $pagesize * ($pagenum - 1);

		if ($skiprows >= $count) {
			$skiprows = 0;
		}

		$sortby = isset($filter['sortby']) ? (string) $filter['sortby'] : 'nname';
		if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($sortby)) {
			$sortby = 'nname';
		}
		$sortdir = isset($filter['sortdir']) ? strtolower((string) $filter['sortdir']) : 'asc';
		if ($sortdir !== 'asc' && $sortdir !== 'desc') {
			$sortdir = 'asc';
		}

		$ret['sortby'] = $sortby;
		$ret['sortdir'] = $sortdir;
		$ret['revsortdir'] = ($sortdir === 'asc') ? 'desc' : 'asc';
		$ret['pagesize'] = $pagesize;
		$ret['skiprows'] = $skiprows;

		return $ret;
	}

	static function getdbFilter($filter = null, $class = null)
	{
		static $oplist = array('gt' => '>', 'lt' => '<', 'eq' => '=', 'ne' => '!=', 'cont' => 'LIKE');
		$total = null;

		foreach ((array)$filter as $key => $val) {
			if ($key === 'sortby' || $key === 'searchstring' || $key === 'sortdir' ||
				$key === 'pagenum' || $key === 'pagesize'
			) {
				continue;
			}

			if (char_search_a($key, "_o_")) {
				$var = substr($key, 0, strpos($key, "_o_"));
				$op = substr($key, strpos($key, "_o_") + 3);
				$var = (string) $var;
				$val = (string) $val;
				if (!isset($oplist[$op])) {
					continue;
				}
				// Ident + quote (security VV1).
				if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($var)) {
					continue;
				}

				if ($val !== '') {
					if ($val === '--any--') {
						continue;
					}

					if (cse($var, "_q")) {
						$qbase = strtil($var, "_q");
						if (!kloxo_sql_ident((string) $qbase)) {
							continue;
						}

						if ($val === 'overquota') {
							$total[] = "(priv_q_{$qbase} != 'Unlimited' AND (used_q_{$qbase} + 0) > (priv_q_{$qbase} + 0))";
						} else {
							$total[] = "(priv_q_{$qbase} = 'Unlimited' OR (used_q_{$qbase} + 0) <= (priv_q_{$qbase} + 0))";
						}

						continue;
					}
					if ($op === 'cont') {
						$raw = $val;
						$prefix = false;
						if ($raw !== '' && $raw[0] === '^') {
							$raw = substr($raw, 1);
							$prefix = true;
						}
						if (function_exists('kloxo_sql_like')) {
							$total[] = kloxo_sql_like($var, $raw, $prefix ? 'prefix' : 'contains');
						} else {
							$esc = function_exists('kloxo_sql_quote')
								? kloxo_sql_quote($raw)
								: str_replace("'", "''", $raw);
							$total[] = $prefix
								? "{$var} LIKE '{$esc}%'"
								: "{$var} LIKE '%{$esc}%'";
						}
						continue;
					}

					$esc = function_exists('kloxo_sql_quote')
						? kloxo_sql_quote($val)
						: str_replace("'", "''", $val);
					$total[] = "{$var} {$oplist[$op]} '{$esc}'";
				}
			} else {
				// Named hpfilter: allow-list key/val + rebuild clause (security WW3).
				$keyS = (string) $key;
				$valS = (string) $val;
				if (preg_match('/^[A-Za-z0-9_]+$/', $keyS) !== 1
					|| preg_match('/^[A-Za-z0-9_]+$/', $valS) !== 1) {
					continue;
				}
				$f = "__hpfilter_{$keyS}_{$valS}";
				$res = get_real_class_variable($class, $f);

				if (!is_array($res) || count($res) < 3) {
					continue;
				}
				$hf = (string) $res[0];
				$hop = (string) $res[1];
				$hval = trim((string) $res[2], "\"'");
				static $hpOps = array('=' => true, '!=' => true, '>' => true, '<' => true, 'LIKE' => true);
				if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident($hf) || !isset($hpOps[$hop])) {
					continue;
				}
				$esc = function_exists('kloxo_sql_quote')
					? kloxo_sql_quote($hval)
					: str_replace("'", "''", $hval);
				$total[] = "{$hf} {$hop} '{$esc}'";
			}
		}

		if (isset($filter['searchstring']) && $filter['searchstring']) {
			$svar = exec_class_method($class, 'searchVar');
			$svar = is_string($svar) ? $svar : '';
			if ($svar !== '' && function_exists('kloxo_sql_ident') && kloxo_sql_ident($svar)) {
				// Quoted LIKE (security VV1).
				if (function_exists('kloxo_sql_like')) {
					$total[] = kloxo_sql_like($svar, $filter['searchstring'], 'contains');
				} else {
					$esc = function_exists('kloxo_sql_quote')
						? kloxo_sql_quote($filter['searchstring'])
						: str_replace("'", "''", (string) $filter['searchstring']);
					$total[] = "{$svar} LIKE '%{$esc}%'";
				}
			}
		}

		$andstr = null;

		if ($total) {
			$andstr = implode(" AND  ", $total);
		}

		return $andstr;
	}

	function backupExtraVar(&$vlist) { }

	static function hasViews() { return false; }

	static function filterFunc($op, $oval, $val)
	{
		// No eval (security V6 / F13) — compare in PHP only.
		$oval = is_scalar($oval) ? (string) $oval : '';
		$val = is_scalar($val) ? (string) $val : '';
		$op = is_string($op) ? $op : '';

		if ($op === 'gt') {
			return $oval > $val;
		}
		if ($op === 'lt') {
			return $oval < $val;
		}
		if ($op === 'eq') {
			return $oval === $val;
		}
		if ($op === 'ne') {
			return $oval !== $val;
		}
		if ($op === 'cont') {
			return str_contains($oval, $val);
		}

		return false;
	}

	function isDisplay($filter = null)
	{
		global $gbl, $sgbl, $login;

		return true;

	// Dead filter/eval path removed (security JJ5).
	}

	static function isTreeForDelete()
	{
		return false;
	}

	function getDefaultQuery($class, $result)
	{
		$query = null;

		if (is_array($result)) {
			foreach ($result as &$k) {
				if (is_array($k)) {
					$k = implode(" ", $k);
				}
			}
			$query = implode(' ', $result);
			$query = "where ({$query})";
		} else {
			if ($result === '__v_table') {
				$query = "";
			}
		}

		return $query;
	}

	final protected function initListIfUndef($class)
	{
		if (function_exists('kloxo_refuse_removed_page')) {
			kloxo_refuse_removed_page($class);
		}

		$list = $class . "_l";
		$typevar = "__listtype_{$class}";
		$totalvar = "__virtualtotal_{$class}";

	//	list($iclass, $mclass, $rclass) = get_composite($class);
		$rclass = $class;

		// this is necessary. AFteare was the list is cleared. So if you want to do two wases in the same place
		$this->__list_list = array_push_unique($this->__list_list, $class);

		if (isset($this->$typevar) && ($this->$typevar === 'fullist')) {
			return;
		}

		if (!isset($this->$list)) {
			$this->$list = null;
		}

		$this->backuplist = $this->$list;

		if ($class === 'domaintraffic') {
			$rule = domaintraffic::initThisListRule($this, $class);
		} else {
			$rule = exec_class_method($rclass, 'initThisListRule', $this, $class);
		}

		if ($rule) {
			$query = $this->getDefaultQuery($class, $rule);
			$query .= "order by nname";

			$db = new Sqlite($this->__masterserver, $this->getTheTable($class));
			$res = $db->getRowsGeneric($query);

		} else {
			if ($class != "ssession") {
				dprint("Calling External Function to initialize {$class} list\n", 3);
			}

			try {
				$res = exec_class_method($rclass, 'initThisList', $this, $class);
			} catch (Throwable $e) {
				log_log("error", "initThisList {$rclass}: " . $e->getMessage());
				$res = array();
			}
		}

		$this->setListFromArray($this->__masterserver, $this->__readserver, $class, $res);

		foreach ((array)$this->backuplist as $v) {
			$this->{$list}[$v->nname] = $v;
		}

		$this->$typevar = 'fullist';

		if (!is_array($this->$list)) {
			$this->$list = array();
		}

		$this->$totalvar = kcount($this->$list);
	}

	final function getUrlIdentity()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$navig = $gbl->__navig;
		$navigmenu = $gbl->__navigmenu;

		$string = null;

		foreach ((array)$navigmenu as $k => $o) {
			if ($o[0] === 'show' && $o[1] === $this) {
				if (isset($navig[$k]['frm_o_o'])) {
					$string = $ghtml->get_get_from_post(null, $navig[$k]['frm_o_o']);
				} else {
					$string = 'login';
				}

				$string = fix_nname_to_be_variable($string);

				break;
			}
		}

		return $string;
	}

	function inNoBackuplist()
	{
	//	global $gbl, $sgbl, $login, $ghtml;
	}

	function loadBackupAll()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->inNoBackuplist()) {
			return;
		}

		$list = $this->getBackupChildList();

		dprint("I am : {$this->get__table()} {$this->nname}\n");

		if ($this->extraBackup()) {
			if (!isset($gbl->__var_objectbackuplist)) {
				$gbl->__var_objectbackuplist = array();
			}

			$gbl->__var_objectbackuplist[] = $this;
		}

		foreach ((array)$list as $c) {
			if (cse($c, "_l")) {
				$cn = $this->getChildNameFromDes($c);
				$clist = $this->getList($cn);

				foreach ((array)$clist as $ch) {
					$ch->__parent_o = $this;
					print("Setting parent of '{$ch->getClName()}' to '{$this->getClName()}'\n");

					log_log("backup", "Setting parent of '{$ch->getClName()}' to '{$this->getClName()}'");

					if ($ch->parent_clname && !$ch->isRightParent()) {
						unset($this->{$c}[$ch->nname]);

						continue;
					}

					$ch->loadBackupAll();
				}
			}

			if (cse($c, "_o")) {
				$cn = $this->getChildNameFromDes($c);

				if ($this->isRealChild($cn)) {
					$ch = $this->getObject($cn);

					if ($ch->dbaction === 'add') {
						$ch->dbaction = 'clean';
					}

					$ch->__parent_o = $this;

					if (!$ch->isRightParent()) {
						unset($this->$c);

						continue;
					}

					$ch->loadBackupAll();
				}
			}
		}
	}

	function isRealChild($c)
	{
		return true;
	}

	function getFilterVariableForThis($class)
	{
		$filtervar = "__filtervar_{$class}";

		if (isset($this->$filtervar)) {
			return $this->$filtervar;
		}

		$name = fix_nname_to_be_variable($this->nname);

		$id = "{$this->get__table()}_{$name}__{$class}";
		$this->$filtervar = $id;

		return $id;
	}

	final function getFilterForThis($class)
	{
		global $gbl, $sgbl, $login, $ghtml;

	//	list($iclass, $mclass, $rclass) = get_composite($class);

		$rclass = $class;
		$filtervar = "__hfilter_{$class}";

		if (isset($this->$filtervar)) {
			return $this->$filtervar;
		}

		$filter = null;

		$filtername = $this->getFilterVariableForThis($class);

		if (is_object($login) && $login->issetHpfilter($filtername)) {
			$filter = $login->getHPFilter($filtername);
		}

	//	dprint("hello: " . $filtername . "\n");

		if (!isset($filter['sortby'])) {
			$filter['sortby'] = exec_class_method($rclass, "defaultSort");
		}

		if (!isset($filter['pagenum'])) {
			$filter['pagenum'] = '1';
		}
		if (!isset($filter['pagesize'])) {
			$filter['pagesize'] = exec_class_method($rclass, 'perPage');
		}

		if (!isset($filter['sortdir'])) {
			$filter['sortdir'] = exec_class_method($rclass, "defaultSortDir");
		}

		$this->$filtervar = $filter;

		return $filter;
	}

	function canSeePserver()
	{
		if (!$this->isAdmin()) {
			return false;
		}

		if ($this->isAuxiliary()) {
			if ($this->__auxiliary_object->isOn('pserver_flag')) {
				return true;
			}

			return false;
		}

		return true;
	}

	function canAuxiliaryDelete()
	{
		if (!$this->isAuxiliary()) {
			return true;
		}

		return is_object($this->__auxiliary_object) && $this->__auxiliary_object->isOn('delete_flag');
	}

	function doGetHpf()
	{
		if ($this->isAuxiliary()) {
			return $this->__auxiliary_object->hpfilter;
		}

		return $this->hpfilter;
	}

	function doSetHpf($hpfilter)
	{
		if ($this->isAuxiliary()) {
			$this->__auxiliary_object->hpfilter = $hpfilter;

			return;
		}

		$this->hpfilter = $hpfilter;
	}

	function getHPFilter($fil = null, $var = null)
	{
		$hpfilter = $this->doGetHpf();

		if ($var == null && $fil === null) {
			return $hpfilter;
		}

		if ($var === null) {
			return $hpfilter[$fil];
		}

		return $hpfilter[$fil][$var];
	}

	function setupHpFilter($filter)
	{
		$hpfilter = $this->doGetHpf();

		foreach ($filter as $k => $v) {
			foreach ($v as $kk => $vv) {
				$hpfilter[$k][$kk] = $vv;
			}
		}

		$this->doSetHpf($hpfilter);
	}

	function hpfilterUnset($fil)
	{
		$hpfilter = $this->doGetHpf();
		unset($hpfilter[$fil]);
		$this->doSetHpf($hpfilter);
	}

	function issetHpFilter($fil = null, $var = null)
	{
		$hpfilter = $this->doGetHpf();

		if ($var == null && $fil === null) {
			return isset($hpfilter);
		}

		if ($var === null) {
			return isset($hpfilter[$fil]);
		}

		return isset($hpfilter[$fil][$var]);
	}


	final protected function initVirtualListIfUndef($class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$list = "{$class}_l";

	//	list($iclass, $mclass, $rclass) = get_composite($class);

		$rclass = $class;
		$this->__list_list = array_push_unique($this->__list_list, $class);

		$typevar = "__listtype_{$class}";
		$totalvar = "__virtualtotal_{$class}";

		if (!isset($this->$list)) {
			$this->$list = null;
		}

		if (isset($this->$typevar) && (($this->$typevar === 'fullist') || ($this->$typevar === 'virtuallist'))) {
			return $this->$totalvar;
		}

		$this->backuplist = $this->$list;

		if (($rule = exec_class_method($rclass, 'initThisListRule', $this, $class))) {
			$query = $this->getDefaultQuery($class, $rule);

		//	dprint($query . "\n");

			$filter = $this->getFilterForThis($class);
			$string = exec_class_method($rclass, "getdbFilter", $filter, $class);

			if ($string) {
				if ($query) {
					$query .= " AND {$string}";
				} else {
					$query .= " where {$string}";
				}
			}

		//	dprint($string . "\n");

			$db = new Sqlite($this->__masterserver, $this->getTheTable($rclass));

			$dummyPred = "nname != '__dummy__dummy__'";
			if ($query) {
				$countquery = $query . " AND {$dummyPred}";
			} else {
				$countquery = " where {$dummyPred}";
			}

			$table = $this->getTheTable($rclass);

			print_time('count');

		//	$db->rawquery("begin;");

			$countres = $db->rawquery("select count(*) from {$table} {$countquery}");
			if ($sgbl->__var_database_type === 'mysql') {
				$countres = $countres[0]['count(*)'];
			} else if ($sgbl->__var_database_type === 'mssql') {
				$countres = $countres[0]['computed'];
			} else {
				$countres = $countres[0]['count(*)'];
			}

		//	print_time('count', "CountResult");

			print_time('getdb');
			$f = $this->getDbOrderLimit($filter, $countres, $class);

			$table = $this->getTheTable($rclass);
			// sortby/sortdir already allow-listed in getDbOrderLimit (security VV2).
			$sortby = $f['sortby'];
			$sortdir = $f['sortdir'];
			$skiprows = (int) $f['skiprows'];
			$pagesize = (int) $f['pagesize'];
			$revsortdir = $f['revsortdir'];
			if (!function_exists('kloxo_sql_ident') || !kloxo_sql_ident((string) $table)) {
				$res = array();
			} else {
				if ($sgbl->__var_database_type === 'mysql') {
					$desc = get_classvar_description($class, $sortby);

					if (is_array($desc) && isset($desc[0]) && csa($desc[0], "q") && kloxo_sql_ident((string) $sortby)) {
						$sortby = "(used_q_{$sortby} + 0)";
					}

					$query = "select * from {$table} {$countquery} order by {$sortby} {$sortdir} limit {$skiprows}, {$pagesize}";
				} else if ($sgbl->__var_database_type === 'mssql') {
					$tot = $pagesize + $skiprows;
					$query = "select * from (select top {$pagesize} * from ( select top {$tot} * from {$table} {$countquery} order by {$sortby} {$sortdir} ) as t_{$table} order by {$sortby} {$revsortdir}) as t2_{$table} order by {$sortby} {$sortdir}";
				} else {
					// Panel lists run on SQLite. Quota and display headers are not real columns.
					if (function_exists('kloxo_sqlite_order_expr')) {
						$sortby = kloxo_sqlite_order_expr($class, (string) $sortby);
					}
					$query = "select * from {$table} {$countquery} order by {$sortby} {$sortdir} limit {$skiprows}, {$pagesize}";
				}

				$res = $db->rawQuery($query);
				// A bad ORDER BY makes SQLite return no rows while the count still says the clients exist.
				if ($sgbl->__var_database_type !== 'mysql' && $sgbl->__var_database_type !== 'mssql'
					&& (!is_array($res) || $res === array()) && (int) $countres > 0
					&& $sortby !== 'nname') {
					$query = "select * from {$table} {$countquery} order by nname {$sortdir} limit {$skiprows}, {$pagesize}";
					$res = $db->rawQuery($query);
				}
			}
		//	$db->rawquery("commit;");
		//	print_time('getdb', 'GetResult');

		} else {
			try {
				$res = exec_class_method($rclass, 'initThisList', $this, $class);
			} catch (Throwable $e) {
				log_log("error", "initThisList {$rclass}: " . $e->getMessage());
				$res = array();
			}
			$countres = is_countable($res) ? count($res) : 0;
		}

	//	$this->ApplyFilter($res);

		$this->setListFromArray($this->__masterserver, $this->__readserver, $class, $res);

		foreach ((array)$this->backuplist as $v) {
			$this->{$list}[$v->nname] = $v;
		}

		$this->$typevar = 'virtuallist';
		$this->$totalvar = $countres;

		return $countres;
	}

	function getHardProperty() { }

	function getParentClass($var = 'parent_clname')
	{
		$tvar = "__ptc_{$var}";

		if (isset($this->$tvar)) {
			return $this->$tvar;
		}

		list($pclass, $pname) = getParentNameAndClass($this->$var);
		$this->$tvar = $pclass;

		return $pclass;
	}

	function getParentName($var = 'parent_clname')
	{
		$tvar = "__ptn_{$var}";
		list($pclass, $pname) = getParentNameAndClass($this->$var);
		$this->$tvar = $pname;

		return $pname;
	}

	function getSpecialname()
	{
		if (csa($this->nname, "_s_vv_p_")) {
			list($pclass, $pname) = explode("_s_vv_p_", $this->nname);

			return $pname;
		} else {
			return $this->nname;
		}
	}

	function getClName()
	{
		return "{$this->get__table()}-{$this->nname}";
	}

	final protected function setListFromArray($masterserver, $readserver, $class, $result, $force = false)
	{
		if (function_exists('kloxo_refuse_removed_page')) {
			kloxo_refuse_removed_page($class);
		}

	//	list($iclass, $mclass, $rclass) = get_composite($class);
		$rclass = $class;
		$list = "{$class}_l";

		if (!is_array($this->$list)) {
			$this->$list = array();
		}

		if (!is_array($result) || $result === array()) {
			return;
		}

		$al = array();
		foreach ($result as $row) {
			if (!is_array($row) || !isset($row['nname'])) {
				continue;
			}
			if ((string) $row['nname'] === '__dummy__dummy__') {
				continue;
			}
			$al[$row['nname']] = new $rclass($masterserver, $readserver, $row['nname']);

			if ($force) {
				$al[$row['nname']]->setFromArray($row);
			} else {
				$al[$row['nname']]->setFromArray($row);

				if ($al[$row['nname']]->hasDriverClass()) {
					$al[$row['nname']]->createSyncClass();
				}
			}

		}

		$this->$list = $al;
	}

	function isRightParent()
	{
		$v = ($this->getParentO()->getClname() === $this->parent_clname);
		$vvv = ($this->getParentO()->getClname() === $this->nname);
		// hack
		$mailf = ($this->getParentO()->isClient() && $this->isClass('mailaccount'));
		$mailfo = ($this->getParentO()->isClient() && $this->isClass('mailforward'));
		$addonfo = ($this->getParentO()->isClient() && $this->isClass('addondomain'));
		$mlist = ($this->getParentO()->isClient() && $this->isClass('mailinglist'));

		return $v || $vvv || $mailf || $mailfo || $addonfo || $mlist;
	}

	function getLimitOrPermissionUrl(&$alist)
	{
		if ($this->isLteAdmin()) {
			return;
		}
		if ($this->isLogin()) {
		//	$alist[] = "a=list&c=permission";
		} else {
			if ($this->doesHaveTemplate()) {
			}
		}
	}

	function doesHaveTemplate()
	{
		$v = $this->get__table();

		if (class_exists("{$this->get__table()}template")) {
			return true;
		} else {
			return false;
		}
	}

	final function addEobject($obj)
	{
		$class = "exx{$this->getClass()}";
		$this->addObject($class, $obj);
	}

	final function getEobject()
	{
		$class = "exx{$this->getClass()}";

		return getObject($class);
	}

	final function delFromList($class, $ll)
	{
		global $login;

		if (cse($class, "_a")) {
			$dellistvar = "__t_delete_{$class}_list";
			// Calling this buggers update... the security checks r in there....
			$this->update("delete", null);
			$this->setUpdateSubaction("delete_{$class}");

			if (!isset($this->$dellistvar)) {
				$this->$dellistvar = null;
			}

			foreach ($ll as $l) {
				$this->{$dellistvar}[] = $this->{$class}[$l];

				// Hack... Temporirily creating parent_o for the quota updation in parent to take place...
				$this->{$class}[$l]->__parent_o = $this;
				$this->{$class}[$l]->delete();

				unset($this->{$class}[$l]);
			}
		} else {
			foreach ($ll as $l) {
				$obj = $this->getFromList($class, $l);

				if (!$obj) {
					throw new lxException($login->getThrow('no_object'), '', $l);
				}

				$obj->update("delete", null);
				$obj->delete();
			}
		}
	}

	function getStubUrl($name) { return null; }

	final function addObject($class, $obj)
	{
		$object = "{$class}_o";
		$this->$object = $obj;
		$obj->__parent_o = $this;

		if (!isset($obj->parent_clname)) {
			$obj->parent_clname = $this->getClName();
		}

		$this->__object_list = array_push_unique($this->__object_list, $class);
	}

	function findLeastId($listclass)
	{
	}

	final function addToList($class, $object)
	{
		global $login;

		if (cse($class, "_a")) {
			$this->{$class}[$object->nname] = $object;
			$newvvar = "__t_new_{$class}_list";
			$this->{$newvvar}[$object->nname] = $object;
			$this->setUpdateSubaction('add_' . $class);

			return;
		}

		$this->__list_list = array_push_unique($this->__list_list, $class);
		$object->__parent_o = $this;

		$list = "{$class}_l";

	//	$this->initListIfUndef($class);

		if (!isset($this->$list)) {
			$this->$list = null;
		}

		if (isset($this->{$list}[$object->nname])) {
			throw new lxException($login->getThrow("already exists"), '', "{$object->nname} in {$list} in {$this->nname}");
		}

		$this->{$list}[$object->nname] = $object;

		return 1;
	}

	final function getObject($class)
	{
		$object = "{$class}_o";
		$this->checkForDescribed($class, "o");

		$this->initObjectIfUndef($class);

		if ($this->$object) {
			$this->$object->__parent_o = $this;
		}

		return $this->$object;
	}

	final function getFromVirtualList($class, $name)
	{
		$list = "{$class}_l";
		$func = "get{$class}FromVirtualList";

		if (method_exists($this, $func)) {
			$obj = $this->$func($name);

			if (!$obj->isNonExistant()) {
				$this->__list_list = array_push_unique($this->__list_list, $class);

				if (!isset($this->$list)) {
					$this->$list = null;
				}

				$this->{$list}[$name] = $obj;
			}

			return $obj;
		}

		return null;
	}

	function isNonExistant()
	{
		return (isset($this->status) && $this->status === 'nonexistant');
	}

	function isContactable()
	{
		return false;
	}

	static function resolve_class_heirarchy($class, $property, &$dclass, &$dproperty)
	{
		$dclass = $class;
		$dproperty = $property;

		if (csa($property, "_s_") || csa($property, "-")) {
			if (csa($property, "_s_")) {
				$list = explode('_s_', $property);
			} else {
				$list = explode("-", $property);
			}
			$dproperty = $list[count($list) - 1];
			unset($list[count($list) - 1]);
			$dclass = implode('_s_', $list);
		}
	}

	static function resolve_class_differences($class, $property, &$dclass, &$dproperty)
	{
		$dclass = $class;
		$dproperty = $property;

		if (csa($property, "_s_") || csa($property, "-")) {
			if (csa($property, "_s_")) {
				$list = explode('_s_', $property);
			} else {
				$list = explode("-", $property);
			}

			$dclass = $list[count($list) - 2];
			$dproperty = $list[count($list) - 1];
		}
	}

	function getClientParentO()
	{
		$pp = $this;

		while ($pp) {
			if ($pp->isLxclient()) {
				return $pp;
			}

			$pp = $pp->getParentO();
		}

		return null;
	}

	function getRealClientParentO()
	{
		$pp = $this;

		while ($pp) {
			if ($pp->get__table() === 'client') {
				return $pp;
			}

			$pp = $pp->getParentO();
		}

		return null;
	}

	function getAllChildrenAndParents($alltag)
	{
		$list = null;
		$pp = $this;
		$i = 0;

		while ($pp) {
			$i++;
			$class = $pp->get__table();

			if (!$pp->isLxclient()) {
				$pp = $pp->getParentO();

				continue;
			}

			if ($pp !== $this) {
				$list[$pp->getClName()] = "{$pp->nname} ({$class})";
			}

			if ($i > 10) {
				exit;
			}

			$pp = $pp->getParentO();
		}

		if ($list) {
			$list = array_reverse($list);
		}

		$list[$alltag['key']] = $alltag['val'];

		$cl = $this->getChildListFilter('L');

		foreach ($cl as &$c) {
			$c = $this->getChildNameFromDes($c);
			$child = $this->getVirtualList($c, $count);

			foreach ((array)$child as $q) {
				$list[$q->getClName()] = "$q->nname ({$q->get__table()})";
			}
		}

		return $list;
	}

	function isRootClient()
	{
		if (isset($this->cttype) && ($this->cttype === 'admin' || $this->cttype === 'superadmin')) {
			return true;
		}
		try {
			if (method_exists($this, 'isAdmin') && $this->isAdmin()) {
				return true;
			}
		} catch (Throwable $e) {
		}
		$table = '';
		try {
			$table = (string) $this->get__table();
		} catch (Throwable $e) {
		}
		$nname = isset($this->nname) ? (string) $this->nname : '';

		return ($table === 'client' && ($nname === 'admin' || $this->getClName() === 'client-admin'));
	}

	function getTrueParentO()
	{
	//	dprint("Class: . " . $this->get__table() . "\n");

		// DOn't pointlessly load objects from the db.
		if ($this->__parent_o && is_object($this->__parent_o) && ($this->__parent_o->getClName() === $this->parent_clname)) {
			$this->__true_parent_o = $this->__parent_o;

			return $this->__true_parent_o;
		}

		if (isset($this->__true_parent_o) && $this->__true_parent_o) {
			return $this->__true_parent_o;
		}

		if ($this->isRootClient()) {
			return null;
		}

		if (!$this->parent_clname) {
			return $this->getParentO();
		}

		list ($pclass, $pname) = getParentNameAndClass($this->parent_clname);

		$parent = new $pclass($this->__masterserver, $this->__readserver, $pname);
		$parent->get();

		if ($parent->dbaction === 'add') {
			$this->__true_parent_o = $this->getParentO();
			return $this->getParentO();
		}

		$this->__true_parent_o = $parent;

		return $parent;
	}

	static function defaultParentClass($parent) { return null; }

	function getParentO()
	{
	//	dprint("Class: . " . $this->get__table() . "\n");

		if (isset($this->__parent_o) && $this->__parent_o) {
			return $this->__parent_o;
		}

		if ($this->isRootClient()) {
			return null;
		}

		if (!$this->parent_clname) {
			dprint("$this->nname doesn't have parent_clname\n");

			return null;
		}

		list ($pclass, $pname) = getParentNameAndClass($this->parent_clname);

		$parent = new $pclass($this->__masterserver, $this->__readserver, $pname);
		$parent->get();
		$this->__parent_o = $parent;

		return $parent;
	}

	// Used mainly in gbl to get some global resources like resource plans.
	final function getIt($master, $class, $name)
	{
		if (!$master) {
			$master = 'localhost';
		}

		$list = $master . $class . "_lo";

		if (!isset($this->$list)) {
			$this->$list = null;
		}

		if (isset($this->{$list}[$name])) {
			return $this->{$list}[$name];
		}

		if (function_exists('kloxo_refuse_removed_page')) {
			kloxo_refuse_removed_page($class);
		}

		$ob = new $class($master, $master, $name);
		$ob->get();

		$this->{$list}[$name] = $ob;

		return $ob;
	}

	function getTheTable($class)
	{
		$table = get_class_variable($class, "__table");

		if (!$table) {
			$table = $class;
		}

		return $table;
	}

	static function addCommand($parent, $class, $p)
	{
		if (isset($p['name'])) {
			$param['nname'] = $p['name'];
		}

		foreach ($p as $k => $v) {
			if (csb($k, "v-")) {
				$kk = strfrom($k, "v-");
				$param[$kk] = $v;
			}
		}

		return $param;
	}

	function commandUpdate($subaction, $param)
	{
		return $param;
	}

	final function getFromList($class, $name)
	{
		global $login;

		if (cse($class, "_a")) {
			return $this->{$class}[$name];
		}

		// A small hack.. If asked for the same object, return ourselves. This is the best way to do it.. 
		// I think this does not really break teh conceptual integrity. Every object must have itself as a virtual entity. 
		// Even if it is not there in the list, it should be gettable.... The only question is the uniqueness. 
		// BUt our model of unique nname makes sure of that too...
		if (($class === lget_class($this)) && $name === $this->nname) {
			return $this;
		}

		// A virtual list concept only implemented and need in ffile. This allows us to get an object without initializing the whole list.
		$this->__list_list = array_push_unique($this->__list_list, $class);

		$ret = $this->getFromVirtualList($class, $name);

		if ($ret) {
			$ret->__parent_o = $this;

			return $ret;
		}

		$name = str_replace("'", "", $name);

		if (function_exists('kloxo_refuse_removed_page')) {
			kloxo_refuse_removed_page($class);
		}

		$list = "{$class}_l";

		if (!isset($this->$list)) {
			$this->$list = null;
		//	throw new lxException($login->getThrow("class_is_null"), '', "{get_class($this)}:{$list}");
		}

		// Very important. If it is already set, then don't ever load it from the database.
		if (isset($this->{$list}[$name])) {
			$object = $this->{$list}[$name];

			return $object;
		}

		if (exec_class_method($class, 'canGetSingle')) {

			if (isset($this->{$list}[$name])) {
				return $this->{$list}[$name];
			}

			$rule = exec_class_method($class, 'initThisListRule', $this, $class);

			if ($rule) {
				$query = $this->getDefaultQuery($class, $rule);

				if ($query) {
					$query .= " AND nname = '{$name}'";
				} else {
					$query .= "where nname = '{$name}'";
				}

				$db = new Sqlite($this->__masterserver, $this->getTheTable($class));
				$res = $db->getRowsGeneric($query);

				if (!$res) {
					// Tickets, messages and replies must not open as an empty stub:
					// a typed URL used to skip the list rule and still load the conversation.
					if ($class === 'ticket' || $class === 'smessage' || $class === 'tickethistory') {
						throw new lxException($login->getThrow("no_element"), '', "{$name} in {$this->getClass()}:{$this->nname} {$list}");
					}
					// MR -- disabled it - may trouble for delete domain (for example)
				//	throw new lxException($login->getThrow("no_element"), '', "{$name} in {$this->getClass()}:{$this->nname} {$list}");
				}

				$obj = new $class($this->__masterserver, $this->__readserver, $name);
				if (is_array($res) && isset($res[0]) && is_array($res[0])) {
					$obj->setFromArray($res[0]);
				}
				$this->{$list}[$name] = $obj;
			} else {
				try {
					$this->{$list}[$name] = exec_class_method($class, 'initThisObject', $this, $class, $name);
				} catch (Throwable $e) {
					log_log("error", "initThisObject {$class}: " . $e->getMessage());
					$this->{$list}[$name] = new $class($this->__masterserver, $this->__readserver, $name);
				}
			}
		} else {
			$this->initListIfUndef($class);

			if (!$this->$list) {
				$this->$list = null;
			//	throw new lxException($login->getThrow("class_is_null"), '', "{get_class($this)}:{$list}");
			}
		}

		if (isset($this->{$list}[$name])) {
			// The virtual objects already has a __parent_o, and so we shouldn't add our own __parent_o
			if (!$this->isVirtual($class)) {
				$this->{$list}[$name]->__parent_o = $this;
			}
			$this->{$list}[$name]->postRead();

			return $this->{$list}[$name];
		} else {
			throw new lxException($login->getThrow("no_element"), '', "{$name} in {$this->getClass()}:{$this->nname} {$list}");
		}
	}

	final function hasExceededQuota($var)
	{
		if ($this->priv->$var === "Unlimited" || $this->used->$var < $this->priv->$var) {
			return false;
		} else {
			return true;
		}
	}


	function postRead()
	{
	}

	final function clearList($class)
	{
		$list = "{$class}_l";

		$this->$list = null;

		unset($this->$list);
	}

	function __sleep()
	{
		// Clearing certain variables.
		$this->__parent_o = null;
		$this->__old_used = null;
		$this->__virtual_list = array();

		unset($this->__parent_o);

		$res = get_object_vars($this);
	//	unset($res[1]);
	//	unset($res[0]);
		$keys = array_keys($res);

		return $keys;
	}

	function getPlanList()
	{
		global $login;

		$planlist = $this->getList('resourceplan');

		if (!$planlist) {
			throw new lxException($login->getThrow("no_resourceplan"));
		}

		$planlist = get_namelist_from_objectlist($planlist);

		return $planlist;
	}

	static function canGetSingle()
	{
		return false;
	}

	function isSingleObject($class)
	{
		$v = "__desc_{$class}_o";

		return get_class_variable($this->getClass(), $v);
	}

	final function getList($class)
	{
		if (cse($class, "_a")) {
			$v = isset($this->$class) ? $this->$class : null;

			return is_array($v) ? $v : array();
		}

		$this->checkForDescribed($class, "l");
		$list = "{$class}_l";

		$this->initListIfUndef($class);

		if (!is_array($this->$list)) {
			$this->$list = array();
		}

		// Setting the parent Forcibly.... Php screws up recursion.. 
		// This should have only been done in the initlistifundef and only the first time, 
		// but there u fucking have it.. Stupid php..
		foreach ($this->$list as $o) {
			if (is_object($o)) {
				$o->__parent_o = $this;
			}
		}

		return $this->$list;
	}

	// This functions makes sure that all the objects are defined properly. 
	// This is necessary since these definitions are used to determine the actions on the object when 
	// the parent gets deleted, toggled added etc. This makes sure that we don't have children 
	// whose properties are not properly described.
	function checkForDescribed($class, $type)
	{
		$desc = "{$class}_{$type}";

		if (!get_classvar_description($this->get__table(), $desc)) {
			dprint("Trying to init a nondescribed Class {$class} as {$type} in {$this->get__table()}: {$this->nname}\n");
		}
	}

	static function getExtraParameters($parent, $list) { }

	final function getVirtualList($class, &$count, $sortby = null, $sortdir = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

	//	list($iclass, $mclass, $rclass) = get_composite($class);
		$rclass = $class;

		if (!cse($class, "_a")) {
			$this->checkForDescribed($class, "l");
		}

		$ifdb = exec_class_method($rclass, "canGetSingle");

		$newres = array();

		if (!$ifdb) {
			if (cse($class, "_a")) {
				$res = isset($this->$class) ? $this->$class : array();
			} else {
				$res = $this->getList($class);
			}

			if (!is_array($res)) {
				$res = array();
			}

			foreach ($res as $k => $r) {
				if (!is_object($r)) {
					unset($res[$k]);
				}
			}

			// Mailcontent::initThisList already returned this page and the full count.
			if ($class === 'mailcontent' && Mailcontent::$paged) {
				$count = Mailcontent::$pageTotal;
				foreach ((array) $res as $row) {
					if (is_object($row)) {
						$newres[$row->nname] = $row;
					}
				}

				return $newres;
			}

			$filter = $this->getFilterForThis($class);
			if (!is_array($filter)) {
				$filter = array();
			}
			if (!isset($filter['pagesize']) || !(int)$filter['pagesize']) {
				$filter['pagesize'] = (int) exec_class_method($rclass, 'perPage');
				if (!$filter['pagesize']) {
					$filter['pagesize'] = 20;
				}
			}
			if (!isset($filter['pagenum']) || !(int)$filter['pagenum']) {
				$filter['pagenum'] = 1;
			}
			$filtername = $this->getFilterVariableForThis($class);

			if (isset($filter['sortby'])) {
				$sortby = $filter['sortby'];
			}

			if (isset($filter['sortdir'])) {
				$sortdir = $filter['sortdir'];
			}

			if ($sortby) {
				$__tvar = "__sortby_{$class}";

				if (!isset($this->$__tvar) || $this->{"__sortby_{$class}"} != $sortby || $this->__sortdir != $sortdir) {
					$this->__sortby = $sortby;
					$this->__sortdir = $sortdir;
					$this->$__tvar = $sortby;
					if ($res && $sortby) {
						uasort($res, array($this, "_compare"));
					}
				}
			}

			$var = exec_class_method($rclass, 'searchVar');

			foreach ((array)$res as $k => $r) {
				if (!is_object($r) || !method_exists($r, 'isDisplay') || !$r->isDisplay()) {
					unset($res[$k]);

					continue;
				}

				if (isset($filter['searchstring']) && $filter['searchstring']) {
					if (!csa($r->$var, $filter['searchstring'])) {
						unset($res[$k]);
					}
				}
			}

			$count = kcount($res);

			$n = 0;

			foreach ((array)$res as $row) {
				if ($n < $filter['pagesize'] * ($filter['pagenum'] - 1)) {
					$n++;
					continue;
				}

				$n++;
				$newres[$row->nname] = $row;

				if ($n === $filter['pagesize'] * $filter['pagenum']) {
					break;
				}
			}

			return $newres;
		}

		$list = "{$class}_l";

		$count = $this->initVirtualListIfUndef($class);

		if (cse($class, "_a")) {
			$v = isset($this->$class) ? $this->$class : array();

			return is_array($v) ? $v : array();
		}

		// Setting the parent Forcibly.... Php screws up recursion.. 
		// This should have only been done in the initlistifundef and only the first time, 
		// but there u fucking have it.. Stupid php..
		foreach ((array)$this->$list as $o) {
			$o->__parent_o = $this;
		}

		return $this->$list;
	}

	// Hack ahack hack ...
	function setDbactionForRestoreChild($trulist, $real = false)
	{
		global $gbl, $sgbl, $login, $ghtml;
	}

	function AddToArrayObjectList($class, $objectlist)
	{
		$myobjlist = $this->$class;
		$var = "__t_new_{$class}_list";

		if ($myobjlist) {
			$__t_newobjlist = null;

			if ($this->$var) {
				$__t_newobjlist = $this->$var;
			}

			foreach ((array)$objectlist as $o) {
				// This seems to happen with the old dns records a_rec_a etc, 
				// which were removed from the dns. I encountered because I restored a very old backup.
				if (!isset($o->nname)) {
					continue;
				}

				if (!isset($myobjlist[$o->nname])) {
					$myobjlist[$o->nname] = $o;
					$__t_newobjlist[$o->nname] = $o;
				}
			}

			$this->$class = $myobjlist;
			$this->$var = $__t_newobjlist;
		} else {
			$this->$class = $objectlist;
			$this->$var = $objectlist;
		}
	}

	function hasFileResource() { return false; }

	function hasFunctions() { return false; }

	function getAnyErrorMessage()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->isLogin() && $this->isLxclient() && !isset($ghtml->__http_vars['frm_emessage'])) {
			if (($count = $this->checkMessageUnread())) {
				$ghtml->__http_vars['frm_smessage'] = 'you_have_unread_message';
				$ghtml->__http_vars['frm_m_smessage_data'] = $count;
			}

			if ($this->isContactable()) {
				if (!$this->contactemail) {
					$ghtml->__http_vars['frm_smessage'] = 'contact_not_set';
				} else if (!validate_email($this->contactemail)) {
					$ghtml->__http_vars['frm_smessage'] = 'contact_set_but_not_correct';
				}
			}

			if ($sgbl->isLxlabsClient()) {
				$invoice = $login->getLastInvoice();
				if ($invoice && $invoice->getTotalPaid() == 0) {
					$url = "a=show&k[class]=invoice&k[nname]=$invoice->nname";
					$url = $ghtml->getFullUrl($url);
					$ghtml->__http_vars['frm_emessage'] = 'invoice_not_paid';
					$ghtml->__http_vars['frm_m_emessage_data'] = $invoice->nname;
				}
			}
		}
	}

	function object_print()
	{
		static $tab;
		$tab .= " ";
		$cl = $this->getBackupChildList();

		foreach ((array)$cl as $c) {
			if (cse($c, "_l")) {
				if ($this->$c) {
					foreach ($this->$c as $ch) {
						print("{$tab} ListMember {$ch->getClName()} \n");
						$ch->object_print();
						$ch->__parent_o = $this;
					}
				}
			}

			if (cse($c, "_o")) {
				$ch = $this->$c;
				if ($ch) {
					print("{$tab} Object {$ch->getClName()} \n");
					$ch->object_print();
					$ch->__parent_o = $this;
				}
			}
		}
	}

	function AddMEssageOnlyIfClientDomain($message)
	{
		$this->__v_message = $message;

		return;
	}

	function isCoreBackup() { return false; }

	// Not needed now. Was used for databases. but now onwards, the entire cluster single database naming.
	function changeNnameRewrite()
	{
		global $login;

		$rewrite = get_class_variable($this->get__table(), "__rewrite_nname_const");

		if ($rewrite && array_search_bool("syncserver", $rewrite)) {
			foreach ($rewrite as $n) {
				$nnamelist[] = $this->$n;
			}

			$this->nname = implode($sgbl->__var_nname_impstr, $nnamelist);
			$sql = new Sqlite(null, $this->get__table());
			$res = $sql->getRows('nname', $this->nname);

			if ($res) {
				throw new lxException($login->getThrow("already_exists"), '', $this->nname);
			}
		}
	}

	function fixbackupMysqlProblem()
	{
		if ($this->get__table() === 'mysqldb' || $this->get__table() === 'mysqldbuser') {
			if (csa($this->nname, "___")) {
				$this->nname = $this->dbname;
			}
		}
	}

	function consistencyAlreadyExisting($res, $trulist, $real)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$pclname = $res[0]['parent_clname'];

		if ($pclname != $this->parent_clname) {
			list($parentclass, $parentname) = getClassAndName($pclname);

			if ($real) {
				$this->dbaction = 'already_present_under_different_owner';
			}

			if ($login->isAdmin()) {
				$parentstring = "{$parentclass}:{$parentname}";
			} else {
				$parentstring = "Someone Else";
			}

			$this->AddMEssageOnlyIfClientDomain("(Already Present under {$parentstring}. " .
				"Will Not be Restored)");
			if ($this->isCoreBackup()) {
				log_restore("{$this->get__table()}:{$this->nname} is already present under another user. " .
					"Won't be restored");
			}

			return false;
		}

		if (isset($res[0]['syncserver']) && ($this->syncserver !== $res[0]['syncserver'])) {
			$string = "Server for {$this->get__table()}:{$this->nname} in the backup is {$this->syncserver} " .
				"but in the database is {$res[0]['syncserver']}. Using the one in Database\n";
			$this->syncserver = $res[0]['syncserver'];
			$this->createSyncClass();
			print($string);

			log_restore($string);
		}

		$class = $this->get__table();
		$existobj = new $class($this->__masterserver, $this->syncserver, $this->nname);
		$existobj->get();
		$cl = $existobj->getChildListFilter(null);

		foreach ((array)$cl as $c) {
			if (cse($c, "_a")) {
				$this->AddToArrayObjectList($c, $existobj->$c);
			}
		}

		if ($real) {
			if ($gbl->__var_list_flag) {
				if ($this->isCoreBackup()) {
					print("{$this->getClName()} under {$this->__parent_o->nname} {$login->getKeywordUc('already_exists')}...\n");
				}
			} else {
				$this->setUpdateSubaction('full_update');
				if ($this->isCoreBackup()) {
					print("{$this->getClName()} under {$this->__parent_o->nname} {$login->getKeywordUc('already_exists')}... {$login->getKeywordUc('updating')}...\n");
				}
			}
		}

		$extra = null;

		if ($trulist) {
			$extra = "; " . $login->getKeywordUc('will_be_updated');
		}

		$this->AddMEssageOnlyIfClientDomain("--> {$login->getKeywordUc('already_exists')} {$extra}");

		if ($this->extraRestore()) {
			$sgbl->__var_objectrestorelist[] = $this;
		}
		$this->__var_checked = true;

		return true;
	}

	function consistencySwitchServer()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (csb($this->get__table(), "sp_") || csb($this->get__table(), "notification")) {
			return;
		}

		if (!$gbl->__var_serverlist) {
			return;
		}

		if (isset($this->syncserver)) {
			if (csa($this->syncserver, ",")) {
				$list = explode(",", $this->syncserver);

				foreach ($list as $k) {
					if (array_search_bool($k, array_keys($gbl->__var_serverlist))) {
						print("Changing syncserver for {$this->get__table()}:{$this->nname}  from {$k} to {$gbl->__var_serverlist[$k]}\n");
						$res[] = $gbl->__var_serverlist[$k];
					} else {
						$res[] = $k;
					}
				}

				$res = array_unique($res);
				$this->syncserver = implode(",", $res);
				$this->createSyncClass();
			} else {
				if (array_search_bool($this->syncserver, array_keys($gbl->__var_serverlist))) {

					print("Changing server for {$this->get__table()}:{$this->nname}  from {$this->syncserver} to {$gbl->__var_serverlist[$this->syncserver]}\n");
					$this->syncserver = $gbl->__var_serverlist[$this->syncserver];
					$this->createSyncClass();
				}
			}
		}

		if (isset($this->websyncserver)) {
			if (array_search_bool($this->websyncserver, array_keys($gbl->__var_serverlist))) {
				print("Changing webserver for {$this->get__table()}:{$this->nname}  from {$this->websyncserver} to {$gbl->__var_serverlist[$this->websyncserver]}\n");
				$this->websyncserver = $gbl->__var_serverlist[$this->websyncserver];
			}
		}

		if (isset($this->webcachesyncserver)) {
			if (array_search_bool($this->webcachesyncserver, array_keys($gbl->__var_serverlist))) {
				print("Changing webcachesyncserver for {$this->get__table()}:{$this->nname}  from {$this->webcachesyncserver} to {$gbl->__var_serverlist[$this->webcachesyncserver]}\n");
				$this->webcachesyncserver = $gbl->__var_serverlist[$this->webcachesyncserver];
			}
		}

		if (isset($this->mmailsyncserver)) {
			if (array_search_bool($this->mmailsyncserver, array_keys($gbl->__var_serverlist))) {
				print("Changing mailserver for {$this->get__table()}:{$this->nname}  from {$this->mmailsyncserver} to {$gbl->__var_serverlist[$this->mmailsyncserver]}\n");
				$this->mmailsyncserver = $gbl->__var_serverlist[$this->mmailsyncserver];
			}
		}

		if (isset($this->mysqldbsyncserver)) {
			if (array_search_bool($this->mysqldbsyncserver, array_keys($gbl->__var_serverlist))) {
				print("Changing mysqlserver for {$this->get__table()}:{$this->nname}  from {$this->mysqldbsyncserver} to {$gbl->__var_serverlist[$this->mysqldbsyncserver]}\n");
				$this->mysqldbsyncserver = $gbl->__var_serverlist[$this->mysqldbsyncserver];
			}
		}

		if (isset($this->dnssyncserver_list)) {
			$res = null;
			$slist = $this->dnssyncserver_list;

			foreach ($slist as $k) {
				if (array_search_bool($k, array_keys($gbl->__var_serverlist))) {
					print("Changing dnsserver for {$this->get__table()}:{$this->nname}  from {$k} to {$gbl->__var_serverlist[$k]}\n");
					$res[] = $gbl->__var_serverlist[$k];
				} else {
					$res[] = $k;
				}
			}

			$res = array_unique($res);
			$this->dnssyncserver_list = $res;
		}
	}

	function consistencyNotExisting($trulist, $real)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$sql = new Sqlite(null, get_table_from_class($this->getParentClass()));
		$res = $sql->getRows('nname', $this->getParentName());

		if ($trulist && $this->__parent_o->dbaction !== 'add' && !$res) {
			$this->AddMEssageOnlyIfClientDomain("(Parent {$this->getParentName()} Does Not Exist. Will be Not be Restored).");
			return false;
		} else {
			$extra = null;

			if ($trulist) {
				$extra = " Will be Restored";
			}

			$this->AddMEssageOnlyIfClientDomain("(Does Not Exist.{$extra}).");
		}

		if ($this->extraRestore()) {
			$sgbl->__var_objectrestorelist[] = $this;
		}

		// This is to ensure that if the syncserver of say mmail gets switched, and if one of the mailaccounts doesn't exist in the db,
		// then the syncserver is properly got from the parent. Most of the objects directly inherit their syncservers from their parnet.
		// But this code needs some more analysis.

		$this->inheritSyncServer($this->__parent_o);

		$this->__var_checked = true;
		$this->dbaction = 'add';

		if ($real) {
			if ($gbl->__var_list_flag) {
				if ($this->isCoreBackup()) {
					print("{$this->get__table()}:{$this->nname} under {$this->__parent_o->nname} Doesn't Exist....\n");
				}
			} else {

				if ($this->isCoreBackup()) {
					print("{$this->get__table()}:{$this->nname} under {$this->__parent_o->nname} Doesn't exist... Restoring.....\n");
				}

				$this->consistencySwitchServer();

				if ($this->syncserver && $this->isSync() && !csa($this->syncserver, ",")) {
					if (!exists_in_db($this->__masterserver, 'pserver', $this->syncserver)) {
						throw new lxException($login->getThrow("no_syncserver"), '', $this->syncserver);
					}
				}

				$this->dbaction = 'add';
			}
		}

		return true;
	}

	function hasBackupFtp() { return true; }

	function fixIndividualParentName()
	{
		$plist = array('notification', 'serverweb', 'lxbackup');

		if (csb($this->getClass(), "sp_") || array_search_bool($this->getClass(), $plist)) {
			$v = fix_getParentNameAndClass($this->nname);
			if ($v) {
				list($pcl, $pcn) = $v;
				$this->nname = "$pcl-$pcn";
			}
		}

		$v = fix_getParentNameAndClass($this->parent_clname);

		if ($v) {
			list($pcl, $pcn) = $v;
			$this->parent_clname = "$pcl-$pcn";
		}
	}

	function fixClientWebhosting()
	{
		if (!$this->isClient()) {
			return;
		}

		if (!$this->priv->webhosting_flag) {
			$this->priv->webhosting_flag = 'on';
		}
	}

	function checkForConsistency($tree, $trulist, $real = false)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->fixIndividualParentName();
		$this->fixbackupMysqlProblem();

		if ($this->isCoreBackup() && is_array($trulist) && $trulist && (($trulist[0] ?? '') !== 'all') && !array_search_bool($this->getClName(), $trulist)) {
			$this->AddMEssageOnlyIfClientDomain("Not Selected");
			// Must assign: `==` left unselected clients/domains with their
			// serialized dbaction and was() restored them anyway.
			$this->dbaction = 'clean';
			$coreflag = true;
			$return = true;
		} else {
			$coreflag = false;

			$sql = new Sqlite(null, $this->get__table());
			$res = $sql->getRows('nname', $this->nname);
			$this->consistencySwitchServer();

			if ($res) {
				$return = $this->consistencyAlreadyExisting($res, $trulist, $real);
			} else {
				$return = $this->consistencyNotExisting($trulist, $real);
			}
		}

		$ctree = null;

		if ($tree) {
			$ctree = $this->addToTree($tree);
		}

		if (!$return) {
			return;
		}

		if ($this->isClass('web') && (!isset($this->customer_name) || !$this->customer_name)) {
			if ($this->getRealClientParentO()) {
				$this->customer_name = $this->getRealClientParentO()->getPathFromName();
			}
		}

		// If it is not real, then only go through the display part. Now there is no ther guy, 
		// so there's only one loop and saves a lot of time.

		if (!$real) {
			$cl = $this->getDisplayBackupChildList();
		} else {
			$cl = $this->getBackupChildList();
		}

		foreach ((array)$cl as $c) {
			if (cse($c, "_l")) {
				if (isset($this->$c) && $this->$c) {
					foreach ($this->$c as $ch) {
						if ($coreflag && !$ch->isCoreBackup()) {
							continue;
						}

						$ch->__parent_o = $this;

					//	print("Setting list parent of {$ch->getClName()} $c to {$this->getClName()}\n");

						$ch->fixIndividualParentName();

						if ($ch->parent_clname !== $this->getClName()) {
							print("Inconsistency detected... {$ch->get__table()}:{$ch->nname} under {$this->nname}... Parent {$ch->parent_clname} Hack attempt... exiting\n");
							throw new lxException($login->getThrow("inconsistency_in_backup_detected_parent_heirarchy_not_met"), '', $ch->parent_clname);
						}

						$ch->checkForConsistency($ctree, $trulist, $real);
					}
				}
			}

			if (cse($c, "_o")) {
				if (isset($this->$c) && $this->$c) {
					$ch = $this->$c;

					if ($coreflag && !$ch->isCoreBackup()) {
						continue;
					}

					$ch->__parent_o = $this;

					if ($c === 'web_o') {
					//	print("Setting object parent of {$ch->getClName()} to {$this->getClName()}\n");
					}

					$ch->fixIndividualParentName();

					if (($ch->parent_clname !== $this->getClName()) && ($ch->nname !== $this->getClName()) &&
						($ch->nname !== $this->getClName())) {
						print("Inconsistency detected... {$ch->nname} {$this->nname} {$ch->get__table()} Hack attempt...\n");
						throw new lxException($login->getThrow("inconsistency_in_backup_detected_parent_heirarchy_not_met"), '', $ch->nname);
					}

					$ch->checkForConsistency($ctree, $trulist, $real);
				}
			}
		}
	}

	function addToTree($tree)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$path = get_image_path() . "/button/";

		if ($this->cttype !== $this->get__table()) {
			$type = $this->cttype;
			$vtype = "cttype";
		} else if (isset($this->ttype)) {
			$type = $this->ttype;
			$vtype = "ttype";
		} else {
			$type = $this->get__table();
			$vtype = "cttype";
		}

		$img = $ghtml->get_image($path, $this->get__table(), "{$vtype}_v_{$type}", ".gif");

		if (!lxfile_exists("__path_program_htmlbase/{$img}")) {
			$img = $ghtml->get_image($path, $this->get__table(), "show", ".gif");
		}

		$message = isset($this->__v_message) ? (string) $this->__v_message : '';

		$name = $this->getId();
		$nameEsc = htmlspecialchars((string) $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$msgEsc = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$imgstr = " {$nameEsc} {$msgEsc}";

		$showdisabledflag = !empty($gbl->__var_tmp_disabled_flag);
		$disabled = '';
		$checked = '';

		// Restore confirm starts with every object consistency marked.
		// Leaving the boxes empty made Overwrite restore only the client
		// row when that was the one box the user ticked.
		if (!empty($this->__var_checked)) {
			$checked = 'checked';
		}
		if ($showdisabledflag) {
			$disabled = 'disabled';
		}

		if (!isset($gbl->__tmp_checkbox_value)) {
			$gbl->__tmp_checkbox_value = 0;
		}

		$v = (int) $gbl->__tmp_checkbox_value;
		$gbl->__tmp_checkbox_value++;

		// Double-quoted attrs: safe with HtmlLib::jsString; avoid type='…' which
		// used to become type=\'…\' after createTreeObject + json_encode.
		$clEsc = htmlspecialchars((string) $this->getClName(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$inputstr = "<input type=\"checkbox\" id=\"treecheckbox{$v}\" {$checked} {$disabled}"
			. " name=\"treecheckbox{$v}\" value=\"{$clEsc}\" class=\"verysmall\" />";

		$img = null;
		$imgstr = $inputstr . $imgstr;
		$open = 'true';
		$alt = "{$name} is {$this->get__table()}";
		$help = $alt;
		$url = '';

		$pttr = createTreeObject($name, $img, $imgstr, $url, $open, $help, $alt);
		$tree->addToList('tree', $pttr);

		return $pttr;
	}

	function _compare($a, $b)
	{
		if (!is_object($a) || !is_object($b)) {
			return 0;
		}

		$variable = $this->__sortby;

		$success = ($this->__sortdir === "desc") ? -1 : 1;
		$failure = -1 * $success;

		$sortdir = $this->__sortdir;

		if (!isset($a->$variable)) {
			$av = $a->display($variable);
		} else {
			$av = $a->$variable;
		}

		if (!isset($b->$variable)) {
			$bv = $b->display($variable);
		} else {
			$bv = $b->$variable;
		}

		if (is_numeric($av)) {
			$compa = createZeroString(100 - strlen($av)) . $av;
			$compb = createZeroString(100 - strlen($bv)) . $bv;
		} else {
			$compa = $av;
			$compb = $bv;
		}

		$compa = $a->getSortTop($sortdir) . $compa;
		$compb = $b->getSortTop($sortdir) . $compb;

		if ($compa === $compb) {
			return 0;
		}

		return ($compa < $compb) ? $failure : $success;
	}

	static function getGraphType()
	{
		return array("small", 35);
	}

	function getId()
	{
		if (csa($this->nname, "___")) {
			return strtilfirst($this->nname, "___");
		}
		if (csa($this->nname, "_s_vv_p_")) {
			return strfrom($this->nname, "_s_vv_p_");
		}
		return $this->nname;
	}

	function defaultValue($var)
	{
		return null;
	}

	function getVariable($var)
	{
		if (isset($this->$var)) {
			return $this->$var;
		}
	}

	static function exec_collectQuota()
	{
		dprint("Execing Collect Quota\n");
		lxshell_return("__path_php_path", "../bin/collectquota.php", "--just-db");
	}

	function getMultiUpload($var)
	{
		return $var;
	}

	function display($var)
	{
		if (csb($var, "__v_priv_used_")) {
			$v = strfrom($var, "__v_priv_used_");
			return " {$this->used->$v} / {$this->priv->$v}";
		}

		if (csa($var, "_q_")) {
			$v = strfrom($var, "_q_");
			$c = strtil($var, "_q_");
			return $this->$c->$v;
		}

		if ($var === "status") {
			if (!$this->status) {
				dprint("Status not set for {$this->getClass()}:{$this->nname}\n");
				return "on";
			}
		}

		if ($var === "ddate" || $var === 'date_modified') {
			return " " . lxgettime($this->$var) . "";
		}

		if ($var === "validity_time") {
			if (isset($this->validity_time)) {
				return $this->validity_time;
			} else {
				return lxgettime(time());
			}
		}

		if ($var == 'parent_name') {
			return $this->getParentName();
		}

		if ($var === 'parent_name_f') {
			return $this->getParentName();
		}

		if (cse($var, "_f")) {
			return null;
		}

		if (csb($var, "abutton_")) {
			return null;
		}

		return $this->$var;
	}

	static function getClassId($name)
	{
		if (csa($name, "___")) {
			return strtilfirst($name, "___");
		}

		if (csa($name, "_s_vv_p_")) {
			return strfrom($name, "_s_vv_p_");
		}

		return $name;
	}

	function isOff($var)
	{
		return ($this->$var === 'off');
	}

	function isOn($var)
	{
		if (!isset($this->$var)) {
			return false;
		}

		return (strtolower($this->$var) === 'on');
	}

	function isOnOff($var)
	{
		if (!isset($this->$var)) {
			return false;
		} else {
			return ($this->$var === 'off' || $this->$var === 'on');
		}
	}

	function getResourcePlanList($class, $withoutplan = true)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$list = array();
		try {
			if (is_object($login) && method_exists($login, 'getList')) {
				$got = $login->getList($class);
				if (is_array($got)) {
					$list[] = $got;
				}
			}
		} catch (Throwable $e) {
		}
		try {
			$got = $this->getList($class);
			if (is_array($got)) {
				$list[] = $got;
			}
		} catch (Throwable $e) {
		}
		$clist = $list === array() ? array() : lx_array_merge($list);

		$nclist = get_namelist_from_objectlist($clist, 'nname', 'description');
		if (!is_array($nclist)) {
			$nclist = array();
		}

		foreach ($nclist as $k => $v) {
			$rn = $k;

			if (csa($k, "___")) {
				$rn = strtilfirst($k, "___");
			}

			$nclist[$k] = "{$rn} (" . (string)$v . ")";
		}

		if ($withoutplan) {
			$label = (is_object($login) && method_exists($login, 'getKeywordUc'))
				? $login->getKeywordUc('continue_without_plan') : 'continue_without_plan';
			$nclist = lx_array_merge(array($nclist, array("continue_without_plan" => $label)));
		}

		return $nclist;
	}

	function hasSameId($ob)
	{
		return $ob->getClName() === $this->getClName();
	}

	function generateCMList()
	{
		$parent = $this->getParentO();
		$plist[] = $parent;
		$string = array();

		while (is_object($parent) && !$parent->isAdmin()) {
			$parent = $parent->getParentO();
			if (is_object($parent)) {
				$plist[] = $parent;
			}
		}

		foreach ($plist as $p) {
			if (is_object($p) && method_exists($p, 'getClName')) {
				$string[] = $p->getClName();
			}
		}

		$str = kloxo_implode(",", $string);
		$this->parent_cmlist = ",{$str},";
	}

	function getTemplateList($class, $withouttemplate = true)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$list[] = $login->getList($class);
		$list[] = $this->getList($class);
		$clist = lx_array_merge($list);
	//	$clist = $this->clearGreaterTemplate($clist);

		$nclist = get_namelist_from_objectlist($clist, 'nname', 'realname');

		foreach ($nclist as $k => $v) {
			$nclist[$k] = "{$v} ({$clist[$k]->description})";
		}

		if ($withouttemplate) {
			$withouttemp["continue_without_plan"] = $login->getKeywordUc('continue_without_plan');
			$nclist = lx_array_merge(array($nclist, $withouttemp));
		}

		return $nclist;
	}


	final protected function writeAChildObject($class, $flag = NULL)
	{
		$object = $class . "_o";
		$obj = $this->$object;

		// Sometimes the single object may not exist, at all as in uuser object in a forward domain.
		if (!$obj) {
			return;
		}

		$obj->was();

		if ($obj->dbaction === "delete_done") {
			$this->$object = NULL;
		}

		$desc = get_classvar_description(get_class($this), $object);

		if ($desc) {
			if (strpos($desc[0], "v") !== false) {
				dprint("{$object} in {$this->getClass()} is virtual... Removing\n", 2);
				$this->$object = NULL;

				return;
			}
		}

		if (!$flag) {
			$this->__object_list = array_remove($this->__object_list, $class);
		}
	}

	function makeVirtual($class)
	{
		$this->__virtual_list = array_push_unique($this->__virtual_list, $class);
	}

	final function isVirtual($class)
	{
		$list = "{$class}_l";
		$desc = get_classvar_description(get_class($this), $list);

		if ($desc && csa($desc[0], "v")) {
			return true;
		}

		if (array_search_bool($class, $this->__virtual_list)) {
			return true;
		}

		return false;
	}

	final protected function writeAChildList($class, $flag = NULL)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$list = "{$class}_l";

		$desc = "__desc_{$list}";
		$pclass = $this->get__table();
		$desc = get_real_class_variable($pclass, $desc);

		// Readonly lists (uppercase R) must still persist deletes: Client
		// domain_l is RqdtB — skipping here left orphan domains after delete.
		$readonly = is_array($desc) && isset($desc[0]) && csa((string) $desc[0], 'r', 1);
		$hasUnclean = false;
		foreach ((array) ($this->$list ?? null) as $__chk) {
			if (is_object($__chk) && method_exists($__chk, 'isUnclean') && $__chk->isUnclean()) {
				$hasUnclean = true;
				break;
			}
		}
		if ($readonly && !$hasUnclean) {
			dprint("Readonly {$class} in {$this->get__table()} {$this->nname}\n");
			return;
		}

		dprintr("Warning... Writing {$class} in {$this->get__table()} {$this->nname}...\n");

		if (!$this->$list) {
			return;
		}

	//	dprint(" element {$class} \n");

		foreach ((array)$this->$list as $element) {
			if (!$element) {
				continue;
			}

		//	dprint("Inside: {$element->getClName()} {$element->dbaction}\n");

			if (!isset($element->__parent_o) || !$element->__parent_o) {
				$element->__parent_o = $this;
			}

			try {
				$element->was();
			} catch (Throwable $e) {
				// One child must not abort the rest (client delete used to stop
				// after the first TypeError and leave domains in All Domains).
				log_log('error', "writeAChildList {$class} "
					. (isset($element->nname) ? (string) $element->nname : '?')
					. ': ' . $e->getMessage());
				// Restore must not report done after a domain/mail write failed.
				if (!empty($gbl->__restore_flag)) {
					throw $e;
				}
				if (isset($element->dbaction) && $element->dbaction === 'delete'
					&& method_exists($element, 'write')) {
					try {
						$element->metadbaction = 'writeonly';
						$element->write();
						$element->dbaction = 'delete_done';
					} catch (Throwable $e2) {
						log_log('error', "writeAChildList force write {$class}: " . $e2->getMessage());
					}
				}
			}

			if ($element->dbaction === "delete_done") {
				unset($this->{$list}[$element->nname]);
			}
		}

		// Virtual stuff is 'wased' anyway. This is not a problem since, the object will be written to Db only once.

		if ($this->isVirtual($class)) {
			$this->__virtual_list = array_remove($this->__virtual_list, $class);
			// Try adding this whole list to the $login... 
			dprint("{$list} in {$this->getClass()}:{$this->nname} is virtual; present in Virtual List... Removing\n", 2);
			$this->$list = NULL;

			return;
		}

		if (get_real_class_variable($class, "__ttype") === "transient") {
			$this->$list = NULL;

			unset($this->$list);
		}

		if (!$flag) {
			$this->__list_list = array_remove($this->__list_list, $class);
		}
	}

	static function clearChildrenAndParent($object)
	{
		$object->__parent_o = null;

		foreach ((array)$object->__object_list as $v) {
			$obj = $v . "_o";
			$object->$obj = null;
		//	unset($object->$obj);
		}

		if (isset($obj->sp_specialplay_o)) {
			$obj->sp_specialplay_o == null;
		}

		if (isset($obj->sp_childSpecialPlay)) {
			$obj->sp_childSpecialPlay_o = null;
		}

		$object->__object_list = null;

	//	dprint("Clearing ... </b>  {$object->getClName()} {$object}\n");

		foreach ((array)$object->__list_list as $v) {
			$list = $v . "_l";
			$object->$list = null;
		//	unset($object->$list);
		}

		// Because of the cloning, the main is now pointing to the old this object. That means there will be unnecssary redundancy, but more importantly, this will result in catastrophe as there are two copies of the same object. So we set the driverapp->main back to the new $object.
		if (isset($object->driverApp)) {
			$driverApp = clone $object->driverApp;
			$object->driverApp = $driverApp;
			$object->driverApp->main = $object;
		}

		$object->__list_list = null;
	}

	function __clone()
	{
		foreach ((array)$this->__object_list as $v) {
			$obj = $v . "_o";
			if ($this->$obj) {
				$this->$obj = clone($this->$obj);
			}
		}
	}

	final protected function writeAndSyncChildren()
	{
		foreach ((array)$this->__list_list as $variable) {
			$this->writeAChildList($variable, 1);
		}

		$this->__list_list = NULL;
	}

	final function setFromObject($obj)
	{
		foreach ($obj as $k => $v) {
			if ($k === '__table') {
				continue;
			}

			if ($k !== 'nname') {
				$this->$k = $v;
			}
		}
	}

	final function setFromArray($array)
	{
		if (!is_array($array)) {
			return;
		}

		foreach ($array as $key => $value) {
			if (is_numeric($key)) {
			//	dprint("The Key is {$key} integer in .  {$this->get__table()}:{$this->nname}\n");
			}

			if ($key === '__table') {
				continue;
			}

			if ($key === 'ser_listpriv') {
				$key = strfrom($key, "ser_");
				$decoded = base64_decode((string) $value, true);
				// Fail closed without gadget helper (security W8).
				$vv = (is_string($decoded) && function_exists('kloxo_unserialize_deny_gadgets'))
					? kloxo_unserialize_deny_gadgets($decoded)
					: false;

				if (!$vv) {
					dprint("{$this->getClName()} $key\n");
					dprint(substr($value, 49146, 10));
					dprint(substr($value, 0, 10));
					dprint("\n");
					$this->setUpdateSubaction();
				}
				if (!is_object($vv)) {
					// Removed legacy *_b classes (e.g. aspnetconf_b) must not
					// fatal on client/domain delete when the DB still has ser_*.
					if (class_exists($key)) {
						$this->$key = new $key(null, null, $this->nname);
					} else {
						$this->$key = null;
						continue;
					}
				} else {
					$this->$key = $vv;
				}

				$this->{$key}->__parent_o = $this;

				continue;
			}
			if ($key === 'priv') {
				print("Setting Priv If it is Ser. in {$this->nname} {$this->get__table()}\n");

				if (!is_object($value)) {
					$this->$key = new $key(null, null, $this->nname);
				} else {
					$this->$key = $value;
				}

				$this->{$key}->__parent_o = $this;

				continue;
			}

			if (csb($key, "ser_")) {
				$key = strfrom($key, "ser_");
				$decoded = base64_decode((string) $value, true);
				// Fail closed without gadget helper (security W8).
				$value = (is_string($decoded) && function_exists('kloxo_unserialize_deny_gadgets'))
					? kloxo_unserialize_deny_gadgets($decoded)
					: false;

				if ($value === false) {
					dprint("Unserialize failed: {$this->get__table()}: {$key}\n", 3);
					if (cse($key, "_b") && !is_object($value)) {
						if (!class_exists($key)) {
							$this->$key = null;

							continue;
						}
						$value = new $key(null, null, $this->nname);
						$this->$key = $value;

						continue;
					}
				} else {
					if (cse($key, "_b") && !is_object($value)) {
						dprint("Unserialize failed: {$this->get__table()}: {$key}\n", 3);
						if (!class_exists($key)) {
							$this->$key = null;

							continue;
						}
						$value = new $key(null, null, $this->nname);
						$this->$key = $value;

						continue;
					}
				}

				if (cse($key, "_a")) {
					if (!is_array($value)) {
						$value = array();
					} else {
						foreach ($value as $k => $v) {
							if (is_object($v)) {
								$v->__parent_o = $this;
							} else {
								unset($value[$k]);
							}
						}
					}
				}

				$this->$key = $value;

				continue;
			}

			if (csb($key, "coma_")) {
				$key = strfrom($key, "coma_");

				if (!trim($value)) {
					$this->$key = null;

					continue;
				}

				$value = trim($value, ",");

				if (!$value) {
					$this->$key = null;

					continue;
				}

				$value = explode(",", $value);
				$list = null;

				foreach ($value as $vv) {
					$vv = trim($vv);

					if (cse($key, "_list")) {
						$ob = $vv;
					} else {
						$ob = new $key(null, null, $vv);
					}

					$list[$vv] = $ob;
				}

				$this->$key = $list;

				continue;
			}

			// Hack for listpriv. It needs the parent, so that it can find the resource details for admin.

			if (csb($key, "priv_q_") || csb($key, "used_q")) {
				$qvar = strtil($key, "_q_");

				if (!isset($this->$qvar)) {
				//	dprint("Setting Priv in $this->nname {$this->get__table()}\n");
					$this->$qvar = new $qvar(null, null, $this->nname);
					$this->$qvar->__parent_o = $this;
				}
				$qv = strfrom($key, "{$qvar}_q_");
				$this->$qvar->$qv = $value;

				continue;
			}

			if ($key != "nname" && !is_numeric($key)) {
				$this->$key = $value;
			}
		}

	//	dprintr($this . "\n");

		if ($this->hasDriverClass()) {
			$this->createSyncClass();
		}

		//print_time('do', 'do');
		if (!isset($this->dbaction)) {
			$this->dbaction = "clean";
		}
	}

	function hasDriverClass()
	{
		return true;
	}

	final public function create($arr)
	{
		$this->setFromArray($arr);
		$this->dbaction = "add";
	}

	final function isArraySame($v)
	{
		if ($this->nname === $v['nname']) {
			return true;
		}

		return false;
	}

	final function isDeleted()
	{
		if ($this->dbaction === "delete" || $this->dbaction === "delete_done" || $this->dbaction === 'syncdelete') {
			return true;
		} else {
			return false;
		}
	}

	static function initThisListRule($parent, $class)
	{
		return null;
	}

	static function initThisList($parent, $class)
	{
		return null;
	}

	static function initThisObjectRule($parent, $class, $name = null)
	{
		return null;
	}

	static function initThisObject($parent, $class, $name = null)
	{
		return null;
	}

	final public function modify($array, $subaction = null)
	{
		$this->setFromArray($array);
		$this->setUpdateSubaction($subaction);
	}

	function updateShow($subaction, $param)
	{
		return null;
	}

	function changeOwnerSpecific() { }

	function changeOwnerForm()
	{
		$nnlist = $this->changeOwnerCandidateList();
		if ($nnlist === array()) {
			$nnlist = $this->changeOwnerFallbackList();
		}
		$this->parent_name_change = $this->changeOwnerCurrentName();
		$vlist['parent_name_change'] = array('s', $nnlist);

		return $vlist;
	}

	function changeOwnerCurrentName()
	{
		try {
			if (isset($this->parent_clname) && is_string($this->parent_clname) && $this->parent_clname !== '') {
				$n = (string) $this->getParentName();
				if ($n !== '') {
					return $n;
				}
			}
		} catch (Throwable $e) {
		}
		try {
			$p = $this->getParentO();
			if (is_object($p) && isset($p->nname) && is_string($p->nname) && $p->nname !== '') {
				return $p->nname;
			}
		} catch (Throwable $e) {
		}

		return '';
	}

	function changeOwnerFallbackList()
	{
		global $login;

		$out = array();
		$cur = $this->changeOwnerCurrentName();
		if ($cur !== '') {
			$out[$cur] = $cur;
		}
		if (is_object($login) && isset($login->nname) && is_string($login->nname) && $login->nname !== '') {
			$out[$login->nname] = $login->nname;
		}
		if ($out === array()) {
			$out['admin'] = 'admin';
		}

		return $out;
	}

	function changeOwnerCandidateList()
	{
		$down = null;
		try {
			$down = $this->getParentO();
		} catch (Throwable $e) {
			$down = null;
		}
		if (!is_object($down)) {
			return $this->changeOwnerFallbackList();
		}

		$up = null;
		try {
			if (method_exists($down, 'isGt') && $down->isGt('admin')) {
				$up = method_exists($down, 'getParentO') ? $down->getParentO() : null;
			}
			if (method_exists($down, 'isLogin') && $down->isLogin()) {
				$up = null;
			}
		} catch (Throwable $e) {
			$up = null;
		}

		$list = array('up' => array(), 'top' => array(), 'down' => array());
		try {
			if (is_object($up) && !(method_exists($down, 'isLogin') && $down->isLogin())
				&& method_exists($up, 'getList')) {
				$got = $up->getList('client');
				if (is_array($got)) {
					$list['up'] = $got;
				}
				$top = method_exists($up, 'getParentO') ? $up->getParentO() : null;
				if (is_object($top) && !(method_exists($up, 'isLogin') && $up->isLogin())
					&& method_exists($top, 'getList')) {
					$got = $top->getList('client');
					if (is_array($got)) {
						$list['top'] = $got;
					}
				}
			}
		} catch (Throwable $e) {
		}

		try {
			if (method_exists($down, 'isLte') && $down->isLte('reseller') && method_exists($down, 'getList')) {
				$got = $down->getList('client');
				if (is_array($got)) {
					$list['down'] = $got;
				}
				foreach (array('up', 'top', 'down') as $v) {
					if (!is_array($list[$v])) {
						continue;
					}
					foreach ($list[$v] as $kk => $vv) {
						if (!is_object($vv)) {
							unset($list[$v][$kk]);
							continue;
						}
						$ct = isset($vv->cttype) ? (string) $vv->cttype : '';
						if ($ct !== '' && $this->isLte($ct)) {
							unset($list[$v][$kk]);
						}
					}
				}
			}
		} catch (Throwable $e) {
		}

		$nlist = array(
			'up' => get_namelist_from_objectlist($list['up']),
			'top' => get_namelist_from_objectlist($list['top']),
			'down' => get_namelist_from_objectlist($list['down']),
		);
		foreach (array('up' => $up, 'down' => $down) as $k => $v) {
			if (!is_object($v) || !isset($v->nname) || !is_string($v->nname) || $v->nname === '') {
				continue;
			}
			$ct = isset($v->cttype) ? (string) $v->cttype : '';
			$ok = true;
			try {
				$ok = ($ct === '' || $this->isGt($ct));
			} catch (Throwable $e) {
				$ok = true;
			}
			if ($ok) {
				$nlist[$k][] = $v->nname;
			}
		}

		$out = array();
		foreach (lx_array_merge($nlist) as $n) {
			if (!is_string($n) && !is_numeric($n)) {
				continue;
			}
			$n = (string) $n;
			if ($n === '') {
				continue;
			}
			$out[$n] = $n;
		}

		return $out !== array() ? $out : $this->changeOwnerFallbackList();
	}

	function updateChangeOwner($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$down = null;
		try {
			$down = $this->getParentO();
		} catch (Throwable $e) {
			$down = null;
		}
		$rparent['down'] = is_object($down) ? $down : null;
		$rparent['up'] = null;
		$rparent['top'] = null;
		if (is_object($down) && method_exists($down, 'getParentO')) {
			try {
				$rparent['up'] = $down->getParentO();
			} catch (Throwable $e) {
				$rparent['up'] = null;
			}
		}
		if (is_object($rparent['up']) && method_exists($rparent['up'], 'getParentO')) {
			try {
				$rparent['top'] = $rparent['up']->getParentO();
			} catch (Throwable $e) {
				$rparent['top'] = null;
			}
		}
		if (is_object($down) && method_exists($down, 'isLogin') && $down->isLogin()) {
			$rparent['up'] = null;
		}

		$newparent = getFromAny($rparent, 'client', $param['parent_name_change'] ?? '');

		// Get the objectlist BEFORE you change the parent.

		$this->__old_parent_name = $this->parent_clname;
		$this->parent_clname = createParentName("client", $param['parent_name_change']);
		$this->__parent_o = $newparent;
		$this->setUpdateSubaction();

		$this->changeOwnerSpecific();

		// MR -- change redirect to 'new' client
	//	$gbl->__this_redirect = $ghtml->getFullUrl('a=resource', null);

		$new_cname = str_replace('client-', '', $this->parent_clname);

		$gbl->__this_redirect = $ghtml->getFullUrl("a=show&k[class]=client&k[nname]={$new_cname}", null);

		$gbl->__this_function = array("lxclass", "exec_collectQuota");
		$gbl->__this_functionargs = null;

		return null;
	}

	function updateform($subaction, $param)
	{

		switch ($subaction) {
			case "changeowner":
				try {
					return $this->changeOwnerForm();
				} catch (Throwable $e) {
					$vlist['parent_name_change'] = array('s', $this->changeOwnerFallbackList());
					return $vlist;
				}

			case "changenname":
				$vlist['nname'] = null;

				return $vlist;
		}

		dprintr("updateform in lxclass called. {$subaction} mostly by security_check\n");
	//	debugBacktrace();
	}

	function getLoginTo()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->isLte('reseller')) {
			$llist[] = "list-client";
		}

		if ($sgbl->isKloxo() && $this->isLte('customer')) {
			$llist[] = "list-domain";
		}
		if ($sgbl->ishyperVM() && $this->isLte('customer')) {
			$llist[] = "list-vps";
		}
		$llist[] = "desktop-";
		$llist[] = "show-home";

		return $llist;
	}

	function getUrlFromLoginTo()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (isset($login->getSpecialObject('sp_specialplay')->login_page)) {
			$string = $login->getSpecialObject('sp_specialplay')->login_page;
		} else {
			$string = null;
		}

		// Hack to change the old domaina forcibly to domain.
		if ($string === 'list-domaina') {
			$string = 'list-domain';
		}

		if ($string === "list-domain") {
			if ($this->isCustomer()) {
				$string = "show-home";
			} else {
				$string = "show-home";
			}
		}

		if (!csa($string, "-")) {
			if ($this->isClass('client')) {
				if ($sgbl->isHyperVm()) {
					$url = $this->getSingleOrListclass("vps");
				} else if ($sgbl->isKloxo()) {
					if ($this->isEq('reseller')) {
						$url = $this->getSingleOrListclass('client');
					} else {
						$url = "a=show";
					}
				} else {
					$url = "a=show";
				}
			} else {
				$url = "a=show";
			}

			return $url;
		}

		$list = explode("-", $string);
		$classstring = null;

		if ($list[1] && $list[1] !== 'home') {
			$classstring = "&c={$list[1]}";
		}

		$url = "a={$list[0]}{$classstring}";

		if (!$login->isClient() && $list[1] === $login->getClass()) {
			return "a=show";
		}

		if ($list[1] === 'domain' || $list[1] === 'vps') {
			$url = $this->getSingleOrListclass($list[1]);
		}

		return $url;
	}

	function getSingleOrListclass($class)
	{
		$table = get_table_from_class($class);
		$sq = new Sqlite(null, $table);
		$count = $sq->getCountWhere(kloxo_sql_eq('parent_clname', $this->getClName()));

		if ($count == 1 && $this->isGte('customer')) {
			$dlist = $this->getList($class);
			$d = getFirstFromList($dlist);
			$url = "a=show&l[class]={$class}&l[nname]={$d->nname}";
		} else {
			$url = "a=list&c={$class}";
		}

		return $url;
	}

	function updateAccountSel($param, $subaction)
	{
		$flist = $param['_accountselect'];

		foreach ($flist as $ff) {
			$fpathlist[] = $ff;
		}

		$list = "{$subaction}_list";
		$this->$list = $fpathlist;
		$this->setUpdateSubaction($subaction);
	}

	function postUpdate() { }

	function superPostAdd() { }

	function postAdd() { }

	// The quota left is actually priv - used. This should work for both hard and soft quotas.
	function getEffectivePriv($k, $class)
	{
		if (is_unlimited($this->priv->$k)) {
			return 'Unlimited';
		} else {
			if (isHardQuotaVariableInClass($class, $k)) {
				return kloxo_quota_num($this->priv->$k) - kloxo_quota_num($this->used->$k);
			} else {
				return $this->priv->$k;
			}
		}
	}

	function getSpecialParentClass()
	{
		return 'client';
	}

	function createShowIlist() { return null; }

	static function AddListForm($parent, $class) { return null; }

	function createShowPropertyList(&$alist) { $alist['property'][] = 'a=show'; }

	function createShowActionList(&$alist) { }

	static function preAdd($parent, $class, $param)
	{
		return trimming($param);
	}

	static function add($parent, $class, $param)
	{
		if_demo_throw_exception();

		return trimming($param);
	}

	static function continueForm($parent, $class, $param, $continueaction)
	{
	}

	static function addform($parent, $class, $typetd = null)
	{
		$vlist['nname'] = '';
		$ret['variable'] = $vlist;
		$ret['action'] = 'add';

		return $ret;
	}

	static function createListBlist($object, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$blist[] = array("a=delete&c={$class}");

		return $blist;
	}

	static function createListSlist($parent)
	{
		return null;
	}

	static function createselectListNlist($parent)
	{
		$nlist['nname'] = '100%';

		return $nlist;
	}

	static function createListNlist($parent, $view)
	{
		$nlist["nname"] = "100%";

		return $nlist;
	}

	function fillWelcomeMessage($txt) { return $txt; }

	function showRawPrint($subaction = null) { }

	function createShowPlist($subaction) { return null; }

	function createShowRlist($subaction) { return null; }

	function createShowInfoList($subaction) { return null; }

	static function getSelectList($parent, $var) { return null; }

	function createShowAlist(&$alist, $subaction = null) { return null; }

	function createShowNote() { return false; }

	function createShowAlistConfig(&$alist, $subaction = null) { return null; }

	function createShowShowlist() { return null; }

	function createShowClist($subaction) { return null; }

	static function createParentShowList($parent, $class) { }

	static function createListAddForm($parent, $class) { return null; }

	static function createAddformlist($parent, $class) { return false; }

	static function createListUpdateForm($parent, $class) { return null; }

	function isChildList($class)
	{
		$listvar = $class . "_l";
		$list = $this->getVarDescrList(0);

		if (isset($list[$listvar])) {
			return true;
		} else {
			return false;
		}
	}

	function getCustomButton(&$alist)
	{
		$t = $this->get__table();
		if (class_exists('KloxoCustomIcon', false)) {
			KloxoCustomIcon::ensureColumn();
		}
		$sq = new Sqlite(null, 'custombutton');
		$res = $sq->getRows('class', $this->get__table());

		if (!$res) {
			return;
		}

		$alist['__title_custom'] = "Custom";

		foreach ($res as $r) {
			$v = $r['url'];
			$v = str_replace("%nname%", $this->nname, $v);
			$v = str_replace("%realpass%", $this->realpass, $v);
			if (isset($this->default_domain)) {
				$v = str_replace("%default_domain%", $this->default_domain, $v);
			}
			$icon = '';
			$short = '';
			if (class_exists('KloxoCustomIcon', false)) {
				$icon = KloxoCustomIcon::clean($r['icon'] ?? '');
				$short = KloxoCustomIcon::cleanShort($r['shorttext'] ?? '');
			}
			$btn = array('custom' => true, 'target' => 'target=_blank', 'purl' => $r['url'], 'name' => $r['description'], 'bname' => $r['nname'], 'url' => $v, 'icon' => $icon);
			if ($short !== '') {
				$btn['appdesc'] = $short;
			}
			$alist[] = create_simpleObject($btn);
		}

		return $alist;
	}

	function isExceptionForSelflist()
	{
		global $gbl, $sgbl, $login, $ghtml;
		$exc_list = array("lxbackup", "web", "mmail", "sp_specialplay", "centralbackupconfig");

		foreach ($exc_list as $l) {
		//	if ($this->is__table($l)) {
			if ($this->getClass() === $l) {
				return true;
			}
		}

	//	if ($this->is__table("dns") && $sgbl->isKloxo()) {
		if ($this->getClass() === 'dns' && $sgbl->isKloxo()) {
			return true;
		}

		return false;
	}

	function canGetSelfList() { return true; }

	function getSelfList()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->isLogin()) {
			return null;
		}

		if (!$this->canGetSelfList()) {
			return null;
		}

		if ($login->getSpecialObject('sp_specialplay')->isOff('show_brethren_list')) {
			return null;
		}

		// the variable below is created inside the navigation creation system. We have the whole parent list, 
		// so no need to find it using the reverse walk from the child.
		if (!isset($gbl->__self_list_parent)) {
			return;
		}

		$parent = $gbl->__self_list_parent;
		$class = $gbl->__self_list_class;

		if (!$parent) {
			return null;
		}

		// For customer, it is best you get the full list. It is going to be small.
		if ($parent->isCustomer()) {
			$list = $parent->getList($class);
			$count = is_countable($list) ? count($list) : 0;
		} else {
			$list = $parent->getVirtualList($class, $count);
		}
		if (!is_array($list)) {
			$list = array();
		}

		$pp = $this;

		while ($pp !== $parent) {
			$child = $pp;
			$pp = $pp->getParentO();

			if (!$pp) {
				break;
			}
		}

		$ret = null;

		foreach ($list as $k => $ob) {
			if (!is_object($ob)) {
				continue;
			}
			// Big big hack... this is to prevent the easyinstaller titles from cropping up here. NEed a better system though.
			if (csb($k, "__title_")) {
				continue;
			}
			if ($ghtml->frm_action !== 'show') {
				if (isset($child->ttype) && $child->ttype !== $ob->ttype) {
					continue;
				}

				if (isset($child->cttype) && $child->cttype !== $ob->cttype) {
					continue;
				}
			}

			if ($this->isExceptionForSelflist()) {
				try {
					$nob = $ob->getObject($this->getClass());
				} catch (Throwable $e) {
					continue;
				}
				if (!is_object($nob)) {
					continue;
				}
			} else if ($this->is__table('phpini')) {
				try {
					$nob = $ob->getObject($this->getClass());
				} catch (Throwable $e) {
					continue;
				}
				if (!is_object($nob)) {
					continue;
				}
			} else if ($this->getClass() === 'spam') {
				$nob = $ob->getObject('mmail')->getObject($this->getClass());
			} else {
				$nob = $ob;
			}

			$ret[$k] = $nob;
		}

		return $ret;
	}

	static function createAddformAlist($parent, $class, $typetd = null)
	{
		return exec_class_method($class, "createListAlist", $parent, $class);
	}

	static function createListAlist($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$alist[] = "a=list&c={$class}";
		$alist[] = "a=addform&c={$class}";

		return $alist;
	}

	function createShowMainImageList()
	{
		return null;
	}

	function createShowImageList()
	{
		$vlist = null;

		if (!$this->isLogin()) {
			$vlist['cpstatus'] = 1;
		}

	//	$vlist['status'] = 1;
	//	$vlist['state'] = 1;
		return $vlist;
	}

	function isAction($var)
	{
		return true;
	}

	function get__table()
	{
		$table = get_class_variable(lget_class($this), "__table");

		if (!$table) {
			return lget_class($this);
		}

		return $table;
	}

	function getStatic($var)
	{
		$v = get_class_variable(lget_class($this), $var);

		return $v;
	}

	function is__table($class)
	{
		return ($this->get__table() === $class);
	}

	function isClass($class)
	{
		return (lget_class($this) === $class);
	}

	function getClass()
	{
		return lget_class($this);

	}

	function preUpdate($subaction, $param)
	{
		return trimming($param);
	}

	function update($subaction, $param)
	{
		if_demo_throw_exception();

		return $param;
	}

	function execInChildren($key, $func, $arg = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$class = lget_class($this);

		$r = new ReflectionClass($class);

		$childo = null;
		$childl = null;

		foreach ($r->getProperties() as $s) {
			if (cse($s->name, "_o")) {
				$desc = get_classvar_description($class, $s->name);
				if (csa($desc[0], $key)) {
					$childo[] = substr($s->name, 7, (strpos($s->name, "_o") - 7));
				}
			} else if (cse($s->name, "_l")) {
				$desc = get_classvar_description($class, $s->name);
				if (csa($desc[0], $key)) {
					$string = strfrom($s->name, "__desc_");
					$childl[] = strtil($string, "_l");
				}
			}
		}

		$gbl->__fvar_dont_redirect = ($childo || $childl);

		dprint("Execing {$key} {$func}\n");
		dprintr($childo);

		foreach ((array)$childo as $co) {
			$ob = null;

			if ($this->isRealChild($co)) {
				$ob = $this->getObject($co);
			}

			if ($ob) {
				$ob->$func($arg);
				dprint("{$func} on {$co} ob dbaction {$ob->dbaction} in {$class}:{$this->get__table()}:{$this->nname}\n");
			}
		}

		dprintr($childl);

		foreach ((array)$childl as $cl) {
			$obl = $this->getList($cl);

			foreach ((array)$obl as $ob) {
				dprint("{$func} on {$cl}:{$ob->nname} in {$class }:{$this->nname}...\n");
				$ob->$func($arg);
			}

			dprint("\n");
		}
	}

	function checkIfEnoughParentQuotaAll($parent)
	{
		$qp = $parent;

		while (1) {
			dprint(" Parent... " . $qp->nname . "\n");
			$this->checkIfEnoughParentQuota($qp);
			$qp = $qp->getParentO();

			if (!$qp) {
				break;
			}
		}

		return true;
	}

	function checkIfEnoughParentQuota($parent)
	{
		global $login;

		$class = $this->get__table();

		$numvar = $class . "_num";

		if (isQuotaGreaterThan(kloxo_quota_num($parent->used->$numvar) + 1, $parent->priv->$numvar)) {
			throw new lxException($login->getThrow('not_enough_quota_in_parent'), '', $numvar);
		}

		$qlist = $this->getQuotaVariableList();

		foreach ($qlist as $k => $q) {
			if (isQuotaGreaterThan($this->priv->$k, $parent->priv->$k)) {
				throw new lxException($login->getThrow('not_enough_quota_in_parent'), '', $k);
			}

			if (isQuotaGreaterThan(kloxo_quota_num($parent->used->$k) + kloxo_quota_num($this->used->$k), $parent->priv->$k)) {
				throw new lxException($login->getThrow('not_enough_quota_in_parent'), '', $k);
			}
		}

		return true;
	}

	function getSwitchServerUrl(&$alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		return;

		if ($login->isAdmin()) {
			if (check_if_many_server()) {
				$alist[] = "n={$this->getClass()}&a=updateform&sa=switchserver";
			}
		}
	}

	static function fixListVariable($v)
	{
		if (!is_array($v)) {
			$v = trim($v);
			if ($v) {
				return explode(',', $v);
			} else {
				return null;
			}
		} else {
			return $v;
		}
	}

	static function consumeUnderParent() { return false; }

	static function fixpserver_list(&$param)
	{
		foreach ($param as $k => $v) {
			if (!csb($k, "listpriv_s_")) {
				continue;
			}

			if (cse($k, "_list")) {
				$param[$k] = self::fixListVariable($v);
			}
		}
	}

	function changeUsedFromParentAll($flag = 1)
	{

		global $gbl, $sgbl, $login, $ghtml;

		$qp = $this;

		if (!$qp->getParentO()) {
			return;
		}

		while (($qp = $qp->getParentO())) {
			dprint(" Changin {$this->get__table()}: {$this->nname}... {$qp->get__table()} {$qp->nname}\n");
			$this->changeUsedFromParent($qp, $flag);
		}

	//	dprint("After  Mailaccount Num: {$login->used->mailaccount_num}\n");
	}

	function getResourceIdentity() { return $this->getClass(); }

	function changeUsedFromParent($qp, $flag)
	{
		$class = $this->getResourceIdentity();
		$cnum = "{$class}_num";
		$pclass = lget_class($qp);
		$doupdate = false;

		if (!isset($qp->used)) {
			return;
		}

		$val = 1 * $flag;

		if ($qp->isQuotaVariable($cnum)) {
			$qp->used->$cnum = kloxo_quota_num($qp->used->$cnum) + $val;
			$doupdate = true;
			dprint("IN change used ... quota variable specific {$qp->getClname()} {$class} {$this->nname}\n");
		//	dprintr($qp->used);
		}

		if ($doupdate) {
			dprint("Warning Change Used From Parent... {$qp->getClname()} {$class} {$this->nname}\n");
			$qp->setUpdateSubaction();
		}

		// Improtant. This function is called in the 'was' of a child. And thus the was of this object is already over. 
		// So we need to do a write ourselves. Be careful, WHen adding sometimes a child is 'wased' before the parent, 
		// leading to a lot unexpected quandaries. Only if the parent is in updatemode should it be written to. 
		// Else it means it was when adding, and then it should be left to the normal 'was';
		if ($qp->dbaction === 'update') {
			$qp->write();
		}
	}

	// Any Action to be done before deleting. For instance, in dirprotect, the parent (web) is updated when it is added/deleted.

	function deleteSpecific()
	{
		return true;
	}

	function convertClCmToNameCm($cmlist)
	{
		$v = explode(",", $cmlist);
		$nv = null;

		foreach ($v as $__q) {
			if ($__q) {
			//	list($pclass, $pname) = explode("_s_vv_p_", $__q);
				list($pclass, $pname) = getParentNameAndClass($__q);
				$nv[] = $pname;
			}
		}

		return implode(", ", $nv);
	}

	function delete()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if_demo_throw_exception();

		$parent = $this->getParentO();
		// Don't delete unless the parent is the real owner. Or the parent is admin.
		if ((!is_object($parent) || !$parent->isAdmin()) && !$this->isRightParent()) {
			return;
		}

		do_actionlog($login, $this, "delete", "");

		$qlist = $this->getQuotaVariableList();

		$parent = $this->getParentO();
		foreach ((array)$qlist as $k => $v) {
			if (!$this->isHardQuota($k)) {
				continue;
			}
			if (!is_object($parent) || !isset($parent->used) || !is_object($parent->used)) {
				continue;
			}
			$parent->used->$k = kloxo_quota_num($parent->used->$k ?? 0) - kloxo_quota_num(
				(isset($this->priv) && is_object($this->priv)) ? ($this->priv->$k ?? 0) : 0
			);
		}

		if ($this->get__table() === 'ticket') {

			dprint("Ticket\n");
			dprint($this->parent_clname . "\n");
			dprint($this->getParentO()->nname);
		}

		if (!$this->isDeleted()) {
			$this->dbaction = "delete";
		}

		$this->deleteSpecific();
		$this->execInChildren("d", "delete");
	}

	function updateLimit($param)
	{
		global $login;

		log_log("ajax", var_export($param, true));

		global $gbl, $sgbl, $login, $ghtml;

		$gbl->__ajax_refresh = true;

		if ($this->isLogin()) {
			throw new lxException($login->getThrow('can_not_change_own_limit'));
		}

		$mstr = '(--Mod--)';

		if (!csa($this->resourceplan_used, $mstr)) {
			$this->resourceplan_used = "$mstr {$this->resourceplan_used}";
		}

		return $param;
	}

	function updateDisable($param, $reason = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->isAdmin()) {
			return;
		}

		if (!$reason) {
			$reason = "__type:{$login->nname}:{$login->cttype}";
		}
		if (isset($this->status) && $this->status === 'on') {
			$this->disable_reason = $reason;
			$this->setStatus('off');
		}

		return null;
	}

	function updateEnable($param, $reason = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// property access.... 

		if (!isset($this->disable_reason)) {
			$this->disable_reason = null;
		}

		$t = $this->disable_reason;

		if ($t && csb($t, "__type")) {
			$list = explode(":", $t);
			$cttype = $list[2];

			if ($login->isGt($cttype)) {
				throw new lxException($login->getThrow('locked_by_parent'));
			}
		}

		if (isset($this->status) && $this->status === 'off') {
			if ($reason) {
				if ($reason === $this->disable_reason) {
					$this->disable_reason = null;
					$this->setStatus('on');
				}
			} else {
				$this->disable_reason = null;
				$this->setStatus('on');
			}
		}

		return null;
	}

	function updateToggle_Status($param)
	{
		$function = ($this->status === "on") ? "Disable" : "Enable";
		$function = "update$function";
		$this->$function($param);

		return null;
	}

	final function setStatus($status)
	{
		$old_status = $this->status;

		$this->status = $status;

		if (isset($this->cpstatus)) {
			$this->cpstatus = $this->status;
		}
		$this->execInChildren('t', "setStatus", $this->status);

		if ($old_status != $this->status) {
			$this->setUpdateSubaction("toggle_status");
		}
	}

	function collectQuota()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$vlist = $this->getQuotaVariableList();
		$vlist = lx_array_merge(array($vlist, $this->getDeadQuotaVariableList()));

		foreach ($vlist as $k => $v) {
			if (!cse($k, "_flag")) {
				$this->used->$k = 0;
			}
		}

		$res = $this->collectVariableQuota($vlist);

		$this->setUpdateSubaction('collectquotaupdate');

		$name = ucfirst($sgbl->__var_program_name);

		if (!empty($gbl->__tmp_var_email_list) && is_array($gbl->__tmp_var_email_list)) {
			foreach ($gbl->__tmp_var_email_list as $k => $v) {
				dprint("Sending {$v} to {$k}\n");

				lx_mail(null, $k, "{$name} Message", $v);
			}
		}
	}

	function getCountLType($list, $licvar, $lic)
	{
		$count = 0;

		foreach ((array)$list as $l) {
			if (isset($l->$licvar) && $l->$licvar === $lic) {
				$count++;
			}
		}

		return $count;
	}

	function countRightParent($childlist)
	{
		if (!$childlist) {
			return 0;
		}

		$count = 0;

		foreach ($childlist as $c) {
			if ($c->parent_clname === $this->getClName()) {
				$count++;
			}
		}

		return $count;
	}

	function getQuotaNeedVar()
	{
		return array('nname' => $this->nname);
	}

	function collectVariableQuota($vlist)
	{
		static $count = 0;
		global $gbl, $sgbl, $login, $ghtml;

		$count++;

		foreach ($vlist as $var => $val) {
			$fv[$var] = 0;
			$func = "getQuota{$var}";
			$tvv = "__var_{$var}";

			if ($this->isHardQuota($var)) {
				$fv[$var] = $this->priv->$var;
			} else {
				if ($this->isRealQuotaVariable($var)) {
					if (isset($sgbl->$tvv)) {
						dprint("{$tvv}\n");
						$qq = $sgbl->$tvv;
						$fv[$var] = $qq[$this->getClName()];
					} else {
						$fv[$var] = $this->used->$var;
					}
				}
			}
		}

		$cnlist = $this->getQuotaChildList();

		$totalchildlist = $this->getChildList();

		foreach ($vlist as $var => $val) {
			if (!$this->isQuotaVariable($var)) {
				continue;
			}

			if (cse($var, "_a_num")) {
				$cvar = strtil($var, "_num");
				$listvar = $cvar;

				if (array_search_bool($listvar, $totalchildlist)) {
					$childlist = $this->$cvar;
					$num = is_countable($childlist) ? count($childlist) : 0;
					$fv[$var] = $num;
				}
			} else if (cse($var, "_num")) {
				$cvar = strtil($var, "_num");
				$listvar = $cvar . "_l";

				if (array_search_bool($listvar, $totalchildlist)) {
					$childlist = $this->getList($cvar);

					if (!$this->isVirtual($cvar)) {
						$num = $this->countRightParent($childlist);
						$fv[$var] = $num;
					}
				}
			}
		}

		foreach ((array)$cnlist as $c) {
			if (cse($c, "_o")) {
				$name = $this->getChildNameFromDes($c);
				$ob = null;
				if ($this->isRealChild($name)) {
					$ob = $this->getObject($name);
				}
				if ($ob) {
					$res = $ob->collectVariableQuota($vlist);
					foreach ($res as $var => $v) {
						$fv[$var] = kloxo_quota_num($fv[$var] ?? 0) + kloxo_quota_num($v);
					}
				}
			} else if (cse($c, "_l")) {
				$name = $this->getChildNameFromDes($c);
				$list = $this->getList($name);

				if (!$this->isVirtual($name)) {
					foreach ((array)$list as $l) {
						$res = $l->collectVariableQuota($vlist);

						foreach ($res as $var => $v) {
							if (cse($var, "_flag")) {
								continue;
							}

							$fv[$var] = kloxo_quota_num($fv[$var] ?? 0) + kloxo_quota_num($v);
						}
					}
				}
			}
		}

		foreach ($vlist as $var => $val) {
			$list = $this->getQuotaAddList($var);
			dprintr($list);

			if (!$list) {
				continue;
			}

			$fv[$var] = 0;

			foreach ($list as $k => $v) {
				$fv[$var] = kloxo_quota_num($fv[$var] ?? 0) + kloxo_quota_num($fv[$v] ?? 0);
			}
		}

		if ($this->isClass('domaina') && $this->nname === 'boxtrapper.com') {
			//
		}

		$rexceeded = false;

		foreach ($fv as $var => $v) {
			if ($this->isdeadQuotaVariable($var)) {
				print("Dead Quota: In {$this->getClName()} {$var} equals {$v}\n");
				if ($this->used->$var !== $v) {
					$this->used->$var = $v;
					$this->setUpdateSubaction('collectquotaupdate');
				}
				continue;
			}

			if (!$this->isQuotaVariable($var)) {
				continue;
			}

			print("In {$this->getClName()} {$var} equals {$v} and limit is {$this->priv->$var}\n");

			if ($this->used->$var != $v) {
				$this->used->$var = $v;
				$this->setUpdateSubaction('collectquotaupdate');
			}

			$privVal = (is_object($this->priv) && isset($this->priv->$var)) ? $this->priv->$var : '';
			$usedVal = (is_object($this->used) && isset($this->used->$var)) ? $this->used->$var : 0;
			if ($this->isLxclient() && !$this->isHardQuota($var) && cse($var, "_usage")) {
				$chk = kloxo_quota_policy_check($this, $usedVal, $privVal);
				$per = $chk['percent'];
				if ($per !== null && $chk['warn']) {
					$this->state = 'exceed';
					$shown = (int) round($per);
					if (empty($sgbl->__var_just_db) && !kloxo_quota_notify_suppressed()) {
						$msg = "Warning: The Account {$this->nname} is using {$shown}% of quota for {$var}.\n Limit: " .
							"{$privVal}\nUsed: {$usedVal}\n";
						$this->notifyAll($msg, false);
					}
				}
				if (!empty($chk['disable'])) {
					dprint("In {$this->nname} {$var} rexceeded... \n");
					$rexceeded = true;
				}
			}
		}


		if ($rexceeded) {
			// Updatedisable will disable only if itsn't already disabled. Thus it will avoid unnecessary synctosystems.
			$this->updateDisable(null, 'quota');
			$msg = "The Account {$this->nname} has been disabled due to overquota";

			if (empty($sgbl->__var_just_db) && !kloxo_quota_notify_suppressed()) {
				$this->notifyAll($msg);
			}

			print("$msg\n");
		} else {
			$this->state = 'ok';
			$this->updateEnable(null, 'quota');
		}

		return $fv;
	}

	function getDbServerNum()
	{
		$db = new Sqlite($this->__masterserver, "pserver");
		$list = $db->getTable(array('nname'));

		foreach ($list as $k => $l) {
			$nlist[] = $l['nname'];
		}

		sort($nlist);

		foreach ($nlist as $k => $l) {
			if ($l === $this->syncserver) {
				return $k + 1;
			}
		}
	}

	function notifyAll($msg, $parenttoo = true)
	{
		// DO the sending only for objects that contain the contactemail; For instance, if the mailaccount or 
		// ftpuser etc is being disabled, don't unncessarily bother all the parents about the disabling.

		global $gbl, $sgbl, $login, $ghtml;
		$name = ucfirst($sgbl->__var_program_name);

		if (!isset($this->contactemail) || !$this->contactemail) {
			return;
		}

		if (!isset($gbl->__tmp_var_email_list) || !is_array($gbl->__tmp_var_email_list)) {
			$gbl->__tmp_var_email_list = array();
		}

		$prev = isset($gbl->__tmp_var_email_list[$this->contactemail])
			? (string) $gbl->__tmp_var_email_list[$this->contactemail] : '';
		$gbl->__tmp_var_email_list[$this->contactemail] = $prev . "\n {$msg}";

		// Send Only one level up.

		if (!$parenttoo) {
			return;
		}

		$pp = $this->getParentO();

		if (is_object($pp) && isset($pp->contactemail) && $pp->contactemail) {
			$pprev = isset($gbl->__tmp_var_email_list[$pp->contactemail])
				? (string) $gbl->__tmp_var_email_list[$pp->contactemail] : '';
			$gbl->__tmp_var_email_list[$pp->contactemail] = $pprev . "\n {$msg}";
		}

	}

	function getChildNameFromDes($k)
	{
		if (cse($k, "_l")) {
			$k = substr($k, 0, strrpos($k, "_l"));
		} else if (cse($k, "_o")) {
			$k = substr($k, 0, strrpos($k, "_o"));
		} else if (cse($k, "_a")) {
			$k = substr($k, 0, strrpos($k, "_a"));
		}

		return $k;
	}

	function distributeChildQuota($oldv = null)
	{
		$cl = $this->getQuotaChildList();

	//	dprint("hello\n");

		$ql = $this->getQuotaVariableList();

		foreach ((array)$ql as $k => $v) {
			$list = $this->getQuotaAddList($k);

			if (!$list) {
				continue;
			}

			foreach ($list as $nk => $nv) {
				$this->priv->$nv = $this->priv->$k;
			}
		}


		// Important: When the priv flags are turned off or on, you need to to do the requeistie updatesubaction. 
		// Also for hardquota variables, the main value also should be impressed upon instantly.
		if ($oldv) {
			foreach ((array)$ql as $nk => $nv) {
				if (cse($nk, "_flag")) {
					// This is also done in collectquota, so should be made into a function that can be defined only once. 
					// Later...I removed it from there. NOw there is no more used variable for flags. ONly privs. 
					// Just set it and it will be done. 
					if ($this->priv->$nk !== $oldv->$nk) {
						if (!isset($this->__old_priv)) {
							$this->__old_priv = $oldv;
						}
						dprint("Warning. In {$this->getClname()} {$nk} is {$this->priv->$nk}: old value is " .
							"{$oldv->$nk} , Updateing the object.\n");
						$this->setUpdateSubaction("enable_{$nk}");
					}

					continue;
				}

				// Necessary for hardquota.

				if ($this->isHardQuota($nk) || $this->isForceQuota($nk)) {
					if ($this->priv->$nk !== $oldv->$nk) {
						if (!isset($this->__old_priv)) {
							$this->__old_priv = $oldv;
						}
						dprint("Warning. In {$this->getClname()} {$nk} is {$this->priv->$nk}: old value is " .
							"{$oldv->$nk} , Updateing the object.\n");
						$this->setUpdateSubaction("change_{$nk}");
					}
				}
			}
		}

		foreach ((array)$cl as $k => $v) {
			if (!cse($v, "_o") && !cse($v, "_l")) {
				continue;
			}

			if (cse($v, "_o")) {
				$chn = $this->getChildNameFromDes($v);

				dprintr("Distribute Child {$chn}:\n");

				$cb = $this->getObject($chn);

				// The child object is not a strict necessary and in some cases it may not exist at all. 
				// For instance in a forwarded domain, the uuser object will not exist, nor will the mail object.
				if (!$cb) {
					continue;
				}

				$ql = $cb->getQuotaVariableList();

				if ($ql) {
					foreach ($ql as $nk => $nv) {
						$cb->priv->$nk = $this->priv->$nk;
					}
					$cb->setUpdateSubaction();
				}

				$cb->distributeChildQuota($oldv);

				continue;
			}

		/* 
			// I am not sure if the quota should be synced ALL the list children too. The problem here is the load. 
			// But it is essential that _flag variables be properly synced throughout. But then it will take a long time. 
			// I think I will add this properly inside the collectquota and leave it here like this.
	
			if (cse($v, "_l")) {
				$chn = $this->getChildNameFromDes($v);
	
				$clist = $this->getList($chn);
	
				if (!$clist) {
					continue;
				}
	
				foreach($clist as $cb) {
					$ql = $cb->getQuotaVariableList();
	
					if ($ql) {
						foreach($ql as $nk => $nv) {
						//	if (!cse($nk, "_flag")) { continue; }
							$cb->priv->$nk = $this->priv->$nk;
						}
			
						$cb->setUpdateSubaction();
					}
				}
			
				$cb->distributeChildQuota($oldv);
			} 
		*/
		}
	}

	function getQuotaChildList()
	{
		$cnl = $this->getChildListFilter('q');
		$ret = null;

		if ($cnl) {
			foreach ($cnl as $v) {
				if ($this->isChildVariableSpecific($v)) {
					$ret[] = $v;
				}
			}
		}

		return $ret;
	}

	function getShowActions(&$alist, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_array($alist)) {
			$alist = array();
		}

		try {
			$object = $this->getObject($class);
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', "getShowActions getObject {$class}: " . $e->getMessage());
			}

			return $alist;
		}
		if (!is_object($object) || !method_exists($object, 'createShowAlist')) {
			return $alist;
		}

	//	$ol[] = "a=show&o={$class}";
		$ol = null;
		$onl = array();
		try {
			$object->createShowAlist($onl);
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', "getShowActions createShowAlist {$class}: " . $e->getMessage());
			}
			$onl = array();
		}
		if (!is_array($onl)) {
			$onl = array();
		}

		// Hack hack... Removing the '__title_main' from the alist. This is already present in the parent, 
		// and it will mix everything and screw up.
		unset($onl['__title_main']);

		unset($onl['action']);

		if (isset($onl['property']) && is_array($onl['property'])) {
			foreach ($onl['property'] as $_tq) {
				$onl[] = $_tq;
			}
		}

		unset($onl['property']);

		if ($onl) {
			foreach ($onl as $k => &$_to) {
				if (is_array($_to)) {
					continue;
				}

				if (csb($k, "__title")) {
					continue;
				}

				if (is_object($ghtml) && method_exists($ghtml, 'is_special_url')
					&& $ghtml->is_special_url($_to)) {
					$_to->purl = "n={$class}&{$_to->purl}";

					if (isset($_to->__internal)) {
						$_to->url = "n={$class}&{$_to->url}";
					}

					continue;
				}

				if (is_string($_to)) {
					$_to = "n={$class}&{$_to}";
				}
			}
			unset($_to);
		}
		$alist = lx_array_merge(array($alist, $ol, $onl));

		return $alist;
	}

	static function get_child_full_alist(&$alist, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$onl = exec_class_method($class, "get_full_alist");

		// Hack hack... Removing the '__title_main' from the alist. This is already present in the parent, 
		// and it will mix everything and screw up.
		unset($onl['__title_main']);

		unset($onl['action']);
		unset($onl['property']);

		if ($onl) {
			foreach ($onl as $k => &$_to) {
				if (is_array($_to)) {
					continue;
				}

				if (csb($k, "__title")) {
					continue;
				}

				if ($ghtml->is_special_url($_to)) {
					$_to->purl = "n={$class}&{$_to->purl}";

					if (isset($_to->__internal)) {
						$_to->url = "n={$class}&{$_to->url}";
					}

					continue;
				}

				$_to = "n={$class}&$_to";
			}
		}

		$alist = lx_array_merge(array($alist, $onl));

		return $alist;
	}

	function getExtraId() { return null; }

	function getChildShowActions(&$alist)
	{
		global $gl_parent_array;

		if (isset($gl_parent_array[$this->get__table()])) {
			foreach ($gl_parent_array[$this->get__table()] as $k => $n) {
				$alist = lx_array_merge(array($alist, exec_class_method($k, "createParentShowList", $this, $k)));
			}
		}

		return $alist;
	}

	function getListActions(&$alist, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$l = exec_class_method($class, 'createListAlist', $this, $class);

		$showAdd = true;
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && method_exists($sp, 'isOn')) {
					$showAdd = $sp->isOn('show_add_buttons');
				}
			}
		} catch (Throwable $e) {
			$showAdd = true;
		}
		if (!$showAdd && is_object($ghtml) && method_exists($ghtml, 'is_special_url')) {
			foreach ((array)$l as $k => $a) {
				if (!is_array($a) && !$ghtml->is_special_url($a) && is_string($a) && csa($a, "addform")) {
					unset($l[$k]);
				}
			}
		}

		$alist = lx_array_merge(array($alist, $l));

		//Hack hack... Removing the addform at this moment.
		return $alist;
	}

	function isLxclient()
	{
	//	if ($this->is__table('domain')) {
		if ($this->getClass() === 'domain') {
			return false;
		} else {
			return is_subclass_of($this, 'lxclient');
		}
	}

	function updateCommandCenter($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->commandCenter($param);

		return null;
	}

	function commandCenter($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_array($param)) {
			$param = array();
		}

		$this->ccenter_command = null;

		$this->ccenter_standard = isset($param['ccenter_standard'])
			? $param['ccenter_standard'] : '--- Not Selected ---';
		$this->ccenter_restart = isset($param['ccenter_restart'])
			? $param['ccenter_restart'] : 'off';

		$this->ccenter_command = isset($param['ccenter_command'])
			? $param['ccenter_command'] : null;

		// Presets as argv arrays for execCommand (security GG3) — never chained shell strings.
		$ccenterArgv = null;
		if ($this->ccenter_standard !== '--- Not Selected ---') {
			$restart = ($this->ccenter_restart === 'on');
			if ($this->ccenter_standard === 'Fix - DNS') {
				$ccenterArgv = array(array('sh', '/script/fixdns', '--server=all'));
				if ($restart) {
					$ccenterArgv[] = array('sh', '/script/restart-dns', '--server=all', '--force');
				}
				$this->ccenter_command = 'sh /script/fixdns --server=all';
			} elseif ($this->ccenter_standard === 'Fix - Web') {
				$ccenterArgv = array(array('sh', '/script/fixweb', '--server=all'));
				if ($restart) {
					$ccenterArgv[] = array('sh', '/script/restart-web', '--server=all', '--force');
				}
				$this->ccenter_command = 'sh /script/fixweb --server=all';
			} elseif ($this->ccenter_standard === 'Fix - PHP') {
				$ccenterArgv = array(array('sh', '/script/fixphp', '--server=all'));
				if ($restart) {
					$ccenterArgv[] = array('sh', '/script/restart-web', '--server=all', '--force');
				}
				$this->ccenter_command = 'sh /script/fixphp --server=all';
			} elseif ($this->ccenter_standard === 'Fix - Mail') {
				$ccenterArgv = array(array('sh', '/script/fixmail', '--server=all'));
				if ($restart) {
					$ccenterArgv[] = array('sh', '/script/restart-mail', '--server=all', '--force');
				}
				$this->ccenter_command = 'sh /script/fixmail --server=all';
			} elseif ($this->ccenter_standard === 'Fix - FTP') {
				$ccenterArgv = array(array('sh', '/script/fixftp-all', '--server=all'));
				if ($restart) {
					$ccenterArgv[] = array('sh', '/script/restart-ftp', '--server=all', '--force');
				}
				$this->ccenter_command = 'sh /script/fixftp-all --server=all';
			} elseif ($this->ccenter_standard === 'Fix - ALL') {
				$ccenterArgv = array(array('sh', '/script/fix-all', '--server=all'));
				if ($restart) {
					$ccenterArgv[] = array('sh', '/script/restart-all', '--server=all', '--force');
				}
				$this->ccenter_command = 'sh /script/fix-all --server=all';
			} elseif ($this->ccenter_standard === 'Fix - Traffic') {
				$ccenterArgv = array(array('sh', '/script/fixtraffic', '--day=1', '--server=all'));
				$this->ccenter_command = 'sh /script/fixtraffic --day=1 --server=all';
			} elseif ($this->ccenter_standard === 'List - Fix') {
				$ccenterArgv = array(array('find', '/script/', '-maxdepth', '1', '-type', 'f', '-name', 'fix*'));
				$this->ccenter_command = 'find /script/ -maxdepth 1 -type f -name fix*';
			} elseif ($this->ccenter_standard === 'List - Restart') {
				$ccenterArgv = array(array('find', '/script/', '-maxdepth', '1', '-type', 'f', '-name', 'restart*'));
				$this->ccenter_command = 'find /script/ -maxdepth 1 -type f -name restart*';
			} elseif ($this->ccenter_standard === 'List - ALL') {
				$ccenterArgv = array(array('find', '/script/', '-maxdepth', '1', '-type', 'f'));
				$this->ccenter_command = 'find /script/ -maxdepth 1 -type f';
			}
		}

		$toRun = ($ccenterArgv !== null) ? $ccenterArgv : $this->ccenter_command;
		$this->ccenter_output = '';
		$this->ccenter_error = '';
		if ($toRun) {
			// This is needed, otherwise if a command gets stuck it will keep tyring to execute the same command.
			// We are not at all using session now. We are just passing it to the next ccenter.
		//	if ($gbl) { $gbl->c_session->write(); }

			$res = $this->runCommandCenterExec($toRun);
			$this->ccenter_output = is_array($res) ? (string) ($res['output'] ?? '') : '';
			$this->ccenter_error = is_array($res) ? (string) ($res['error'] ?? '') : '';
		}

		$vlist['ccenter_standard'] = array('s', array('--- Not Selected ---', 
			'Fix - DNS', 'Fix - Web', 'Fix - PHP', 'Fix - Mail', 'Fix - FTP', 'Fix - ALL', 
			'Fix - Traffic', 'List - Fix', 'List - Restart', 'List - ALL'));

		$this->setDefaultValue('ccenter_standard', '--- Not Selected ---');

		$vlist['ccenter_restart'] = array('f', 'on', 'off');
		$this->setDefaultValue('ccenter_restart', 'off');

		$vlist['ccenter_command'] = null;
		// Keep Output / Error as named readonly textareas so stdout and stderr
		// show in their fields after Execute (type "T" had no name and null
		// error values were skipped by getVariable).
		$vlist['ccenter_output'] = null;
		$vlist['ccenter_error'] = null;
		$vlist['__v_next'] = 'commandcenter';
		$vlist['__v_button'] = 'Execute';

		return $vlist;
	}

	/**
	 * Run a Command Center command via kloxo-backend. Stdout → Output field,
	 * stderr / failures → Error field. Never swallow a failed RPC into blank
	 * boxes (kloxo_rl_driver returned array() on any Throwable).
	 *
	 * @param array|string $toRun
	 * @return array{output:string,error:string}
	 */
	function runCommandCenterExec($toRun): array
	{
		global $gbl, $login;

		$empty = array('output' => '', 'error' => '');
		$iid = isset($this->iid) ? $this->iid : (isset($this->nname) ? $this->nname : 'localhost');
		$sync = (isset($this->syncserver) && is_string($this->syncserver) && $this->syncserver !== '')
			? $this->syncserver : 'localhost';
		$master = isset($this->__masterserver) ? $this->__masterserver : null;

		$driverapp = null;
		if (is_object($gbl) && method_exists($gbl, 'getSyncClass')) {
			try {
				$driverapp = $gbl->getSyncClass($master, $sync, $this->get__table());
			} catch (Throwable $e) {
				$driverapp = null;
			}
		}
		if (!is_string($driverapp) || $driverapp === '') {
			$driverapp = 'linux';
		}
		$dclass = function_exists('kloxo_driver_class')
			? kloxo_driver_class($this->get__table(), $driverapp)
			: null;
		if (!is_string($dclass) || $dclass === '') {
			$dclass = 'pserver__linux';
		}

		try {
			if (!function_exists('rl_exec_get')) {
				throw new lxException(
					is_object($login) && method_exists($login, 'getThrow')
						? $login->getThrow('could_not_run_command')
						: 'could_not_run_command'
				);
			}
			$res = rl_exec_get($master, $sync, array($dclass, 'execCommand'), array($iid, $toRun));
		} catch (Throwable $e) {
			$msg = trim((string) $e->getMessage());
			if ($msg === '') {
				$msg = 'Command could not be run (kloxo-backend did not answer).';
			}

			return array('output' => '', 'error' => $msg);
		}

		if (!is_array($res)) {
			if (is_string($res) && $res !== '') {
				return array('output' => $res, 'error' => '');
			}

			return array(
				'output' => '',
				'error' => 'Command produced no result (empty backend reply).',
			);
		}

		$out = isset($res['output']) ? (string) $res['output'] : '';
		$err = isset($res['error']) ? (string) $res['error'] : '';
		if ($out === '' && $err === '') {
			$err = 'Command produced no output.';
		}

		return array('output' => $out, 'error' => $err);
	}

	function getSpecialObject($class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$this->isLxclient()) {
			dprint("Special object called in nonclient {$this->get__table()}:{$this->nname}\n");
		//	debugBacktrace();
		}

		$objectname = $class . "_o";

		// Don't ever call get_classvar_description from here. That will create an infinite loop.
		$name = get_real_class_variable($class, "__special_class");

		if (!$name) {
			$name = strfrom($class, "sp_");
		}

		$bname = $name . "_b";

		if (isset($this->$objectname)) {
			return $this->$objectname->$bname;
		}

		$obj = new $class($this->__masterserver, null, $this->getClName());
		$obj->get();

		$this->$objectname = $obj;
		if (!isset($obj->$bname) || !is_object($obj->$bname)) {
			$obj->$bname = new $bname(null, null, $this->getClName());
		}
		if ($bname === 'specialplay_b') {
			if (empty($obj->$bname->skin_name)) {
				$obj->$bname->skin_name = 'simplicity';
			}
			if (empty($obj->$bname->skin_color)) {
				$obj->$bname->skin_color = 'default';
			}
			if (empty($obj->$bname->icon_name)) {
				$obj->$bname->icon_name = 'collage';
			}
			if (empty($obj->$bname->button_type)) {
				$obj->$bname->button_type = 'font';
			}
			if (empty($obj->$bname->show_direction)) {
				$obj->$bname->show_direction = 'vertical';
			}
			if (empty($obj->$bname->language)) {
				$obj->$bname->language = 'en-us';
			}
			if (empty($obj->$bname->ssession_timeout)) {
				$obj->$bname->ssession_timeout = 18000;
			}
		}
		$obj->$bname->__parent_o = $this;

		return $obj->$bname;
	}

	function getDeleteChildListFilter()
	{
		$list = $this->getChildListFilter('d');

		return $list;
	}

	function DeleteFromHere($newserver)
	{
		$this->dbaction = 'syncdelete';
		$this->subaction = null;
		$this->syncserver = $newserver;
		$this->createSyncClass();
		$this->execInChildren('b', 'DeleteFromHere', $newserver);
	}

	// This function was used earlier because ddatabase had the syncserver in its nname. 
	// From now on, for the sake for transparency across clusters, main resources cannot have it.

	function fix_syncserver_nname_problem()
	{
		global $login;

		$rewrite = get_class_variable($this->get__table(), "__rewrite_nname_const");

		if ($rewrite && array_search_bool("syncserver", $rewrite)) {
			$newthis = clone $this;
			$newthis->syncserver = $newserver;

			foreach ($rewrite as $n) {
				$nnamelist[] = $newthis->$n;
			}

			$newthis->nname = implode($sgbl->__var_nname_impstr, $nnamelist);

			$sql = new Sqlite($this->__masterserver, $this->get__table());
			$res = $sql->getRows('nname', $newthis->nname);

			if ($res) {
				throw new lxException($login->getThrow("changed_name_already_exists"), '', $newthis->nname);
			}

			$this->__real_nname = $this->nname;
			$this->nname = $newthis->nname;
			$parent = $this->getParentO();
			$list = $this->get__table() . "_l";
			$parent->{$list}[$this->__real_nname] = null;
			unset($parent->{$list}[$this->__real_nname]);
			$parent->{$list}[$this->nname] = $this;
		}
	}

	function UpdateHeirarchy()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->dbaction = 'update';
		$this->subaction = null;

		// Sort of hack.. NEeded for the ttype to be set to the driver in case of vps
		$this->updateHeirarchySpecific();
		$this->execInChildren('b', 'UpdateHeirarchy');
	}

	function changePlanSpecific($plan) { }

	function updateHeirarchySpecific() { }

	function doDriverSpecific() { }

	function doServerSpecific() { }

	function AddToThere($newserver)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->dbaction = 'syncadd';
		$this->syncserver = $newserver;

		if (isset($this->__driverappclass)) {
			$this->__old_driver = $this->__driverappclass;
		}

		$this->createSyncClass();

		if ($sgbl->isHyperVM()) {
			$driverapp = $gbl->getSyncClass($this->__masterserver, $this->syncserver, 'vps');
			$this->ttype = $driverapp;
		}

		$this->doServerSpecific();
		$this->doDriverSpecific();

		$this->execInChildren('b', 'AddToThere', $newserver);
	}

	function extraBackup() { return false; }

	function extraRestore() { return $this->extraBackup(); }

	function backMeUpThere()
	{
		$this->setUpdateSubaction('top_level_network_backup');
		$this->createExtraVariables();
		$res = rl_exec_set(null, $this->getDataServer(), $this);

		return $res;
	}

	function restoreMeUpThere($oldserver, $backupfilepass)
	{
		$this->setUpdateSubaction('top_level_network_restore');
		$this->createExtraVariables();

		if (isLocalhost($oldserver) && !isLocalhost($this->getDataServer())) {
			$oldserver = getOneIPForLocalhost($this->getDataServer());
		}

		$this->__var_machine = $oldserver;
		$this->__var_backupfilepass = $backupfilepass;
		$res = rl_exec_set(null, $this->getDataServer(), $this);
	}

	function getDataServer()
	{
		return $this->syncserver;
	}

	function backMeUp($backupdir, $id)
	{
		$res = $this->backMeUpThere();

		$filename = $this->getBackupFileNameForObject($id);

		if (!is_array($res) || !isset($res['file'])) {
			dprint("No fileserv result for {$this->get__table()}:{$this->nname}\n");
			log_log("backup", "No fileserv result for {$this->get__table()}:{$this->nname}");

			return $filename;
		}

		getFromFileserv($this->getDataServer(), $res, "{$backupdir}/{$filename}");
		return $filename;
	}

	function restoreMeUp($bdir, $id)
	{
		$filename = $this->findBackupFileNameIntheDir($bdir, $id);

		if (!$filename) {
			dprint("Failed to get filename for {$this->get__table()}:{$this->nname} {$bdir}, {$id}\n");

			return;
		}

		dprint("Got filename for REstoremeup.... {$filename} \n\n\n");
		$res = cp_fileserv("{$bdir}/{$filename}");
		$this->restoreMeUpThere('localhost', $res);
	}

	// These are very complex backup/restore functions, and does not really work, 
	// because the file size is too high.
	function updateBackupOLD($param)
	{
		$bfile = tempnam("/tmp", "backupzip.zip");
		lunlink($bfile);
		$vd = createTempDir("/tmp", "backup");
		$list = $this->doCoreBackup($vd, $param);
		lxshell_zip($vd, $bfile, $list);
		lxfile_tmp_rm_rec($vd);

		$fname = $this->getBackupFileNameForObject('out-' . time());

		ob_end_clean();
		header('Content-Type: application/octet-stream');
		header("Content-Disposition: attachment; filename={$fname}");
		slow_print($bfile);
		flush();

		lunlink($bfile);

		exit;
	}

	function updateRestoreOLD($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$gbl->__var_list_flag = false;

		$param['nothing'] = null;
		$fname = $_FILES['restore_file_f']['tmp_name'];

		if (!lxfile_exists($fname)) {
			exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
			throw new lxException($login->getThrow('could_not_get_file'), '', $fname);
		}

		$param['switchserverlist'] = null;
		$param['_accountselect'] = array('all');
		$this->doCoreRestore($fname, $param);

		return null;
	}

	// These functions are very simple and backups and restores only the internal content 
	// doesn't restore the kloxo database structure. Useful only for database.

	function updateBackup($param)
	{
		global $login;

		$ret = $this->backMeUpThere();
		if (!is_array($ret) || !isset($ret['file'])) {
			$who = isset($this->nname) ? (string) $this->nname : '';
			throw new lxException(
				is_object($login) && method_exists($login, 'getThrow')
					? $login->getThrow('could_not_download_here')
					: 'could_not_download_here',
				'',
				$who
			);
		}

		$fname = $this->getBackupFileNameForObject('out-' . time());
		$size = 0;
		if (isset($ret['size']) && is_numeric($ret['size'])) {
			$size = (int) $ret['size'];
		}
		if (function_exists('kloxo_send_download_headers')) {
			kloxo_send_download_headers((string) $fname, $size);
		} else {
			while (@ob_end_clean()) {
				;
			}
			header('Content-Type: application/octet-stream');
			header('Content-Disposition: attachment; filename="' . basename((string) $fname) . '"');
		}
		printFromFileServ($this->syncserver, $ret);
		flush();

		exit;
	}

	function updateRestore($param)
	{
		global $login;

		$param['nothing'] = null;
		$fname = $_FILES['restore_file_f']['tmp_name'];

		if (!lxfile_exists($fname)) {
			exec_with_all_closed(array('sh', '/script/load-wrapper')); // argv (security KK1)
			throw new lxException($login->getThrow('could_not_get_file'), '', $fname);
		}

		$res = cp_fileserv($fname);
		$this->restoreMeUpThere('localhost', $res);
		$this->dbaction = 'clean';

		return null;
	}

	function isSimpleBackup() { return false; }

	function getNotExistingList(&$vlist, $var, $childclass, $sourceclassorlist)
	{
		if (is_array($sourceclassorlist)) {
			$list = $sourceclassorlist;
		} else {
			$list = get_namelist_from_objectlist($this->getList($sourceclassorlist));
		}

		$oblist = $this->getList($childclass);

		foreach ((array)$oblist as $ob) {
			$key = array_search($ob->$var, $list);
			if ($key !== false) {
				unset($list[$key]);
			}
		}

		if (!$list) {
			$vlist[$var] = array('M', 'none_free,all_have_been_assigned');
			$vlist['__v_button'] = array();

			return false;

		} else {
			$vlist[$var] = array('s', $list);

			return true;
		}
	}

	function doSimpleRestore($bfile, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$progname = $sgbl->__var_program_name;
		$cprogname = ucfirst($progname);

		if ($this->isLocalhost('syncserver')) {
			$rem = lxbackup::getMetaData($bfile);
		} else {
			$rem = rl_exec_get($this->__masterserver, $this->syncserver, array("lxbackup", "getMetaData"), array($bfile));
		}

		$ob = $rem->bobject;

	//	dprint($ob->getClName()); dprint($this->getClName());

		// Issue #671 - Fixed backup-restore issue
		// forum https://kloxocp.invalid/index.php?t=msg&th=16875
		// TODO!

		// MR -- make restore without detect client!
		if ($ob->getClName() !== $this->getClName()) {
		//	throw new lxException($login->getThrow('objectclassname_does_not_match'), '', "{$ob->getClName()} - {$this->getClName()}");
		}


		if ($gbl->__var_list_flag) {
			print("Contents of the backfile: Owner: {$ob->nname}.....\n");
		} else {
			print("Restoring backup for {$ob->nname}.....\n");
		}

		$ob->checkForConsistency(null, isset($param['_accountselect']) ? $param['_accountselect'] : null, true);

		// Restore the currenct client's quota. The person who is doing the restoring souldn't able to escape his new quota.
		if ($this->isLogin()) {
			$ob->priv = $this->priv;

			if (isset($this->listpriv)) {
				$ob->listpriv = $this->listpriv;
			}
		}

		$ob->__var_bc_filename = $bfile;

		if (!$gbl->__var_list_flag) {
			$ob->was();
			$ob->simpleRestoreMeUpThere();
		}
	}

	function doCoreRestore($bfile, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$progname = $sgbl->__var_program_name;
		$cprogname = ucfirst($progname);

		if (!class_exists('KloxoBackupJob', false) && is_file(dirname(__DIR__) . '/php/kloxo_backup_job.php')) {
			include_once dirname(__DIR__) . '/php/kloxo_backup_job.php';
		}
		if (class_exists('KloxoBackupJob', false)) {
			if (KloxoBackupJob::$liveAccount === '' && isset($this->nname)) {
				KloxoBackupJob::$liveAccount = KloxoBackupJob::accountName((string) $this->nname);
			}
			KloxoBackupJob::live('extract', 'Unpacking ' . basename((string) $bfile));
		}
		if (!class_exists('KloxoBackup', false) && is_file(dirname(__DIR__) . '/php/kloxo_backup.php')) {
			include_once dirname(__DIR__) . '/php/kloxo_backup.php';
		}
		if (class_exists('KloxoBackup', false)) {
			KloxoBackup::resetMailRestoreState();
		}

		if (!class_exists('KloxoCpanel', false) && is_file(dirname(__DIR__) . '/php/kloxo_cpanel.php')) {
			include_once dirname(__DIR__) . '/php/kloxo_cpanel.php';
		}
		if (class_exists('KloxoCpanel', false)) {
			try {
				$bfile = KloxoCpanel::prepareRestoreArchive((string) $bfile, $this);
			} catch (Throwable $e) {
				throw new lxException($login->getThrow('backup_file_corrupted'), '', $e->getMessage());
			}
		}

		$vd = lxbackup::createTmpDirIfitDoesntExist($bfile, true);

		if ($sgbl->isKloxo()) {
			try {
				$file = "{$vd}/{$progname}.file";
				$rem = getObjectFromFileWithThrow($file);
				$ob = $rem->bobject;
			} catch (Throwable $e) {
				$file = "{$vd}/lxadmin.file";
				$rem = getObjectFromFileWithThrow($file);
				$ob = $rem->bobject;
			}
		} else {
			$file = "{$vd}/{$progname}.file";
			$rem = getObjectFromFileWithThrow($file);
			$ob = $rem->bobject;
		}

		if (!is_object($ob) || !method_exists($ob, 'getClName')) {
			throw new lxException($login->getThrow('backup_file_corrupted'), '', $file);
		}

		if ($ob->getClName() !== $this->getClName()) {
			throw new lxException($login->getThrow('objectclassname_does_not_match'), '', "{$ob->getClName()} - {$this->getClName()}");
		}

		$gbl->__var_serverlist = isset($param['switchserverlist']) ? $param['switchserverlist'] : null;
		// Client Restore From File must apply, not only list (restore.php sets
		// this; restoreAccountInProcess did not and a leftover true skipped unpack).
		if (!isset($gbl->__var_list_flag) || $gbl->__var_list_flag !== true) {
			$gbl->__var_list_flag = false;
		}

		if ($gbl->__var_list_flag) {
			print("Contents of the backfile: Owner: {$ob->nname}.....\n");
		} else {
			print("Restoring backup for {$ob->nname}.....\n");
			if (class_exists('KloxoBackupJob', false)) {
				KloxoBackupJob::live('records', 'Checking ' . (string) $ob->nname);
			}
		}

		$accounts = null;
		if (isset($param['_accountselect']) && is_array($param['_accountselect']) && $param['_accountselect'] !== array()) {
			$accounts = $param['_accountselect'];
		} else {
			// Empty checkbox list used to mean "restore nothing useful"; treat
			// as restore all for client Restore From File.
			$accounts = array('all');
		}

		try {
			$ob->checkForConsistency(null, $accounts, true);
		} catch (Throwable $e) {
			print("Error '{$e}'\n");
			log_log("restore", "Error '{$e}");
			throw $e;
		}

		// Restore the currenct client's quota. The person who is doing the restoring 
		// souldn't able to escape his new quota.

		if ($this->isLogin()) {
			$ob->priv = $this->priv;

			if (isset($this->listpriv)) {
				$ob->listpriv = $this->listpriv;
			}
			if (isset($this->dnstemplate_list)) {
				$ob->dnstemplate_list = $this->dnstemplate_list;
			}
		}


		if (!$gbl->__var_list_flag) {
			$gbl->__restore_flag = true;
			// Serialized Kloxo-MR trees often omit __list_list / __object_list.
			// was() writes only those bookkeeping lists, so domains, mail and
			// subdomains stayed in memory and the restore still said done.
			// Per-object sync of mmail/web also ran before the domain row was
			// written; a backend error then dropped the domain. Persist SQLite
			// first (writeonly); applyAfterRestore rebuilds web/DNS/mail.
			if (method_exists($ob, 'prepareBackupRestoreTree')) {
				$ob->prepareBackupRestoreTree();
			}
			$expect = method_exists($ob, 'collectBackupRestoreExpect')
				? $ob->collectBackupRestoreExpect() : array();
			if (class_exists('KloxoBackupJob', false)) {
				KloxoBackupJob::live('records', 'Writing domains, mailboxes and settings');
			}
			$ob->was();
			if (method_exists($ob, 'missingBackupRestoreRows')) {
				$missing = $ob->missingBackupRestoreRows($expect);
				if ($missing) {
					throw new lxException($login->getThrow('restore_failed'), '',
						'not written: ' . implode(', ', $missing));
				}
			}

			$restoreList = (array) ($sgbl->__var_objectrestorelist ?? array());
			$restoreTotal = 0;
			foreach ($restoreList as $dCount) {
				if (is_object($dCount)) {
					$restoreTotal++;
				}
			}
			$restoreDone = 0;
			if (class_exists('KloxoBackupJob', false)) {
				KloxoBackupJob::live('files', $restoreTotal > 0 ? ('0 of ' . $restoreTotal) : 'Website files', 0, max(1, $restoreTotal));
			}
			foreach ($restoreList as $d) {
				if (!is_object($d)) {
					continue;
				}
				$restoreDone++;
				if (class_exists('KloxoBackupJob', false)) {
					$label = (method_exists($d, 'get__table') ? (string) $d->get__table() : 'object')
						. ':' . (isset($d->nname) ? (string) $d->nname : '');
					KloxoBackupJob::live('files', $label, $restoreDone, max(1, $restoreTotal));
				}

				try {
					print("Taking restore of '{$d->get__table()}:{$d->nname}'\n");
					log_log("restore", "Taking restore of '{$d->get__table()}:{$d->nname}'");
					$d->restoreMeUp($vd, $rem->ddate);
				} catch (Throwable $e) {
					print("Failed for taking restore of '{$d->get__table()}:{$d->nname}'\n");
					log_log("restore", "- Alert: Failed restore of '{$d->get__table()}:{$d->nname}'\n");
					$table = method_exists($d, 'get__table') ? (string) $d->get__table() : '';
					// mysqldb and mmail are imported again below. A single
					// backend failure must not skip the remaining databases
					// and mailboxes.
					if ($table === 'client') {
						throw $e;
					}
				}
			}

			if (class_exists('KloxoBackup', false) || is_file(dirname(__DIR__) . '/php/kloxo_backup.php')) {
				if (!class_exists('KloxoBackup', false)) {
					include_once dirname(__DIR__) . '/php/kloxo_backup.php';
				}
				// Panel rows alone left MariaDB schemas empty and Maildirs
				// outside /var/vmail/<domain>/<user>/Maildir. Import the dumps
				// and place the mail before rebuilding services.
				try {
					KloxoBackup::$restoreDataErrors = array();
					if (class_exists('KloxoBackupJob', false)) {
						KloxoBackupJob::live('databases', 'Importing database dumps');
					}
					KloxoBackup::restoreClientDatabases($vd, $ob);
					if (class_exists('KloxoBackupJob', false)) {
						KloxoBackupJob::live('mail', 'Placing mailboxes');
					}
					KloxoBackup::restoreClientMail($vd, $ob, (string) $rem->ddate);
					if (KloxoBackup::$restoreDataErrors !== array()) {
						$why = implode('; ', KloxoBackup::$restoreDataErrors);
						log_log('restore', 'restore data: ' . $why);
						throw new lxException($login->getThrow('restore_failed'), '', $why);
					}
				} catch (Throwable $e) {
					log_log('restore', 'restore data: ' . $e->getMessage());
					throw new lxException($login->getThrow('restore_failed'), '', $e->getMessage());
				}
				$src = KloxoBackup::readEnvironment($vd);
				if (class_exists('KloxoBackupJob', false)) {
					KloxoBackupJob::live('extras', 'Certificates and extra files');
				}
				try {
					KloxoBackup::unpackExtras($vd);
				} catch (Throwable $e) {
					log_log('restore', 'unpackExtras: ' . $e->getMessage());
				}
				$applied = array('applied' => array(), 'failed' => array(), 'rewrote_ip' => null);
				if (class_exists('KloxoBackupJob', false)) {
					KloxoBackupJob::live('services', 'Web, DNS and mail');
				}
				try {
					$applied = KloxoBackup::applyAfterRestore($src);
				} catch (Throwable $e) {
					$applied['failed'][] = $e->getMessage();
					log_log('restore', 'applyAfterRestore: ' . $e->getMessage());
				}
				$left = KloxoBackup::leftoverManualSteps($src, KloxoBackup::environmentSnapshot(), $applied);
				if (class_exists('KloxoBackupJob', false)) {
					KloxoBackupJob::live('finish', 'Writing the restore result');
				}
				$gbl->__var_restore_leftover = KloxoBackup::formatLeftover($left);
				if ($gbl->__var_restore_leftover !== '') {
					print("Still do by hand:\n{$gbl->__var_restore_leftover}\n");
				} else {
					print("Restore finished. No extra steps.\n");
				}
			}
		}

		lxfile_tmp_rm_rec($vd);
	}

	function doCoreBackup($bfile, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$progname = $sgbl->__var_program_name;

		$cprogname = ucfirst($progname);

		// Load the entire Backup
		print("Loading the Entire Database\n");
		$this->loadBackupAll();
		print("Done\n");

		$vd = createTempDir($sgbl->__path_serverfile, "backup");

		$rem = new Remote();
		$ver = $sgbl->__ver_major_minor;
		$rem->version = $ver;
		$rem->ddate = time();
		$cleanobject = clone $this;
		lxclass::clearChildrenAndParent($cleanobject);

		$rem->_clean_object = $cleanobject;
		$__var_backupid = $rem->ddate;

		print("Saving serialized\n");
		lfile_put_contents("{$vd}/{$progname}.metadata", serialize($rem));
		print("Done\n");
		$rem->_clean_object = null;
		$rem->bobject = $this;
		print("Saving serialized second\n");
		lfile_put_contents("{$vd}/{$progname}.file", serialize($rem));
		print("Done\n");

		$unbackuper = array();
		if (class_exists('KloxoBackup', false) || is_file(dirname(__DIR__) . '/php/kloxo_backup.php')) {
			if (!class_exists('KloxoBackup', false)) {
				include_once dirname(__DIR__) . '/php/kloxo_backup.php';
			}
			$unbackuper = KloxoBackup::unbackupNames();
		} else {
			$unbackuper = getRpmBranchList('unbackup');
		}
		if (!is_array($unbackuper)) {
			$unbackuper = array();
		}

		if (class_exists('KloxoBackup', false)) {
			$domains = array();
			$phpSel = array();
			foreach ((array) ($gbl->__var_objectbackuplist ?? array()) as $ob) {
				if (!is_object($ob) || !method_exists($ob, 'get__table')) {
					continue;
				}
				$t = $ob->get__table();
				if ($t !== 'domain' && $t !== 'mmail' && $t !== 'web') {
					continue;
				}
				$n = isset($ob->nname) ? (string) $ob->nname : '';
				if ($n === '') {
					continue;
				}
				$domains[] = $n;
				if (isset($ob->php_selected) && is_string($ob->php_selected) && $ob->php_selected !== '') {
					$phpSel[$n] = $ob->php_selected;
				}
			}
			$env = KloxoBackup::environmentSnapshot(array(
				'scope' => (isset($this->nname) && (string) $this->nname === 'admin') ? 'admin' : 'client',
				'name' => (string) ($this->nname ?? ''),
				'domains' => array_values(array_unique($domains)),
				'php_selected' => $phpSel,
			));
			KloxoBackup::writeEnvironment($vd, $env);
			try {
				KloxoBackup::packExtras($vd, $env);
			} catch (Throwable $e) {
				print("Optional extras skipped: {$e->getMessage()}\n");
				log_log('backup', 'packExtras: ' . $e->getMessage());
			}
		}

		foreach ((array) ($gbl->__var_objectbackuplist ?? array()) as $d) {
			if (!is_object($d)) {
				continue;
			}
			$e = true;
			foreach ($unbackuper as $b) {
				if (($d->get__table() === 'client') && ($d->nname === $b)) {
					$e = false;
				}
			}

			if (!$e) {
				continue;
			}
			if (strpos((string) $d->nname, '@') !== false) {
				continue;
			}

			try {
				print("Taking backup of '{$d->get__table()}:{$d->nname}'\n");
				log_log("backup", "Taking backup of '{$d->get__table()}:{$d->nname}'");
				$d->backMeUp($vd, $rem->ddate);
			} catch (Throwable $ex) {
				print("Failed for taking backup of '{$d->get__table()}:{$d->nname}'\n");
				log_log("backup", "- Alert: Failed backup of '{$d->get__table()}:{$d->nname}'\n");
				$table = method_exists($d, 'get__table') ? (string) $d->get__table() : '';
				$exMsg = isset($ex->__full_message) ? (string) $ex->__full_message : $ex->getMessage();
				// Orphan panel DB row (MariaDB 1049): do not abort the whole backup.
				if ($table === 'mysqldb' && class_exists('KloxoBackup', false)
					&& KloxoBackup::isUnknownDatabaseError($exMsg)) {
					$skipName = isset($d->nname) ? (string) $d->nname : '';
					KloxoBackup::noteBackupWarning(
						'skipped missing DB: ' . ($skipName !== '' ? $skipName : 'database')
					);
					print("Skipped missing database '{$skipName}' (not in MariaDB)\n");
					continue;
				}
				if (in_array($table, array('client', 'mysqldb', 'mmail'), true)) {
					throw $ex;
				}
			}
		}

		print("Wait for zipping (and send to remote server if enable) process...\n");

		$list = lscandir_without_dot($vd);

		lxfile_mkdir(dirname($bfile));

		lxshell_tgz($vd, $bfile, $list);

		if (!lxfile_exists("/home/lx_debug_backup")) {
			lxfile_tmp_rm_rec($vd);
		}
	}

	function simpleBackMeupThere()
	{
		$this->setUpdateSubaction('top_level_simple_backup');
		$this->createExtraVariables();
		rl_exec_set(null, $this->syncserver, $this);
	}

	function simpleRestoreMeUpThere()
	{
		$this->setUpdateSubaction('top_level_simple_restore');
		$this->createExtraVariables();
		$res = rl_exec_set(null, $this->syncserver, $this);
	}

	function doSimpleBackup($bfile, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$progname = $sgbl->__var_program_name;
		$cprogname = ucfirst($progname);

		// Load the entire Backup
		$this->loadBackupAll();

		$fullrem = new Remote();
		$ver = $sgbl->__ver_major_minor;
		$fullrem->version = $ver;
		$fullrem->ddate = time();
		$cleanobject = clone $this;
		lxclass::clearChildrenAndParent($cleanobject);

		$singlerem = clone $fullrem;
		$singlerem->_clean_object = $cleanobject;

		$fullrem->bobject = $this;

		// Do a was on the login would take a huge amount of time. Let us not do it.

		$this->__var_bc_metafile = serialize($fullrem);
		$this->__var_bc_metadata = serialize($singlerem);
		$this->__var_bc_filename = $bfile;

		foreach ($param as $k => $v) {
			if (csb($k, "backupextra_")) {
				$kk = "__var_bc_{$k}";
				$this->$kk = $v;
			}
		}

		$this->simpleBackMeupThere();
	}

	function getZiptype()
	{
		// Issue #671 - Fixed backup-restore issue
		// change to tgz for default that make less space especially temp process

		if (file_exists("../etc/flag/backup_compress_disabled.flg")) {
			return "tar";
		} else {
			return "tgz";
		}
	}

	function getBackupFileNameForObject($id)
	{
		if (isset($this->__real_nname)) {
			$name = $this->__real_nname;
		} else {
			$name = $this->nname;
		}

		$end = $this->getZiptype();

		$filename = "{$name}-{$this->get__table()}-any-{$id}.{$end}";

		return $filename;
	}

	function findBackupFileNameIntheDir($bdir, $id)
	{
		if (isset($this->__real_nname)) {
			$name = $this->__real_nname;
		} else {
			$name = $this->nname;
		}

		if (lxfile_exists("{$bdir}/{$name}-{$this->get__table()}-any-{$id}.tgz")) {
			return "{$name}-{$this->get__table()}-any-{$id}.tgz";
		} else if (lxfile_exists("{$bdir}/{$name}-{$this->get__table()}-any-{$id}.zip")) {
			return "{$name}-{$this->get__table()}-any-{$id}.zip";
		}

		$base = "^{$name}-{$this->get__table()}-[^-]*-{$id}.*";
		$list = lscandir_without_dot($bdir);

		foreach ($list as $l) {
			if (preg_match("/{$base}/i", $l)) {
				return $l;
			}
		}

		dprint("Coudln't Get the filname... Most likely Mysqldb... Trying with __servername\n");

		// Only needed for mysqldb...
		$base = "{$name}___[^-]*-{$this->get__table()}-[^-]*-{$id}.*";
		$list = lscandir_without_dot($bdir);

		foreach ($list as $l) {
			if (preg_match("/{$base}/i", $l)) {
				return $l;
			}
		}

		// Members can sit in a subdirectory of the extract tree.
		if (!class_exists('KloxoBackup', false)) {
			$kb = dirname(__DIR__) . '/php/kloxo_backup.php';
			if (is_file($kb)) {
				include_once $kb;
			}
		}
		if (class_exists('KloxoBackup', false)) {
			$table = preg_quote((string) $this->get__table(), '/');
			$safe = preg_quote((string) $name, '/');
			$hit = KloxoBackup::findExtractedFile((string) $bdir, '/^' . $safe . '-' . $table . '-.*\.(tgz|tar|zip)$/i');
			if ($hit === '') {
				$hit = KloxoBackup::findExtractedFile((string) $bdir, '/^' . $safe . '___.*-' . $table . '-.*\.(tgz|tar|zip)$/i');
			}
			$root = realpath((string) $bdir);
			$full = $hit !== '' ? realpath($hit) : false;
			if (is_string($root) && is_string($full) && str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
				return substr($full, strlen($root) + 1);
			}
		}
	}

	/**
	 * Re-attach backup children to the lists was() actually writes.
	 * Unserialize of a Kloxo-MR archive can leave domain_l / mmail_o /
	 * mailaccount_l populated while __list_list and __object_list are empty.
	 */
	function registerBackupChildren()
	{
		foreach ((array) $this->getBackupChildList() as $c) {
			if (cse($c, '_l')) {
				$cn = $this->getChildNameFromDes($c);
				if (!isset($this->$c) || !$this->$c) {
					continue;
				}
				$this->__list_list = array_push_unique($this->__list_list, $cn);
				foreach ((array) $this->$c as $ch) {
					if (!is_object($ch)) {
						continue;
					}
					$ch->__parent_o = $this;
					if (method_exists($ch, 'registerBackupChildren')) {
						$ch->registerBackupChildren();
					}
				}
			}
			if (cse($c, '_o')) {
				$cn = $this->getChildNameFromDes($c);
				if (!isset($this->$c) || !is_object($this->$c)) {
					continue;
				}
				$this->__object_list = array_push_unique($this->__object_list, $cn);
				$this->{$c}->__parent_o = $this;
				if (method_exists($this->$c, 'registerBackupChildren')) {
					$this->$c->registerBackupChildren();
				}
			}
		}
	}

	/** Restore writes the panel DB; system config is rebuilt after unpack. */
	function markRestoreWriteonly()
	{
		$this->metadbaction = 'writeonly';
		foreach ((array) $this->getBackupChildList() as $c) {
			if (cse($c, '_l') && isset($this->$c) && $this->$c) {
				foreach ((array) $this->$c as $ch) {
					if (is_object($ch) && method_exists($ch, 'markRestoreWriteonly')) {
						$ch->markRestoreWriteonly();
					}
				}
			}
			if (cse($c, '_o') && isset($this->$c) && is_object($this->$c)
				&& method_exists($this->$c, 'markRestoreWriteonly')) {
				$this->$c->markRestoreWriteonly();
			}
		}
	}

	function prepareBackupRestoreTree()
	{
		$this->registerBackupChildren();
		$this->markRestoreWriteonly();
	}

	/**
	 * Domain / mail rows consistency marked for add or update.
	 *
	 * @return list<array{table:string,nname:string}>
	 */
	function collectBackupRestoreExpect()
	{
		$out = array();
		$this->collectBackupRestoreExpectInto($out);
		return $out;
	}

	function collectBackupRestoreExpectInto(&$out)
	{
		$table = method_exists($this, 'get__table') ? (string) $this->get__table() : '';
		$act = isset($this->dbaction) ? (string) $this->dbaction : '';
		if (in_array($table, array('domain', 'mailaccount', 'mmail'), true)
			&& ($act === 'add' || $act === 'update')
			&& isset($this->nname) && (string) $this->nname !== '') {
			$out[] = array('table' => $table, 'nname' => (string) $this->nname);
		}
		foreach ((array) $this->getBackupChildList() as $c) {
			if (cse($c, '_l') && isset($this->$c) && $this->$c) {
				foreach ((array) $this->$c as $ch) {
					if (is_object($ch) && method_exists($ch, 'collectBackupRestoreExpectInto')) {
						$ch->collectBackupRestoreExpectInto($out);
					}
				}
			}
			if (cse($c, '_o') && isset($this->$c) && is_object($this->$c)
				&& method_exists($this->$c, 'collectBackupRestoreExpectInto')) {
				$this->$c->collectBackupRestoreExpectInto($out);
			}
		}
	}

	/**
	 * @param list<array{table:string,nname:string}> $expect
	 * @return list<string>
	 */
	function missingBackupRestoreRows($expect)
	{
		$missing = array();
		foreach ((array) $expect as $row) {
			if (!is_array($row)) {
				continue;
			}
			$table = (string) ($row['table'] ?? '');
			$nname = (string) ($row['nname'] ?? '');
			if ($table === '' || $nname === '') {
				continue;
			}
			if (!function_exists('exists_in_db') || !exists_in_db(null, $table, $nname)) {
				$missing[] = $table . ':' . $nname;
			}
		}
		return $missing;
	}

	function getBackupChildList()
	{
		$list = $this->getChildListFilter('b');
		$list1 = $this->getChildListFilter('B');
		return lx_array_merge(array($list1, $list));
	}

	function getDisplayBackupChildList()
	{
		$list = $this->getChildListFilter('B');
		return $list;
	}

	function getResourceChildList()
	{
		$list = $this->getChildListFilter('R');

		return $list;
	}

	function getChildList()
	{
		$list = $this->getChildListFilter('');

		return $list;
	}

	function getChildListFilter($s)
	{
		$ret = null;
		$q = $this->getVarDescrList(0);

		foreach ((array)$q as $k => $v) {
			if (!cse($k, "_o") && !cse($k, "_l") && !cse($k, "_a")) {
				continue;
			}
			if ($s && !csa($v, $s)) {
				continue;
			}
			$ret[$k] = $k;
		}

		return $ret;
	}

	function fixPrivUnset()
	{
		$list = $this->getQuotaVariableList();

		foreach ($list as $k => $v) {
			if (!(cse($k, "_num") || cse($k, "_usage") || cse($k, "_flag"))) {
				continue;
			}
			if (isset($this->priv->$k)) {
				continue;
			}
			if (cse($k, "_flag")) {
				$this->priv->$k = "Off";
			} else {
				$this->priv->$k = "Unlimited";
			}
		}
	}

	function inheritSynserverFromParent() { return true; }

	function convertToUnmodifiable(&$vlist)
	{
		foreach ($vlist as $k => $v) {
			$vlist[$k] = array('M', $v);
		}
	}

	function getQuotaVariableList()
	{
		$vl = getDbvariable("quotavar", $this->get__table());

		$vlist = null;

		foreach ((array)$vl as $k => $v) {
			if ($this->isQuotaVariable($k)) {
				// Need to put all the flag variables, which are actually checkboxes at the end. Mixing them up seem to screw up Ie, 
				// especially when adding domains.
				if (cse($k, "_flag")) {
					$vlist_flag[$k] = array();
				} else {
					$vlist[$k] = array();
				}
			}
		}

		if (isset($vlist_flag)) {
			$vlist = lx_array_merge(array($vlist, $vlist_flag));
		}

		return $vlist;
	}

	function getDeadQuotaVariableList()
	{
		$vl = $this->getVarDescrList(0);
		$vlist = null;

		foreach ($vl as $k => $v) {
			if (cse($k, "_o") || cse($k, "_l") || cse($k, "_a")) {
				continue;
			}
			if ($this->isDeadQuotaVariable($k)) {
				if (isset($this->priv)) {
					if (!isset($this->priv->$k)) {
						$this->priv->$k = '-';
					}
					$vlist[$k] = $this->priv->$k;
				}
			}
		}

		return $vlist;
	}

	function getResUnit($name, $val = null)
	{
		return null;
	}

	function createShowUpdateform()
	{
		return null;
	}


	function createShowSclist()
	{
		return null;

	}

	static function getTextAreaProperties($var)
	{
		if ($var === 'ccenter_output' || $var === 'ccenter_error') {
			return array("height" => 12, "width" => "95%");
		}

		return array("height" => 10, "width" => "85%");
	}

	function getToggleUrl(&$alist)
	{
		if ($this->isLogin() || $this->isAdmin()) {
			return;
		}

		if (isOn($this->status)) {
			$alist[] = "a=update&sa=disable";
		} else {
			$alist[] = "a=update&sa=enable";
		}
	}

	function getQuickClass() { return null; }

	function createShowAddform()
	{
		return null;
	}

	function isDeadQuotaVariable($k)
	{
		$descr = get_classvar_description(get_class($this), $k);

		if (csa($descr[0], 'D')) {
			return true;
		}

		return false;
	}

	function isListQuotaVariable($k)
	{
		$descr = get_classvar_description(get_class($this), $k);

		if (csa($descr[0], 'Q')) {
			return true;
		}

		return false;
	}

	function isForceQuota($k) { return false; }

	function isHardQuota($k)
	{
		$descr = get_classvar_description(get_class($this), $k);

		if (csa($descr[0], 'h')) {
			return $this->isQuotaVariableSpecific($k);
		}

		return false;
	}

	function isRealQuotaVariable($k) { return false; }

	function isQuotaVariable($k)
	{
		$descr = get_classvar_description(get_class($this), $k);

		if (!is_array($descr) || !isset($descr[0])) {
			return false;
		}

		if (csa($descr[0], 'q')) {
			return $this->isQuotaVariableSpecific($k);
		}

		return false;
	}

	static function getquotaclass($class)
	{
		return $class;
	}

	function isChildVariableSpecific($var)
	{
		return true;
	}

	function isQuotaVariableSpecific($var)
	{
		return true;
	}

	function showPrivInResource()
	{
		return true;
	}
}

#[AllowDynamicProperties]
class LxaClass extends Lxclass
{
	function get() { }

	function write() { }

	static function createListAlist($parent, $class)
	{
		return null;
	}
}

class misc_b extends lxaclass
{
}

class listpriv extends lxaclass
{

	// listpriv is a bit trickier than we first thought. For the admin, the quota is actually dynamic, 
	// and is equal to the list of pservers, and their corresponding ip addresses. For other clients, 
	// the listquota is static. To get this dynamic list quota for the admin, you need to access the parent 
	// (admin) object from inside listpriv, which is actually impossible, since listpriv, being an internal object, 
	// is automatically initialiazed when the database is loaded. Anyway, currently I have just added 
	// listpriv->__parent_o = $this inside the getThisFromDb->setFromArray() in the lxdb. This is actually not a hack, 
	// and should work pretty much fine, since setFromArray is a fundamental function and called by everyone to 
	// initialize the objects.
	function __get($var)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!isset($this->__parent_o)) {
			return null;
		}

		$parent = $this->__parent_o;

		if (!$parent || !$parent->isAdmin()) {
			return null;
		}

		if (cse($var, 'pserver_list')) {
			$slist = $parent->getRealPserverList(strtil($var, "pserver_list"));
			$this->$var = get_namelist_from_objectlist($slist);
			return $this->$var;
		}

		if (cse($var, 'dnstemplate_list')) {
			$this->$var = DomainBase::getDnsTemplateList($parent);

			return $this->$var;
		}

		if (cse($var, 'dbtype_list')) {
			return $sgbl->__var_dblist;
		}
		return null;
	}
}

class priv extends Lxaclass
{
	function  display($var)
	{
		if ($this->$var === null) {
			return '-';
		} else {
			return resource::privdisplay($var, $var, $this->$var);
		}
	}

	function __get($var)
	{
		if (!isset($this->__parent_o)) {
			dprint("error No parent... {$this->nname} {$this->__class}\n");
		}

		if (cse($var, '_flag')) {
			if (isset($this->__parent_o) && $this->__parent_o->isAdmin()) {
				$this->$var = 'on';
			} else {
				$this->$var = 'on';
			}
			return $this->$var;
		}

		return '-';
	}
}

class Used extends priv
{
	function __get($var)
	{
		if (cse($var, '_num')) {
			$this->$var = '0';
			return $this->$var;
		}
		
		return "-";
	}
}

class LxMailClass extends Lxaclass
{
	static function createListAlist($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$alist[] = "a=list&c={$class}";
		
		return $alist;
	}

	static function createListAddForm($parent, $class)
	{
		return true;
	}
}

abstract class LxlClass extends Lxclass
{
	function get() { }

	function write() { }
}

class lxDriverClass extends Lxclass
{
	function get() { }

	function write() { }

	function dosyncToSystemPre() { }

	function dosyncToSystemPost() { }

	static function installMe() { }

	static function unInstallMe() { }

	function dbactionDelete()
	{
		if_demo_throw_exception();
	}

	function dbactionAdd()
	{
		if_demo_throw_exception();
	}

	function dbactionUpdate($subaction)
	{
		if_demo_throw_exception();
	}

	function do_backup()
	{
		$dir = sys_get_temp_dir() . '/kloxo-backup-empty-' . getmypid();
		if (!is_dir($dir)) {
			@mkdir($dir, 0700, true);
		}

		return array($dir, array());
	}

	function do_restore($docd) { }

	function do_backup_cleanup($list) { return; }

	function top_level_central_back()
	{
		$bc = $this->do_backup();
		
		if (!isset($this->main->__save_variable)) {
			$this->main->__save_variable = null;
		}
		
		return array('savelist' => $this->main->__save_variable, 'back' => $bc);
	}

	function top_level_central_back_clean()
	{
		$this->do_backup_cleanup($this->main->__save_bc);
	}

	function top_level_network_backup($logto = null)
	{
		$bc = $this->do_backup();

		if (!kcount($bc[1] ?? null)) {
			$bc[1][] = 'blank_file';
			lxfile_touch("{$bc[0]}/blank_file");
		}
		if ($this->main->getZiptype() === 'zip') {
			$res = zip_to_fileserv($bc[0], $bc[1], $logto);
		} else if ($this->main->getZiptype() === 'tar') {
			$res = tar_to_fileserv($bc[0], $bc[1], $logto);
		} else {
			$res = tgz_to_fileserv($bc[0], $bc[1], $logto);
		}

		$this->do_backup_cleanup($bc);
		
		return $res;
	}

	function top_level_simple_backup()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$progname = $sgbl->__var_program_name;

		$dir = dirname($this->main->__var_bc_filename);
		$name = basename($this->main->__var_bc_filename);

		$firstname = strtil($name, "-");
		lxfile_mkdir($dir);
		$list = lscandir_without_dot($dir);

		$bc = $this->do_backup();

		$tmpdir = createTempDir("$sgbl->__path_tmp", "backupfile");

		lfile_put_contents("$tmpdir/{$progname}.file", $this->main->__var_bc_metafile);
		lfile_put_contents("$tmpdir/{$progname}.metadata", $this->main->__var_bc_metadata);
		$newarray = lx_array_merge(array($bc[1], array("$tmpdir/{$progname}.file", "$tmpdir/{$progname}.metadata")));

		if ($this->main->getZiptype() === 'zip') {
			lxshell_zip($bc[0], $this->main->__var_bc_filename, $newarray);
		} else if ($this->main->getZiptype() === 'tar') {
			lxshell_tar($bc[0], $this->main->__var_bc_filename, $newarray);
		} else {
			lxshell_tgz($bc[0], $this->main->__var_bc_filename, $newarray);
		}

		print_time("cpzip", "Copy and Zip");
		lxfile_tmp_rm_rec("$tmpdir");
		$this->do_backup_cleanup($bc);
	}

	function top_level_network_restore()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$machine = $this->main->__var_machine;
		$backupfilepass = $this->main->__var_backupfilepass;
		$docd = tempnam("/tmp", "network_restore");

		dprint("Top Level Restore.. Got the remote file..\n");
		dprint($machine);
		dprintr($backupfilepass);
		dprint("\n");
		getFromFileserv($machine, $backupfilepass, $docd);
		$this->do_restore($docd);
		lunlink($docd);
	}

	function top_level_simple_restore()
	{
		$this->do_restore($this->main->__var_bc_filename);
	}

	function mydbactionUpdate()
	{
		$totalres = null;
		
		if (is_array($this->main->subaction)) {
			foreach ($this->main->subaction as $sub) {

				if (csb($sub, "top_level_")) {
					$res = $this->$sub();
				} else {
					$res = $this->dbactionUpdate($sub);
				}
				$totalres = lx_array_merge(array($totalres, $res));
			}
		} else {

			$sub = $this->main->subaction;

			if (csb($sub, "top_level_")) {
				$res = $this->$sub();
			} else {
				$res = $this->dbactionUpdate($sub);
			}

			$totalres = $res;
		}

		return $totalres;
	}

	function dosyncToSystem()
	{
		$this->dosyncToSystemPre();

		switch ($this->main->dbaction) {
			case "syncdelete":
			case "delete" :
				$res = $this->dbactionDelete();
			
				break;

			case "syncadd":
			case "add" :
				$res = $this->dbactionAdd();
			
				break;

			case "update":
				// Calling Our mydbactionupdate Which will in turn call the real dbactionupdate defined in the class.
				$res = $this->mydbactionUpdate();
				
				break;
		}

		$this->dosyncToSystemPost();

		return $res;
	}
}

class ddatabase
{
}

