<?php

abstract class ClientCore extends Resourcecore
{

	static $__desc_ddate = array("", "",  "date:date_of_registration");

	// Administration > Recovery Console (admin only; re-enter the admin password to see it).
	static $__desc_reveal_password_f = array("n", "", "your_admin_password");
	static $__desc_recovery_intro_f = array("", "", "recovery_console");
	static $__desc_recovery_url_nolink_f = array("", "", "recovery_console_address");
	static $__desc_recovery_pass_f = array("", "", "recovery_console_password");
	static $__desc_recovery_file_f = array("", "", "recovery_console_saved_in");
	static $__desc_recovery_note_f = array("", "", "recovery_console_status");

	static $__desc_lic_client_num_f = array("","",  "number_of_clients");
	static $__desc_lic_pserver_num_f = array("","",  "number_of_servers");
	static $__desc_lic_domain_num_f = array("","",  "number_of_domains");
	static $__desc_lic_expiry_date_f = array("","",  "expiry_date");
	static $__desc_lic_live_support_f = array("","",  "live_support");
	static $__desc_lic_ipaddress_f = array("","",  "ip_address");
	static $__desc_lic_client_f = array("","",  "client_support");
	static $__desc_lic_node_num_f = array("", "",  "number_of_nodes");
	static $__desc_license_upload_f = array("F","",  "upload_new_license");
	static $__desc_lic_current_f = array("t","",  "current_license_string");
	static $__desc_pserver_delete_f = array("","",  "server_to_delete");
	static $__desc_vps_delete_f = array("","",  "orphaned_VM_to_delete");
	static $__desc_newdnstemplate = array("","",  "dnstemplate");
	static $__desc_websyncserver = array("","",  "web_server");
	static $__desc_mmailsyncserver = array("","",  "mail_server");
	static $__desc_mysqldbsyncserver = array("","",  "mysql_server");
	static $__desc_openvzostemplate_list = array("", "",  "openvz_template_list");
	static $__desc_xenostemplate_list = array("", "",  "xen_template_list");
	static $__desc_disable_admin = array("f", "",  "disable_admin_login");
	static $__desc_aux_count = array("", "",  "auxiliary_logins");
	static $__desc_dnssyncserver_list = array("","",  "dns_servers");
	static $__desc_cron_mailto = array("", "",  "mail_to");
	static $__desc_disable_system_flag = array("f", "",  "completely_disable_system_access_to_this_user");
	static $__desc_mail_hostname_f = array("n", "",  "mail_server_hostname");

	static $__acdesc_update_ostemplatelist = array("","",  "ostemplate_list");
	static $__acdesc_update_mailsetup = array("", "",  "mail_setup");

	//  Objects
	static $__acdesc_update_pserver = array("","",  "server_pool");
	static $__acdesc_update_ipaddress = array("","",  "ip_pool");
	static $__acdesc_update_changeowner = array("", "",  "change_owner");
	static $__acdesc_update_description = array("", "",  "information");
	static $__acdesc_update_license = array("","",  "license");
	static $__acdesc_update_disable_url = array("","",  "disable_url");
	static $__acdesc_update_skeleton = array("","",  "skeleton");
	static $__acdesc_update_forcedeletepserver = array("","",  "force_delete_server");
	static $__acdesc_update_generate_csr = array("","",  "generate_csr");
	static $__acdesc_update_deleteorphanedvps = array("","",  "delete_orphaned_VM");
	static $__acdesc_update_dnstemplatelist = array("","",  "dns_template_pool");
	static $__acdesc_update_domainpserver = array("","",  "Servers");
	static $__acdesc_update_pserver_s = array("","",  "server_pool");

	static $__desc_owner_f = array("ef", "",  "owner");
	static $__desc_owner_f_v_on = array("", "",  "you_are_the_owner_of_plan");
	static $__desc_owner_f_v_off = array("", "",  "you_are_the_owner_of_plan");

	function display($var)
	{
	/*
		if ($var === 'nname') {
			return ucfirst($this->$var);
		}
	*/
		if ($var === 'resourceplan_used_f') {
			return strtil($this->resourceplan_used, "___");
		}

		return parent::display($var);
	}

	static function continueFormlistpriv($parent, $class, $param, $continueaction)
	{
		global $login;

		$ret = exec_class_method('client', 'continueFormClientFinish', $parent, $class, $param, $continueaction);

		return $ret;

		$totallist = null;

		$array = client::getPserverListPriv();

		$listpriv = $parent->listpriv;
		$more = false;

		foreach($array as $a) {
			$list = $a . "_list";

			if (count($listpriv->$list) > 1) {
				$more = true;

				break;
			}
		}

		if ($more) {
			$vlist['server_detail_f'] = null;
			foreach($array as $a) {
				$v = "{$a}_list";

				if (!$parent->listpriv->$v) {
					throw new lxException($login->getThrow("no_server_pool"), '', $v);
				}

				$totallist = lx_merge_good($totallist, $parent->listpriv->$v);
				$vlist["{$a}_list"] = "";
			}
			$vlist['server_detail_f'] = array('M', pservercore::createServerInfo($totallist));
			$ret["param"] = $param;
			$ret["variable"] = $vlist;
			$ret["action"] = "add";
		//	$ret["continueaction"] = "clientfinish";
		} else {
			// All are $singstringle arrays, so just implode with "". the actually arrays are indexed u$singstring the name itself.
			foreach($array as $a) {
				$v = "{$a}_list";

				if (!$parent->listpriv->$v) {
					throw new lxException($login->getThrow("no_server_pool"), '', $v);
				}

				$param["listpriv_s_{$a}_list"] = kloxo_implode("", $parent->listpriv->$v);
			}

		//	$param['listpriv_s_dbtype_list'] = implode($parent->listpriv->dbtype_list);
		}

		return $ret;
	}

