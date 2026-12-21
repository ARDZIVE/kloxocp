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

	/** Page size that lists every message in the mailbox. */
	const PAGE_ALL = 99999;

	/** Set when initThisList already returned one page. */
	public static bool $paged = false;

	public static int $pageTotal = 0;

	static function perPage()
	{
		return 50;
	}

	static function pageSizes()
	{
		return array(25, 50, 100, 200, self::PAGE_ALL);
	}

	static function pageSizeLabel($n)
	{
		return ((int) $n >= self::PAGE_ALL) ? 'All' : (string) (int) $n;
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
		foreach (array('from', 'subject', 'date', 'header', 'body', 'location') as $k) {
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
		self::$paged = false;
		self::$pageTotal = 0;
		$mailbox = (is_object($parent) && isset($parent->nname)) ? (string) $parent->nname : '';
		$filter = (is_object($parent) && method_exists($parent, 'getFilterForThis'))
			? $parent->getFilterForThis($class) : array();
		if (!is_array($filter)) {
			$filter = array();
		}
		$pagesize = isset($filter['pagesize']) ? (int) $filter['pagesize'] : (int) self::perPage();
		$pagenum = isset($filter['pagenum']) ? (int) $filter['pagenum'] : 1;
		if ($pagesize < 1) {
			$pagesize = (int) self::perPage();
		}
		if ($pagesize > self::PAGE_ALL) {
			$pagesize = self::PAGE_ALL;
		}
		if ($pagenum < 1) {
			$pagenum = 1;
		}
		$offset = $pagesize * ($pagenum - 1);
		$search = isset($filter['searchstring']) ? (string) $filter['searchstring'] : '';
		$sortby = isset($filter['sortby']) ? (string) $filter['sortby'] : 'nname';
		$sortdir = isset($filter['sortdir']) ? (string) $filter['sortdir'] : 'asc';
		// The qmail mailcontent driver is gone, and Switch Program has no
		// pg_mailcontent, so the old driver call always returned an empty list.
		$page = null;
		if (function_exists('rl_exec_get')) {
			// The panel user cannot read /var/vmail. A backend miss must not
			// fall through to a local scan and look like an empty mailbox.
			$res = rl_exec_get(null, 'localhost', array('Mailcontent', 'listMailboxPage'), array($mailbox, $offset, $pagesize, $search, $sortby, $sortdir), false);
			if (is_array($res) && isset($res['rows']) && is_array($res['rows'])) {
				$page = $res;
			}
		}
		if (!is_array($page)) {
			$page = self::listMailboxPage($mailbox, $offset, $pagesize, $search, $sortby, $sortdir);
		}
		self::$pageTotal = (int) ($page['total'] ?? 0);
		self::$paged = true;

		return is_array($page['rows'] ?? null) ? $page['rows'] : array();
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
	 * One pager page. Runs on kloxo-backend so the panel does not read every message.
	 *
	 * @return array{total:int,rows:list<array<string,string>>}
	 */
	static function listMailboxPage($mailbox, $offset, $limit, $search = '', $sortby = 'nname', $sortdir = 'asc')
	{
		if (!class_exists('KloxoBackup', false)) {
			$kb = dirname(__DIR__, 2) . '/lib/php/kloxo_backup.php';
			if (is_file($kb)) {
				include_once $kb;
			}
		}
		if (!class_exists('KloxoBackup', false)) {
			return array('total' => 0, 'rows' => array());
		}

		return KloxoBackup::listMailboxPage((string) $mailbox, (int) $offset, (int) $limit, (string) $search, (string) $sortby, (string) $sortdir);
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
			&& preg_match('#^([^/]+)/([^/]+)/(?:Maildir/|(?:cur|new)/|\.[^/]+/)#', substr($path, strlen($root)), $m) === 1) {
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
			'location' => 'Maildir',
			'header' => '',
			'body' => (string) ($got['text'] ?? ''),
		);
	}
}
