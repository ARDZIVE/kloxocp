<?php

class NotFlag_b extends Lxaclass
{
	static $__desc = array("", "", "notification");
	static $__desc_nname = array("", "", "event_name",);
	static $__desc_ticketadd_flag = array("f", "", "notify_me_when_ticket_is_added");
	static $__desc_ticketadd_flag_v_on = array("f", "", "notify_me_when_ticket_is_added");

	static $__desc_ticketchange_flag = array("f", "", "notify_me_when_ticket_changes");
	static $__desc_ticketchange_flag_v_on = array("f", "", "notify_me_when_ticket_changes");
	static $__desc_addstuff_flag = array("f", "", "notify_when_accounts_are_added_to_my_account");
	static $__desc_addstuff_flag_v_on = array("f", "", "notify_when_accounts_are_added_to_my_account");
	static $__desc_deletestuff_flag = array("f", "", "notify_when_accounts_are_deleted_from_my_account");
	static $__desc_deletestuff_flag_v_on = array("f", "", "notify_when_accounts_are_deleted_from_my_account");
}

class Notification  extends LxspecialClass 
{

	static $__ttype = "permanent";
	static $__desc = array("", "", "notification");
	static $__desc_class_list = array("", "", "notify_me_when_these_are_added_anywhere");

	// Core

	// Data
	static $__desc_nname = array("", "", "event_name");
	static $__desc_notflag_b = array("", "", "description", 'a=updateform');

	static $__desc_text_newaccountmessage = array("t", "", "welcome_message_for_new_accounts");
	static $__desc_text_newsubject = array("", "", "welcome_message_subject");
	static $__desc_fromaddress = array("", "", "welcome_message_from");

	static $__acdesc_update_update =  array("", "", "configure_notification");

	static function defaultWelcomeMessage()
	{
		return "Thank you for choosing our service to meet your web hosting needs.\n\n"
			. "Your account has been created with the following details:\n\n"
			. "Username: %name%\n"
			. "Password: %password%\n";
	}

	function postUpdate()
	{
		// We need to write because reads everything from the database.
		$this->write();

		$this->class_list = explode(",", $this->class_list);
	}

	function updateform($subaction, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$parent = $this->getParentO();
		$vlist['notflag_b_s_ticketadd_flag'] = null;
		$vlist['notflag_b_s_ticketchange_flag'] = null;

		if (!$parent->moreNotification()) {
			return $vlist;
		}

		if ($sgbl->isKloxo()) {
			if (!$parent->isLte('reseller')) {
				return $vlist;
			}
		} else {
			if (!$parent->isLte('customer')) {
				return $vlist;
			}
		}

		$vlist['notflag_b_s_addstuff_flag'] = null;
		$vlist['notflag_b_s_deletestuff_flag'] = null;

		if ($parent->isAdmin() && $sgbl->isKloxo()) {
			$vlist['class_list'] = array('U', array('domain', 'client', 'mailaccount'));
		}

		$vlist['fromaddress'] = null;
		$vlist['text_newsubject'] = null;
		$cur = isset($this->text_newaccountmessage) ? (string) $this->text_newaccountmessage : '';
		if (trim($cur) === '') {
			$this->text_newaccountmessage = self::defaultWelcomeMessage();
		}
		$vlist['text_newaccountmessage'] = null;

		return $vlist;
	}

	static function perPage() { return 500; }

	function isSelect() { return false; }

	function isSync() { return false; }

	function isRightParent()
	{
		return ($this->nname === $this->getParentO()->getClName());
	}

	static function initThisObjectRule($parent, $class, $name = null)
	{
		return $parent->getClName();
	}

	function createShowUpdateform()
	{
		$vform['update'] = null;

		return $vform;
	}

	function changeDetails($r1,$r2,$r3)
	{
		$this->toadmin  = $r1;
		$this->toclient = $r2;
		$this->toduser  = $r3;
		$this->dbaction = "update";
	}

	static function flagsUnset($notf): bool
	{
		if (!is_object($notf) || !isset($notf->notflag_b) || !is_object($notf->notflag_b)) {
			return true;
		}
		$flags = $notf->notflag_b;
		foreach (array('ticketadd_flag', 'ticketchange_flag', 'addstuff_flag', 'deletestuff_flag') as $flag) {
			if (isset($flags->$flag) && (string) $flags->$flag !== '') {
				return false;
			}
		}

		return true;
	}

	static function copyFlagsFrom($dest, $src): void
	{
		if (!is_object($dest) || !is_object($src) || !isset($src->notflag_b) || !is_object($src->notflag_b)) {
			return;
		}
		$dest->notflag_b = clone $src->notflag_b;
		if (isset($dest->nname)) {
			$dest->notflag_b->nname = (string) $dest->nname;
		}
	}
}



