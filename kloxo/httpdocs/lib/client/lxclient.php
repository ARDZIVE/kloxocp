<?php

abstract class Lxclient extends Lxdb
{
	// Core
	public $__view;

	// Mysql
	static $__desc_cpstatus = array("e", "", "CPS:cp status", "a=update&sa=toggle_cpstatus");
	static $__desc_cpstatus_v_off = array("", "", "disabled");
	static $__desc_cpstatus_v_on = array("", "", "enabled");
	static $__desc_cttype = array("e", "", "t:client_type");
	static $__desc_cttype_v_mailaccount = array("", "", "customer");
	static $__desc_cttype_v_uuser = array("", "", "user");
	static $__desc_cttype_v_domain = array("", "", "domain");
	static $__desc_cttype_v_customer = array("", "", "customer");
	static $__desc_cttype_v_reseller = array("", "", "reseller");
	static $__desc_cttype_v_wholesale = array("", "", "wholesale_reseller_");
	static $__desc_cttype_v_master = array("", "", "master_reseller_");
	static $__desc_cttype_v_admin = array("", "", "admin");
	static $__desc_cttype_v_superadmin = array("", "", "superadmin");
	static $__desc_password = array("n", "", "password");
	static $__desc_newresourceplan = array("", "", "new_plan");
	static $__desc_template_used = array("", "", "new_plan");
	static $__desc_resourceplan_used = array("", "", "plan_name");
	static $__desc_text_comment = array("t", "", "comments");
	static $__desc_extra_email_f = array("", "", "extra_email");
	static $__desc_disable_per = array("", "", "disable_when_usage_reaches");

	static $__desc_old_password_f = array("n", "", "old_password");

	static $__desc_disable_notify = array("", "", "disable_notify");
	
	// Objects
	static $__desc_general_o = array('', "", "Virtual", "");
	static $__desc_genlist_o = array('', "", "Virtual", "");

	static $__desc_realname = array("", "", "real_name");
	static $__desc_add_address = array("", "", "address");
	static $__desc_add_city = array("", "", "city");
	static $__desc_add_country = array("", "", "country");
	static $__desc_add_telephone = array("", "", "telephone_no");
	static $__desc_add_fax = array("", "", "fax");

	static $__desc_temp_f = array("", "", "");

	// Lists
	static $__desc_ssession_l = array("", "", "");
	static $__desc_ssessionlist_l = array("", "", "");
	static $__desc_ticket_l = array("db", "", "");
	static $__desc_ssession_o = array("", "", "");
	static $__desc_smessage_l = array("db", "", "");
	static $__desc_resource_l = array("r", "", "");
	static $__desc_information_l = array("r", "", "");
	static $__desc_permission_l = array("r", "", "");
	static $__desc_ticketconfig_o = array("", "", "");
	static $__desc_actionlog_l = array("", "", "");
	static $__desc_utmp_l = array("d", "", "");
	static $__desc_allowedip_l = array("db", "", "");
	static $__desc_blockedip_l = array("db", "", "");

	static $__acdesc_update_limit = array("", "", "limit");
	static $__acdesc_update_password = array("", "", "password");
	static $__acdesc_update_skin = array("", "", "appearance");
	static $__acdesc_update_toggle_cpstatus = array("", "", "status");
	static $__acdesc_update_backup = array("", "", "backup");
	static $__acdesc_update_restore = array("", "", "restore");
	static $__acdesc_update_cpdisable = array("", "", "cp_disable");
	static $__acdesc_update_cpenable = array("", "", "cp_enable");
	static $__acdesc_update_change_plan = array("", "", "change_plan");
	static $__acdesc_update_login_options = array("", "", "login_options");
	static $__acdesc_update_demo_status = array("", "", "demo_status");
	static $__acdesc_update_disable_per = array("", "", "disable_policy");

	static function disablePolicyPropertyTabs()
	{
		return array(
			'a=updateform&sa=disable_per',
		);
	}
	static $__acdesc_update_miscinfo = array("", "", "details");
	static $__acdesc_update_resendwelcome = array("", "", "resend_welcome_message");
	static $__acdesc_update_dologin = array("", "", "login_as");

	// Misc

	function __construct($masterserver, $readserver, $nname, $view = "parent", $force = "normal")
	{
		$this->__view = $view;
		$this->__force = $force;
		$nname = strtolower((string) $nname);

		parent::__construct($masterserver, $readserver, $nname);
	}

	function getLoginType()
	{
		return $this->cttype;

	}

	function getServerList($class)
	{
		if ($this->isAdmin()) {
			return get_namelist_from_objectlist($this->getRealPserverList($class));
		}
		
		$var = "{$class}pserver_list";

		return $this->listpriv->$var;
	}

	function getKeyword($var)
	{
		global $gbl, $sgbl, $login, $ghtml;
		global $g_language_mes;

		if (isset($g_language_mes->__keyword[$var])) {
			return $g_language_mes->__keyword[$var];
		}
		
		return $var;
	}

	function getKeywordUc($var)
	{
		return ucfirst((string) $this->getKeyword($var));
	}

	function getDescription($var)
	{
		global $gbl, $sgbl, $login, $ghtml;
		global $g_language_mes;

		if (isset($g_language_mes->__description[$var])) {
			return $g_language_mes->__description[$var];
		}
		
		return $var;
	}

	function getDescriptionUc($var)
	{
		return ucfirst($this->getDescription($var));
	}

	function getThrow($var)
	{
		global $gbl, $sgbl, $login, $ghtml;
		global $g_language_mes;

		if (isset($g_language_mes->__throw[$var])) {
			return $g_language_mes->__throw[$var];
		}
		
		return $var;
	}

	function getThrowUc($var)
	{
		return ucfirst($this->getThrow($var));
	}

