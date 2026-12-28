<?php


class Autoresponder extends Lxdb
{
	static $__desc = array("", "", "auto_responder");
	static $__desc_nname = array("n", "", "autoresponder_name", URL_SHOW);
	static $__desc_autores_name = array("n", "", "autoresponder_name", URL_SHOW);
	static $__desc_reply_subject = array("n", "", "subject_of_reply", URL_SHOW);
	static $__rewrite_nname_const = Array("autores_name", "parent_clname");
	static $__desc_status = array("e", "",  "s", URL_TOGGLE_STATUS);
	static $__desc_status_v_on = array("", "", "enabled");
	static $__desc_status_v_off = array("", "", "disabled");
	static $__desc_rule = array("", "", "request_text:request_text_in_subject");
	static $__desc_text_message = array("t", "", "message");

	static $__acdesc_update_update = array("", "", "edit");

	function createShowUpdateform()
	{
		$uform['update'] = null;

		return $uform;
	}

	function updateform($subaction, $param)
	{
		$vlist['autores_name'] = array('M', null);
	//	$vlist['rule'] = null;
		$vlist['text_message'] = null;

		return $vlist;
	}

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=show";
		$alist[] = "a=list&c=autoresponder";

		return $alist;
	}
	static function createListNlist($parent, $view)
	{
		$nlist['status'] = '3%';
		$nlist['autores_name'] = '25%';
		$nlist['reply_subject'] = '60%';
		$nlist['rule'] = '20%';

		return $nlist;
	}

	function display($val)
	{
		if ($val === 'rule') {
			if (!$this->rule) {
				return "Always Respond";
			}
		}

		return $this->$val;
	}

	static function add($parent, $class, $param)
	{
		$param = self::cleanAdd($param);
		$param['status'] = 'on';
		$param['parent_clname'] = $parent->getClName();

		return $param;
	}

	/**
	 * Trim and bound a new reply. Names stay short; the message is plain text.
	 *
	 * @param array $param
	 * @return array
	 */
	static function cleanAdd($param)
	{
		if (!is_array($param)) {
			$param = array();
		}
		$name = trim((string) ($param['autores_name'] ?? ''));
		$subject = trim((string) ($param['reply_subject'] ?? ''));
		$message = (string) ($param['text_message'] ?? '');
		$rule = trim((string) ($param['rule'] ?? ''));

		if ($name === '' || strlen($name) > 80 || preg_match('/[\x00-\x1f]|___/', $name)) {
			throw new lxException('Enter an autoresponder name');
		}
		if ($subject === '' || strlen($subject) > 200 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $subject)) {
			throw new lxException('Enter a subject of reply');
		}
		if (strlen($message) > 8000) {
			throw new lxException('The reply message is too long');
		}
		if (strlen($rule) > 200 || preg_match('/[\x00-\x1f]/', $rule)) {
			throw new lxException('The request text is too long');
		}

		$param['autores_name'] = $name;
		$param['reply_subject'] = $subject;
		$param['text_message'] = $message;
		$param['rule'] = $rule;

		return $param;
	}

	static function addform($parent, $class, $typetd = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$vlist['autores_name'] = null;

		$driverapp = $gbl->getSyncClass($parent->__masterserver, $parent->syncserver, 'autoresponder');

		if ($driverapp === 'sync') {
			$vlist['rule'] = null;
		}

		$vlist['reply_subject'] = null;

		$vlist['text_message'] = null;
		$ret['variable'] = $vlist;
		$ret['action'] = 'add';

		return $ret;
	}

	/**
	 * Old Add / Set / Enable pages open the combined Auto Responders screen.
	 */
	static function isLegacyStudioRequest($method, $action, $cname, $subaction)
	{
		if (strtoupper((string) $method) !== 'GET') {
			return false;
		}
		$action = strtolower((string) $action);
		$cname = strtolower((string) $cname);
		$subaction = strtolower((string) $subaction);

		if ($action === 'addform' && $cname === 'autoresponder') {
			return true;
		}
		if ($action === 'updateform' && in_array($subaction, array('autores', 'enable_autorespond', 'disable_autorespond'), true)) {
			return true;
		}
		if ($action === 'update' && in_array($subaction, array('enable_autorespond', 'disable_autorespond'), true)) {
			return true;
		}

		return false;
	}

	static function redirectLegacyPages()
	{
		global $ghtml;

		if (!is_object($ghtml) || !method_exists($ghtml, 'getFullUrl') || !method_exists($ghtml, 'print_redirect')) {
			return;
		}
		$method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET';
		// HtmlLib exposes frm_* through __get; isset() on those properties is false.
		$action = (string) $ghtml->frm_action;
		$cname = (string) $ghtml->frm_o_cname;
		$sa = (string) $ghtml->frm_subaction;
		if (!self::isLegacyStudioRequest($method, $action, $cname, $sa)) {
			return;
		}
		$url = (string) $ghtml->getFullUrl('a=list&c=autoresponder');
		if ($url === '') {
			return;
		}
		$ghtml->print_redirect($url);
		exit;
	}

	/**
	 * The list page object can arrive without autores_name / autorespond_status.
	 * Read the mailbox row when the loaded object does not carry the field.
	 */
	static function mailboxField($parent, $field)
	{
		$field = (string) $field;
		if ($field !== 'autores_name' && $field !== 'autorespond_status') {
			return '';
		}
		if (is_object($parent) && isset($parent->$field) && trim((string) $parent->$field) !== '') {
			$v = trim((string) $parent->$field);

			return $field === 'autorespond_status' ? strtolower($v) : $v;
		}
		$name = is_object($parent) && isset($parent->nname) ? (string) $parent->nname : '';
		if ($name === '' || !function_exists('db_get_value')) {
			return '';
		}
		try {
			$v = db_get_value('mailaccount', $name, $field);
		} catch (Throwable $e) {
			return '';
		}
		if (!is_string($v) && !is_numeric($v)) {
			return '';
		}
		$v = trim((string) $v);

		return $field === 'autorespond_status' ? strtolower($v) : $v;
	}

	/**
	 * @param object $parent Mailaccount
	 * @return list<array{nname:string,name:string,subject:string,message:string,rule:string,active:bool}>
	 */
	static function studioItems($parent)
	{
		$list = array();
		try {
			$got = $parent->getList('autoresponder');
			if (is_array($got)) {
				$list = $got;
			}
		} catch (Throwable $e) {
			$list = array();
		}
		if ($list === array() && isset($parent->autoresponder_l) && is_array($parent->autoresponder_l)) {
			$list = $parent->autoresponder_l;
		}

		$chosen = self::mailboxField($parent, 'autores_name');
		$items = array();
		foreach ($list as $key => $row) {
			if (!is_object($row)) {
				continue;
			}
			$nname = isset($row->nname) && (string) $row->nname !== '' ? (string) $row->nname : (string) $key;
			$name = isset($row->autores_name) && (string) $row->autores_name !== ''
				? (string) $row->autores_name : $nname;
			$rule = '';
			if (isset($row->rule) && trim((string) $row->rule) !== '') {
				$rule = trim((string) $row->rule);
			} elseif (isset($row->send_rule) && trim((string) $row->send_rule) !== '') {
				$rule = trim((string) $row->send_rule);
			}
			$items[] = array(
				'nname' => $nname,
				'name' => $name,
				'subject' => isset($row->reply_subject) ? (string) $row->reply_subject : '',
				'message' => isset($row->text_message) ? (string) $row->text_message : '',
				'rule' => $rule,
				'active' => ($chosen !== '' && ($chosen === $nname || $chosen === $name)),
			);
		}

		return $items;
	}

	static function studioShowsRule($parent, $items)
	{
		global $gbl;

		foreach ($items as $item) {
			if (($item['rule'] ?? '') !== '') {
				return true;
			}
		}
		try {
			if (is_object($gbl) && method_exists($gbl, 'getSyncClass')) {
				$driver = $gbl->getSyncClass($parent->__masterserver ?? null, $parent->syncserver ?? null, 'autoresponder');
				if ($driver === 'sync') {
					return true;
				}
			}
		} catch (Throwable $e) {
			return false;
		}

		return false;
	}

	/**
	 * One screen: sending switch, the reply in use, saved replies, and the composer.
	 *
	 * @param object $parent Mailaccount
	 */
	static function printStudio($parent)
	{
		global $ghtml;

		$h = static function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$items = self::studioItems($parent);
		$showRule = self::studioShowsRule($parent, $items);
		$on = self::mailboxField($parent, 'autorespond_status') === 'on';
		$mailbox = isset($parent->nname) ? (string) $parent->nname : '';
		$active = null;
		foreach ($items as $item) {
			if (!empty($item['active'])) {
				$active = $item;
				break;
			}
		}
		$csrf = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';

		echo '<div class="kloxo-ar" id="kloxo-ar">';
		echo '<header class="kar-hero">';
		echo '<div class="kar-hero-copy">';
		echo '<p class="kar-kicker">Reply desk</p>';
		echo '<h1 class="kar-title">' . $h($mailbox !== '' ? $mailbox : 'This mailbox') . '</h1>';
		if ($on && $active) {
			echo '<p class="kar-state is-on">Sending <b>' . $h($active['name']) . '</b></p>';
		} elseif ($on) {
			echo '<p class="kar-state is-on">Sending is on. Choose a reply.</p>';
		} elseif ($items === array()) {
			echo '<p class="kar-state">Save a reply, then turn sending on.</p>';
		} else {
			echo '<p class="kar-state">Sending is paused.</p>';
		}
		echo '</div>';
		self::printSendSwitch($csrf, $on, $on || $items !== array());
		echo '</header>';

		echo '<div class="kar-grid">';
		echo '<section class="kar-stage" aria-label="Replies">';
		if ($active) {
			echo '<article class="kar-air">';
			echo '<p class="kar-air-label">On air</p>';
			echo '<h2>' . $h($active['name']) . '</h2>';
			echo '<p class="kar-subject">' . $h($active['subject'] !== '' ? $active['subject'] : 'No subject') . '</p>';
			echo '<div class="kar-body">' . nl2br($h($active['message'] !== '' ? $active['message'] : 'No message yet.')) . '</div>';
			echo '<p class="kar-when">' . $h($active['rule'] !== '' ? 'When the subject contains ' . $active['rule'] : 'Always respond') . '</p>';
			echo '</article>';
		} elseif ($items !== array()) {
			echo '<article class="kar-air is-empty">';
			echo '<p class="kar-air-label">On air</p>';
			echo '<h2>No reply chosen</h2>';
			echo '<p class="kar-subject">Use one of the saved replies.</p>';
			echo '</article>';
		} else {
			echo '<article class="kar-air is-empty">';
			echo '<p class="kar-air-label">On air</p>';
			echo '<h2>Nothing saved yet</h2>';
			echo '<p class="kar-subject">Write the first reply on the right. It stays on this screen.</p>';
			echo '</article>';
		}

		if ($items !== array()) {
			echo '<ul class="kar-list">';
			foreach ($items as $item) {
				$cls = !empty($item['active']) ? 'kar-card is-active' : 'kar-card';
				echo '<li class="' . $cls . '">';
				echo '<div class="kar-card-copy">';
				echo '<strong>' . $h($item['name']) . '</strong>';
				echo '<span>' . $h($item['subject'] !== '' ? $item['subject'] : 'No subject') . '</span>';
				echo '<em>' . $h($item['rule'] !== '' ? $item['rule'] : 'Always') . '</em>';
				echo '</div>';
				echo '<div class="kar-card-actions">';
				if (!empty($item['active'])) {
					echo '<span class="kar-inuse">In use</span>';
				} else {
					self::printUseForm($csrf, $item['nname']);
				}
				self::printDeleteForm($csrf, $item['nname']);
				echo '</div>';
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</section>';

		echo '<section class="kar-compose" aria-label="New reply">';
		echo '<h2>New reply</h2>';
		echo '<form method="post" action="/display.php" class="kar-form">';
		self::printHiddenBase($csrf);
		echo '<input type="hidden" name="frm_action" value="add">';
		echo '<input type="hidden" name="frm_o_cname" value="autoresponder">';
		echo '<label>Name<input name="frm_autoresponder_c_autores_name" maxlength="80" required autocomplete="off"></label>';
		echo '<label>Subject of reply<input name="frm_autoresponder_c_reply_subject" maxlength="200" required autocomplete="off"></label>';
		if ($showRule) {
			echo '<label>Only when the subject contains<input name="frm_autoresponder_c_rule" maxlength="200" autocomplete="off" placeholder="Leave blank to always respond"></label>';
		}
		echo '<label>Message<textarea name="frm_autoresponder_c_text_message" rows="5" maxlength="8000"></textarea></label>';
		echo '<button type="submit" class="kar-save">Save reply</button>';
		echo '</form>';
		echo '</section>';
		echo '</div>';
		echo '</div>';
	}

	static function printHiddenBase($csrf)
	{
		global $ghtml;

		$h = static function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		echo '<input type="hidden" name="frm_token" value="' . $h($csrf) . '">';
		$path = array();
		if (is_object($ghtml) && isset($ghtml->__http_vars['frm_o_o']) && is_array($ghtml->__http_vars['frm_o_o'])) {
			$path = $ghtml->__http_vars['frm_o_o'];
		} elseif (is_object($ghtml) && isset($ghtml->frm_o_o) && is_array($ghtml->frm_o_o)) {
			$path = $ghtml->frm_o_o;
		}
		foreach ($path as $i => $step) {
			if (!is_array($step)) {
				continue;
			}
			$i = (int) $i;
			if (isset($step['class'])) {
				echo '<input type="hidden" name="frm_o_o[' . $i . '][class]" value="' . $h($step['class']) . '">';
			}
			if (isset($step['nname'])) {
				echo '<input type="hidden" name="frm_o_o[' . $i . '][nname]" value="' . $h($step['nname']) . '">';
			}
		}
		if (is_object($ghtml) && !empty($ghtml->frm_consumedlogin)) {
			echo '<input type="hidden" name="frm_consumedlogin" value="' . $h($ghtml->frm_consumedlogin) . '">';
		}
	}

	static function printSendSwitch($csrf, $on, $canToggle)
	{
		$h = static function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$on = (bool) $on;
		$canToggle = (bool) $canToggle;
		$subaction = $on ? 'disable_autorespond' : 'enable_autorespond';
		echo '<form method="post" action="/display.php" class="kar-switch-form">';
		self::printHiddenBase($csrf);
		echo '<input type="hidden" name="frm_action" value="update">';
		echo '<input type="hidden" name="frm_subaction" value="' . $h($subaction) . '">';
		echo '<label class="kloxo-switch-row kar-send">';
		echo '<input class="kloxo-switch" id="kar-send" role="switch" type="checkbox"'
			. ($on ? ' checked' : '')
			. ($canToggle ? ' onchange="this.form.submit()"' : ' disabled')
			. ($canToggle ? '' : ' title="Save a reply first"')
			. '>';
		echo '<span class="kloxo-switch-text">' . ($on ? 'On' : 'Off') . '</span>';
		echo '</label>';
		echo '<noscript><button type="submit" class="kar-send-save"'
			. ($canToggle ? '' : ' disabled') . '>Save</button></noscript>';
		echo '</form>';
	}

	static function printUseForm($csrf, $nname)
	{
		$h = static function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		echo '<form method="post" action="/display.php" class="kar-use-form">';
		self::printHiddenBase($csrf);
		echo '<input type="hidden" name="frm_action" value="update">';
		echo '<input type="hidden" name="frm_subaction" value="autores">';
		echo '<input type="hidden" name="frm_mailaccount_c_autores_name" value="' . $h($nname) . '">';
		echo '<button type="submit" class="kar-use">Use</button>';
		echo '</form>';
	}

	static function printDeleteForm($csrf, $nname)
	{
		$h = static function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		echo '<form method="post" action="/display.php" class="kar-del-form">';
		self::printHiddenBase($csrf);
		echo '<input type="hidden" name="frm_action" value="delete">';
		echo '<input type="hidden" name="frm_o_cname" value="autoresponder">';
		echo '<input type="hidden" name="frm_accountselect" value="' . $h($nname) . '">';
		echo '<button type="submit" class="kar-del">Delete</button>';
		echo '</form>';
	}
}
