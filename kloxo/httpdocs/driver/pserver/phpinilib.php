<?php

#[AllowDynamicProperties]
class phpini_flag_b extends lxaclass
{
	static $__desc = array("", "", "php_configuration");
	static $__desc_display_error_flag = array("f", "", "display_errors");
	static $__desc_register_global_flag = array("f", "", "register_globals");
	static $__desc_enable_zend_flag = array("f", "", "enable_zend");
	static $__desc_enable_xcache_flag = array("f", "", "enable_xcache");
	static $__desc_enable_ioncube_flag = array("f", "", "enable_ioncube");
	static $__desc_enable_suhosin_flag = array("f", "", "enable_suhosin");
	static $__desc_upload_max_filesize = array("", "", "upload_file_max_size");
	static $__desc_log_errors_flag = array("f", "", "log_errors");
	static $__desc_file_uploads_flag = array("f", "", "file_uploads");
	static $__desc_upload_tmp_dir_flag = array("", "", "upload_tmp_dir");
	static $__desc_output_buffering_flag = array("f", "", "output_buffering");
	static $__desc_register_argc_argv_flag = array("f", "", "register_argc_argv");
	static $__desc_magic_quotes_gpc_flag = array("f", "", "magic_quotes_gpc");
	static $__desc_register_long_arrays_flag = array("f", "", "register_long_arrays");
	static $__desc_variables_order_flag = array("", "", "variables_order");
	// Text value (on/off/…), not a checkbox — matches Kloxo-MR PHP Configure.
	static $__desc_output_compression_flag = array("", "", "output_compression");
	static $__desc_post_max_size_flag = array("", "", "post_max_size");
	static $__desc_magic_quotes_runtime_flag = array("f", "", "magic_quotes_runtime");
	static $__desc_magic_quotes_sybase_flag = array("f", "", "magic_quotes_sybase");
	static $__desc_gpc_order_flag = array("", "", "gpc_order");
	static $__desc_extension_dir_flag = array("", "", "extension_dir");
	static $__desc_enable_dl_flag = array("f", "", "enable_dl");
	static $__desc_sendmail_from = array("", "", "sendmail_from");
	static $__desc_cgi_force_redirect_flag = array("f", "", "cgi_force_redirect");
	static $__desc_disable_functions = array("t", "", "disable_functions");
	static $__desc_max_execution_time_flag = array("", "", "max_execution_time");
	static $__desc_max_input_time_flag = array("", "", "max_input_time");
	static $__desc_memory_limit_flag = array("", "", "memory_limit");
	static $__desc_allow_url_fopen_flag = array("f", "", "allow_url_fopen");
	static $__desc_allow_url_include_flag = array("f", "", "allow_url_include");
	static $__desc_session_save_path_flag = array("", "", "session_save_path");
	static $__desc_session_autostart_flag = array("f", "", "session_autostart");
	static $__desc_safe_mode_flag = array("f", "", "safe_mode");

	static $__desc_max_input_vars_flag = array("", "", "max_input_vars");

	static $__desc_date_timezone_flag = array("s", "", "date_timezone");
	static $__desc_phpfpm_type_flag = array("s", "", "phpfpm_type");
	static $__desc_phpfpm_limit_extensions = array("", "", "phpfpm_extensions");
}

class phpini extends lxdb
{
	static $__desc = array("", "", "php_configuration");
	static $__desc_nname = array("", "", "php_configuration");
	static $__desc_enable_zend_flag = array("f", "", "enable_zend");
	static $__desc_enable_ioncube_flag = array("f", "", "enable_ioncube");
	static $__desc_register_global_flag = array("f", "", "register_globals");
	static $__desc_display_error_flag = array("f", "", "display_errors");
	static $__desc_php_manage_flag = array("", "", "manage_php_configuration");
	static $__acdesc_update_edit = array("", "", "Advanced PHP Configure");
	static $__acdesc_update_extraedit = array("", "", "Advanced PHP Configure");
	static $__acdesc_show = array("", "", "Advanced PHP Configure");