	function createShowMainImageList()
	{
		if (cse($this->get__table(), "template")) {
			return null;
		}
		
		$vlist['status'] = null;
		
		return $vlist;
	}

	function getTicketMessageUrl(&$alist)
	{
		$gen = $this->getObject('general');
		$gob = (is_object($gen) && isset($gen->generalmisc_b) && is_object($gen->generalmisc_b))
			? $gen->generalmisc_b : null;
	//	$this->getListActions($alist, 'ticket'); 

		if (is_object($gob) && isset($gob->ticket_url) && $gob->ticket_url) {
			$url = $gob->ticket_url;
			$url = add_http_if_not_exist($url);
			$alist[] = create_simpleObject(array('url' => $url, 'purl' => 'a=list&c=ticket', 'target' => 'target=_blank'));
		} else {
			$alist[] = "a=list&c=ticket";
		}

		$alist[] = "a=list&c=smessage";
	}

	function getAllContactEmail()
	{
		$list = $this->getList('emailalert');
		$nlist = get_namelist_from_objectlist($list, 'nname', 'emailid');
		$email = $this->contactemail;
		
		if ($nlist) {
			$total = implode(",", $nlist);
			$email = "$email,$total";
		}
		
		return $email;
	}

	function notifyObjects($type)
	{
		global $gbl, $sgbl, $login, $ghtml;

		try {
			$name = ucfirst((string)($sgbl->__var_program_name ?? 'Kloxo'));
			$parent = $this->getParentO();
			if (!is_object($parent)) {
				return;
			}
			if (method_exists($parent, 'getClientParentO')) {
				$got = $parent->getClientParentO();
				if (is_object($got)) {
					$parent = $got;
				}
			}

			$noto = null;
			try {
				$noto = $parent->getObject('notification');
			} catch (Throwable $e) {
				log_log('mail_send', 'notifyObjects: notification load failed: ' . $e->getMessage());
				$noto = null;
			}
			// Missing notification row must not skip welcome mail when the
			// Add Client form asked for it — use built-in defaults.
			if (!is_object($noto)) {
				$noto = new notification(null, null, is_object($parent) ? $parent->getClName() : 'client-admin');
				$noto->text_newaccountmessage = class_exists('Notification', false)
					&& method_exists('Notification', 'defaultWelcomeMessage')
					? Notification::defaultWelcomeMessage()
					: "Username: %name%\nPassword: %password%\n";
				$noto->text_newsubject = '';
				$noto->fromaddress = '';
			}

			$message = null;
			$flags = (isset($noto->notflag_b) && is_object($noto->notflag_b)
				&& method_exists($noto->notflag_b, 'isOn'))
				? $noto->notflag_b : null;

			if ($type == 'add' && $this->isOn('send_welcome_f')) {
				$rawMsg = trim((string) ($noto->text_newaccountmessage ?? ''));
				if ($rawMsg === '' && class_exists('Notification', false)
					&& method_exists('Notification', 'defaultWelcomeMessage')) {
					$rawMsg = Notification::defaultWelcomeMessage();
				}
				$message = $this->replace_keywords($rawMsg, $this);
				$subject = "Your account has been Setup by {$parent->nname}";

				if (!empty($noto->text_newsubject)) {
					$subject = $noto->text_newsubject;
				}

				$this->sendNotification($noto, $this, $subject, $message, $parent);
			}

			if ($flags && $flags->isOn("{$type}stuff_flag")) {
				$class = $this->get__table();

				if ($type === 'delete') {
					$txt = "$class {$this->nname} has been deleted from your account $parent->nname";
				} else {
					$txt = "$class {$this->nname} has been added to your account $parent->nname";
				}

				$txt .= "\n\n\n----- Welcome Message Sent to the User $this->contactemail -----\n";
				$txt .= $message;

				log_message("Sending Notification $name Notice: Account $type $parent->nname $parent->contactemail");
				$this->sendNotification($noto, $parent, "$name Notice: Account $type", $txt);
			}
		} catch (Throwable $e) {
			log_log("error", "notifyObjects: " . $e->getMessage());
		}
	}

	function sendNotification($noto, $obj, $subject, $txt, $parent = null)
	{
		if (!$obj->contactemail && !isset($obj->extra_email_f)) {
			log_log("mail_send", "No contactemail for {$obj->get__table()}:$obj->nname");
			
			return;
		}
		
		log_log("mail_send", "Sending mail to object: {$obj->get__table()}:$obj->nname");
		$from = null;
		
		if ($parent && $parent->contactemail) {
			$from = $parent->contactemail;
		}
		
		if ($noto->fromaddress) {
			$from = $noto->fromaddress;
		}
		
		// Never block Add Client / the busy spinner on sendmail. Exim can
		// sit on a bad domainlist or DNS for many seconds even with -odq;
		// callInBackground returns after writing the job (background.php is
		// absolute). Fall back to a direct lx_mail only if the helper is gone.
		$to = (string) $obj->contactemail;
		if (function_exists('callInBackground')) {
			callInBackground('lx_mail', array($from, $to, $subject, $txt));
			log_log('mail_send', "welcome/notify queued in background for {$to}");
		} elseif (function_exists('lx_mail')) {
			$ok = lx_mail($from, $to, $subject, $txt);
			if (!$ok) {
				log_log('mail_send', "FAILED welcome/notify to {$to} (see mail_send log; check exim4 and contactemail)");
				global $gbl;
				if (is_object($gbl) && method_exists($gbl, 'setWarning')) {
					$gbl->setWarning(
						'Welcome email could not be queued. Check Exim (systemctl status exim4), '
						. 'log/mail_send, and that sendmail exists at /usr/sbin/sendmail.',
						'contactemail',
						$to
					);
				}
			}
		}

		if (isset($obj->extra_email_f) && $obj->extra_email_f) {
			$extra = (string) $obj->extra_email_f;
			if (function_exists('callInBackground')) {
				callInBackground('lx_mail', array($from, $extra, $subject, $txt));
			} elseif (function_exists('lx_mail')) {
				lx_mail($from, $extra, $subject, $txt);
			}
		}
	}