	function updateForceDeletePserver($param)
	{
		if_not_admin_complain_and_exit();

		$servername = $param['pserver_delete_f'];
		$servo = $this->getFromList('pserver', $servername);
		$ol = $servo->getList('dbadmin');

		foreach($ol as $o) {
			$o->dbaction = 'delete';
			$o->write();
		}

		$servo->dbaction = 'delete';
		$servo->write();
		$this->pserver_l = null;
	}

	function updateDeleteOrphanedVps($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if_not_admin_complain_and_exit();
		$this->loadAllObjects('vps');
		$v = $this->getFromList('vps', $param['vps_delete_f']);
		$v->dbaction = 'delete';
		$v->write();
		$this->vps_l = null;
	}

	function updateDomainPserver($param)
	{
		$list = $this->getList('domaina');

		$this->__old_websyncserver = $this->websyncserver;
		$this->__old_mmailsyncserver = $this->mmailsyncserver;
		$this->websyncserver = $param['websyncserver'];
		$this->mmailsyncserver = $param['mmailsyncserver'];

		$name = $this->getPathFromName();
		$this->setClientSyncServer();
		$this->setUpdateSubaction('createuser');
		$this->syncEntireObject();

		if ($this->__old_websyncserver !== $this->websyncserver) {
			$filepass = rl_exec_get(null, $this->__old_websyncserver, "cp_fileserv", array("__path_customer_root/$name"));
			rl_exec_get(null, $this->websyncserver, array("client__sync", "getFromRemote"), array($this->username,
					getFQDNforServer($this->__old_websyncserver), $filepass, "__path_customer_root", $name));
			rl_exec_get(null, $this->__old_websyncserver, "lxfile_rm_rec_content", array("__path_customer_root/$name"));
		}

		$cronlist = $this->getList('cron');

		foreach($cronlist as $cron) {
			$nparam['syncserver'] = $param['websyncserver'];

			if ($cron->syncserver === $nparam['syncserver']) { continue; }

			$cron->doupdateSwitchserver($nparam);
		}

		$ftplist = $this->getList('ftpuser');

		foreach($ftplist as $ftp) {
			$nparam['syncserver'] = $param['websyncserver'];

			if ($ftp->syncserver === $nparam['syncserver']) { continue; }

			$ftp->doupdateSwitchserver($nparam);
		}

		foreach($list as $l) {
			$web = $l->getObject('web');
			$nparam['syncserver'] = $param['websyncserver'];

			if ($web->syncserver === $nparam['syncserver']) { continue; }

			$web->doupdateSwitchserver($nparam);
		}

		foreach($list as $l) {
			$mmail = $l->getObject('mmail');
			$nparam['syncserver'] = $param['mmailsyncserver'];

			if ($mmail->syncserver === $nparam['syncserver']) { continue; }

			$mmail->doupdateSwitchserver($nparam);
		}

		$mysqldblist = $this->getList('mysqldb');
		$nparam['syncserver'] = $param['mysqldbsyncserver'];

		foreach($mysqldblist as $mysqldb) {
			if ($mysqldb->syncserver === $nparam['syncserver']) { continue; }

			$mysqldb->doupdateSwitchserver($nparam);
		}

		foreach($list as $l) {
			$mysqldblist = $l->getList('mysqldb');
			$nparam['syncserver'] = $param['mysqldbsyncserver'];

			foreach((array) $mysqldblist as $mysqldb) {
				if ($mysqldb->syncserver === $nparam['syncserver']) { continue; }

				$mysqldb->doupdateSwitchserver($nparam);
			}
		}

		$param['dnssyncserver_list'] = Client::fixListVariable($param['dnssyncserver_list']);

		foreach($list as $l) {
			$dns = $l->getObject('dns');

			if ($param['newdnstemplate'] !== '--leave--') {
				$dnstemplatename = $param['newdnstemplate'];
				$dnstemplate = new Dnstemplate(null, null, $dnstemplatename);
				$dnstemplate->get();
				$dns->copyObjectWithSave($dnstemplate);
			}

			$dns->syncserver = kloxo_implode(",", $param['dnssyncserver_list']);
			$l->dnspserver = $dns->syncserver;
			$l->setUpdateSubaction();
			$l->write();
			$dns->setUpdateSubaction('syncadd');
			$dns->was();
		}

		return $param;
	}

