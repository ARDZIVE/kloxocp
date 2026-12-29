<?php

class webmisc_b extends Lxaclass
{
	static $__desc_execcgi = array("f", "", "enable_cgi_in_documentroot");
	static $__desc_dirindex = array("f", "", "enable_directory_index");
	static $__desc_disable_openbasedir = array("f", "", "disable_openbasedir");
}

// ASP.NET is not offered on Ubuntu (security QQ5 / PP4), but legacy web rows
// still carry ser_aspnetconf_b. Deleting a client loads those rows and
// setFromArray does `new aspnetconf_b` when unserialize fails — keep an empty
// stub so Admin → delete client does not toast Class "aspnetconf_b" not found.
class aspnetconf_b extends Lxaclass
{
}

class phpconfig_b extends Lxaclass
{
	static $__desc_fcgi_num = array("", "", "number_of_fcgi_process");
	static $__desc_exec_type = array("", "", "exec_type");
}

class webindexdir_a extends Lxaclass
{
	static $__desc = array("", "", "Indexed Directory");
	static $__desc_nname = array("n", "", "Location");

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=$class";
		$alist[] = "a=addform&c=$class";
		return $alist;
	}

	static function addform($parent, $class, $typetd = null)
	{
		$vlist['nname'] = array('L', "/www/");
		$res['variable'] = $vlist;
		$res['action'] = 'add';
		return $res;
	}
}

class Redirect_a extends LxaClass
{
	static $__desc = array("", "", "redirect");
	static $__desc_nname = array("n", "", "virtual_location", "a=show");
	static $__desc_httporssl = array("n", "", "http_or_ssl");
	static $__desc_ttype = array("e", "", "type");
	static $__desc_ttype_v_local = array("e", "", "local_redirection");
	static $__desc_ttype_v_remote = array("e", "", "remote_redirection");
	static $__desc_redirect = array("n", "", "redirected_location");

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=$class";
		$alist['__v_dialog_alocal'] = "a=addform&dta[var]=ttype&dta[val]=local&c=$class";
		$alist['__v_dialog_aremote'] = "a=addform&&dta[var]=ttype&dta[val]=remote&c=$class";

		return $alist;
	}

	function updateform($subaction, $param)
	{
		$vlist['nname'] = array('M', null);
		$vlist['redirected_location'] = null;

		return $vlist;
	}

	static function createListAddForm($parent, $class)
	{
		return false;
	}

	function getSpecialParentClass()
	{
		return 'domain';
	}

	static function createListNlist($parent, $view)
	{
		$nlist['httporssl'] = '5%';
		$nlist['ttype'] = '5%';
		$nlist['nname'] = '50%';
		$nlist['redirect'] = '40%';

		return $nlist;
	}

// The virtual domain redirect is handled differently from the forward domain 'redirect permanent'.
// the virtual domain ones are never edited, but rather listed and deleted,
// while the forward one is directly edited. So for the virtual domain ones,
// the 'http://' is automatically added and stored in the db itself,
// while for forward domain redirect_domain variable, the 'http://'
// is added is only added at the time of synctosystem. The 'http//' is essential,
// since if it is not present, apache will refuse to start at all. Dangerous.

	static function add($parent, $class, $param)
	{
		global $login;

		$ttype = $param['ttype'];
		$redirect = $param['redirect'];

		if (csb($redirect, "http://") || csb($redirect, "https://")) {
			throw new lxException($login->getThrow("no_need_protocol_http_or_https_for_location"), '', $ttype);
		}

		$redirect = str_replace("//", "/", $redirect);

		$param['redirect'] = $redirect;

		return $param;
	}

	static function checkForPort($port, $httporssl)
	{
		if ($port === '80' && $httporssl === 'https') {
			return false;
		}
		if ($port === '443' && $httporssl === 'http') {
			return false;
		}

		return true;
	}

	static function addform($parent, $class, $typetd = null)
	{
		if ($typetd['val'] === 'remote') {
			$vlist['httporssl'] = array('s', array('both', 'http', 'https'));
		}

		$vlist['nname'] = array('m', array('pretext' => "{$parent->nname}/"));

		if ($typetd['val'] === 'local') {
			$vlist['redirect'] = array('L', "/");
		} else {
			$vlist['redirect'] = array('m', null);
		}
		$ret['action'] = 'add';
		$ret['variable'] = $vlist;

		return $ret;
	}
}

class SubWeb_a extends LxaClass
{
	static $__desc = array("", "", "simple_sub_domain");
	static $__desc_nname = array("", "", "sub_domain_name", "__stub");
	static $__desc_redirect_url = array("", "", "redirect");
	static $__desc_directory = array("", "", "redirect");

	function getStubUrl($name)
	{
		return "a=show&l[class]=ffile&l[nname]=/subdomains/$this->nname";
	}

	function postAdd()
	{
		global $login;

		$web = $this->getParentO();
		$domain = $web->getParentO();
		$dns = $domain->getObject('dns');
		$dns->addRec("cn", $this->nname, "__base__");

		try {
			$dns->was();
		} catch (exception $e) {
			throw new lxException($login->getThrow("subdomain_not_added_due_to_dns_conflict"), '', $this->nname);
		}
		
		$this->nname = trim($this->nname);

		validate_domain_name("{$this->nname}.$web->nname");
	}

	static function perPage()
	{
		return '50000';
	}

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=$class";
	//	$alist[] = "n=web&a=addform&c=$class";

		return $alist;
	}

	static function createListAddForm($parent, $class)
	{
		return false;
	}

	static function addform($parent, $class, $typetd = null)
	{
		$vlist['nname'] = array('m', array('posttext' => ".$parent->nname"));
		$ret['variable'] = $vlist;
		$ret['action'] = 'add';

		return $ret;
	}
}

class Customerror_b extends lxaClass
{
	static $__desc_url_400 = array("", "", "400_bad_request");
	static $__desc_url_401 = array("", "", "401_authorization_required");
	static $__desc_url_403 = array("", "", "403_forbidden");
	static $__desc_url_404 = array("", "", "404_not_found");
	static $__desc_url_500 = array("", "", "500_internal_server_error");
	static $__desc_url_501 = array("", "", "501_not_implemented");
	static $__desc_url_502 = array("", "", "502_bad_gateway");
	static $__desc_url_503 = array("", "", "503_service_unavailable");
	static $__desc_url_504 = array("", "", "504_gateway_timeout");
}

class Server_Alias_a extends Lxaclass
{
	static $__desc = array("", "", "server_alias");
	static $__desc_nname = array("", "", "server_alias");

	function postAdd()
	{
		global $login;

		$web = $this->getParentO();
		$domain = $web->getParentO();
		$dns = $domain->getObject('dns');

		if (isset($dns->dns_record_a['a___base__'])) {
			$ip = $dns->dns_record_a['a___base__']->param;
			$dns->addRec("a", $this->nname, $ip);
		} else {
			$dns->addRec("cn", $this->nname, "__base__");
		}

		$this->setUpdateSubaction('subdomain');

		$this->nname = trim($this->nname);

		validate_server_alias($this->nname);

		try {
			$dns->was();
		} catch (exception $e) {
			throw new lxException($login->getThrow("alias_not_added_due_to_dns_conflict"), '', $this->nname);
		}
	}

	static function createListAddForm($parent, $class)
	{
		return true;
	}

	static function perPage()
	{
		return '50000';
	}

	static function addform($parent, $class, $typetd = null)
	{
		$vlist['nname'] = array('m', array('posttext' => ".$parent->nname"));
		$ret['variable'] = $vlist;
		$ret['action'] = 'add';

		return $ret;
	}

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=$class";

		return $alist;
	}
}

class Web extends Lxdb
{
	// Core
	static $__desc = array("S", "", "web");

	// Mysql
//	static $__desc_ddate = array("", "",  "date");
//	static $__desc_nname	 = array("", "",  "[%s]_name", URL_SHOW);
//	static $__desc_subdomain_name= array("", "",  "sub_domain");
	static $__desc_ttype = array("", "", "");
	static $__desc_nname = array("", "", "domain_name");
	static $__desc_username = array("", "", "user_name");
	static $__desc_text_extra_tag = array("t", "", "extra_tags");
	static $__desc_customerror_b = array("", "", "the_db_list");
	static $__desc_redirect_domain = array("", "", "redirection_domain");
//	static $__desc_iisid = array("", "",  "iis_site_id");
	static $__desc_syncserver = array("sd", "", "web_server");
	static $__desc_ipaddress = array("s", "", "ip_address");
//	static $__desc_cron_mailto = array("", "",  "mail_to");
	static $__desc_status = array("e", "", "s");
	static $__desc_status_v_on = array("", "", "enabled");
	static $__desc_status_v_off = array("", "", "disabled");
	static $__desc_stats_username = array("", "", "statistics_page_user");
	static $__desc_stats_password = array("", "", "statistics_page_password");
	static $__desc_remove_processed_stats = array("f", "", "remove_processed_logs");
	static $__desc_lighty_pretty_app_f = array("", "", "application");
	static $__desc_indexfile_list = array("", "", "index_file_order");
	static $__desc_lighty_pretty_path_f = array("n", "", "installed_path");
	static $__desc_hotlink_flag = array("f", "", "enable_hotlink_protection");
	static $__desc_text_hotlink_allowed = array("", "", "allowed_domains");
	static $__desc_hotlink_redirect = array("", "", "redirect_to_img");
	static $__desc_fcgi_children = array("f", "", "use_php_fcgi_children");
	static $__desc_text_blockip = array("t", "", "block_ip");
	static $__desc_docroot = array("", "", "document_root");
	static $__desc_email = array("", "", "email");
	static $__desc_selist = array("", "", "search_engine_list");
	static $__desc_force_www_redirect = array("f", "", "force_redirect_domain.com_to_www.domain.com");
	static $__desc_force_https_redirect = array("f", "", "force_redirect_http_to_https");