	function updateDoLogin($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Only a parent may log in as a client: never as yourself, and a reseller only as its own clients.
		if ($this->isLogin() || !is_object($login)
			|| (!$login->isAdmin() && !$this->checkIfSomeParent($login->getClName()))) {
			throw new lxException('You cannot log in as this account.', '');
		}

		$session = initSession($this, null, $login->nname);
		$session->ssession_vars['return_url'] = "/display.php?frm_action=show&{$ghtml->get_get_from_current_post(array('frm_action', 'frm_subaction'))}";
		$session->write();
		$ghtml->print_redirect("/display.php?frm_consumedlogin=true&frm_action=show");
	}

	function updateResendWelcome($param)
	{
		$this->realpass = $param['password'];
		$param['realpass'] = $param['password'];
		$param['password'] = kloxo_password_hash($param['password']); // security Y7
		
		return $param;
	}

	function updateBoxpos($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

	//	log_log("ajax", var_export($param, true));

		$page = $param['page'];
		$page = explode(",", $page);
		
		foreach ($page as $k => $v) {
			if (csb($v, "internal_")) {
				unset($page[$k]);
				continue;
			} else {
				$page[$k] = strfrom($v, "item_");
			}
		}
		
		$class = $param['title_class'];
		$boxpos = $this->boxpos["{$class}_show"];
		
		foreach ($page as $v) {
			if (!isset($boxpos["__title_$v"])) {
				$ret["__title_$v"] = true;
			} else {
				$ret["__title_$v"] = $boxpos["__title_$v"];
			}
		}
		
		$this->boxpos["{$class}_show"] = $ret;

		return $param;
	}

	function updateBoxPosOpen($param)
	{
	//	log_log("ajax", var_export($param, true));
		$class = $param['title_class'];
		$title_name = $param['title_name'];
		$title_open = isOn($param['title_open']) ? true : false;
		$this->boxpos["{$class}_show"]["__title_$title_name"] = $title_open;
		
		return $param;
	}

