<?php

class DnsSlave extends Lxdb 
{
	static $__desc = array("", "",  "dnsslave",);
	static $__desc_nname =  array("h", "",  "slave_domain");
	static $__desc_master_ip =  array("", "",  "master_ip");
	static $__desc_syncserver =  array("s", "",  "syncserver");
	static $__desc_serial =  array("", "",  "Serial");

	function isSync()
	{
		return false ;
	}

	static function createListNlist($parent, $view)
	{
		$nlist["parent_clname"] = "15%";
		$nlist["nname"] = "30%";
		$nlist["master_ip"] = "15%";
		$nlist["syncserver"] = "15%";
		$nlist["serial"] = "100%";

		return $nlist;
	}

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=dnsslave";

		return $alist;
	}

	static function add($parent, $class, $param)
	{
		validate_domain_name($param['nname'], $bypass = true);
		validate_ipaddress($param['master_ip']);

		return $param;
	}

	function postAdd()
	{
		// MR -- need write because have next action for fixdns!
		// TODO: make 'general' action for this process
		$this->write();

		$ip = $this->master_ip;
		$domain = $this->nname;
		$syncserver = $this->syncserver;

		$path = "/opt/configs/dnsslave_tmp";
	/*
		// MR -- no need this dir because read from db directly
		if (!file_exists($path)) {
			lxshell_return("mkdir", "-p", $path);
		}

		// Dead: echo IP to tmp file never used (security II6 / GG6).
		// exec("echo '{$ip}' > {$path}/{$domain}");
	*/
		// echo-to-file path removed (security GG6); tmp dir deleted below.
		// MR -- deleted
		if (file_exists($path)) {
			lxshell_return("rm", "-rf", $path);
		}

		// argv fixdns (security EE3).
		$syncserver = is_string($syncserver) ? $syncserver : '';
		if (preg_match('/^[A-Za-z0-9._-]+$/', $syncserver) === 1
			&& function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', '/script/fixdns', "--server={$syncserver}"));
		}
	}

	function deleteSpecific()
	{
		// MR -- need write because have next action for fixdns!
		// TODO: make 'general' action for this process
		$this->write();

		$ip = $this->master_ip;
		$domain = $this->nname;
	
		$syncserver = $this->syncserver;
		$path = "/opt/configs/dnsslave_tmp";

		if (!file_exists($path)) {
			lxshell_return("mkdir", "-p", $path);
		}

		// Validated domain/server + argv (security EE3).
		$domain = is_string($domain) ? $domain : '';
		$syncserver = is_string($syncserver) ? $syncserver : '';
		if (preg_match('/^[A-Za-z0-9.-]+$/', $domain) === 1 && function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('rm', '-rf', '--', "{$path}/{$domain}"));
		}
		if (preg_match('/^[A-Za-z0-9._-]+$/', $syncserver) === 1 && function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', '/script/fixdns', "--server={$syncserver}"));
		}
	}

	static function AddListForm($parent, $class)
	{
		return self::addform($parent, $class);
	}

	static function addform($parent, $class, $typetd = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$vlist['nname'] = null;
		$vlist['master_ip'] = null;
		$vlist['syncserver'] = array('s', self::getServerList());

		$ret['variable'] = $vlist;
		$ret['action'] = 'add';
		
		return $ret;
	}

	/**
	 * Servers the slave zone can be synced to: every server for the admin, the DNS servers in the
	 * account's server pool otherwise. An empty list (a customer whose pool is blank, which left an
	 * empty Syncserver drop-down) falls back to this server, `localhost`.
	 *
	 * @return list<string>
	 */
	static function getServerList()
	{
		global $login;

		$ret = array();

		try {
			if (is_object($login) && $login->isAdmin()) {
				foreach ($login->getList('pserver') as $s) {
					$ret[] = (string) $s->nname;
				}
			} elseif (is_object($login)) {
				$pool = $login->getServerList('dns');
				if (is_array($pool)) {
					foreach ($pool as $name) {
						$ret[] = (string) $name;
					}
				}
			}
		} catch (Throwable $e) {
			$ret = array();
		}

		$ret = array_values(array_unique(array_filter($ret, static function ($n) {
			return $n !== '';
		})));

		if ($ret === array()) {
			$ret[] = 'localhost';
		}

		return $ret;
	}
}