	static $__desc_ssl_flag = array("q", "", "enable_ssl");
	static $__desc_awstats_flag = array("q", "", "enable_awstats");
	// ASP.NET / dotnet_flag removed on Ubuntu (security PP4).
	// static $__desc_dotnet_flag = array("q", "", "enable_asp.net");
	static $__desc_cron_manage_flag = array("q", "", "allow_scheduler_management");
	// EasyInstaller privilege/list removed (security OO1).
	// static $__desc_easyinstaller_flag = array("q", "", "enable_easyinstaller");
	static $__desc_text_lighty_rewrite = array("t", "", "lighttp_rewrite_rule");
//	static $__desc_subweb_a_num = array("q", "",  "number_of_subdomains");
	static $__desc_cron_minute_flag = array("q", "", "allow_minute_management_for_cron");
	static $__desc_cgi_flag = array("q", "", "enable_cgi");
	static $__desc_php_flag = array("q", "", "enable_php");
//	static $__desc_php_manage_flag =  array("q", "",  "enable_php_management");
	static $__desc_phpfcgi_flag = array("q", "", "a");
	static $__desc_phpfcgiprocess_num = array("hq", "a", "");
	// rubyfcgi / rubyrails quotas kept in DB schema only; UI removed.
	static $__desc_ftpuser_num = array("q", "a", "");
//	static $__desc_inc_flag =  array("q", "",  "enable_server_side_includes");
	static $__desc_phpunsafe_flag = array("q", "", "can_enable_php_unsafe_mode");
	static $__desc_disk_usage = array("D", "", "quota");
	static $__desc_subweb_a = array("q", "", "subdomain");
	static $__desc_redirect_a = array("", "", "redirect");
	static $__desc_server_alias_a = array("", "", "");
//	static $__desc_uuser_o = array('Rvqdtb', '', '', '');
//	static $__desc_aspnet_o = array('db', '', '', '');
	static $__desc_ffile_o = array('', '', '', '');
	static $__desc_dirprotect_l = array('db', '', '', '');
	static $__desc_ftpuser_l = array("Rqdtb", "", "");
	// static $__desc_easyinstallersnapshot_l = array("d", "", "");
	static $__desc_component_l = array("", "", "");
	static $__desc_odbc_l = array("db", "", "");
	static $__desc_davuser_l = array("db", "", "");
	static $__desc_phpini_o = array("db", "", "");
	static $__desc_cron_l = array("db", "", "");
	// static $__desc_easyinstaller_l = array("db", "", "");
	// static $__desc_all_easyinstaller_l = array("", "", "");
	static $__desc_ftpsession_l = array("v", "", "");
	static $__desc_weblastvisit_l = array("", "", "");

	static $__desc_web_selected = array("", "", "web_selected");
	static $__desc_php_selected = array("", "", "php_selected");
	static $__desc_time_out = array("", "", "time_out");

	static $__desc_microcache_time = array("", "", "microcache_time");
	static $__desc_microcache_insert_into = array("", "", "microcache_insert_into");

	static $__desc_general_header = array("t", "", "general_header");
	static $__desc_https_header = array("t", "", "https_header");
	static $__desc_static_files_expire = array("", "", "static_files_expire");

	static $__desc_disable_pagespeed = array("f", "", "disable_pagespeed");

	static $__acdesc_update_permalink = array("", "", "permalink");
	static $__acdesc_update_sesubmit = array("", "", "search_engine");
	static $__acdesc_update_blockip = array("", "", "block_ip");
	static $__acdesc_update_dirindex = array("", "", "index_manager");
	static $__acdesc_update_hotlink_protection = array("", "", "hotlink_protection");
	static $__acdesc_update_extra_tag = array("", "", "add_extra_tags");
	static $__acdesc_update_phpinfo = array("", "", "phpinfo");
	static $__acdesc_show_phpinfo = array("", "", "phpinfo");
	static $__acdesc_show_stats = array("", "", "visitor_stats");
	static $__acdesc_show_clickinstall = array("", "", "click_install");
	static $__acdesc_update_docroot = array("", "", "document_root");
	static $__acdesc_update_run_stats = array("", "", "run_stats");
	static $__acdesc_update_lighty_rewrite = array("", "", "lighttpd_rewrite_rule");
	static $__acdesc_update_cron_mailto = array("", "", "cron_mail");
	static $__acdesc_update_custom_error = array("", "", "error_handlers");
	static $__acdesc_update_fcgi_config = array("", "", "fcgi_configuration");
	static $__acdesc_update_ssl_config_m = array("", "", "ssl_config");
	static $__acdesc_update_ssl_create = array("", "", "create_certificate");
	static $__acdesc_update_ssl_upload = array("", "", "upload_certificate");
	static $__acdesc_update_ipaddress = array("", "", "ipaddress");
	static $__acdesc_update_enable_ssl_flag = array("", "", "enable_ssl");
	// static $__acdesc_update_aspnet_parameters = array("", "", "configure_asp.net");
	// static $__acdesc_update_enable_dotnet_flag = array("", "", "enable/disable_asp.net");
	static $__acdesc_update_redirect_domain = array("", "", "redirect_url");
	static $__acdesc_update_statsconfig = array("", "", "stats_configuration");
	static $__acdesc_update_access_log = array("", "", "access_log");
	static $__acdesc_update_php_log = array("", "", "PHP_log");
	static $__acdesc_update_error_log = array("", "", "error_log");
	static $__acdesc_update_show_stats = array("", "", "show_stats");
	static $__acdesc_update_configure_misc = array("", "", "misc_config");
	static $__acdesc_update_phpconfig = array("", "", "configure_php");
	static $__acdesc_show = array("", "", "web");
	static $__acdesc_graph_webtraffic = array("", "", "web_traffic");
	static $__acdesc_update_image_manager = array("", "", "image_manager");
	static $__desc_logo_manage_flag = array("q", "", "can_change_logo");

	static $__desc_webmimetype_l = array("", "", "mimetype");
	static $__desc_webhandler_l = array("", "", "handler");

	static $__desc_sslcert_l = array("d", "", "");

//	static $__acdesc_update_webselector = array("", "", "web_selector");
	static $__acdesc_update_webfeatures = array("", "", "web_features");

	static $__acdesc_update_webbasics = array("", "", "web_basics");

	function createExtraVariables()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$gen = $login->getObject('general')->generalmisc_b;
		$port = $login->getObject('general')->portconfig_b;

		$webstatsprog = (isset($gen->webstatisticsprogram)) ? $gen->webstatisticsprogram : null;

		if (!$webstatsprog) {
			$webstatsprog = "awstats";
		}
		$this->__var_statsprog = $webstatsprog;

		$ol = self::getIndexOrderDefault();

		if (!isset($login->getObject('genlist')->dirindexlist_a)) {
			$this->__var_index_list = $ol;
		} else {
			$dirin = $login->getObject('genlist')->dirindexlist_a;
			$list = get_namelist_from_objectlist($dirin);
			$this->__var_index_list = lx_array_merge(array($list, $ol));
		}

		$this->__var_sslport = (isset($port->sslport)) ? $port->sslport : "7777";

		$this->__var_nonsslport = (isset($port->nonsslport)) ? $port->nonsslport : "7778";

		if (!isset($this->docroot)) {
			$this->docroot = $this->nname;
		}

		if (!isset($this->corelocation)) {
			$this->corelocation = $sgbl->__path_customer_root;
		}

		$this->__var_extrabasedir = (isset($gen->extrabasedir)) ? $gen->extrabasedir : '';
		$this->__var_dirprotect = $this->getList("dirprotect");

		if (!$this->isDeleted()) {
			$parent = null;
			try {
				$po = $this->getParentO();
				if (is_object($po) && method_exists($po, 'getParentO')) {
					$parent = $po->getParentO();
				}
			} catch (Throwable $e) {
				$parent = null;
			}
			if (is_object($parent) && isset($parent->disable_url)) {
				$this->__var_disable_url = $parent->disable_url;
			}
		}

	//	$dvlist = $this->getList('davuser');

		$dvlist = null;

		foreach ((array)$dvlist as $v) {
			$ndvlist[$v->directory][] = null;
		}

	//	$this->__var_davuser = $ndvlist;

		$this->__var_davuser = null;

		if (!$this->customer_name) {
			if ($this->getRealClientParentO()) {
				$this->customer_name = $this->getRealClientParentO()->getPathFromName();
			}
		}

		$syncserver = ($this->syncserver) ? $this->syncserver : 'localhost';
		$this->__syncserver = $syncserver;
		// Quoted syncserver (security TT1).
		$string = function_exists('kloxo_sql_eq')
			? kloxo_sql_eq('syncserver', $syncserver)
			: ("syncserver = '" . str_replace("'", "''", (string) $syncserver) . "'");

	//	$mydb = new Sqlite($this->__masterserver, 'ipaddress');
		$mydb = new Sqlite(null, 'ipaddress');
		$this->__var_ipssllist = $mydb->getRowsWhere($string, array('ipaddr', 'nname'));

		$this->__var_addonlist = array();
		try {
			$tp = $this->getTrueParentO();
			if (is_object($tp) && method_exists($tp, 'getList')) {
				$got = $tp->getList('addondomain');
				if (is_array($got)) {
					$this->__var_addonlist = $got;
				}
			}
		} catch (Throwable $e) {
			$this->__var_addonlist = array();
		}

		if (!isset($this->__var_sysuserpassword)) {
			$rp = '';
			try {
				$po = $this->getParentO();
				if (is_object($po) && isset($po->realpass)) {
					$rp = $po->realpass;
				}
			} catch (Throwable $e) {
				$rp = '';
			}
			$this->__var_sysuserpassword['realpass'] = $rp;
		}

		$dipdb = new Sqlite(null, "domainipaddress");
		$domainip = $dipdb->getRowsWhere($string, array('domain', 'ipaddr'));
		$this->__var_domainipaddress = get_namelist_from_arraylist($domainip, 'ipaddr', 'domain');

	//	$ipdb = new Sqlite($this->__masterserver, 'ipaddress');
		$ipdb = new Sqlite(null, 'ipaddress');
		$iplist = $ipdb->getRowsWhere($string, array('ipaddr'));
		$this->__var_ipaddress = $iplist;

	//	$mydb = new Sqlite($this->__masterserver, "web");
		$mydb = new Sqlite(null, "web");

		if ($this->dbaction === 'update' && $this->subaction !== 'full_update' && $this->subaction !== 'fixipdomain') {
			return;
		}

		if ($this->dbaction === 'add') {
			$this->__var_parent_contactemail = '';
			$this->__var_clientname = '';
			try {
				$tp = $this->getTrueParentO();
				$gp = (is_object($tp) && method_exists($tp, 'getTrueParentO'))
					? $tp->getTrueParentO() : null;
				if (is_object($gp)) {
					$this->__var_parent_contactemail = isset($gp->contactemail)
						? (string) $gp->contactemail : '';
					$this->__var_clientname = isset($gp->nname) ? (string) $gp->nname : '';
				}
			} catch (Throwable $e) {
			}
		}

		$this->__var_vdomain_list = $mydb->getRowsWhere($string, array('nname', 'ipaddress'));

		// MR -- calling this vars from web__lib look like not work

	//	$mmaildb = new Sqlite($this->__masterserver, 'mmail');
		$mmaildb = new Sqlite(null, 'mmail');
	//	$this->__var_mmaillist = $mmaildb->getRowsWhere($string, array('nname', 'parent_clname', 'webmailprog', 'webmail_url', 'remotelocalflag'));

