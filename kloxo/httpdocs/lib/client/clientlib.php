<?php

class Client extends ClientBase
{
	static $__table = "client";
	static $__desc_mysqldb_l = array("qdB", "", "");
	static $__desc_domain_l = array("RqdtB", "", "");
	static $__desc_domaina_l = array("", "", "");
	static $__desc_maindomain_l = array("", "", "");
	static $__desc_auxiliary_l = array("db", "", "");
	static $__desc_subdomain_l = array("", "", "");
	static $__desc_dnstemplate_l = array("b", "", "");
	static $__desc_all_domaina_l = array("", "", "");
	static $__desc_all_domain_l = array("", "", "");
	static $__desc_all_addondomain_l = array("", "", "");
	static $__desc_sshauthorizedkey_l = array("", "", "");
	static $__desc_all_mailaccount_l = array("", "", "");
	static $__desc_dns_l = array("", "", "");
	static $__desc_traceroute_l = array("", "", "");
	static $__desc_web_l = array("", "", "");
	static $__desc_ftpuser_l = array("qdtb", "", "");
	static $__desc_sslcert_l = array("db", "", "");
	static $__desc_domaintemplate_l = array("d", "", "");
	static $__desc_resourceplan_l = array("db", "", "");
	static $__desc_cron_l = array("db", "", "");
	static $__acdesc_update_cron_mailto = array("", "", "cron_mail");
	static $__desc_mailaccount_l = array("R", "", "");
	static $__desc_mailforward_l = array("", "", "");
	static $__desc_mailinglist_l = array("", "", "");
	static $__desc_domain_name = array("", "", "domain_name");
	// Information form: Domain Name (replaces Fax) and the Business Information tab; all optional text columns.
	static $__desc_add_domain = array("", "", "domain_name");
	static $__desc_biz_company = array("", "", "company_name");
	static $__desc_biz_legal_form = array("", "", "legal_form");
	static $__desc_biz_reg_number = array("", "", "company_registration_number");
	static $__desc_biz_vat_number = array("", "", "vat_tax_number");
	static $__desc_biz_capital = array("", "", "share_capital");
	static $__desc_biz_representative = array("", "", "legal_representative");
	static $__desc_biz_address = array("", "", "business_address");
	static $__desc_biz_postcode = array("", "", "postal_code");
	static $__desc_biz_city = array("", "", "city");
	static $__desc_biz_country = array("", "", "country");
	static $__desc_biz_telephone = array("", "", "telephone_no");
	static $__desc_biz_email = array("", "", "business_email");
	static $__desc_dnstemplate_name = array("", "", "dnstemplate");
	static $__acdesc_show_resource = array("", "", "resources");
	static $__desc_clientdisk_usage = array("D", "", "cdisk:client_disk_usage");
	static $__desc_sp_specialplay_o = array("db", "", "");
	static $__desc_sp_childspecialplay_o = array("db", "", "");
	static $__desc_notification_o = array("db", "", "");
	static $__desc_traffic_usage_q = array("", "", "Traffic");

	static $__desc_default_domain = array("", "", "default_domain");
	static $__acdesc_update_default_domain = array("", "", "default_domain");
	static $__acdesc_update_installatron = array("", "", "installatron");
	static $__acdesc_update_all_resource = array("", "", "all");
	static $__acdesc_show = array("", "", "home");

	// prevent for 'Trying to init a nondescribed Class'
	static $__desc_all_mailforward_l = array("", "", "");
	static $__desc_all_mysqldb_l = array("", "", "");
	static $__desc_all_cron_l = array("", "", "");
	static $__desc_all_ftpuser_l = array("", "", "");
	static $__desc_all_mailinglist_l = array("", "", "");
	static $__desc_all_client_l = array("", "", "");
	static $__desc_addondomain_l = array("", "", "");
	static $__desc_reversedns_l = array("", "", "");
	static $__desc_ftpsession_l = array("", "", "");
	static $__desc_dbadmin_l = array("", "", "");
	static $__desc_phpini_o = array("db", "", "");
//	static $__desc_pserver_o = array("db", "", "");

	static $__desc_dnsslave_l = array("", "", "");

	static $__desc_all_sslcert_l = array("", "", "");

	function isSync()
	{
		if ($this->subaction === 'boxpos' || $this->subaction === 'cron_mailto') {
			return false;
		}
		// Admin panel password lives in SQLite (already written in postUpdate).
		// Pushing it through kloxo-backend → MariaDB/usermod left the browser
		// hung even when login already worked after a refresh.
		if ($this->subaction === 'password' && $this->nname === 'admin') {
			return false;
		}

		return true;
	}

	function postSync()
	{
		if ($this->subaction === 'cron_mailto') {
			cron::rewriteCrontabForParent($this);
		}
	}

	function createShowMainImageList()
	{
		$vlist['status'] = null;
		$vlist['cttype'] = 1;

		return $vlist;
	}

	function extraBackup() { return true; }

	function getDataServer()
	{
		if ($this->websyncserver) {
			return $this->websyncserver;
		}

		return "localhost";
	}

	function createExtraVariables()
	{
		$this->__var_defdocroot = $this->default_domain;
		$sq = new Sqlite(null, 'web');
		$res = $sq->getRows('nname', $this->default_domain, array('docroot'));
		
		if ($res) {
			$this->__var_defdocroot = $res[0]['docroot'];
		}
	}

	function createShowClist($subaction)
	{
		return null;
		
		$clist = null;
		
		if ($subaction === null) {
			$clist['domain'] = null;
		}

		return $clist;
	}

	function getQuickClass()
	{
		if ($this->isCustomer()) {
			return 'domain';
		} else {
			return null;
		}
	}