	function updategenerate_csr($param)
	{
		global $login;

		$s = new sslcert(null, null, null);
	//	dprintr($param);

		$dn = array(
			"countryName" => $param['ssl_data_b_s_countryName_r'],
			"stateOrProvinceName" => $param['ssl_data_b_s_stateOrProvinceName_r'],
			"localityName" => $param['ssl_data_b_s_localityName_r'],
			"organizationName" => $param['ssl_data_b_s_organizationName_r'],
			"organizationalUnitName" => $param['ssl_data_b_s_organizationalUnitName_r'],
			"commonName" => $param['ssl_data_b_s_commonName_r'],
			"emailAddress" => $param['ssl_data_b_s_emailAddress_r']
		);

	//	$fp=@fopen("/home/root/nag.txt","w");

		$privkey = openssl_pkey_new();
		$csr = openssl_csr_new($dn, $privkey);
		$sscert = openssl_csr_sign($csr, null, $privkey, 365);
		openssl_csr_export($csr, $csrout);
		mail($this->contactemail, "Kloxo CP CSR", $csrout);
		openssl_x509_export($sscert, $certout);
		mail($this->contactemail, "cert", $certout);
		openssl_pkey_export($privkey, $pkeyout, null);
		mail($this->contactemail, "public-key", $pkeyout);

		throw new lxException($login->getThrow("csr_sent_to_email"));
	}

	static function getDomainServerVlist($parent, $obj, &$vlist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$vlist['server_detail_f'] = null;
		$wlist = $parent->getServerList('web');
		$mlist = $parent->getServerList('mmail');
		$mylist = $parent->getServerList('mysqldb');
		$dnslist = $parent->getServerList('dns');

		if ($obj) { // This means we are switching as opposed to creating a new client.
			$obj->newdnstemplate = '--leave--';
			$dtlist = domainbase::getDnsTemplateList($login);
			$dtlist = lx_merge_good("--leave--", $dtlist);
			$vlist['newdnstemplate'] = array('s', $dtlist);
		}

		$vlist['websyncserver'] = array('s', $wlist);
		$vlist['mmailsyncserver'] = array('s', $mlist);
		$vlist['mysqldbsyncserver'] = array('s',$mylist);
		$vlist['dnssyncserver_list'] = array('U', $dnslist);
		$list = lx_merge_good($wlist, $mlist, $mylist, $dnslist);
		$sinfo = pservercore::createServerInfo($list);
		$sinfo = get_warning_for_server_info($parent, $sinfo);
		$vlist['server_detail_f'] = array('M', $sinfo);
	}

	function updateSearch_engine($param)
	{

	}

	function updateShell_access($param)
	{
		$shell = (isset($param['shell']) && is_string($param['shell']))
			? $param['shell'] : '';
		if ($shell !== '' && str_contains($shell, 'lxjailshell')) {
			throw new lxException('The lxjailshell shell is not installed.', 'shell');
		}

		return $param;
	}