	//	$clientdb = new Sqlite($this->__masterserver, 'client');
		$clientdb = new Sqlite(null, 'client');
		$this->__var_clientlist = $clientdb->getRowsWhere($string, array('nname', 'parent_clname'));
	}

	static function getIndexOrderDefault()
	{
	/*
		return array('index.php', 'index.html', 'index.shtml', 'index.htm', 
			'index.pl', 'index.py', 'index.cgi', 'index.rb', 
			'default.htm', 'Default.aspx', 'Default.asp');
	*/
	/*
		return array('index.php', 'index.shtml', 'index.pl', 'index.py', 'index.cgi', 'index.rb', 
			'Default.aspx', 'Default.asp', 'index.html', 'index.htm', 'default.htm', 'welcome.html');	
	*/
		$c = file_get_contents(getLinkCustomfile("../etc/list", "index.lst"));
		$a = str_replace(" ", "", str_replace("\n", "", $c));

		return explode(",", $a);
	}
	
	function getQuotaNeedVar()
	{
		return array("nname" => $this->nname, "customer_name" => $this->getRealClientParentO()->getPathFromName());
	}

	function isRealQuotaVariable($k)
	{
		$list['disk_usage'] = 'a';

		return isset($list[$k]);
	}

	function runStats()
	{
		log_log("run_stats", "Running stats");
		$list[$this->nname] = $this;
		webtraffic::run_awstats($this->__var_statsprog, $list);
	}

	function getQuotadisk_usage()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (isset($sgbl->__var_diskusage[$this->nname])) {
			return $sgbl->__var_diskusage[$this->nname];
		} else {
			return $this->used->disk_usage;
		}
	}

	function inheritSynserverFromParent()
	{
		return false;
	}

	function extraBackup()
	{
		return false;
	}

	function extraRestore()
	{
		return true;
	}

	function getFfileFromVirtualList($name)
	{
		global $sgbl;

		$name = coreFfile::getRealpath($name);
		$htroot = $this->getFullDocRoot();
		$confroot = "{$sgbl->__path_httpd_root}/{$this->nname}/";

		if ($name === '__lx_error_log') {
			$root = "{$confroot}/stats/";
			$name = "{$this->nname}-error_log";
			$readonly = 'on';
			$showheader = false;
			$numlines = '20';
			$extraid = "__lx_error_log";

			if ($this->__driverappclass === 'lighttpd') {
				rl_exec_get(null, $this->syncserver, array("web__lighttpd", 'fixErrorLog'), array($this->nname));
			}

		} else {
			if ($name === '__lx_access_log') {
				$root = "$confroot/stats/";
				$name = "{$this->nname}-custom_log";
				$readonly = 'on';
				$showheader = false;
				$numlines = '20';
				$extraid = "__lx_access_log";
			} else {
				if ($name === '__lx_php_log') {
					$root = "/home/$this->customer_name/__processed_stats/";
					$name = "{$this->nname}.phplog";
					$readonly = 'on';
					$showheader = false;
					$numlines = '20';
					$extraid = "__lx_php_log";
				} else {
					$root = $htroot;
					$readonly = 'off';
					$showheader = true;
					$name = '/' . $name;
					$numlines = null;
					$extraid = null;
				}
			}
		}

		$ffile = new Ffile($this->__masterserver, $this->syncserver, $root, $name, $this->username);
		$ffile->__parent_o = $this;
		$ffile->get();
		$ffile->readonly = $readonly;
		$ffile->__flag_showheader = $showheader;
		$ffile->numlines = $numlines;
		$ffile->__var_extraid = $extraid;

		return $ffile;
	}

	function isRealChild($c)
	{
		if ($this->ttype === 'virtual') {
			return true;
		}

		return false;
	}

	function updateRun_stats($param)
	{
		global $gbl, $sgbl, $login, $ghtml;
		$param['noval'] = 'a';

		return $param;
	}

	function getMultiUpload($var)
	{
		if ($var === 'ssl_config_m') {
			return array("enable_ssl_flag");
		}

		return $var;
	}

	static function findTotalUsage($driver, $list)
	{
		foreach ($list as $k => $d) {
			$tlist[$k] = self::web_getdisk_usage($d['customer_name'], $d['nname']);
		}

		return $tlist;
	}

	static function web_getdisk_usage($customer_name, $domainname)
	{
		global $gbl, $sgbl, $login, $ghtml;

		return;

	//	$path[] = "{$sgbl->__path_customer_root}/{$customer_name}/{$domainname}";
		$path[] = "{$sgbl->__path_customer_root}/{$customer_name}/__processed_stats/{$domainname}";
		$path[] = "{$sgbl->__path_program_home}/domain/{$domainname}/__backup/";
	//	$path[] = "{$sgbl->__path_httpd_root}/{$domainname}";

		$t = 0;
		foreach ($path as $p) {
			$t += lxfile_dirsize($p);
		}

		return $t;
	}

	function deleteDir()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$this->customer_name) {
			return;
		}

		if (!$this->nname) {
			return;
		}

		// Validated names + argv rm (security DD4).
		$cust = (string) $this->customer_name;
		$dom = (string) $this->nname;
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $cust) !== 1
			|| preg_match('/^[A-Za-z0-9.-]+$/', $dom) !== 1) {
			return;
		}
		$rm = function (array $argv): void {
			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv($argv);
			}
		};
		$rm(array('rm', '-rf', '--', "{$sgbl->__path_customer_root}/{$cust}/__processed_stats/{$dom}"));
		$rm(array('rm', '-rf', '--', "{$sgbl->__path_httpd_root}/{$dom}"));
		$rm(array('rm', '-rf', '--', "{$sgbl->__path_kloxo_httpd_root}/awstats/dirdata/{$dom}"));
		$rm(array('rm', '-f', '--', "/etc/awstats/awstats.{$dom}.conf"));
		$rm(array('rm', '-rf', '--', "/var/lib/webalizer/{$dom}"));
		$rm(array('rm', '-f', '--', "/etc/webalizer/webalizer.{$dom}.conf"));

		// MR -- also delete docroot if only refer to 1 web
		// Quoted equality (security XX2).
		$where = function_exists('kloxo_sql_and_eq')
			? kloxo_sql_and_eq(array(
				'customer_name' => $this->customer_name,
				'docroot' => $this->docroot,
			))
			: ("customer_name = '" . str_replace("'", "''", (string) $this->customer_name)
				. "' AND docroot = '" . str_replace("'", "''", (string) $this->docroot) . "'");
		$c = db_get_count("web", $where);

		if ((int)$c === 1) {
			$doc = (string) $this->getFullDocRoot();
			if ($doc !== '' && !str_contains($doc, "\0") && !str_contains($doc, '..')) {
				$rm(array('rm', '-rf', '--', $doc));
			}
		}

		$rm(array('rm', '-f', '--', "/home/kloxo/httpd/default/{$dom}"));
	}

	// MR -- web__xxxlib call this function but no exists
	function ftpChangeOwner() {
	}

	function webChangeOwner()
	{
		global $sgbl;

		if (!lxfile_exists("{$this->getFullDocRoot()}")) {
			lxfile_cp_rec("{$sgbl->__path_customer_root}/{$this->__var_oldcustomer_name}/{$this->docroot}", $this->getFullDocRoot());
		}

		lxfile_unix_chown_rec($this->getFullDocRoot(), "{$this->username}:{$this->username}");

		lunlink("{$sgbl->__path_httpd_root}/{$this->nname}/httpdocs");
	}

	function getFullDocRoot()
	{
		global $sgbl;

		if (!$this->docroot) {
			$this->docroot = $this->nname;
		}

		$path = "{$sgbl->__path_customer_root}/{$this->customer_name}/{$this->docroot}";
		$path = expand_real_root($path);

		$related = $this->subdomainRelatedDocRoot($path);
		if ($related !== '') {
			return $related;
		}

		return $path;
	}

	/**
	 * Subdomain folders often sit inside the parent domain document root
	 * (the main-domain File Manager lists them). The stored docroot is the
	 * default sibling name, so the subdomain File Manager opened an empty
	 * or missing directory. Prefer the folder that already exists under
	 * the parent domain when the stored docroot is that default name.
	 */
	function subdomainRelatedDocRoot($storedPath)
	{
		global $sgbl;

		$storedPath = (string) $storedPath;
		$name = isset($this->nname) ? (string) $this->nname : '';
		$cust = isset($this->customer_name) ? (string) $this->customer_name : '';
		$doc = isset($this->docroot) ? trim((string) $this->docroot, '/') : '';
		if ($name === '' || $cust === '' || strpos($name, '.') === false) {
			return '';
		}
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $cust) !== 1
			|| preg_match('/^[A-Za-z0-9.-]+$/', $name) !== 1) {
			return '';
		}

		$parentName = '';
		$dtype = '';
		if (function_exists('db_get_value')) {
			try {
				$row = db_get_value('domain', $name, array('dtype', 'subdomain_parent'));
				if (is_array($row)) {
					$dtype = isset($row['dtype']) ? (string) $row['dtype'] : '';
					$parentName = isset($row['subdomain_parent']) ? (string) $row['subdomain_parent'] : '';
				}
			} catch (Throwable $e) {
				$dtype = '';
			}
		}
		if ($dtype !== '' && $dtype !== 'subdomain') {
			return '';
		}
		if ($parentName === '' || preg_match('/^[A-Za-z0-9.-]+$/', $parentName) !== 1) {
			$parentName = substr($name, strpos($name, '.') + 1);
		}
		if ($parentName === '' || $parentName === $name
			|| preg_match('/^[A-Za-z0-9.-]+$/', $parentName) !== 1) {
			return '';
		}
		if ($dtype !== 'subdomain') {
			$parentExists = false;
			if (function_exists('db_get_value')) {
				try {
					$parentDtype = db_get_value('domain', $parentName, 'dtype');
					$parentExists = is_string($parentDtype) && $parentDtype !== '';
				} catch (Throwable $e) {
					$parentExists = false;
				}
			}
			if (!$parentExists) {
				return '';
			}
		}

		$parentDoc = $parentName;
		if (function_exists('db_get_value')) {
			try {
				$got = db_get_value('web', $parentName, 'docroot');
				if (is_string($got) && $got !== '') {
					$parentDoc = trim($got, '/');
				}
			} catch (Throwable $e) {
				$parentDoc = $parentName;
			}
		}
		if ($parentDoc === '' || strpos($parentDoc, '..') !== false
			|| preg_match('#^[A-Za-z0-9._/-]+$#', $parentDoc) !== 1) {
			return '';
		}

		$home = '';
		if (is_object($sgbl) && isset($sgbl->__path_customer_root)) {
			$home = rtrim((string) $sgbl->__path_customer_root, '/') . '/' . $cust;
		}
		if ($home === '' || !self::pathIsDir($home)) {
			return '';
		}

		$label = $name;
		$dot = strpos($name, '.');
		if ($dot !== false) {
			$label = substr($name, 0, $dot);
		}
		$candidates = array($name);
		if ($label !== '' && $label !== $name) {
			$candidates[] = $label;
		}

		foreach ($candidates as $folder) {
			if (preg_match('/^[A-Za-z0-9.-]+$/', $folder) !== 1) {
				continue;
			}
			$nested = $home . '/' . $parentDoc . '/' . $folder;
			$picked = self::chooseSubdomainDocRoot($storedPath, $doc, $name, $nested, $home);
			if ($picked !== $storedPath) {
				return $picked;
			}
		}

		return '';
	}

	/**
	 * Use the nested folder when it exists and the stored docroot is the
	 * default subdomain name. A custom stored docroot stays in use.
	 */
	static function chooseSubdomainDocRoot($storedPath, $storedDocroot, $subName, $nestedPath, $customerHome)
	{
		$storedPath = (string) $storedPath;
		$storedDocroot = trim((string) $storedDocroot, '/');
		$subName = (string) $subName;
		$nestedPath = (string) $nestedPath;
		$customerHome = rtrim((string) $customerHome, '/');
		if ($nestedPath === '' || $customerHome === '' || !self::pathIsDir($nestedPath)) {
			return $storedPath;
		}

		$label = $subName;
		$dot = strpos($subName, '.');
		if ($dot !== false) {
			$label = substr($subName, 0, $dot);
		}
		$defaultish = ($storedDocroot === '' || $storedDocroot === $subName || $storedDocroot === $label);
		if (!$defaultish) {
			return $storedPath;
		}

		$realHome = realpath($customerHome);
		$realNested = realpath($nestedPath);
		if (is_string($realHome) && is_string($realNested)) {
			$prefix = $realHome . '/';
			if ($realNested !== $realHome && strpos($realNested, $prefix) !== 0) {
				return $storedPath;
			}
		} else {
			// The panel user may be unable to resolve a 750 home. The nested
			// path is built from validated names, so a prefix check is enough.
			if (strpos($nestedPath, '..') !== false || strpos($customerHome, '..') !== false) {
				return $storedPath;
			}
			$prefix = rtrim($customerHome, '/') . '/';
			if (strpos($nestedPath, $prefix) !== 0) {
				return $storedPath;
			}
		}

		return $nestedPath;
	}

	/**
	 * True when the directory exists for the panel process or for kloxo-backend.
	 * File Manager listing already goes through the backend as root.
	 */
	static function pathIsDir($path)
	{
		$path = (string) $path;
		if ($path === '' || strpos($path, '..') !== false) {
			return false;
		}
		if (@is_dir($path)) {
			return true;
		}
		if (!function_exists('rl_exec_get')) {
			return false;
		}
		try {
			$stat = rl_exec_get(null, 'localhost', array('coreFfile', 'getLxStat'),
				array('', $path, $path, null, false));
			if (!is_array($stat)) {
				return false;
			}
			$type = isset($stat['ttype']) ? (string) $stat['ttype'] : '';
			return $type === 'directory' || $type === 'dirlink';
		} catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * Client-relative folder of a subdomain when its files live inside the
	 * parent domain document root. Empty when the stored docroot should stay.
	 */
	static function relatedRelativeForSubdomain($customer, $subName)
	{
		global $sgbl;

		$customer = (string) $customer;
		$subName = (string) $subName;
		if ($customer === '' || $subName === '' || strpos($subName, '.') === false) {
			return '';
		}
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $customer) !== 1
			|| preg_match('/^[A-Za-z0-9.-]+$/', $subName) !== 1) {
			return '';
		}

		$doc = $subName;
		$owner = '';
		if (function_exists('db_get_value')) {
			try {
				$row = db_get_value('web', $subName, array('docroot', 'customer_name'));
				if (is_array($row)) {
					if (isset($row['docroot']) && is_string($row['docroot']) && $row['docroot'] !== '') {
						$doc = trim($row['docroot'], '/');
					}
					$owner = isset($row['customer_name']) ? (string) $row['customer_name'] : '';
				}
			} catch (Throwable $e) {
				return '';
			}
		}
		if ($owner !== '' && $owner !== $customer) {
			return '';
		}

		$home = '';
		if (is_object($sgbl) && isset($sgbl->__path_customer_root)) {
			$home = rtrim((string) $sgbl->__path_customer_root, '/') . '/' . $customer;
		}
		if ($home === '') {
			return '';
		}

		$web = new Web(null, 'localhost', $subName);
		$web->nname = $subName;
		$web->docroot = $doc;
		$web->customer_name = $customer;
		$stored = $home . '/' . $doc;
		$related = $web->subdomainRelatedDocRoot($stored);
		if ($related === '' || strpos($related, $home . '/') !== 0) {
			return '';
		}

		return substr($related, strlen($home) + 1);
	}

	/**
	 * Client File Manager path. A subdomain folder beside the account home
	 * opens the related folder inside the parent domain when that is where
	 * the files are.
	 */
	static function rewriteClientFilePath($customer, $name)
	{
		$name = trim((string) $name, '/');
		if ($name === '') {
			return '';
		}
		$parts = explode('/', $name);
		$first = $parts[0];
		$related = self::relatedRelativeForSubdomain($customer, $first);
		if ($related === '' || $related === $first) {
			return $name;
		}
		array_shift($parts);
		if ($parts === array()) {
			return $related;
		}

		return $related . '/' . implode('/', $parts);
	}

	/**
	 * Subdomain folder names that belong in the client File Manager root
	 * because the related folder exists inside the parent domain.
	 *
	 * @return list<string>
	 */
	static function subdomainFoldersForClient($customer)
	{
		$customer = (string) $customer;
		$out = array();
		if ($customer === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $customer) !== 1) {
			return $out;
		}
		if (!class_exists('Sqlite')) {
			return $out;
		}
		try {
			$sql = new Sqlite(null, 'domain');
			$rows = $sql->getRowsWhere("dtype = 'subdomain'", array('nname', 'parent_clname', 'subdomain_parent'));
		} catch (Throwable $e) {
			return $out;
		}
		if (!is_array($rows)) {
			return $out;
		}
		foreach ($rows as $row) {
			if (!is_array($row) || empty($row['nname'])) {
				continue;
			}
			$name = (string) $row['nname'];
			$parent = isset($row['parent_clname']) ? (string) $row['parent_clname'] : '';
			$owned = ($parent === 'client-' . $customer);
			if (!$owned && function_exists('db_get_value')) {
				try {
					$owner = db_get_value('web', $name, 'customer_name');
					$owned = is_string($owner) && $owner === $customer;
				} catch (Throwable $e) {
					$owned = false;
				}
			}
			if (!$owned) {
				continue;
			}
			if (self::relatedRelativeForSubdomain($customer, $name) !== '') {
				$out[] = $name;
			}
		}

		return $out;
	}

	function getParentFullDocRoot()
	{
		global $sgbl;

		if (!$this->docroot) {
			$parent = $this->nname;
		} else {
			$parent = $this->docroot;
			$pos = strpos($parent, '/');
			if ($pos > 0) {
				$parent = substr($parent, 0, $pos);
			}
		}

		$path = "{$sgbl->__path_customer_root}/{$this->customer_name}/{$parent}";
		$path = expand_real_root($path);

		return $path;
	}

	function getCustomerRoot()
	{
		global $sgbl;
		
		$path = "{$sgbl->__path_customer_root}/{$this->customer_name}";
		$path = expand_real_root($path);

		return $path;
	}

	function getDirprotectFromVirtualList($name)
	{
		$list = 'dirprotect_l';
		$this->initListIfUndef('dirprotect');

		if (isset($this->{$list}[$name])) {
			return $this->{$list}[$name];
		}

		$dirp = new dirprotect($this->__masterserver, $this->__readserver, $name);
		$dirp->status = 'nonexistant';
		$dirp->__parent_o = $this;

		return $dirp;
	}

	function do_backup()
	{
		global $sgbl;

		$name = $this->nname;
		$fullpath = "{$sgbl->__path_customer_root}/{$this->customer_name}/{$name}/";
		lxfile_mkdir($fullpath);
		$list = lscandir_without_dot_or_underscore($fullpath);

		return array($fullpath, $list);
	}

	function do_restore($docd)
	{
		global $sgbl;

		$name = $this->nname;
		$fullpath = "{$sgbl->__path_customer_root}/{$this->customer_name}/{$name}/";
		lxfile_mkdir($fullpath);

	//	lxshell_unzip_with_throw($fullpath, $docd);
		lxshell_unzip('__system__', $fullpath, $docd);
	}

	function makeDnsChanges($newserver)
	{
		$ip = getOneIPForServer($newserver);
		$dns = $this->getParentO()->getObject('dns');

		$dns->dns_record_a['a___base__']->param = $ip;
		$dns->setUpdateSubaction('subdomain');
		$dns->was();
		$var = "webpserver";
		$domain = $this->getParentO();
		$domain->$var = $newserver;
		$domain->setUpdateSubaction();
		$domain->write();
	}

	function createPhpInfo()
	{
		// PHPinfo is the in-panel page. New account homes stay without kloxoscript.
	}

	/**
	 * Hotlink Protection writes Apache .htaccess rewrite rules.
	 * Nginx does not read those files. The Domain Home tile is shown
	 * when the site server is Apache.
	 *
	 * @param mixed $server
	 */
	static function hotlinkOnApache($server = null): bool
	{
		$name = '';
		try {
			if (!class_exists('serverweb', false)) {
				$lib = dirname(__FILE__) . '/serverweblib.php';
				if (is_file($lib)) {
					include_once $lib;
				}
			}
			if (class_exists('serverweb', false)
				&& is_string(serverweb::$webDriverOverride)
				&& serverweb::$webDriverOverride !== '') {
				return serverweb::normalizeWebDriverName(serverweb::$webDriverOverride) === 'apache';
			}
			$srv = (is_string($server) && $server !== '' && $server !== 'pserver-localhost')
				? $server : 'localhost';
			global $gbl;
			if (is_object($gbl) && method_exists($gbl, 'getSyncClass')) {
				$got = $gbl->getSyncClass(null, $srv, 'web');
				if (is_string($got) && $got !== '') {
					$name = $got;
				}
			}
			if ($name === '' && class_exists('serverweb', false)
				&& is_callable(array('serverweb', 'readLocalSlaveWebDriver'))) {
				$name = (string) serverweb::readLocalSlaveWebDriver();
			}
			if (class_exists('serverweb', false)
				&& is_callable(array('serverweb', 'normalizeWebDriverName'))) {
				return serverweb::normalizeWebDriverName($name) === 'apache';
			}
		} catch (Throwable $e) {
		}
		$n = strtolower(trim($name));

		return $n === 'apache' || $n === 'apache2' || $n === 'httpd';
	}

	function refuseHotlinkOnNginx(): void
	{
		$server = (isset($this->syncserver) && is_string($this->syncserver))
			? $this->syncserver : 'localhost';
		if (!self::hotlinkOnApache($server)) {
			throw new lxException('Hotlink Protection is available when Web is Apache.', '');
		}
	}

	function update($subaction, $param)
	{
		if ($subaction === 'hotlink_protection') {
			$this->refuseHotlinkOnNginx();
		}

		return parent::update($subaction, $param);
	}

	function createDir()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$this->customer_name) {
			log_log("critical", "Lack customername for web: {$this->nname}");

			return;
		}

		$web_home = $sgbl->__path_httpd_root;
		$base_root = $sgbl->__path_httpd_root;

		$v_dir = "{$web_home}/{$this->nname}/conf";

		$user_home = $this->getFullDocRoot();

		$log_path = "{$web_home}/{$this->nname}/stats";
		$log_path1 = "{$log_path}/";

		$cust_log = "{$log_path1}/{$this->nname}-custom_log";
		$err_log = "{$log_path1}/{$this->nname}-error_log";

		// Modern aggregator path (kloxo-stats → stats.sqlite).
		$kloxoLog = '/var/log/kloxo/domains/' . $this->nname;
		if (!is_dir($kloxoLog)) {
			@mkdir($kloxoLog, 0750, true);
		}
		if (is_dir($kloxoLog)) {
			@chown($kloxoLog, 'www-data');
			@chgrp($kloxoLog, 'www-data');
		}
		$awstat_conf = "{$sgbl->__path_real_etc_root}/awstats/";
		$awstat_dirdata = "{$sgbl->__path_kloxo_httpd_root}/awstats/";

		if (!lxfile_exists("{$this->getCustomerRoot()}/public_html")) {
			lxfile_symlink($user_home, "{$this->getCustomerRoot()}/public_html");
		}

		$domname = $this->nname;

		lxfile_mkdir($user_home);
		lxfile_mkdir(rtrim((string) $user_home, '/') . '/cgi-bin');

		// Sort of hack.. Changes the domain.com/domain.com to domain.com/httpdocs.
		// Which is easier to remember. Slowly we need to change all the code from dom/dom to dom/httpdocs..
		// but for now, just create a symlink.

		lxfile_generic_chown("{$web_home}/{$this->nname}", "{$this->username}:apache");
		lxfile_generic_chmod("{$web_home}/{$this->nname}", "0755");

		lxfile_mkdir($v_dir);
		lxfile_mkdir($log_path);

		$parent_doc_root = $this->getParentFullDocRoot();

		if ($user_home != $parent_doc_root) {
			lxfile_generic_chown_rec($parent_doc_root, "{$this->username}:{$this->username}");
		} else {
			lxfile_generic_chown_rec($user_home, "{$this->username}:{$this->username}");
		}

	//	lxfile_generic_chown("{$sgbl->__path_customer_root}/{$this->customer_name}", "{$this->username}:apache");
	//	lxfile_generic_chmod("{$sgbl->__path_customer_root}/{$this->customer_name}", "751"); // change 750 to 751 because nginx-proxy
		lxfile_generic_chown($user_home, "{$this->username}:apache");
		lxfile_generic_chmod($user_home, "751");
		$cgiDir = rtrim((string) $user_home, '/') . '/cgi-bin';
		if (is_dir($cgiDir)) {
			lxfile_generic_chown($cgiDir, "{$this->username}:{$this->username}");
			lxfile_generic_chmod($cgiDir, "755");
		}
		lxfile_generic_chown($log_path1, "apache:apache");
		lxfile_generic_chmod($log_path1, "771"); // change 770 to 771 because nginx-proxy

		// MR -- why make symlink for website docroot?
		if (!lxfile_exists("{$web_home}/{$this->nname}/httpdocs")) {
		//	lxfile_mkdir("{$sgbl->__path_customer_root}/{$this->customer_name}/domain/{$this->nname}");
		//	lxfile_symlink($user_home, "{$sgbl->__path_customer_root}/{$this->customer_name}/domain/{$this->nname}/www");
			lxfile_symlink($user_home, "{$web_home}/{$this->nname}/httpdocs");
		//	lxfile_symlink("{$web_home}/{$this->nname}/httpdocs", "{$web_home}/{$this->nname}/{$this->nname}");
		}

		// MR -- must be running here!
	//	$this->getAndUnzipSkeleton($this->__var_skelmachine, $this->__var_skelfile, "{$user_home}/");
		$this->getAndUnzipSkeleton("{$user_home}/", $this->__var_skelfile, $this->__var_skelmachine);

		// argv fixphp (security DD4).
		if (file_exists("/etc/php-fpm/{$this->customer_name}.conf")) {
			if (is_string($domname) && preg_match('/^[A-Za-z0-9.-]+$/', $domname) === 1
				&& function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('sh', '/script/fixphp', "--domain={$domname}"));
			}
		} elseif (is_string($this->customer_name)
			&& preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', (string) $this->customer_name) === 1
			&& function_exists('kloxo_exec_argv')) {
			kloxo_exec_argv(array('sh', '/script/fixphp', "--client={$this->customer_name}"));
		}

	}

	static function createstatsConf($domname, $stats_name, $stats_password)
	{
		global $sgbl;

		$inp = getLinkCustomfile("{$sgbl->__path_program_root}/file/stats", "webalizer.model.conf");
		$outp = "{$sgbl->__path_real_etc_root}/webalizer/webalizer.{$domname}.conf";
		self::docreatestatsConf($inp, $outp, $domname, $stats_name, $stats_password);
		lxfile_mkdir("/var/lib/webalizer/{$domname}");
		lxfile_mkdir("{$sgbl->__path_httpd_root}/{$domname}/webstats/webalizer/");

		$inp = getLinkCustomfile("{$sgbl->__path_program_root}/file/stats", "awstats.model.conf");
		$outp = "{$sgbl->__path_real_etc_root}/awstats/awstats.{$domname}.conf";
		self::docreatestatsConf($inp, $outp, $domname, $stats_name, $stats_password);
	//	lxfile_cp("{$sgbl->__path_real_etc_root}/awstats/awstats.{$domname}.conf", "{$sgbl->__path_real_etc_root}/awstats/awstats.www.{$domname}.conf");
		lxfile_mkdir("/home/kloxo/httpd/awstats/dirdata/{$domname}");
	}

	static function docreatestatsConf($inp, $outp, $domain, $stats_name, $stats_password)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// MR -- the original code look like not work and then changed!

		$f = lfile_get_contents($inp);

		$f = str_replace("_lx_domain_name_", $domain, $f);

		$f = str_replace("_lx__path_httpd_root", $sgbl->__path_httpd_root, $f);

		$regexdom = str_replace('.', '\.', $domain);
		$regexdom .= "$";

		$f = str_replace("_lxregex_domain_name_", $regexdom, $f);

		$f = str_replace("_lx_authentic_user", $stats_name, $f);

		$f = str_replace("_lx_dns_lookup_", "1", $f);

		$st_pro = "0";

		if ($stats_password) {
			$st_pro = "1";
		}

		$f = str_replace("_lx_stats_protect", $st_pro, $f);

		lxfile_mkdir(dirname($outp));
		lfile_put_contents($outp, $f);
		lxfile_generic_chmod($outp, "0744");
	}

	function getShowInfo()
	{
		//return "Primary Ftp User: $this->ftpusername; Subdomains: {$this->used->subweb_a_num}";
	}

	function hasFileResource()
	{
		return true;
	}

	function createShowClist($subaction)
	{
		global $gbl, $sgbl, $login, $ghtml;
		$clist = null;

		if ($this->ttype === 'virtual') {
		}

		return $clist;
	}

	static function add($parent, $class, $param)
	{
		return $param;
	}

	function updatePhpInfo($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$gbl->__this_redirect = $ghtml->getFullUrl('a=show&sa=phpinfo');

		return null;
	}

	function phpInfoBinary()
	{
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpver.php';
		$want = isset($this->php_selected) ? (string) $this->php_selected : '';
		if ($want === '' || str_contains(strtolower($want), 'php used') || str_starts_with($want, '--')) {
			$want = KloxoPhpver::activeId();
		}
		$fallback = '';
		foreach (KloxoPhpver::installed() as $row) {
			$bin = isset($row['bin']) ? (string) $row['bin'] : '';
			if ($bin === '' || !is_executable($bin)) {
				continue;
			}
			if ($fallback === '') {
				$fallback = $bin;
			}
			if (($row['id'] ?? '') === $want) {
				return $bin;
			}
		}
		if ($fallback !== '') {
			return $fallback;
		}

		return (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY))
			? PHP_BINARY : '/usr/bin/php';
	}

	function phpInfoText()
	{
		$out = $this->runPhpInfoCommand(array($this->phpInfoBinary(), '-d', 'display_errors=0', '-i'));

		return $out !== '' ? $out : 'phpinfo produced no output.';
	}

	function phpInfoCgiBinary()
	{
		$cli = $this->phpInfoBinary();
		$cands = array();
		if (preg_match('/php(\d+\.\d+)$/', $cli, $m) === 1) {
			$cands[] = '/usr/bin/php-cgi' . $m[1];
			$cands[] = '/usr/lib/cgi-bin/php' . $m[1];
		}
		$dir = dirname($cli);
		$base = basename($cli);
		$cands[] = $dir . '/' . str_replace('php', 'php-cgi', $base);
		$cands[] = $dir . '/php-cgi';
		$cands[] = '/usr/bin/php-cgi';
		$seen = array();
		foreach ($cands as $bin) {
			if ($bin === '' || isset($seen[$bin])) {
				continue;
			}
			$seen[$bin] = true;
			if (is_executable($bin)) {
				return $bin;
			}
		}

		return '';
	}

	function phpInfoHtml()
	{
		$cgi = $this->phpInfoCgiBinary();
		if ($cgi !== '') {
			$raw = $this->runPhpInfoCommand(array($cgi, '-d', 'display_errors=0', '-i'));
			$frag = self::phpInfoCgiToFragment($raw);
			if ($frag !== '') {
				return $frag;
			}
		}

		return self::phpInfoTextToHtml($this->phpInfoText());
	}

	function runPhpInfoCommand($argv)
	{
		if (!is_array($argv) || $argv === array()) {
			return '';
		}
		$bin = (string) ($argv[0] ?? '');
		if ($bin === '' || !is_executable($bin)) {
			return '';
		}
		$p = @proc_open(
			$argv,
			array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
			$pipes
		);
		if (!is_resource($p)) {
			return '';
		}
		$out = stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		if (isset($pipes[2]) && is_resource($pipes[2])) {
			stream_get_contents($pipes[2]);
			fclose($pipes[2]);
		}
		proc_close($p);

		return is_string($out) ? $out : '';
	}

	/** PHP 8 phpinfo() stylesheet, scoped so it does not restyle the panel. */
	static function phpInfoNativeCss()
	{
		return '.kloxo-phpinfo{background-color:#fff;color:#222;font-family:sans-serif}'
			. '.kloxo-phpinfo pre{margin:0;font-family:monospace}'
			. '.kloxo-phpinfo a:link{color:#009;text-decoration:none;background-color:#fff}'
			. '.kloxo-phpinfo a:hover{text-decoration:underline}'
			. '.kloxo-phpinfo table{border-collapse:collapse;border:0;width:934px;box-shadow:1px 2px 3px #ccc}'
			. '.kloxo-phpinfo .center{text-align:center}'
			. '.kloxo-phpinfo .center table{margin:1em auto;text-align:left}'
			. '.kloxo-phpinfo .center th{text-align:center !important}'
			. '.kloxo-phpinfo td,.kloxo-phpinfo th{border:1px solid #666;font-size:75%;vertical-align:baseline;padding:4px 5px}'
			. '.kloxo-phpinfo h1{font-size:150%}'
			. '.kloxo-phpinfo h2{font-size:125%}'
			. '.kloxo-phpinfo .p{text-align:left}'
			. '.kloxo-phpinfo .e{background-color:#ccf;width:300px;font-weight:bold}'
			. '.kloxo-phpinfo .h{background-color:#99c;font-weight:bold}'
			. '.kloxo-phpinfo .v{background-color:#ddd;overflow-x:auto;word-wrap:break-word;white-space:normal}'
			. '.kloxo-phpinfo .v i{color:#999}'
			. '.kloxo-phpinfo img{float:right;border:0}'
			. '.kloxo-phpinfo hr{width:934px;background-color:#ccc;border:0;height:1px}';
	}

	static function phpInfoCgiToFragment($html)
	{
		$raw = is_string($html) ? $html : '';
		if ($raw === '' || (stripos($raw, '<table') === false && stripos($raw, '<body') === false)) {
			return '';
		}
		$body = $raw;
		if (preg_match('/<body\b[^>]*>(.*)<\/body>/is', $raw, $bm) === 1) {
			$body = $bm[1];
		}
		$body = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', (string) $body);
		$body = preg_replace('/<iframe\b[^>]*>.*?<\/iframe>/is', '', (string) $body);
		$body = preg_replace('/on\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', (string) $body);
		if (stripos($body, '<table') === false) {
			return '';
		}

		return '<div class="kloxo-phpinfo"><div class="center">' . $body . '</div></div>';
	}

	static function phpInfoIsContinuation($line)
	{
		$t = ltrim((string) $line, " \t,");
		if ($t === '') {
			return false;
		}

		return str_starts_with($t, '/')
			|| str_starts_with($t, "'")
			|| str_starts_with($t, '"')
			|| str_starts_with($t, '--')
			|| str_contains($t, '.ini');
	}

	static function phpInfoJoinValue($existing, $more)
	{
		$existing = rtrim((string) $existing);
		$more = ltrim((string) $more, " \t,");
		if ($more === '') {
			return $existing;
		}
		if ($existing === '') {
			return $more;
		}
		$joined = (str_contains($existing, '.ini') || str_contains($more, '.ini'))
			? ($existing . ', ' . $more)
			: (rtrim($existing, ',') . ' ' . $more);
		if (!str_contains($joined, '.ini')) {
			return $joined;
		}
		$bits = preg_split('/\s*,\s*/', $joined);
		$bits = is_array($bits) ? $bits : array();
		$out = array();
		foreach ($bits as $b) {
			$b = trim((string) $b);
			if ($b !== '') {
				$out[] = $b;
			}
		}

		return implode(', ', $out);
	}

	static function phpInfoTextToHtml($text)
	{
		$lines = preg_split("/\r\n|\n|\r/", is_string($text) ? $text : '');
		if (!is_array($lines)) {
			$lines = array();
		}
		$esc = static function ($s) {
			return htmlspecialchars((string) $s, ENT_QUOTES);
		};
		$out = array('<div class="kloxo-phpinfo"><div class="center">');
		$inTable = false;
		$titleDone = false;
		$pendingKey = null;
		$pendingVals = array();
		$close = static function () use (&$inTable, &$out): void {
			if ($inTable) {
				$out[] = '</table>';
				$inTable = false;
			}
		};
		$open = static function () use (&$inTable, &$out): void {
			if (!$inTable) {
				$out[] = '<table>';
				$inTable = true;
			}
		};
		$flush = static function () use (&$pendingKey, &$pendingVals, $open, $esc, &$out): void {
			if ($pendingKey === null) {
				return;
			}
			$open();
			$out[] = '<tr><td class="e">' . $esc($pendingKey) . '</td>';
			foreach ($pendingVals as $v) {
				$out[] = '<td class="v">' . $esc($v) . '</td>';
			}
			$out[] = '</tr>';
			$pendingKey = null;
			$pendingVals = array();
		};
		foreach ($lines as $line) {
			$trim = trim(rtrim((string) $line, "\r"));
			if ($trim === '' || $trim === 'phpinfo()') {
				continue;
			}
			if (!str_contains($trim, '=>')) {
				if ($pendingKey !== null && self::phpInfoIsContinuation($trim)) {
					$last = count($pendingVals) - 1;
					if ($last >= 0) {
						$pendingVals[$last] = self::phpInfoJoinValue($pendingVals[$last], $trim);
					}
					continue;
				}
				$flush();
				$close();
				$out[] = '<h2>' . $esc($trim) . '</h2>';
				continue;
			}
			$flush();
			$parts = array_map('trim', explode('=>', $trim, 3));
			if (!$titleDone && count($parts) === 2 && strcasecmp($parts[0], 'PHP Version') === 0) {
				$out[] = '<h1 class="p">PHP Version ' . $esc($parts[1]) . '</h1>';
				$titleDone = true;
				continue;
			}
			if (count($parts) >= 2 && strcasecmp($parts[0], 'Directive') === 0
				&& strcasecmp($parts[1], 'Local Value') === 0) {
				$open();
				$out[] = '<tr class="h"><th>Directive</th><th>Local Value</th>'
					. (isset($parts[2]) ? '<th>Master Value</th>' : '') . '</tr>';
				continue;
			}
			$pendingKey = $parts[0];
			$pendingVals = array_slice($parts, 1);
		}
		$flush();
		$close();
		$out[] = '</div></div>';

		return implode('', $out);
	}

	function showRawPrint($subaction = null)
	{
		if ($subaction === 'phpinfo') {
			$html = $this->phpInfoHtml();
			echo '<style type="text/css">' . self::phpInfoNativeCss() . '</style>';
			echo $html;

			return;
		}
		if ($subaction === 'stats') {
			$this->printVisitorStats();

			return;
		}
		if ($subaction === 'clickinstall') {
			$this->printAppsPage();

			return;
		}
	}

	/** Apps install page for this domain. */
	function printAppsPage()
	{
		global $login, $ghtml;

		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_apps_ui.php';

		$dom = null;
		try {
			$dom = $this->getParentO();
		} catch (Throwable $e) {
			$dom = null;
		}
		$domain = (isset($this->nname) && is_string($this->nname)) ? $this->nname : '';
		$user = '';
		if (is_object($dom)) {
			if (isset($dom->nname) && is_string($dom->nname) && $dom->nname !== '') {
				$domain = $dom->nname;
			}
			try {
				$user = (string) $dom->getParentName();
			} catch (Throwable $e) {
				$user = '';
			}
		}
		if ($domain === '') {
			echo '<div class="kloxo-apps"><p class="kloxo-apps-empty">Apps is unavailable: this site has no name.</p></div>';

			return;
		}
		$email = '';
		if (is_object($login) && isset($login->contactemail) && is_string($login->contactemail)) {
			$email = $login->contactemail;
		}
		$token = function_exists('getCSRFToken') ? getCSRFToken() : '';
		$open = '';
		if (isset($_GET['app']) && is_string($_GET['app']) && preg_match('/^[a-z][a-z0-9-]{1,30}$/', $_GET['app']) === 1) {
			$open = $_GET['app'];
		}
		$home = '';
		if (is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
			try {
				$full = $ghtml->getFullUrl('goback=1&a=show');
				if (is_string($full) && $full !== '') {
					$home = $full;
				}
			} catch (Throwable $e) {
				$home = '';
			}
		}
		$account = '';
		if (is_object($login) && isset($login->nname) && is_string($login->nname)) {
			$account = $login->nname;
		}
		try {
			echo KloxoAppsUi::render(array(
				'domain' => $domain,
				'unix_user' => $user,
				'owner' => $user,
				'account' => $account,
				'email' => $email,
				'token' => $token,
				'endpoint' => '/theme/lbin/click-install.php',
				'open' => $open,
				'home' => $home,
			));
		} catch (Throwable $e) {
			echo '<div class="kloxo-apps"><p class="kloxo-apps-empty">Apps is unavailable: '
				. htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
				. '</p></div>';
		}
	}

	/**
	 * Modern in-panel visitor dashboard (stats.sqlite). Replaces the old
	 * external Awstats / stats.domain hop for day-to-day use.
	 */
	function printVisitorStats()
	{
		global $ghtml;

		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_stats.php';
		include_once dirname(__DIR__, 2) . '/lib/php/storage/bootstrap.php';

		$domain = (isset($this->nname) && is_string($this->nname)) ? $this->nname : '';
		$days = 30;
		if (is_object($ghtml) && isset($ghtml->__http_vars['frm_stats_days'])) {
			$days = (int) $ghtml->__http_vars['frm_stats_days'];
		} elseif (isset($_GET['frm_stats_days'])) {
			$days = (int) $_GET['frm_stats_days'];
		}
		$days = max(1, min(366, $days));

		$base = '';
		if (is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
			$got = $ghtml->getFullUrl('a=show&sa=stats');
			if (is_string($got) && $got !== '') {
				$base = $got;
			}
		}
		try {
			$data = KloxoStats::dashboard($domain, $days);
			echo KloxoStats::renderHtml($data, $base);
		} catch (Throwable $e) {
			echo '<div class="kloxo-stats"><p class="kloxo-stats-empty">Stats unavailable: '
				. htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
				. '</p></div>';
		}
	}

	static function createSession($ar)
	{
		$tsess['name'] = $ar['session'];
		$tsess['ip_address'] = $ar['ip_address'];
		lfile_put_serialize("/home/kloxo/httpd/script/sess_{$tsess['name']}", $tsess);
	}

	function getSelfList()
	{
		try {
			$list = parent::getSelfList();
			if (is_array($list) && $list !== array()) {
				$out = array();
				foreach ($list as $k => $w) {
					if (is_object($w)) {
						$n = (isset($w->nname) && is_string($w->nname) && $w->nname !== '')
							? $w->nname : (string)$k;
						$out[$n] = $w;
					}
				}
				if ($out !== array()) {
					return $out;
				}
			}
		} catch (Throwable $e) {
			log_log("error", "web getSelfList parent: " . $e->getMessage());
		}

		return self::domainWebSwitchList($this);
	}

	static function domainWebSwitchList($current = null)
	{
		global $gbl, $login;

		$out = array();
		$holder = null;
		if (isset($gbl->__self_list_parent) && is_object($gbl->__self_list_parent)) {
			$holder = $gbl->__self_list_parent;
		}
		if (!is_object($holder) && is_object($current) && method_exists($current, 'getParentO')) {
			try {
				$domain = $current->getParentO();
				if (is_object($domain) && method_exists($domain, 'getParentO')) {
					try {
						$holder = $domain->getParentO();
					} catch (Throwable $e) {
						$holder = null;
					}
				}
				if (!is_object($holder)) {
					$holder = $domain;
				}
			} catch (Throwable $e) {
				$holder = null;
			}
		}
		if (!is_object($holder) && is_object($login) && method_exists($login, 'getList')) {
			$holder = $login;
		}
		if (is_object($holder) && method_exists($holder, 'getList')) {
			try {
				$domains = $holder->getList('domain');
				if (is_array($domains)) {
					foreach ($domains as $k => $dom) {
						if (!is_object($dom)) {
							continue;
						}
						$w = null;
						try {
							if (method_exists($dom, 'getObject')) {
								$w = $dom->getObject('web');
							}
						} catch (Throwable $e) {
							$w = null;
						}
						if (!is_object($w) && isset($dom->nname) && is_string($dom->nname)
							&& $dom->nname !== '') {
							$w = new Web(null, isset($dom->syncserver) ? $dom->syncserver : null, $dom->nname);
							$w->nname = $dom->nname;
						}
						if (is_object($w)) {
							$n = (isset($w->nname) && is_string($w->nname) && $w->nname !== '')
								? $w->nname : (string)$k;
							$out[$n] = $w;
						}
					}
				}
			} catch (Throwable $e) {
			}
		}
		if ($out === array() && is_object($current) && isset($current->nname)
			&& is_string($current->nname) && $current->nname !== '') {
			$out[$current->nname] = $current;
		}

		return $out !== array() ? $out : null;
	}

	function createShowPropertyList(&$alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

	//	$alist['property'][] = 'a=show';
	//	$alist['property'][] = "goback=1&o=mmail&a=list&c=mailaccount";
	//	$alist['property'][] = 'goback=1&a=show&sa=config';

		switch ($ghtml->frm_subaction) {
			case 'phpinfo':
				$alist['property'][] = "a=show&sa=phpinfo";
				break;
			case 'stats':
				$alist['property'][] = "a=show&sa=stats";
				break;
			case 'clickinstall':
				$alist['property'][] = "a=show&sa=clickinstall";
				break;
			case 'statsconfig':
				$alist['property'][] = "a=updateform&sa=statsconfig";
				break;
			case 'run_stats':
				$alist['property'][] = "a=updateform&sa=run_stats";
				break;
			case 'hotlink_protection':
				if (self::hotlinkOnApache(isset($this->syncserver) ? $this->syncserver : null)) {
					$alist['property'][] = "a=updateform&sa=hotlink_protection";
				}
				break;
			case 'blockip':
				$alist['property'][] = "a=updateform&sa=blockip";
				break;
		/*
			// MR -- merge to 'web_basics'
			case 'docroot':
				$alist['property'][] = "a=updateform&sa=docroot";
				break;
			case 'configure_misc':
				$alist['property'][] = "a=updateform&sa=configure_misc";
				break;
			case 'dirindex':
				$alist['property'][] = "a=updateform&sa=dirindex";
				break;
		*/
		/*
			case 'custom_error':
				$alist['property'][] = "a=updateform&sa=custom_error";
				break;
			case 'webselector':
				$alist['property'][] = "a=updateform&sa=webselector";
				break;
		*/
			case 'webfeatures':
				$alist['property'][] = "a=updateform&sa=webfeatures";
				break;
			case 'webbasics':
				$alist['property'][] = "a=updateform&sa=webbasics";
				break;
		}

		return $alist;
	}

	static function removeOtherDriver()
	{
		// MR -- and then make a simple
	//	removeOtherDrivers($class = 'web', $nolog = true);
	}

	static function switchProgramPre($old, $new)
	{
		// issue #589 - Change httpd config structure

		// MR -- and then make a simple
		exec_class_method("web__{$old}", "uninstallMe");
		exec_class_method("web__{$new}", "installMe");
	}

	static function switchProgramPost($old, $new)
	{
	//	lxshell_return("lxphp.exe", "../bin/fix/fixweb.php");
		createRestartFile("restart-web");
	}

	function createShowAlist(&$alist, $subaction = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		return $alist;
	}

	static function get_full_alist()
	{
		$alist['__title_class_web'] = '__title_class_web';

	//	$alist[] = "a=list&c=webindexdir_a";

		$alist[] = "a=list&c=dirprotect";
		$alist[] = "a=show&l[class]=ffile&l[nname]=/";
		$alist[] = "a=list&c=ftpuser";
		$alist[] = 'a=list&c=ftpsession';

	//	$this->getSwitchServerUrl($alist);

	//	$alist[] = "a=updateForm&sa=ipaddress";

	//	$alist['__title_script'] = 'script';
		$alist[] = "a=show&sa=phpinfo";

	//	$alist[] = "a=show&o=phpini";
	//	$alist[] = "a=updateform&sa=lighty_rewrite";
		$alist[] = "a=list&c=component";

		$alist[] = "a=updateform&sa=permalink";

	//	$alist[] = "a=show&k[class]=all_easyinstaller&k[nname]=easyinstaller";

	/*
		$alist['action'][] = "a=update&sa=backup";
		$alist['action'][] = "a=updateform&sa=restore";
	*/

		$alist[] = "a=updateform&sa=webbasics";

	//	$alist[] = "a=updateform&sa=webselector";
		$alist[] = "a=updateform&sa=webfeatures";

		return $alist;
	}

	function createGraphList()
	{
		$alist[] = "a=graph&sa=webtraffic";

		return $alist;
	}

	function isDomainVirtual()
	{
		return ($this->ttype === 'virtual');
	}

	function preSync()
	{
		//Syncing uuser before everything else. If uuser is not there, everythign else will get fucked up...
		if ($this->isDomainVirtual() && ($this->dbaction === 'add' || $this->dbaction === 'syncadd')) {
			//$this->getObject('uuser')->was();
		}
	}

	function isQuotaVariableSpecific($var)
	{
		global $gbl, $sgbl, $login, $ghtml;
	/*
		 if ($var === 'frontpage_flag') {
			 $v = db_get_value("pserver", $this->syncserver, "osversion");

			 if (csa($v, " 5")) { return false; }

			 $driverapp = $gbl->getSyncClass(null, $this->syncserver, 'web');

			 if ($driverapp === 'lighttpd') { return false; }
		 }

		 return true;
	 */
	}

	function updatepermalink($param)
	{
	/*
		// MR -- for future (permalink for lighttpd and nginx)

		if (isset($param['lighty_pretty_app_f'])) {
			$name = $param['lighty_pretty_app_f'];
			$path = $param['lighty_pretty_path_f'];
			$web = 'lighttpd';
		} elseif (isset($param['nginx_pretty_app_f'])) {
			$name = $param['nginx_pretty_app_f'];
			$path = $param['nginx_pretty_path_f'];
			$web = 'nginx';
		}

		$list = lfile("../file/prettyurl/{$name}.{$web}");
	*/
		$name = $param['lighty_pretty_app_f'];
		$path = $param['lighty_pretty_path_f'];

		$list = lfile_trim("../file/prettyurl/{$name}");
	
		$list[0] = trimSpaces($list[0]);
		list($t, $type, $typen) = explode(" ", $list[0]);

		array_shift($list);

		if ($type === '404' || $typen === '404') {
			$this->customerror_b->url_404 = str_replace("<%lxpath%>", $path, $list[0]);
			array_shift($list);
		}

		if ($type === 'rewrite' || $typen === 'rewrite') {
			$string = implode("\n", $list);
			$string = str_replace("\n\n", "\n", $string);
			$this->text_lighty_rewrite = str_replace("<%lxpath%>", $path, $string);
		}

		return $param;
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

	function updateExtra_Tag($param)
	{
		if_not_admin_complain_and_exit();

		if (isset($param['extra_tag_file'])) {
			$param['text_extra_tag'] = lfile_get_contents($param['extra_tag_file']);
		}

		return $param;
	}

	function updateDirindex($param)
	{
	//	$param['indexfile_list'] = lxclass::fixListVariable($param['indexfile_list']);
		$param['indexfile_list'] = lxclass::fixListVariable(explode(" ", $param['indexfile_list']));

		return $param;
	}

	function isWebVirtual()
	{
		return ($this->ttype === 'virtual');
	}

	function updateSesubmit($param)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		callInBackground("se_submit", array($login->contactemail, $this->nname, $param['email']));
		
		throw new lxException($login->getThrow("se_submit_running_background"), '', $this->nname);
	}

	function updateDocroot($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$param['docroot'] = trim($param['docroot']);

		validate_docroot($param['docroot']);

		return $param;
	}

	function updateWebbasics($param)
	{
		// MR -- dirindex
		$param['indexfile_list'] = lxclass::fixListVariable(explode(" ", $param['indexfile_list']));

		// MR -- docroot
		$param['docroot'] = trim($param['docroot']);
		validate_docroot($param['docroot']);
		$this->docroot = $param['docroot'];

		// MR -- configure_misc
		$this->force_www_redirect = $param['force_www_redirect'];
		$this->force_https_redirect = $param['force_https_redirect'];
	/*
		$this->webmisc_b->execcgi = $param['webmisc_b-execcgi'];
		$this->webmisc_b->disable_openbasedir = $param['webmisc_b-disable_openbasedir'];
	*/
	
		return $param;
	}