	function createShowPropertyList(&$alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($ghtml->frm_subaction === 'forcedeletepserver') {
			$alist['property'] = pserver::createListAlist($this, 'pserver');

			return;
		}

		if ($ghtml->frm_subaction === 'extraedit') {
			$alist['property'] = class_exists('phpini')
				&& is_callable(array('phpini', 'phpiniPropertyTabsForParent'))
				? phpini::phpiniPropertyTabsForParent()
				: array(
					'a=show&o=phpini',
				);

			return $alist;
		}

		if ($ghtml->frm_subaction === 'password') {
			$alist['property'][] = "a=updateform&sa=password";
		} elseif ($ghtml->frm_subaction === 'recoveryconsole') {
			// One tab only (hidden by the single-tab rule), not the Home/Domains/... strip.
			$alist['property'][] = "a=updateform&sa=recoveryconsole";
		} elseif ($ghtml->frm_subaction === 'mailsetup') {
			$alist['property'][] = "a=updateform&sa=mailsetup";
		} elseif ($ghtml->frm_subaction === 'information' || $ghtml->frm_subaction === 'business') {
			// Two tabs: Personal Information / Business Information (labels in kloxo_content_tab_label).
			$alist['property'][] = "a=updateform&sa=information";
			$alist['property'][] = "a=updateform&sa=business";
		} elseif ($ghtml->frm_subaction === 'shell_access') {
			$alist['property'][] = "a=updateform&sa=shell_access";
		} elseif ($ghtml->frm_subaction === 'default_domain') {
			$alist['property'][] = "a=updateform&sa=default_domain";
		} elseif ($ghtml->frm_subaction === 'scavengetime') {
			$alist['property'][] = "a=updateform&sa=scavengetime&o=general";
		} elseif ($ghtml->frm_subaction === 'maintenance') {
			$alist['property'][] = "a=updateform&sa=maintenance&o=general";
		} elseif ($ghtml->frm_subaction === 'selfbackupconfig') {
			$alist['property'][] = "a=updateform&sa=selfbackupconfig&o=general";
		} elseif ($ghtml->frm_subaction === 'download_config') {
			$alist['property'][] = "a=updateform&sa=download_config&o=general";
		} elseif ($ghtml->frm_subaction === 'miscinfo') {
			// Merged into Administration > Information (no separate Advanced tile).
			$alist['property'][] = "a=updateform&sa=information";
		} elseif ($ghtml->frm_subaction === 'upload_logo') {
			$alist['property'][] = "a=updateform&sa=upload_logo&o=sp_specialplay";
		} elseif ($ghtml->frm_subaction === 'portconfig') {
			$alist['property'][] = "a=updateform&sa=portconfig&o=general";
		} elseif ($ghtml->frm_subaction === 'disable_skeleton') {
			$alist['property'][] = "a=updateform&sa=disable_skeleton";
		} elseif ($ghtml->frm_subaction === 'login_options') {
			$alist['property'][] = "a=updateform&sa=login_options&o=sp_specialplay";
		} elseif ($ghtml->frm_subaction === 'limit') {
			$alist['property'][] = "a=updateform&sa=limit";
		} elseif ($ghtml->frm_subaction === 'disable_per') {
			$alist['property'] = Lxclient::disablePolicyPropertyTabs();
		} elseif ($ghtml->frm_subaction === 'dnstemplatelist') {
			$alist['property'][] = "a=updateform&sa=dnstemplatelist";
		} elseif ($ghtml->frm_subaction === 'custombutton') {
			$alist['property'][] = "a=list&sa=custombutton";
		} else {
			$alist['property'][] = "a=show";

			$alist['property'][] = "a=list&c=domain";
		
			if (isset($this->priv) && is_object($this->priv) && $this->priv->subdomain_num) {
				$alist['property'][] = "a=list&c=subdomain";
			}
		
			$alist['property'][] = "a=list&c=mailaccount";
		}
	}

	function createShowTypeList()
	{
		$list = null;
		
		if (isset($this->cttype)) {
			$list['cttype'] = null;
		}

		return $list;
	}

	function getSyncServerForChild($class)
	{
		$web = isset($this->websyncserver) ? (string)$this->websyncserver : '';
		if ($web !== '') {
			return $web;
		}
		$sync = isset($this->syncserver) ? (string)$this->syncserver : '';
		return $sync !== '' ? $sync : 'localhost';
	}

	function changePlanSpecific($plan)
	{
		$this->dnstemplate_list = $plan->dnstemplate_list;
		$this->disable_per = $plan->disable_per;
	}

	function createShowInfoList($subaction)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		if ($subaction) {
			return;
		}

		$ilist = array();

