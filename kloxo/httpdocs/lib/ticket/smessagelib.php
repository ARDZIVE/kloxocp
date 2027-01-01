<?php

class Smessage extends Lxdb
{

	static $__desc = array("", "",  "message");

	// Core

	// Data
	static $__desc_nname =  array("", "",  "id", "a=show");
	static $__desc_made_by =   array("", "",  "created_by");
	static $__desc_text_sent_to_cmlist =   array("", "",  "sent_to:send_to");
	static $__desc_subject =   array("n", "",  "subject", "a=show");
	static $__desc_send_mail_f =   array("f", "",  "send_mail", "a=show");
	static $__desc_unread_flag_f =   array("e", "",  "unread");
	static $__desc_unread_flag_f_v_off =   array("e", "",  "unread");
	static $__desc_unread_flag_f_v_dull =   array("e", "",  "read");
	static $__desc_ddate =   array("", "",  "date");
	static $__desc_text_readby_cmlist =   array("", "",  "read_by");
	static $__desc_read_status_f =   array("", "",  "read_by");
	static $__desc_text_description =   array("t", "",  "text_description");
	static $__acdesc_update_update =   array("", "",  "message");

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=$class";

		if ($parent->canHaveChild()) {
	//		$alist['__v_dialog_add'] = "a=addform&c=$class";
		}

