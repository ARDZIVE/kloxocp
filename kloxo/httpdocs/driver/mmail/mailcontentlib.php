<?php

class Mailcontent extends Lxclass 
{
	static $__desc = array("", "",  "mail");
	static $__desc_nname = array("", "",  "mail");
	static $__desc_location = array("", "",  "location");
	static $__desc_subject = array("", "",  "subject", "a=show");
	static $__desc_from = array("", "",  "from", "a=show");
	static $__desc_body = array("", "",  "body");
	static $__desc_header = array("", "",  "header");
	static $__desc_date = array("", "",  "date");
	static $__acdesc_update_edit = array("", "",  "Content");
	static $__acdesc_list = array("", "",  "spam_training");

	static function defaultSort() { return 'date'; }
	static function defaultSortDir() { return 'desc'; }

	/**
	 * The list used to keep the hidden nname/asc default in the session.
	 * Treat that as unset so Spam Training opens newest first.
	 */
	static function normalizeListSort(&$sortby, &$sortdir)
	{
		$sortby = (string) $sortby;
		$sortdir = (string) $sortdir;
		if ($sortby === '' || $sortby === 'nname') {
			$sortby = 'date';
			$sortdir = 'desc';
		}
		if ($sortdir !== 'asc' && $sortdir !== 'desc') {
			$sortdir = 'desc';
		}
	}

	function display($var)
	{
		if ($var === 'date') {
			if (isset($this->datetext) && (string) $this->datetext !== '') {
				return (string) $this->datetext;
			}
			if (isset($this->date) && is_numeric($this->date) && (int) $this->date > 0
				&& function_exists('lxgettime')) {
				return lxgettime((int) $this->date);
			}

			return isset($this->date) ? (string) $this->date : '';
		}

		return parent::display($var);
	}

	function get()
	{
		$file = str_replace(array('_s_coma_s_', '_s_colon_s_'), array(',', ':'), (string) $this->nname);
		$row = null;
		if (function_exists('rl_exec_get')) {
			try {
				$row = rl_exec_get(null, 'localhost', array('Mailcontent', 'readMailboxMessage'), array($file));
			} catch (Throwable $e) {
				$row = null;
			}
		}
		if (!is_array($row)) {
			$row = self::readMailboxMessage($file);
		}
		if (!is_array($row)) {
			return;
		}
		foreach (array('from', 'subject', 'date', 'datetext', 'header', 'body', 'location') as $k) {
			if (isset($row[$k])) {
				$this->$k = $row[$k];
			}
		}
	}
	function write() {}

	function createShowUpdateform()
	{
		$uflist['edit'] = null;

		return $uflist;
	}

	function getId()
	{
		return basename($this->nname);
	}

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=show";

		$alist[] = "a=list&c=$class";
		$alist[] = "a=update&sa=clear_spam_db";

		return $alist;
	}

	function updateform($subaction, $param)
	{
		$vlist['from'] = array('M', $this->from);
		$vlist['subject'] = array('M', $this->subject);
		$vlist['header'] = array('T', $this->header);
	//	$vlist['body'] = array('T', $this->body);
		$vlist['__v_button'] = array();

		return $vlist;
	}

	static function createListBlist($object, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($login->isAdmin()) {
			$blist[] = array('a=update&sa=train_as_system_spam');
			$blist[] = array('a=update&sa=train_as_system_ham');
		}

		$blist[] = array("a=update&sa=train_as_spam");
		$blist[] = array("a=update&sa=train_as_ham");

		return $blist;
	}
	static function createListNlist($parent, $view)
	{
		$nlist['location'] = '10%';
		$nlist['from'] = '10%';
		$nlist['date'] = '10%';
		$nlist['subject'] = '70%';

		return $nlist;
	}

	static function initThisListRule($parent, $class) { return null; }

	static function initThisList($parent, $class)
	{
		$mailbox = (is_object($parent) && isset($parent->nname)) ? (string) $parent->nname : '';
		// The qmail mailcontent driver is gone, and Switch Program has no
		// pg_mailcontent, so the old driver call always returned an empty list.
		if (function_exists('rl_exec_get')) {
			try {
				$res = rl_exec_get(null, 'localhost', array('Mailcontent', 'listMailboxMessages'), array($mailbox));
				if (is_array($res)) {
					return $res;
				}
			} catch (Throwable $e) {
				log_log('error', 'spam training list: ' . $e->getMessage());
			}
		}

		return self::listMailboxMessages($mailbox);
	}

	/**
	 * @return list<array<string,string>>
	 */
	static function listMailboxMessages($mailbox)
	{
		if (!class_exists('KloxoBackup', false)) {
			$kb = dirname(__DIR__, 2) . '/lib/php/kloxo_backup.php';
			if (is_file($kb)) {
				include_once $kb;
			}
		}
		if (!class_exists('KloxoBackup', false)) {
			return array();
		}

		return KloxoBackup::listMailboxMessages((string) $mailbox);
	}

	/**
	 * Full message for the Spam Training modal. Runs as root on kloxo-backend.
	 *
	 * @return array<string,mixed>
	 */
	static function readForView($mailbox, $file)
	{
		if (!class_exists('KloxoMailView', false)) {
			include_once dirname(__DIR__, 2) . '/lib/php/kloxo_mailview.php';
		}
		if (!class_exists('KloxoMailView', false)) {
			return array('ok' => false, 'error' => 'message_unreadable');
		}

		return KloxoMailView::read((string) $mailbox, (string) $file);
	}

	/**
	 * @return array<string,string>|null
	 */
	static function readMailboxMessage($file)
	{
		$file = (string) $file;
		if (!class_exists('KloxoMailView', false)) {
			include_once dirname(__DIR__, 2) . '/lib/php/kloxo_mailview.php';
		}
		$path = str_replace('\\', '/', KloxoMailView::decodeToken($file));
		$mailbox = '';
		if (!class_exists('KloxoBackup', false)) {
			include_once dirname(__DIR__, 2) . '/lib/php/kloxo_backup.php';
		}
		$root = class_exists('KloxoBackup', false) ? rtrim(str_replace('\\', '/', KloxoBackup::mailRoot()), '/') . '/' : '';
		if ($root !== '' && str_starts_with($path, $root)
			&& preg_match('#^([^/]+)/([^/]+)/Maildir/#', substr($path, strlen($root)), $m) === 1) {
			$user = $m[2];
			if (str_contains($user, '@')) {
				$user = explode('@', $user, 2)[0];
			}
			$mailbox = strtolower($user . '@' . $m[1]);
		}
		if ($mailbox === '' || !class_exists('KloxoMailView', false)) {
			return null;
		}
		$got = KloxoMailView::read($mailbox, $file);
		if (empty($got['ok'])) {
			return null;
		}

		return array(
			'nname' => $file,
			'from' => (string) ($got['from'] ?? ''),
			'subject' => (string) ($got['subject'] ?? '[no subject]'),
			'date' => (string) ($got['date'] ?? ''),
			'datetext' => (string) ($got['date'] ?? ''),
			'location' => 'Maildir',
			'header' => '',
			'body' => (string) ($got['text'] ?? ''),
		);
	}
}
