<?php

class TicketConfig  extends Lxdb 
{
	static $__desc = array("", "",  "ticket_history");
	static $__acdesc_update_ticketconfig = array("", "",  "helpdesk_configuration");
	static $__desc_ticketid = array("", "",  "current_ticket_id");
	static $__desc_mail_account = array("", "",  "mail_account");
	static $__desc_mail_server = array("", "",  "mail_server");
	static $__desc_mail_period = array("", "",  "mail_period");
	static $__desc_mail_password = array("", "",  "mail_password");
	static $__desc_mail_ssl_flag = array("f", "",  "use_ssl");
	static $__desc_mail_enable = array("f", "",  "enable_mail");
	static $__desc_ticket_url = array("", "",  "helpdesk_url");

	static function initThisObjectRule($parent, $class, $name = null)
	{
		return 'ticketconfig';
	}

	function getAndIncrementTicket()
	{
		$this->ticketid++;
		$ret = $this->ticketid;
		$this->setUpdateSubaction();
		$this->write();
		
		return $ret ;
	}

	function isSync() { return false; }

	function updateTicketconfig($param)
	{
		global $login;

		if (intval($param['ticketid']) < $this->ticketid) {
		//	throw new lxException($login->getThrow("ticketid_can_not_be_less_than_current"), '', $param['ticketid']);
		}
		
		return $param;
	}

	function createShowPropertyList(&$alist)
	{
		$nalist = ticket::createListAlist($this->getParentO(), 'ticket');
		
		foreach($nalist as $a) {
			$alist['property'][] = "goback=1&$a";
		}

	}
	
	/**
	 * The HelpDesk URL is kept with the panel-wide settings (general > generalmisc_b),
	 * where the Ticket button reads it; this form only edits it. The ticketconfig table
	 * has no such column, so the value is not stored on this object.
	 */
	static function helpdeskUrlStore()
	{
		global $login;

		if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
			return null;
		}
		$gg = $login->getObject('general');

		return (is_object($gg) && isset($gg->generalmisc_b) && is_object($gg->generalmisc_b)) ? $gg : null;
	}

	/** @return string a trimmed http(s) URL, or '' to clear it; throws on anything else */
	static function cleanHelpdeskUrl($value)
	{
		global $login;

		$v = trim((string) $value);
		if ($v === '') {
			return '';
		}
		if (strlen($v) > 255 || preg_match('/[\x00-\x20<>"\'\\\\]/', $v) === 1
			|| !preg_match('#^(https?://)?[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:[0-9]{1,5})?(/[^\s]*)?$#', $v)) {
			throw new lxException($login->getThrow('invalid_url'), 'ticket_url', $v);
		}

		return $v;
	}

	function update($subaction, $param)
	{
		$param = parent::update($subaction, $param);

		if (is_array($param) && array_key_exists('ticket_url', $param)) {
			$url = self::cleanHelpdeskUrl($param['ticket_url']);
			$gg = self::helpdeskUrlStore();
			if ($gg !== null) {
				$gg->generalmisc_b->ticket_url = $url;
				$gg->setUpdateSubaction();
				$gg->write();
			}
			// Not a column of this table; the value lives in general.
			unset($param['ticket_url']);
		}

		return $param;
	}

	function updateform($subaction, $param)
	{
		$gg = self::helpdeskUrlStore();
		$this->ticket_url = ($gg !== null && isset($gg->generalmisc_b->ticket_url))
			? (string) $gg->generalmisc_b->ticket_url : '';
		$vlist['ticket_url'] = null;
	//	$vlist['ticketid'] = null;
		$vlist['__c_subtitle_mailgate'] = "MailGate";
		$vlist['mail_enable'] = null;
	//	$vlist['mail_period'] = null;
		$vlist['mail_server'] = null;
		$vlist['mail_account'] = null;
		$vlist['mail_password'] = null;
		$vlist['mail_ssl_flag'] = null;
		
		return $vlist;
	}
}