//	function updateWebselector($param)
	function updateWebfeatures($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->web_selected = $param['web_selected'];
		$this->php_selected = $param['php_selected'];

		if ($param['time_out'] === '0') { $param['time_out'] = self::geTimeoutDefault(); }
		$this->time_out = $param['time_out'];

		if ($param['microcache_time'] === '0') { $param['microcache_time'] = self::getMicrocacheTimeDefault(); }
		$this->microcache_time = $param['microcache_time'];
		$this->microcache_insert_into = $param['microcache_insert_into'];

		$this->general_header = $param['general_header'];
		$this->https_header = $param['https_header'];

		if ($param['static_files_expire'] === '0') { $param['static_files_expire'] = self::getStaticFilesExpireDefault(); }
		$this->static_files_expire = $param['static_files_expire'];

		return $param;
	}

	function postUpdate()
	{
		// Write first so the chosen PHP Selected is stored even if the
		// later sync is slow. Do not run /script/fixweb here: it prints to
		// the HTTP response and waits on php-fpm/nginx, which left the
		// simplicity page as only the background image. login->was() already
		// runs createConfFile for this domain.
		$this->write();
		createRestartFile('restart-web');
		// Refresh this client's crontab so subdomain/domain jobs pin bare
		// `php` to the Web Features PHP Selected just saved.
		if (class_exists('Cron', false) || is_file(dirname(__DIR__) . '/pserver/cronlib.php')) {
			if (!class_exists('Cron', false)) {
				include_once dirname(__DIR__) . '/pserver/cronlib.php';
			}
			if (class_exists('Cron', false)) {
				Cron::rewriteCrontabForParent($this);
			}
		}
	}

	function updateform($subaction, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$driverapp = $gbl->getSyncClass(null, $this->__readserver, 'web');

		if ($subaction === 'stats_protect') {
			throw new lxException('This page has been removed.', '');
		}

		if ($subaction === 'hotlink_protection') {
			$this->refuseHotlinkOnNginx();
		}

		switch ($subaction) {
			case "phpinfo":
				$gbl->__this_redirect = $ghtml->getFullUrl('a=show&sa=phpinfo');
				$vlist['__v_button'] = array();

				return $vlist;

			case "run_stats":
				$vlist['confirm_f'] = array('M', "");
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "sesubmit":
				include "./sesubmit/engines.php";
				$selist = array_keys($enginelist);
				$selist = implode("\n", $selist);
				$selist = "\n$selist";

				$vlist['nname'] = array('M', $this->nname);
				$vlist['email'] = null;
				$vlist['selist'] = array('M', $selist);

				return $vlist;

			case "docroot":
			//	$vlist['docroot'] = null;
				$vlist['docroot'] = array('m', array('pretext' => "/home/{$this->getParentO()->getParentO()->nname}/"));;

				return $vlist;

			case "blockip":
				$vlist['text_blockip'] = null;
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "fcgi_config":
				$vlist['fcgi_children'] = null;
				$vlist['__v_updateall_button'] = array();
				return $vlist;

			case "statsconfig":
				$vlist['remove_processed_stats'] = null;
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "hotlink_protection":
				$vlist['hotlink_flag'] = null;
				$vlist['text_hotlink_allowed'] = array("t", null);
				$vlist['hotlink_redirect'] = array("L", "/");
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "permalink":
				$list = lscandir_without_dot_or_underscore("../file/prettyurl/");
				$vlist['lighty_pretty_app_f'] = array('s', $list);
				$vlist['lighty_pretty_path_f'] = null;

				return $vlist;

			case "lighty_rewrite":
				$vlist['text_lighty_rewrite'] = null;
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "cron_mailto":
				$vlist['cron_mailto'] = null;

				return $vlist;

			case "configure_misc":
				$vlist['force_www_redirect'] = null;
				$vlist['force_https_redirect'] = null;

				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "dirindex":
				$vlist['webmisc_b-dirindex'] = null;

				if (!$this->indexfile_list) {
				//	$this->indexfile_list = get_web_index_list();
				}

				if (isset($this->indexfile_list)) {
					$index = $this->indexfile_list;
				} else {
					$index = self::getIndexOrderDefault();
				}

			//	$vlist['indexfile_list'] = array('U', $index);
				$vlist['indexfile_list'] = array('t', implode(" ", $index));

				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "extra_tag":
				$vlist['text_extra_tag'] = null;

				return $vlist;

			case "custom_error":
			//	if ($driverapp !== 'lighttpd') {
					$vlist['customerror_b_s_url_400'] = array("L", "/");
					$vlist['customerror_b_s_url_401'] = array("L", "/");
					$vlist['customerror_b_s_url_403'] = array("L", "/");
					$vlist['customerror_b_s_url_404'] = array("L", "/");
					$vlist['customerror_b_s_url_500'] = array("L", "/");
					$vlist['customerror_b_s_url_501'] = array("L", "/");
					$vlist['customerror_b_s_url_502'] = array("L", "/");
					$vlist['customerror_b_s_url_503'] = array("L", "/");
					$vlist['customerror_b_s_url_504'] = array("L", "/");
			//	}

			//	$vlist['customerror_b_s_url_404'] = array("L", "/");
				$vlist['__v_updateall_button'] = array();

				return $vlist;

			case "ssl_upload":
				$vlist['ssl_key_file_f'] = null;
				$vlist['ssl_crt_file_f'] = null;

				return $vlist;

			case "ipaddress":
				if ($this->getParentO()->isLogin()) {
					$vlist['ipaddress'] = array('M', $this->ipaddress);
					return $vlist;
				}

				//Just parent is domain.. The client is above that...
				$parent = $this->getParentO()->getParentO();
				$iplist = $parent->getIpaddress(array($this->syncserver));

				if (!$iplist) {
					//dprintr($parent->__parent_o);
					$iplist = getAllIpaddress();

				}

				$vlist['ipaddress'] = array('s', $iplist);

				return $vlist;

			case "webbasics":
				// MR -- docroot
			//	$vlist['docroot'] = null;
				$vlist['docroot'] = array('m', array('pretext' => "/home/{$this->getParentO()->getParentO()->nname}/"));;

				// MR -- dirindex
				$vlist['webmisc_b-dirindex'] = null;

				if (!$this->indexfile_list) {
				//	$this->indexfile_list = get_web_index_list();
				}

				if (isset($this->indexfile_list)) {
					$index = $this->indexfile_list;
				} else {
					$index = self::getIndexOrderDefault();
				}

			//	$vlist['indexfile_list'] = array('U', $index);
				$vlist['indexfile_list'] = array('t', implode(" ", $index));

				// MR -- configure_misc
				$vlist['force_www_redirect'] = null;
				$vlist['force_https_redirect'] = null;

				$vlist['__v_updateall_button'] = array();

				return $vlist;

		//	case "webselector":
			case "webfeatures":
				$phptype = db_get_value('serverweb', "pserver-{$this->syncserver}", 'php_type');

				if (strpos($driverapp, 'proxy') !== false) {
					$a = array('front-end', 'back-end');

					$vlist['web_selected'] = array("s", $a);
					$this->setDefaultValue('web_selected', $a[1]);
				} else {
					$s = ($this->web_selected) ? $this->web_selected : 'back-end';

					$x['web_selected'] = "--None-- (use '{$driverapp}' but default as '{$s}' in proxy)";
					$this->convertToUnmodifiable($x);
					$vlist['web_selected'] = $x['web_selected'];
				}

				$l = self::getPhpSelectedList();

				if (($driverapp === 'apache') || ((strpos($driverapp, 'proxy') !== false) && ($this->web_selected === 'back-end'))) {
					if ((strpos($phptype, 'php-fpm') !== false) || (strpos($phptype, 'proxy_fcgi') !== false)) {
						if (count($l) === 1) {
							$y['php_selected'] = $l[0];
							$this->convertToUnmodifiable($y);
							$vlist['php_selected'] = $y['php_selected'];
						} else {
							$vlist['php_selected'] = array("s", $l);
							$this->setDefaultValue('php_selected', $l[0]);
						}
					} else {
						$y['php_selected'] = $l[0];
						$this->convertToUnmodifiable($y);
						$vlist['php_selected'] = $y['php_selected'];
					}
				} else {
					if (count($l) === 1) {
						$y['php_selected'] = $l[0];
						$this->convertToUnmodifiable($y);
						$vlist['php_selected'] = $y['php_selected'];
					} else {
						$vlist['php_selected'] = array("s", $l);
						$this->setDefaultValue('php_selected', $l[0]);
					}
				}

				$vlist['general_header'] = null;
				$this->setDefaultValue('general_header', self::getGeneralHeaderDefault());
				$vlist['https_header'] = null;
				$this->setDefaultValue('https_header', self::getHttpsHeaderDefault());

				$vlist['static_files_expire'] = null;
				$this->setDefaultValue('static_files_expire', self::getStaticFilesExpireDefault());

				$vlist['time_out'] = null;
				$this->setDefaultValue('time_out', '300');

				$vlist['microcache_time'] = null;
				$this->setDefaultValue('microcache_time', self::getMicrocacheTimeDefault());
//				$vlist['microcache_insert_into'] = null;
				$vlist['microcache_insert_into'] = array('m', array('pretext' => "{$this->getFullDocRoot()}"));;
				$this->setDefaultValue('microcache_insert_into', self::getMicrocacheInsertIntoDefault());

				$vlist['__v_updateall_button'] = array();

				return $vlist;
		}

		// MR -- this is for what?
	//	return parent::updateform($subaction, $param);
	}

	static function getPhpSelectedList()
	{
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpver.php';
		$active = KloxoPhpver::activeId();
		$t = "--PHP Used-- (use '{$active}')";

		$p = KloxoPhpver::fpmIds();
		if (file_exists('../etc/flag/enablemultiplephp.flg') || count($p) > 1) {
			$l = array_merge(array($t), $p);
		} else {
			$l = array($t);
		}

		return $l;
	}

	static function getSelectList($parent, $var)
	{
		global $gbl, $sgbl, $login, $ghtml;

		switch ($var) {
			case "ipaddress":
				$iplist = $parent->getIpaddress(array($param['web_s_syncserver']));
				if (!$iplist) {
				//	dprintr($parent->__parent_o);
					throw new lxException($login->getThrow("no_ip_pool_in_parent"), '', $parent->nname);
				}

				return lx_array_keys($iplist);
		}
	}

	// MR change  input format