	function updateform($subaction, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		switch($subaction) {
			case "installatron":
				$vlist['__v_button'] = array();

				return $vlist;

			case "ostemplatelist":
				getResourceOstemplate($vlist, 'all');
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "createinvoice_m":
				$vlist['month'] = null;

				return $vlist;

			case "createinvoice_s":
				$vlist['month'] = array('s', $this->getInvoiceMonthList());

				return $vlist;

			case "search_engine":
				$vlist['se_url'] = array('M', "http://");
				$vlist['se_email'] = null;

				return $vlist;

			case "cron_mailto":
				$vlist['cron_mailto'] = null;

				return $vlist;

			case "default_domain":
				$vlist['default_domain'] = array('s', add_disabled(get_namelist_from_objectlist($this->getList('domain'))));

				return $vlist;

			case "shell_access":
				$res = array("/bin/bash");
				$res = add_disabled($res);

				$vlist['nname'] = array('M', null);

				if (isset($this->shell) && is_string($this->shell)
					&& str_contains($this->shell, 'lxjailshell')) {
					$this->shell = '/bin/bash';
				}

				$this->setDefaultValue('shell', $res[0]);
				$this->setDefaultValue('disable_system_flag', 'off');

				if ($login->isAdmin()) {
					$vlist['disable_system_flag'] = null;

					$vlist['shell'] = array('s', $res);

					$vlist['__v_updateall_button'] = array();
				} else {
					$vlist['disable_system_flag'] = array('M', null);

					$vlist['shell'] = array('M', null);
				}

				return $vlist;

			case "generate_csr":
				include "lib/countrycode.inc";

				foreach($gl_country_code as $key=>$name ){
					$temp[$key] = $name;
				}

				$s = new sslcert(null, null, null);
				$this->ssl_data_b = new ssl_data_b(null, null, null);
				$vlist['contactemail'] = array('M', null);
				$vlist["ssl_data_b_s_commonName_r"]  = null;
				$vlist["ssl_data_b_s_emailAddress_r"]  = null;
				$vlist["ssl_data_b_s_countryName_r"] =  array('A', $temp);
				$vlist["ssl_data_b_s_stateOrProvinceName_r"] = null;
				$vlist["ssl_data_b_s_localityName_r"]  = null;
				$vlist["ssl_data_b_s_organizationName_r"]  = null;
				$vlist["ssl_data_b_s_organizationalUnitName_r"]  = null;

				return $vlist;

			case "domainpserver":
				if ($this->isAdmin()) {
					$parent = $this;
				} else {
					$parent = $this->getParentO();
				}

				self::getDomainServerVlist($parent, $this, $vlist);

				return $vlist;

			case "forcedeletepserver":
				if_not_admin_complain_and_exit();

				$list = get_namelist_from_objectlist($this->getList('pserver'));
				$vlist['pserver_delete_f'] = array('s', array_remove($list, "localhost"));

				return $vlist;

			case "deleteorphanedvps":
				$sq = new Sqlite(null, 'vps');
				$slist = get_namelist_from_objectlist($this->getList('pserver'));
				$res = $sq->getTable(array('nname', 'syncserver', 'parent_clname'));

				$list = null;

				foreach($res as $r) {
					if (!array_search_bool($r['syncserver'], $slist)) {
						$list[$r['nname']] = "{$r['nname']} ({$r['syncserver']}) (orphaned)";
					}
				}

				if ($list) {
					$vlist['vps_delete_f'] = array('A', $list);
				} else {
					$vlist['vps_delete_f'] = array('M', 'No Orphaned vm');
				}

				return $vlist;

			case "multivpscreate":
				$vlist['vps_basename_f'] = null;
				$vlist['vps_admin_password_f'] = null;
				$vlist['vps_count_f'] = null;
				$vlist['vps_template_name_f'] = array('s', get_namelist_from_objectlist($this->getList('vpstemplate')));

				return $vlist;

			case "disable_url":
				$vlist['disable_url'] = array('m', array('pretext' => 'http://'));

				return $vlist;

			case "message":
				$vlist['wall_from_f'] = array('M', $login->nname);
				$vlist['send_to_f'] = array('M', $this->nname);
				$vlist['wall_subject_f'] = null;
				$vlist['wall_message_f'] = null;
				$vlist['__v_button'] = 'Send';

				return $vlist;

			case "skeleton":
				$vlist['skeletonarchive'] = array('M', null);
				$vlist['skeletonarchive_f'] = null;

				return $vlist;

			case "wall":
				$vlist['wall_from_f'] = array('M', $this->nname);

				// Can't do this. If he has 10000 client, this itelf will hang the machine.
			//	$vlist['send_to_f'] = array('M', $namlist);
				$vlist['wall_subject_f'] = null;
				$vlist['wall_message_f'] = null;
				$vlist['__v_button'] = 'Send';

				return $vlist;

			case "dnstemplatelist":
				$parent = $this->getParentO();
				$nlist = domain::getDnsTemplateList($parent);
				$vlist['dnstemplate_list'] = array('U', $nlist);
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "mailsetup":
				if (!$this->isAdmin() || !$this->isLogin()) {
					throw new lxException($login->getThrow('not_admin'));
				}
				$vlist = array();
				$gaps = function_exists('kloxo_admin_mail_setup_gaps')
					? kloxo_admin_mail_setup_gaps($this) : array('contactemail' => true, 'mail_hostname_f' => true);
				if (isset($gaps['contactemail'])) {
					$vlist['contactemail'] = null;
				}
				if (isset($gaps['mail_hostname_f'])) {
					$cur = function_exists('kloxo_admin_mail_setup_current_hostname')
						? kloxo_admin_mail_setup_current_hostname() : '';
					if ($cur !== '' && $cur !== 'localhost' && !filter_var($cur, FILTER_VALIDATE_IP)) {
						$this->mail_hostname_f = $cur;
					}
					$vlist['mail_hostname_f'] = null;
				}
				if ($vlist === array()) {
					$vlist['contactemail'] = null;
					$vlist['mail_hostname_f'] = null;
				}
				$vlist['__v_button'] = 'Save';

				return $vlist;

			case "information":
				$vlist['nname'] = array('M', $this->nname);

				if ($this->isAdmin()) {
					$gen = $login->getObject('general');
					$this->disable_admin = $gen->disable_admin;
					$vlist['disable_admin'] = null;
					// Read by the page script: Disable Admin Login can only be switched on with an auxiliary login.
					try {
						$this->aux_count = (string) kcount($login->getList('auxiliary'));
					} catch (Throwable $e) {
						$this->aux_count = '0';
					}
					$vlist['aux_count'] = array('M', $this->aux_count);
				}

				if ($this->isLogin()) {
					$vlist['cttype']= array('M', $this->cttype);
				} else {
					$parent = $this->getParentO();
					$res = null;

					if (check_if_many_server()) {
						$ctlist = array('reseller', 'customer', 'wholesale');
					} else {
						$ctlist = array('reseller', 'customer');
					}

					foreach($ctlist as $v) {
						if ($parent->isGte($v)) {
							continue;
						}

						$res[] = $v;
					}

					if ($res) {
						$vlist['cttype']= array('s', $res);
					} else {
						$vlist['cttype']= array('M', $this->cttype);
					}
				}
				$vlist['ddate']= array('M', @ date('d-m-Y', $this->ddate));

				if (!$this->isAdmin()) {
					$vlist['parent_name_f'] = array('M', $this->getParentName());
				}

				$vlist['contactemail']= "";

				// Miscellaneous Info (was Advanced): real name / address on this form.
				$vlist['realname'] = "";
				$vlist['add_address'] = "";
				$vlist['add_city'] = "";
				$vlist['add_country'] = "";
				$vlist['add_telephone'] = "";
				// Domain Name replaced Fax (the add_fax column is kept, unused).
				$vlist['add_domain'] = "";

				// Comments is the last field of the form.
				if (!$this->isLogin()) {
					$vlist['text_comment'] = null;
				}

				return $vlist;

			case "recoveryconsole":
				return $this->recoveryConsoleForm();

			case "business":
				// Business Information: legal details for professional use; every field is optional.
				$vlist['nname'] = array('M', $this->nname);
				foreach (self::businessFields() as $f) {
					$vlist[$f] = "";
				}

				return $vlist;

			case "miscinfo":
				// Old Advanced tile URL; same fields live under Information now.
				return $this->updateform('information', $param);

			case "license":

				$lic = $login->getObject('license')->licensecom_b;

				if ($login->isAdmin()) {
					$vlist['lic_pserver_num_f'] = array('M', $lic->lic_pserver_num);
					$vlist['lic_client_num_f'] = array('M', $lic->lic_client_num);
					$vlist['lic_maindomain_num_f'] = array('M', $lic->lic_maindomain_num);
				} else {
					$vlist['lic_node_num_f'] = array('M', $lic->node_num);
				}

				$vlist['lic_live_support_f'] = array('M', $lic->lic_live_support);
			//	$vlist['lic_ipaddress_f'] = array('M', $lic->lic_ipaddress);
				$vlist['lic_client_f'] = array('M', $lic->lic_client);
			//	$vlist['lic_current_f'] = array('t', lfile_get_contents('__path_program_etc/license.txt'));
				$vlist['license_upload_f'] = null;

				return $vlist;

			case "ipaddress":
				$parent = $this->getParentO();

				if ($this->isLogin() || !$this->isRightParent()) {
					$vlist['ipaddress_list'] = array('M', $this->getIpaddress($this->listpriv->webpserver_list));
					$vlist['__v_button'] = array();
				} else {
					if (check_if_many_server()) {
					//	dprintr($this->listpriv->webpserver_list);
						$iplist = $parent->getIpaddress($this->listpriv->webpserver_list);
					} else {
						$iplist = $parent->getIpaddress(array('localhost'));
					}

				//	dprintr($iplist);
					$vlist['ipaddress_list'] = array('Q', $iplist);
				}

				return $vlist;

			case "pserver_s":
				$parent = $this->getParentO();
				$list = null;
				$serverlist = client::getPserverListPriv();

				if ($this->isLogin() || !$this->isRightParent()) {
					foreach($serverlist as $s) {
						$slist = "{$s}_list";
						$vlist["{$s}_list"] = array('M', $this->listpriv->$slist);
					}

					$vlist['__v_button'] = array();
					//$vlist['dbtype_list'] = array('M', $this->listpriv->dbtype_list);

					return $vlist;
				} else {
					$vlist['server_detail_f'] = null;

					foreach($serverlist as $s) {
						$slist = "{$s}_list";

						// Hack.. Actually, admin's listpriv should be empty so that the __get inside the listpriv will get automatically called.
						if ($parent->isAdmin()) {
							unset($parent->listpriv->$slist);
						}

						$vlist["{$s}_list"] = null;
						$list = lx_array_merge(array($list, $parent->getServerList(strtilfirst($s, "pserver"))));
					}

					$sinfo = pservercore::createServerInfo($list);
					$sinfo = get_warning_for_server_info($parent, $sinfo);
					$vlist['server_detail_f'] = array('M', $sinfo);
					//$vlist['dbtype_list'] = null;

					return $vlist;
				}

			case "description":
				$vlist['description'] = null;
			//	$vlist['share_status'] = null;

				if (!$this->isRightParent()) {
					$this->convertToUnmodifiable($vlist);
				}

				return $vlist;
		}

		return parent::updateform($subaction, $param);
	}

