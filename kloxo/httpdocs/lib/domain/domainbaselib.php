<?php

abstract class DomainBase extends DomainCore
{
	static $__desc_ddate	 = array("", "",  "date");

//	static $__desc_dbtype_list =  array("Q", "",  "database_types");
	static $__desc_webpserver_sing =  array("Q", "",  "web_server");
	static $__desc_mmailpserver_sing =  array("Q", "",  "mail_server");
	static $__desc_dnspserver_sing =  array("Q", "",  "dns_server");
	static $__desc_secdnspserver_sing =  array("Q", "",  "secondary_dnsserver");
	static $__desc_ipaddress_sing =  array("Q", "",  "ip_address");
	static $__desc_dnstemplate_sing =  array("Q", "",  "dns_template");
	static $__desc_previewdomain =  array("", "",  "preview_domain");

	static $__desc_domain_num = array("", "",  "sd:sub_domains", URL_SHOW);
	static $__desc_maindomain_num = array("", "",  "sd:sub_domains", URL_SHOW);
	static $__acdesc_update_changeowner = array("", "",  "change_owner");
	static $__acdesc_update_pserver_s = array("", "",  "server_info");
	static $__acdesc_update_description = array("", "",  "information");
	static $__acdesc_update_redirect_domain = array("", "",  "Domain Info");
	static $__acdesc_update_preview_config = array("", "",  "configure_preview");

	static $__desc_owner_f = array("ef", "",  "owner");
	static $__desc_owner_f_v_on = array("", "",  "you_are_the_owner_of_plan");
	static $__desc_owner_f_v_off = array("", "",  "you_are_the_not_owner_of_plan");

	function offersChangeOwner()
	{
		try {
			if (method_exists($this, 'isClass') && $this->isClass('subdomain')) {
				return false;
			}
		} catch (Throwable $e) {
		}
		if (isset($this->dtype) && is_string($this->dtype) && $this->dtype === 'subdomain') {
			return false;
		}

		return true;
	}

	function updateChangeOwner($param)
	{
		global $login;

		if (!$this->offersChangeOwner()) {
			throw new lxException($login->getThrow('cannot_change_owner_of_subdomain'));
		}

		return parent::updateChangeOwner($param);
	}

	function createShowPlist($subaction)
	{
		// Only for Domain, and not valid for template.
		$rlist = null;
		
		if (isset($this->ttype) && $this->ttype === 'forward') {
			return null;
		}
		
		if (!$subaction) {
			$rlist['priv'] = null;
		}
		
		return $rlist;
	}
	
	function createShowRlist($subaction)
	{
		$rlist = null;
		
		// Only for Domain, and not valid for template.
		if (isset($this->ttype) && $this->ttype === 'forward') {
			return null;
		}

		if (!$subaction) {
			$rlist['priv'] = null;
		}
		
		return $rlist;
	}

	function isRightParent()
	{
		return ($this->getParentO()->getClName() === $this->parent_clname) ;
	}