	function isDefaultSkin()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		return ($login->getSpecialObject('sp_specialplay')->skin_name === 'simplicity');
	}

	function replace_keywords($text, $object)
	{
		global $gbl, $sgbl, $login, $ghtml;

	/*
		// MR -- disable this code because change to use .tpl model code (php parse)

		$text = str_replace("%name%", "$object->nname\n", $text);
		$text = str_replace("%clientname%", $object->getParentName() . "\n", $text);
		$text = str_replace("%password%", $object->realpass, $text);

		if ($sgbl->isKloxo()) {
			$text = str_replace("%default_domain%", $object->default_domain, $text);
		}

		if (csa($text, "%ipaddress%")) {
			$db = new Sqlite($this->__masterserver, 'ipaddress');
			$iplist = $db->getRowsWhere("syncserver = 'localhost'");
			$text = str_replace("%ipaddress%", getFQDNforServer('localhost'), $text);
		}

		if (csa($text, "%masterserver%")) {
			$db = new Sqlite($this->__masterserver, 'ipaddress');
			$iplist = $db->getRowsWhere("syncserver = 'localhost'");
			$text = str_replace("%masterserver%", getFQDNforServer('localhost'), $text);
		}

		$string = null;
		
		foreach ($this->priv as $k => $v) {
			if ($this->isQuotaVariable($k)) {
				$var = get_v_descr($this, $k);
				$var = get_form_variable_name($var);
				$string .= "$var: $v\n";
			}
		}

		$text = str_replace("%quota%", $string, $text);

		$tlist = explode("\n", $text);
		$inside = false;
		$match = false;

		foreach ($tlist as $tl) {
			$tl = trim($tl);
			
			if (csb($tl, "<%class:")) {
				$inside = true;
				$classname = strfrom($tl, "<%class:");
				$classname = strtil($classname, "%>");
				
				if ($classname === $this->get__table()) {
					$match = true;
				}
				
				continue;
			}
			
			if ($inside) {
				if (csb($tl, "<%/class%>")) {
					if ($match) {
						$total[] = $object->fillWelcomeMessage(implode("\n", $textinside));
					}
					$inside = false;
					$textinside = null;
				} else {
					$textinside[] = $tl;
				}
				
				continue;
			}
			
			$total[] = $tl;
		}
		
		return implode("\n", $total);
	*/

		$input = array();

		$input['name'] = is_object($object) && isset($object->nname) ? $object->nname : '';
		$input['clientname'] = '';
		if (is_object($object) && method_exists($object, 'getParentName')) {
			try {
				$input['clientname'] = (string)$object->getParentName();
			} catch (Throwable $e) {
				$input['clientname'] = '';
			}
		}
		$input['password'] = is_object($object) && isset($object->realpass) ? $object->realpass : '';

		if ($sgbl->isKloxo()) {
			$input['default_domain'] = is_object($object) && isset($object->default_domain)
				? $object->default_domain : '';
		}

		$input['ipaddress'] = $input['masterserver'] = getFQDNforServer('localhost');

		$string = null;

		if (is_object($this->priv)) {
			foreach ($this->priv as $k => $v) {
				if ($this->isQuotaVariable($k)) {
					$var = get_v_descr($this, $k);
					$var = get_form_variable_name($var);
					$string .= "{$var}: {$v}\n";
				}
			}
		}

		$input['quota'] = $string;

		$gen = null;
		try {
			if (is_object($login) && method_exists($login, 'getObject')) {
				$gen = $login->getObject('general');
			}
		} catch (Throwable $e) {
			$gen = null;
		}
		$port = (is_object($gen) && isset($gen->portconfig_b) && is_object($gen->portconfig_b))
			? $gen->portconfig_b : null;
		$a = ($port && isset($port->sslport)) ? $port->sslport : null;
		$b = ($port && isset($port->nonsslport)) ? $port->nonsslport : null;

		$input['sslport'] = isset($a) ? $a : $sgbl->__var_prog_ssl_port;
		$input['nonsslport'] = isset($b) ? $b : $sgbl->__var_prog_port;

		$tplparse = getParseInlinePhp($text, $input);
		if (!is_string($tplparse) || $tplparse === '') {
			$tplparse = is_string($text) ? $text : '';
		}

		$name = (is_object($object) && isset($object->nname)) ? (string) $object->nname : '';
		$pass = (is_object($object) && isset($object->realpass)) ? (string) $object->realpass : '';
		$parentName = '';
		if (is_object($object) && method_exists($object, 'getParentName')) {
			try {
				$parentName = (string) $object->getParentName();
			} catch (Throwable $e) {
				$parentName = '';
			}
		}

		return str_replace(
			array('%name%', '%password%', '%clientname%', '%ipaddress%', '%quota%'),
			array(
				$name,
				$pass,
				$parentName,
				isset($input['ipaddress']) ? (string) $input['ipaddress'] : '',
				isset($input['quota']) ? (string) $input['quota'] : '',
			),
			$tplparse
		);
	}

	function isSlave()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		return $gbl->is_slave;
	}

	function display($var)
	{
	/*
		if ($var === 'nname') {
			return ucfirst($this->nname);
		}
	*/
		return parent::display($var);
	}

	function getSkinDir()
	{
		global $gbl, $sgbl, $login, $ghtml;
		static $dir;
		
		if ($dir) {
			return $dir;
		}
		
		$sp = null;
		try {
			$sp = $this->getSpecialObject('sp_specialplay');
		} catch (Throwable $e) {
		}
		$name = (is_object($sp) && !empty($sp->skin_name)) ? (string) $sp->skin_name : 'simplicity';
		$color = (is_object($sp) && !empty($sp->skin_color)) ? (string) $sp->skin_color : 'default';
		// Path-segment allow-list (security VV3).
		$name = preg_replace('/[^A-Za-z0-9_-]/', '', $name);
		$color = preg_replace('/[^A-Za-z0-9_-]/', '', $color);
		if ($name === '' || $name === null) {
			$name = 'simplicity';
		}
		if ($color === '' || $color === null) {
			$color = 'default';
		}
		$dir = "/theme/skin/{$name}/{$color}/";
		if (!lxfile_exists("__path_program_htmlbase{$dir}")) {
			$dir = "/theme/skin/simplicity/default/";
		}

		return $dir;
	}

	function getLightSkinColor()
	{
		return "d1dffd";
	}

	function getSkinColor()
	{
		static $col;
		$dir = $this->getSkinDir();
		
		if ($col) {
			return $col;
		}
		
		if (lxfile_exists("__path_program_htmlbase/$dir/base_color")) {
			$col = trim(lfile_get_contents("__path_program_htmlbase/$dir/base_color"));
		} else {
			$col = "EFE8E0";
		}

		return "$col";
	}

	function getCPToggleUrl(&$alist)
	{
		if ($this->isLogin()) {
			return;
		}
		
		if (isOn($this->cpstatus)) {
			$alist[] = "a=update&sa=cpdisable";
		} else {
			$alist[] = "a=update&sa=cpenable";
		}
	}

	function updateCpDisable($param)
	{
		// Never lock the account that is logged in (or the admin) out of the panel.
		if ($this->isLogin() || $this->isAdmin()) {
			throw new lxException('You cannot disable control panel access for this account.', '');
		}

		$this->cpstatus = 'off';
		$this->dbaction = 'update';
		$this->subaction = 'cpstatus';
		
		return null;
	}

	function updateSwitchLpanel($param)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		if ($gbl->isOn('show_lpanel')) {
			$gbl->setSessionV('show_lpanel', 'off');
		} else {
			$this->getSpecialObject('sp_specialplay')->show_lpanel = 'on';
			$gbl->setSessionV('show_lpanel', 'on');
		}

		$special = $this->sp_specialplay;
		$special->setUpdateSubaction('switchlpanel');
		$login->was();
		save_login();
		$ghtml->print_redirect_self("/");
		
		return null;
	}

	function createSessionProperties()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$gbl->setSessionV('show_lpanel', $login->getSpecialObject('sp_specialplay')->show_lpanel);
		$gbl->setSessionV('show_help', $login->getSpecialObject('sp_specialplay')->show_help);
	}

	function checkTicketUnread()
	{
		$sql = new Sqlite($this->__masterserver, 'ticket');
		$res = $sql->getRowsWhere(kloxo_sql_and_eq(array(
			'sent_to' => $this->getClName(),
			'unread_flag' => 'on',
		)));
		
		return kcount($res);
	}

	function checkMessageUnread()
	{
		$sql = new Sqlite($this->__masterserver, 'smessage');
		$cl = $this->getClName();
		$res = $sql->getRowsWhere(
			kloxo_sql_like('text_sent_to_cmlist', $cl, 'csv')
			. ' AND (text_readby_cmlist IS NULL OR NOT (' . kloxo_sql_like('text_readby_cmlist', $cl, 'csv') . '))'
		);

		return kcount($res);
	}

	function updateSwitchHelp($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($gbl->isOn('show_help')) {
			$this->getSpecialObject('sp_specialplay')->show_help = 'off';
			$gbl->setSessionV('show_help', 'off');
		} else {
			$gbl->setSessionV('show_help', 'on');
		}

		$special = $this->sp_specialplay_o;
		$special->setUpdateSubaction('switchhelp');
		$login->was();
		save_login();
		$ghtml->print_redirect_left_panel("/theme/frame_left.php");

		return null;
	}

	function updateCPEnable($param)
	{
		global $login;

		if (isset($this->status) && !$this->isOn('status')) {
		//	throw new lxException($login->getThrow('account_is_disabled'));
		}
		
		$this->cpstatus = 'on';
		$this->dbaction = 'update';
		$this->subaction = 'cpstatus';
		
		return null;
	}

	function isAuxiliary()
	{
		return isset($this->__auxiliary_object);
	}

	function getAuxiliaryId()
	{
		if (isset($this->__auxiliary_object)) {
			return $this->__auxiliary_object->nname;
		}
		
		return null;
	}

	function isBlocked()
	{
		$list = $this->getList('blockedip');

		if (!is_array($list) || $list === array()) {
			return false;
		}

		foreach ($list as $l) {
			if (is_ip($l->ipaddress, $_SERVER['REMOTE_ADDR'])) {
				return true;
			}
		}
		
		return false;
	}

	function createPublicPrivate()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$data["commonName"] = "mratwork.com";
		$data["countryName"] = "ID";
		$data["stateOrProvinceName"] = "DIY";
		$data["localityName"] = "id";
		$data["organizationName"] = "MRatWork";
		$data["organizationalUnitName"] = "software";
		$data["emailAddress"] = "admin@mratwork.com";

		foreach ($data as $key => $value) {
			$ltemp[$key] = $value;
		}

		$privkey = openssl_pkey_new();
		openssl_pkey_export($privkey, $text_key_content);
		$csr = openssl_csr_new($ltemp, $privkey);
		openssl_csr_export($csr, $text_csr_content);
		$sscert = openssl_csr_sign($csr, null, $privkey, 365);
		openssl_x509_export($sscert, $text_crt_content);

		$this->text_private_key = $text_key_content;
		$this->text_public_key = $text_crt_content;
	}

	function isAllowed()
	{
		$list = $this->getList('allowedip');

		if (!is_array($list) || $list === array()) {
			return true;
		}

		foreach ($list as $l) {
			if (is_ip($l->ipaddress, $_SERVER['REMOTE_ADDR'])) {
				return true;
			}
		}
		
		return false;
	}

	function updateToggle_CPstatus($param)
	{
		if ($this->isOn('cpstatus')) {
			$this->updateCpDisable($param);
		} else {
			$this->updateCPEnable($param);
		}
		
		return null;
	}

	function updateChangeNname($param)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$this->__real_nname = $this->nname;
		$this->nname = $param['nname'];
		$this->nname = trim($this->nname);

	//	If ($this->is__table('vps')) {
		If ($this->getClass() === 'vps') {
			if (!cse($this->nname, ".vm")) {
				$this->nname .= ".vm";
			}
			if (csa($this->nname, '-')) {
				throw new lxException($login->getThrow('name_cannot_contain_dash'), '', $this->nname);
			}

			if (csa($this->nname, ' ')) {
				throw new lxException($login->getThrow('name_cannot_contain_space'), '', $this->nname);
			}

		}

		// Quoted nname via getRows (security TT3).
		$sq = new Sqlite(null, $this->get__table());
		$res = $sq->getRows('nname', $this->nname);

		if ($res) {
			throw new lxException($login->getThrow('already_exists'), '', $this->nname);
		}

		$gbl->__this_redirect = '/display.php?frm_action=resource';

		return $param;
	}


	function updateform($subaction, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		switch ($subaction) {
			case "dialogsize":
				$vlist['dialogsize'] = null;
				
				return $vlist;

			case "boxposopen":
				$vlist['title_class'] = null;
				$vlist['title_open'] = null;
				$vlist['title_name'] = null;
				
				return $vlist;

			case "boxpos":
				$vlist['title_class'] = null;
				$vlist['title_open'] = null;
				$vlist['title_name'] = null;
				$vlist['page'] = null;
				
				return $vlist;

			case "addshortcut":
				$vlist['shortcut'] = null;
				
				return $vlist;

			case "resendwelcome":
				$vlist['extra_email_f'] = null;
				$vlist['password'] = null;
				$vlist['__v_updateall_button'] = array();
				
				return $vlist;

			case "disable_per":
				// A customer must not raise their own tripwire. Admin on
				// themselves edits the panel-wide Disable Percentage.
				if ($this->isOwnAccount() && !$this->isAdmin()) {
					throw new lxException($login->getThrow('can_not_set_own_limit'));
				}

				if ($this->isAdmin() && $this->isOwnAccount()) {
					$raw = kloxo_disable_policy_normalize(kloxo_generalmisc_value('dpercentage', '110'));
					$this->disable_per = ($raw !== null) ? $raw : '110';
				} elseif (!isset($this->disable_per) || $this->disable_per === '' || $this->disable_per === null) {
					$def = kloxo_disable_policy_default();
					$this->setDefaultValue('disable_per', $def === null ? 'off' : (string) $def);
				}
				$vlist['disable_per'] = array('s', kloxo_disable_policy_choices());

				$this->disable_notify = null;

				$vlist['disable_notify'] = array('f', array('on', 'off'));

				if (kloxo_quota_notify_suppressed()) {
					$this->setDefaultValue('disable_notify', 'on');
				}

				return $vlist;

			case "miscinfo":
				$vlist['nname'] = array('M', $this->nname);
				$vlist['realname'] = "";
				$vlist['add_address'] = "";
				$vlist['add_city'] = "";
				$vlist['add_country'] = "";
				$vlist['add_telephone'] = "";
				
				$vlist['add_fax'] = "";
				return $vlist;

			case "limit_s":
			case "limit":
				if ($this->islogin()) {
					throw new lxException($login->getThrow('can_not_set_own_limit'));
				}
				if (cse($this->get__table(), "template")) {
					$class = strtil($this->get__table(), "template");
					$vlist = getQuotaListForClass($class);
				} else {
					$vlist = $this->getQuotaVariableList();
				}
			
				// This is patently wrong. In update, the object is inititialized properly and we are suppsed to 
				// get the quota for the specific type of object and not for the class.... Changing it to $this.

				$sgbl->method = 'post';
				$vlist['__v_updateall_button'] = array();
			
				return $vlist;

			case "change_plan":
				$parent = $this->getParentO();
				$ttlist = $parent->getTemplateList("resourceplan", false);
				$this->newresourceplan = $this->resourceplan_used;
				
				if (!$ttlist) {
					$vlist['newresourceplan'] = array("M", "No Plan in Parent");
				} else {
					$vlist['newresourceplan'] = array("A", $ttlist);
				}
				
			//	$vlist['__v_updateall_button'] = array();
				
				return $vlist;

			case "password":
				$aux = false;
				try {
					$aux = $this->is__table('auxiliary') && is_object($this->getParentO())
						&& $this->getParentO()->isAuxiliary();
				} catch (Throwable $e) {
					$aux = false;
				}
				if ($this->isOwnAccount() || $aux) {
					$vlist['old_password_f'] = "";
				}
				
				$vlist['password'] = "";
				// Update only: Updateall would set this one password on every object in the
				// Switch To Another list.
				
				return $vlist;
		}

		return parent::updateform($subaction, $param);
	}

	function updateAddShortCut($param)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$news = $param['shortcut'];
	//	$news = base64_decode($param['shortcut']);
		$sh = new DskShortCut_a(null, null, $news);
		$this->dskshortcut_a[$news] = $sh;
	//	dprintr($this->dskshortcut_a);
		$gbl->__this_redirect = base64_decode($news);
		$gbl->setSessionV("__refresh_lpanel", true);
		$this->setUpdateSubaction('shortcut');
	}

	function getLastLogin(&$ilist)
	{
		// Always include Last Login IP / Current Login IP / Last Login Time
		// (placeholders when this is the first session — no previous utmp row).
		$currentIp = function_exists('getRemoteIp')
			? (string) getRemoteIp()
			: (string) ($_SERVER['REMOTE_ADDR'] ?? '');
		$labels = array(
			'last_ip' => (string) $this->getKeywordUc('info_lastloginip'),
			'cur_ip' => (string) $this->getKeywordUc('info_currentloginip'),
			'last_time' => (string) $this->getKeywordUc('info_lastlogintime'),
		);
		$built = self::buildLoginInfoRows($currentIp, array($this, 'fetchUtmpLoginRows'), $labels);
		foreach ($built as $k => $v) {
			$ilist[$k] = $v;
		}
	}

	/**
	 * Load the two newest utmp rows for this account (current + previous).
	 *
	 * @return list<array<string,mixed>>
	 */
	function fetchUtmpLoginRows()
	{
		$cl = (string) $this->getClName();
		if ($cl === '' || !class_exists('Sqlite', false)) {
			return array();
		}
		try {
			$sq = new Sqlite(null, 'utmp');
			// Quoted parent_clname (security TT1).
			$where = function_exists('kloxo_sql_eq')
				? kloxo_sql_eq('parent_clname', $cl)
				: ("parent_clname = '" . str_replace("'", "''", $cl) . "'");
			$res = $sq->rawQuery(
				"select ip_address, logintime from utmp where {$where} "
				. "order by cast(logintime as integer) DESC limit 2"
			);
			if (!is_array($res)) {
				$res = $sq->rawQuery(
					"select ip_address, logintime from utmp where {$where} "
					. "order by (logintime + 0) DESC limit 2"
				);
			}
			if (!is_array($res)) {
				return array();
			}

			return array_values($res);
		} catch (Throwable $e) {
			log_log('error', 'getLastLogin: ' . $e->getMessage());

			return array();
		}
	}

	/**
	 * Always emit Last Login IP / Current Login IP / Last Login Time for the
	 * Information box (even on the first login, when there is no previous utmp).
	 *
	 * @param callable|null $fetchRows fn(): list<array{ip_address?:string,logintime?:string|int}>
	 * @param array{last_ip?:string,cur_ip?:string,last_time?:string}|null $labels
	 * @return array<string,string>
	 */
	static function buildLoginInfoRows(string $currentIp, $fetchRows = null, $labels = null)
	{
		$url = 'a=list&c=utmp';
		$labelLastIp = (is_array($labels) && !empty($labels['last_ip']))
			? (string) $labels['last_ip'] : 'Last Login IP';
		$labelCurIp = (is_array($labels) && !empty($labels['cur_ip']))
			? (string) $labels['cur_ip'] : 'Current Login IP';
		$labelLastTime = (is_array($labels) && !empty($labels['last_time']))
			? (string) $labels['last_time'] : 'Last Login Time';

		$lastIp = '—';
		$lastTime = '—';
		$res = array();
		if (is_callable($fetchRows)) {
			try {
				$got = $fetchRows();
				if (is_array($got)) {
					$res = array_values($got);
				}
			} catch (Throwable $e) {
				$res = array();
			}
		}

		// res[0] = current session, res[1] = previous login (if any).
		if (isset($res[1]) && is_array($res[1])) {
			$prevIp = isset($res[1]['ip_address']) ? trim((string) $res[1]['ip_address']) : '';
			if ($prevIp !== '') {
				// Strip characters that would break _lxinurl:url:value: parsing.
				$safeIp = str_replace(array(':', ' '), '', $prevIp);
				$lastIp = "_lxinurl:{$url}:{$safeIp}:";
			}
			$ts = isset($res[1]['logintime']) ? $res[1]['logintime'] : '';
			if (is_numeric($ts) && (int) $ts > 0) {
				$date = date('Y-m-d H.i.s', (int) $ts);
				$lastTime = "_lxinurl:{$url}:{$date}:";
			}
		}

		if ($currentIp === '') {
			$currentIp = '—';
		}

		return array(
			$labelLastIp => $lastIp,
			$labelCurIp => $currentIp,
			$labelLastTime => $lastTime,
		);
	}

	function updatechange_plan($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->isLogin()) {
			throw new lxException($login->getThrow('cannot_change_plan'), '', $this->nname);
		}

		$gbl->__ajax_refresh = true;
		$tname = $param['newresourceplan'];
		$parent = $this->getParentO();
		$template = getFromAny(array($parent, $login), "resourceplan", $tname);
		
		if (!$template) {
			throw new lxException($login->getThrow('can_not_find_the_resource_plan'), '', $this->nname);
		}
		
		$priv = $template->priv;
		$this->resourceplan_used = $param['newresourceplan'];
		$oldv = clone $this->priv;
		check_priv($parent, $this->get__table(), $this->priv, $priv);
		$this->distributeChildQuota($oldv);
		$this->changePlanSpecific($template);
		$this->setUpdateSubaction('change_plan');

		$this->write();

		// MR -- php-fpm config mod update until client create 1 domain or more
		lxshell_return("sh", "/script/fixphp", "--client={$this->nname}", "--nolog");
		createRestartFile('php-fpm');

	//	return null;
	}

	static function defaultSort() { return 'ddate'; }

	static function defaultSortDir() { return 'desc'; }

	function isDemo()
	{
		return $this->getSpecialObject('sp_specialplay')->isOn('demo_status');
	}

	/**
	 * True when this object is the signed-in account. isLogin() is identity
	 * ($this === $login); a client loaded from the request path is a different
	 * instance with the same nname.
	 */
	function isOwnAccount()
	{
		global $login;

		if ($this->isLogin()) {
			return true;
		}
		if (!isset($login) || !is_object($login)) {
			return false;
		}
		try {
			$a = strtolower((string) $this->getClass());
			$b = strtolower((string) $login->getClass());
		} catch (Throwable $e) {
			return false;
		}

		return $a === $b && isset($this->nname, $login->nname)
			&& (string) $this->nname !== ''
			&& (string) $this->nname === (string) $login->nname;
	}

	function canHaveChild()
	{
		return false;
	}

	function getLxclientActions(&$alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$this->isLogin() && !$this->isLteAdmin() && csb($this->nname, "demo_")) {
			$alist[] = "o=sp_specialplay&a=updateform&sa=demo_status";
		}
	}

	static function createListNlist($parent, $view)
	{
		$nlist['cpstatus'] = '3%';
		$nlist['nname'] = '100%';
		
		return $nlist;
	}

	function updatePassword($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($this->nname === 'admin' && isset($param['password']) && (string)$param['password'] === 'admin') {
			throw new lxException($login->getThrow("cannot_use_default_password"), 'password');
		}

		$aux = false;
		try {
			$aux = $this->getClass() === 'auxiliary' && is_object($this->getParentO())
				&& $this->getParentO()->isAuxiliary();
		} catch (Throwable $e) {
			$aux = false;
		}
		if ($this->isOwnAccount() || $aux) {
			if (!isset($param['old_password_f']) || !check_password($param['old_password_f'], $this->password)) {
				throw new lxException($login->getThrow("wrong_password"), 'old_password_f');
			}

			unset($param['old_password_f']);
		}
		
		$this->__old_password = $this->password;
		$param['realpass'] = $param['password'];
		$param['password'] = kloxo_password_hash($param['password']); // security Y7
		
		// Hack hack... this is due the forced security password change in the admin. Most likely the referal url, 
		// to which it is redirected, is empty. So if you are changing the login password, you can anyway redirect to 'show';
		if ($this->isLogin()) {
			$gbl->__this_redirect = '/display.php?frm_action=show';
		}

		return $param;
	}

	function updateDisable_per($param)
	{
		kloxo_quota_notify_set(isset($param['disable_notify']) && $param['disable_notify'] === 'on');

		if ($this->isAdmin() && $this->isOwnAccount() && isset($param['disable_per'])) {
			kloxo_disable_policy_save($param['disable_per']);
			$this->disable_per = '';
			unset($param['disable_per']);
		}

		return $param;
	}

	function postUpdate()
	{
		global $gbl, $ghtml;

		// Password / first-login Mail Setup: write SQLite only (no kloxo-backend).
		// Other updates keep the normal metadbaction so was() can sync shell/quota/etc.
		$isPassword = ($this->subaction === 'password');
		$isMailsetup = ($this->subaction === 'mailsetup');
		$isRecovery = ($this->subaction === 'recoveryconsole');
		if ($isPassword || $isMailsetup || $isRecovery) {
			$this->metadbaction = 'writeonly';
		}
		$this->write();

		if ($this->nname === 'admin') {
			// The watchdog (own service, no DB) mails this address when it restarts a service.
			save_admin_contactemail($this->contactemail);
			// Panel login hash is in SQLite. Only rewrite kloxo.pass here.
			// Do NOT touch MariaDB from FPM (lxlabs): connectAdmin/ALTER USER
			// can hang the busy modal; kloxo-backend/install owns DB passwords.
			if ($isPassword && isset($this->realpass) && (string) $this->realpass !== '') {
				try {
					if (method_exists('client', 'createDbPass')) {
						$newp = client::createDbPass((string) $this->realpass);
						if (is_string($newp) && $newp !== '') {
							lfile_put_contents('__path_admin_pass', $newp);
						}
					}
				} catch (Throwable $e) {
					log_log('admin_error', 'admin kloxo.pass update skipped: ' . $e->getMessage());
				}
			}
		}

		// First-login password / Mail Setup: SQLite (and soft mailname) already
		// done. Do not wait on login->was() / kloxo-backend — that RPC failure
		// was the false "Got error from ur end" toast after a successful save.
		if (($isPassword || $isMailsetup) && ($this->isLogin() || $this->nname === 'admin')) {
			$this->dbaction = 'clean';
			if (function_exists('kloxo_skip_was_now')) {
				kloxo_skip_was_now();
			} else {
				$GLOBALS['kloxo_skip_was'] = true;
				if (is_object($gbl)) {
					$gbl->__kloxo_skip_was = true;
				}
			}
			if (is_object($gbl) && empty($gbl->__this_redirect)) {
				$gbl->__this_redirect = '/display.php?frm_action=show';
			}
			// Mail Setup may have queued log/mailname.request — kick root drain
			// after the stub (never block FPM on rl_exec during the modal).
			if ($isMailsetup && function_exists('kloxo_hold_background_spawn')) {
				kloxo_hold_background_spawn(true);
			}
			if (function_exists('kloxo_emit_local_redirect')) {
				kloxo_emit_local_redirect();
			} elseif (function_exists('kloxo_finish_local_redirect')) {
				kloxo_finish_local_redirect();
			}
			if (function_exists('kloxo_close_client_connection')) {
				kloxo_close_client_connection();
			}
			if ($isMailsetup) {
				if (function_exists('kloxo_release_held_background_to_queue')) {
					kloxo_release_held_background_to_queue();
				}
				if (function_exists('kloxo_kick_dropped_client_jobs')) {
					kloxo_kick_dropped_client_jobs();
				}
			}
			exit(0);
		}

		if ($this->subaction === 'limit') {
			$this->distributeChildQuota();

			// MR -- php-fpm config mod update until client create 1 domain or more
			lxshell_return("sh", "/script/fixphp", "--client={$this->nname}", "--nolog");
			createRestartFile('php-fpm');
		}

		if ($this->subaction === 'resendwelcome') {
			$this->send_welcome_f = 'On';
			$this->notifyObjects('add');
			$this->subaction = 'password';
		}
	}

	function getMenuList()
	{
		$mlist[] = 'ticket';
		
		return $mlist;
	}

	function lxclientpostAdd()
	{
		global $gbl, $sgbl, $login, $ghtml;

		// We need to inherit from a parent who is also an lxclient. The direct parent may not be an lxclient.
		$parent = $this->getParentO();
		if (!is_object($parent)) {
			$this->ddate = time();
			return;
		}
		if (method_exists($parent, 'getRealClientParentO')) {
			$got = $parent->getRealClientParentO();
			if (is_object($got)) {
				$parent = $got;
			}
		}

		if (!$parent) {
			$this->ddate = time();
			return;
		}
		$this->ddate = time();

		try {
			$childplay = $parent->getObject('sp_childspecialplay');
			if (is_object($childplay)) {
				$tsc = clone $childplay;
				$specialdisplay = new sp_specialplay(null, null, $tsc->nname);

				foreach ($tsc as $k => $v) {
					$specialdisplay->$k = $v;
				}

				$specialdisplay->nname = $this->getClName();
				$specialdisplay->dbaction = 'add';
				$this->addObject('sp_specialplay', $specialdisplay);
				$tsc->nname = $this->getClName();
				$tsc->dbaction = 'add';
				$this->addObject('sp_childspecialplay', $tsc);
			}

			$notf = $parent->getObject('notification');
			if (is_object($notf)) {
				$notification = clone $notf;
				$notification->dbaction = 'add';
				$notification->nname = $this->getClName();
				$notification->parent_clname = $this->getClName();
				$this->addObject('notification', $notification);
			}
		} catch (Throwable $e) {
		}
	}

	// This also should ideally be final, just like the lxdb:write, but I need it in superadmin.
	function get()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		/// Removed the guest logic
		if (!$this->getThisFromDb()) {
			return 0;
		}

		if ($this->__view === "parent") {
			return 1;
		}

		if (!isset($this->cttype)) {
			$this->cttype = $this->get__table();
		}

		if ($this->isAdmin()) {
			$this->ensureAdminResourcePriv();
		}

	//	$this->initListIfUndef('ssession');

		return 1;
	}

	function ensureAdminResourcePriv()
	{
		if (!$this->isAdmin()) {
			return;
		}

		if (!isset($this->priv) || lget_class($this->priv) !== 'priv') {
			$this->priv = new Priv(null, null, $this->nname);
			$this->priv->__parent_o = $this;
		}

		if (!isset($this->used) || lget_class($this->used) !== 'used') {
			$this->used = new Used(null, null, $this->nname);
			$this->used->__parent_o = $this;
		}

		$list = $this->getQuotaVariableList();
		foreach ((array)$list as $k => $unused) {
			$cur = isset($this->priv->$k) ? $this->priv->$k : '';
			if ($cur === null || $cur === '') {
				if (cse($k, '_flag')) {
					$this->priv->$k = 'on';
				} else {
					$this->priv->$k = 'Unlimited';
				}
			}
			$used = isset($this->used->$k) ? $this->used->$k : '';
			if ($used === null || $used === '') {
				$this->used->$k = cse($k, '_flag') ? '-' : '0';
			}
		}
	}
}