		return $alist;
	}

	static function AddListForm($parent, $class)
	{
		if ($parent->canHaveChild()) {
			return self::addform($parent, $class);
		}
	}

	static function addform($parent, $class, $typetd = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$i = 0;

		$list[] = "--all-children--" ;

		$cl = $parent->getChildListFilter('L');

		foreach($cl as &$c) {
			$c = $parent->getChildNameFromDes($c);
			$child = $parent->getList($c);
			foreach((array) $child as $q) {
				$list[] = self::getNameRep($q);
			}
		}

		$vlist['made_by'] = array('M', $parent->nname);
		$vlist['text_sent_to_cmlist'] = array('U', $list);
		$vlist['send_mail_f'] = null;
		$vlist['subject'] = null;
		$vlist['text_description'] = null;

		$ret['variable'] = $vlist;
		$ret['action'] = 'add';

		return $ret;
	}

	static function createListNlist($parent, $view)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$nlist['nname'] = "1%";
		$nlist['unread_flag_f'] = '3%';
		$nlist['subject'] = '60%';
		$nlist['ddate'] = '3%';
	//	$nlist['responsible'] = '10%';
		$nlist['made_by'] = '10%';
		$nlist['text_sent_to_cmlist'] = '30%';
	//	$nlist['text_readby_cmlist'] = '10%';

		return $nlist;
	}


	static function createWelcomeMessage()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$name = ucfirst($sgbl->__var_program_name);
		$param['made_by'] = createParentName('pserver', $name);
		$param['text_sent_to_cmlist'] = "," . createParentName('client', 'admin') . ",";
		$param['ddate'] = time();
		$param['subject'] = "Welcome to $name";
		$param['text_description'] = "Welcome to $name";
		$ticketconfig = $login->getObject('ticketconfig');

		$param['nname'] = $ticketconfig->getAndIncrementTicket();
		$param['unread_flag'] = 'on';
		$smessage = new Smessage(null, null, $param['nname']);
		$smessage->create($param);
		$smessage->write();
	}

	function isSync() { return false; }

	function isSelect()
	{
		if ($this->isRightParent()) {
			return true;
		}

		return false;
	}

	function display($var)
	{
		if ($var === 'text_sent_to_cmlist') {
			if ($this->getParentO()->getClName() === $this->made_by) {
				$v = $this->convertClCmToNameCm($this->text_sent_to_cmlist);

				if (strlen($v) > 50) {
					$v = substr($v, 0, 50);
					$v .= "...";
				}

				return $v;

			} else {
				return $this->getParentO()->nname;
			}
		}

		if ($var === 'unread_flag_f') {
			if (exists_in_coma($this->text_sent_to_cmlist, $this->getParentO()->getClName())) {
				if (exists_in_coma($this->text_readby_cmlist, $this->getParentO()->getClName())) {
					$this->unread_flag_f = 'dull';
				} else {
					$this->unread_flag_f = 'on';
				}
			} else {
				$this->unread_flag_f = 'dull';
			}

			return $this->unread_flag_f;
		}

		if ($var === 'made_by') {
			return $this->getParentName('made_by');
		}

		return parent::display($var);
	}

	function createShowUpdateform()
	{
		$uflist['update'] = null;

		return $uflist;
	}

	function updateform($subaction, $param)
	{
		$vlist['made_by'] = array('M', $this->getParentName('made_by'));
		$vlist['subject'] = array('M', Htmllib::fix_lt_gt($this->subject));
		$vlist['ddate'] = array('M', lxgettime($this->ddate));

		if ($this->getParentO()->getClName() === $this->made_by) {
			$sent = $this->convertClCmToNameCm($this->text_sent_to_cmlist);

			$vlist['text_sent_to_cmlist'] = array('M', $sent);
		} else {
			$sent = $this->getParentO()->nname;
		}

		// The author sees who has opened the message (the reader page turns this into chips).
		if ($this->getParentO()->getClName() === $this->made_by) {
			$status = $this->readStatusText();
			if ($status !== '') {
				$vlist['read_status_f'] = array('M', $status);
			}
		}

		$vlist['text_description'] = array('t', null);

		if (!$this->isRightParent()) {
			$vlist['__v_button'] = array();
		}

		return $vlist;
	}

	/** Recipient client names (without the class prefix) of this message. */
	function recipientNames()
	{
		$out = array();
		foreach (explode(',', (string) $this->text_sent_to_cmlist) as $cl) {
			$cl = trim($cl);
			if ($cl === '') {
				continue;
			}
			list($pclass, $pname) = getParentNameAndClass($cl);
			$out[$cl] = (string) $pname;
		}

		return $out;
	}

	/** "bob (read), jo_e (not read yet)": one entry per recipient, parsed by the reader page. */
	function readStatusText()
	{
		$parts = array();
		foreach ($this->recipientNames() as $cl => $name) {
			$parts[] = $name . ' (' . (exists_in_coma((string) $this->text_readby_cmlist, $cl) ? 'read' : 'not read yet') . ')';
		}

		return implode(', ', $parts);
	}

	/**
	 * Data for the inbox view of the Messages list (theme/js/atlas-messages.js): one record per
	 * message this account sent or received, newest first. Plain data only; the page joins it
	 * with the rows the legacy list printed (so paging, search and Delete keep working).
	 *
	 * @return list<array<string,mixed>>
	 */
	static function inboxData($parent, $max = 300)
	{
		$out = array();
		$me = $parent->getClName();
		$list = $parent->getList('smessage');
		if (!is_array($list)) {
			return $out;
		}
		krsort($list, SORT_NUMERIC);

		foreach ($list as $m) {
			if (count($out) >= $max) {
				break;
			}
			if (!is_object($m)) {
				continue;
			}
			try {
				$mine = ((string) $m->made_by === $me);
				$to = array_values($m->recipientNames());
				$sentTo = exists_in_coma((string) $m->text_sent_to_cmlist, $me);
				$readByMe = exists_in_coma((string) $m->text_readby_cmlist, $me);
				$readCount = 0;
				foreach ($m->recipientNames() as $cl => $name) {
					if (exists_in_coma((string) $m->text_readby_cmlist, $cl)) {
						$readCount++;
					}
				}
				$text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $m->text_description)));
				if (function_exists('mb_substr')) {
					$text = mb_substr($text, 0, 180, 'UTF-8');
				} else {
					$text = substr($text, 0, 180);
				}
				$out[] = array(
					'id' => (string) $m->nname,
					'subject' => (string) $m->subject,
					'snippet' => $text,
					'from' => (string) $m->getParentName('made_by'),
					'mine' => $mine,
					'to' => $to,
					'ts' => (int) $m->ddate,
					'unread' => ($sentTo && !$readByMe),
					'read' => $readCount,
				);
			} catch (Throwable $e) {
				continue;
			}
		}

		usort($out, static function (array $a, array $b): int {
			return [$b['ts'], (int) $b['id']] <=> [$a['ts'], (int) $a['id']];
		});

		return $out;
	}

	/** Prints the data island next to the legacy list (see do_list_class). */
	static function printListExtra($parent)
	{
		$data = self::inboxData($parent);
		$json = json_encode(
			array('me' => (string) $parent->nname, 'items' => $data),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
		);
		if (!is_string($json)) {
			return;
		}
		echo '<script type="application/json" id="kloxo-inbox-data">' . $json . '</script>';
	}

	static function getNameRep($q)
	{
		return "$q->nname ({$q->get__table()})";
	}

	static function add($parent, $class, $param)
	{
		global $login;

		$ticketconfig = $parent->getObject('ticketconfig');

		$cmlist = explode(',', $param['text_sent_to_cmlist']);
		$cl = $parent->getChildListFilter('L');

		foreach($cl as &$c) {
			$c = $parent->getChildNameFromDes($c);
			$child = $parent->getList($c);

			foreach((array) $child as $q) {
				if (!array_search_bool('--all-children--', $cmlist)) {
					if (array_search_bool(self::getNameRep($q), $cmlist)) {
						$list[$q->getClName()] = $q;
					}
				} else {
					$list[$q->getClName()] = $q;
				}
			}
		}

		if (empty($list) || !is_array($list)) {
			throw new lxException($login->getThrow('message_needs_a_recipient'), 'text_sent_to_cmlist');
		}

		$param['text_sent_to_cmlist'] = implode(',', array_keys($list));
		$param['text_sent_to_cmlist'] = "," . $param['text_sent_to_cmlist'] . ",";

		$param['ddate'] = time();
		$param['nname'] = getIncrementedValueFromTable("smessage", "nname");
		$param['made_by'] = $parent->getClName();
		$param['text_readby_cmlist'] = ",,";
		$param['name_made_by'] = $parent->nname;

		if (isOn($param['send_mail_f'])) {
			self::send_mail_to($list, $param);
		}

		return $param;
	}

	static function send_mail_to($list, $param)
	{
		$subject = "Message from {$param['name_made_by']}: {$param['subject']}";
		$message = $param['text_description'];

		$extra  = "";

		foreach($list as $l) {
			if ($l->contactemail) {
				$cm = $l->contactemail;

			//	$extra .= "Reply-To: {$cm}\n";

			//	lx_mail(null, $cm, $subject, $message, $extra);
				callInBackground('lx_mail', array(null, $cm, $subject, $message, $extra));
			}
		}
	}

	function canViewByLogin(): bool
	{
		global $login;

		if (!is_object($login) || !method_exists($login, 'getClName')) {
			return false;
		}
		$me = (string) $login->getClName();
		$made = isset($this->made_by) ? (string) $this->made_by : '';
		if ($made !== '' && $made === $me) {
			return true;
		}
		$sent = isset($this->text_sent_to_cmlist) ? (string) $this->text_sent_to_cmlist : '';

		return $sent !== '' && function_exists('exists_in_coma') && exists_in_coma($sent, $me);
	}

	function postRead()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$this->canViewByLogin()) {
			throw new lxException($login->getThrow('no_element'), '', (string) $this->nname);
		}

		if (exists_in_coma($this->text_sent_to_cmlist, $login->getClName())) {
			if (!exists_in_coma($this->text_readby_cmlist, $login->getClName())) {
				$this->text_readby_cmlist .= $login->getClName() . ",";
				$this->setUpdateSubaction('');
			}
		}
	}

	static function initThisListRule($parent, $class)
	{
		$res[] = array("made_by", '=', "'" . $parent->getClName() . "'");
		$res[] = 'OR';
		$res[] = array("text_sent_to_cmlist", 'LIKE', "'%," . $parent->getClName() .",%'");

		return $res;
	}
}
