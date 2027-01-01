<?php

class TicketHistory extends Lxdb 
{
	static $__desc = array("", "",  "reply");

	static $__desc_nname = array("S", "",  "ticket_name");
	static $__desc_state_from = array("", "",  "ticket_state_from");
	static $__desc_state = array("eS", "",  "state");
	static $__desc_state_v_open =   array("", "",  "Open");
	static $__desc_state_v_fixed =   array("", "",  "fixed");
	static $__desc_state_v_analyzed =   array("", "",  "analyzed");
	static $__desc_state_v_closed =   array("", "",  "closed");
	static $__desc_ddate = array("", "",  "date");
	static $__desc_made_by = array("S", "",  "changed_by");
	static $__desc_text_reason = array("StW", "",  "text_reason");

	static $__desc_subject_f = array("St", "",  "subject");
	static $__acdesc_add = array("", "",  "reply");

	static function searchVar()
	{
		return "text_reason";
	}

	function postRead()
	{
		global $login;

		$ticketName = '';
		if (isset($this->nname) && preg_match('/^([0-9]{1,12})___/', (string) $this->nname, $m) === 1) {
			$ticketName = $m[1];
		}
		if ($ticketName === '' && isset($this->parent_clname)) {
			$parent = (string) $this->parent_clname;
			if (str_starts_with($parent, 'ticket-')) {
				$ticketName = substr($parent, 7);
			}
		}
		if ($ticketName === '' || preg_match('/^[0-9]{1,12}$/', $ticketName) !== 1) {
			throw new lxException($login->getThrow('no_element'), '', (string) $this->nname);
		}

		$ticket = new Ticket($this->__masterserver, $this->__readserver, $ticketName);
		$ticket->get();
		if (!method_exists($ticket, 'canViewByLogin') || !$ticket->canViewByLogin()) {
			throw new lxException($login->getThrow('no_element'), '', (string) $this->nname);
		}
	}

	static function ticketSendNotification($from, $id, $category, $object, $action, $actxt, $made_by, $subject, $message, $extra = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_object($object) || !is_object($login) || !method_exists($login, 'getObject')) {
			return;
		}

		$name = is_object($sgbl) && isset($sgbl->__var_program_name)
			? ucfirst((string)$sgbl->__var_program_name) : 'Kloxo';

		try {
			$notf = $object->getObject('notification');
		} catch (Throwable $e) {
			return;
		}

		$val = null;
		$flag = $action . "_flag";

		if (class_exists('Notification') && method_exists('Notification', 'flagsUnset')
			&& Notification::flagsUnset($notf) && method_exists($object, 'getParentO')) {
			try {
				$parent = $object->getParentO();
				if (is_object($parent) && method_exists($parent, 'getObject')) {
					$pnotf = $parent->getObject('notification');
					if (is_object($pnotf) && !Notification::flagsUnset($pnotf)) {
						Notification::copyFlagsFrom($notf, $pnotf);
						$notf->dbaction = 'update';
						$notf->write();
					}
				}
			} catch (Throwable $e) {
			}
		}

		$flagOn = false;
		try {
			$flagOn = is_object($notf) && isset($notf->notflag_b)
				&& is_object($notf->notflag_b) && method_exists($notf->notflag_b, 'isOn')
				&& $notf->notflag_b->isOn($flag);
		} catch (Throwable $e) {
			$flagOn = false;
		}
		if (!$flagOn) {
			return;
		}

		if (class_exists('KloxoNotifyInbox')) {
			KloxoNotifyInbox::recordTicket($object, (string) $action, (string) $id, (string) $subject, (string) $actxt, (string) $message);
		}

		if (!$object->contactemail) {
			return;
		}

		try {
			$o = $login->getObject('ticketconfig');
		} catch (Throwable $e) {
			return;
		}

		log_message("Sending Notification $subject to $object->nname $object->contactemail \n");
		$subject = "[ticket:$object->nname:$id] $subject";
		
		list($parentclass, $parentname) = getParentNameAndClass($made_by);
		
		$mail = null;