	// ------------------------------------------------------------ Recovery Console page

	/** Seconds the "password was re-entered" grant stays valid. */
	const RECOVERY_REVEAL_TTL = 60;
	const RECOVERY_MAX_FAILS = 5;
	const RECOVERY_FAIL_WINDOW = 900;

	/** Only the real admin account, signed in as itself (not Login As, not an auxiliary login). */
	function recoveryConsoleGuard()
	{
		global $login;

		$aux = false;
		try {
			$aux = is_object($login) && method_exists($login, 'isAuxiliary') && $login->isAuxiliary();
		} catch (Throwable $e) {
			$aux = false;
		}
		if (!is_object($login) || !$this->isAdmin() || !$this->isLogin() || $aux
			|| (isset($login->nname) && (string) $login->nname !== 'admin')) {
			throw new lxException($login->getThrow('recovery_console_admin_only'), '');
		}
	}

	/**
	 * One-shot: details are produced only when the admin has just re-entered the password
	 * (grant set by updateRecoveryconsole). The grant is consumed on first use; the result is
	 * kept for the rest of this request because the form builder may call updateform twice.
	 *
	 * @return array<string,mixed>|null
	 */
	static function recoveryRevealOnce()
	{
		global $gbl, $ghtml;
		static $cached = false;

		if ($cached !== false) {
			return $cached;
		}
		$ts = (is_object($gbl) && method_exists($gbl, 'getSessionV')) ? (int) $gbl->getSessionV('__recovery_reveal') : 0;
		if ($ts <= 0 || (time() - $ts) > self::RECOVERY_REVEAL_TTL || $ts > time() + 5) {
			return $cached = null;
		}
		$gbl->setSessionV('__recovery_reveal', 0);
		try {
			if (isset($gbl->c_session) && is_object($gbl->c_session)) {
				$gbl->c_session->write();
			}
		} catch (Throwable $e) {
		}

		include_once dirname(__DIR__) . '/php/kloxo_recovery.php';
		$det = KloxoRecovery::viaBackend('revealDetails', array());
		if (!is_array($det)) {
			$det = array('ok' => false, 'status' => 'backend', 'password' => '', 'file' => KloxoRecovery::savedPasswordPath());
		}
		$https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
		$det['url'] = KloxoRecovery::consoleUrl(isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '', $https);

		// Never let the browser or a proxy keep this page.
		if (!headers_sent()) {
			header('Cache-Control: no-store, no-cache, must-revalidate, private');
			header('Pragma: no-cache');
		}

		return $cached = $det;
	}

