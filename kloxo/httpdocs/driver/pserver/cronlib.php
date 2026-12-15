<?php

class Cron extends Lxdb
{
	static $__table = 'cron';

	// Core
	static $__desc = array("", "", "cron_scheduled_task");

	static $__desc_nname = array("", "", "min");
	static $__desc_minute = array("", "", "minute");
	static $__desc_hour = array("", "", "hour");
//	static $__desc_weekday = array("", "", "day_of_week");
	static $__desc_weekday = array("", "", "week");
	static $__desc_ddate = array("", "", "date");
	static $__desc_month = array("", "", "month");
	static $__desc_command = array("n", "", "command", URL_SHOW);
	static $__desc_ttype_v_simple = array("", "", "simple");
	static $__desc_ttype_v_complex = array("", "", "standard");
	static $__desc_ttype = array("", "", "type");
	static $__desc_cron_day_hour = array("", "", "if_every_day_the_hour");
	static $__desc_simple_cron = array("", "", "period");
	static $__desc_argument = array("", "", "argument");
	static $__desc_username = array("", "", "user_name");
	static $__desc_syncserver = array("", "", "syncserver");
	static $__desc_mailto = array("", "", "");
	static $__acdesc_update_update = array("", "", "cron scheduled_task");

	static $minutelist = null;
	static $hourlist = null;
	static $ddatelist = null;
	static $monthlist = null;
	static $weekdaylist = null;

	function display($var)
	{
		$x = '-';

		if ($this->ttype === 'simple') {
			if ($this->simple_cron === 'every-day') {
				if ($var === 'minute') {
					$x = '0';
				} elseif ($var === 'hour') {
					$x = $this->cron_day_hour;
				} elseif ($var === 'ddate') {
					$x = '--all--';
				} else {
					$x = $this->$var;
				}
			} elseif ($this->simple_cron === 'every-hour') {
				if ($var === 'minute') {
					$x = '0';
				} elseif ($var === 'hour') {
					$x = '--all--';
				} elseif ($var === 'ddate') {
					$x = '--all--';
				} else {
					$x = $this->$var;
				}
			} elseif ($this->simple_cron === 'every-minute') {
				if ($var === 'minute') {
					$x = '--all--';
				} elseif ($var === 'hour') {
					$x = '--all--';
				} elseif ($var === 'ddate') {
					$x = '--all--';
				} else {
					$x = $this->$var;
				}
			} else {
				$x = $this->$var;
			}
		} else {
			$cur = $this->$var;
			if (is_array($cur)) {
				$cur = implode(',', $cur);
			}
			if (is_string($cur) && stripos($cur, '--all--') !== false) {
				$x = '--all--';
			} else {
				$x = $cur;
			}
		}

		if ($x === null || $x === '') {
			$x = '-';
		}

		return $x;
	}

	/**
	 * Cron Tasks are available to the admin and to accounts whose Resource Plan
	 * has the "Enable Cron" option (cron_manage_flag) on. Cron runs commands as
	 * the client's Unix user, so the answer is false when the account is unknown.
	 */
	static function cronAllowed($account = null): bool
	{
		global $login;

		if ($account === null) {
			$account = $login;
		}
		if (!is_object($account)) {
			return false;
		}
		if (isset($account->nname) && $account->nname === 'admin') {
			return true;
		}
		if (method_exists($account, 'isAdmin') && $account->isAdmin()) {
			return true;
		}
		if (!isset($account->priv) || !is_object($account->priv)) {
			return false;
		}

		return (bool) $account->priv->isOn('cron_manage_flag');
	}

	static function createListAlist($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($parent->getClass() !== 'pserver') {
			if (!self::cronAllowed()) {
				return array();
			}
		}

		$alist[] = "a=list&c=$class";

		$alist[] = "a=addform&c=$class&dta[var]=ttype&dta[val]=simple";
		$alist[] = "a=addform&c=$class&dta[var]=ttype&dta[val]=complex";

		return $alist;
	}

	function __construct($masterserver, $readserver, $name)
	{
		if (!self::$minutelist) {
			self::$minutelist[] = '--all--';

			foreach (range(0, 59) as $i) {
				self::$minutelist[] = $i;
			}

			self::$hourlist[] = '--all--';

			foreach (range(0, 23) as $i) {
				self::$hourlist[] = $i;
			}
			
			self::$ddatelist[] = '--all--';

			foreach (range(1, 31) as $i) {
				self::$ddatelist[] = $i;
			}

			self::$weekdaylist[] = '--all--';
			self::$weekdaylist[] = 'sunday';
			self::$weekdaylist[] = 'monday';
			self::$weekdaylist[] = 'tuesday';
			self::$weekdaylist[] = 'wednesday';
			self::$weekdaylist[] = 'thursday';
			self::$weekdaylist[] = 'friday';
			self::$weekdaylist[] = 'saturday';

			self::$monthlist[] = '--all--';
			self::$monthlist[] = 'January';
			self::$monthlist[] = 'February';
			self::$monthlist[] = 'March';
			self::$monthlist[] = 'April';
			self::$monthlist[] = 'May';
			self::$monthlist[] = 'June';
			self::$monthlist[] = 'July';
			self::$monthlist[] = 'August';
			self::$monthlist[] = 'September';
			self::$monthlist[] = 'October';
			self::$monthlist[] = 'November';
			self::$monthlist[] = 'December';
		}

		parent::__construct($masterserver, $readserver, $name);
	}