		try {
			$resource = db_get_value('resourceplan', $this->resourceplan_used, 'realname');

			if (!$this->isAdmin()) {
				if ($this->isLogin()) {
				//	$ilist['Resource Plan'] = $resource;
					$ilist[$login->getKeywordUc('info_resourceplan')] = $resource;
				} else {
				//	$ilist['Resource Plan'] = "_lxinurl:a=updateform&sa=change_plan:$resource:";
					$ilist[$login->getKeywordUc('info_resourceplan')] = "_lxinurl:a=updateform&sa=change_plan:$resource:";
				}
			}

			if ($this->checkButton('webhosting_flag')) {
				$url = "a=show&l[class]=ffile&l[nname]=/";
			//	$ilist['Home'] = "_lxinurl:{$url}:/home/{$this->getPathFromName()}/:";
				$ilist[$login->getKeywordUc('info_home')] = "_lxinurl:{$url}:/home/{$this->getPathFromName()}/:";
			//	$ilist['Username'] = "_lxspan:{$this->username}:{$this->username}:";
				// username is stored as '' for panel-created clients: fall back to the account name.
				$uname = (isset($this->username) && is_string($this->username) && $this->username !== '')
					? $this->username : $this->nname;
				$ilist[$login->getKeywordUc('info_username')] = "_lxspan:{$uname}:{$uname}:";
				$url = "&a=updateform&sa=default_domain";
				$defdom = (isset($this->default_domain) && is_string($this->default_domain))
					? $this->default_domain : '';
				if ($defdom === '' && !$this->isAdmin()) {
					// No default chosen yet: show the oldest domain this account owns.
					try {
						$sq = new Sqlite(null, 'domain');
						$rows = $sq->getRows('parent_clname', $this->getClName(), array('nname'));
						if (is_array($rows) && $rows) {
							$first = reset($rows);
							$defdom = is_array($first) ? (string) ($first['nname'] ?? '') : '';
						}
					} catch (Throwable $e) {
						$defdom = '';
					}
				}
			//	$ilist['Default Domain'] = "_lxinurl:{$url}:{$this->default_domain}:";
				$ilist[$login->getKeywordUc('info_defaultdomain')] = "_lxinurl:{$url}:{$defdom}:";
			}

			// Last Login IP / Current Login IP / Last Login Time — always show
			// (even when utmp is empty or this is the first session).
			try {
				$this->getLastLogin($ilist);
			} catch (Throwable $e) {
				log_log("error", "getLastLogin: " . $e->getMessage());
				$ilist['Last Login IP'] = '—';
				$ilist['Current Login IP'] = function_exists('getRemoteIp')
					? (string) getRemoteIp() : (string) ($_SERVER['REMOTE_ADDR'] ?? '—');
				$ilist['Last Login Time'] = '—';
			}

			// Appearance (skin) page removed: no Skin row either.

			if ($this->isNotCustomer()) {
				return $ilist;
			}

			if (check_if_many_server() && !$this->isLogin()) {
				$ilist['Web Server'] = $this->websyncserver;
				$ilist['Mail Server'] = $this->mmailsyncserver;
				$ilist['Mysql Server'] = $this->mysqldbsyncserver;

				if ($this->dnstemplate_list) {
					$ilist['Dns Servers'] = kloxo_implode(",", $this->dnssyncserver_list);
				}
			}
		} catch (Throwable $e) {
			log_log("error", "createShowInfoList: " . $e->getMessage());
		}

