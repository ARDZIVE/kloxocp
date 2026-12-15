<?php 

class Utmp extends Lxdb
{
	static $__desc =  array("", "",  "login_history");
	static $__desc_nname = array("", "",  "name");
	static $__desc_parent_clname = array("", "",  "name");
	static $__desc_ip_address = array("", "",  "ip_address");
	static $__desc_ssession = array("", "",  "name");
	static $__desc_logintime = array("", "",  "login_time_");
	static $__desc_logouttime = array("", "",  "logout_time");
	static $__desc_auxiliary_id = array("", "",  "auxiliary_id");
	static $__desc_consuming_parent = array("", "",  "consuming_parent");
	static $__desc_logoutreason = array("", "",  "logout_reason");

	static $__acdesc_list = array("", "",  "login_history");

	static function createListNlist($parent, $view)
	{
		$nlist['parent_clname'] = '100%';
		$nlist['ip_address'] = '15%';
		$nlist['logintime'] = '10%';
		$nlist['logouttime'] = '10%';
		$nlist['logouttime'] = '10%';
		$nlist['auxiliary_id'] = '10%';
		$nlist["consuming_parent"] = "20%";
		$nlist['logoutreason'] = '10%';

		return $nlist;
	}

	static function searchVar() { return "parent_clname"; }
	static function defaultSort() { return "logintime"; }
	static function defaultSortDir() { return "desc"; }
	function isSelect() { return false; }
	function isSync() { return false; }

	function isDisplay($filter = null)
	{
		if ((string) $this->nname === '__dummy__dummy__') {
			return false;
		}
		if (trim((string) ($this->parent_clname ?? '')) === '') {
			return false;
		}

		return parent::isDisplay($filter);
	}

	function display($var)
	{
		$o = $this;

		if ($var === "logintime") {
			if ($o->$var === '' || $o->$var === null || $o->$var === false) {
				return '-';
			}

			return lxgettime($o->$var);
		}

		if ($var === 'logouttime') {
			if ($o->$var === 'Still Logged') {
				return $o->$var;
			}
			if ($o->$var === '' || $o->$var === null || $o->$var === false) {
				return '-';
			}

			return lxgettime($o->$var);
		}

		return parent::display($var);
	}

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=$class";

		return $alist;
	}

	static function updateUtmp($sesname, $parent, $reason = '-')
	{
		global $gbl, $sgbl, $login, $ghtml; 

		$nname = implode("_", array($sesname, $parent->getClName()));

		try {
			$utmp = $login->getFromList("utmp", $nname);
			$utmp->logouttime = time();
			$utmp->parent_clname = $login->getClName();
			$utmp->logoutreason = $reason;
			$utmp->setUpdateSubaction();
			$utmp->write();
		} catch (Exception $e) {
			//
		}
	}

	/**
	 * Schema dummy rows and unfinished session writes have empty NAME/IP/times.
	 * They still occupy a list slot (checkbox, no text) unless the SQL omits them.
	 *
	 * @return array<int, array<int, string>|string>
	 */
	static function listAliveRule()
	{
		return array(
			array('nname', '!=', "'__dummy__dummy__'"),
			'AND',
			array('parent_clname', '!=', "''"),
		);
	}

	static function initThisListRule($parent, $class)
	{
		$alive = self::listAliveRule();

		if ($parent->isAdmin()) {
			if (isset($parent->__session_timeout) && $parent->__session_timeout) {
				return array_merge(
					array(array('logouttime', '=', "'Still Logged'"), 'AND'),
					$alive
				);
			}

			return $alive;
		}

		return array("parent_clname", '=', "'{$parent->getClName()}'");
	}

}