//	function getAndUnzipSkeleton($ip, $filepass, $dir)
	function getAndUnzipSkeleton($dir, $filepass = null, $ip = null)
	{
		global $sgbl;

		$oldir = getcwd();
		// File may be a variable path.
		//	dprintr($filepass);

		if (file_exists("{$dir}/skeleton.zip")) {
			lxfile_rm("{$dir}/skeleton.zip");
		}

		if (!file_exists("{$dir}/index.html")) {
			if ($filepass !== null) {
				$file = $filepass['file'];
			} else {
				$file = "skeleton.zip";

				if (file_exists("/home/{$this->username}/skeleton.zip")) {
					lxfile_cp("/home/{$this->username}/skeleton.zip", "{$dir}/{$file}");
				} else {
					lxfile_cp("{$sgbl->__path_program_root}/file/skeleton.zip", "{$dir}/{$file}");
				}
			}

			if ($ip !== null) {
				// The thing is this needs to be executed even on secondary master and then the primary master would be down.
				// So if we cannot connect back, we just continue. Skeleton is not an important thing.
				try {
					getFromFileserv($ip, $filepass, "{$dir}/{$file}");
				} catch (exception $e) {
					return;
				}
			}

			lxfile_generic_chown("{$dir}/{$file}", $this->username);

			lxshell_unzip($this->username, $dir, "{$dir}/{$file}");

			lunlink("{$dir}/{$file}");

			$this->replaceVariables("$dir/index.html");
		}

		// --- also copy /home/kloxo/httpd/user-logo.png to each domain path
		if (lxfile_exists("../file/user-logo.png")) {
			lxfile_cp("../file/user-logo.png", "$dir/images/logo.png");
		}
	}

	// Please note that this function is executed in the backend and thus the parent is not available.
	function replaceVariables($filename)
	{
		$cont = lfile_get_contents($filename);
		$cont = str_replace("<%domainname%>", $this->nname, $cont);
		$cont = str_replace("<%contactemail%>", $this->__var_parent_contactemail, $cont);
		$cont = str_replace("<%clientname%>", $this->__var_clientname, $cont);
		lxuser_put_contents($this->username, $filename, $cont);
	}

	static function initThisList($parent, $class)
	{
		if ($parent->get__table() != 'sslipaddress') {
			dprint("Someting wrong..");
			exit;
		}

		return null;
	}

	static function getTimeoutDefault()
	{
		return '300';
	}

	static function getMicrocacheTimeDefault()
	{
		return '5';
	}

	static function getMicrocacheInsertIntoDefault()
	{
		return '/index.php';
	}

	static function getGeneralHeaderDefault()
	{
		return 'X-Content-Type-Options "nosniff"
X-XSS-Protection "1;mode=block"
X-Frame-Options "SAMEORIGIN"
Access-Control-Allow-Origin "*"';
	}

	static function getHttpsHeaderDefault()
	{
		return 'Strict-Transport-Security "max-age=2592000; preload"';
	}

	static function getStaticFilesExpireDefault()
	{
		return '7';
	}
}