	// Objects
	
	function createExtraVariables()
	{
		$parent = $this->getParentO();
		$this->__var_mailto = (is_object($parent) && isset($parent->cron_mailto))
			? $parent->cron_mailto : '';
		$username = '';
		if (is_object($parent) && isset($parent->username) && is_string($parent->username)) {
			$username = $parent->username;
		} elseif (isset($this->username) && is_string($this->username)) {
			$username = $this->username;
		}

		$this->__var_cron_list = array();
		$this->__var_user_list = array();
		$this->__var_web_php = array();

		if ($username === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
			return;
		}

		try {
			$mydb = new Sqlite($this->__masterserver, "cron");
			$rows = $mydb->getRows('username', $username);
			$this->__var_cron_list = is_array($rows) ? $rows : array();

			$mydb = new Sqlite($this->__masterserver, "uuser");
			$userlist = $mydb->getRows('nname', $username);
			$this->__var_user_list = (is_array($userlist) && isset($userlist[0]) && is_array($userlist[0]))
				? $userlist[0] : array();

			// Map each site (domain/subdomain web nname) → Web Features php_selected
			// so crontab sync pins bare `php` to that site's CLI, not the first
			// pool for the Unix user.
			include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpfpm.php';
			$wdb = new Sqlite($this->__masterserver, 'web');
			$webs = $wdb->getRows('username', $username);
			if (is_array($webs)) {
				foreach ($webs as $w) {
					if (!is_array($w) || !isset($w['nname']) || !is_string($w['nname']) || $w['nname'] === '') {
						continue;
					}
					$sel = isset($w['php_selected']) && is_string($w['php_selected'])
						? $w['php_selected'] : '';
					$this->__var_web_php[$w['nname']] = $sel;
				}
			}
			foreach ($this->__var_cron_list as &$crow) {
				if (!is_array($crow)) {
					continue;
				}
				$pcl = isset($crow['parent_clname']) && is_string($crow['parent_clname'])
					? $crow['parent_clname'] : '';
				$dom = KloxoPhpfpm::domainFromCronParent($pcl);
				$crow['__kloxo_cron_domain'] = $dom;
				$crow['__kloxo_php_selected'] = ($dom !== '' && isset($this->__var_web_php[$dom]))
					? $this->__var_web_php[$dom] : '';
			}
			unset($crow);
			// Current object being synced (may be newer than DB row).
			if (isset($this->parent_clname) && is_string($this->parent_clname)) {
				$dom = KloxoPhpfpm::domainFromCronParent($this->parent_clname);
				if ($dom !== '') {
					$this->__kloxo_cron_domain = $dom;
					$this->__kloxo_php_selected = isset($this->__var_web_php[$dom])
						? $this->__var_web_php[$dom] : '';
				}
			}
		} catch (Throwable $e) {
			log_log("error", "cron createExtraVariables: " . $e->getMessage());
		}
	}

	static function rewriteCrontabForParent($parent)
	{
		if (!is_object($parent)) {
			return;
		}

		try {
			$list = $parent->getList('cron');
		} catch (Throwable $e) {
			return;
		}

		if (!is_array($list)) {
			return;
		}

		foreach ($list as $c) {
			if (!is_object($c)) {
				continue;
			}
			$c->setUpdateSubaction('update');
			$c->was();
			return;
		}
	}

	static function createListNlist($parent, $view)
	{
	//	$nlist["nname"] = "5%";
		$nlist["username"] = "10%";
		$nlist["command"] = "80%";
		$nlist["syncserver"] = "10%";
		$nlist["ttype"] = "10%";
		$nlist["minute"] = "20%";
		$nlist["hour"] = "20%";
		$nlist["ddate"] = "20%";
		$nlist["weekday"] = "20%";
		$nlist["month"] = "20%";

		return $nlist;
	}

	function postUpdate()
	{
		// We need to write because reads everything from the database.
		$this->write();

		if (!$this->isSimple()) {
			$this->convertAll();
			$this->checkIfNull();
		}
	}

	function isSimple()
	{
		return ($this->ttype === 'simple');
	}