	static function initThisObjectRule($parent, $class, $name = null)
	{
		if (is_object($parent) && method_exists($parent, 'getClName')) {
			try {
				$n = $parent->getClName();
				if (is_string($n) && $n !== '') {
					return $n;
				}
			} catch (Throwable $e) {
			}
		}
		if (is_object($parent) && isset($parent->nname) && is_string($parent->nname) && $parent->nname !== '') {
			$cls = method_exists($parent, 'getClass') ? $parent->getClass() : 'client';

			return $cls . '-' . $parent->nname;
		}

		return 'client-admin';
	}

	function getId()
	{
		// Heading is "PHP Configure for client-admin" (nname), not the parent login.
		$n = isset($this->nname) ? (string) $this->nname : '';
		if ($n !== '') {
			return $n;
		}
		$parent = null;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}
		if (is_object($parent) && isset($parent->nname) && is_string($parent->nname) && $parent->nname !== '') {
			$cls = method_exists($parent, 'getClass') ? (string) $parent->getClass() : 'client';

			return $cls . '-' . $parent->nname;
		}

		return 'phpini';
	}

	function getInheritedList()
	{
		$list[] = 'output_compression_flag';

		return $list;
	}

	function getLocalList()
	{
		$list[] = 'display_error_flag';
		$list[] = 'log_errors_flag';
		$list[] = 'output_compression_flag';
		$list[] = 'date_timezone_flag';
		$list[] = 'phpfpm_type_flag';
		$list[] = 'session_save_path_flag';
		$list[] = 'phpfpm_limit_extensions';

		return $list;
	}

	function getExtraList()
	{
		$list[] = 'sendmail_from';
		$list[] = 'enable_dl_flag';
		$list[] = 'output_buffering_flag';
		$list[] = 'allow_url_fopen_flag';
		$list[] = 'allow_url_include_flag';
		$list[] = 'register_argc_argv_flag';
		$list[] = 'disable_functions';
		$list[] = 'max_execution_time_flag';
		$list[] = 'max_input_time_flag';
		$list[] = 'memory_limit_flag';
		$list[] = 'post_max_size_flag';
		$list[] = "upload_max_filesize";

		$list[] = 'max_input_vars_flag';

		$list[] = 'file_uploads_flag';
		$list[] = 'cgi_force_redirect_flag';

		return $list;
	}

	function getAdminList()
	{
		global $login;

		$list = null;

		$isAdmin = isset($login) && is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin();
		if (!$isAdmin) {
			$list[] = 'disable_functions';
			$list[] = 'max_execution_time_flag';
			$list[] = 'max_input_time_flag';
			$list[] = 'memory_limit_flag';
			$list[] = 'post_max_size_flag';
			$list[] = "upload_max_filesize";
			$list[] = 'session_save_path_flag';
		}

		return $list;
	}

	function fixphpIniFlag()
	{
		if (!isset($this->phpini_flag_b) || lget_class($this->phpini_flag_b) !== 'phpini_flag_b') {
		//if ($this->getParentO()->getClass() === 'web') { return; }
		//if ($this->getParentO()->getClass() === 'domain') { return; }
			$this->phpini_flag_b = new phpini_flag_b(null, null, $this->nname);
			$this->setUpInitialValues();
		}
	}

	function phpiniParentClass()
	{
		$parent = null;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}

		return (is_object($parent) && method_exists($parent, 'getClass')) ? $parent->getClass() : '';
	}

	function phpiniCanReadPanelDb()
	{
		return function_exists('lfile_exists') && lfile_exists('__path_admin_pass')
			&& trim((string) lfile_get_contents('__path_admin_pass')) !== '';
	}

	function createExtraVariables()
	{
		global $gbl, $login;

		$this->fixphpIniFlag();

		$gen = null;
		if (isset($login) && is_object($login) && method_exists($login, 'getObject') && $this->phpiniCanReadPanelDb()) {
			try {
				$gobj = $login->getObject('general');
				if (is_object($gobj) && isset($gobj->generalmisc_b)) {
					$gen = $gobj->generalmisc_b;
				}
			} catch (Throwable $e) {
				$gen = null;
			}
		}

		$parentClass = $this->phpiniParentClass();
		$parent = null;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}

		if ($parentClass !== '' && $parentClass !== 'pserver' && $this->phpiniCanReadPanelDb()) {
			try {
				$sync = ($this->syncserver !== null && $this->syncserver !== '') ? $this->syncserver : 'localhost';
				$ob = new phpini(null, $sync, createParentName('pserver', $sync));
				$ob->get();
				$ob->fixphpIniFlag();

				if ($parentClass === 'web' && is_object($parent) && method_exists($parent, 'getFullDocRoot')) {
					$this->__var_docrootpath = $parent->getFullDocRoot();
				}

				$list = $this->getInheritedList();

				foreach ($list as $l) {
					if (isset($ob->phpini_flag_b) && is_object($ob->phpini_flag_b) && isset($ob->phpini_flag_b->$l)) {
						$this->phpini_flag_b->$l = $ob->phpini_flag_b->$l;
					}
				}

				if ($parentClass === 'web' && is_object($parent) && isset($parent->username)) {
					$this->__var_web_user = $parent->username;
				} elseif (is_object($parent) && isset($parent->nname)) {
					$this->__var_web_user = $parent->nname;
				}
			} catch (Throwable $e) {
			}
		}

		$this->__var_extrabasedir = (is_object($gen) && isset($gen->extrabasedir)) ? $gen->extrabasedir : null;
		$driverapp = (is_object($gbl) && method_exists($gbl, 'getSyncClass'))
			? $gbl->getSyncClass(null, $this->syncserver, 'web') : '';
		$this->__var_webdriver = $driverapp;
	}

	/** One page: PHP Configure and Advanced PHP Configure were merged (the old extraedit URL shows the same form). */
	static function phpiniPropertyTabs()
	{
		return array(
			'a=show',
		);
	}

	/** Tabs when the current object is pserver/client (needs o=phpini). */
	static function phpiniPropertyTabsForParent()
	{
		return array(
			'a=show&o=phpini',
		);
	}

	function createShowPropertyList(&$alist)
	{
		// Exactly one tab: never merge parent Home / Domain / etc.
		$alist['property'] = self::phpiniPropertyTabs();

		return $alist;
	}

	function getSelfList()
	{
		try {
			return parent::getSelfList();
		} catch (Throwable $e) {
			log_log("error", "phpini getSelfList: " . $e->getMessage());

			return null;
		}
	}

	function createShowUpdateform()
	{
		$uflist['edit'] = null;

		return $uflist;
	}

	function postUpdate()
	{
		// We need to write because the fixphpini reads everything from the database.
		$this->write();

		$parent = null;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}
		if (is_object($parent) && method_exists($parent, 'getClass') && $parent->getClass() === 'pserver') {
			$server = isset($parent->nname) ? (string) $parent->nname : '';
			// argv fixphp / enable (security EE4).
			if ($server !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $server) && function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('sh', '/script/fixphp', "--server={$server}"));
			}

			if (function_exists('kloxo_exec_argv')) {
				kloxo_exec_argv(array('sh', '/script/enable-php-fpm'));
			}
		}
	}

	function setPhpModuleUpdate()
	{
		$modulelist = array('xcache', 'suhosin', 'ioncube', 'zend');

		foreach ($modulelist as &$m) {
			if ($this->phpini_flag_b->isOn("enable_{$m}_flag")) {
				$active = isPhpModuleActive($m);

				if (!$active) {
					setPhpModuleActive($m);
				}
			} else {
				setPhpModuleInactive($m);
			}
		}
	}

	function initPhpIni()
	{
		$this->fixphpIniFlag();
		$this->setUpInitialValues();
	}

	function updateform($subaction, $param)
	{
		global $login;

		try {
			$this->initPhpIni();
		} catch (Throwable $e) {
			log_log("error", "phpini initPhpIni: " . $e->getMessage());
			$this->fixphpIniFlag();
		}

		$parentClass = $this->phpiniParentClass();
		$vlist = array();

		// Merged page: basic and advanced settings are one form, whichever URL opened it.
		$totallist = array_values(array_unique(array_merge($this->getLocalList(), $this->getExtraList())));

		$inheritedlist = $this->getInheritedList();
		$adminList = $this->getAdminList();

		foreach ($totallist as $l) {
			if (($parentClass !== 'pserver' && array_search_bool($l, $inheritedlist)) || array_search_bool($l, $adminList)) {
				$vlist["phpini_flag_b-$l"] = array('M', null);
			} else {
				$vlist["phpini_flag_b-$l"] = null;
			}
		}

		$this->initialValue('date_timezone_flag', 'Europe/London');
		$tz = function_exists('getTimeZoneList') ? getTimeZoneList() : array('UTC');
		if (!is_array($tz) || $tz === array()) {
			$tz = array('UTC');
		}
		$vlist["phpini_flag_b-date_timezone_flag"] = array('s', $tz);

		$isAdmin = isset($login) && is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin();
		if ($isAdmin) {
			$this->initialValue('phpfpm_type_flag', 'static');
			$vlist["phpini_flag_b-phpfpm_type_flag"] = array('s', self::getPhpfpmTypeList());
		} else {
			$cur = (isset($this->phpini_flag_b) && is_object($this->phpini_flag_b)
				&& isset($this->phpini_flag_b->phpfpm_type_flag)
				&& $this->phpini_flag_b->phpfpm_type_flag !== '')
				? $this->phpini_flag_b->phpfpm_type_flag : 'static';
			$vlist["phpini_flag_b-phpfpm_type_flag"] = array('s', array($cur));
		}

		if ($parentClass === 'pserver') {
			$vlist['__v_updateall_button'] = array();
		}

		return $vlist;
	}

	static function getPhpfpmTypeList()
	{
		return array('ondemand', 'dynamic', 'static');
	}

	function setUpInitialValues()
	{
		if (!isset($this->phpini_flag_b) || lget_class($this->phpini_flag_b) !== 'phpini_flag_b') {
			$this->phpini_flag_b = new phpini_flag_b(null, null, $this->nname);
		}

		$parentClass = $this->phpiniParentClass();
		if ($parentClass === 'pserver' || $parentClass === '') {
			$this->initialValuesBasic();

			return;
		}

		if ($parentClass === 'client') {
			$parent = $this->getParentO();
			$user = (is_object($parent) && isset($parent->nname)) ? (string) $parent->nname : '';
			if ($user !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $user)) {
				$path = "/home/kloxo/client/{$user}/session";
				$cur = isset($this->phpini_flag_b->session_save_path_flag)
					? (string) $this->phpini_flag_b->session_save_path_flag : '';
				if ($cur === '' || $cur === '/var/lib/php/sessions' || $cur === '/var/lib/php/session') {
					$this->phpini_flag_b->session_save_path_flag = $path;
				}
			}
		}

		if (!$this->phpiniCanReadPanelDb()) {
			$this->initialValuesBasic();

			return;
		}

		$sync = ($this->syncserver !== null && $this->syncserver !== '') ? $this->syncserver : 'localhost';
		try {
			$p = new phpini(null, $sync, createParentName('pserver', $sync));
			$p->get();
		} catch (Throwable $e) {
			$this->initialValuesBasic();

			return;
		}
		if (!isset($p->phpini_flag_b) || lget_class($p->phpini_flag_b) !== 'phpini_flag_b') {
			$this->initialValuesBasic();

			return;
		}

		$b = $p->phpini_flag_b;
		$list = array_merge($this->getInheritedList(), $this->getLocalList(), $this->getExtraList());

		foreach ($list as $v) {
			if ($v === 'session_save_path_flag') {
				continue;
			}
			$cur = isset($this->phpini_flag_b->$v) ? $this->phpini_flag_b->$v : null;
			$server = isset($b->$v) ? $b->$v : null;
			$this->phpini_flag_b->$v = self::phpiniSavedOrInherited($cur, $server);
		}

		// Defaults only for fields the account and the server both left empty.
		$this->initialValuesBasic();
	}

	/**
	 * A client (or domain) value that was saved stays. The server value fills the field only when nothing is stored.
	 * Copying every server value on reload made Advanced PHP Configure look unsaved.
	 */
	static function phpiniSavedOrInherited($current, $server)
	{
		if ($current !== null && $current !== '') {
			return $current;
		}
		if ($server !== null && $server !== '') {
			return $server;
		}

		return $current;
	}

	function initialValuesBasic()
	{
		$this->initialValue('output_compression_flag', 'off');

		$this->initialValue('upload_max_filesize', '1024M');
		$this->initialValue('register_global_flag', 'off');

		$defaultSession = is_dir('/var/lib/php/sessions')
			? '/var/lib/php/sessions' : '/var/lib/php/session';
		$this->initialValue('session_save_path_flag', $defaultSession);

		$initial = 'exec,passthru,shell_exec,system,proc_open,popen,show_source';
		$this->initialValue('disable_functions', $initial);

		$this->initialValue('max_execution_time_flag', '600');
		$this->initialValue('max_input_time_flag', '180');
		$this->initialValue('memory_limit_flag', '128M');
		$this->initialValue('allow_url_fopen_flag', 'on');
		$this->initialValue('allow_url_include_flag', 'on');
		$this->initialValue('display_error_flag', 'off');
		$this->initialValue('log_errors_flag', 'off');
		$this->initialValue('session_autostart_flag', 'off');
		$this->initialValue('file_uploads_flag', 'on');
		$this->initialValue('output_buffering_flag', 'off');
		$this->initialValue('register_argc_argv_flag', 'on');
		$this->initialValue('register_long_arrays_flag', 'on');
		$this->initialValue('magic_quotes_gpc_flag', 'off');
		$this->initialValue('gpc_order_flag', 'GPC');
		$this->initialValue('variables_order_flag', 'EGPCS');
		$this->initialValue('post_max_size_flag', '1024M');
		$this->initialValue('magic_quotes_runtime_flag', 'off');
		$this->initialValue('magic_quotes_sybase_flag', 'off');
		$this->initialValue('enable_dl_flag', 'on');
		$this->initialValue('cgi_force_redirect_flag', 'on');
		$this->initialValue('extension_dir_flag', '/usr/lib/php/modules');
		$this->initialValue('upload_tmp_dir_flag', '/tmp');
		$this->initialValue('safe_mode_flag', 'off');

		$this->initialValue('sendmail_from', '');

		$this->initialValue('max_input_vars_flag', '3000');

		if (is_link("/etc/localtime")) {
			$c = (string) readlink("/etc/localtime");
			foreach (array('/usr/share/zoneinfo/', '/var/db/timezone/zoneinfo/') as $pref) {
				if (str_starts_with($c, $pref)) {
					$c = substr($c, strlen($pref));
					break;
				}
			}
			$this->initialValue('date_timezone_flag', $c !== '' ? $c : 'Europe/London');
		} else {
			$this->initialValue('date_timezone_flag', 'Europe/London');
		}

		$this->initialValue('phpfpm_type_flag', 'static');

		$this->initialValue('phpfpm_limit_extensions', '.php .php3 .php4 .php5');
	}

	function initialValue($var, $val)
	{
		if (!isset($this->phpini_flag_b) || lget_class($this->phpini_flag_b) !== 'phpini_flag_b') {
			$this->phpini_flag_b = new phpini_flag_b(null, null, $this->nname);
		}
		if (!isset($this->phpini_flag_b->$var) || !$this->phpini_flag_b->$var) {
			$this->phpini_flag_b->$var = $val;
		}
	}
}