	function recoveryConsoleForm()
	{
		$this->recoveryConsoleGuard();

		$det = self::recoveryRevealOnce();
		if ($det === null) {
			// Locked: the console details stay hidden until the admin password is typed again.
			$vlist['recovery_intro_f'] = array('M', "The address and password of the Recovery Console are hidden. "
				. "Type your admin password to show them once; reloading or leaving this page hides them again.");
			$vlist['reveal_password_f'] = "";
			$vlist['__v_button'] = 'Show';

			return $vlist;
		}

		$vlist['recovery_intro_f'] = array('M', "Recovery console (works with MariaDB/Nginx down). "
			. "Shown once: reload or leave this page to hide it again.");
		$vlist['recovery_url_nolink_f'] = array('M', (string) $det['url']);

		$status = isset($det['status']) ? (string) $det['status'] : 'missing';
		$file = isset($det['file']) ? (string) $det['file'] : '/root/kloxo-recovery-password';
		if (!empty($det['ok']) && isset($det['password']) && is_string($det['password']) && $det['password'] !== '') {
			$vlist['recovery_pass_f'] = array('M', str_replace('&', '&amp;', $det['password']));
			$vlist['recovery_file_f'] = array('M', $file . " (root only, 0600)");
		} else {
			$msgs = array(
				'no_credential' => "No recovery password is set yet. On the server, as root, run: php /opt/kloxo/bin/kloxocp recovery-password --generate",
				'missing' => "The saved copy " . $file . " does not exist, so the password cannot be shown. "
					. "On the server, as root, run: php /opt/kloxo/bin/kloxocp recovery-password --generate",
				'stale' => "The password was changed after install, so the saved copy in " . $file . " is out of date and is not shown. "
					. "On the server, as root, run: php /opt/kloxo/bin/kloxocp recovery-password --generate",
				'unsafe' => "The saved copy " . $file . " is not owned by root with mode 0600, so it is not shown.",
				'unreadable' => "The saved copy " . $file . " could not be read.",
				'backend' => "The panel back end (kloxo-backend) did not answer, so the root-only file could not be read. Try again.",
			);
			$vlist['recovery_note_f'] = array('M', isset($msgs[$status]) ? $msgs[$status] : $msgs['missing']);
		}
		$vlist['__v_button'] = array();

		return $vlist;
	}

	/**
	 * Re-authentication for the Recovery Console page: the admin password must be typed again.
	 * Success only records a short-lived grant in the session and goes back to the page;
	 * the details themselves never travel in a URL or a redirect message.
	 */
	function updateRecoveryconsole($param)
	{
		global $gbl, $login, $ghtml;

		$this->recoveryConsoleGuard();

		$now = time();
		$fails = $gbl->getSessionV('__recovery_reveal_fail');
		if (!is_array($fails) || !isset($fails[0], $fails[1]) || ($now - (int) $fails[1]) > self::RECOVERY_FAIL_WINDOW) {
			$fails = array(0, $now);
		}
		if ((int) $fails[0] >= self::RECOVERY_MAX_FAILS) {
			throw new lxException($login->getThrow('too_many_wrong_passwords_try_later'), 'reveal_password_f');
		}

		$typed = isset($param['reveal_password_f']) ? $param['reveal_password_f'] : '';
		if (!is_string($typed) || !check_password($typed, (string) $this->password)) {
			$fails[0] = (int) $fails[0] + 1;
			$gbl->setSessionV('__recovery_reveal_fail', $fails);
			try {
				include_once dirname(__DIR__) . '/php/kloxo_authlog.php';
				if (class_exists('KloxoAuthLog', false) && isset($_SERVER['REMOTE_ADDR'])) {
					KloxoAuthLog::failed('kloxo-panel', 'admin', (string) $_SERVER['REMOTE_ADDR'], kloxo_program_root());
				}
			} catch (Throwable $e) {
			}
			throw new lxException($login->getThrow('wrong_password'), 'reveal_password_f');
		}

		$gbl->setSessionV('__recovery_reveal_fail', array(0, $now));
		$gbl->setSessionV('__recovery_reveal', $now);
		try {
			if (isset($gbl->c_session) && is_object($gbl->c_session)) {
				$gbl->c_session->write();
			}
		} catch (Throwable $e) {
		}

		$url = '/display.php?frm_action=updateform&frm_subaction=recoveryconsole';
		if (is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
			try {
				$got = $ghtml->getFullUrl('a=updateform&sa=recoveryconsole');
				if (is_string($got) && $got !== '') {
					$url = $got;
				}
			} catch (Throwable $e) {
			}
		}
		$gbl->__this_redirect = $url;

		// The typed password must not reach a property or the database.
		return array();
	}