	function update($subaction, $param)
	{
		$param['minute'] = self::convertToAllIfExists($param['minute']);
		$param['hour'] = self::convertToAllIfExists($param['hour']);
		$param['ddate'] = self::convertToAllIfExists($param['ddate']);
		$param['weekday'] = self::convertToAllIfExists($param['weekday']);
		$param['month'] = self::convertToAllIfExists($param['month']);

		return $param;
	}

	function updateform($subaction, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Cron is the admin's, or a client whose Resource Plan has "Enable Cron" on.
		if (!self::cronAllowed()) {
			return;
		}

		$parent = $this->getParentO();

		// This is a hack to fix the cron migrated from web to client.
		if (is_object($parent) && $this->parent_clname !== $parent->getClName()) {
			$this->parent_clname = $parent->getClName();
			$this->setUpdateSubaction();
			$this->write();
		}

		if ($this->isSimple()) {
			$vlist['simple_cron'] = array('M', $this->simple_cron);

			if ($this->simple_cron === 'every-day') {
				$vlist['cron_day_hour'] = array('M', $this->cron_day_hour);
			}

			return $vlist;
		}

		$this->convertBack();

		$vlist["username"] = array('M', $this->username);

		$canMinute = is_object($parent) && ($parent->isClass('pserver') || self::parentAllowsMinute($parent));
		if ($canMinute) {
			$vlist['minute'] = array('U', self::$minutelist);
		} else {
			$min = is_array($this->minute) && isset($this->minute[0]) ? $this->minute[0] : $this->minute;
			$vlist['minute'] = array('M', $min);
		}

		$vlist["hour"] = array('U', self::$hourlist);
		$vlist["ddate"] = array('U', self::$ddatelist);
		$vlist["weekday"] = array('U', self::$weekdaylist);
		$vlist["month"] = array('U', self::$monthlist);
		$vlist["command"] = null;

		return $vlist;
	}

	static function parentAllowsMinute($parent)
	{
		if (!is_object($parent)) {
			return false;
		}
		if ($parent->isClass('pserver')) {
			return true;
		}
		$priv = isset($parent->priv) ? $parent->priv : null;
		if (!is_object($priv) && method_exists($parent, 'getClientParentO')) {
			$cp = $parent->getClientParentO();
			$priv = (is_object($cp) && isset($cp->priv)) ? $cp->priv : null;
		}

		return is_object($priv) && method_exists($priv, 'isOn') && $priv->isOn('cron_minute_flag');
	}

	static function addform($parent, $class, $typetd = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$empty = array('variable' => array(), 'action' => 'add');

		// Cron is the admin's, or a client whose Resource Plan has "Enable Cron" on.
		if (!self::cronAllowed()) {
			return $empty;
		}

		if (!is_object($parent)) {
			return $empty;
		}

		if (!is_array($typetd) || !isset($typetd['val'])) {
			$typetd = array('val' => 'simple');
		}
		
		// This is to make sure that the static variables 'monthlist, weekdaylist' etc, are initialized. 
		// There is no other way to do it.
		$tmp = new Cron($parent->__masterserver, $parent->__readserver, '__tmp__');

		$canMinute = self::parentAllowsMinute($parent);

		if ($typetd['val'] === 'simple') {
			$list = array();
			if ($canMinute) {
				$list['every-minute'] = 'Every Minute';
			}

			$list['every-hour'] = 'Every Hour';
			$list['every-day'] = 'Every Day';
			$vlist['simple_cron'] = array('A', $list);
			$v = self::$hourlist;
			unset($v[0]);
			$vlist['cron_day_hour'] = array('s', $v);
		} else {
			$vlist["username"] = array('M', isset($parent->username) ? $parent->username : '');

			if ($canMinute) {
				$vlist['minute'] = array('U', self::$minutelist);
			} else {
				$vlist['minute'] = array('m', 0);
			}

			$vlist["hour"] = array('U', self::$hourlist);

			$vlist["ddate"] = array('U', self::$ddatelist);
			$vlist["weekday"] = array('U', self::$weekdaylist);
			$vlist["month"] = array('U', self::$monthlist);
		}

		$vlist["command"] = null;

		$ret['action'] = 'add';
		$ret['variable'] = $vlist;

		return $ret;
	}

	function createShowUpdateform()
	{
		$ulist['update'] = null;

		return $ulist;
	}

	function checkIfAll($v)
	{
		return ($v === '--all--');
	}

	function convertAll()
	{
		$this->month = self::convertCronList($this->month, self::$monthlist);
		$this->weekday = self::convertCronList($this->weekday, self::$weekdaylist);
		$this->ddate = self::convertCronList($this->ddate, null);
		$this->hour = self::convertCronList($this->hour, null);
		$this->minute = self::convertCronList($this->minute, null);
	}