		return $ilist;
	}

	function isForceQuota($k) 
	{ 
		return ($k === 'totaldisk_usage'); 
	}

	static function createListAlist($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($parent->isGte('customer')) {
			return null;
		}

		$alist[] = "a=list&c=client";

		if ($parent->isLte('wholesale')) {
			if (check_if_many_server()) {
				$alist[] = "a=addform&dta[var]=cttype&dta[val]=wholesale&c=client";
			}

			$alist[] = "a=addform&dta[var]=cttype&dta[val]=reseller&c=client";
		}

		if ($parent->isLte('reseller')) {
			$alist[] = "a=addform&dta[var]=cttype&dta[val]=customer&c=client";
		}

		if ($parent->isLte('reseller')) {
			$alist[] = "a=list&c=all_client";
		}

		return $alist;
	}

	/** One quota for the Atlas Clients board: numbers only, limit null when unlimited or not set. */
	static function boardQuota($o, $key)
	{
		$used = (isset($o->used) && is_object($o->used) && isset($o->used->$key)) ? $o->used->$key : 0;
		$priv = (isset($o->priv) && is_object($o->priv) && isset($o->priv->$key)) ? $o->priv->$key : null;

		$limit = null;
		if ($priv !== null && $priv !== '' && !is_unlimited($priv)) {
			$limit = (float) kloxo_quota_num($priv);
		}

		return array('used' => round((float) kloxo_quota_num($used), 2), 'limit' => $limit);
	}

	/**
	 * Mailboxes per client for the Atlas board. Null when the panel database cannot be read.
	 *
	 * @param list<string> $names
	 * @return array<string,list<string>>|null
	 */
	static function boardMailboxes(array $names)
	{
		if (!class_exists('KloxoMailUsage', false)) {
			include_once dirname(__DIR__) . '/php/kloxo_mailusage.php';
		}
		if (!class_exists('KloxoStore', false)) {
			include_once dirname(__DIR__) . '/php/storage/KloxoStore.php';
		}
		try {
			return KloxoMailUsage::clientMailboxes(KloxoStore::panel(false), $names);
		} catch (Throwable $e) {
			return null;
		}
	}

	/**
	 * Live mailbox sizes keyed by address, or null when this process cannot measure them.
	 *
	 * @param array<string,list<string>> $byClient
	 * @return array<string,float>|null
	 */
	static function boardMailSpace(array $byClient)
	{
		if (!class_exists('KloxoMailUsage', false)) {
			include_once dirname(__DIR__) . '/php/kloxo_mailusage.php';
		}
		$need = array();
		foreach ($byClient as $emails) {
			if (!is_array($emails)) {
				continue;
			}
			foreach ($emails as $email) {
				$email = strtolower(trim((string) $email));
				if ($email !== '' && KloxoMailUsage::validEmail($email)) {
					$need[$email] = array('nname' => $email);
				}
			}
		}
		if ($need === array()) {
			return array();
		}
		if (KloxoMailUsage::canReadRoot()) {
			return KloxoMailUsage::usageMap($need);
		}
		if (function_exists('rl_exec_get')) {
			try {
				$got = rl_exec_get(null, 'localhost', array('Mailaccount', 'findTotalUsage'), array('exim', $need), false);
				if (is_array($got)) {
					return $got;
				}
			} catch (Throwable $e) {
				return null;
			}
		}

		return null;
	}

	/**
	 * @param object $o
	 * @param list<string> $emails
	 * @param array<string,float>|null $spaceMap
	 * @return array{accounts: array{used: float, limit: float|null}, space: array{used: float, limit: float|null}}
	 */
	static function boardMails($o, array $emails, $spaceMap)
	{
		$accounts = self::boardQuota($o, 'mailaccount_num');
		$accounts['used'] = (float) count($emails);
		$space = self::boardQuota($o, 'maildisk_usage');
		if (is_array($spaceMap)) {
			$sum = 0.0;
			foreach ($emails as $email) {
				if (isset($spaceMap[$email]) && is_numeric($spaceMap[$email])) {
					$sum += (float) $spaceMap[$email];
				}
			}
			$space['used'] = round($sum, 2);
		}

		return array('accounts' => $accounts, 'space' => $space);
	}

	/** @return list<string> */
	static function boardMailEmailsFromList($o)
	{
		$emails = array();
		try {
			$list = $o->getList('mailaccount');
		} catch (Throwable $e) {
			return $emails;
		}
		if (!is_array($list)) {
			return $emails;
		}
		if (!class_exists('KloxoMailUsage', false)) {
			include_once dirname(__DIR__) . '/php/kloxo_mailusage.php';
		}
		foreach ($list as $m) {
			$name = is_object($m) && isset($m->nname) ? (string) $m->nname : (string) $m;
			$name = strtolower(trim($name));
			if (KloxoMailUsage::validEmail($name)) {
				$emails[] = $name;
			}
		}

		return array_values(array_unique($emails));
	}

	/** True on the Clients / All Clients list, so the old table can stay hidden until the Atlas board is ready. */
	static function isBoardListRequest($html = null): bool
	{
		global $ghtml;

		$h = is_object($html) ? $html : (is_object($ghtml) ? $ghtml : null);
		if (!is_object($h)) {
			return false;
		}
		$v = (isset($h->__http_vars) && is_array($h->__http_vars)) ? $h->__http_vars : array();
		$action = isset($v['frm_action']) ? strtolower((string) $v['frm_action']) : '';
		$cname = isset($v['frm_o_cname']) ? strtolower((string) $v['frm_o_cname']) : '';

		return $action === 'list' && ($cname === 'client' || $cname === 'all_client');
	}

	static function boardHostName($name): string
	{
		$name = strtolower(trim((string) $name));
		if ($name === '' || strlen($name) > 253 || str_contains($name, '..') || str_contains($name, '/')
			|| !preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $name)) {
			return '';
		}

		return $name;
	}

	static function boardOwnerName($parentClname): string
	{
		$parent = (string) $parentClname;
		if (!preg_match('/^client-([A-Za-z0-9._-]{1,64})$/', $parent, $m)) {
			return '';
		}
		$owner = $m[1];

		return ($owner === 'admin') ? '' : $owner;
	}

	/** Parent login for the All Clients Parent column. admin stays visible, unlike boardOwnerName. */
	static function boardParentName($parentClname): string
	{
		$parent = (string) $parentClname;
		if (!preg_match('/^client-([A-Za-z0-9._-]{1,64})$/', $parent, $m)) {
			return '';
		}

		return $m[1];
	}

	/** @return array<string,int> */
	static function boardChildCounts(): array
	{
		$out = array();
		if (!class_exists('KloxoStore', false)) {
			include_once dirname(__DIR__) . '/php/storage/KloxoStore.php';
		}
		try {
			$pdo = KloxoStore::panel(false);
			$st = $pdo->query("SELECT parent_clname, COUNT(*) AS n FROM client WHERE nname != 'admin' GROUP BY parent_clname");
		} catch (Throwable $e) {
			return $out;
		}
		if ($st === false) {
			return $out;
		}
		foreach ($st as $row) {
			$parent = (string) ($row['parent_clname'] ?? '');
			if (!preg_match('/^client-([A-Za-z0-9._-]{1,64})$/', $parent, $m)) {
				continue;
			}
			$out[$m[1]] = (int) ($row['n'] ?? 0);
		}

		return $out;
	}

	/**
	 * @param array<string,int> $childCounts
	 * @return array{used: float, limit: float|null}
	 */
	static function boardClientQuota($o, array $childCounts): array
	{
		$q = self::boardQuota($o, 'client_num');
		$id = (string) ($o->nname ?? '');
		if ($id !== '' && isset($childCounts[$id])) {
			$q['used'] = (float) $childCounts[$id];
		} elseif ((string) ($o->cttype ?? '') !== 'customer') {
			$q['used'] = 0.0;
		}

		return $q;
	}

	/**
	 * Primary site per client: the stored default domain, otherwise the first domain they own.
	 *
	 * @param list<string> $names
	 * @return array<string,string>
	 */
	static function boardSites(array $names): array
	{
		$want = array();
		foreach ($names as $name) {
			$name = (string) $name;
			if ($name !== '' && $name !== 'admin' && strlen($name) <= 64 && !str_contains($name, '/') && !str_contains($name, '..')) {
				$want[$name] = '';
			}
		}
		if ($want === array()) {
			return $want;
		}
		if (!class_exists('KloxoStore', false)) {
			include_once dirname(__DIR__) . '/php/storage/KloxoStore.php';
		}
		try {
			$pdo = KloxoStore::panel(false);
		} catch (Throwable $e) {
			return $want;
		}
		try {
			$st = $pdo->query('SELECT nname, default_domain FROM client');
			if ($st !== false) {
				foreach ($st as $row) {
					$id = (string) ($row['nname'] ?? '');
					if (!isset($want[$id])) {
						continue;
					}
					$site = self::boardHostName($row['default_domain'] ?? '');
					if ($site !== '') {
						$want[$id] = $site;
					}
				}
			}
		} catch (Throwable $e) {
			return $want;
		}
		try {
			$st = $pdo->query('SELECT nname, parent_clname FROM domain ORDER BY nname');
		} catch (Throwable $e) {
			return $want;
		}
		if ($st === false) {
			return $want;
		}
		foreach ($st as $row) {
			$parent = (string) ($row['parent_clname'] ?? '');
			if (!preg_match('/^client-([A-Za-z0-9._-]{1,64})$/', $parent, $m)) {
				continue;
			}
			$id = $m[1];
			if (!isset($want[$id]) || $want[$id] !== '') {
				continue;
			}
			$site = self::boardHostName($row['nname'] ?? '');
			if ($site !== '') {
				$want[$id] = $site;
			}
		}

		return $want;
	}

	/** Rows for the Atlas Clients board (plain data; the legacy table stays in the page). */
	static function boardData($parent, $cname = 'client', $max = 500)
	{
		$rows = array();
		try {
			$list = $parent->getList($cname);
			if (is_array($list)) {
				$rows = array_slice(array_values($list), 0, $max);
			}
		} catch (Throwable $e) {
			$rows = array();
		}

		$kept = array();
		$names = array();
		foreach ($rows as $o) {
			if (!is_object($o) || (string) $o->nname === 'admin') {
				continue;
			}
			$kept[] = $o;
			$names[] = (string) $o->nname;
		}
		$sites = self::boardSites($names);
		$childCounts = self::boardChildCounts();
		$boxes = self::boardMailboxes($names);
		if (!is_array($boxes)) {
			$boxes = array();
			foreach ($kept as $o) {
				$boxes[(string) $o->nname] = self::boardMailEmailsFromList($o);
			}
		}
		$spaceMap = self::boardMailSpace($boxes);

		$out = array();
		foreach ($kept as $o) {
			try {
				$plan = (string) $o->resourceplan_used;
				$pos = strpos($plan, '___');
				if ($pos !== false) {
					$plan = substr($plan, 0, $pos);
				}
				$id = (string) $o->nname;
				$emails = (isset($boxes[$id]) && is_array($boxes[$id])) ? $boxes[$id] : array();
				$real = trim((string) ($o->realname ?? ''));
				if (strlen($real) > 80) {
					$real = substr($real, 0, 80);
				}
				$out[] = array(
					'id' => $id,
					'type' => (string) $o->cttype,
					'realname' => $real,
					'email' => trim((string) $o->contactemail),
					'domain' => (isset($sites[$id]) && is_string($sites[$id])) ? $sites[$id] : '',
					'owner' => self::boardOwnerName($o->parent_clname ?? ''),
					'parent' => self::boardParentName($o->parent_clname ?? ''),
					'plan' => $plan,
					'on' => ((string) $o->status !== 'off'),
					'cp' => ((string) $o->cpstatus !== 'off'),
					'created' => (int) $o->ddate,
					'domains' => self::boardQuota($o, 'maindomain_num'),
					'clients' => self::boardClientQuota($o, $childCounts),
					'traffic' => self::boardQuota($o, 'traffic_usage'),
					'disk' => self::boardQuota($o, 'totaldisk_usage'),
					'inode' => self::boardQuota($o, 'totalinode_usage'),
					'mysql' => self::boardQuota($o, 'mysqldb_num'),
					'mails' => self::boardMails($o, $emails, $spaceMap),
				);
			} catch (Throwable $e) {
				continue;
			}
		}
		usort($out, function ($a, $b) {
			return ($b['created'] <=> $a['created']) ?: strcmp($a['id'], $b['id']);
		});

		return $out;
	}

	/** JSON island for theme/js/atlas-clients.js (plain data, JSON_HEX_* so it cannot close the script tag). */
	static function printListExtra($parent, $cname = 'client')
	{
		global $login;

		$json = json_encode(
			array(
				'admin' => (is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin()),
				'all' => ($cname === 'all_client'),
				'parent' => (is_object($parent) && isset($parent->nname)) ? (string) $parent->nname : '',
				'items' => self::boardData($parent, $cname),
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
		);
		if (is_string($json)) {
			echo '<script type="application/json" id="kloxo-client-board">' . $json . '</script>';
		}
	}

	function hasFileResource() { return false; }

	function hasFunctions() { return true; }

	function createDefaultDomain($name, $dnstemplate)
	{
		$p['class'] = 'domain';
		$p['name'] = $name;
		$p['v-dnstemplate_name'] = $dnstemplate;
		$p['v-password'] = $this->realpass;
		__cmd_desc_add($p, $this);
	}

	function createDefaultApplication($dname, $appname)
	{
		// EasyInstaller removed (security MM4 / LL1).
		global $login;
		throw new lxException($login ? $login->getThrow('easyinstaller_removed') : 'easyinstaller_removed', '');
	}

	function updateCron_mailto($param)
	{
		$cronlist = $this->getList('cron');
		
		if ($cronlist) {
			$cron = arrayGetFirstObject($cronlist);
			$cron->setUpdateSubaction('update');
			$cron->syncToSystem();
		}

		return $param;
	}

	function createShowActionList(&$alist)
	{
		$this->getToggleUrl($alist);
		$this->getCPToggleUrl($alist);

		return $alist;
	}

	function getMysqlDbAdmin(&$alist)
	{
		if (!function_exists('kloxo_pma_action_object')) {
			include_once dirname(__DIR__, 2) . '/lib/php/kloxo_pma.php';
		}
		$local = !method_exists($this, 'isLocalhost') || $this->isLocalhost('mysqldbsyncserver');
		$server = (isset($this->mysqldbsyncserver) && is_string($this->mysqldbsyncserver)
			&& $this->mysqldbsyncserver !== '')
			? $this->mysqldbsyncserver : 'localhost';
		$alist[] = kloxo_pma_action_object($local, $server);
	}

	function createShowAlist(&$alist, $subaction = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($subaction === 'config') {
			return $this->createShowAlistConfig($alist);
		}

		$server = null;

		if ($this->isAdmin()) {
			$server = "Servers: {$this->getUSlashP("pserver_num")}";
		}

		$alist['__title_administer'] = $login->getKeywordUc('administration');

		if ($this->isLte('reseller')) {
			$alist[] = create_simpleObject(array('url' => "a=list&c=all_domain", 'purl' => "a=updateform&sa=all_resource", '__internal' => true, 'target' => ""));
		}

		$alist[] = "a=list&c=actionlog";

		if ($this->isAdmin() && $login->canSeePserver()) {
			$alist[] = 'a=list&c=pserver';
		}
		
		if ($this->isLte('reseller')) {
			$alist[] = "a=list&c=client";
		}
		
		if ($this->isLte('reseller')) {
			$alist[] = "a=list&c=resourceplan";
		}

		$this->getTicketMessageUrl($alist);

		if (isset($login->priv) && is_object($login->priv) && $login->priv->isOn('can_change_password_flag')) {
			if ($this->isLogin() && $login->isAuxiliary()) {
				$alist['__v_dialog_pass'] = "o=auxiliary&a=updateform&sa=password";
			} else {
				$alist['__v_dialog_pass'] = "a=updateform&sa=password";
			}
		}

		// Recovery Console address + password: real admin only, hidden until the password is typed again.
		if ($this->isAdmin() && $this->isLogin()
			&& !(method_exists($login, 'isAuxiliary') && $login->isAuxiliary())) {
			$alist['__v_dialog_recovery'] = "a=updateform&sa=recoveryconsole";
		}

		if ($this->isAdmin()) {
			$alist[] = "a=list&c=custombutton";
		}

		// Information includes former Advanced "Miscellaneous Info" (real name / address).
		$alist['__v_dialog_info'] = "a=updateform&sa=information";

		if ($this->checkButton('webhosting_flag')) {
			// Cron Tasks follow the Resource Plan option "Enable Cron" (cron_manage_flag).
			if ($this->checkButton('cron_manage_flag') && $this->isCustomer()) {
				$alist[] = "a=list&c=cron";
			}
		}

		if (!$this->isLogin()) {
			$alist['__v_dialog_limit'] = "a=updateform&sa=limit";
			$alist['__v_dialog_plan'] = "a=updateform&sa=change_plan";
		}

		// MR -- don't care vps or dedi, reversedns always appear
		// just need 'message box' warning
	//	if ($this->isAdmin() && !lxfile_exists("/proc/user_beancounters") && !lxfile_exists("/proc/xen")) {
	/*
		if ($this->isAdmin()) {
			$alist[] = "a=list&c=reversedns";
		}
	*/

		if (!$this->isAdmin()) {
			if (!$this->isLogin()) {
				$alist['__v_dialog_dnstem'] = "a=updateform&sa=dnstemplatelist";
			}

			if (check_if_many_server()) {
				if ($this->isLte('reseller')) {
					$alist[] = "a=updateform&sa=pserver_s";
				}
			}
		}

		if ($this->isAdmin()) {
			$alist[] = 'o=lxupdate&a=show';
		}

		// Parent (admin / reseller) opening a client: Login As is the last Administration tile.
		if (!$this->isLogin()) {
			$alist[] = "a=update&sa=dologin";
		}

		if ($this->checkButton('webhosting_flag')) {
			$alist['__title_resource'] = $login->getKeywordUc('resource');
		}


		$alist[] = "a=show&o=phpini";

		$alist[] = "a=list&c=auxiliary";

		$alist[] = "a=list&c=utmp";
	//	if ($login->isAdmin()) {
			$alist['__v_dialog_shell'] = "a=updateform&sa=shell_access";
	//	}

		if (check_if_many_server()) {
			if (!$this->isLogin() && !$this->isAdmin()) {
				$alist[] = "a=updateform&sa=domainpserver";
			}
		}

		if ($this->isAdmin()) {
			if ($this->checkButton("dns_manage_flag")) {
				$alist[] = "a=list&c=dnstemplate";
			}
		}

		if ($this->isAdmin()) {
			if (lxfile_exists("/var/installatron")) {
				$alist[] = create_simpleObject(array('url' => "/installatron/", 'purl' => 'a=updateform&sa=installatron', 'target' => "target='_blank'"));
			}
		}

		if ($this->checkButton('webhosting_flag')) {

			if (lxfile_exists("/var/installatron")) {
				if (!$this->isAdmin()) {
					if ($this->isLogin()) {
						$alist[] = create_simpleObject(array('url' => "/installatron/", 'purl' => 'a=updateform&sa=installatron', 'target' => "target='_blank'"));
					} else {
						$alist[] = "a=updateform&sa=installatron";
					}
				}
			}

			if (is_object($login) && $login->checkButton('backup_flag')) {
				$alist[] = "a=show&o=lxbackup";
			}

			$alist[] = "a=list&c=ipaddress";
			
		//	if ($this->getList('ipaddress')) {
				$alist[] = "a=list&c=sslcert";
		//	}

			if ($this->isCustomer()) {
			//	$alist[] = "a=list&c=ftpuser";
				$alist[] = 'a=list&c=ftpsession';
			//	$alist[] = "a=show&l[class]=ffile&l[nname]=/";
			//	$alist['__v_dialog_defd'] = "a=updateform&sa=default_domain";
			//	SSH Terminal is admin-only (pserver).
			//	$alist[] = "a=list&c=traceroute";
			//	$this->getListActions($alist, 'mysqldb');
			//	$this->getMysqlDbAdmin($alist);
			}
			
			if (is_object($login) && $login->checkButton('domain_add_flag')) {
			//	$alist[] = "a=addform&c=domain";
			}
		}

	//	if ($this->isNotCustomer()) {
			$alist['__title_domain_rec'] = $login->getKeywordUc('domain');
			// A customer has no other way into Add Domain from Home (the Task
			// menu is the only other entry): list + add form live on this page.
			if (!$this->isAdmin() && is_object($login) && $login->checkButton('domain_add_flag')) {
				$alist[] = "a=list&c=domain";
			}
			$alist[] = "a=list&c=ftpuser";
			try {
				$this->getListActions($alist, 'mysqldb');
			} catch (Throwable $e) {
				$alist[] = "a=list&c=mysqldb";
			}
			$alist[] = "a=show&l[class]=ffile&l[nname]=/";
			$alist['__v_dialog_defd'] = "a=updateform&sa=default_domain";

			if (($this->isAdmin() || $this->checkButton('cron_manage_flag'))
				&& !in_array("a=list&c=cron", $alist, true)) {
				$alist[] = "a=list&c=cron";
			}

			$alist[] = "a=list&c=traceroute";
	//	}

		if (!$this->isAdmin() && !$this->isDisabled("shell")) {
			$alist[] = "a=list&c=sshauthorizedkey";
		}
	/*
		if ($this->isCustomer()) {
			$this->getDomainAlist($alist);
		}
	*/
		if ($this->isAdmin()) {
			if ($this->isDomainOwnerMode()) {
				$this->getDomainAlist($alist);
			} else {
				pserver::ensureLocalhostServer();
				try {
					$so = $this->getFromList('pserver', 'localhost');
					if (is_object($so)) {
						$this->getAlistFromChild($so, $alist);
					}
				} catch (Throwable $e) {
				}
			}
	/*
		} else {

			if ($this->isLte('reseller') && $this->isDomainOwnerMode()) {
				$this->getDomainAlist($alist);
			}
	*/
		}

		$alist['__title_advanced'] = $login->getKeywordUc('advanced');
		if ($this->isAdmin()) {
			$alist['__v_dialog_sca'] = "o=general&a=updateform&sa=scavengetime";
			$alist['__v_dialog_main'] = "o=general&a=updateform&sa=maintenance";
			$alist['__v_dialog_self'] = "o=general&a=updateform&sa=selfbackupconfig";
			$alist['__v_dialog_download'] = "o=general&a=updateform&sa=download_config";
			$alist['__v_dialog_forc'] = "a=updateform&sa=forcedeletepserver&c=client";

			if ($sgbl->isHyperVm()) {
				$alist['__v_dialog_hack'] = "o=general&a=updateform&sa=hackbuttonconfig";
				$alist['__v_dialog_rev'] = "o=general&a=updateform&sa=reversedns";
				$alist['__v_dialog_cust'] = "o=general&a=updateform&sa=customaction";
				$alist['__v_dialog_orph'] = "a=updateform&sa=deleteorphanedvps";
				$alist['__v_dialog_lxc'] = "o=general&a=updateform&sa=kloxo_config";
				$alist[] = "a=list&c=customaction";
			} else {
				$alist[] = "o=genlist&c=dirindexlist_a&a=list";
			}
		}

		if ($sgbl->isHyperVm()) {
			if (!$this->isAdmin()) {
				$alist[] = "a=updateform&sa=ostemplatelist";
			}
		}

		// Miscellaneous Info moved to Administration > Information (no Advanced tile).

		// temporary, only for admin - on 6.1.7
		if ($this->isAdmin()) {
			if (is_object($login) && $login->checkButton('logo_manage_flag') && $this->isLogin()) {
				$alist['__v_dialog_uplo'] = "o=sp_specialplay&a=updateform&sa=upload_logo";
			}

		}

		if ($this->isAdmin()) {
			$alist[] = "o=general&a=updateform&sa=portconfig";
		}

		if (!$this->isLogin() && !$this->isLteAdmin() && csb($this->nname, "demo_")) {
			$alist['__v_dialog_demo'] = "o=sp_specialplay&a=updateform&sa=demo_status";
		}

		// temporary, only for admin - on 6.1.7
		if ($this->isAdmin()) {
			if (is_object($login) && $login->checkButton('can_set_disabled_flag')) {
				$alist[] = 'a=updateform&sa=disable_skeleton';
			}
		}

		$alist[] = "a=list&c=blockedip";
		$alist[] = "a=show&o=notification";

	//	if (!$this->isLogin()) {
			$alist['__v_dialog_disa'] = "a=updateform&sa=disable_per";
	//	}

		// temporary, only for admin
		if ($this->isAdmin()) {
			if (is_object($login) && $login->checkButton('logo_manage_flag') && $this->isLogin()) {
				$alist['__v_dialog_uplo'] = "o=sp_specialplay&a=updateform&sa=upload_logo";
			}
		}

		if (!$this->isLogin()) {
			$alist['__v_dialog_resend'] = "a=updateform&sa=resendwelcome";
		}

		if (!$this->isLogin()) {
			$alist[] = "a=updateform&sa=changeowner";
		}
		if ($this->isLogin() && $login->isAdmin()) {
			$alist['__v_dialog_login'] = "o=sp_specialplay&a=updateform&sa=login_options";
		}

		if ($this->isAdmin()) {
		//	$alist[] = "a=updateform&sa=license&o=license";
		}

		$alist[] = "a=list&c=dnsslave";

		$this->getCustomButton($alist);

		return $alist;
	}

	function isDomainOwnerMode()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($gbl->isetSessionV('customermode_flag')) {
			return $gbl->isOn('customermode_flag');
		}

		return $this->getSpecialObject('sp_specialplay')->isOn('customermode_flag');
	}

	function getDomainAlist(&$alist)
	{
		$rd = null;

		if ($this->default_domain && !$this->isDisabled('default_domain')) {
			$d = new Domain(null, null, $this->default_domain);
			$d->get();
			if ($d->dbaction === 'clean' && $d->parent_clname === $this->getClName()) {
				$rd = $d;
			}
		}

		if (!$rd) {
			$sq = new Sqlite(null, 'domain');
			$list = $sq->getRows('parent_clname', $this->getClName(), array('nname'));
			
			if ($list) {
				$list = get_namelist_from_arraylist($list);
				$dname = getFirstFromList($list);
				$d = new Domain(null, null, $dname);
				$d->get();
				$rd = $d;
			}
		}

		if (!$rd) {
			return;
		}

		$this->getAlistFromChild($rd, $alist);

		$alist[] = "a=list&c=mailaccount";

	/*
		try {
			$m = $this->getFromList('mailaccount', "postmaster@{$rd->nname}");
		} catch (exception $e) {
			return;
		}

	//	$alist['__title_mailaccount'] = "Mailaccount &#x00bb; $m->nname";
		// MR -- no include mail account because only postmaster for first domain!
		$alist['__title_mailaccount'] = "Mailaccount";

		$malist = $m->createShowAlist($rslist);
		
		foreach ($malist as $k => $a) {
			if (csb($k, "__title")) {
				//$alist[$k] = $a;
			} else {
				if (is_string($a)) {
					$alist[] = "j[class]=mailaccount&j[nname]=$m->nname&$a";
				} else {
					if (!csb($a->url, "http")) {
						$a->url = "j[class]=mailaccount&j[nname]=$m->nname&{$a->url}";
					}
					$alist[] = $a;
				}
			}
		}
	*/

	}

	function isCoreBackup() 
	{ 
		return true; 
	}

	function getMultiUpload($var)
	{
		if ($var === 'pserver') {
			return array("ipaddress", "pserver_s");
		}
		if ($var === 'disable_skeleton') {
			return array("disable_url", "skeleton");
		}

		return $var;
	}

	static function getPserverListPriv()
	{
		$array = array("webpserver", "mmailpserver", "dnspserver", "mysqldbpserver");

		return $array;
	}

	static function continueFormClientFinish($parent, $class, $param, $continueaction)
	{
		$weblist = kloxo_list_from($param['listpriv_s_webpserver_list'] ?? '');
		$vlist['ipaddress_list'] = array('Q', $parent->getIpaddress($weblist));
		
		if (!isOn($param['priv_s_dns_manage_flag'])) {
			$dlist = $parent->getList('dnstemplate');
			$nlist = get_namelist_from_objectlist($dlist);
			$vlist['dnstemplate_list'] = array('U', $nlist);
		}
		
		$ret['action'] = 'add';
		$ret['variable'] = $vlist;
		$ret['param'] = $param;

		return $ret;
	}
}