	function isSelect()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		if ($login->isLteAdmin()) {
			return true;
		} else {
			return $login->priv->isOn('domain_add_flag');
		}
	}

	static function getDnsTemplateList($parent)
	{
		$res = array();

		if (is_object($parent) && isset($parent->dnstemplate_list) && $parent->dnstemplate_list) {
			$res = kloxo_list_from($parent->dnstemplate_list);
		}

		if ($res === array()) {
			$pass = '';
			try {
				if (function_exists('lfile_exists') && lfile_exists('__path_admin_pass')) {
					$pass = trim((string) lfile_get_contents('__path_admin_pass'));
				}
			} catch (Throwable $e) {
				$pass = '';
			}

			if ($pass !== '') {
				try {
					$sq = new Sqlite(null, 'dnstemplate');
					$res = get_namelist_from_arraylist($sq->getTable());
				} catch (Throwable $e) {
					$res = array();
				}
			}
		}

		return is_array($res) ? $res : array();
	}

	function updateform($subaction, $param)
	{
		global $login;

		if ($subaction === 'changeowner' && !$this->offersChangeOwner()) {
			throw new lxException($login->getThrow('cannot_change_owner_of_subdomain'));
		}

		if ($subaction === 'limit' || $subaction === 'limit_s') {
			throw new lxException($login->getThrow('domain_features_removed'));
		}

		switch($subaction) {
			case "preview_config":
				// For template Only... For domain, the ip address is kept in web.
				$vlist['previewdomain'] = null;
				
				return $vlist;
			case "fix_openbasedir":
				$vlist['remove_openbasedir'] = null;
				
				return $vlist;
			case "catchall":
				$name[] = "--bounce--";
				$name[] = "postmaster";
				$name[] = "Delete";
				$vlist['catchall'] = array('s', $name);
				
				return $vlist;
			case "redirect_domain":
				$vlist['redirect_domain'] = array('M', $this->getObject('web')->redirect_domain);
			//	$vlist['web_s_syncserver'] = array('M', $this->getObject('web')->syncserver);
			//	$vlist['mmail_s_syncserver'] = array('M', $this->getObject('mmail')->syncserver);
			//	$vlist['dns_s_syncserver'] = array('M', $this->getObject('dns')->syncserver);

				$mmail = $this->getObject('mmail');

				if ($mmail->ttype !== 'forward') {
					$this->syncserver =  $this->getParentO()->getFromList('domain', $this->getObject('web')->redirect_domain)->getObject('mmail')->syncserver;
					$mmail->ttype = 'forward';
					$mmail->redirect_domain = $this->getObject('web')->redirect_domain;
				}

				$vlist['__v_button'] = array();
				
				return $vlist;
			case "ipaddress":
				if (!$this->isRightParent()) {
					$vlist['ipaddress'] = array('M', $this->ipaddress_sing);
					return $vlist;
				}

				$iplist = $this->getParentO()->getIpaddress(array('localhost'));

				if (!$iplist) {
					$iplist = getAllIpaddress();
				}
				$vlist['ipaddress'] = array('s', $iplist);

				return $vlist;
			case "description":
				//ONly for Template...
				$vlist['description'] = null;
			//	$vlist['share_status'] = null;
				
				if (!$this->isRightParent()) {
					$this->convertToUnmodifiable($vlist);
				}
				
				return $vlist;
			case "dnstemplate":
				$res = DomainBase::getDnsTemplateList($this->getParentO());
				$vlist['dnstemplate'] = array('s', $res);
				
				return $vlist;
			case "information":
				$web = $this->getObject('web');
				$mmail = $this->getObject('mmail');
				$dns = $this->getObject('dns');

				$vlist['nname'] = array('M', $this->nname);
				$vlist['uuser_dummy'] = array('M', $web->ftpusername);
				$vlist['ddate']= array('M', @date('d-m-Y', $this->ddate));
				$vlist['parent_name_f'] = array('M', $this->getParentName());
				$webserv = " (ftp.$this->nname)";
				$mailserv = " (mail.$this->nname)";
				$vlist['web_s_syncserver'] = array('M', $webserv);
				
				if ($web->iisid) {
					$vlist['web_s_iisid'] = array('M', $web->iisid);
				}
				
				$vlist['mmail_s_syncserver'] = array('M', $mailserv);
			//	$vlist['dns_s_syncserver'] = array('M', $dns->syncserver);
			//	$vlist['dbtype_list'] = array('M', $this->listpriv->dbtype_list);
			//	$vlist['contactemail'] = "";
				
				if (!$this->isLogin()) {
					$vlist['text_comment'] = null;
				}
				
				return $vlist;
			case "pserver_s":
				// Only for template...
				$parent = $this->getParentO();
				$vlist['webpserver_sing'] = null;
				$vlist['mmailpserver_sing'] = null;
				$vlist['dnspserver_sing'] = null;
				$vlist['secdnspserver_sing'] = array('Q', add_disabled($parent->listpriv->secdnspserver_list));
				
				if (!$this->isRightParent()) {
					$this->convertToUnmodifiable($vlist);
				}
				
				return $vlist;
		}
		
		return parent::updateform($subaction, $param);
	}
}