		if (is_object($o) && method_exists($o, 'isOn') && $o->isOn('mail_enable')) {
			$mail  .= "When replying please leave the subject intact for the helpdesk to parse...\n-----\n";
		}
		
		$mail .= "A ticket {$actxt} by {$parentclass}:{$parentname} at the {$name} ticketing system\n";
		$mail .= "Message:\n";
		$mail .= "--------------------------\n";
		$mail .= "". $message . "\n";
		$mail .= "--------------------------\n";

		$reply_to = (is_object($o) && isset($o->mail_account)) ? $o->mail_account : '';

		if (!$reply_to) {
			$reply_to = "helpdesk";
		}

		$extra .= "Reply-To: {$reply_to}\n";
		$extra .= "X-Category: {$category}\n";

		$contactemail = $object->getAllContactEmail();

	//	lx_mail($from, $contactemail, $subject, $mail, $extra);
		callInBackground('lx_mail', array($from, $contactemail, $subject, $mail, $extra));
	}

	/**
	 * Plain data for the Atlas Help Desk conversation view: the ticket and all of its messages,
	 * oldest first (entry N___0 is the original request).
	 */
	static function threadData($ticket)
	{
		global $login;

		$me = is_object($login) && method_exists($login, 'getClName') ? (string) $login->getClName() : '';
		$msgs = array();
		$list = $ticket->getList('tickethistory');
		if (is_array($list)) {
			foreach ($list as $h) {
				if (!is_object($h)) {
					continue;
				}
				try {
					$k = (string) $h->nname;
					$idx = strpos($k, '___') !== false ? (int) substr($k, strrpos($k, '_') + 1) : 0;
					$msgs[] = array(
						'n' => $idx,
						'from' => (string) $h->getParentName('made_by'),
						'mine' => ((string) $h->made_by === $me),
						'state' => (string) $h->state,
						'text' => (string) $h->text_reason,
						'ts' => (int) $h->ddate,
					);
				} catch (Throwable $e) {
					continue;
				}
			}
		}
		usort($msgs, static function (array $a, array $b): int {
			return [$a['ts'], $a['n']] <=> [$b['ts'], $b['n']];
		});

		return array(
			'ticket' => array(
				'id' => (string) $ticket->nname,
				'subject' => (string) $ticket->subject,
				'state' => (string) $ticket->state,
				'priority' => (string) $ticket->priority,
				'category' => (string) $ticket->category,
				'from' => (string) $ticket->getParentName('made_by'),
				'to' => (string) $ticket->getParentName('sent_to'),
				'mine' => ((string) $ticket->made_by === $me),
				'escalated' => ((string) $ticket->escalate === 'on'),
				'created' => (int) $ticket->ddate,
				'ts' => (int) ($ticket->date_modified ?: $ticket->ddate),
				'replies' => (int) $ticket->history_num,
			),
			'me' => $me,
			'msgs' => $msgs,
		);
	}

	static function printListExtra($ticket)
	{
		if (!is_object($ticket) || !($ticket instanceof Ticket)) {
			return;
		}
		$json = json_encode(
			self::threadData($ticket),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
		);
		if (is_string($json)) {
			echo '<script type="application/json" id="kloxo-ticket-thread">' . $json . '</script>';
		}
	}

	static function createListAlist($parent, $class)
	{
		return null;
	}

	static function createAddformList($parent, $class) { return true; }

	function isSync() { return false; }

	static function createListNlist($parent, $view)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$nlist['made_by'] = '10%';
		$nlist['text_reason'] = '100%';
		$nlist['ddate'] = '3%';
		$nlist['state'] = '3%';
		
		return $nlist;
	}

	function display($var)
	{
		if ($var === 'made_by') {
			if (!isset($this->made_by) || $this->made_by === null || $this->made_by === '') {
				return '';
			}
			try {
				return $this->getParentName('made_by');
			} catch (Throwable $e) {
				return (string)$this->made_by;
			}
		}

		return parent::display($var);
	}

	static function defaultSort(){ return 'ddate'; }

	static function defaultSortDir() {return "desc"; }

	static function escalateSend($parent, $param, $fullmess)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$action = 'escalate';
		$obj = new client(null, null, 'admin');
		$obj->get();

		$extra = null;

		$from = "helpdesk";

	/*
		if ($sgbl->__var_program_name === 'lxlabsclient') {
			$ip = "lxlabs.com";

			if ($parent->isOn('escalate')) {
				$extra .= "X-escalate: Escalated\n";
			}
		} else {
			$ip = getFQDNforServer('localhost');
		}
	*/

		if ($parent->isOn('escalate')) {
			$extra .= "X-escalate: Escalated\n";
		}

		$ip = getFQDNforServer('localhost');

		$pass = $parent->realpass;
		$ticktid = $parent->nname;

		$extram = base64_encode(serialize(array('ticket_c' => $obj->getClName())));
		$urllink = "Click here to login to the Ticket: http://$ip:{$sgbl->__var_prog_port}/lib/php/?frm_clientname=$ticktid&frm_class=ticket&frm_password=$pass";

		$actxt = "has been escalated";
		$extra = "Message-ID: $parent->mail_messageid\n";

		$message = $fullmess;

		ticketHistory::ticketSendNotification($from, $parent->nname, $category, $obj, $action, $actxt, $param['made_by'], $parent->subject, $message, $extra);
	}

	static function getObjectsTosend($parent, $param, $action)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_object($parent) || !is_array($param)) {
			return;
		}
		if (class_exists('Ticket') && method_exists('Ticket', 'canReadPanelDb')
			&& !Ticket::canReadPanelDb()) {
			return;
		}

		try {
			self::getObjectsTosendDo($parent, $param, $action);
		} catch (Throwable $e) {
			log_log("error", "ticket getObjectsTosend: " . $e->getMessage());
		}
	}

	static function getObjectsTosendDo($parent, $param, $action)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$pclass = $parent->getParentClass('made_by');
		$pname = $parent->getParentName('made_by');
		if (!is_string($pclass) || $pclass === '' || !class_exists($pclass)) {
			return;
		}
		$obj = new $pclass($parent->__masterserver, null, $pname);
		$obj->get();
		$extra = null;

		if (isset($param['from_ad'])) {
			$from = $param['from_ad'];
		} else if (isset($param['pobject'])) {
			$from = $param['pobject']->contactemail;
		} else if ($obj->contactemail) {
			$from = "$obj->nname <$obj->contactemail>";
		} else {
			$from = "helpdesk";
		}

		$subject = $parent->subject;

		if ($parent->isOn('escalate')) {
			$extra .= "X-escalate: Escalated\n";
		}

		$ip = getFQDNforServer('localhost');

		if ($obj->isClient() && !$obj->isAdmin()) {
			$sq = new Sqlite(null, "ticket");
			$tlist = $sq->getRowsWhere(
				kloxo_sql_eq('made_by', 'client-' . $obj->nname)
				. ' AND ' . kloxo_sql_like('category', 'TechnicalSupport', 'contains')
			);
			$nticket = is_array($tlist) ? count($tlist) : 0;
		}

		$pass = $parent->realpass;
		$ticktid = $parent->nname;
		$category = $parent->category;

		$extram = base64_encode(serialize(array('ticket_c' => $obj->getClName())));
		$urllink = "Click here to login to the Ticket: http://$ip:{$sgbl->__var_prog_port}/lib/php/?frm_clientname=$ticktid&frm_class=ticket&frm_password=$pass";

		$otherclass = $parent->getParentClass('sent_to');
		$othername = $parent->getParentName('sent_to');

		if (!$otherclass || !is_string($otherclass) || !class_exists($otherclass)) {
			return;
		}

		$otherobj = new $otherclass($parent->__masterserver, null, $othername);
		$otherobj->get();

		$extras =  base64_encode(serialize(array('ticket_c' => $otherobj->getClName())));

		if ($action === 'ticketadd') {
			$actxt = "has been opened";
			$extra .= "Message-ID: $parent->mail_messageid\n";
		} else {
			$actxt = "state has been changed from '$parent->state' to '{$param['state']}'";
			$extra .= "In-Reply-To: $parent->mail_messageid\n";
		}

		$message = "{$param['text_reason']}\n";

		ticketHistory::ticketSendNotification($from, $parent->nname, $category, $obj, $action, $actxt, $param['made_by'], $subject, $message, $extra);

		$message = $param['text_reason'];

		ticketHistory::ticketSendNotification($from, $parent->nname, $category, $otherobj, $action, $actxt, $param['made_by'], $subject, $message, $extra);
	}

	static function add($parent, $class, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_array($param)) {
			$param = array();
		}

		if (!is_object($parent) || !method_exists($parent, 'canViewByLogin') || !$parent->canViewByLogin()) {
			throw new lxException($login->getThrow('no_element'), '', is_object($parent) ? (string) $parent->nname : '');
		}

		$ticketId = (string) $parent->nname;
		$max = (int) ($parent->history_num ?? 0);
		if (preg_match('/^[0-9]{1,12}$/', $ticketId) === 1) {
			try {
				$sq = new Sqlite($parent->__masterserver, 'tickethistory');
				$rows = $sq->getRowsGeneric("where nname >= '{$ticketId}___0' AND nname < '{$ticketId}___999999999'", array('nname'));
				if (is_array($rows)) {
					foreach ($rows as $row) {
						$nn = is_array($row) ? (string) ($row['nname'] ?? '') : '';
						if (preg_match('/___([0-9]+)$/', $nn, $hm) === 1) {
							$max = max($max, (int) $hm[1]);
						}
					}
				}
			} catch (Throwable $e) {
			}
		}
		$parent->history_num = $max + 1;
		$param['nname'] = $ticketId . "___" . $parent->history_num;

		if (!isset($param['made_by']) || $param['made_by'] === '' || $param['made_by'] === null) {
			$made = '';
			if (is_object($parent) && method_exists($parent, 'isLogin') && $parent->isLogin()) {
				$ret = is_object($gbl) && method_exists($gbl, 'getSessionV')
					? $gbl->getSessionV('extra_var') : null;
				if (is_array($ret) && isset($ret['ticket_c'])) {
					$made = (string)$ret['ticket_c'];
				}
			}
			if ($made === '' && is_object($parent) && method_exists($parent, 'getParentO')) {
				try {
					$gp = $parent->getParentO();
					if (is_object($gp) && method_exists($gp, 'getClName')) {
						$made = $gp->getClName();
					}
				} catch (Throwable $e) {
				}
			}
			if ($made === '' && is_object($login) && method_exists($login, 'getClName')) {
				$made = $login->getClName();
			}
			$param['made_by'] = $made !== '' ? $made : 'client-admin';
		}

		if (!isset($param['state']) || $param['state'] === '' || $param['state'] === null) {
			$param['state'] = (is_object($parent) && isset($parent->state) && $parent->state !== '')
				? (string)$parent->state : 'open';
		}
		if (!isset($param['text_reason'])) {
			$param['text_reason'] = '';
		}

		$parent->dbaction = 'update';

		try {
			self::getObjectsTosend($parent, $param, "ticketchange");
		} catch (Throwable $e) {
			log_log("error", "ticket history notify: " . $e->getMessage());
		}

		$parent->state = $param['state'];
		$parent->date_modified = time();
		$parent->setUpdateSubaction();

		return $param;
	}

	static function addform($parent, $class, $typetd = null)
	{
		$slist = Ticket::getStateList();
		$cur = (is_object($parent) && isset($parent->state)) ? (string)$parent->state : '';
		if ($cur !== '' && isset($slist[$cur])) {
			unset($slist[$cur]);
		}
		if ($slist === array()) {
			$slist = Ticket::getStateList();
		}
		$vlist['state'] = array('s', $slist);
		$vlist['text_reason'] = null;

		$ret['variable'] = $vlist;
		$ret['action'] = 'add';

		return $ret;
	}
}
