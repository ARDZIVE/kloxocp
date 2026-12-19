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
	 * @return array<string,string>|null
	 */
	static function readMailboxMessage($file)
	{
		$file = (string) $file;
		$root = '/var/vmail';
		if (class_exists('KloxoBackup', false) || is_file(dirname(__DIR__, 2) . '/lib/php/kloxo_backup.php')) {
			if (!class_exists('KloxoBackup', false)) {
				include_once dirname(__DIR__, 2) . '/lib/php/kloxo_backup.php';
			}
			$root = KloxoBackup::mailRoot();
		}
		$real = realpath($file);
		$base = realpath($root);
		if ($real === false || $base === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real)) {
			return null;
		}
		$rows = array();
		// Reuse the list parser by reading this one file through the same fields.
		$fp = @fopen($real, 'r');
		if (!is_resource($fp)) {
			return null;
		}
		$row = array(
			'nname' => $file,
			'from' => '',
			'subject' => '[no subject]',
			'date' => '',
			'location' => basename(dirname(dirname($real))),
			'header' => '',
			'body' => '',
		);
		$inBody = false;
		while (!feof($fp)) {
			$line = fgets($fp);
			if ($line === false) {
				break;
			}
			if (!$inBody && ($line === "\n" || $line === "\r\n")) {
				$inBody = true;
				continue;
			}
			if ($inBody) {
				$row['body'] .= $line;
				continue;
			}
			$row['header'] .= $line;
			if (stripos($line, 'From:') === 0) {
				$row['from'] = trim(substr($line, 5));
			} elseif (stripos($line, 'Subject:') === 0) {
				$row['subject'] = trim(substr($line, 8));
			} elseif (stripos($line, 'Date:') === 0) {
				$row['date'] = trim(substr($line, 5));
			}
		}
		fclose($fp);

		return $row;
	}
}