class all_client extends client
{
	static $__desc = array("", "", "all_client");
	static $__desc_nname = array("n", "", "client_name", URL_SHOW);

	static function AddListForm($parent, $class)
	{
		return null;
	}

	static function createListBlist($parent, $class)
	{
		return null;
	}

	function isSelect()
	{
		return false;
	}

	static function descendantNames($parent): array
	{
		$out = array();
		if (!is_object($parent) || !method_exists($parent, 'getClName')) {
			return $out;
		}
		$queue = array((string) $parent->getClName());
		$seen = array();
		try {
			$sq = new Sqlite(null, 'client');
		} catch (Throwable $e) {
			return $out;
		}
		while ($queue !== array()) {
			$pcl = array_shift($queue);
			if (!is_string($pcl) || $pcl === '' || isset($seen[$pcl])) {
				continue;
			}
			$seen[$pcl] = true;
			try {
				$rows = $sq->getRows('parent_clname', $pcl, array('nname'));
			} catch (Throwable $e) {
				$rows = array();
			}
			if (!is_array($rows)) {
				continue;
			}
			foreach ($rows as $row) {
				$n = is_array($row) ? (string) ($row['nname'] ?? '') : '';
				if ($n === '' || $n === 'admin' || preg_match('/^[A-Za-z0-9._-]+$/', $n) !== 1) {
					continue;
				}
				$out[] = $n;
				$queue[] = 'client-' . $n;
			}
		}

		return $out;
	}

	static function initThisListRule($parent, $class)
	{
		global $login;

		if ($parent->isAdmin()) {
			// Every client row except the admin account itself (it is the signed-in user, not a client; listing it
			// showed one empty "ghost" row and counted 1 when there were no clients).
			return array('nname', '!=', "'admin'");
		}
		if (!$parent->isLte('reseller')) {
			throw new lxException($login->getThrow("only_reseller_and_admin"), '', $parent->getClName());
		}

		$ids = self::descendantNames($parent);
		if ($ids === array()) {
			return array('nname', '=', "'__none__'");
		}
		$quoted = array();
		foreach ($ids as $n) {
			$quoted[] = "'" . $n . "'";
		}

		return array('nname', 'IN', '(' . implode(',', $quoted) . ')');
	}
}