	function convertBack()
	{
		$this->month = self::convertBackCronList($this->month, self::$monthlist);
		$this->weekday = self::convertBackCronList($this->weekday, self::$weekdaylist);
		$this->ddate = self::convertBackCronList($this->ddate, null);
		$this->hour = self::convertBackCronList($this->hour, null);
		$this->minute = self::convertBackCronList($this->minute, null);
	}

	static function convertBackCronList($list, $staticlist)
	{
		if (!isset($list)) {
			$list = array('--all--');
		}

		if (is_string($list)) {
			$list = array($list);
		}

		foreach ($list as $k => $v) {
			if ($v === '--all--') {
				return $list;
			}

			if ($staticlist) {
				$outl[] = $staticlist[$k];
			} else {
				$outl[] = $k;
			}
		}
		
		return $outl;
	}

	static function convertCronList($string, $staticlist)
	{
		if (is_array($string)) {
			return $string;
		}

		$string = trim($string);
		$string = trim($string, ",");
		$list = explode(",", $string);
		
		foreach ($list as $l) {
			if ($l == '--all--') {
				$nel = null;
				$nel[] = '--all--';
				break;
			}

			if ($staticlist) {
				$nel[] = array_search($l, $staticlist);
			} else {
				$nel[] = $l;
			}
		}
		
		return $nel;
	}

	static function convertToAllIfExists($part)
	{
		if (is_array($part)) {
			$part = implode(',', $part);
		}

		if ((isset($part)) && is_string($part) && (stripos($part, '--all--') !== false)) {
			$part = '--all--';
		}

		if ((!isset($part)) || ($part === '')) {
			$part = '--all--';
		}

		return $part;
	}

	static function add($parent, $class, $param)
	{
		$param['minute'] = self::convertToAllIfExists($param['minute']);
		$param['hour'] = self::convertToAllIfExists($param['hour']);
		$param['ddate'] = self::convertToAllIfExists($param['ddate']);
		$param['weekday'] = self::convertToAllIfExists($param['weekday']);
		$param['month'] = self::convertToAllIfExists($param['month']);

		if (!self::parentAllowsMinute($parent)) {
			if (!is_numeric($param['minute'])) {
				$param['minute'] = 0;
			}
		}

		$param['username'] = is_object($parent) && isset($parent->username) ? $parent->username : '';

		$parambase = implode("_", array($param['username'], $param['command']));
		$parambase = fix_nname_to_be_variable($parambase);
		$cronlist = $parent->getList('cron');
		$count = 0;

		while (isset($cronlist[$parambase . "_" . $count])) {
			$count++;
		}
		
		$param['nname'] = $parambase . "_" . $count;

		return $param;
	}

	function postAdd()
	{
		// We need to write because reads everything from the database.
		$this->write();
		
		if (!$this->isSimple()) {
			$this->checkIfNull();
			$this->convertAll();
		}
	}

	function checkIfNull()
	{
		$this->checkIfNullVar('minute');
		$this->checkIfNullVar('hour');
		$this->checkIfNullVar('ddate');
		$this->checkIfNullVar('weekday');
		$this->checkIfNullVar('month');
	}

	function checkIfNullVar($var)
	{
		global $login;

		if (is_array($this->$var)) {
		//	return;
			$this->$var = implode(",", $this->$var);
		}

		if ($this->simple_cron === 'every-day') {
			$this->ddate = $this->cron_day_hour;
		}

		if (trim($this->$var) === "") {
			throw new lxException($login->getThrow("can_not_be_null"));
			return;
		}
	}

	static function createListUpdateForm($object, $class)
	{
		$update[] = 'cron_mailto';
		
		return $update;
	}

	static function initThisListRule($parent, $class)
	{
	//	if ($parent->is__table('pserver')) {
		if ($parent->getClass() === 'pserver') {
			$res[] = array('syncserver', '=', "'$parent->nname'");
			return $res;
			//$res[] = 'AND';
		}

		$res[] = array("username", '=', "'$parent->username'");
		
		return $res;
	}
}

class all_cron extends cron
{
	static $__desc = array("", "", "all_scheduled_task");
	static $__desc_parent_name_f = array("n", "", "owner");
	static $__desc_parent_clname = array("n", "", "owner");

	function isSelect()
	{
		return false;
	}

	static function createListAlist($parent, $class)
	{
	//	return all_mailaccount::createListAlist($parent, $class);
		return all_domain::createListAlist($parent, $class);
	}

	static function initThisListRule($parent, $class)
	{
		global $login;

		if (!$parent->isAdmin()) {
			throw new lxException($login->getThrow("only_admin_can_access"));
		}

		return "__v_table";
	}

	static function createListUpdateForm($object, $class)
	{
		return null;
	}

	static function createListSlist($parent)
	{
		$nlist['nname'] = null;
		$nlist['parent_clname'] = null;
		return $nlist;
	}
}