	/** @return list<string> Business Information columns, in form order. */
	static function businessFields()
	{
		return array(
			'biz_company', 'biz_legal_form', 'biz_reg_number', 'biz_vat_number', 'biz_capital',
			'biz_representative', 'biz_address', 'biz_postcode', 'biz_city', 'biz_country',
			'biz_telephone', 'biz_email',
		);
	}

	/**
	 * Trim a free-text field: no control characters, at most 255 characters.
	 */
	static function cleanInfoText($v)
	{
		$v = trim((string) $v);
		$v = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v) ?? '';
		$v = trim($v);
		if (function_exists('mb_substr')) {
			return mb_substr($v, 0, 255, 'UTF-8');
		}

		return substr($v, 0, 255);
	}

	function updateBusiness($param)
	{
		global $login;

		$out = array();
		foreach (self::businessFields() as $f) {
			$out[$f] = self::cleanInfoText($param[$f] ?? '');
		}

		if ($out['biz_email'] !== '' && !validate_email($out['biz_email'])) {
			throw new lxException($login->getThrow('business_email_is_not_valid'), 'biz_email', $out['biz_email']);
		}

		// Keep everything else (nname, etc.) as posted; only the Business columns are cleaned.
		return array_merge($param, $out);
	}

	function updateInformation($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (array_key_exists('add_domain', $param)) {
			$dom = strtolower(self::cleanInfoText($param['add_domain']));
			$dom = rtrim($dom, '.');
			if ($dom !== '' && preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $dom) !== 1) {
				throw new lxException($login->getThrow('information_domain_name_is_not_valid'), 'add_domain', $dom);
			}
			$param['add_domain'] = $dom;
		}

		if (isset($param['cttype'])) {
			if (!$this->isAdmin()) {
				if ($this->getParentO()->isGt($param['cttype'])) {
					throw new lxException($login->getThrow("parent_doesnt_have_privileges"), '', $param['cttype']);
				}
			}
		}

		if ($login->isAdmin()) {
			$gen = $login->getObject('general');
			$gen->disable_admin = $param['disable_admin'];
			if ($gen->isOn('disable_admin')) {
				$list = $login->getList('auxiliary');
				if (kcount($list) === 0) {
					throw new lxException($login->getThrow("should_create_auxiliary_id_before_disabling_admin"));
				}
			}
			$gen->setUpdateSubaction();
			$gen->write();
		}

		return $param;
	}

	/**
	 * First-login mail setup: admin contact email + dotted FQDN for From/mailname.
	 *
	 * @param array<string,mixed> $param
	 * @return array<string,mixed>
	 */
	function updateMailsetup($param)
	{
		global $gbl, $login;

		if (!$this->isAdmin() || !$this->isLogin()) {
			throw new lxException($login->getThrow('not_admin'));
		}

		$gaps = function_exists('kloxo_admin_mail_setup_gaps')
			? kloxo_admin_mail_setup_gaps($this)
			: array('contactemail' => true, 'mail_hostname_f' => true);

		if (isset($gaps['contactemail'])) {
			$mail = trim((string) ($param['contactemail'] ?? ''));
			if ($mail === '') {
				throw new lxException($login->getThrow('sending_welcome_needs_contactemail'), 'contactemail');
			}
			if (!function_exists('kloxo_mail_setup_contact_ok') || !kloxo_mail_setup_contact_ok($mail)) {
				if (function_exists('validate_email') && validate_email($mail)) {
					throw new lxException($login->getThrow('mail_setup_placeholder_email'), 'contactemail', $mail);
				}
				throw new lxException($login->getThrow('contactemail_is_not_valid_email_address'), 'contactemail', $mail);
			}
			$param['contactemail'] = $mail;
		} else {
			unset($param['contactemail']);
		}

		if (isset($gaps['mail_hostname_f'])) {
			$fqdn = strtolower(trim((string) ($param['mail_hostname_f'] ?? '')));
			$fqdn = preg_replace('/\.$/', '', $fqdn) ?? $fqdn;
			if (!function_exists('kloxo_mail_setup_hostname_ok') || !kloxo_mail_setup_hostname_ok($fqdn)) {
				throw new lxException($login->getThrow('mail_setup_need_fqdn'), 'mail_hostname_f', $fqdn);
			}
			try {
				$ps = new pserver(null, 'localhost', 'localhost');
				$ps->get();
				$ps->realhostname = $fqdn;
				$ps->setUpdateSubaction('information');
				// Panel DB only — do not queue a pserver sync for login->was().
				$ps->metadbaction = 'writeonly';
				$ps->write();
			} catch (Throwable $e) {
				log_log('mail_send', 'mailsetup realhostname: ' . $e->getMessage());
				throw new lxException($login->getThrow('mail_setup_need_fqdn'), 'mail_hostname_f', $fqdn);
			}
			if (function_exists('kloxo_admin_mail_setup_apply_mailname')) {
				kloxo_admin_mail_setup_apply_mailname($fqdn);
			}
		}
		unset($param['mail_hostname_f']);

		// contactemail + realhostname are panel-DB (and best-effort /etc/mailname).
		// Skip login->was() / kloxo-backend: a failed RPC still toasted
		// "Got error from ur end" after a successful save.
		if (function_exists('kloxo_skip_was_now')) {
			kloxo_skip_was_now();
		}
		$this->metadbaction = 'writeonly';

		if ($this->isLogin()) {
			$what = function_exists('kloxo_toast_update_what')
				? kloxo_toast_update_what($this, 'mailsetup')
				: 'Mail Setup';
			$gbl->__this_redirect = '/display.php?frm_action=show'
				. '&frm_smessage=updated_successfully'
				. '&frm_m_smessage_data=' . rawurlencode($what);
		}

		return $param;
	}

	function updateDnstemplatelist($param)
	{
		$param['dnstemplate_list'] = lxclass::fixListVariable($param['dnstemplate_list']);

		return $param;
	}

	function updateLicense($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$login->isLteAdmin()) {
			throw new lxException($login->getThrow("not_admin"));
		}

	//	$this->license_upload_f =  $param['license_upload_f'];
		$fname = $_FILES["license_upload_f"]["tmp_name"];
	//	$val = str_replace(" ", "", $this->license_upload_f);
	//	lfile_put_contents("__path_program_etc/license.txt", $val);

		if (!lcopy($fname, "__path_program_etc/license.txt")) {
			throw new lxException ($login->getThrow("failed_to_copy_license_file_permission_error"), 'licence');
		}

		decodeAndStoreLicense();

		// This is set so that the license alone feature - happens when the license expires - 
		// will properly redirect back to the original page. 
		$gbl->__this_redirect = '/display.php?frm_action=show';

		return null;
	}

	final function updatepserver_s($param)
	{
		$this->fixpserver_list($param);

		return $param;
	}

	final function updateIpaddress($param)
	{
		$this->fixpserver_list($param);

		return $param;
	}

	function createShowRlist($subaction)
	{
		global $gbl, $sgbl, $login, $ghtml;
	/*
		if ($this->isCustomer()) {
			if (!$this->priv->isOn('domain_add_flag')) {
				return null;
			}
		}
	*/
		if ($sgbl->isKloxo() && !$this->checkButton('webhosting_flag')) {
			return null;
		}

	//	dprint($subaction);
		$rlist = null;

		if (!$subaction) {
			$rlist['priv'] = null;
		}

		return $rlist;
	}

	function createShowPlist($subaction)
	{
		if ($this->isLteAdmin()) {
			return null;
		}

		$rlist = null;

		if (!$subaction) {
			$rlist['priv'] = null;
		}

		return $rlist;
	}

	function isRightParent()
	{
		return ($this->getParentO()->getClName() === $this->parent_clname) ;
	}

	function getVariable($var)
	{
		return parent::getVariable($var);

	}

	// This function is supposed to return the ipaddress of the client.
	function getIpaddress($list = null)
	{
		$retlist = null;

		if ($list && !is_array($list)) {
			$list = null;
		}

		// If the list is null then return nothing. The list is supposed to be the quota of 
		// the web servers configured. So if it doesn't exist, then we need to return nothing. 
		// Make sure we don't call it without anything.
		if (!$list) {
			return null;
		}

		if ($this->isAdmin()) {
			$passOk = false;
			try {
				if (function_exists('lfile_exists') && lfile_exists('__path_admin_pass')) {
					$passOk = trim((string) lfile_get_contents('__path_admin_pass')) !== '';
				}
			} catch (Throwable $e) {
				$passOk = false;
			}
			if (!$passOk) {
				return is_array($this->ipaddress_l ?? null) ? $this->ipaddress_l : array();
			}
			$iplist = $this->getList('ipaddress');

		//	dprintoa($iplist);

			foreach($iplist as $ip) {
				$ipaddr = trim($ip->ipaddr);

				if (!$ipaddr) {
					continue;
				}

				if ($list) {
					$syncserver = $ip->syncserver? $ip->syncserver: 'localhost';

					if (array_search_bool($syncserver, $list)) {
						$retlist[] = $ipaddr;
					}
				} else {
					$retlist[] = $ipaddr;
				}
			}

			return $retlist;
		}

		$sql = new Sqlite($this->__masterserver, "ipaddress");

		if (isset($this->listpriv) && is_object($this->listpriv) && !empty($this->listpriv->ipaddress_list))  {
			foreach($this->listpriv->ipaddress_list as $ip) {
				$res = $sql->getRows('ipaddr', $ip, array('syncserver'));

				foreach($res as $a) {
					$serv[] = $a['syncserver']? $a['syncserver']: 'localhost';
				}

				foreach($serv as $s) {
					if (array_search_bool($s, $list)) {
						$retlist[] = $ip;
					}
				}
			}
		}

		if ($retlist) {
			$retlist = array_unique($retlist);
		}

		return $retlist;
	}

	static function getSelectList($parent, $var)
	{
		global $gbl, $sgbl, $login, $ghtml;

		switch($var) {
			case "cttype":
				return array("customer", "reseller");

			case "ipaddresslist":
				$iplist = $parent->getIpaddress();
				$iplist = null;

				if (!$iplist) {
				//	dprintr($parent->__parent_o);
					throw new lxException($login->getThrow("no_ipaddress"), 'ipaddresslist');
				}

				return $iplist;

			case "template":
				$ol = $login->getList("clienttemplate");

				if (!$ol) {
					throw new lxException($login->getThrow("no_template"), 'template');
				}

				$onl = get_namelist_from_objectlist($ol);

				return $onl;
		}
	}
}
