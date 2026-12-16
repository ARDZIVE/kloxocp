<?php

class FormVar
{
	function __get($key)
	{
		return null;
	}
}

#[AllowDynamicProperties]
class HtmlLib
{
	public $__message;

	static function checkForScript($value)
	{
		// [FIXME] replace this function with a sanitization method applied on request data
		// we can use the htmlpurifier project if we need to display html or htmlspecialchars to display text
		// for now we limit to log the attempt and stop the script

		if (csa($value, "<") || csa($value, ">") || csa($value, "(") || csa($value, ")")) {
			log_security("XSS attempt: $value");

			exit;
		}

		if (csa($value, "'")) {
			log_security("SQL injection attempt: $value");

			exit;
		}
	}

	/**
	 * JSON-encode a string for safe use inside a JS call in an HTML attribute (security RR4).
	 */
	static function jsString($value): string
	{
		$j = json_encode(
			(string) $value,
			JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
		);

		return is_string($j) && $j !== '' ? $j : '""';
	}

	/**
	 * Allow-listed HTML target=… (and rel for _blank). Accepts bare names,
	 * target="_blank", and kloxo_pma_link_attrs()-style strings that also
	 * carry rel="noopener noreferrer" (list/tile parsers used to drop those).
	 */
	static function linkTargetAttr($target): string
	{
		$t = is_string($target) ? trim($target) : '';
		if ($t === '') {
			return '';
		}
		$name = '';
		if (preg_match(
			'/(?:^|\s)target\s*=\s*["\']?(mainframe|_blank|_self|_top|_parent|[A-Za-z0-9_-]+)["\']?/i',
			$t,
			$m
		)) {
			$name = (string) $m[1];
		} elseif (preg_match('/^(mainframe|_blank|_self|_top|_parent|[A-Za-z0-9_-]+)$/i', $t, $m)) {
			$name = (string) $m[1];
		}
		if ($name === '' || !preg_match('/^(mainframe|_blank|_self|_top|_parent|[A-Za-z0-9_-]+)$/i', $name)) {
			return '';
		}
		$attr = 'target="' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		if (strcasecmp($name, '_blank') === 0) {
			$attr .= ' rel="noopener noreferrer"';
		}

		return $attr;
	}

	function __construct()
	{
		global $gbl, $sgbl;

		$tmp = array_merge($_GET, $_POST); // [FIXME] We should use $tmp = $_REQUEST;

		if (isset($tmp['frm_o_o']) && $tmp['frm_o_o']) {
			ksort($tmp['frm_o_o']); // [FIXME] Why order? useless?

			foreach ($tmp['frm_o_o'] as $k => $v) {
				if (isset($k)) {
					self::checkForScript($k);
				}

				if (isset($v['class'])) {
					self::checkForScript($v['class']);
				}

				if (isset($v['nname'])) {
					self::checkForScript($v['nname']);
				}
			}
		}

		if (isset($tmp['frm_dttype']) && $tmp['frm_dttype']) {
			foreach ($tmp['frm_dttype'] as $k => $v) if (isset($v)) {
				self::checkForScript($v);
			}
		}

		if (isset($tmp['frm_accountselect'])) {
			self::checkForScript($tmp['frm_accountselect']);
		}

		if (isset($tmp['frm_hpfilter'])) {
			foreach ($tmp['frm_hpfilter'] as $k => $v) {
				if (is_array($v)) {
					foreach ($v as $kk => $vv) {
						self::checkForScript($vv);
					}
				}
			}
		}

		if (isset($tmp['frm_action'])) {
			self::checkForScript($tmp['frm_action']);
		}
		if (isset($tmp['frm_subaction'])) {
			self::checkForScript($tmp['frm_subaction']);
		}
		if (isset($tmp['frm_o_cname'])) {
			self::checkForScript($tmp['frm_o_cname']);
		}

		$hvar = array();

		$this->nname = 'html';

		$gbl->frm_ev_list = null;

		if (isset($tmp['frm_ev_list'])) {
			$gbl->frm_ev_list = $tmp['frm_ev_list'];
			unset($tmp['frm_ev_list']);
		}

		foreach ($tmp as $key => $value) {
			if (char_search_a($key, "_aaa_")) {
				$arvar = substr($key, 0, strpos($key, "_aaa_"));
				$arkey = substr($key, strpos($key, "_aaa_") + 5);
				$arval = $value;

				if (!csa($arvar, "password") && !csa($arvar, "text")) {
					$hvar[$arvar][$arkey] = $arval;
				} else {
					$hvar[$arvar][$arkey] = $arval;
				} // [FIXME] Same behaviour?
			} else {
				if (!is_array($value)) {
					if (!csa($key, "password") && !csa($key, "text")) {
						$hvar[$key] = $value;
					} else {
						$hvar[$key] = $value;
					} // [FIXME] Same behaviour?

				} else {
					$hvar[$key] = $value;
				}
			}
		}

		//FIXME: HACK.. fixing the quota variables from arrays to strings. Moving teh unlimited to the value itself.
		foreach ($hvar as $key => $val) {
			if (csa($key, '_c_priv_s_')) {
				if (!is_array($val)) {
					continue;
				}

				if (cse($key, "_flag")) {
					if (isset($val['checked'])) {
						$hvar[$key] = $val['checked'];
					} else {
						$hvar[$key] = $val['checkname'];
					}

					continue;
				}

				if (isset($val['unlimited'])) {
					$hvar[$key] = "Unlimited";
				} else {
					if (cse($key, "_time")) {
						$hvar[$key] = mktime(0, 0, 0, $val['month'], $val['day'], $val['year']);
					} else {
						if ($val['quotaname'] !== "") {
							$hvar[$key] = $val['quotaname'];
						} else {
							$hvar[$key] = $val['quotamax'];
						}
					}
				}
			}
		}

		foreach ($hvar as $key => $val) {
			if (is_array($val)) {

				if (isset($val['selectandvaluecheckname']) || isset($val['selectandvaluecheckhidden'])) {
					if (isset($val['selectandvaluecheckname'])) {
						$hvar[$key] = $val['selectandvaluecheckname'];
					} else {
						$hvar[$key] = $val['selectandvaluecheckhidden'];
					}
				}

				if (isset($val['checked']) || isset($val['checkname'])) {
					if (isset($val['checked'])) {
						$hvar[$key] = $val['checked'];
					} else {
						$hvar[$key] = $val['checkname'];
					}
				}
			}
		}

		$this->__http_vars = $hvar;
	}

	function do_url_decode(&$hvar)
	{
		foreach ($hvar as $key => &$value) {
			if (is_array($value)) {
				foreach ($value as $k => &$v) {
					if (is_array($v)) {
						foreach ($v as $nk => &$nv) {
							$nv = urldecode($nv);
						}
					} else {
						$v = urldecode($v);
					}
				}
			} else {
				$value = urldecode($value);
			}
		}
	}

	function getpath($key)
	{
		return $this->__path[$key];
	}

	function gfrm($key)
	{
		return (isset($this->__http_vars[$key])) ? $this->__http_vars[$key] : null;
	}

	function cgi($key)
	{
		return (isset($this->__http_vars[$key])) ? $this->__http_vars[$key] : null;
	}

	function isSelectShow()
	{
		$action = isset($this->frm_action) ? (string) $this->frm_action : '';

		return (strtolower($action) === 'selectshow');
	}

	function get_htmlvar_details($key, &$class, &$variable, &$extra, &$value)
	{
		$string = $key;

		if (char_search_a($string, "_v_")) {
			$value = substr($string, strpos($string, "_v_") + 3);
			$string = substr($string, 0, strpos($string, "_v_"));
		}

		if (char_search_a($string, "_t_")) {
			$extra = substr($string, strpos($string, "_t_") + 3);
			$string = substr($string, 0, strpos($string, "_t_"));
		}

		if (char_search_a($string, "_c_")) {
			$variable = substr($string, strpos($string, "_c_") + 3);
			$string = substr($string, 0, strpos($string, "_c_"));
		}

		$class = substr($string, 4);
	}

	function getcgikey($key)
	{
		$nkey = substr($key, 4);
		$nkey = "_cgi_" . $nkey;

		return $nkey;
	}

	function getformkey($key)
	{
		$nkey = substr($key, 5);
		$nkey = "frm_" . $nkey;

		return $nkey;
	}

	function __get($key)
	{
		if (char_search_beg($key, "__path")) {
			dprint("Trying to access Path Variable in html $key");
		}

		if (char_search_beg($key, "__var")) {
			dprint("Trying to access Var Variable in html $key");
		}

		if (char_search_beg($key, "__c")) {
			dprint("Trying to access __c Variable in html $key");
		}

		$newkey = $key;

		if (!isset($this->__http_vars[$newkey])) {
			return null;
		}

		$v = $this->__http_vars[$newkey];

		if (is_array($v)) {
			foreach ($v as $kk => $vv) {
				$nv[$kk] = $vv;
			}
		} else {
			$nv = $v;
		}

		return $v;
	}

	function get_server_string($object)
	{
		if (!$object->isLocalhost() && $object->syncserver != $object->nname) {
			return "(on $object->syncserver)";
		}

		return null;
	}

	function print_info_block($obj, $ilist)
	{
		// Escaped info block labels/ids (security LLL1).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$headDesc = $esc(get_description($obj));
		$headId = $esc($obj->getId());
?>

		<table class="tableheader" width="95%">
			<tr align="right">
				<td>
					<b><?= $headDesc ?> Info for <?= $headId ?></b>
				</td>
			</tr>
		</table>

		<table cellpadding="0" cellspacing="0" border="0" width="70%" align="center">
			<tr height="20">
<?php
		$class = get_class($obj);

		foreach ($ilist as $i) {
			$desc = "__desc_$i";
			$descr = get_classvar_description($class, $desc);
			$descr[2] = getNthToken($descr[2], 1);
			$labEsc = $esc($descr[2] ?? '');
			$valEsc = $esc($obj->display($i));
?>

				<td width="16%" align="left">
					<span style="color: #b33;"><b><?= $labEsc ?>: <?= $valEsc ?></b></span>
				</td>
<?php

		}
?>

			</tr>
		</table>
<?php
	}

	function whichTabSelect($alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$psuedourl = null;
		$target = null;
		$img_path = $login->getSkinDir();

		$imgtop = $img_path . '/images/top_line.gif';

		$buttonpath = get_image_path();

		$ret = array();
		foreach ((array) $alist as $key => $url) {
			$check = $this->compare_urls("display.php?{$this->get_get_from_current_post(null)}", $url);
			$ret[$key] = $check;
		}

		return $ret;
	}

	function print_tab_block($alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_array($alist) || $alist === array()) {
			return;
		}

		$skin_name = 'simplicity';
		try {
			if (isset($login) && is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && !empty($sp->skin_name)) {
					$skin_name = $sp->skin_name;
				}
			}
		} catch (Throwable $e) {
			$skin_name = 'simplicity';
		}

		// MR -- because 'default' skin removed
		if ($skin_name === 'default' || $skin_name === '' || $skin_name === null) {
			$skin_name = 'simplicity';
		}

		$path = getLinkCustomfile("theme", "tab_{$skin_name}.php");
		if (!is_file($path)) {
			$path = getLinkCustomfile("theme", "tab_simplicity.php");
		}
		if (!is_file($path)) {
			return;
		}

		include_once $path;

		if (!function_exists('print_tab_block_start')) {
			return;
		}

		try {
			print_tab_block_start($alist);
		} catch (Throwable $e) {
			log_log("error", "print_tab_block: " . $e->getMessage());
		}
	}

	function compare_urls($a, $b)
	{
		$rvar = array("frm_o_o", "frm_dttype", "frm_o_nname", "frm_o_parent", "frm_action", "frm_o_cname", "frm_subaction");

		$this->get_post_from_get($a, $path, $pa);
		$this->get_post_from_get($b, $path, $pb);

		if (isset($pb["frm_o_cname"])) {
			if (exec_class_method($pb['frm_o_cname'], "consumeUnderParent")) {
				if ($pb['frm_action'] === 'list') {
					$pb["frm_o_cname"] = null;
					$pb['frm_action'] = 'show';
				}
			}
		}

		foreach ($rvar as $k) {
			if (!isset($pa[$k])) {
				$pa[$k] = null;
			}

			if (!isset($pb[$k])) {
				$pb[$k] = null;
			}
		}

		foreach ($rvar as $k) {
			if ($pa[$k] != $pb[$k]) {
				return false;
			}
		}

		return true;
	}

	function print_object_action_block($obj, $alist, $num)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$syncserver = $this->get_server_string($obj);

		$buttonpath = get_image_path();

		$image = $this->get_image($buttonpath, '', 'resource', '.gif');
		$this->print_action_block($obj, $obj->get__table(), $alist, $num);
	}

	function create_action_block($class, $alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$alist) {
			return array();
		}

		$title = "main";
		$i = 0;
		$n = 0;
		$ret = array();

		foreach ($alist as $k => $a) {
			if (csb($k, "__title")) {
				$title = $k;
				$ret[$k][$k] = $a;
			}

			$ret[$title][$k] = $a;
			$ret[$title]['open'] = true;
		}

		if (isset($login->boxpos["{$class}_show"])) {
			foreach ($login->boxpos["{$class}_show"] as $k => $v) {
				if (!isset($ret[$k])) {
					continue;
				}

				$nret[$k] = $ret[$k];
				$nret[$k]['open'] = $v;
			}

			foreach ($ret as $k => $v) {
				if (!isset($nret[$k])) {
					$nret[$k] = $ret[$k];
				}
			}
		} else {
			$nret = $ret;
		}

		return isset($nret) ? $nret : $ret;
	}

	function print_style_desktop()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$skindir = $login->getSkinDir();
		// Hex-only skin colour (security III5).
		$col = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
		if ($col === '' || (strlen($col) !== 3 && strlen($col) !== 6 && strlen($col) !== 8)) {
			$col = 'aaa';
		}
		// [FIXME] Put this css code on a file, NOT inline

		$img_url = $this->get_expand_url();
?>

		<style type="text/css">
			.expanded a:hover {
				cursor: pointer;
			}

			.trigger a:hover {
				cursor: pointer;
			}

			.trigger {
				cursor: pointer;
				background: #edc <?= $img_url ?>;

				border: 1px solid #<?=$col?>;
			}

			.expanded {
				cursor: pointer;
				background: #edc <?= $img_url ?>;

				border: 1px solid #<?=$col?>;
			}

			.show {
				position: static;
				display: table;
			}

			.hide {
				position: absolute;
				left: -999em;
				height: 1px;
				width: 100px;
				overflow: hidden;
			}

			body {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				color: #333;
			}

			#boundary {
				border-left: 1px solid #<?=$col?>;
				border-right: 1px solid #<?=$col?>;
				border-bottom: 1px solid #<?=$col?>;
			}

			a {
				color: #369;
			}

			h1 {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				font-size: 130%;
				border-bottom: 1px solid #999;
			}

			h2 {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				font-size: 115%;
				color: #036;
				background: #edc <?= $img_url ?>;

				margin-bottom: 0
			}

			h3 {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				font-size: 100%;
			}

			p code {
				font-size: 110%;
				color: #666;
				font-weight: bold;
			}

			pre {
				background: #eee;
				padding: .5em 1em;
				border: 1px solid #<?=$col?>;
			}

			h1 code, h2 code, h3 code {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
			}

			h1 code {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
			}

			#header {
				background: #69c;
				border-top: 1px solid #9cf;
				border-bottom: 1px solid #369;
			}

			#content {
				font-size: 90%;
			}

			#download {
				position: absolute;
				top: 9em;
				width: 15em;
				right: 4em;
			}

			#download ul {
				background: #ccf;
				padding: .5em 0 .5em 1.5em;
			}

			#download h2 {
				background: #369;
				color: #fff;
				font-size: 90%;
				padding: 0.5em;
				margin: .5em 0 0 0;
				border-bottom: 1px solid #036;
				border-right: 1px solid #036;
				border-top: 1px solid #69c;
				border-left: 1px solid #<?=$col?>;
			}

			#download li {
				list-style-type: square;
			}

			#header a img {
				padding: 5px 1em;
			}

			img {
				border: 0;
			}
		</style>
<?php
	}

	function print_style_home()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$skindir = $login->getSkinDir();
		// Hex-only skin colour (security III5).
		$col = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
		if ($col === '' || (strlen($col) !== 3 && strlen($col) !== 6 && strlen($col) !== 8)) {
			$col = 'aaa';
		}
		// [FIXME] Put this css code on a file, NOT inline

		$img_url = $this->get_expand_url();
?>

		<style type="text/css">
			.expanded a:hover {
				cursor: pointer;
			}

			.trigger a:hover {
				cursor: pointer;
			}

			.trigger {
				cursor: pointer;
				background: #edc <?= $img_url ?>;

				border: 1px solid #<?=$col?>;
				height: 25px;
			}

			.expanded {
				cursor: pointer;
				background: #edc <?= $img_url ?>;

				border: 1px solid #<?= $col ?>;
				height: 25px;
			}

			.show {
				position: static;
				display: table;
			}

			.hide {
				position: absolute;
				left: -999em;
				height: 1px;
				width: 100px;
				overflow: hidden;
			}

			body {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				color: #333;
				margin: 0;
				padding: 0;
			}

			#boundary {
				margin-left: 20px;
				margin-right: 100px;
				border-left: 1px solid #<?=$col?>;
				border-right: 1px solid #<?=$col?>;
				border-bottom: 1px solid #<?=$col?>;
			}

			a {
				color: #369;
			}

			h1 {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				font-size: 130%;
				border-bottom: 1px solid #999;
			}

			h2 {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				font-size: 130%;
				color: #036;
				background: #edc <?= $img_url ?>;

				margin-bottom: 10px;
				margin-top: 10px
			}

			h3 {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				font-size: 100%;
			}

			p code {
				font-size: 110%;
				color: #666;
				font-weight: bold;
			}

			pre {
				background: #eee;
				padding: .5em 1em;
				border: 1px solid #<?=$col?>;
			}

			h1 code, h2 code, h3 code {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
			}

			h1 code {
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
			}

			#header {
				padding: 0;
				left: 0;
				top: 0;
				background: #69c;
				margin: 0;
				border-top: 1px solid #9cf;
				border-bottom: 1px solid #369;
			}

			#content {
				font-size: 90%;
				margin-top: 0;
			}

			#download {
				position: absolute;
				top: 9em;
				width: 15em;
				right: 4em;
			}

			#download ul {
				background: #ccf;
				margin: 0;
				padding: .5em 0 .5em 1.5em;
			}

			#download h2 {
				background: #369;
				color: #fff;
				font-size: 90%;
				padding: 0 .5em;
				margin: .5em 0 0 0;
				border-bottom: 1px solid #036;
				border-right: 1px solid #036;
				border-top: 1px solid #69c;
				border-left: 1px solid #<?=$col?>;
			}

			#download li {
				list-style-type: square;
			}

			#header a img {
				border: 0;
				padding: 5px 1em;
			}
		</style>
<?php
	}

	function print_domcollapse($sel)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$skinget = $login->getSkinDir();

		if ($sel == "des") {
			$style = $this->print_style_desktop();
		}

		if ($sel == "hom") {
			$style = $this->print_style_home();
		}
?>

		<script type="text/javascript">
			dc = {
				triggerElements: '*', // elements to trigger the effect
				parentElementId: null, // ID of the parent element (keep null if none)
				uniqueCollapse: false, // is set to true only one element can be open at a time

				// CSS class names
				trigger: 'trigger',
				triggeropen: 'expanded',
				hideClass: 'hide',
				showClass: 'show',
				// pictures and text alternatives
				closedPic: '<?=$skinget?>/images/plus.gif',
				closedAlt: 'expand section',
				openPic: '<?=$skinget?>/images/minus.gif',
				openAlt: 'collapse section',
				right: 'right',
				center: 'center',

				init: function (e) {
					var temp;
					if (!document.getElementById || !document.createTextNode) {
						return;
					}
					if (!dc.parentElementId) {
						temp = document.getElementsByTagName(dc.triggerElements);
					} else if (document.getElementById(dc.parentElementId)) {
						temp = document.getElementById(dc.parentElementId).getElementsByTagName(dc.triggerElements);
					} else {
						return;
					}
					dc.tempLink = document.createElement('a');
					dc.tempLink.setAttribute('href', '#');
					dc.tempLink.appendChild(document.createElement('img'));
					for (var i = 0; i < temp.length; i++) {
						if (dc.cssjs('check', temp[i], dc.trigger) || dc.cssjs('check', temp[i], dc.triggeropen)) {
							dc.makeTrigger(temp[i], e);
						}
					}
				},
				makeTrigger: function (o, e) {
					var tl = dc.tempLink.cloneNode(true);
					var tohide = o.nextSibling;
					while (tohide.nodeType != 1) {
						tohide = tohide.nextSibling;
					}
					o.tohide = tohide;
					if (!dc.cssjs('check', o, dc.triggeropen)) {
						dc.cssjs('add', tohide, dc.hideClass);
						tl.getElementsByTagName('img')[0].setAttribute('align', dc.right);
						tl.getElementsByTagName('img')[0].setAttribute('src', dc.closedPic);
						tl.getElementsByTagName('img')[0].setAttribute('alt', dc.closedAlt);
						tl.getElementsByTagName('img')[0].setAttribute('title', dc.closedAlt);
						//o.setAttribute('title',dc.closedAlt);
					} else {
						dc.cssjs('add', tohide, dc.showClass);
						tl.getElementsByTagName('img')[0].setAttribute('align', dc.right);
						tl.getElementsByTagName('img')[0].setAttribute('src', dc.openPic);
						tl.getElementsByTagName('img')[0].setAttribute('alt', dc.openAlt);
						tl.getElementsByTagName('img')[0].setAttribute('title', dc.openAlt);
						//o.setAttribute('title',dc.openAlt);
						dc.currentOpen = o;
					}

					o.insertBefore(tl, o.firstChild);
					dc.addEvent(tl, 'click', dc.addCollapse, false);
					// Safari hacks
					tl.onclick = function() {
						return false;
					};
					o.onclick = function() {
						return false;
					}
				},

				addCollapse: function (e) {
					var action, pic;

					if (self.screenTop && self.screenX) {
						window.resizeTo(self.outerWidth + 1, self.outerHeight);
						window.resizeTo(self.outerWidth - 1, self.outerHeight);
					}
					if (dc.uniqueCollapse && dc.currentOpen) {
						dc.currentOpen.getElementsByTagName('img')[0].setAttribute('align', dc.right);
						dc.currentOpen.getElementsByTagName('img')[0].setAttribute('src', dc.closedPic);
						dc.currentOpen.getElementsByTagName('img')[0].setAttribute('alt', dc.closedAlt);
						dc.currentOpen.setAttribute('img', dc.closedAlt);
						dc.cssjs('swap', dc.currentOpen.tohide, dc.showClass, dc.hideClass);
						dc.cssjs('remove', dc.currentOpen, dc.triggeropen);
						dc.cssjs('add', dc.currentOpen, dc.trigger);
					}
					var o = dc.getTarget(e);
					if (o.tohide) {
						if (dc.cssjs('check', o.tohide, dc.hideClass)) {
							o.getElementsByTagName('img')[0].setAttribute('align', dc.right);
							o.getElementsByTagName('img')[0].setAttribute('src', dc.openPic);
							o.getElementsByTagName('img')[0].setAttribute('alt', dc.openAlt);
							o.getElementsByTagName('img')[0].setAttribute('title', dc.openAlt);
							dc.cssjs('swap', o.tohide, dc.hideClass, dc.showClass);
							dc.cssjs('add', o, dc.triggeropen);
							dc.cssjs('remove', o, dc.trigger);
						} else {
							o.getElementsByTagName('img')[0].setAttribute('align', dc.right);
							o.getElementsByTagName('img')[0].setAttribute('src', dc.closedPic);
							o.getElementsByTagName('img')[0].setAttribute('alt', dc.closedAlt);
							o.getElementsByTagName('img')[0].setAttribute('title', dc.closedAlt);
							dc.cssjs('swap', o.tohide, dc.showClass, dc.hideClass);
							dc.cssjs('remove', o, dc.triggeropen);
							dc.cssjs('add', o, dc.trigger);
						}
						dc.currentOpen = o;
						dc.cancelClick(e);
					} else {
						dc.cancelClick(e);
					}
				},
				/* helper methods */
				getTarget: function (e) {
					var target = window.event ? window.event.srcElement : e ? e.target : null;
					if (!target) {
						return false;
					}
					while (!target.tohide && target.nodeName.toLowerCase() != 'body') {
						target = target.parentNode;
					}

					return target;
				},
				cancelClick: function (e) {
					if (window.event) {
						window.event.cancelBubble = true;
						window.event.returnValue = false;
						return;
					}
					if (e) {
						e.stopPropagation();
						e.preventDefault();
					}
				},
				addEvent: function (elm, evType, fn, useCapture) {
					if (elm.addEventListener) {
						elm.addEventListener(evType, fn, useCapture);
						return true;
					} else if (elm.attachEvent) {
						return elm.attachEvent('on' + evType, fn);
					} else {
						elm['on' + evType] = fn;
					}
				},
				cssjs: function (a, o, c1, c2) {
					switch (a) {
						case 'swap':
							o.className = !dc.cssjs('check', o, c1) ? o.className.replace(c2, c1) : o.className.replace(c1, c2);
							break;
						case 'add':
							if (!dc.cssjs('check', o, c1)) {
								o.className += o.className ? ' ' + c1 : c1;
							}
							break;
						case 'remove':
							var rep = o.className.match(' ' + c1) ? ' ' + c1 : c1;
							o.className = o.className.replace(rep, '');
							break;
						case 'check':
							return new RegExp("(^|\\s)" + c1 + "(\\s|$)").test(o.className);
							break;
					}
				}
			};
			dc.addEvent(window, 'load', dc.init, false);
		</script>
<?php
	}

	function print_dialog($alist, $obj)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$buttonpath = get_image_path();

		$lclass = $login->get__table();
		$talist = null;

		$dwidth = "600";
		$dheight = "400";

		if ($login->dialogsize) {
			list($dwidth, $dheight) = explode("x", $login->dialogsize);
		}

		foreach ($alist as $k => $a) {
			if (!csb($k, "__v_dialog")) {
				continue;
			}

			$talist[$k] = $a;
		}

		if (!$talist) {
			return;
		}

		$buttonpath = get_image_path();
		// Escaped comments dlg header (security KKK3).
		$dlgIdEsc = htmlspecialchars((string) $obj->getId(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

		<div id="comments-dlg" style="visibility:hidden;">
			<div class="x-dlg-hd"><?= $dlgIdEsc ?></div>
			<div class="x-dlg-bd">
<?php

		$count = 0;
		$first_tab = null;

		foreach ($talist as $k => $a) {
			$descr = $this->getActionDetails($a, null, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);

			if ($count === 0) {
				$first_tab = $k;
			}

			$count++;
			// Escaped comments dlg tab id/title (security JJJ3).
			$tabId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $k) ?: ('tab' . (string) $count);
			$tabTitle = htmlspecialchars((string) ($descr[2] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
				<div id="<?= $tabId ?>-tab" class="x-dlg-tab" title="<?= $tabTitle ?>">
					<div id="<?= $tabId ?>-list" class="inner-tab"></div>
				</div>
<?php
		}
?>

			</div>
			<div class="x-dlg-ft">
				<div id="dlg-msg"><span id="post-error" class="posting-msg"><img src="/theme/extjs/warning.gif" width="16" height="16" align="absmiddle"/>&nbsp;<span	id="post-error-msg"></span></span>
					<span id="post-wait" class="posting-msg"><img src="/theme/extjs/default/grid/loading.gif" width="16" height="16" align="absmiddle"/>&nbsp;Updating...</span>
				</div>
			</div>
		</div>
<?php
		$post_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/extjs/css", "post.css"));

		$this->print_css_source($post_path);
?>

		<script>
			var global_formname;
			
			var Comments = function() {
				var dialog, postLink, viewLink, txtComment;
				var tabs, commentsList, renderer;
				var wait, error, errorMsg;
				var posting = false;

				var global_tabid = '<?=$first_tab?>-tab';

				return {

					init: function() {
						// cache some elements for quick access
						// txtComment = Ext.get('comment');
						wait = Ext.get('post-wait');
						error = Ext.get('post-error');
						errorMsg = Ext.get('post-error-msg');

						this.createDialog();

<?php
		foreach ($talist as $k => $a) {
			$na = str_replace("display.php", "ajax.php", $a);
?>
						<?=$k?>Link = Ext.get('<?=$k?>-comment');
						<?=$k?>Link.on('click', function (e) {
							e.stopEvent();
							var tabname = global_tabid.substr(0, global_tabid.length - 4);

							if (tabname == '<?=$k?>') {
								var tList = Ext.get('<?=$k?>-list');
								// set up the comment renderer, all ajax requests for commentsList
								// go through this render
								var tum = tList.getUpdateManager();
								//tum.update('/ajax.php?frm_action=updateform&frm_subaction=password');
								tum.update('<?=$na?>&r=' + Math.random());
							}

							tabs.activate('<?=$k?>-tab');
							dialog.show(<?=$k?>Link);
						});
<?php
		}
?>

					},

					okComment: function() {
						this.submitComment('ok');
					},

					allComment: function() {
						if (confirm("Do you really want to apply the above settings to all the objects visible in the top right selectbox?")) {
							this.submitComment('all');
						} else {
							return null;
						}
					},

					// submit the comment to the server
					submitComment: function (x) {
						if (!check_for_needed_variables(global_formname)) {
							return;
						}

						g_postBtn.disable();
						g_okBtn.disable();
						//g_allBtn.disable();
						wait.radioClass('active-msg');

						var commentSuccess = function (o) {
							g_postBtn.enable();
							g_okBtn.enable();
							//g_allBtn.enable();

							var data = renderer.parse(o.responseText);
							//alert(o.responseText);
							try {
								data = JSON.parse(o.responseText);
							} catch (eParse) {
								data = null;
							}
							// if we got a comment back
							if (data) {
								if (data.returnvalue == 'success') {
									if (data.refresh) {
										top.mainframe.window.location.reload();
									}
									if (x == 'ok' || x == 'all') {
										dialog.hide();
									}
								} else {
									var tabname = global_tabid.substr(0, global_tabid.length - 4);
									var tList = Ext.get(tabname + '-list');
									// set up the comment renderer, all ajax requests for commentsList
									// go through this render
									var tum = tList.getUpdateManager();
									//tum.update('/ajax.php?frm_action=updateform&frm_subaction=password');
									tum.update('/ajax.php?r=' + Math.random() + "&" + data.url);
								}
								wait.removeClass('active-msg');
								renderer.append(data.message);
								return data.returnvalue;
							} else {
								error.radioClass('active-msg');
								errorMsg.update(o.responseText);
								//eval(tabname + "um.update('/ajax.php?frm_action=updateform&frm_subaction=password');");

							}
						};

						var commentFailure = function (o) {
							g_postBtn.enable();
							g_allBtn.enable();
							g_okBtn.enable();
							error.radioClass('active-msg');
							errorMsg.update('Unable to connect.');
						};

						if (x == 'all') {
							var ur = '/ajax.php?frm_change=updateall'
						} else {
							var ur = '/ajax.php'
						}

						Ext.lib.Ajax.formRequest(global_formname, ur, {success: commentSuccess, failure: commentFailure});
					},

					createDialog: function() {
						dialog = new Ext.BasicDialog("comments-dlg", {
							autoTabs: true,
							width:<?=$dwidth?>,
							height:<?=$dheight?>,
							shadow: true,
							minWidth: 300,
							minHeight: 300
						});
						dialog.addKeyListener(27, dialog.hide, dialog);
						g_okBtn = dialog.addButton('OK', this.okComment, this);
						dialog.addButton('Cancel', dialog.hide, dialog);
						g_postBtn = dialog.addButton('Apply', this.submitComment, this);
						g_allBtn = dialog.addButton('All Update', this.allComment, this);


						// clear any messages and indicators when the dialog is closed
						dialog.on('hide', function() {
							wait.removeClass('active-msg');
							error.removeClass('active-msg');
							//txtComment.dom.value = '';
						});

						// store a refeence to the tabs
						tabs = dialog.getTabs();

						// auto fit the comment box to the dialog size
						var sizeTextBox = function (x) {
							//txtComment.setSize(dialog.size.width-44, dialog.size.height-264);
							if (x != 'init') {
								Ext.lib.Ajax.request('post', '/ajax.php', {success: null, failure: null },
									'frm_action=update&frm_subaction=dialogsize&frm_<?=$lclass?>_c_dialogsize=' +
										dialog.size.width + 'x' + dialog.size.height);
							}
						};

						sizeTextBox('init');
						dialog.on('resize', sizeTextBox);

						// hide the post button if not on Post tab
						tabs.on('tabchange', function (panel, tab) {
							// postBtn.setVisible(tab.id == 'post-tab');
							global_tabid = tab.id;
						});

<?php
		foreach ($talist as $k => $a) {
			if (!csb($k, "__v_dialog")) {
				continue;
			}

			$na = str_replace("display.php", "ajax.php", $a);
?>
						<?=$k?>List = Ext.get('<?=$k?>-list');
						// set up the comment renderer, all ajax requests for commentsList
						// go through this render
						renderer = new CommentRenderer(<?=$k?>List);
						var <?=$k?>um = <?=$k?>List.getUpdateManager();
						<?=$k?>um.setRenderer(renderer);

						// lazy load the comments when the view tab is activated
						tabs.getTab('<?=$k?>-tab').on('activate', function() {
							<?=$k?>um.update('<?=$na?>&r=' + Math.random());
						});
<?php
		}
?>

					}
				};
			}();

			// JSON.parse only (N19); form HTML is from CSRF-gated ajax.php for the
			// logged-in session — refuse script/iframe payloads (security NN3).
			var CommentRenderer = function (list) {
				var tpl = new Ext.DomHelper.Template('{lx__form}');

				this.parse = function (json) {
					try {
						return JSON.parse(json);
					} catch (e) {
					}
					return null;
				};

				this.render = function (el, response) {
					var data = this.parse(response.responseText);
					if (!data || !data.lx__form || data.lx__form.length < 1) {
						el.update('the_server_didnt_return_a_form: error:' + response.responseText);
						return;
					}
					var formHtml = String(data.lx__form);
					if (/<\s*(script|iframe|object|embed|link)\b/i.test(formHtml)
						|| /\bon[a-z]+\s*=/i.test(formHtml)
						|| /javascript\s*:/i.test(formHtml)) {
						el.update('refused_unsafe_form_html');
						return;
					}
					data.lx__form = formHtml;
					el.update('');

					if (data.allbutton) {
						g_allBtn.enable();
					} else {
						g_allBtn.disable();
					}

					if (data.ajax_dismiss) {
						g_allBtn.setVisible(false);
						g_okBtn.setVisible(false);
						g_postBtn.setVisible(false);
					} else {
						g_allBtn.setVisible(true);
						g_okBtn.setVisible(true);
						g_postBtn.setVisible(true);
					}

					global_need_list = new Array();
					global_match_list = new Array();
					for (v in data.ajax_need_var) {
						global_need_list[v] = data.ajax_need_var[v];
					}
					for (v in data.ajax_match_var) {
						global_match_list[v] = data.ajax_match_var[v];
					}
					global_formname = data.ajax_form_name;

					this.append(data);
				};

				this.append = function (data) {
					tpl.append(list.dom, data);
				};
			};

			Ext.EventManager.onDocumentReady(Comments.init, Comments, true);
		</script>
<?php
	}

	function print_drag_drop($obj, $ret, $class)
	{
		global $gbl, $sgbl, $login;

		$lclass = $login->get__table();
		$skindir = $login->getSkinDir();
		// Hex-only skin colour (security III5).
		$col = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
		if ($col === '' || (strlen($col) !== 3 && strlen($col) !== 6 && strlen($col) !== 8)) {
			$col = 'aaa';
		}
		$plus = "{$skindir}/images/plus.gif";
		$minus = "{$skindir}/images/minus.gif";

		$buttonpath = get_image_path();
?>

		<script>
			(function() {

				var Dom = YAHOO.util.Dom;
				var Event = YAHOO.util.Event;
				var DDM = YAHOO.util.DragDropMgr;

				//////////////////////////////////////////////////////////////////////////////
				// example app
				//////////////////////////////////////////////////////////////////////////////
				YAHOO.example.DDApp = {
					init: function() {
						var dd;

						dd = new YAHOO.util.DDTarget("mainbody");

<?php
		foreach ($ret as $title => $a) {
			// Allow-listed drag ids (security JJJ5).
			$nametitle = preg_replace('/[^A-Za-z0-9_-]/', '', (string) strfrom($title, "__title_")) ?: 'sec';
			$ntJs = json_encode('item_' . $nametitle, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
			$nhJs = json_encode('handle_' . $nametitle, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
?>
						dd = new YAHOO.example.DDList(<?= $ntJs ?>);
						dd.setXConstraint(0, 0, 0);
						dd.setHandleElId(<?= $nhJs ?>);
<?php
		}
?>

						//Event.on("showButton", "click", this.showOrder);
						//Event.on("switchButton", "click", this.switchStyles);
					},

					showOrder: function() {
					},

					switchStyles: function() {
					}
				};

				//////////////////////////////////////////////////////////////////////////////
				// custom drag and drop implementation
				//////////////////////////////////////////////////////////////////////////////

				YAHOO.example.DDList = function (id, sGroup, config) {

					YAHOO.example.DDList.superclass.constructor.call(this, id, sGroup, config);

					this.logger = this.logger || YAHOO;
					var el = this.getDragEl();
					Dom.setStyle(el, "opacity", 0.67); // The proxy is slightly transparent

					this.goingUp = false;
					this.lastY = 0;
				};

				YAHOO.extend(YAHOO.example.DDList, YAHOO.util.DDProxy, {
					startDrag: function (x, y) {
						this.logger.log(this.id + " startDrag");

						// make the proxy look like the source element
						var dragEl = this.getDragEl();
						var clickEl = this.getEl();
						Dom.setStyle(clickEl, "visibility", "hidden");

						//dragEl.innerHTML = clickEl.innerHTML;
						Dom.setStyle(dragEl, "color", Dom.getStyle(clickEl, "color"));
						Dom.setStyle(dragEl, "backgroundColor", Dom.getStyle(clickEl, "backgroundColor"));
						Dom.setStyle(dragEl, "border", "1px solid #<?=$col?>");
					},

					endDrag: function (e) {

						var srcEl = this.getEl();
						var proxy = this.getDragEl();

						// Show the proxy element and animate it to the src element's location
						Dom.setStyle(proxy, "visibility", "");
						var a = new YAHOO.util.Motion(proxy, {
							points: {
								to: Dom.getXY(srcEl)
							}
						}, 0.2, YAHOO.util.Easing.easeOut);
						var proxyid = proxy.id;
						var thisid = this.id;

						// Hide the proxy and show the source element when finished with the animation
						a.onComplete.subscribe(function() {
							Dom.setStyle(proxyid, "visibility", "hidden");
							Dom.setStyle(thisid, "visibility", "");
						});
						a.animate();
					},

					onDragDrop: function (e, id) {

						// If there is one drop interaction, the li was dropped either on the list,
						// or it was dropped on the current location of the source element.


						var page = document.getElementById('show_page');
						var out = parseList(page, "List 1");
						var url = 'frm_<?=$lclass?>_c_title_class=<?=$class?>\&frm_action=update\&frm_subaction=boxpos\&frm_<?=$lclass?>_c_page=' + out;
						var request = YAHOO.util.Connect.asyncRequest('post', "/ajax.php", callback, url);

					},

					onDrag: function (e) {

						// Keep track of the direction of the drag for use during onDragOver
						var y = Event.getPageY(e);

						if (y < this.lastY) {
							this.goingUp = true;
						} else if (y > this.lastY) {
							this.goingUp = false;
						}

						this.lastY = y;
					},

					onDragOver: function (e, id) {

						var srcEl = this.getEl();
						var destEl = Dom.get(id);

						// We are only concerned with list items, we ignore the dragover
						// notifications for the list.
						if (destEl.id == 'mainbody') {
							return;
						}
						if (destEl.nodeName.toLowerCase() == "div") {
							var orig_p = srcEl.parentNode;
							var p = destEl.parentNode;

							if (this.goingUp) {
								p.insertBefore(srcEl, destEl); // insert above
							} else {
								p.insertBefore(srcEl, destEl.nextSibling); // insert below
							}

							DDM.refreshCache();
						}
					}
				});

				Ext.EventManager.onDocumentReady(YAHOO.example.DDApp.init, YAHOO.example.DDApp, true);

			})();

		</script>
<?php
	}

	function print_div_button($actionlist, $type, $imgflag, $key, $url, $ddate = null)
	{
		global $gbl, $sgbl, $login;

		$button_type = $this->kloxo_button_type();

		$icondir = get_image_path();

		$obj = $gbl->__c_object;
		$psuedourl = null;
		$target = null;

		$buttonpath = get_image_path();

		$linkflag = true;

		if (csa($key, "__var_")) {
			$privar = strfrom($key, "__var_");
			if (!$obj->checkButton($privar)) {
				$linkflag = false;
			}
		}

		try {
			$complete = $this->resolve_int_ext($url, $psuedourl, $target);
		} catch (Throwable $e) {
			log_log("error", "print_div_button resolve: " . $e->getMessage());
			$complete = null;
		}

		$resolvedHref = '';
		if (is_string($url)) {
			$resolvedHref = $url;
		} elseif (is_object($url) && isset($url->url) && is_string($url->url)) {
			$resolvedHref = $url->url;
			if (($target === null || $target === '') && isset($url->target) && is_string($url->target)) {
				$target = $url->target;
			}
		}
		$isExternal = $resolvedHref !== ''
			&& (str_starts_with($resolvedHref, '/thirdparty/')
				|| str_starts_with($resolvedHref, 'http://')
				|| str_starts_with($resolvedHref, 'https://')
				|| str_starts_with($resolvedHref, '/installatron/'));

		if ($complete) {
			$this->get_post_from_get($url, $path, $post);
			$descr = $this->getActionDescr($path, $post, $class, $name, $identity);
			$complete['name'] = str_replace("<", "&lt;", $complete['name']);
			$complete['name'] = str_replace(">", "&gt;", $complete['name']);
			$name = $complete['name'];
			$bname = $complete['bname'];
			$descr[1] = $complete['name'];
			$descr[2] = $complete['name'];
			$descr['desc'] = $complete['name'];
			$file = $class;

			if (lxfile_exists("theme/custom/$bname.gif")) {
				$image = "/theme/custom/$bname.gif";
			} else {
				$image = "$icondir/custom_button.gif";
			}

			$__t_identity = $identity;
		} else {
			$objname = (is_object($obj) && isset($obj->nname)) ? $obj->nname : '';
			if (is_object($url) && isset($url->url) && is_string($url->url)) {
				$url = $url->url;
			}
			$url = is_string($url) ? str_replace("[%s]", $objname, $url) : '';
			$path = $post = $file = $name = $image = $__t_identity = null;
			$descr = $this->getActionDetails($url, $psuedourl, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);
		}
		if (!is_array($descr)) {
			$descr = array(2 => '', 'desc' => '', 'help' => '');
		}
		if (!isset($descr[2])) {
			$descr[2] = isset($descr['desc']) ? $descr['desc'] : '';
		}
		if (!isset($descr['desc'])) {
			$descr['desc'] = $descr[2];
		}
		if (!isset($descr['help'])) {
			$descr['help'] = $descr[2];
		}
		$labelUrl = is_string($url) ? $url : $resolvedHref;
		if (function_exists('kloxo_content_tab_label') && function_exists('kloxo_url_subaction')
			&& kloxo_url_subaction($labelUrl) === 'phpinfo') {
			$mapped = kloxo_content_tab_label((string) $descr[2], $labelUrl);
			if ($mapped !== '') {
				$descr[2] = $mapped;
				$descr['desc'] = $mapped;
			}
		}

		$this->save_non_existant_image($image);

		$str = randomString(8);
		$form_name = $this->createEncForm_name("{$file}_{$name}_$str");
		$form_name = fix_nname_to_be_variable($form_name);
		// Allow-listed form id + safe target/path (security GGG2).
		$form_name = preg_replace('/[^A-Za-z0-9_]/', '', (string) $form_name) ?: 'kloxoform';
		$targetAttr = self::linkTargetAttr($target);
	/*
		if (csb($url, "http:/")) {
			$formmethod = "get";
		} else {
			$formmethod = $sgbl->method;
		}
	*/
		// Use get always. Only in forms should post be used.
		$formmethod = 'get';

		$dividentity = "searchdiv_{$descr['desc']}";

		$dividentity = str_replace(" ", "_", $dividentity);
		$dividentity = strtolower($dividentity);
		$dividentity = preg_replace('/[^A-Za-z0-9_]/', '', (string) $dividentity) ?: 'searchdiv';

		for ($i = 0; $i < 10; $i++) {
			if (!isset($actionlist[$dividentity])) {
				break;
			}

			$dividentity = "{$dividentity}$i";
		}

		if ($button_type === 'reverse-font') {
			$b = $this->get_metro_color();
			$bgcolor = "background-color: {$b[0]}";
		} else {
			$bgcolor = "";
		}
		$bgcolor = preg_replace('/[^a-zA-Z0-9#%:;,.() _\\/-]/', '', (string) $bgcolor) ?? '';

?>

		<div id="<?= $dividentity ?>" class="div_container" style="<?= $bgcolor ?>">
<?php
		if ($isExternal) {
			$escHref = htmlspecialchars($resolvedHref, ENT_QUOTES);
			$tgt = function_exists('kloxo_pma_link_attrs')
				? kloxo_pma_link_attrs() : 'target="_blank" rel="noopener noreferrer"';
?>
			<a <?= $tgt ?> href="<?= $escHref ?>">
				<?= $this->print_div_for_divbutton($key, $imgflag, $linkflag, $form_name, $name, $image, $descr) ?>
			</a>
<?php
		} elseif (is_string($path) && (strpos($path, '/display.php') !== false || $path === 'display.php'
			|| str_ends_with($path, '/display.php') || basename($path) === 'display.php')) {
			$pathEsc = htmlspecialchars((string) $path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$act = isset($post['frm_action']) ? (string) $post['frm_action'] : '';
			// update/add/delete must POST with frm_token (isCSRFTokenMatch rejects GET).
			if ($act === 'update' || $act === 'add' || $act === 'delete') {
				$tokenEsc = htmlspecialchars(
					function_exists('getCSRFToken') ? (string) getCSRFToken() : '',
					ENT_QUOTES | ENT_SUBSTITUTE,
					'UTF-8'
				);
?>
			<form onClick="document.form_<?= $form_name ?>.submit();" name="form_<?= $form_name ?>" <?= $targetAttr ?> method="post" action="<?= $pathEsc ?>">
				<input type="hidden" name="frm_token" value="<?= $tokenEsc ?>">
<?php
				foreach ($post as $k => $v) {
					if ((string) $k === 'frm_token') {
						continue;
					}
					// frm_o_o is an array (the object path): flatten it, or the POST
					// loses the target and acts on the logged-in account.
					echo self::hiddenInputs((string) $k, $v);
				}
?>
				<?= $this->print_div_for_divbutton($key, $imgflag, $linkflag, $form_name, $name, $image, $descr) ?>
			</form>
<?php
			} else {
				$qsEsc = htmlspecialchars((string) $this->get_get_from_post(null, $post), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
			<a <?= $targetAttr ?> href="<?= $pathEsc ?>?<?= $qsEsc ?>">
				<?= $this->print_div_for_divbutton($key, $imgflag, $linkflag, $form_name, $name, $image, $descr) ?>
			</a>
<?php
			}
		} else {
			if ($post) {
				$pathEsc = htmlspecialchars((string) $path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$tokenEsc = htmlspecialchars(
					function_exists('getCSRFToken') ? (string) getCSRFToken() : '',
					ENT_QUOTES | ENT_SUBSTITUTE,
					'UTF-8'
				);
?>
			<form onClick="document.form_<?= $form_name ?>.submit();" name="form_<?= $form_name ?>" <?= $targetAttr ?> method="post" action="<?= $pathEsc ?>">
				<input type="hidden" name="frm_token" value="<?= $tokenEsc ?>">
<?php
				foreach ($post as $k => $v) {
					if ((string) $k === 'frm_token') {
						continue;
					}
					// frm_o_o is an array (the object path): flatten it, or the POST
					// loses the target and acts on the logged-in account.
					echo self::hiddenInputs((string) $k, $v);
				}
?>
				<?= $this->print_div_for_divbutton($key, $imgflag, $linkflag, $form_name, $name, $image, $descr) ?>
			</form>
<?php
			} else {
				$fallback = (is_string($path) && $path !== '') ? $path : $resolvedHref;
				$escHref = htmlspecialchars((string) $fallback, ENT_QUOTES);
?>
			<a <?= $targetAttr ?> href="<?= $escHref ?>">
				<?= $this->print_div_for_divbutton($key, $imgflag, $linkflag, $form_name, $name, $image, $descr) ?>
			</a>
<?php

			}
		}
?>
		</div>

<?php
		return $dividentity;
	}

	/** Hidden <input> tags for a POST value; arrays become name[k][k2]. */
	static function hiddenInputs(string $name, $value): string
	{
		if (is_array($value)) {
			$out = '';
			foreach ($value as $k => $v) {
				$out .= self::hiddenInputs($name . '[' . (string) $k . ']', $v);
			}

			return $out;
		}
		$nEsc = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$vEsc = htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		return '<input type="hidden" name="' . $nEsc . '" value="' . $vEsc . '">' . "\n";
	}

	function print_action_block($obj, $class, $alist, $num)
	{
		global $gbl, $sgbl, $login;

		$skin_name = 'simplicity';
		$show_direction = 'vertical';
		$button_type = 'font';
		$ajax_on = false;
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp)) {
					if (!empty($sp->skin_name)) {
						$skin_name = (string) $sp->skin_name;
					}
					if (!empty($sp->show_direction)) {
						$show_direction = (string) $sp->show_direction;
					}
					if (!empty($sp->button_type)) {
						$button_type = (string) $sp->button_type;
					}
					$ajax_on = method_exists($sp, 'isOn') && $sp->isOn('enable_ajax');
				}
			}
		} catch (Throwable $e) {
			// Keep defaults — never blank Domain Home / dashboard tiles.
		}
		if ($show_direction === null || $show_direction === '') {
			$show_direction = 'vertical';
		}

		$lclass = $login->get__table();
		$skindir = $login->getSkinDir();
		$talist = $alist;

		$ret = $this->create_action_block($class, $alist);

		$retcount = kcount($ret);

		if ($retcount === 0) {
			return;
		}

		//	$col = $login->getSkinColor();
		$col = 'ddd';

		$plus = "{$skindir}/images/plus.gif";
		$minus = "{$skindir}/images/minus.gif";

		$buttonpath = get_image_path();

		if ($sgbl->isDebug()) {
			$outputdisplay = 'inline';
		} else {
			$outputdisplay = 'none';
		}

		// Never render ExtJS dialog / drag-drop on Domain/Client Home during
		// the show request. That scaffolding used to run before tiles (white
		// right column) and, after we moved it, still kept the HTTP connection
		// open so the browser tab kept spinning and FPM stayed busy — clicks
		// then queued forever. Tile drag/dialog is optional; Home must finish.
		$__kloxo_ajax_after_tiles = false;

		if ($sgbl->isBlackBackground()) {
			$backgimage = "{$skindir}/images/black.gif";
			$minus = "{$skindir}/images/black.gif";
			$plus = "{$skindir}/images/black.gif";
			$col = "333";
		} else {
			$backgimage = "{$skindir}/images/expand.gif";
		}

		if (($show_direction === 'vertical') || ($retcount === 1)) {
			$sectionfloat = "none";
			$sectionheight = "auto";
			$showpagewidth = "100%";
			$sectionmargin = "0 0 4px 0";
			$sectionwidth = "100%";
		} elseif ($show_direction === 'vertical 2') {
			$sectionwidth = "300px";
			$sectionfloat = "none";
			$sectionheight = "auto";
			$showpagewidth = "640px";
			$sectionmargin = "0 0 4px 8px";
		} elseif ($show_direction === 'horizontal') {
			$sectionwidth = "400px";
			$sectionfloat = "left";
			$sectionheight = "415";
			$showpagewidth = "615px";
			$sectionmargin = "0 6px 4px 0";
		} else {
			$sectionfloat = "none";
			$sectionheight = "auto";
			$showpagewidth = "100%";
			$sectionmargin = "0 0 4px 0";
			$sectionwidth = "100%";
		}

		$wrapstyle = "width: 100%; margin: 0 0 8px 0";

		$img_url = '';
		try {
			$img_url = (string) $this->get_expand_url();
		} catch (Throwable $e) {
			$img_url = '';
		}
?>

		<style>
			div.section, div#createNew {
				border: 1px solid #<?=$col?>;
				background-color: #fff;
				/* margin: 9px 5px; */
				margin: <?=$sectionmargin?>;
				padding: 0 0 2px 0;
				/* width: 520px; */
				width: <?=$sectionwidth?>;
				resize: both;
				overflow: visible;
				float: <?=$sectionfloat?>;
				height: auto;
				min-height: 0;
				box-sizing: border-box;
			}
			div.section::after, div#createNew::after {
				content: "";
				display: block;
				clear: both;
			}

			div#createNew input {
				margin-left: 5px;
			}

			div#createNew h3, div.section h3 {
				font-size: 12px;
				padding: 2px 5px;
				margin: 0 0 2px 0;
				display: block;
				font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
				color: #036;
				background: #edc <?= $img_url ?>;
				border-bottom: 1px solid #<?=$col?>;
			}

			div.section h3 {
				cursor: move;
			}

			div.demo div.example span {
				margin: 0;
				padding: 0;
				font-size: 1.0em;
				text-align: center;
				display: block;
			}

			div.demo {
				margin: 0;
				overflow: visible;
				position: relative;
				width: 100%;
			}

			h1 {
				margin-bottom: 0;
				font-size: 18px;
			}
		</style>

		<div style="<?= $wrapstyle; ?>">
<?php
		if (($show_direction !== 'horizontal') || ($retcount === 1)) {
?>
			<div id="show_page" style="float:none; width: <?= $showpagewidth ?>; margin: 0">
<?php

		} else {
			$horiz_width = 15 + ($retcount * ($sectionwidth + 10)) + 15;
?>

				<div id="show_page" style="background-color: #def; padding:10px; border: 1px solid #ddd; float:left; width: <?= $showpagewidth ?>; height: <?= $sectionheight + 20; ?>px; overflow: auto; white-space: nowarp; margin: 0 auto 0 auto">
					<div id='horiz_scroll' style="width: <?= $horiz_width ?>px">
<?php
		}

		if (!$ajax_on) {
			$dragstring = "Enable Ajax to Drag";
		} else {
			$dragstring = "Drag";
		}

		$div_id_list = null;
		$completedivlist = null;

		$count = 1;

		foreach ($ret as $title => $a) {
			$count++;

			if (!isset($a[$title])) {
				$a[$title] = strfrom((string) $title, "__title_");
			}

			$section_open = true;
			if (isset($a['open']) && ($a['open'] === false || $a['open'] === 0 || $a['open'] === '0')) {
				$section_open = false;
			}

			$dispstring = $section_open ? "" : "display:none";

			unset($a['open']);
			$nametitle = strfrom($title, "__title_");
			// Allow-listed drag section ids / escaped blindUpOrDown (security JJJ5).
			$nametitleId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $nametitle) ?: ('sec' . (string) $count);
			$lclassJs = preg_replace('/[^A-Za-z0-9_]/', '', (string) $lclass) ?: 'client';
			$classJs = preg_replace('/[^A-Za-z0-9_]/', '', (string) $class) ?: 'class';
			$skindirJs = json_encode((string) $skindir, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
			$dragEsc = htmlspecialchars((string) $dragstring, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$titleEsc = htmlspecialchars((string) $a[$title], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$dispEsc = htmlspecialchars((string) $dispstring, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

			if (($count % 2 === 0) && ($show_direction === 'vertical 2')) {
?>
						<div id="XYZ" style="float:inherit">
<?php
			}
?>
							<div id="item_<?= $nametitleId ?>" class="section">
								<table cellpadding='2' cellspacing='0'>
<?php
			if ($show_direction !== 'horizontal') {
?>
									<tr class='handle' id="handle_<?= $nametitleId ?>" style="background:#edc <?= $img_url ?>" onMouseover="document.getElementById('font_<?= $nametitleId ?>').style.visibility='visible'; this.style.background='#edc'" onMouseout="document.getElementById('font_<?= $nametitleId ?>').style.visibility='hidden'; this.style.background='#edc'">
<?php
			} else {
?>
									<tr class='handle' id="handle_<?= $nametitleId ?>" style="background:#edc">

<?php
			}
?>
										<td width='100%' style="cursor: move;" align='center'><span style='font-weight: bold' title='<?= $dragEsc ?>'>&nbsp;<?= $titleEsc ?>&nbsp;</span></td>
										<td class='handle' style='cursor: pointer' onclick="blindUpOrDown('<?= $lclassJs ?>', '<?= $classJs ?>', <?= $skindirJs ?>, '<?= $nametitleId ?>')">&nbsp;&#x00b1;&nbsp;</td>
									</tr>
								</table>

							<div style="<?= $dispEsc ?>" id="internal_<?= $nametitleId ?>">
<?php
			array_shift($a);
			$n = 0;

			foreach ($a as $k => $u) {
				$n++;

				try {
					$ret = $this->print_div_button($completedivlist, "block", true, $k, $u);
				} catch (Throwable $e) {
					log_log("error", "print_div_button loop: " . $e->getMessage());
					continue;
				}
				if ($ret === null || $ret === false || $ret === '') {
					continue;
				}
				$completedivlist[$ret] = $ret;
				$div_id_list[$nametitle][$ret] = $ret;
			}
?>

							</div>
						</div>
<?php
			if (($count % 2 !== 0) && ($show_direction === 'vertical 2')) {
?>

					</div>
<?php
			}
		}

		if (($show_direction !== 'horizontal') || ($retcount === 1)) {
?>

				</div>
			</div>
<?php
		} else {
?>

		</div>
<?php
		$dragdivscroll_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "dragdivscroll.js"));

		$this->print_jscript_source($dragdivscroll_path);
?>
		<script type='text/javascript'>

			new DragDivScroll('show_page', 'mouseWheelX noStatus noXBarHide');

		</script>
<?php
		}
?>

		<script>
<?php
		$count = 0;
?>

			global_action_box = new Array();
<?php
		foreach ((array) $div_id_list as $k => $v) {
?>

			global_action_box[<?=$count?>] = new Array();
			global_action_box[<?=$count?>][0] = '<?=$k?>';
<?php
			$j = 1;
			
			foreach ($v as $kk => $vv) {
?>

			global_action_box[<?=$count?>][<?=$j?>] = '<?=$vv?>';
<?php
				$j++;
			}
			
			$count++;
		}
?>

		</script>
<?php
		if (!empty($__kloxo_ajax_after_tiles)) {
			try {
				$this->print_dialog($talist, $obj);
				$this->print_drag_drop($obj, $ret, $class);
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'print_action_block ajax: ' . $e->getMessage());
				}
			}
		}
	}

	function cginum($key)
	{
		return (isset($this->__http_vars[$key])) ? $this->__http_vars[$key] : 0;
	}

	function cgiset($key, $value)
	{
		// Needs to be Fixed.
		$this->__http_vars[$key] = $value;
	}

	function frmiset($key)
	{
		return (isset($this->__http_vars[$key])) ? 1 : 0;
	}

	function iset($key)
	{
		return (isset($this->__http_vars[$key])) ? 1 : 0;
	}


	function get_image($path, $class, $variable, $extension)
	{
		return add_http_host($this->get_image_without_host($path, $class, $variable, $extension));
	}

	function createMissingName($name)
	{
		global $gbl, $sgbl, $login;

		$val = 0;

		if ($sgbl->isKloxo()) {
			return '/theme/general/default/default.gif';
		}

		for ($i = 0; $i < strlen($name); $i++) {
			$val += ord($name[$i]);
		}

		$val = $val % 10;

		return "/theme/general/default/default_$val.gif";
	}

	function get_image_without_host($path, $class, $variable, $extension)
	{
		global $gbl, $sgbl, $login;

		$variable = strtolower((string) $variable);
		$class = strtolower((string) $class);

		$realv = $variable;

		// EasyInstaller icon path hack removed (security NN2 / NN4).

		if (csa($variable, "_nn_")) {
			$variable = substr($variable, 0, strpos($variable, '_nn_'));
		}

		$name = ($class) ? $class . "_" . $variable : $variable;

		$fpath = $path . "/" . $name . $extension;

		if (lfile_exists(getreal($fpath))) {
			return $fpath;
		}

		$name = $variable;

		$fnpath = $path . "/" . $name . $extension;

		if (lfile_exists(getreal($fnpath))) {
			return $fnpath;
		}

		$name = substr($variable, 0, strpos($variable, "_"));
		$fnpath = $path . "/" . $name . $extension;

		if (lfile_exists(getreal($fnpath))) {
			return $fnpath;
		}

		$name = substr($variable, strrpos($variable, "_") + 1);
		$fnpath = $path . "/" . $name . $extension;

		if (lfile_exists(getreal($fnpath))) {
			return $fnpath;
		}

		if ($realv === 'show') {
			return $this->get_image_without_host($path, $class, "list", $extension);
		}

		if (csb($realv, "update_")) {
			$qname = strfrom($realv, "update_");
			$qname = "updateform_$qname";

			return $this->get_image_without_host($path, $class, $qname, $extension);
		}

		$name = strfrom("{$class}_$variable", "all_");
		$fnpath = "$path/$name$extension";

		if (lfile_exists(getreal($fnpath))) {
			return $fnpath;
		}

		if ($sgbl->dbg < 0) {
			$imgname = $this->createMissingName($fpath);

			return $imgname;
		}

		return $fpath;
	}

	function save_non_existant_image($path)
	{
		global $gbl, $sgbl, $login;

		return; // [FIXME]

		// We need only the form images, and the normal non form action images need not be saved.
		if (!csa($path, "list") && !csa($path, "form")) {
			return;
		}

		if ($sgbl->dbg <= 1) {
			return;
		}

		if (lfile_exists(getreal($path))) {
			return;
		}

		$cont = null;

		$icon = $login->getSpecialObject('sp_specialplay')->icon_name;

		$file = "__path_program_htmlbase/$icon.missing_image.txt";

		if (lfile_exists($file)) {
			$cont = lfile($file);
			foreach ($cont as $k => &$__c) {
				$__c = trim($__c);
				if (!$__c) {
					unset($cont[$k]);
				}
			}
		}

		$cont = array_push_unique($cont, $path);
		$cont = implode("\n", $cont);
		$cont .= "\n";

		lfile_put_contents($file, $cont);
	}

	function get_date()
	{
		return array(date('d'), date('m'), date('Y'));
	}

	function get_post_from_get($url, &$path, &$post)
	{
		// MR -- fix issue for maillinglist
		if (is_object($url)) {
			$url = $url->url;
		}

		$post = null;
		$array = parse_url($url);
		$path = '';

		if (isset($array['host'])) {
			$path .= $array['scheme'] . '://' . $array['host'];
		}

		if (isset($array['port'])) {
			$path .= ':' . $array['port'];
		}

		if (isset($array['path'])) {
			$path .= $array['path'];
		}

		if (isset($array['query'])) {
			parse_str($array['query'], $post);
		}

		return $post;
	}

	function createCurrentParam($class)
	{
		$param = null;

		foreach ($this->__http_vars as $key => $val) {
			if (csb($key, "__m_")) {
				$param[$key] = $val;
				continue;
			}

			if (!csa($key, "_c_")) {
				continue;
			}

			$realname = substr($key, strlen('frm_'));
			$this->get_htmlvar_details($key, $newclass, $variable, $extra, $htmlvalue);

			$param[$variable] = $val;
		}

		check_for_select_one($param);

		return $param;
	}

	function get_form_variable_name($descr)
	{
		return getNthToken($descr, 1);
	}

	function fix_stuff_or_class($stuff, $variable, &$class, &$value)
	{
		$value = null;

		if (is_object($stuff)) {
			$class = lget_class($stuff);
			lxclass::resolve_class_differences($class, $variable, $dclass, $dvariable);

			if ($dclass != $class && cse($dclass, "_b")) {
				$value = (isset($stuff->$dclass) && is_object($stuff->$dclass)
					&& isset($stuff->$dclass->$dvariable))
					? $stuff->$dclass->$dvariable : null;
			} else {
				if ($stuff->isQuotaVariable($variable)) {
					$value = $stuff->priv->$variable;
				} elseif ($stuff->isListQuotaVariable($variable)) {
					$value = $stuff->listpriv->$variable;
				} elseif (!cse($variable, "_f")) {
					$value = $stuff->getVariable($variable);
				}
			}
		} else {
			$class = $stuff;
		}

		// Keep the raw value. Escaping here (kloxo_html) then again in
		// print_variable/print_modify turned ' into a literal &#039; in
		// Command Center Output and every other form field. Callers that
		// put $value into HTML must htmlspecialchars once at render time.
	}

	function print_file_permissions($ffile)
	{
		global $gbl, $sgbl, $login;

		$perm = '';
		if (is_object($ffile) && method_exists($ffile, 'getPermissions')) {
			try {
				$ffile->getPermissions($perm);
			} catch (Throwable $e) {
				$perm = '';
			}
		}
		$perm = is_scalar($perm) ? (string) $perm : '';
		while (strlen($perm) < 3) {
			$perm = '0' . $perm;
		}

		$user = ($perm[0] === '') ? 0 : $perm[0];
		$group = ($perm[1] === '') ? 0 : $perm[1];
		$other = ($perm[2] === '') ? 0 : $perm[2];
		// Digit-only chmod totals (security KKK4).
		$user = preg_match('/^[0-7]$/', (string) $user) ? (string) $user : '0';
		$group = preg_match('/^[0-7]$/', (string) $group) ? (string) $group : '0';
		$other = preg_match('/^[0-7]$/', (string) $other) ? (string) $other : '0';
		$confirmJs = json_encode(
			(string) $login->getKeywordUC('permissions_confirm'),
			JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
		);

		$imgheadleft = $login->getSkinDir() . '/images/top_lt.gif';
		$imgheadright = $login->getSkinDir() . '/images/top_rt.gif';
		$imgheadbg = $login->getSkinDir() . 'top_bg.gif';
		$imgtopline = $login->getSkinDir() . '/images/top_line.gif';
		$tablerow_head = $login->getSkinDir() . '/images/tablerow_head.gif';

		$img_url = $this->get_expand_url();
?>

		<script>
			function sendchmod(a, b) {
				b.frm_ffile_c_file_permission_f.value = a.user.value + a.group.value + a.other.value;

				if (typeof a.frm_ffile_c_target_f != 'undefined') {
					b.frm_ffile_c_target_f.value = a.frm_ffile_c_target_f.value;
				} else {
					b.frm_ffile_c_target_f.value = null;
				}

				if (typeof a.frm_ffile_c_recursive_f != 'undefined') {
			//	if (a.frm_ffile_c_recursive_f.checked) {
					if (confirm(<?= $confirmJs ?>)) {
						b.frm_ffile_c_recursive_f.value = 'on';					} else {
						b.frm_ffile_c_recursive_f.value = 'off';
					}
				} else {
					b.frm_ffile_c_recursive_f.value = 'off';
				}

				b.submit();
			}
		</script>

<?php
		// Escaped chmod CSRF + title/labels (security LLL3 / LLL4).
		$permCsrf = htmlspecialchars((string) getCSRFToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$permEsc = static function (string $k) use ($login): string {
			return htmlspecialchars((string) $login->getKeywordUC($k), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$permTitle = $permEsc('permissions_change');
		$permUser = $permEsc('permissions_user');
		$permGroup = $permEsc('permissions_group');
		$permOthers = $permEsc('permissions_others');
		$permRead = $permEsc('permissions_read');
		$permWrite = $permEsc('permissions_write');
		$permExec = $permEsc('permissions_execute');
		$permTotal = $permEsc('permissions_total');
		$permTarget = $permEsc('permissions_target');
		$permTargetFile = $permEsc('permissions_target_file');
		$permTargetDir = $permEsc('permissions_target_dir');
		$permTargetAll = $permEsc('permissions_target_all');
		$permRecurse = $permEsc('permissions_recursively');
?>
		<form name="frmsend" method="post" action="/display.php" accept-charset="utf-8">
			<input type='hidden' name='frm_token' value='<?= $permCsrf ?>'>
			<input type="hidden" name="frm_ffile_c_file_permission_f">
<?php
		$post['frm_o_o'] = $this->__http_vars['frm_o_o'];
		$this->print_input_vars($post);
?>
			<input type="hidden" id="frm_ffile_c_recursive_f" name="frm_ffile_c_recursive_f" value="Off">
			<input type="hidden" id="frm_ffile_c_target_f" name="frm_ffile_c_target_f" value="all">
			<input type="hidden" id="frm_action" name="frm_action" value="update">
			<input type="hidden" id="frm_subaction" name="frm_subaction" value="perm">
		</form>

<div style="padding:0px; border:1px solid #eee; background-color: #def; width: 330px; margin: 0 auto;">
	<table cellpadding="10" cellspacing="5" border="0" width="100%" style="background-color:#efead8;">
		<tr>
			<td nowrap width="100%" align="center"><?= $permTitle ?></td>
		</tr>
	</table>

	<form name="chmod" method="get" action="/display.php" accept-charset="utf-8">
		<table cellpadding="0" cellspacing="0" border="0" width="100%">
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr class="tablerow0">
				<td width="100" class="col">&nbsp;</td>
				<td width="75" align="center"><?= $permUser ?></td>
				<td width="75" align="center"><?= $permGroup ?></td>
				<td width="75" align="center"><?= $permOthers ?></td>
			</tr>
			<tr class="tablerow1">
				<td class="col">&nbsp;</td>
				<td align="center"><input type="checkbox" name="userall" onclick="allrights(document.chmod,this,'user');"></td>
				<td align="center"><input type="checkbox" name="groupall" onclick="allrights(document.chmod,this,'group');"></td>
				<td align="center"><input type="checkbox" name="otherall" onclick="allrights(document.chmod,this,'other');"></td>
			</tr>
			<tr class="tablerow0">
				<td class="col"><?= $permRead ?></td>
				<td align="center"><input type="checkbox" name="ru" onclick="changerights(document.chmod,this,'user',4);"></td>
				<td align="center"><input type="checkbox" name="rg" onclick="changerights(document.chmod,this,'group',4);"></td>
				<td align="center"><input type="checkbox" name="ro" onclick="changerights(document.chmod,this,'other',4);"></td>
			</tr>
			<tr class="tablerow1">
				<td class="col"><?= $permWrite ?></td>
				<td align="center"><input type="checkbox" name="wu" onclick="changerights(document.chmod,this,'user',2);"></td>
				<td align="center"><input type="checkbox" name="wg" onclick="changerights(document.chmod,this,'group',2);"></td>
				<td align="center"><input type="checkbox" name="wo" onclick="changerights(document.chmod,this,'other',2);"></td>
			</tr>
			<tr class="tablerow0">
				<td class="col"><?= $permExec ?></td>
				<td align="center"><input type="checkbox" name="eu" onclick="changerights(document.chmod,this,'user',1);"></td>
				<td align="center"><input type="checkbox" name="eg" onclick="changerights(document.chmod,this,'group',1);"></td>
				<td align="center"><input type="checkbox" name="eo" onclick="changerights(document.chmod,this,'other',1);"></td>
			</tr>
			<tr>
				<td colspan="4" height="2">&nbsp;</td>
			</tr>
			<tr class="tablerow1">
				<td class="col"><?= $permTotal ?></td> 
				<td align="center"><input type="text" size="1" name="user" class="textchmoddisable" value="<?= $user ?>"></td>
				<td align="center"><input type="text" size="1" name="group" class="textchmoddisable" value="<?= $group ?>"></td>
				<td align="center"><input type="text" size="1" name="other" class="textchmoddisable" value="<?= $other ?>"></td>
			</tr>
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
<?php
	if ($ffile->ttype === 'directory') {
?>
			<tr>
				<td colspan="4">&nbsp;&nbsp;<?= $permTarget ?>:&nbsp;
					<select name="frm_ffile_c_target_f">
						<option value="file"><?= $permTargetFile ?></option>
						<option value="dir"><?= $permTargetDir ?></option>
						<option SELECTED value="all"><?= $permTargetAll ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr>
				<td colspan="4">&nbsp;&nbsp;<input type="checkbox" name="frm_ffile_c_recursive_f">&nbsp;<?= $permRecurse ?></td>
			</tr>
<?php
	}
?>
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr>
				<td colspan="4" align="right"><input style="margin:5px" type="button" onclick="sendchmod(document.chmod,document.frmsend)" class="submitbutton" name="change" value="&nbsp;&nbsp;Change&nbsp;&nbsp;"></td>
			</tr>
		</table>
	</form>

	<script>
		document.chmod.user.disabled = true;
		document.chmod.group.disabled = true;
		document.chmod.other.disabled = true;

		setpermission(document.chmod, 'user', <?= (int) $user ?>);
		setpermission(document.chmod, 'group', <?= (int) $group ?>);
		setpermission(document.chmod, 'other', <?= (int) $other ?>);
	</script>

</div>
<?php
	}

	function print_file_ownership($ffile)
	{
		global $gbl, $sgbl, $login;

		$current = (is_object($ffile) && isset($ffile->other_username) && is_scalar($ffile->other_username))
			? (string) $ffile->other_username : '';
		$user = (is_object($ffile) && isset($ffile->__username_o) && is_scalar($ffile->__username_o))
			? (string) $ffile->__username_o : '';
		$isDir = is_object($ffile) && isset($ffile->ttype) && $ffile->ttype === 'directory';
		$isAdmin = is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin();
		$confirm = (is_object($login) && method_exists($login, 'getKeywordUC'))
			? $login->getKeywordUC('ownership_confirm') : 'Do You Really want to set this ownership Recursively?';
		$title = (is_object($login) && method_exists($login, 'getKeywordUC'))
			? $login->getKeywordUC('ownership_change') : 'Change Ownership';
		$lblCurrent = (is_object($login) && method_exists($login, 'getKeywordUC'))
			? $login->getKeywordUC('ownership_current') : 'Current';
		$lblUser = (is_object($login) && method_exists($login, 'getKeywordUC'))
			? $login->getKeywordUC('ownership_user') : 'User';
		$lblGroup = (is_object($login) && method_exists($login, 'getKeywordUC'))
			? $login->getKeywordUC('ownership_group') : 'Group';
		$lblRecurse = (is_object($login) && method_exists($login, 'getKeywordUC'))
			? $login->getKeywordUC('ownership_recursively') : 'Change Ownership Recursively';
		$webUser = (is_file('/etc/os-release') && is_readable('/etc/os-release')
			&& str_contains((string) @file_get_contents('/etc/os-release'), 'Ubuntu'))
			? 'www-data' : 'apache';
		$oo = (isset($this->__http_vars['frm_o_o']) && is_array($this->__http_vars['frm_o_o']))
			? $this->__http_vars['frm_o_o'] : array();
?>

		<script>
			function sendchown(a, b) {
				b.frm_ffile_c_user_f.value = a.frm_ffile_c_user_f.value;
				b.frm_ffile_c_group_f.value = a.frm_ffile_c_group_f.value;

				if (typeof a.frm_ffile_c_recursive_f != 'undefined') {
					if (confirm(<?= json_encode($confirm) ?>)) {
						b.frm_ffile_c_recursive_f.value = 'on';
					} else {
						b.frm_ffile_c_recursive_f.value = 'off';
					}
				} else {
					b.frm_ffile_c_recursive_f.value = 'off';
				}

				b.submit();
			}
		</script>

<?php
		// Escaped ownership CSRF (security LLL3).
		$ownCsrf = htmlspecialchars((string) getCSRFToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
		<form name="frmsend" method="post" action="/display.php" accept-charset="utf-8">
			<input type='hidden' name='frm_token' value='<?= $ownCsrf ?>'>
			<input type="hidden" name="frm_ffile_c_file_ownership_f">
<?php
		$post['frm_o_o'] = $oo;
		$this->print_input_vars($post);
?>
			<input type="hidden" id="frm_ffile_c_user_f" name="frm_ffile_c_user_f" value="">
			<input type="hidden" id="frm_ffile_c_group_f" name="frm_ffile_c_group_f" value="">
			<input type="hidden" id="frm_ffile_c_recursive_f" name="frm_ffile_c_recursive_f" value="Off">
			<input type="hidden" id="frm_action" name="frm_action" value="update">
			<input type="hidden" id="frm_subaction" name="frm_subaction" value="own">
		</form>

<div style="padding:0px; border:1px solid #eee; background-color: #def; width: 330px; margin: 0 auto;">
	<table cellpadding="10" cellspacing="5" border="0" width="100%" style="background-color:#efead8;">
		<tr>
			<td nowrap width="100%" align="center"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></td>
		</tr>
	</table>
	<form name="chown" method="get" action="/display.php" accept-charset="utf-8">
		<table cellpadding="0" cellspacing="0" border="0" width="100%">
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr>
				<td colspan="1">&nbsp;&nbsp;<?= htmlspecialchars($lblCurrent, ENT_QUOTES, 'UTF-8') ?>:</td>
				<td colspan="3"><?= htmlspecialchars($current, ENT_QUOTES, 'UTF-8') ?></td>
			</tr>
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr>
				<td colspan="1">&nbsp;&nbsp;<?= htmlspecialchars($lblUser, ENT_QUOTES, 'UTF-8') ?>:</td>
				<td colspan="3"><select name="frm_ffile_c_user_f">
						<option SELECTED value="<?= htmlspecialchars($user, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($user, ENT_QUOTES, 'UTF-8') ?></option>
<?php
		if ($webUser !== '' && $webUser !== $user) {
?>
						<option value="<?= htmlspecialchars($webUser, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($webUser, ENT_QUOTES, 'UTF-8') ?></option>
<?php
		}
		if ($webUser !== 'apache' && $user !== 'apache') {
?>
						<option value="apache">apache</option>
<?php
		}
		if ($isAdmin && $user !== 'root') {
?>
						<option value="root">root</option>
<?php
		}
?>
					</select>
				</td>
			</tr>
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr>
				<td colspan="1">&nbsp;&nbsp;<?= htmlspecialchars($lblGroup, ENT_QUOTES, 'UTF-8') ?>:</td>
				<td colspan="3"><select name="frm_ffile_c_group_f">
						<option SELECTED value="<?= htmlspecialchars($user, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($user, ENT_QUOTES, 'UTF-8') ?></option>
<?php
		if ($webUser !== '' && $webUser !== $user) {
?>
						<option value="<?= htmlspecialchars($webUser, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($webUser, ENT_QUOTES, 'UTF-8') ?></option>
<?php
		}
		if ($webUser !== 'apache' && $user !== 'apache') {
?>
						<option value="apache">apache</option>
<?php
		}
		if ($isAdmin && $user !== 'root') {
?>
						<option value="root">root</option>
<?php
		}
?>
					</select>
				</td>
			</tr>
<?php
	if ($isDir) {
?>
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr>
				<td colspan="4">&nbsp;&nbsp;<input type="checkbox" name="frm_ffile_c_recursive_f">&nbsp;<?= htmlspecialchars($lblRecurse, ENT_QUOTES, 'UTF-8') ?></td>
			</tr>
<?php
	}
?>
			<tr>
				<td colspan="4" height="4">&nbsp;</td>
			</tr>
			<tr>
				<td colspan="4" align="right"><input style="margin:5px" type="button" onclick="sendchown(document.chown,document.frmsend)" class="submitbutton" name="change" value="&nbsp;&nbsp;Change&nbsp;&nbsp;"></td>
			</tr>
		</table>
	</form>
</div>

<?php
	}

	function object_variable_file($stuff, $variable)
	{
		global $gbl, $sgbl, $login, $ghtml;

	//	$sgbl->method = 'post';
		$sgbl->method = 'get';

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);
		$descr = $this->get_classvar_description_after_overload($class, $variable);

		$rv = new FormVar();
		$rv->name = $variable;
		$rv->desc = $descr[2];
		$rv->type = 'file';

		return $rv;
	}

	function object_variable_fileselect($stuff, $variable, $opt = null)
	{
		$valstring = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);

		$rvr = new formVar();

		if ($value) {
			$rvr->value = $value;
		}

		$needstr = null;
		$descr = $this->get_classvar_description_after_overload($class, $variable);

		$desc = getNthToken($descr[2], 1);
		if (char_search_a($descr[0], 'n')) {
			$rvr->need = 'yes';
		}

		$estring = null;
		if ($opt) {
			foreach ($opt as $key => $val) $rvr->$key = $val;
		}

		$rvr->name = "frm_{$class}_c_$variable";
		$rvr->desc = $desc;
		$rvr->type = 'fileselect';

		return $rvr;
	}

	function object_variable_image($stuff, $variable, $opt = null)
	{
		$valstring = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);

		$needstr = null;
		$descr = $this->get_classvar_description_after_overload($class, $variable);

		$desc = getNthToken($descr[2], 1);

		$rvr = new formVar();
		$estring = null;

		if ($opt) {
			foreach ($opt as $key => $val) $rvr->$key = $val;
		}

		$rvr->name = "frm_{$class}_c_$variable";
		$rvr->desc = $desc;
		$rvr->type = 'image';

		return $rvr;
	}

	function url_encode($value) // [FIXME] Remove this useless function and rewrite the code
	{
		return urlencode($value);
	}

	function object_variable_modify($stuff, $variable, $opt = null)
	{
		$valstring = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);

		$rvr = new FormVar();

		if ($value) {
			$rvr->value = $value;
		}

		$needstr = null;
		$descr = $this->get_classvar_description_after_overload($class, $variable);

		$desc = getNthToken($descr[2], 1);
		
		if (char_search_a($descr[0], 'n')) {
			$rvr->need = 'yes';
		}

		$estring = null;

		if ($opt) {
			foreach ($opt as $key => $value) if ($key === 'postvar') {
				$postvar = new FormVar();
				$postvar->option = $value['val'][1];
				$postvar->name = "frm_{$class}_c_{$value['var']}";
				$postvar->type = 'select';
				$rvr->postvar = $postvar;
			} else {
				$rvr->$key = $value;
			}
		}

		$rvr->name = "frm_{$class}_c_$variable";
		$rvr->desc = $desc;
		$rvr->type = 'modify';

		return $rvr;
	}

	function object_variable_show_select($stuff, $variable, $list)
	{
		$value = null;

		$rvr = new FormVar();
		$rvr->name = $variable;
		$rvr->desc = 'Show';
		$rvr->type = 'select';

		$rvr->option = $this->object_variable_option(false, $list, $value, true);

		return $rvr;
	}

	function is_special_url($stuff)
	{
		return is_object($stuff);
	}

	function is_special_variable($stuff)
	{
		return is_object($stuff);
	}

	function object_variable_select($stuff, $variable, $list, $assoc = false)
	{
		$value = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);

		if (!is_array($list)) {
			$list = array();
		}

		if (!is_object($stuff)) {
			$flist = $assoc ? array_keys($list) : $list;
			$value = getFirstFromList($flist);
		}

		if ($this->is_special_variable($list)) {
			$descr = $list->descr;
			$list = $list->list;
		} else {
			$descr = $this->get_classvar_description_after_overload($class, $variable);
		}
		if (!is_array($descr) || !isset($descr[2])) {
			$descr = array('', '', is_string($variable) ? $variable : '');
		}

		$desc = $this->get_form_variable_name($descr[2]);
		$string = $this->do_object_variable_select($class, $variable, $desc, $list, $value, $assoc);

		return $string;
	}

	function do_object_variable_select($class, $variable, $desc, $list, $value, $assoc = false)
	{
		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_c_$variable";
		$rvr->desc = $desc;
		$rvr->type = 'select';

		$rvr->option = $this->object_variable_option(false, $list, $value, $assoc);

		return $rvr;
	}

	function object_variable_multiselect($stuff, $variable, $list)
	{
		$value = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);


		$descr = $this->get_classvar_description_after_overload($class, $variable);

		$desc = $this->get_form_variable_name($descr[2]);

		$string = $this->do_object_variable_multiselect($class, $variable, $desc, $list, $value);

		return $string;
	}

	function do_object_variable_multiselect($class, $variable, $desc, $list, $value)
	{
		$ret = new FormVar();
		$ret->name = "frm_{$class}_c_$variable";
		$ret->desc = $desc;
		$ret->type = 'multiselect';

		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_a_$variable";
		$rvr->option = $this->object_variable_option(true, $list);
		$ret->variable1 = $rvr;

		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_b_$variable";
		$rvr->option = $this->object_variable_option(true, $value);
		$ret->variable2 = $rvr;

		return $ret;
	}

	function object_variable_nomodify($stuff, $variable, $value = null)
	{
		$this->fix_stuff_or_class($stuff, $variable, $class, $svalue);

		if ($value === null) {
			$value = $svalue;
		}

		if ($this->is_special_variable($value)) {
			$descr = $value->descr;
			$value = $value->value;
		} else {
			$descr = $this->get_classvar_description_after_overload($class, $variable);
		}

		$desc = $descr[2];

		if (is_array($value)) {
			$value = implode('\n', $value);
		}

		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_c_$variable";
		$rvr->desc = $desc;
		$rvr->type = 'nomodify';
		$rvr->value = $value;

		return $rvr;
	}

	function object_variable_warning($stuff, $variable, $value = null)
	{
		$this->fix_stuff_or_class($stuff, $variable, $class, $svalue);

		if ($value === null) {
			$value = $svalue;
		}

		if ($this->is_special_variable($value)) {
			$descr = $value->descr;
			$value = $value->value;
		} else {
			$descr = $this->get_classvar_description_after_overload($class, $variable);
		}

		$desc = $descr[2];

		if (is_array($value)) {
			$value = implode('\n', $value);
		}

		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_c_$variable";
		$rvr->desc = $desc;
		$rvr->type = 'warning';
		$rvr->value = $value;

		return $rvr;
	}

	function xml_variable_endblock()
	{
		return ' </block> </start>';
	}

	function object_variable_button($name)
	{
		$name = ucfirst($name);
		$rvr = new FormVar();
		$rvr->type = 'button';
	//	$rvr->name = 'frm_change';

		if ($name === 'updateall') {
			$rvr->name = 'frm_submit_all';
		} else {
			$rvr->name = 'frm_submit';
		}

		$rvr->value = $name;

		return $rvr;
	}

	function object_variable_check($stuff, $variable, $def = null)
	{
		$value = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);

		//Hack Hack... Handling used separately...
		if (csb($variable, 'used_s_')) {
			$nclass = $class;
			$nvariable = strfrom($variable, 'used_s_');
			$value = $stuff->used->$nvariable;
		} else {
			$nvariable = $variable;
			$nclass = $class;
		}

		if ($value === 'on') {
			$value = 'yes';
		}

		$descr = $this->get_classvar_description_after_overload($nclass, $nvariable);
		if (!is_array($descr) || !isset($descr[2])) {
			$descr = array('', '', is_string($nvariable) ? $nvariable : '');
		}

		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_c_{$variable}_aaa_checkname";
		$rvr->desc = $descr[2];
		$rvr->type = 'hidden';
		$rvr->value = 'off';
		$ret[] = $rvr;

		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_c_{$variable}_aaa_checked";
		$rvr->desc = $descr[2];
		$rvr->type = 'checkbox';
		$rvr->checked = $value;
		$rvr->value = 'on';
		$ret[] = $rvr;

		return $ret;
	}

	function object_variable_hidden($key, $value)
	{
		$string = null;

		if (is_array($value)) {
			foreach ($value as $k => $v) {
				$str = "{$key}" . "[$k]";
				$rvr = new FormVar();
				$rvr->name = $str;
				$rvr->value = $v;
				$rvr->type = 'hidden';
				$ret[] = $rvr;
			}
		} else {
			$rvr = new FormVar();
			$rvr->name = $key;
			$rvr->value = $value;
			$rvr->type = 'hidden';
			$ret[] = $rvr;
		}

		return $ret;
	}

	function object_variable_hiddenlist($hlist)
	{
		foreach ($hlist as $key => $val) $a[] = $this->object_variable_hidden($key, $val);

		return lx_array_merge($a);
	}

	function object_variable_htmltextarea($stuff, $variable, $value = null, $nonameflag = false)
	{
		$this->fix_stuff_or_class($stuff, $variable, $class, $nvalue);
		$name = "frm_{$class}_c_{$variable}";
/*
		if (!$value) {
			$value = $nvalue;
		}

		if ($nonameflag) {
			$name = null;
		}
*/
		$descr = $this->get_classvar_description_after_overload($class, $variable);
		$val = exec_class_method($class, 'getTextAreaProperties', $variable);

		$rvr->name = $name;
		$rvr->desc = $descr[2];
		$rvr->height = $val['height'];
		$rvr->width = $val['width'];
		$rvr->value = $value;
		$rvr->type = 'htmltextarea';

		return $rvr;
	}

	function object_variable_textarea($stuff, $variable, $value = null, $nonameflag = false)
	{
		$this->fix_stuff_or_class($stuff, $variable, $class, $nvalue);
		$name = "frm_{$class}_c_{$variable}";

		if (!$value) {
			$value = $nvalue;
		}
		if ($nonameflag) {
			$name = null;
		}

		$descr = $this->get_classvar_description_after_overload($class, $variable);
		$val = exec_class_method($class, 'getTextAreaProperties', $variable);

		$rvr = new FormVar();
		$rvr->name = $name;
		$rvr->desc = $descr[2];
		$rvr->height = $val['height'];
		$rvr->width = $val['width'];
		$rvr->value = $value;
		$rvr->type = 'textarea';

		return $rvr;
	}

	function object_variable_command($type, $desc)
	{
		$rvr = new FormVar();
		$rvr->type = $type;
		$rvr->desc = $desc;

		return $rvr;
	}

	function object_inherit_filter()
	{
		return null; // Don't inherit hpfilter.
	}

	function object_inherit_accountselect()
	{
		return $this->object_variable_inherit('frm_accountselect');
	}

	function object_inherit_classpath()
	{
		$a1 = $this->object_variable_inherit('frm_o_o');
		$a2 = $this->object_variable_inherit('frm_consumedlogin');

		return lx_merge_good($a1, $a2);
	}

	function html_variable_inherit($var = null)
	{
		$string = null;
		// Escaped inherit hiddens (security JJJ1).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};

		foreach ($this->__http_vars as $key => $value) {
			if ($var && $var != $key) {
				continue;
			} elseif (!char_search_a($key, "_c_")) {
				continue;
			}

			if (is_array($value)) {
				foreach ($value as $k => $v) {
					if (is_array($v)) {
						foreach ($v as $nk => $nv) {
							$str = "{$key}" . "[$k][$nk]";
							$strEsc = $esc($str);
							$nvEsc = $esc($nv);
?>

			<input type="hidden" id="<?= $strEsc ?>" name="<?= $strEsc ?>" value="<?= $nvEsc ?>">
<?php
						}
					} else {
						$str = "{$key}" . "[$k]";
						$strEsc = $esc($str);
						$vEsc = $esc($v);
?>

			<input type="hidden" id="<?= $strEsc ?>" name="<?= $strEsc ?>" value="<?= $vEsc ?>">
<?php
					}
				}
			} else {
				if (!$value) {
					continue;
				}
				$str = (string) $key;
				$strEsc = $esc($str);
				$valEsc = $esc($value);
?>

			<input type="hidden" id="<?= $strEsc ?>" name="<?= $strEsc ?>" value="<?= $valEsc ?>">
<?php
			}
		}

		return $string;
	}

	function object_variable_inherit($var = null)
	{
		$ret = null;

		foreach ($this->__http_vars as $key => $value) {
			if ($var) {
				if ($var != $key) {
					continue;
				}
			} else {
				if (!char_search_a($key, "_c_")) {
					continue;
				}
			}

			if (is_array($value)) {
				foreach ($value as $k => $v) {
					if (is_array($v)) {
						foreach ($v as $nk => $nv) {
							$rvr = new FormVar();
							$str = "{$key}" . "[$k][$nk]";
							$rvr->name = $str;
							$rvr->value = $nv;
							$rvr->type = "hidden";

							$ret[] = $rvr;
						}

					} else {
						$rvr = new FormVar();
						$str = "{$key}" . "[$k]";
						$rvr->name = $str;
						$rvr->value = $v;
						$rvr->type = "hidden";

						$ret[] = $rvr;
					}
				}
			} else {

				if (!$value) {
					continue;
				}

				$rvr = new FormVar();
				$rvr->name = $key;
				$rvr->value = $value;
				$rvr->type = "hidden";
				$ret[] = $rvr;
			}

		}

		return $ret;
	}

	function object_variable_listquota($parent, $stuff, $variable, $list = null)
	{
		global $gbl, $sgbl, $ghtml;

		$value = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);

		$descr = $this->get_classvar_description_after_overload($class, $variable);
		$desc = $this->get_form_variable_name($descr[2]);

		$cvar = $variable;

		$listvariable = "listpriv_s_" . $variable;

		if (cse($cvar, "_sing")) {
			$realvar = strtil($cvar, "_sing");
			$listvar = $realvar . "_list";
			if (!$list) {
				$list = $parent->listpriv->$listvar;
			}
			$string = $this->do_object_variable_select($class, $listvariable, $desc, $list, $value);
		} else {
			$listvar = $cvar;
			if (!$list) {
				$list = $parent->listpriv->$listvar;
			}
			$string = $this->do_object_variable_multiselect($class, $listvariable, $desc, $list, $value);
		}

		return $string;
	}

	function object_variable_quota($parent, $stuff, $variable)
	{
		global $gbl, $sgbl, $ghtml;

		$parent = $parent->getClientParentO();

		$value = null;

		$this->fix_stuff_or_class($stuff, $variable, $class, $value);

		$descr = $this->get_classvar_description_after_overload($class, $variable);

		$cvar = $variable;

		if ($value === 'Unlimited') {
			$value = null;
		}

		$check = (trim($value) !== "") ? 'no' : 'yes';

		if (is_object($stuff)) {
			if (isOn($value)) {
				$chval = 'yes';
			} else {
				$chval = 'no';
			}
		} else {
			$cl = get_name_without_template($stuff);
			if (isOn(exec_class_method($cl, "getDefaultValue", $variable))) {
				$chval = 'yes';
			} else {
				$chval = "no";
			}
		}

		if (cse($variable, "_flag")) {
			$rvr = new FormVar();
			$rvr->name = "frm_{$class}_c_priv_s_{$variable}_aaa_checkname";
			$rvr->desc = $descr[2];
			$rvr->type = "hidden";
			$rvr->value = "off";
			$ret[] = $rvr;

			if ($parent->priv->isOn($variable)) {
				$rvr = new FormVar();
				$rvr->name = "frm_{$class}_c_priv_s_{$variable}_aaa_checked";
				$rvr->desc = $descr[2];
				$rvr->type = "checkbox";
				$rvr->checked = $chval;
				$rvr->value = "on";
				$ret[] = $rvr;
			} else {
				$rvr = new FormVar();
				$rvr->name = "frm_{$class}_c_priv_s_{$variable}_aaa_checked";
				$rvr->desc = $descr[2];
				$rvr->type = "checkbox";
				$rvr->checked = "disabled";
				$rvr->value = "off";
				$ret[] = $rvr;
			}

			return $ret;
		}

		if (is_unlimited($parent->priv->$cvar)) {
			$rvr = new FormVar();
			$rvr->name = "frm_{$class}_c_$variable";
			$rvr->type = "checkboxwithtext";
			$rvr->desc = $descr[2];
			$rvr->mode = "or";

			$text = new FormVar();
			$text->name = "frm_{$class}_c_priv_s_{$variable}_aaa_quotaname";
			$text->value = $value;
			$rvr->text = $text;

			$checkbox = new FormVar();
			$checkbox->desc = "Unlimited";
			$checkbox->name = "frm_{$class}_c_priv_s_{$variable}_aaa_unlimited";
			$checkbox->checked = $check;
			$checkbox->value = "yes";
			$rvr->checkbox = $checkbox;
			$ret[] = $rvr;

			$rvr = new FormVar();
			$rvr->type = "hidden";
			$rvr->value = "Unlimited";
			$rvr->name = "frm_{$class}_c_priv_s_{$variable}_aaa_quotamax";
			$ret[] = $rvr;
		} else {
			$quotaleft = $parent->getEffectivePriv($cvar, $class);

			if (isHardQuotaVariableInClass($class, $cvar)) {
				$quotaleft += $value;
			}

			$totalstring = null;
			$totalstring = "Total: " . $parent->priv->$cvar;

			if (cse($class, "template")) {
				$totalstring = null;
				$quotaleft = $parent->priv->$cvar;
			}

			if ($value === "") {
				$value = $quotaleft;
			}

			$rvr = new FormVar();
			$rvr->type = "modify";
			$rvr->texttype = "text";
			$rvr->value = $value;
			$rvr->desc = $descr[2];
			$rvr->name = "frm_{$class}_c_priv_s_{$variable}_aaa_quotaname";
			$rvr->posttext = "Max $quotaleft $totalstring";
			$rvr->format = "integer";
			$ret[] = $rvr;

			$rvr = new FormVar();
			$rvr->type = "hidden";
			$rvr->value = $quotaleft;
			$rvr->name = "frm_{$class}_c_priv_s_{$variable}_aaa_quotamax";
			$ret[] = $rvr;

		}

		return $ret;
	}

	function object_variable_startblock($obj, $class, $title, $url = null)
	{
		if (!$url) {
			$url = $_SERVER['PHP_SELF'];
		}

		if (!$class) {
			$class = get_class($obj);
		}

		$domdesc = get_classvar_description($class);
		$server = '';
		try {
			$server = $this->print_machine($obj);
		} catch (Throwable $e) {
			$server = '';
		}

		$id = '';
		try {
			$id = (is_object($obj) && method_exists($obj, 'getId')) ? (string) $obj->getId() : '';
		} catch (Throwable $e) {
			$id = (is_object($obj) && isset($obj->nname)) ? (string) $obj->nname : '';
		}

		$formname = fix_nname_to_be_variable("$title{$id}");

		$header = new FormVar();
		$header->form = $formname;
		$header->formtype = "enctype=\"multipart/form-data\"";

		if ($title) {
			$header->title = "$title for {$id} $server";
		} else {
			$header->title = null;
		}

		$header->url = $url;

		return $header;
	}

	function object_variable_oldpassword($class, $var, $descr)
	{
		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_c_{$var}";
		$rvr->desc = $descr[2];
		$rvr->texttype = "password";
		$rvr->valid = "yes";
		$rvr->type = "modify";
		$rvr->need = "yes";

		return $rvr;
	}

	function object_variable_password($class, $var)
	{
		$desc = get_classvar_description($class, $var);

		$rvr = new FormVar();
		$rvr->name = "frm_{$class}_c_{$var}";
		$rvr->desc = $desc[2];
		$rvr->texttype = "password";
		$rvr->confirm_password = true;
		$rvr->valid = "yes";
		$rvr->type = "modify";
		$rvr->need = "yes";
		$ret[] = $rvr;

		$rvr = new FormVar();
		$rvr->name = "frm_confirm_password";
		$rvr->desc = "Confirm Password";
		$rvr->texttype = "password";
		$rvr->type = "modify";
		$rvr->valid = "yes";
		$rvr->need = "yes";
		$rvr->match = "frm_{$class}_c_{$var}";
		$rvr->matchdesc = $desc[2];
		$ret[] = $rvr;

		return $ret;
	}

	function object_variable_option($multi, $list, $select = null, $assoc = null)
	{
		$string = null;
		$sel = null;

		if (!$list) {
			return null;
		}

		$match = false;

		foreach ((array)$list as $k => $l) {
			$value = ($assoc) ? $k : $l;

			if ($l === '--Disabled--') {
				$match = true;
			}

			if ($select !== "" && "$value" === "$select") {
				$match = true;
				$option["__v_selected_$value"] = $l;
			} else {
				$option[$value] = $l;
			}
		}

		// IF the select is nonnull and the the damn thing doesn't match, then there is some problem.
		// That is the current value isn't in the list of acceptable values.
		if (!$match && !$multi) {
			if ($select) {
				$sel['--Select One--'] = "--Select One ($select not in List)--";
			} else {
				$sel['--Select One--'] = '--Select One--';
			}
		}

		if ($sel) {
			$option = $sel + $option;
		}

		return $option;
	}

	function isSelectOne($var)
	{
		return ($var === '--Select One--');
	}

	function print_current_input_vars($ignore)
	{
		$this->print_input_vars($this->__http_vars, $ignore);
	}

	function print_current_input_var_unset_filter($key1, $arr)
	{
		if (!isset($this->__http_vars['frm_hpfilter'])) {
			return;
		}

		$post['frm_hpfilter'] = $this->__http_vars['frm_hpfilter'];

		foreach ($arr as $key2) {
			if (isset($post['frm_hpfilter'][$key1][$key2])) {
				unset($post['frm_hpfilter'][$key1][$key2]);
			}
		}

		$this->print_input_vars($post);
	}

	function print_input_vars($post, $ignore = array())
	{
		foreach ((array)$post as $key => $value) {
			if (array_search_bool($key, $ignore)) {
				continue;
			}

			if (is_array($value)) {
				foreach ($value as $k => $v) {
					if (is_array($v)) {
						foreach ($v as $nk => $nv) {
							if (is_array($nv)) {
								continue;
							}
?>

			<input type="hidden" id="<?= kloxo_string($key) ?>[<?= kloxo_string($k) ?>][<?= kloxo_string($nk) ?>]" name="<?= kloxo_string($key) ?>[<?= kloxo_string($k) ?>][<?= kloxo_string($nk) ?>]" value="<?= htmlspecialchars(kloxo_string($nv), ENT_QUOTES) ?>">
<?php
						}

					} else {
?>

			<input type="hidden" id="<?= kloxo_string($key) ?>[<?= kloxo_string($k) ?>]" name="<?= kloxo_string($key) ?>[<?= kloxo_string($k) ?>]" value="<?= htmlspecialchars(kloxo_string($v), ENT_QUOTES) ?>">
<?php
					}
				}
			} else {
?>

			<input type="hidden" id="<?= kloxo_string($key) ?>" name="<?= kloxo_string($key) ?>" value="<?= htmlspecialchars(kloxo_string($value), ENT_QUOTES) ?>">
<?php
			}
		}
	}

	function get_get_from_post($ignore, $list)
	{
		global $sgbl;

		// MR -- add token -- unnecessary except for form
	//	$string = "token=" . $sgbl->__var_csrf_token . "&";
		$string = '';

		if (!$list) {
			return $string;
		}

		foreach ($list as $key => $value) {
			if ($ignore && array_search_bool($key, $ignore)) {
				continue;
			}
			
			if (is_array($value)) {
				foreach ($value as $k => $v) {
					if (is_array($v)) {
						foreach ($v as $nk => $nv) {
							if (is_array($nv)) {
								continue;
							}
							$string .= kloxo_string($key) . "[" . kloxo_string($k) . "]" . "[" . kloxo_string($nk) . "]=" . rawurlencode(kloxo_string($nv)) . "&";
						}
					} else {
						$string .= kloxo_string($key) . "[" . kloxo_string($k) . "]=" . rawurlencode(kloxo_string($v)) . "&";
					}
				}
			} else {
				$string .= kloxo_string($key) . "=" . rawurlencode(kloxo_string($value)) . "&";
			}

		}

		$string = preg_replace("/&$/", "", $string);

		return $string;
	}

	function get_get_from_current_post($ignore)
	{
		return $this->get_get_from_post($ignore, $this->__http_vars);
	}

	function get_classvar_description_after_overload($class, $property)
	{
		global $gbl, $sgbl, $login;

		lxclass::resolve_class_differences($class, $property, $dclass, $dproperty);

		$classdesc = get_classvar_description($dclass);
		if (!is_array($classdesc) || !isset($classdesc[2])) {
			$classdesc = array('', '', is_string($dclass) && $dclass !== '' ? $dclass : '');
		}
		$prop_descr = get_classvar_description($dclass, $dproperty);
		if (!is_array($prop_descr)) {
			$prop_descr = array('', '', is_string($dproperty) && $dproperty !== '' ? $dproperty : '');
		}
		if (!isset($prop_descr[2]) || $prop_descr[2] === null) {
			$prop_descr[2] = is_string($dproperty) && $dproperty !== '' ? $dproperty : '';
		}
		$this->fix_variable_overload($prop_descr, $classdesc[2]);
		$prop_descr[2] = getNthToken($prop_descr[2], 1);

		return $prop_descr;
	}

	function fix_variable_overload(&$descr, $classdesc)
	{
		if (!is_array($descr)) {
			return;
		}

		foreach ($descr as &$d) {
			if (!is_string($d)) {
				continue;
			}
			if (strstr($d, "[%v]") !== false) {
				$d = str_replace("[%v]", kloxo_string($classdesc), $d);
			}
		}
		unset($d);
	}

	function generateParentListUrl($nobject)
	{
		$object = clone $nobject;
		$object->__parent_o = null;
		$parent = $object->getParentO();

		if (!$parent) {
			log_log("parent_state", "object {$object->getClName()} has no parent...");

			return null;
		}

		$plist[] = $parent;

		while (is_object($parent) && !$parent->isAdmin()) {
			$parent = $parent->getParentO();
			$plist[] = $parent;
		}

		$plist = array_reverse($plist);
		$i = 0;
		$string = null;
		$str = null;

		foreach ($plist as $p) {
			if (!$p || $p->isAdmin()) {
				continue;
			}

			if ($p->getParentO() && $p->getParentO()->isSingleObject($p->getClass())) {
				$string[] = "frm_o_o[$i][class]={$p->get__table()}";
			} else {
				$string[] = "frm_o_o[$i][class]={$p->get__table()}&frm_o_o[$i][nname]={$p->nname}";
			}

			$i++;
		}

		$class = strfrom($object->getClass(), "all_");

		if ($string) {
			$str = implode("&", $string);
		}

		return "?frm_action=list&frm_o_cname=$class&$str";
	}

	function generateEntireUrl($nobject, $top)
	{
		$object = clone $nobject;
		$object->__parent_o = null;
		$parent = $object->getParentO();

		if (!$parent) {
			log_log("parent_state", "object {$object->getClName()} has no parent...");

			return null;
		}

		$plist[] = $parent;

		while (!$parent->hasSameId($top)) {
			$parent = $parent->getParentO();

			if (!$parent) {
				log_log("parent_state", "object {$object->getClName()} has no parent...");

				return null;
			}
			$plist[] = $parent;
		}

		$plist = array_reverse($plist);
		$i = 0;

		foreach ($plist as $p) {
			if ($p->hasSameId($top)) {
				continue;
			}

			if ($p->getParentO() && $p->getParentO()->isSingleObject($p->getClass())) {
				$string[] = "frm_o_o[$i][class]={$p->get__table()}";
			} else {
				$string[] = "frm_o_o[$i][class]={$p->get__table()}&frm_o_o[$i][nname]={$p->nname}";
			}

			$i++;
		}

		$class = strfrom($object->getClass(), "all_");
		$string[] = "frm_o_o[$i][class]=$class&frm_o_o[$i][nname]={$object->nname}";

		$str = implode("&", $string);

		return "?frm_action=show&$str";
	}

	function pathArrayFromCurrentObject()
	{
		global $gbl;

		if (!isset($gbl) || !is_object($gbl) || !isset($gbl->__c_object) || !is_object($gbl->__c_object)) {
			return array();
		}

		$obj = $gbl->__c_object;
		$chain = array($obj);
		$guard = 0;
		$parent = method_exists($obj, 'getParentO') ? $obj->getParentO() : null;
		while (is_object($parent) && $guard < 20) {
			$guard++;
			$chain[] = $parent;
			if (method_exists($parent, 'isAdmin') && $parent->isAdmin()) {
				break;
			}
			$parent = method_exists($parent, 'getParentO') ? $parent->getParentO() : null;
		}

		$chain = array_reverse($chain);
		$path = array();
		foreach ($chain as $o) {
			if (!is_object($o) || !method_exists($o, 'getClass')) {
				continue;
			}
			try {
				$class = strtolower((string) $o->getClass());
			} catch (Throwable $e) {
				continue;
			}
			if ($class === '') {
				continue;
			}
			$entry = array('class' => $class);
			if (isset($o->nname) && is_scalar($o->nname)) {
				$entry['nname'] = (string) $o->nname;
			}
			$path[] = $entry;
		}

		return $path;
	}

	function getFullUrl($url, $p = "default")
	{
		if (is_array($url) || $this->is_special_url($url) || csb($url, "?") || csa($url, "display.php")) {
			return $url;
		}

		$k = 0;

		if ($p === "default") {
			$p = $this->frm_o_o;
			// Real property left null/empty (e.g. old kloxo_menu_title) must not
			// drop the object path — content tabs need frm_o_o for labels/selection.
			if ((!is_array($p) || $p === array())
				&& isset($this->__http_vars['frm_o_o'])
				&& is_array($this->__http_vars['frm_o_o'])
				&& $this->__http_vars['frm_o_o'] !== array()) {
				$p = $this->__http_vars['frm_o_o'];
			}
			// Last resort: rebuild from the page object (File Manager Permissions
			// and siblings must keep client+ffile in the tab href).
			// Do NOT rebuild when frm_o_o was cleared on purpose (kloxo_menu_title):
			// that empty array means "no object path", otherwise every left-menu
			// label on PHP Configure becomes "PHP Configure".
			$httpPathCleared = isset($this->__http_vars)
				&& array_key_exists('frm_o_o', $this->__http_vars)
				&& is_array($this->__http_vars['frm_o_o'])
				&& $this->__http_vars['frm_o_o'] === array();
			if (!$httpPathCleared && (!is_array($p) || $p === array())
				&& method_exists($this, 'pathArrayFromCurrentObject')) {
				$fromObj = $this->pathArrayFromCurrentObject();
				if (is_array($fromObj) && $fromObj !== array()) {
					$p = $fromObj;
				}
			}
		}

		if (!is_array($p)) {
			$p = array();
		}

		$url = "display.php?" . $url;
		$this->get_post_from_get($url, $path, $post);

		$k = kcount($p);

		if (isset($post['goback'])) {
			for ($i = 0; $i < $post['goback']; $i++) {
				unset($p[--$k]);
			}
		}

		if (isset($post['j'])) {
			$desc = get_classvar_description($post['j']['class']);

			if (is_array($desc) && isset($desc[0]) && csa($desc[0], "N")) {
				if ($p[$k - 1]['class'] === $post['j']['class']) {
					$k--;
				}
			}

			$p[$k]['class'] = $post['j']['class'];
			$p[$k]['nname'] = $post['j']['nname'];

			$k++;
		}

		if (isset($post['n'])) {
			$obj = $post['n'];

			if (csa($obj, "_s_")) {
				$l = explode("_s_", $obj);

				foreach ($l as $o) {
					$p[$k++]['class'] = $o;
				}
			} else {
				$p[$k++]['class'] = $post['n'];
			}
		}

		// Ka has to come AFTER n. Otherwise it won't work in the getshowalist, especially for web/easyinstaller combo.
		if (isset($post['k'])) {
			$desc = get_classvar_description($post['k']['class']);

			if (is_array($desc) && isset($desc[0]) && csa($desc[0], "N")) {
				if ($p[$k - 1]['class'] === $post['k']['class']) {
					$k--;
				}
			}

			$p[$k]['class'] = $post['k']['class'];
			$p[$k]['nname'] = $post['k']['nname'];

			$k++;
		}

		if (isset($post['o'])) {
			$obj = $post['o'];

			if (csa($obj, "_s_")) {
				$l = explode("_s_", $obj);

				foreach ($l as $o) {
					$p[$k++]['class'] = $o;
				}
			} else {
				$p[$k++]['class'] = $post['o'];
			}
		}

		if (isset($post['l'])) {
			$desc = get_classvar_description($post['l']['class']);

			if (is_array($desc) && isset($desc[0]) && csa($desc[0], "N")) {
				if ($p[$k - 1]['class'] === $post['l']['class']) {
					$k--;
				}
			}

			$p[$k]['class'] = $post['l']['class'];
			$p[$k]['nname'] = $post['l']['nname'];
		}

		$npost['frm_action'] = $post['a'];

		if (isset($post['sa'])) {
			$npost['frm_subaction'] = $post['sa'];
		}

		if (isset($post['dta'])) {
			$npost['frm_dttype']['var'] = $post['dta']['var'];
			$npost['frm_dttype']['val'] = $post['dta']['val'];
		}

		foreach ((array)$post as $k => $v) {
			if (csa($k, "_c_")) {
				$npost[$k] = $v;
			}
		}

		if ($p) {
			$npost['frm_o_o'] = $p;
		}

		if (isset($post['c'])) {
			$npost['frm_o_cname'] = $post['c'];
		}

		if (isset($post['frm_filter'])) {
			$npost['frm_filter'] = $post['frm_filter'];
		}

		if ($this->frm_consumedlogin) {
			$npost['frm_consumedlogin'] = 'true';
		}

		$url = "/display.php?" . $this->get_get_from_post(null, $npost);

		return $url;
	}

	function printObjectElement($parent, $class, $classdesc, $obj, $name, $width, $descr, $colcount)
	{
		global $gbl, $sgbl, $login;

		if (isset($obj->variable)) {
			$variable = "{$obj->variable} -> ";
		} else {
			$variable = "";
		}

		$skin_name = 'simplicity';
		$button_type = 'font';
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp)) {
					if (isset($sp->skin_name) && $sp->skin_name !== '') {
						$skin_name = $sp->skin_name;
					}
					if (isset($sp->button_type) && $sp->button_type !== '') {
						$button_type = $sp->button_type;
					}
				}
			}
		} catch (Throwable $e) {
		}

		$rclass = $class;

		list($graphtype, $graphwidth) = exec_class_method($rclass, "getGraphType");

		if ($name === 'syncserver') {
			$serverdiscr = pserver::createServerInfo(array($obj->syncserver), $class);
		}

		$__external = 0;

		$iconpath = get_image_path();

		if (isset($descr[$name]) && (csa($descr[$name][0], 'q') || csa($descr[$name][0], "D"))) {
			// For hard quota you need priv. For soft quota, you use used.
			// Missing used/priv after fast Add Domain must not TypeError the row.
			if (csa($descr[$name][0], 'h')) {
				$pname = (isset($obj->priv) && is_object($obj->priv) && method_exists($obj->priv, 'display'))
					? $obj->priv->display($name) : '-';
			} else {
				$pname = (isset($obj->used) && is_object($obj->used) && method_exists($obj->used, 'display'))
					? $obj->used->display($name) : '-';
			}
		} else {
			if (isset($descr[$name]) && csa($descr[$name][0], 'p')) {
				if (cse($name, "_per_f")) {
					$qrname = strtil($name, "_per_f");

					$priv = (isset($obj->priv) && is_object($obj->priv) && isset($obj->priv->$qrname)) ? $obj->priv->$qrname : 0;
					$used = (isset($obj->used) && is_object($obj->used) && isset($obj->used->$qrname)) ? $obj->used->$qrname : 0;

					$pname = array($priv, $used, null);
				} else {
					$pname = method_exists($obj, 'perDisplay') ? $obj->perDisplay($name) : array(0, 0, '');
				}
				if (!is_array($pname) || !isset($pname[0], $pname[1])) {
					$pname = array(0, 0, '');
				}
				if (!isset($pname[2])) {
					$pname[2] = '';
				}
			} else {
				$pname = $obj->display($name);

				// MR -- fix for client amount (use 0 instead -)
				if ($pname === ' - / ') { $pname = ' 0 / 0 '; }
				if (csa($pname, '- /')) { $pname = str_replace('- /', '0 /', $pname); }

				if ($name === 'resourceused') {
					if ($pname === '-') { $pname = '0'; }
				}

				$pname = Htmllib::fix_lt_gt($pname);

				// Escaped _lx* markup (security BBB1).
				$esc = static function ($s): string {
					return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				};
				$varEsc = $esc($variable);
				$isInfo = strtolower((string) $classdesc[2]) === 'information';

				if (csa($pname, '_lximg:')) {
					$pname = preg_replace_callback(
						'/_lximg:([^:]*):([^:]*):([^:]*):/',
						static function (array $m) use ($esc, $varEsc): string {
							$src = $esc($m[1]);
							$w = preg_match('/^[0-9]{1,4}$/', $m[2]) ? $m[2] : '16';
							$h = preg_match('/^[0-9]{1,4}$/', $m[3]) ? $m[3] : '16';

							return '<img title="' . $varEsc . $src . '" src="' . $src
								. '" width="' . $w . '" height="' . $h . '" alt="">';
						},
						$pname
					);
				} elseif (csa($pname, '_lxspan:')) {
					if (preg_match('/_lxspan:([^:]*):([^:]*):/', $pname, $m)) {
						$t1 = (string) $m[1];
						$t2 = (string) $m[2];
						if ($isInfo && strlen($t1) > 20) {
							$t1 = substr($t1, 0, 20) . '...';
						}
						$pname = '<span title="' . $varEsc . $esc($t2) . '"> ' . $esc($t1) . ' </span>';
					}
				} elseif (csa($pname, '_lxurl:')) {
					if (preg_match('/_lxurl:([^:]*):([^:]*):/', $pname, $m)) {
						$host = preg_replace('/[^A-Za-z0-9._:-]/', '', (string) $m[1]);
						$label = (string) $m[2];
						$show = $label;
						if ($isInfo && strlen($show) > 20) {
							$show = substr($show, 0, 20) . '...';
						}
						$pname = '<a title="' . $varEsc . $esc($label)
							. '" class="insidelist" target="_blank" href="//'
							. $esc($host) . '"> ' . $esc($show) . ' </a>';
					}
				} elseif (csa($pname, '_lxinurl:')) {
					if (preg_match('/_lxinurl:([^:]*):([^:]*):/', $pname, $m)) {
						$url = $this->getFullUrl((string) $m[1]);
						$label = (string) $m[2];
						$show = $label;
						if ($isInfo && strlen($show) > 20) {
							$show = substr($show, 0, 20) . '...';
						}
						$pname = '<a title="' . $varEsc . $esc($label)
							. '" class="insidelist" href="' . $esc($url) . '"> '
							. $esc($show) . ' </a>';
					}
				}

				if ($name === 'syncserver') {
					// Escaped title (security AAA1).
					$pname = '<span title="' . htmlspecialchars((string) $serverdiscr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $pname . '</span>';
				}
			}
		}

	//	$wrapstr = ($width === "100%") ? "wrap" : "nowrap";
		$widthval = str_replace("%", "", $width);
		$wrapstr = ((int)$widthval >= 25) ? "" : "nowrap";

		$target = null;
		$purl = null;

		$url = null;

		$__full_url = false;

		if ($name === 'parent_name_f' && csb($class, "all_")) {
			$url = $this->generateParentListUrl($obj);
			$ac_descr = $this->getActionDetails($url, $purl, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);
			$__full_url = true;
			$__full_url_t_identity = $__t_identity;
		}

		if (isset($descr[$name][3]) || csa($name, "abutton_")) {
			if (csa($name, "abutton_")) {
				$urlname = $obj->nname;
				$str = strfrom($name, "abutton_");
				$_tv = explode("_s_", $str);

				if ($_tv[0] === 'list') {
					$url = "a=list&c={$_tv[1]}";
				} else {
					if ($_tv[0] === 'show') {
						$url = "a=show&o={$_tv[1]}";
					} else {
						$url = "a=$_tv[0]&sa={$_tv[1]}";
					}
				}

				$url = "&k[class]=$class&k[nname]=$urlname&$url";

			} else {
				if ($this->is_special_url($descr[$name][3])) {
					$url = $descr[$name][3];
				} else {
					if (csb($descr[$name][3], "__stub")) {
						$url = $obj->getStubUrl($descr[$name][3]);
					} else {
						if (csb($class, "all_")) {
							$url = $this->generateEntireUrl($obj, $login);

							if (!$url) {
								/// That means that the object is dangling and has no parent.
								throw new lxException($login->getThrow("object_found_without_proper_parent"));
							}

							// Icon links that act (CPS, S: "a=update&sa=toggle_...") must act on the row's
							// real object; generateEntireUrl always builds a "show" URL, so clicking them
							// opened the object's page instead of toggling it and staying on the list.
							if (is_string($descr[$name][3]) && preg_match('/^a=update&sa=(toggle_[a-z_]+)$/', $descr[$name][3], $tm)) {
								$url = preg_replace('/^\?frm_action=show&/', '?frm_action=update&frm_subaction=' . $tm[1] . '&', $url, 1);
							}
						} else {
							$urlname = $obj->nname;
							$url = $descr[$name][3] . "&k[class]=$class&k[nname]=$urlname";
						}
					}
				}
			}

			if ($this->is_special_url($url)) {
				$purl = $url->purl;
				$target = $url->target;
				$url = $url->url;
				$purl = $this->getFullUrl($purl);
				$url = str_replace("[%s]", $obj->nname, $url);

				if (strpos($url, "http:/") !== false) {
					$__external = 1;
				}
			} else {
				$url = $this->getFullUrl($url);
			}

			$ac_descr = $this->getActionDetails($url, $purl, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);

		}

		$align = "align='left'";
		$valign = "valign='middle'";
		$image = 0;

		if (isset($descr[$name][0]) && csa($descr[$name][0], "e")) {
			$pname = strtolower((string)$pname);
			$property = "{$name}_v_$pname";

			$prop_descr = ($pname !== '') ? get_classvar_description($rclass, $property) : null;

			if (!$prop_descr) {
				dprint("Property Description for $rclass $property not Found <br /> \n");
				$label = $pname !== '' ? $pname : $name;
				$prop_descr = array('', '', $label, 'help' => $label);
			}

			$this->fix_variable_overload($prop_descr, $classdesc[2]);
			$image = $this->get_image($iconpath, $class, $property, ".gif");
			$help = $this->get_full_help($prop_descr['help'], $obj->getId());

			$alt = lx_strip_tags($help);

			$help = $this->get_action_or_display_help($help, "notice");

			// MR -- need this process to fix title
			$alt = preg_replace("/_lxspan:([^:]*):([^:]*):/", "$2", $alt);

			$helpJs = self::jsString(' ' . (string) $help);
			$align = "center onmouseover=\"changeContent('help',{$helpJs})\" onmouseout=\"changeContent('help','helparea')\"";

			if (!$sgbl->isBlackBackground()) {
				// Escaped title/src (security AAA1).
				$altEsc = htmlspecialchars((string) $alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$imgEsc = htmlspecialchars((string) $image, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				if ($button_type === 'image') {
					$pname = " <span title=\"{$altEsc}\"><img src=\"{$imgEsc}\" width=\"16\" height=\"16\" alt=\"\"></span>";
				} else {
					$pname = self::rowIconHtml(self::rowIconStatus((string) $property, (string) $pname), (string) $altEsc);
				}
			}

			$this->save_non_existant_image($image);
			$image = 1;
		}

		if (!$obj->isAction($name) && isset($descr[$name][0]) && char_search_a($descr[$name][0], "b")) {
			$pname = "";
		}

		$bgcolorstring = null;
		$forecolorstring = null;

		if ($sgbl->isBlackBackground()) {
			$bgcolorstring = "bgcolor=#000";
			$forecolorstring = "color=#999";
		}

		if ($url && $obj->isAction($name)) {
			$urlhelp = "";

			if (!$image) {
				$this->fix_variable_overload($ac_descr, $classdesc[2]);
				
				// When it is showing the parent name, it is showing the resource under that parent, nad not under this object.
				if ($__full_url) {
					$help = $this->get_full_help($ac_descr[2], $__full_url_t_identity);
				} else {
					$help = $this->get_full_help($ac_descr[2], $obj->getId());
				}

				$alt = lx_strip_tags($help);
				$help = $this->get_action_or_display_help($help, "action");
				$helpJs = self::jsString(' ' . (string) $help);
				$urlhelp = "onmouseover=\"changeContent('help',{$helpJs})\" onmouseout=\"changeContent('help','helparea')\"";

				if (strstr($descr[$name][0], "b") != null || csb($name, "abutton")) {
					if ($obj->isButton($name)) {
						if ($sgbl->isBlackBackground()) {
							$pname = "b";
						} else {
							// Escaped title/src (security AAA1).
							$altEsc = htmlspecialchars((string) $alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
							$tImgEsc = htmlspecialchars((string) $_t_image, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
							if ($button_type === 'image') {
								$pname = " <span title=\"{$altEsc}\"><img src=\"{$tImgEsc}\" height=\"15\" width=\"15\" alt=\"\"></span>";
							} else {
								$pname = self::rowIconHtml(self::rowIconAction((string) $name), (string) $altEsc);
							}
						}

						$align = "center";
					} else {
						$pname = "";
					}
				}
			}
?>
			<td <?= $bgcolorstring ?> <?= $wrapstr ?> <?= $align ?> class="collist"> <span title="<?= htmlspecialchars((string) $alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php
		//	$method = ($__external) ? "get" : $sgbl->method;
			$method = "get";

			if ($this->frm_action === 'selectshow') {
				$post['frm_action'] = 'selectshow';
				$post['frm_selectshowbase'] = $this->frm_selectshowbase;

			}

			$this->print_input_vars($post);
?>
<?php
			$downloadAttr = '';
			if ($name === 'pvdownload') {
				$dn = (is_object($obj) && isset($obj->base)) ? basename((string) $obj->base) : '';
				$dn = str_replace(array('"', "\r", "\n"), '', $dn);
				$downloadAttr = $dn !== ''
					? ' download="' . htmlspecialchars($dn, ENT_QUOTES) . '"'
					: ' download';
			}
			// Escaped list href/target (security KKK5).
			$urlHref = (string) $url;
			if (preg_match('#^\s*(javascript|data|vbscript):#i', $urlHref)) {
				$urlHref = '#';
			}
			$urlHrefEsc = htmlspecialchars($urlHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$tgtAttr = self::linkTargetAttr($target);
?>
				<a class="insidelist" <?= $tgtAttr ?> <?= $urlhelp ?> <?= $downloadAttr ?> href="<?= $urlHrefEsc ?>"> <?= $pname ?> </a></span>
			</td>
<?php

		} else {
			if (char_search_a($descr[$name][0], "p")) {
?>

			<td <?= $bgcolorstring ?> <?= $wrapstr ?> <?= $align ?> class="collist">
<?php
					$this->show_graph($pname[0], $pname[1], null, $graphwidth, $pname[2], $graphtype, $obj->getId(), $name);
?>

			</td>
<?php
			} else {
				// MR -- fix if data is array
				if (is_array($pname)) {
					$pname = implode(",", $pname);
				}

				if (csa($descr[$name][0], "W")) {
				//	$pname = str_replace("\n", "<br />\n", $pname);
					$pname = str_replace("[code]", "<div style='padding: 10px; margin: 10px; border: 1px solid #4aa'>", $pname);
					$pname = str_replace("[quote]", "<div style='background:#eee; padding: 10px; margin: 10px; border: 1px solid #aaa'> [b] QUOTE [/b]", $pname);
					$pname = str_replace("[b]", "<span style='font-weight:bold'>", $pname);
					$pname = str_replace("[/b]", "</span>", $pname);
					$pname = str_replace("[/code]", "</div>", $pname);
					$pname = str_replace("[/quote]", "</div>", $pname);
				//	$pname = "<table width='100%' style='background:white;padding:20px; margin:8px; border: 1px solid grey;' cellpadding='0' cellspacing='0'> <tr> <td> $pname </td> </tr> </table>  ";
					$pname = "<textarea style='width:100%; padding:2px; border:0; height:100px; resize:vertical; border: 1px solid #ccc'>$pname</textarea>";
				}

				$pname = str_replace("&lt;", "<", $pname);
				$pname = str_replace("&gt;", ">", $pname);

				$pname = str_replace("Unlimited", "&#x221E;", $pname);
			//	$pname = str_replace("Unlimited", "&#x007e;", $pname);
?>
			<td <?= $bgcolorstring ?> <?= $wrapstr ?> <?= $align ?> class="collist"> <?= $pname ?> </td>
<?php
			}
		}
	}

	function print_input($type, $name, $value, $extra = null)
	{
		// Escaped attrs (security AAA3). Extra limited to class=token.
		$typeEsc = htmlspecialchars((string) $type, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$nameEsc = htmlspecialchars((string) $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$valueEsc = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$extraAttr = '';
		if (is_string($extra) && preg_match('/^class=([A-Za-z0-9_-]+)$/', $extra, $m)) {
			$extraAttr = ' class="' . htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}
?>

			<input type="<?= $typeEsc ?>" name="<?= $nameEsc ?>" value="<?= $valueEsc ?>"<?= $extraAttr ?> />
<?php
	}

	function print_next_previous_link($object, $class, $place, $iconpath, $name, $page_value)
	{
		global $gbl, $sgbl, $login;

		// Allow-listed pager names + quoted attrs (security ZZ2).
		$allowed = array('first' => true, 'rewind' => true, 'prev' => true, 'next' => true, 'forward' => true, 'last' => true);
		$name = (string) $name;
		if (!isset($allowed[$name])) {
			return '';
		}
		$place = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $place);
		$formId = 'form' . $name . '_page_' . $place;
		$iconEsc = htmlspecialchars((string) $iconpath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$nameEsc = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$formEsc = htmlspecialchars($formId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		$filtername = $object->getFilterVariableForThis($class);
?>

		<form name="<?= $formEsc ?>" method="get" action="<?= htmlspecialchars((string) ($_SERVER['PHP_SELF'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" accept-charset="utf-8">
<?php
			$this->print_current_input_var_unset_filter($filtername, array('pagenum'));
			$this->print_current_input_vars(array('frm_hpfilter'));
			$this->print_input("hidden", "frm_hpfilter[$filtername][pagenum]", $page_value);
?>

		</form>
<?php
		$help = "<span class=bold> Action: </span> <br /> <br /> ";

		if ($name === 'forward' || $name === 'rewind') {
			$help .= ucfirst($name) . '  a few Pages.';
		} else {
			$help .= 'Go To ' . ucfirst($name) . ' Page.';
		}

		$helpJs = self::jsString((string) $help);
		// formId is allow-listed name + sanitized place (safe in JS identifier path).
		$link = '<a onmouseover="changeContent(\'help\',' . $helpJs . ')" '
			. 'onmouseout="changeContent(\'help\',\'helparea\')" '
			. 'href="javascript:document.' . $formId . '.submit()">'
			. '<img src="' . $iconEsc . '/' . $nameEsc . '_page.gif" align="absbottom" alt=""></a> ';

		return $link;
	}

	function listPageSizes($rclass)
	{
		$custom = exec_class_method($rclass, 'pageSizes');
		if (is_array($custom)) {
			$out = array();
			foreach ($custom as $n) {
				$n = (int) $n;
				if ($n > 0) {
					$out[] = $n;
				}
			}
			if ($out !== array()) {
				return $out;
			}
		}
		$rpagesize = (int) exec_class_method($rclass, 'perPage');
		if ($rpagesize < 1) {
			$rpagesize = 20;
		}

		return array((int) ($rpagesize / 2), $rpagesize, $rpagesize * 2, $rpagesize * 4, $rpagesize * 8, $rpagesize * 16);
	}

	function print_next_previous($object, $class, $place, $cgi_pagenum, $total_num, $pagesize)
	{
		global $gbl, $sgbl, $login;

		$iconpath = get_general_image_path() . "/icon";

		$search_brack_o = "<b>";
		$search_brack_c = "</b>";

		$prev_link = null;
		$first_link = null;
		$rewind_link = null;
?>

		<table width="10">
			<tr>
				<td bgcolor="#fff" nowrap>
<?php
		$first_link = $this->print_next_previous_link($object, $class, $place, $iconpath, "first", 1);

		$rewind_link = $this->print_next_previous_link($object, $class, $place, $iconpath, "rewind", ($cgi_pagenum + $cgi_pagenum % 2) / 2);
		$prev_link = $this->print_next_previous_link($object, $class, $place, $iconpath, "prev", max(1, ($cgi_pagenum - 1)));

		$next_link = null;
		$forward_link = null;
		$last_link = null;

		if ($total_num > $pagesize) {
			$page = $total_num / $pagesize;
			$page = explode('.', $page);
			$page = (isset($page[1])) ? $page[0] + 1 : $page[0];

			$left = $page - $cgi_pagenum;
			$next_link = $this->print_next_previous_link($object, $class, $place, $iconpath, "next", min(($cgi_pagenum + 1), $page));
			$forward_link = $this->print_next_previous_link($object, $class, $place, $iconpath, "forward", min($cgi_pagenum + ($left + ($left % 2)) / 2, $page));
			$last_link = $this->print_next_previous_link($object, $class, $place, $iconpath, "last", $page);

?>

			<?= $first_link ?> &nbsp; <?= $rewind_link ?> &nbsp; <?= $prev_link ?> <b><span class=pagetext>&nbsp;Page <?= $cgi_pagenum ?> (of <?= $page ?>)</span></b> <?= $next_link ?> <?= $forward_link ?> <?= $last_link ?>
<?php
			$search_brack_o = "  &nbsp;  (";
			$search_brack_c = ") ";
		}
?>

				</td>
			</tr>
		</table>
<?php
	}

	function print_machine($object)
	{
		if (!$object->isClass('client') && !$object->isLocalhost() && $object->syncserver != $object->nname) {
			// Escaped syncserver (security LLL2).
			$srv = htmlspecialchars((string) $object->syncserver, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

			return "(on {$srv})";
		}

		return '';
	}

	function printSearchTable($name_list, $parent, $class)
	{
		global $gbl, $sgbl, $login;

		$this->print_real_search($name_list, $parent, $class);
	}

	function get_class_description($class, $display = null)
	{
		$classdesc = get_classvar_description($class);

		if (!$classdesc) {
			// Escaped class error (security LLL4).
			$classEsc = htmlspecialchars((string) $class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
		<!-- Cannot access <?= $classEsc ?>::\$__desc -->
		Cannot access '<?= $classEsc ?>' class
<?php

			exit(0);
		}

		return $classdesc;
	}

	function display_count(&$obj_list, $disp)
	{
		global $gbl, $sgbl, $login;

		$n = 0;

		if (!is_array($obj_list) || $obj_list === array()) {
			return $n;
		}

		$filter = $this->frm_filter;

		if (!$filter && !$this->frm_searchstring) {
			return kcount($obj_list);
		}

		foreach ($obj_list as $o) {
			if (if_search_continue($o) || !$o->isDisplay($filter)) {
				$obj_list[$o->nname] = null;
				unset($obj_list[$o->nname]);

				continue;
			}

			$n++;
		}

		return $n;
	}

	/**
	 * Add forms on list pages start collapsed: a button reveals the form in place.
	 * $renderForm echoes the form (do_addform); it always runs so the markup is in the page.
	 */
	function printCollapsedAddForm($parent, $class, callable $renderForm)
	{
		global $login;

		$id = fix_nname_to_be_variable("{$parent->getClName()}_$class");
		$id = 'kloxo-addform-' . (preg_replace('/[^A-Za-z0-9_]/', '', (string) $id) ?: 'list');
		$label = trim((string) $login->getKeywordUc('add') . ' ' . (string) get_description($class));
		$labelEsc = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$idEsc = htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
		<div class="kloxo-addtoggle">
			<button type="button" class="kloxo-addtoggle-btn" aria-expanded="false" aria-controls="<?= $idEsc ?>" data-kloxo-nobusy
				onclick="var w=document.getElementById('<?= $idEsc ?>');var o=w.hidden;w.hidden=!o;this.setAttribute('aria-expanded',o?'true':'false');this.classList.toggle('kloxo-addtoggle-on',o);if(o){w.scrollIntoView({block:'nearest'});}">+ <?= $labelEsc ?></button>
		</div>
		<div id="<?= $idEsc ?>" class="kloxo-addform-wrap" hidden>
<?php
		$renderForm();
?>
		</div>
<?php
	}

	function printListAddForm($parent, $class)
	{
		global $gbl, $sgbl, $login;
	/*
		$vlist = exec_class_method($class, "addListForm", $parent, $class);

		if (!$vlist) {
			return;
		}
	*/
		$this->printCollapsedAddForm($parent, $class, function () use ($parent, $class) {
			do_addform($parent, $class, null, true);
		});
	}

	function print_real_search($name_list, $parent, $class)
	{
		global $gbl, $sgbl, $login;

		$col = $login->getSkinColor();

		$rclass = $class;
		$filtername = $parent->getFilterVariableForThis($class);
		$url = $_SERVER['PHP_SELF'];
		$gen_image_path = get_general_image_path();

		$btnpath = $gen_image_path . "/icon/";

		$classdesc = $this->get_class_description($rclass);
		$classdesc2 = (is_array($classdesc) && isset($classdesc[2])) ? kloxo_string($classdesc[2]) : kloxo_string($class);

		$unique_name = trim(kloxo_string($parent->nname)) . trim(kloxo_string($class)) . trim($classdesc2);
		$unique_name = fix_nname_to_be_variable($unique_name);
		// Allow-listed search id (security FFF1).
		$unique_name = preg_replace('/[^A-Za-z0-9_]/', '', (string) $unique_name) ?: 'search';
		$col = preg_replace('/[^0-9a-fA-F]/', '', (string) $col) ?? '';
		if ($col === '' || (strlen($col) !== 3 && strlen($col) !== 6 && strlen($col) !== 8)) {
			$col = 'aaa';
		}

		$imgpath = $login->getSkinDir();
		$buttonpath = get_image_path();

		$img = $this->get_image($buttonpath, $rclass, "list", ".gif");

		$global_visible = false;
		$value = null;

		foreach ($name_list as $name => $width) {
			if (isset($this->frm_hpfilter[$filtername]["{$name}_o_cont"])) {
				$value = $this->frm_hpfilter[$filtername]["{$name}_o_cont"];
			} else {
				if ($login->issetHpFilter($filtername, "{$name}_o_cont")) {
					$value = $login->getHPFilter($filtername, "{$name}_o_cont");
				}
			}

			if ($value && $value !== '--any--') {
				$global_visible = true;
				break;
			}
		}

		if ($global_visible) {
			$visiblity = "visibility:visible;display:block";
			$showstring = null;
		//	$show_all_string = "(Click on show-all to hide)";
			$show_all_string = htmlspecialchars((string) $login->getKeywordUc('click_on_showall_to_hide'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		} else {
			$showstring = htmlspecialchars((string) $login->getKeywordUc('showhide'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$show_all_string = null;
			$visiblity = "visibility:hidden;display:none";
		}

		$backgroundstring = "background:#fee;";
		$backgroundnullstring = null;
		$bordertop = "#ddd";

		if ($sgbl->isBlackBackground()) {
			$backgroundstring = "background:gray;";
			$backgroundnullstring = "background:gray;";
			$bordertop = "#333";
		}
		$urlEsc = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$imgEsc = htmlspecialchars((string) $img, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

		<div class="div_showhide">
			<fieldset style='padding: 0; text-align: center; margin: 0; border: 0; border-top: 1px solid <?= $bordertop ?>'>
				<legend><span style='font-weight:bold'>Advanced Search <a href="javascript:toggleVisibilityById('search_<?= $unique_name ?>');"><?= $showstring ?> </a> <?= $show_all_string ?>	</span></legend>
			</fieldset>
		</div>

		<div id=search_<?= $unique_name ?> style="<?= $visiblity ?>;" class="div_showhide">
			<form name="lpfform_rsearch" method="get" action="<?= $urlEsc ?>" onsubmit="return true;" accept-charset="utf-8">
				<div class="kloxo-adv"><div class="kloxo-adv-grid">

<?php
		$filarr[] = 'pagenum';
		$count = 0;

		foreach ($name_list as $name => $width) {
			$count++;
			$desc = "__desc_{$name}";
			$descr[$name] = get_classvar_description($rclass, $desc);

			if (!$descr[$name]) {
				// Escaped class/desc error (security LLL4).
				$rcEsc = htmlspecialchars((string) $rclass, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$descEsc = htmlspecialchars((string) $desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
			Cannot access static variable <?= $rcEsc ?>::<?= $descEsc ?>
<?php

				exit(0);
			}

			if (csa($descr[$name][2], ':')) {
				$_tlist = explode(':', $descr[$name][2]);
				$descr[$name][2] = $_tlist[1];
			}

			foreach ($descr[$name] as &$d) {
				if ($this->is_special_url($d) || !is_string($d)) {
					continue;
				}

				if (strstr($d, "%v") !== false) {
					$d = str_replace("[%v]", $classdesc2, $d);
				}
			}
			unset($d);
?>

					<div class="kloxo-adv-field"><label><?= $descr[$name][2] ?></label>
<?php
			$filarr[] = "{$name}_o_cont";
			$value = null;

			if (isset($this->frm_hpfilter[$filtername]["{$name}_o_cont"])) {
				$value = $this->frm_hpfilter[$filtername]["{$name}_o_cont"];
			} else {
				if ($login->issetHpFilter($filtername, "{$name}_o_cont")) {
					$value = $login->getHPFilter($filtername, "{$name}_o_cont");
				}
			}

			// Escaped Advanced Search fields (security III5).
			$fnEsc = htmlspecialchars((string) $filtername, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$nameEsc = htmlspecialchars((string) $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$valEsc = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

			if ($width) {
				if ($width[0] === 's') {
?>

									<select name="frm_hpfilter[<?= $fnEsc ?>][<?= $nameEsc ?>_o_cont]" class="searchbox" size="1" width="10" maxlength="30">
<?php
					foreach ($width[1] as $v) {
						$sel = '';

						if ($v === $value) {
							$sel = 'SELECTED';
						}
						$vEsc = htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

										<option <?= $sel ?> value="<?= $vEsc ?>"><?= $vEsc ?></option>
<?php
					}
?>

									</select>
<?php
										}
			} else {
?>

									<input type="text" name="frm_hpfilter[<?= $fnEsc ?>][<?= $nameEsc ?>_o_cont]" value="<?= $valEsc ?>" class="searchbox" size="11" maxlength="30">
<?php
			}
?>

					</div>
<?php
		}

									$this->print_current_input_var_unset_filter($filtername, $filarr);
									$this->print_current_input_vars(array('frm_hpfilter'));
?>
					<div class="kloxo-adv-actions"><input type="submit" class="submitbutton" name="Search" value="Search"></div>
				</div></div>
		</form>
	</div>
<?php
	}

	function isResourceClass($class)
	{
		return ($class === 'permission' || $class === 'resource' || $class === 'information');
	}

	function checkIfFilter($filter)
	{
		foreach ($filter as $k => $f) {
			if ($k !== 'view' && $k !== 'pagesize' && $k !== 'pagenum' && $k !== 'sortby' && $k !== 'sortdir' && $f && $f !== '--any--') {
				return true;
			}
		}

		return false;
	}

	function printObjectTable($name_list, $parent, $class, $blist = array(), $display = null)
	{
		global $gbl, $sgbl, $login;

		$col = 'EFE8E0';
		try {
			if (is_object($login) && method_exists($login, 'getSkinColor')) {
				$got = $login->getSkinColor();
				if (is_string($got) && $got !== '') {
					$col = $got;
				}
			}
		} catch (Throwable $e) {
		}

		$skin_name = 'simplicity';
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && isset($sp->skin_name) && $sp->skin_name !== '') {
					$skin_name = $sp->skin_name;
				}
			}
		} catch (Throwable $e) {
		}

		$view = null;

		if (exec_class_method($class, "hasViews")) {
			$blist[] = array($this->getFullUrl("a=list&c=$class&frm_filter[view]=quota"), 1);
			$blist[] = array($this->getFullUrl("a=list&c=$class&frm_filter[view]=normal"), 1);
		}

		print_time("$class.objecttable");

		$rclass = $class;

		if ($this->frm_accountselect !== null) {
			$sellist = explode(',', $this->frm_accountselect);
		} else {
			$sellist = null;
		}

		$filtername = $parent->getFilterVariableForThis($class);
		// Escaped filter name for HTML attrs (security LLL4 / MMM1).
		$filternameEsc = htmlspecialchars((string) $filtername, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		$sortdir = null;
		$sortby = null;
		$fil = $login->getHPFilter();

		if (isset($fil[$filtername]['sortby'])) {
			$sortby = $fil[$filtername]['sortby'];
		}

		if (isset($fil[$filtername]['sortdir'])) {
			$sortdir = $fil[$filtername]['sortdir'];
		}

		$pagesize = (int)$login->issetHpFilter($filtername, 'pagesize') ? $login->getHPFilter($filtername, 'pagesize') : exec_class_method($rclass, "perPage");

		if (!(int)$pagesize) {
			$pagesize = 10;
		}

		$view = null;

		if (isset($fil[$filtername]['view'])) {
			$view = $fil[$filtername]['view'];
		//	dprintr($view);
		}

		if (!$name_list) {
			if (csa($class, "all_")) {
				$__tcl = strfrom($class, "all_");
				$name_list = exec_class_method($__tcl, "createListNlist", $parent, $view);
			
				foreach ($name_list as $k => $v) {
					if (csa($k, "abutton")) {
						unset($name_list[$k]);
					}
				}
			
				$name_list = lx_merge_good(array('parent_name_f' => '10%'), $name_list);
			} else {
				$name_list = exec_class_method($class, "createListNlist", $parent, $view);
			}
		}

		$iconpath = get_image_path();

		$buttonpath = get_image_path();

		$genimagepath = get_general_image_path();

		$skindir = $login->getSkinDir();

		$nlcount = kcount($name_list) + 1;
		$imgheadleft = $skindir . "/images/top_lt.gif";
		$imgheadleft = $skindir . "/images/top_lt.gif";
		$imgheadleft2 = $skindir . "/images/top_lt.gif";
		$imgheadright = $skindir . "/images/top_slope_rt.gif";
		$imgheadbg = $skindir . "/images/top_bg.gif";
		$imgbtnbg = $skindir . "/images/btn_bg.gif";
		$imgtablerowhead = $skindir . "/images/tablerow_head.gif";
		$imgtablerowheadselect = $skindir . "/images/top_line_medium.gif";
		$imgbtncrv = $skindir . "/images/btn_crv_right.gif";
		$imgtopline = $skindir . "/images/top_line.gif";

		$classdesc = $this->get_class_description($rclass, $display);
		$classdesc2 = (is_array($classdesc) && isset($classdesc[2])) ? kloxo_string($classdesc[2]) : kloxo_string($class);

		$unique_name = trim(kloxo_string($parent->nname)) . trim(kloxo_string($class)) . trim(kloxo_string($display)) . trim($classdesc2);

		$unique_name = fix_nname_to_be_variable($unique_name);
		// Allow-listed list/pagination id (security FFF2 / FFF4).
		$unique_name = preg_replace('/[^A-Za-z0-9_]/', '', (string) $unique_name) ?: 'list';
?>

		<script>
			var ckcount<?=$unique_name?>;
		</script>
<?php
		if (!$sortby) {
			$sortby = exec_class_method($rclass, "defaultSort");
		}

		if (!$sortdir) {
			$sortdir = exec_class_method($rclass, "defaultSortDir");
		}

		$obj_list = $parent->getVirtualList($class, $total_num, $sortby, $sortdir);

		if (exec_class_method($rclass, "isdefaultHardRefresh")) {
			exec_class_method($rclass, "getExtraParameters", $parent, $obj_list);

		} else {
			if ($this->frm_hardrefresh === 'yes') {
				exec_class_method($rclass, "getExtraParameters", $parent, $obj_list);
			}
		}

		$pluraldesc = function_exists('get_plural') ? get_plural($classdesc2) : ucfirst((string) $classdesc2);

		if ($login->issetHpFilter($filtername, 'pagenum')) {
			$cgi_pagenum = $login->getHPFilter($filtername, 'pagenum');
		} else {
			$cgi_pagenum = 1;
		}

		$showvar = null;

		if ($login->issetHpFilter($filtername, 'show')) {
			$showvar = $login->getHPFilter($filtername, 'show');
		}

		if ($showvar) {
			$showvar = "(" . ucfirst($showvar) . ")";
		}

		$filterundermes = null;

		if ($login->issetHpFilter($filtername) && $this->checkIfFilter($login->getHPFilter($filtername))) {
			// Escaped list chrome text (security LLL2).
			$filterundermes = '(' . htmlspecialchars((string) $login->getKeywordUc('search_on'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

			if ($total_num == 0) {
			//	$filterundermes .= ". Click on show all to see all the objects";
				$filterundermes .= '. ' . htmlspecialchars((string) $login->getKeywordUc('click_on_showall_to_see_all_objects'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			}

			$filterundermes .= ')';
		}

		$perpageof = null;

		// Cast: empty-string cgi_pagenum / pagesize is string+int on PHP 8.
		$pagesize = max(1, (int) $pagesize);
		$cgi_pagenum = max(1, (int) $cgi_pagenum);
		$total_num = max(0, (int) $total_num);

		$lower = $pagesize * ($cgi_pagenum - 1) + 1;

		if ($lower > $total_num) {
			$lower = $total_num;
		}

		if ($pagesize * $cgi_pagenum > $total_num) {
			$upper = $total_num;
		} else {
			$upper = $pagesize * $cgi_pagenum;
		}

		$total_page = function_exists('kloxo_list_total_pages')
			? kloxo_list_total_pages($total_num, $pagesize)
			: max(1, (int) ceil($total_num / max(1, $pagesize)));
		// Numeric range only (security LLL2).
		$perpageof = ((int) $lower) . ' to ' . ((int) $upper) . ' of ';

		if ($sgbl->isBlackBackground()) {
			$backgroundstring = "background:#222;";
			$stylebackgroundstring = "style='background-color:#000; background:#000;'";
			$filteropacitystringspan = "<span style='background:black'> ";
			$filteropacitystring = "style='FILTER:progid;-moz-opacity:0.5'";
			$filteropacitystringspanend = "</span>";

			$backgroundcolorstring = "#000";
			$imgtopline = $login->getSkinDir() . "/images/black.gif";
			$blackstyle = "style='background:black;color:gray;border:1px solid gray;'";
			$imgtablerowhead = null;
			$col = "333";
			$bordertop = "#444";

		} else {
			$blackstyle = null;
			$backgroundstring = "background:#fee;";
			$stylebackgroundstring = null;
			$filteropacitystring = null;
			$filteropacitystringspan = null;
			$filteropacitystringspanend = null;
			$backgroundcolorstring = "#fff";
			$bordertop = "#ddd";
		}

		if (!$sellist && !$this->isResourceClass($class)) {
			// Escaped list header chrome (security LLL2).
			$esc = static function ($s): string {
				return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			};
			$legPlural = $esc(kloxo_string($pluraldesc));
			$legShow = $esc(kloxo_string($showvar));
			$legUnder = $esc($login->getKeywordUc('under'));
			$legParent = $esc(kloxo_string($parent->getId()));
			$legTotal = (int) $total_num;
?>
		<br/>
		<div class="div_showhide">
			<fieldset style="padding: 0 ; text-align: center ; margin: 0; border: 0; border-top: 1px solid <?= $bordertop ?>">
				<legend>
					<span style='font-weight:bold'><?= $legPlural ?> <?= $legShow ?> <?= $legUnder ?> <?= $legParent ?>
					<span style="color:red"><?= $filterundermes ?></span> <?= $this->print_machine($parent) ?> (<?= $perpageof ?><?= $legTotal ?>)</span>
				</legend>
			</fieldset>
		</div>
<?php
		}

		if (!$sellist && !$this->isResourceClass($class) && !$gbl->__inside_ajax) {
			$skip_search = strtolower((string)$class) !== 'ffile'
				&& strtolower((string)$class) !== 'tickethistory'
				&& strtolower((string)$class) !== 'dns_record_a'
				&& (kloxo_skip_find_class($class)
				|| (is_object($parent) && kloxo_skip_find_class($parent->getClass())));
?>

		<div class="div_showhide">
			<table width="100%" cellpadding="0" cellspacing="0" border="0" style="<?= $backgroundstring ?>  border: 1px solid #<?= $col ?>; padding: 10px;">
				<tr>
					<td><?= $this->print_list_submit($class, $blist, $unique_name) ?></td>
<?php
			if (!$skip_search) {
?>
					<td><?= $this->print_search($parent, $class) ?></td>
<?php
			}
?>
				</tr>
			</table>
		</div>
<?php
	//	}

	//	if (!$sellist && !$this->isResourceClass($class) && !$gbl->__inside_ajax) {
			$imgshow = get_general_image_path() . "/button/btn_show.gif";
?>

		<div class="div_showhide">
			<table cellpadding="0" cellspacing="0" width="100%" border=0 valign="middle">
				<tr>
					<td colspan="100" height="6"></td>
				</tr>
				<tr valign="middle">
<?php
			$imgbtm1 = $genimagepath . "/button/btm_01.gif";
			$imgbtm2 = $genimagepath . "/button/btm_02.gif";
			$imgbtm3 = $genimagepath . "/button/btm_03.gif";
			$imgshow = $genimagepath . "/button/btn_show.gif";

			$rpagesize = exec_class_method($rclass, "perPage");

			if ($rpagesize > 1000) {
				$width = 50;
			} else {
				$width = 70;
			}
?>

					<td><b>Page</b>&nbsp;</td>
<?php
			$last = false;

			foreach (range(1, $total_page) as $i) {
				if ($i > 6) {
					$last = true;
				}

				if ($sgbl->isBlackBackground()) {
					$col = "333";
				}

				if ($i == $cgi_pagenum) {
					$bgcolorstring = "background: #$col";
				} else {
					$bgcolorstring = "";
				}
?>

					<td width="6" style="border: 1px solid #<?= $col ?>; <?= $bgcolorstring ?>">
						<form name="page<?= $unique_name ?><?= $i ?>" method="get" action="/display.php" accept-charset="utf-8">
<?php
				$this->print_current_input_var_unset_filter($filtername, array('pagenum'));
				$this->print_current_input_vars(array('frm_hpfilter'));

				if ($last) {
?>

							<input type="hidden" id="frm_hpfilter[<?= $filternameEsc ?>][pagenum]" name="frm_hpfilter[<?= $filternameEsc ?>][pagenum]" value="<?= (int) $total_page ?>" class="small">
							<a href="javascript:page<?= $unique_name ?><?= (int) $i ?>.submit()">...Last&nbsp;</a>
<?php
				} else {
?>

							<input type="hidden" id="frm_hpfilter[<?= $filternameEsc ?>][pagenum]" name="frm_hpfilter[<?= $filternameEsc ?>][pagenum]" value="<?= (int) $i ?>" class="small">
							<a href="javascript:page<?= $unique_name ?><?= (int) $i ?>.submit()">&nbsp;<?= (int) $i ?>&nbsp;</a>
<?php
				}
?>
						</form>
					</td>
<?php
				if ($last) {
					break;
				}
			}
?>
					<td width="100%"></td>
<?php
			// Escaped show label (security LLL4).
			$showKwEsc2 = htmlspecialchars((string) $login->getKeywordUc('show'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
					<td nowrap><b><?= $showKwEsc2 ?></b>&nbsp;</td>
<?php
			$f_page = (int)$login->issetHpFilter($filtername, 'pagesize') ? $login->getHPFilter($filtername, 'pagesize') : $pagesize;

			if ($rpagesize < 1000) {
				$list = $this->listPageSizes($rclass);
				$i = 0;

				foreach ($list as $l) {
					$i++;

					// MR -- make sure compare the same datatype
					if ((int)$l === (int)$f_page) {
						$bgcolorstring = "background: #$col";
					} else {
						$bgcolorstring = "";
					}

					$el = explode("__", $filtername);
?>
					<td width="6" style="border: 1px solid #<?= $col ?>; <?= $bgcolorstring ?>">
						<form name="perpage_<?= (int) $i ?><?= $unique_name ?>" method="get" action="/display.php" accept-charset="utf-8">
<?php
					$this->print_current_input_var_unset_filter($filtername, array('pagesize', 'pagenum'));
					$this->print_current_input_vars(array('frm_hpfilter'));
?>
							<input type="hidden" id="frm_hpfilter[<?= $filternameEsc ?>][pagesize]" name="frm_hpfilter[<?= $filternameEsc ?>][pagesize]" value="<?= (int) $l ?>">
						</form>
						<a href="javascript:perpage_<?= (int) $i ?><?= $unique_name ?>.submit()">&nbsp;<?= (int) $l ?>&nbsp;</a>
					</td>
<?php

				}
			}
?>
				</tr>
			</table>
		</div>
<?php
		}

		if ($this->isResourceClass($class)) {
			$divclass = "div_resource";
		} else {
			$divclass = "div_standard";
		}
?>
		<div class="<?= $divclass ?>">
			<table style="margin:0;padding:0" cellspacing="1" cellpadding="3" width="100%" align="center">
				<tr>
					<td colspan="<?= $nlcount ?>"></td>
				</tr>
				<tr height="25" valign="middle">
<?php
		$img_url = $this->get_expand_url();

		if (!$this->isResourceClass($class) && !$gbl->__inside_ajax) {
		//	$checked = "checked disabled";
			$checked = "";
?>
					<td style="width: 10px; text-align: center; background:#cde">
						<form name="formselectall<?= $unique_name ?>" method="get" accept-charset="utf-8">
							<?= $filteropacitystringspan ?>

							<input <?= $filteropacitystring ?> type=checkbox name="selectall<?= $unique_name ?>" value='on' <?= $checked ?> onclick="calljselectall<?= $unique_name ?>()">
							<?= $filteropacitystringspanend ?>

						</form>
					</td>
<?php
		}

		$imguparrow = $genimagepath . '/button/uparrow.gif';
		$imgdownarrow = $genimagepath . '/button/downarrow.gif';

		foreach ($name_list as $name => $width) {
			$desc = "__desc_{$name}";

			if (csa($name, "abutton")) {
				$descr[$name] = array("b", "", "", "", 'help' => "");
			} else {
				$descr[$name] = get_classvar_description($rclass, $desc);
			}

			if (!$descr[$name]) {
				// Escaped class/desc error (security LLL4).
				$rcEsc = htmlspecialchars((string) $rclass, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$descEsc = htmlspecialchars((string) $desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

				Cannot access static variable <?= $rcEsc ?>::<?= $descEsc ?>
<?php

				exit(0);
			}

			if (csa($descr[$name][2], ':')) {
				$_tlist = explode(':', $descr[$name][2]);
				$descr[$name][2] = $_tlist[0];
			}

			foreach ($descr[$name] as &$d) {
				if ($this->is_special_url($d) || !is_string($d)) {
					continue;
				}

				if (strstr($d, "%v") !== false) {
					$d = str_replace("[%v]", $classdesc2, $d);
				}
			}
			unset($d);

			$numwidth = intval(str_replace("%", "", $width));

		//	if ($width === "100%") {
			if ($numwidth >= 25) {
			//	$wrapstr = "wrap";
				$wrapstr = "";
			} else {
				$wrapstr = "nowrap";
			}

			if ($sortby && $sortby === $name) {
				if ($sgbl->isBlackBackground()) {
					$wrapstr .= " style='background:gray'";
				} else {
					$wrapstr .= " style='background:#edc {$img_url}'";
				}
?>
					<td <?= $wrapstr ?> width="<?= $width ?>">
						<table cellspacing="0" cellpadding="2"  border="0">
							<tr>
								<td class="collist" <?= $wrapstr ?> rowspan="2">

<?php
			} else {
				if ($sgbl->isBlackBackground()) {
					$wrapstr .= " style='background:#edc'";
				} else {
					$wrapstr .= " style='background:#edc {$img_url}'";
				}
?>

								<td width="<?= $width ?>" <?= $wrapstr ?> class="collist">

<?php
			}
?>

									<b><?= $this->print_sortby($parent, $class, $unique_name, $name, $descr[$name]) ?></b>
<?php
			$imgarrow = ($sortdir === "desc") ? $imgdownarrow : $imguparrow;

			if ($sortby && $sortby === $name) {
?>

								</td>
								<td width="15"><img src="<?= $imgarrow ?>"></td>
								<td></td>
							</tr>
						</table>
<?php
			} else {
?>

						</td>

<?php
			}
		}

?>

					</tr>
<?php
		$count = 0;
		$rowcount = 0;

		print_time('loop');

		$n = 1;

		foreach ((array)$obj_list as $okey => $obj) {
			if (!$obj) {
				continue;
			}

			if ((string) ($obj->nname ?? '') === '__dummy__dummy__') {
				continue;
			}
			if (strtolower((string) $class) === 'utmp'
				&& trim((string) ($obj->parent_clname ?? '')) === '') {
				continue;
			}

			// Admin *client* must not appear in client lists. pserver is not a
			// client; skipping isAdmin() here hid localhost when cttype leaked.
			if ($obj->isClient() && $obj->isAdmin()) {
				continue;
			}

			$checked = $obj->isSelect() ? "" : "disabled";

			// Fix This.
			if ($sellist) {
				$checked = "checked disabled";

				if (!array_search_bool($obj->nname, $sellist)) {
					continue;
				}
			}

			$imgpointer = $genimagepath . "/button/pointer.gif";
			$imgblank = $genimagepath . "/button/blank.gif";

			$rowuniqueid = "tr$unique_name$rowcount";
		/*
			// MR -- don't know for what, so disable it.
?>

			<script>
				loadImage('<?=$imgpointer?>');
				loadImage('<?=$imgblank?>');
			</script>
<?php
		*/
?>
					<tr height='22' id='<?= $rowuniqueid ?>' class='tablerow<?= $count ?>'>
<?php

			if (!$this->isResourceClass($class) && !$gbl->__inside_ajax) {
?>

						<td width='10' class="collist"> <?= $filteropacitystringspan ?>
<?php
			//	if ($checked !== 'disabled') {
?>
							<?php /* Escaped nname; unique_name allow-listed above (security FFF4). */ ?>
							<input <?= $filteropacitystring ?> id="ckbox<?= $unique_name ?><?= $rowcount ?>" class="ch1" type="checkbox" <?= $checked ?> name="frm_accountselect" onclick="hiliteRowColor('tr<?= $unique_name ?><?= $rowcount ?>','tablerow<?= $count ?>',document.formselectall<?= $unique_name ?>.selectall<?= $unique_name ?>)" value="<?= htmlspecialchars((string) $obj->nname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"> <?= $filteropacitystringspanend ?>
<?php
			//	}
?>
						</td>
<?php
			}

			$colcount = 0;

			foreach ($name_list as $name => $width) {
				try {
					$this->printObjectElement($parent, $class, $classdesc, $obj, $name, $width, $descr, $colcount . "_" . $rowcount);
				} catch (Throwable $e) {
					log_log("error", "printObjectElement {$class}.{$name}: " . $e->getMessage());
?>
						<td class="collist"></td>
<?php
				}

				$colcount++;
			}
?>

					</tr>
<?php

			if ($count === 0) {
				$count = 1;
			} else {
				$count = 0;
			}

			$rowcount++;

			// Stream each row so a slow cell cannot blank the whole Domains list
			// behind an output buffer while the browser tab keeps spinning.
			if (function_exists('ob_get_level') && ob_get_level() > 0) {
				@ob_flush();
			}
			@flush();

			if (!$sellist) {
				if ($n === ($pagesize * $cgi_pagenum)) {
					break;
				}
			}

			$n++;
		}
?>

				<tr>
					<td colspan="<?= $nlcount ?>">
<?php
		if (!$rowcount) {
			// Escaped empty-list chrome (security LLL2).
			$esc = static function ($s): string {
				return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			};
			if ($login->issetHpFilter($filtername, 'searchstring') && $login->getHPFilter($filtername, 'searchstring')) {
				$noMatchEsc = $esc($login->getKeywordUc('no_matches_found'));
?>

						<div style="width: 100%; text-align: center"><b><?= $noMatchEsc ?></b></div>
<?php

			} else {
				$filtermessagstring = null;

				if ($login->issetHpFilter($filtername)) {
					$filtermessagstring = $esc($login->getKeywordUc('search_note'));
?>

						<div style="width: 100%; text-align: center"><b><?= $filtermessagstring ?></b></div>
<?php
				} else {
					$noEsc = $esc($login->getKeywordUc('no'));
					$pluralEsc = $esc(function_exists('get_plural') ? get_plural($classdesc2) : ucfirst((string) $classdesc2));
					$underEsc = $esc($login->getKeywordUc('under'));
					$parentEsc = $esc($parent->getId());
?>

						<div style="width: 100%; text-align: center"><b><?= $noEsc ?>&nbsp;<?= $pluralEsc ?>&nbsp;<?= $underEsc ?>&nbsp;<?= $parentEsc ?></b></div>
<?php

				}
			}
		}
?>

					</td>
				</tr>
				<tr>
					<td colspan="<?= $nlcount ?>">
						<table cellpadding="0" cellspacing="0" border="0" width="100%">
							<tr height="1" style="background:#edc <?= $img_url ?>">
							</tr>
							<tr>
								<td>
<?php

		if ($this->frm_action === 'selectshow') {
			return;
		}
?>
			<script>
				ckcount<?=$unique_name;?> = <?=$rowcount . ";  ";?>;

				function calljselectall<?=$unique_name?>() {
					jselectall(document.formselectall<?=$unique_name?>.selectall<?=$unique_name?>, ckcount<?=$unique_name?>, '<?=$unique_name;?>');
				}
			</script>
<?php
		if ($sellist) {
?>
									<table <?= $blackstyle ?>>
										<tr>
											<td>
												<form method="post" action="<?= $_SERVER["PHP_SELF"] ?>" accept-charset="utf-8">
<?php
				$this->print_current_input_vars(array("frm_confirmed"));
				$this->print_input("hidden", "frm_confirmed", "yes");
				$this->print_input("submit", "Confrm", "Confirm", "class=submitbutton");
?>
												</form>

											</td>
											<td width="30"> &nbsp; </td>
											<td>
												<form method="post" action="/display.php" accept-charset="utf-8">
<?php
				$this->print_current_input_vars(array("frm_action", "frm_accountselect"));
				$this->print_input("hidden", "frm_action", "list");
				$this->print_input("submit", "Cancel", "Cancel", "class=submitbutton");
?>
												</form>
											</td>
										</tr>
									</table>
<?php
		}

		if ($sgbl->isBlackBackground()) {
?>

								</td>
							</tr>
						</table>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
<?php
			return;
		}

		if (!$sellist && !$this->isResourceClass($class) && !$gbl->__inside_ajax) {
			$imgbtm1 = get_general_image_path() . "/button/btm_01.gif";
			$imgbtm2 = get_general_image_path() . "/button/btm_02.gif";
			$imgbtm3 = get_general_image_path() . "/button/btm_03.gif";
			$imgshow = get_general_image_path() . "/button/btn_show.gif";
?>
			<table cellpadding="0" cellspacing="0" border="0" width="100%" style="border-top: 1px solid #ddd">
				<tr>
					<td>
						<form name="perpage_<?= $unique_name ?>" method="get" action="/display.php" accept-charset="utf-8">
							<table cellpadding="0" cellspacing="0" border="0">
								<tr>
<?php
			if ($skin_name === 'feather') {
?>
									<td><img src="<?= $imgbtm1 ?>"></td>
								<td background="<?= $imgbtm2 ?>">
<?php
			} else {
?>
									<td style="background: #eee;">
<?php
			}

										$rpagesize = exec_class_method($rclass, "perPage");

			if ($rpagesize > 1000) {
				$width = 50;
			} else {
				$width = 70;
			}
?>

										<table width="100%" cellpadding="0" cellspacing="0">
											<tr>
<?php
			// Escaped show label (security LLL4).
			$showKwEsc = htmlspecialchars((string) $login->getKeywordUc('show'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			if ($skin_name === 'feather') {
?>
												<td width="40">&nbsp;<b><?= $showKwEsc ?></b>&nbsp;</td>
												<td width="<?= $width ?>">
<?php
			} else {
?>
												<td>&nbsp;<b><?= $showKwEsc ?></b>&nbsp;</td>
												<td>
<?php
			}
													$this->print_current_input_var_unset_filter($filtername, array('pagesize', 'pagenum'));
													$this->print_current_input_vars(array('frm_hpfilter'));
													$f_page = (int)$login->issetHpFilter($filtername, 'pagesize') ? $login->getHPFilter($filtername, 'pagesize') : $pagesize;

			if ($rpagesize < 1000) {
?>

														<select class="textbox" onchange="document.perpage_<?= $unique_name ?>.submit()" style="width:60px; border: 1px solid #888" name="frm_hpfilter[<?= $filternameEsc ?>][pagesize]">
<?php
				$list = $this->listPageSizes($rclass);

				foreach ($list as $l) {
					$sel = '';

					if ($l == $f_page) {
						$sel = 'SELECTED';
					}
?>

															<option <?= $sel ?> value="<?= $l ?>"><?= $l ?></option>
<?php
				}

?>

														</select>
<?php
			} else {
?>

														<input type="text" class="textbox" style="width:25px" name="frm_hpfilter[<?= $filternameEsc ?>][pagesize]" value="<?= (int) $f_page ?>">
<?php
			}
				
			if ($skin_name === 'feather') {
?>

												</td>
												<td><input type="image" src="<?= $imgshow ?>">
<?php
			} else {
?>
												</td>
												<td><input type="submit" value="Go" style="border: 1px solid #ddd; margin: 2px; background-color: #ced;">
<?php
			}
?>
												</td>
											</tr>
										</table>
									</td>
<?php
			if ($skin_name === 'feather') {
?>
										<td><img src="<?= $imgbtm3 ?>"></td>
<?php
			} else {
?>
										<td>&nbsp;</td>
<?php
			}
?>
								</tr>
							</table>
						</form>
					</td>
					<td align="right">
<?php

			if ($rpagesize < 1000) {
?>

							<form method="get" action="/display.php" accept-charset="utf-8">
								<table cellpadding="0" cellspacing="0" border="0" valign="middle">
									<tr valign="middle">
										<td style="background: #eee;">&nbsp;<b>Page</b>
<?php
											$this->print_current_input_var_unset_filter($filtername, array('pagenum'));
											$this->print_current_input_vars(array('frm_hpfilter'));
?>
											<input class="textbox small" style="width:40px; border: 1px solid #888" name="frm_hpfilter[<?= $filternameEsc ?>][pagenum]" type="text" value="<?= (int) $cgi_pagenum ?>"></td>
<?php
				if ($skin_name === 'feather') {
?>
											<td>
												<input type="image" src="<?= $imgshow ?>"></td>
<?php
				} else {
?>
											<td style="background: #eee;">
												<input type="submit" value="Go" style="border: 1px solid #ddd; margin: 2px; background-color: #ced;">
											</td>
<?php
				}
?>
									</tr>
								</table>
							</form>
<?php
			}
		}

?>

						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</div>
<?php
	}

	function getInheritVar()
	{
		$v = array("frm_o_o", "frm_o_cname", 'frm_action', 'frm_sortby', 'frm_sortdir', 'frm_searchstring', "frm_selectshowbase", "frm_consumedlogin");

		return $v;
	}

	function getCurrentInheritVar()
	{
		$inherit_var = $this->getInheritVar();

		foreach ($inherit_var as $v) {
			if (isset($this->__http_vars[$v])) {
				$refreshpost[$v] = $this->__http_vars[$v];
			}
		}

		return $refreshpost;
	}

	function print_list_submit($class, $blist, $uniquename)
	{
		$rclass = $class;

?>

		<table height="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse;">
			<tr align="left">

<?php
		foreach ((array)$blist as $b) {
			$this->print_list_submit_middle($b, $uniquename);
		}

		$refreshpost = $this->getCurrentInheritVar();
		$refreshpost['frm_list_refresh'] = 'yes';
		$url = $this->get_get_from_post(null, $refreshpost);

		$refresh = create_simpleObject(array('url' => "display.php?$url", 'purl' => "/display.php?frm_action=refresh&frm_o_cname=ffile", 'target' => ''));

		$this->print_list_submit_middle(array($refresh, 1), $uniquename);

		if (exec_class_method($rclass, "isHardRefresh")) {
			$hardrefresh = create_simpleObject(array('url' => "display.php?$url&frm_hardrefresh=yes", 'purl' => "/display.php?frm_action=hardrefresh&frm_o_cname=ffile", 'target' => ''));
			$this->print_list_submit_middle(array($hardrefresh, 1), $uniquename);
		}
?>

			</tr>
		</table>
<?php
	}

	function print_list_submit_middle($button, $uniquename)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$skin_name = $login->getSpecialObject('sp_specialplay')->skin_name;
		$button_type = $login->getSpecialObject('sp_specialplay')->button_type;

		$iconpath = get_image_path();

		$url = $button[0];
		$purl = null;

		if ($this->is_special_url($url)) {
			$purl = $url->purl;
			$target = $url->target;
			$url = $url->url;
		} elseif (is_string($url) && $url !== '' && strpos($url, 'display.php') === false
			&& strpos($url, '?') === false) {
			$url = $this->getFullUrl($url);
		}

		$ac_descr = $this->getActionDetails($url, $purl, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);

		$descr = $ac_descr;
		$var = $_t_name;
		$file = $_t_file;

		$help = $this->get_full_help(isset($descr['help']) ? $descr['help'] : '');

		$name = isset($descr[2]) ? $descr[2] : (isset($descr['desc']) ? $descr['desc'] : '');
		$labelUrl = is_string($purl) && $purl !== '' ? $purl : (is_string($url) ? $url : '');
		if (function_exists('kloxo_content_tab_label')) {
			$name = kloxo_content_tab_label($name, $labelUrl);
		}
		$form_name = str_replace(" ", "_", $file . "_" . $var);

		$form_name = $this->createEncForm_name($form_name);

		$image = $_t_image;
		$this->save_non_existant_image($image);

		$noselect = (isset($button[1]) && $button[1]) ? 1 : 0;
		$doconfirm = (isset($button[3]) && $button[3]) ? 1 : 0;
		$imgbtnsep = $login->getSkinDir() . "/images/btn_sep.gif";
		// Escaped toolbar form attrs (security MMM4 / NNN7).
		$formNameEsc = preg_replace('/[^A-Za-z0-9_]/', '', (string) $form_name) ?: 'form';
		$uniqueEsc = preg_replace('/[^A-Za-z0-9_]/', '', (string) $uniquename) ?: 'u';
		$urlBtnEsc = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		if (preg_match('#^\s*(javascript|data|vbscript):#i', (string) $url)) {
			$urlBtnEsc = htmlspecialchars('/display.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}
		$btnCsrf = htmlspecialchars((string) getCSRFToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$helpTitleEsc = htmlspecialchars(strip_tags((string) $help), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$noselectJs = ((int) $noselect) ? '1' : '0';
		$doconfirmJs = ((int) $doconfirm) ? '1' : '0';
?>

		<td width=10></td>
		<td align="center" valign=bottom>

			<form name="form<?= $formNameEsc ?>" method="post" action="<?= $urlBtnEsc ?>">
				<input type='hidden' name='frm_token' value='<?= $btnCsrf ?>'>
<?php
		$this->print_input_vars($post);

		if (!$noselect) {
?>

				<input id="accountsel" name="frm_accountselect" type="hidden">
<?php
		}

		if (!isset($button[2])) {
			$button[2] = null;
		}

		if (!$button[2]) {
?>

				<span title="<?= $helpTitleEsc ?>"> <a class=button href="javascript:storevalue(document.form<?= $formNameEsc ?>,'accountsel','ckbox<?= $uniqueEsc ?>',ckcount<?= $uniqueEsc ?>, <?= $noselectJs ?>, <?= $doconfirmJs ?>)">
<?php
		} else {
?>

				<span class="button kloxo-tb-off" aria-disabled="true">
<?php
		}

		if (!$sgbl->isBlackBackground()) {
			if ($button_type !== 'image') {
				$faSvg = self::faTileIcon(self::toolbarFaName((string) $var), 'currentColor', '', 16);
				if ($faSvg !== '') {
?>
					<span class="kloxo-tbi" aria-hidden="true"><?= $faSvg ?></span>
<?php
				} else {
?>
					<span class="if16">&#xf0a3;</span>
<?php
				}
			} else {
?>

					<img height="15" width="15" src="<?= $image ?>">
<?php
			}

			$colorstring = null;
		} else {
			$colorstring = "color=#999";
		}
?>

					<br/> <span <?= $colorstring ?> class="lightandthin"><?= $name ?></span>
<?php
		if (!$button[2]) {
?>

					</a> </span>
<?php
		} else {
?>

				</span>
<?php
		}
?>

			</form>
		</td>
		<td width="10"> &nbsp; </td>
<?php
	}

	function get_filter_var()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$post['frm_hpfilter'] = $login->getHPFilter();
		$string = $this->get_get_from_post(null, $post);

		return $string;
	}

	function get_help_url()
	{
		// TODO: Remove not used function
	}

	function get_session_vars()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->__http_vars = $login->c_session->http_vars;
	}

	function print_defintion($value)
	{
		// TODO: Remove not used function
	}

	function get_action_or_display_help($help, $flag)
	{
		// TODO: Remove not used function
	}

	function print_jscript_source($jsource, $retry = false)
	{
		$src = $jsource;
		$file = getcwd() . '/' . ltrim((string) $jsource, '/');
		if (is_file($file)) {
			$src .= (strpos($src, '?') === false ? '?' : '&') . 'v=' . (string) filemtime($file);
		}
		// $retry: ask once more when the request fails (a dropped connection on a busy server otherwise leaves the
		// page without its script, and Atlas pages then show the old theme's header).
		$retryAttr = $retry
			? ' onerror="if(!this.getAttribute(\'data-retried\')){var s=document.createElement(\'script\');s.setAttribute(\'data-retried\',\'1\');s.src=this.src+\'&amp;retry=1\';document.head.appendChild(s);}"'
			: '';
?>
		<script src="<?= $src ?>"<?= $retryAttr ?>></script>
<?php
	}

	function print_css_source($csource)
	{
		$href = $csource;
		$file = getcwd() . '/' . ltrim((string) $csource, '/');
		if (is_file($file)) {
			$href .= (strpos($href, '?') === false ? '?' : '&') . 'v=' . (string) filemtime($file);
		}
?>
		<link href="<?= $href ?>" rel="stylesheet" type="text/css">
<?php
	}

	function printNavHistMenu()
	{
		global $gbl, $sgbl, $login, $ghtml;

?>

		<script>
<?php
			
			if ($login->getSpecialObject('sp_specialplay')->isOn('ultra_navig')) {
				foreach ((array)$gbl->__navigmenu as $n => $v) {
					create_navmenu($n, $v[0], $v[1]);
				}
			}
?>

			window.histlist = new Menu('histlist', 210);
<?php
			
			if (isset($gbl->__histlist) && is_array($gbl->__histlist) && $gbl->__histlist !== array()) {
				end($gbl->__histlist);
				$this->print_pmenu('histlist', (string) key($gbl->__histlist), null, null, true);
			
				while (($val = prev($gbl->__histlist))) {
					$this->print_pmenu('histlist', (string) key($gbl->__histlist), null, null, true);
				}
			
				reset($gbl->__histlist);
			} else {
				$this->print_pmenu('histlist', '__blank|No History');
			}
?>

		</script>
<?php
	}

	function print_refresh_key()
	{
		global $gbl, $sgbl, $login, $ghtml;

?>

		<script>
			document.onkeydown = function (e) {
				e = e || window.event;
				var key = e.keyCode || e.which;

				if (key == 27) {
					if (typeof kloxoHideAllPopups === 'function') {
						kloxoHideAllPopups();
					} else {
						var ids = ['showimage', 'kloxo-error-box', 'esmessage', 'infomsg'];
						for (var i = 0; i < ids.length; i++) {
							if (ids[i] === 'kloxo-password-force' || ids[i] === 'kloxo-mail-setup-force') {
								continue;
							}
							var b = document.getElementById(ids[i]);
							if (b) {
								b.style.visibility = 'hidden';
								b.style.display = 'none';
							}
						}
					}
				}

				return true;
			}
		</script>

<?php
		if ($sgbl->dbg <= 0) {
			return;
		}
?>

		<script>
			document.onkeyup = function (e) {
				e = e || window.event;

				if (e.keyCode == 86 && e.ctrlKey) {
					top.mainframe.window.location.reload();
				}

				return true;
			}
		</script>
<?php
	}

	/**
	 * Atlas re-skin applies to the simplicity skin only (feather keeps its own look).
	 */
	function atlasEnabled(): bool
	{
		global $login;

		try {
			if (!is_object($login)) {
				return false;
			}

			return $login->getSpecialObject('sp_specialplay')->skin_name === 'simplicity';
		} catch (Throwable $e) {
			return false;
		}
	}

	function print_include_jscript($header = null)
	{
		global $gbl, $sgbl, $login;

		// MR -- move to do_display_init()
		// print('<meta http-equiv="expires" content="Wed, 26 Feb 1997 08:21:57 GMT">');

		$this->print_refresh_key();
?>
		<link rel="icon" type="image/svg+xml" href="/favicon.svg">
		<link rel="alternate icon" href="/favicon.ico" sizes="any">
		<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<?php

		$lxa_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "lxa.js"));
		$helptext_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "helptext.js"));
		$preop_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "preop.js"));

		// Modal replacement for alert()/confirm()/validation bubbles: loaded before any handler runs.
		$this->print_jscript_source(str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-dialog.js")));
		// Live password rules + strength bar on Add Client / FTP User / Database (server repeats the check).
		$this->print_jscript_source(str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-pwrules.js")));
		$this->print_jscript_source($lxa_path);
		$this->print_jscript_source($helptext_path);
		$this->print_jscript_source($preop_path);
		$busyJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-busy.js"));
		// No fixed ?v= here: print_jscript_source() appends the file's mtime, so a fixed
		// number kept browsers on a cached old kloxo-busy.js after every update.
		$__panel_csrf = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
?>
		<script>var kloxoCsrfToken = <?= json_encode($__panel_csrf, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;</script>
<?php
		$this->print_jscript_source($busyJs);
		$this->print_jscript_source(str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-toast.js")));
		$this->print_jscript_source(str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-sitephp.js")));
		$this->print_jscript_source(str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-ftptest.js")));
		$this->print_jscript_source(str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-logretention.js")));
		// Update notice: progress banner and the acknowledge-me result of the background kloxocp upcp (admin only).
		if (is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin()) {
			$this->print_jscript_source(str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "kloxo-update-notice.js")));
		}

		if (!$login->getSpecialObject('sp_specialplay')->isOn('enable_ajax') && ($header !== 'left_panel')) {
			//
		} else {
			$yui_utilities_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/extjs/js", "yui-utilities.js"));
			$ext_yui_adapter_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/extjs/js", "ext-yui-adapter.js"));
			$ext_all_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/extjs/js", "ext-all.js"));
			$dragdrop_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "dragdrop.js"));

			$this->print_jscript_source($yui_utilities_path);
			$this->print_jscript_source($ext_yui_adapter_path);
			$this->print_jscript_source($ext_all_path);
			$this->print_jscript_source($dragdrop_path);
		}

		$drag_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "drag.js"));
		$this->print_jscript_source($drag_path);

		$func = null;

		if (!$header) {
			$func = "onLoad='lxLoadBody();'";
		}

		if (!$header) {
			$descr = $this->getActionDescr($_SERVER['PHP_SELF'], $this->__http_vars, $class, $var, $identity);
			$help = $this->get_full_help($descr[2]);
			$help = $this->get_action_or_display_help($help, "display");
			$this->print_defintion($help);
		}

		$skin = $login->getSkinDir();
		$css = "{$skin}/css/style.css";

		if (!lfile_exists(getreal($css))) {
			$css = "/theme/css/base.css";
		}

		$common_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "common.css"));

		if (!lfile_exists(getreal($css))) {
			$style_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "base.css"));
		} else {
			$style_path = str_replace(getcwd(), "", getLinkCustomfile("{$skin}/css", "style.css"));
		}

		$ext_all_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "ext-all.css"));

		$this->print_css_source($style_path);
		$this->print_css_source($ext_all_path);
		$this->print_css_source($common_path);
		$toast_css = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "kloxo-toast.css"));
		$this->print_css_source($toast_css);

		// Atlas look and feel (simplicity skin only; every rule is scoped to body.atlas).
		// atlas.js sits in <head> so the saved light/dark choice applies before first paint.
		if ($this->atlasEnabled()) {
			$atlasCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas.css"));
			$atlasDashCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-dash.css"));
			$atlasJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas.js"));
			$atlasIconsJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-icons.js"));
			$atlasHomeJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-home.js"));
			$atlasMsgCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-messages.css"));
			$atlasMsgJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-messages.js"));
			$atlasHdCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-helpdesk.css"));
			$atlasHdJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-helpdesk.js"));
			$atlasIpCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-ipaddr.css"));
			$atlasIpJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-ipaddr.js"));
			$atlasClCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-clients.css"));
			$atlasClJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-clients.js"));
			$atlasLmCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-limits.css"));
			$atlasLmJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-limits.js"));
			$atlasUpCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-update.css"));
			$atlasUpJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-update.js"));
			$atlasFmCss = str_replace(getcwd(), "", getLinkCustomfile("/theme/css", "atlas-files.css"));
			$atlasFmJs = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "atlas-files.js"));
			$this->print_css_source($atlasCss);
			$this->print_css_source($atlasDashCss);
			$this->print_css_source($atlasMsgCss);
			$this->print_css_source($atlasHdCss);
			$this->print_css_source($atlasIpCss);
			$this->print_css_source($atlasClCss);
			$this->print_css_source($atlasLmCss);
			$this->print_css_source($atlasUpCss);
			$this->print_css_source($atlasFmCss);
			$this->print_jscript_source($atlasIconsJs);
			$this->print_jscript_source($atlasHomeJs);
			$this->print_jscript_source($atlasMsgJs);
			$this->print_jscript_source($atlasHdJs);
			$this->print_jscript_source($atlasIpJs);
			$this->print_jscript_source($atlasClJs);
			$this->print_jscript_source($atlasLmJs);
			$this->print_jscript_source($atlasUpJs);
			$this->print_jscript_source($atlasFmJs);
			if (!function_exists('kloxo_pins_island')) {
				require_once dirname(__DIR__) . '/lib/php/kloxo_pins.php';
			}
			echo kloxo_pins_island();
			$this->print_jscript_source($atlasJs, true);
		}

		$l = @ getdate();
		$hours = $l['hours'];
		$minutes = $l['minutes'];

		if ($header === 'left_panel') {
?>

		<script type="text/javascript">
			var gl_helpUrl;
			gl_tDate = new Date();
			var clockTimeZoneMinutes = <?=$l['minutes']?> -gl_tDate.getMinutes();
			var clockTimeZoneHours = <?=$l['hours']?> -gl_tDate.getHours();

			function program_help() {
				window.open(top.mainframe.jsFindHelpUrl());
			}

			function lxCallEnd() {
			}

		</script>
<?php
		}
?>

		<script>
			function jsFindFilterVar() {
				gl_filtervar = '<?=$this->get_filter_var()?>';

				return gl_filtervar;
			}

			function jsFindHelpUrl() {
				if (document.getElementById) {
					gl_helpUrl = '<?=$this->get_help_url()?>';

					return gl_helpUrl;
				}
			}

			function lxLoadBody() {
				if (top.topframe && typeof top.topframe.changeLogo == 'function') {
					top.topframe.changeLogo(0);
				}

				changeContent('help', 'helparea');
			}
		</script>

		<script>
			var gl_skin_directory = '<?=$login->getSkinDir();?>';
		</script>
<?php
		if ($header === 'left_panel') {
?>

		<script>
			lxCallEnd();
		</script>
<?php
		} // [FIXME] This call a lxCallEnd a empty function
?>

<?php
	}

	function print_refresh()
	{
?>
		<script>
			top.mainframe.window.location.reload();
		</script>
<?php
	}

	/**
	 * HTML-escape a message and URL-encode it for a redirect query string.
	 * kloxo_html() turns ' into &#039; and & into &amp;: unencoded, the `&`
	 * starts a new parameter and the `#` a URL fragment, so the alert was cut at
	 * the first quote (e.g. a journal line "... controlsocket in '/run/...'").
	 */
	static function redirectQueryValue($value)
	{
		return urlencode(kloxo_html($value));
	}

	function print_redirect_back($message, $variable, $value = null)
	{
		global $gbl, $sgbl, $login;

		// MR - as array if more then 1 declare in language files (example: for throw)
		if (is_array($message)) {
			$message = $message[0];
		}

		// Backup/Restore: return to the panel show page with a Status toast.
		// Huge frm_m_emessage_data used to blank the next page; detail is capped
		// and also stored in Last Restore/Backup Status.
		// Only for the long Backup/Restore update: every other deferred add/update POST
		// (Add Client with a weak password, ...) must return to the form it came from,
		// not to the backup show URL / Home.
		if (is_object($gbl) && !empty($gbl->__kloxo_defer_chrome)
			&& function_exists('kloxo_is_long_backend_update') && kloxo_is_long_backend_update()
			&& function_exists('kloxo_backup_panel_redirect')
			&& function_exists('kloxo_backup_result_url')) {
			$key = is_string($message) ? $message : 'restore_failed';
			$detail = '';
			if ($value !== null && $value !== '') {
				$detail = is_string($value) || is_numeric($value) ? (string) $value : '';
			}
			kloxo_backup_panel_redirect(kloxo_backup_result_url('error', $key, $detail));
		}

		$message = self::redirectQueryValue($message);

		$vstring = null;

		if ($value) {
			// Cap query detail — browsers blank on multi-KB Refresh URLs.
			$raw = is_string($value) || is_numeric($value) ? (string) $value : '';
			if (strlen($raw) > 500) {
				$raw = substr($raw, 0, 500) . '…';
			}
			$value = self::redirectQueryValue($raw);
			$vstring = "&frm_m_emessage_data=$value";
		}

		$parm = "frm_emessage=$message$vstring";

		if ($variable) {
			$parm .= "&frm_ev_list=$variable";
		}

		$current_url = $this->get_get_from_current_post(null);
		$last_page = $this->resolveRedirectBackUrl($current_url);

		$this->get_post_from_get($last_page, $path, $post);

		$get = $this->get_get_from_post(array("frm_ev_list"), $post);

		$this->print_redirect("$path?$get&$parm");
	}

	/**
	 * Prefer the form page that led here (session referer / parent / SSL
	 * addform / HTTP_REFERER). Never fall back to bare Home while a better
	 * page is known — that sent SSL add failures to admin Home.
	 *
	 * @param string|null $current_url
	 * @return string
	 */
	function resolveRedirectBackUrl($current_url = null)
	{
		global $gbl;

		$current_url = is_string($current_url) ? $current_url : $this->get_get_from_current_post(null);
		$candidates = array();
		// In-request override (SSL add): setSessionV needs c_session; this does not.
		if (is_object($gbl) && isset($gbl->__kloxo_redirect_back)
			&& is_string($gbl->__kloxo_redirect_back) && $gbl->__kloxo_redirect_back !== '') {
			$candidates[] = $gbl->__kloxo_redirect_back;
		}
		if (is_object($gbl) && method_exists($gbl, 'getSessionV')) {
			foreach (array('kloxo_ssl_addform_referer', 'lx_http_referer', 'lx_http_referer_parent') as $key) {
				$v = $gbl->getSessionV($key);
				if (is_string($v) && $v !== '') {
					$candidates[] = $v;
				}
			}
		}
		$httpRef = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
		if ($httpRef !== '') {
			$parts = @parse_url($httpRef);
			if (is_array($parts) && isset($parts['path'])) {
				$path = (string) $parts['path'];
				$query = isset($parts['query']) ? ('?' . $parts['query']) : '';
				if ($path !== '' && (str_contains($path, 'display.php') || str_ends_with($path, '/display.php'))) {
					$candidates[] = $path . $query;
				} elseif ($query !== '' && str_contains($query, 'frm_action=')) {
					$candidates[] = '/display.php' . $query;
				}
			}
		}

		foreach ($candidates as $cand) {
			if ($cand === '' || $cand === $current_url) {
				continue;
			}
			// Prefer staying on an addform / list / show under the same object path.
			if (str_contains($cand, 'frm_action=addform')
				|| str_contains($cand, 'frm_action=list')
				|| str_contains($cand, 'frm_action=show')
				|| str_contains($cand, 'frm_action=updateform')) {
				return $cand;
			}
		}
		foreach ($candidates as $cand) {
			if ($cand !== '' && $cand !== $current_url) {
				return $cand;
			}
		}

		log_log('redirect_error', "no usable referer; current=$current_url\n");

		return '/display.php?frm_action=show';
	}

	function print_redirect_back_success($message, $variable, $value = null)
	{
		global $gbl, $sgbl, $login;

		// MR - as array if more then 1 declare in language files (example: for throw)
		if (is_array($message)) {
			$message = $message[0];
		}

		$vstring = null;

		if ($value) {
			$value = self::redirectQueryValue($value);
			$vstring = "&frm_m_smessage_data=$value";
		}

		$parm = "frm_smessage=$message$vstring";

		if ($variable) {
			$parm .= "&frm_ev_list=$variable";
		}

		$last_page = $this->resolveRedirectBackUrl();

		$this->get_post_from_get($last_page, $path, $post);

		$get = $this->get_get_from_post(array("frm_ev_list"), $post);

		$this->print_redirect("$path?$get&$parm");
	}

	function print_redirect_to($red)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($gbl->isetSessionV("redirect_to")) {
			$this->print_redirect($gbl->getSessionV("redirect_to"));
			$gbl->unsetSessionV("redirect_to");

			return;
		}

		$this->print_redirect($red);
	}

	function print_redirect($redirect_url, $windowurl = null)
	{
		global $gbl, $sgbl;

		if (!is_string($redirect_url) || $redirect_url === '') {
			$redirect_url = 'display.php?a=show';
		}

		$current_url = $this->get_get_from_current_post(null);

		// Backup/Restore: clear progress buffers then Location/meta to the panel
		// show URL (toast via frm_smessage / frm_emessage). Never a separate layout.
		$isBackupResult = is_object($gbl) && !empty($gbl->__kloxo_defer_chrome);
		if (!$isBackupResult && is_string($redirect_url)
			&& (str_contains($redirect_url, 'frm_smessage=restore_completed')
				|| str_contains($redirect_url, 'frm_smessage=backup_completed')
				|| str_contains($redirect_url, 'frm_emessage=restore_failed')
				|| str_contains($redirect_url, 'frm_emessage=backup_failed'))) {
			$isBackupResult = true;
		}
		if ($isBackupResult && !$windowurl && function_exists('kloxo_backup_panel_redirect')) {
			kloxo_backup_panel_redirect((string) $redirect_url);
		}

		if (ifSplashScreen() || $windowurl) {
			dprint("<br /> <br /> Redirect called with splash <br /> ");
			dprint(" <b><br /> <br />  Click <a href=\"$redirect_url\"><b> here to go to Continue. </a> </b> \n");

			if ($sgbl->dbg < 0 || (isset($gbl->__no_debug_redirect) && $gbl->__no_debug_redirect)) {
				// HTTP 200 + stub only (no Location): a 303 makes the browser
				// discard the stub that clears kloxo-busy, so Add Domain left
				// "Please wait..." stuck on the Domains list (refresh re-armed it).
				if ($windowurl && !headers_sent()) {
					header('Content-Type: text/html; charset=utf-8');
				}
				if ($windowurl) {
					print('<script>window.open(' . json_encode((string) $windowurl) . ');</script>');
				}
				if (function_exists('kloxo_emit_local_redirect')) {
					$gbl->__this_redirect = (string) $redirect_url;
					kloxo_emit_local_redirect();
				} elseif (function_exists('kloxo_redirect_stub_html')) {
					while (ob_get_level() > 0) {
						@ob_end_clean();
					}
					if (!headers_sent()) {
						header('Content-Type: text/html; charset=utf-8');
						http_response_code(200);
					}
					print(kloxo_redirect_stub_html((string) $redirect_url));
				} else {
					$esc = htmlspecialchars((string) $redirect_url, ENT_QUOTES);
					print('<!DOCTYPE html><html><head><meta charset="utf-8">'
						. '<meta http-equiv="Refresh" content="0;URL=' . $esc . '">'
						. '</head><body><a href="' . $esc . '">click here</a></body></html>');
				}
				exit(0);
			}
			if ($windowurl) {
?>
				<script>
					window.open('<?=$windowurl?>');
				</script>

<?php
			}

			exit(0);
		}

		if (($sgbl->dbg > 0) && !(isset($gbl->__no_debug_redirect) && $gbl->__no_debug_redirect)) {
			$cont = ob_get_contents();

			if ($gbl->__fvar_dont_redirect || csa($cont, "Notice") || csa($cont, "Warning") || csa($cont, "Parse error")) {
				print_time('full', "<br/>*** Page Generation Took: ");
			} else {
				print_time('full', "<br/>*** Page Generation Took: ");
			}
?>
			- Looks Like there are some errors... Or Been asked not to redirect. Not redirecting...<br/>
			- Click <a href="<?= $redirect_url ?>">here</a> to go there Anyways.
<?php
		} else {
			if (function_exists('kloxo_is_xhr_request') && kloxo_is_xhr_request()
				&& function_exists('kloxo_xhr_redirect_response')) {
				kloxo_xhr_redirect_response((string) $redirect_url);
			}
			// Same as Add Client / password: 200 stub clears kloxo-busy then
			// navigates. Never send Location (303) here.
			if (is_object($gbl)) {
				$gbl->__this_redirect = (string) $redirect_url;
			}
			if (function_exists('kloxo_emit_local_redirect')) {
				kloxo_emit_local_redirect();
			} else {
				while (ob_get_level() > 0) {
					@ob_end_clean();
				}
				$abs = function_exists('kloxo_redirect_abs_url')
					? kloxo_redirect_abs_url((string) $redirect_url)
					: (string) $redirect_url;
				if (!headers_sent()) {
					header('Content-Type: text/html; charset=utf-8');
					http_response_code(200);
				}
				print(function_exists('kloxo_redirect_stub_html')
					? kloxo_redirect_stub_html((string) $redirect_url)
					: ('<!DOCTYPE html><html><head><meta charset="utf-8">'
						. '<meta http-equiv="Refresh" content="0;URL='
						. htmlspecialchars($abs, ENT_QUOTES) . '"></head><body></body></html>'));
			}
		}

		exit(0);
	}

	function print_redirect_left_panel($redirect_url)
	{
?>

		<script>
			top.leftframe.location = "<?=$redirect_url?>";
		</script>
<?php

		exit(1);
	}

	function print_redirect_self($redirect_url)
	{
?>

		<script>
			top.location = "<?=$redirect_url?>";
		</script>
<?php
		exit(1);
	}

	function print_table_header($heading)
	{
		global $gbl, $sgbl, $login;

?>

		<br/><br/>
		<table cellpadding="0" cellspacing="0" border="0" width="20%">
			<tr>
				<td bgcolor="<?= $login->skin->table_title_color ?>"><b><?= $heading ?></b>
				</td>
			</tr>
			<tr>
				<td bgcolor="#ace"></td>
			</tr>
		</table>

<?php
	}

	function get_full_help($help, $name = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$classdesc = null;

		$help = kloxo_string($help);
		if ($help === '') {
			return null;
		}

		if ($name) {
			// Escape identity before embedding in help HTML (security NNN7).
			$nameSafe = htmlspecialchars(kloxo_string($name), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$val = " <span style='color:blue'> " . $nameSafe . "</span>";
			if (preg_match("/\[%s\]/", $help)) {
				$help = str_replace("[%s]", $val, $help);
			} else {
				if ($help[strlen($help) - 1] != '.') {
					$help = "$help -> $val";
				}
			}

			if ($classdesc) {
				$tmp = array(&$help);
				$this->fix_variable_overload($tmp, $classdesc[1]);

			}

			return $help;
		}

		return $help;
	}


	function printGraphSelect($list)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$list) {
			return;
		}

		$cgi_o_o = $this->frm_o_o;

		$oldname = $this->frm_c_graph_time;

		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};

		$subactionstr = null;

		// Escaped graph select path/period (security NNN9).
		if ($this->frm_subaction) {
			$subactionstr = "<input type='hidden' id='frm_subaction' name='frm_subaction' value='"
				. $esc($this->frm_subaction) . "'>";
		}

		$cnamestr = null;

		if ($this->frm_o_cname) {
			$cnamestr = "<input type='hidden' id='frm_o_cname' name='frm_o_cname' value='"
				. $esc($this->frm_o_cname) . "'>";
		}

		$dttypestr = null;

		// This needs to be an array.
		if ($this->frm_dttype) {
			$dttypestr = "<input type='hidden' id='frm_dttype[val]' name='frm_dttype[val]' value='"
				. $esc($this->frm_dttype['val'] ?? '') . "'>";
			$dttypestr .= "<input type='hidden' id='frm_dttype[var]' name='frm_dttype[var]' value='"
				. $esc($this->frm_dttype['var'] ?? '') . "'>";
		}

		$frm_action = $esc($this->frm_action);
		$filter = null;
		$hpfilter = $login->getHPFilter();

		if ($hpfilter) {
			$filter['frm_hpfilter'] = $hpfilter;
		}
?>

		<table width='100%'>
			<tr>
				<td width='10'></td>
				<td align='left'>
					<form name="graphselectjump" method="get" action="display.php" accept-charset="utf-8">
<?php
		foreach ((array) $cgi_o_o as $k => $v) {
			$ek = preg_replace('/[^0-9]/', '', (string) $k);
			$eclass = $esc($v['class'] ?? '');
?>

						<input type='hidden' id='frm_o_o[<?= $ek ?>][class]' name='frm_o_o[<?= $ek ?>][class]' value='<?= $eclass ?>'>
<?php
			if (isset($v['nname'])) {
				$enname = $esc($v['nname']);
?>

						<input type='hidden' id='frm_o_o[<?= $ek ?>][nname]' name='frm_o_o[<?= $ek ?>][nname]' value='<?= $enname ?>'>
<?php
			}
		}
?>

						<input type='hidden' id='frm_action' name='frm_action' value='<?= $frm_action ?>'>
						<?= $subactionstr ?>
						<?= $cnamestr ?>
						<?= $dttypestr ?>
						<?= $this->print_input_vars($filter) ?>
						Period
						<select class='textbox' onChange='document.graphselectjump.submit()' name='frm_c_graph_time'>
<?php
		foreach ($list as $k => $l) {
			$sssl = '';

			if ($k == $oldname) {
				$sssl = 'SELECTED';
			}
			$ek = $esc($k);
			$el = $esc($l);

?>
							<option <?= $sssl ?> value="<?= $ek ?>"><?= $el ?></option>
<?php
		}
?>

						</select>
					</form>
				</td>
			</tr>
		</table>
<?php
	}

	function printShowSelectBox($list)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Hex-only skin colour (security FFF1).
		$skin_color = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
		if ($skin_color === '' || (strlen($skin_color) !== 3 && strlen($skin_color) !== 6 && strlen($skin_color) !== 8)) {
			$skin_color = 'aaa';
		}

		if (!$list) {
			return;
		}

		$cgi_o_o = $this->frm_o_o;
		if (!is_array($cgi_o_o)) {
			$cgi_o_o = array();
		}

		$filteropacitystringspan = null;
		$filteropacitystringspanend = null;
		$filteropacitystring = null;

		if ($sgbl->isBlackBackground()) {
			$filteropacitystringspanend = "</span>";
			$filteropacitystringspan = "<span style='background:black'> ";
			$filteropacitystring = "style='background:black;color:#999;FILTER:progid;-moz-opacity:0.5'";
		}

		$num = kcount($cgi_o_o) - 1;

		while ($num >= 0) {
			if (!isset($cgi_o_o[$num]) || !is_array($cgi_o_o[$num])) {
				$num--;
				continue;
			}
			$class = kloxo_string($cgi_o_o[$num]['class'] ?? '');
			$desc = $this->get_class_description($class);
			$desc0 = (is_array($desc) && isset($desc[0])) ? $desc[0] : '';
			if (isset($cgi_o_o[$num]['nname']) && !csa($desc0, 'P')) {
				break;
			}
			$num--;
		}

		if ($num < 0) {
			return;
		}

		$oldname = kloxo_string($cgi_o_o[$num]['nname'] ?? '');

		$subactionstr = null;

		$frm_subaction = htmlspecialchars(kloxo_string($this->frm_subaction ?? ''), ENT_QUOTES);
		if ($frm_subaction !== '') {
			$subactionstr = "<input type='hidden' id='frm_subaction' name='frm_subaction' value='{$frm_subaction}'>\n";
		}

		$frm_consumedlogin = htmlspecialchars(kloxo_string($this->frm_consumedlogin ?? ''), ENT_QUOTES);
		if ($frm_consumedlogin !== '') {
			$subactionstr .= "<input type='hidden' id='frm_consumedlogin' name='frm_consumedlogin' value='{$frm_consumedlogin}'>";
		}

		$cnamestr = null;

		$frm_o_cname = htmlspecialchars(kloxo_string($this->frm_o_cname ?? ''), ENT_QUOTES);
		if ($frm_o_cname !== '') {
			$cnamestr = "<input type='hidden' id='frm_o_cname' name='frm_o_cname' value='{$frm_o_cname}'>";
		}

		$dttypestr = null;

		// This needs to be an array.
		if (is_array($this->frm_dttype)) {
			$dttype_val = htmlspecialchars(kloxo_string($this->frm_dttype['val'] ?? ''), ENT_QUOTES);
			$dttype_var = htmlspecialchars(kloxo_string($this->frm_dttype['var'] ?? ''), ENT_QUOTES);
			$dttypestr = "<input type='hidden' id='frm_dttype[val]' name='frm_dttype[val]' value='{$dttype_val}'>";
			$dttypestr .= "<input type='hidden' id='frm_dttype[var]' name='frm_dttype[var]' value='{$dttype_var}'>";
		}

		$frm_action = htmlspecialchars(kloxo_string($this->frm_action ?? ''), ENT_QUOTES);
		$filter = null;

		$hpfilter = $login->getHPFilter();

		if ($hpfilter) {
			$filter['frm_hpfilter'] = $hpfilter;
		}

		$skindir = $login->getSkinDir();
		$forecolorstring = null;

		if ($sgbl->isBlackBackground()) {
			$forecolorstring = "color=gray";
		}

		$ststring = null;

		if ($sgbl->isBlackBackground()) {
			$ststring = "style='background:black;color:gray'";
		}

		$img_url = $this->get_expand_url();

		// MR -- topjumpselect must 'get' for escaping validate token
?>

<?php
		// Escaped switch label (security LLL4).
		$switchEsc = htmlspecialchars((string) $login->getKeywordUc('switchtoanother'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
		<div style="background: #<?= $skin_color ?> <?= $img_url ?>" class="div_select_switch">
			<div style="float:left; padding: 4px"><span <?= $forecolorstring ?> style='font-weight:bold;'>&nbsp;<?= $switchEsc ?>&nbsp;</span></div>
			<div style="float:left;">
				<form name="topjumpselect" method="get" action='/display.php' accept-charset="utf-8">
<?php
		foreach ($cgi_o_o as $k => $v) {
			if (!is_array($v)) {
				continue;
			}
			$ek = htmlspecialchars(kloxo_string($k), ENT_QUOTES);
			$eclass = htmlspecialchars(kloxo_string($v['class'] ?? ''), ENT_QUOTES);
?>

					<input type="hidden" id="frm_o_o[<?= $ek ?>][class]" name="frm_o_o[<?= $ek ?>][class]" value="<?= $eclass ?>"/>
<?php
			if ($k != $num && isset($v['nname'])) {
				$enname = htmlspecialchars(kloxo_string($v['nname']), ENT_QUOTES);
?>

					<input type="hidden" id="frm_o_o[<?= $ek ?>][nname]" name="frm_o_o[<?= $ek ?>][nname]" value="<?= $enname ?>"/>
<?php

			}
		}
?>

					<input type="hidden" id="frm_action" name="frm_action" value="<?= $frm_action ?>"/>
					<?= $subactionstr ?>

					<?= $cnamestr ?>

					<?= $dttypestr ?>

					<?= $this->print_input_vars($filter) ?>

					<?= $filteropacitystringspan ?>

					<select <?= $filteropacitystring ?> <?= $ststring ?> class="textbox select_switch" onChange='document.topjumpselect.submit()' name='frm_o_o[<?= (int)$num ?>][nname]'>

<?php
		foreach ((array)$list as $k => $l) {
			if (!is_object($l) || !method_exists($l, 'getId')) {
				continue;
			}
			$tdisp = kloxo_string($l->getId());

			if ($sgbl->isDebug() && method_exists($l, 'getClName')) {
				$tdisp = kloxo_string($l->getClName());
			}

			$selected = '';

			if ((string)$k === (string)$oldname) {
				$selected = 'SELECTED';
			}
			$ek = htmlspecialchars(kloxo_string($k), ENT_QUOTES);
			$etdisp = htmlspecialchars($tdisp, ENT_QUOTES);
?>

						<option <?= $selected ?> value="<?= $ek ?>"><?= $etdisp ?></option>
<?php
		}
?>

					</select> <?= $filteropacitystringspan ?>
				</form>
			</div>
		</div>
		<br/>
<?php
	}

	function getActionDescr($path, $post, &$class, &$var, &$nname)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$laclass = $suclass = null;

		if (isset($post['frm_o_cname'])) {
			$laclass = $post['frm_o_cname'];
		}

		if (isset($post['frm_o_o']) && is_array($post['frm_o_o']) && $post['frm_o_o']) {
			$p = $post['frm_o_o'];
			$suclass = $p[kcount($p) - 1]['class'];

			$p = $post['frm_o_o'];

			for ($i = kcount($p) - 1; $i >= 0; $i--) {
				if (isset($p[$i]['nname'])) {
					$nname = exec_class_method($suclass, 'getClassId', $p[$i]['nname']);

					break;
				}
			}
		} else {
			$nname = $login->nname;
		}

		$name = "<span style='color:blue'> $nname </span>";

		if (!$laclass && !$suclass) {
			$laclass = lget_class($login);
			$suclass = lget_class($login);
		}

		$var = null;

		if (isset($post['frm_action'])) {
			$var = strtolower($post["frm_action"]);
		}

		if ($var === "delete") {
			$class = $laclass;

			return array("", "", "Delete", "", 'desc' => "Delete", 'help' => $login->getKeywordUc('delete'), "{$login->getKeywordUc('delete')} $laclass");
		}

		if ($var === "list") {
			$class = $laclass;
			$desc = get_classvar_description($class, "__acdesc_list");

			if (!$desc) {

				$desc = get_classvar_description($laclass);
				if (!is_array($desc) || !isset($desc[2])) {
					$descri = $laclass ? (string) $laclass : 'List';
					$help = $descri;
				} else {
					$descr = $desc[2];
					$descri = get_plural($desc[2]);
					$help = "{$login->getKeywordUc('list')} $descri";
				}
			} else {
				$descri = $desc[2];
				$help = $desc[2];
			}

			if (isset($post['frm_filter']['show'])) {
				$dvar = 'filter_show_' . $post['frm_filter']['show'];
				$desc = get_classvar_description($laclass, $dvar);
				if (is_array($desc) && isset($desc[2])) {
					$descri = $desc[2];
				}
				$var = "list_" . '_filter_show_' . $post['frm_filter']['show'];
			}

			if (isset($post['frm_filter']['view'])) {
				$dvar = 'filter_view_' . $post['frm_filter']['view'];
				$desc = get_classvar_description($laclass, $dvar);
				if (is_array($desc) && isset($desc[2])) {
					$descri = $desc[2];
				}
				$var = "list_" . '_filter_view_' . $post['frm_filter']['view'];
			}

			$help_text = (is_array($desc) && isset($desc['help'])) ? $desc['help'] : $help;
			return array("", "", $descri, 'desc' => $descri, $help, 'help' => $help_text);
		}

		if ($var === "searchform") {
			$class = $laclass;
			$desc = get_classvar_description($laclass);
			$descr = (is_array($desc) && isset($desc[2])) ? $desc[2] : (string) $laclass;
			$descri = get_plural($descr);

			if (isset($post['frm_hpfilter'])) {
				$dvar = 'filter_show_' . $post['frm_hpfilter']['show'];
				$desc = get_classvar_description($laclass, $dvar);
				if (is_array($desc) && isset($desc[2])) {
					$descri = $desc[2];
				}
				$var = "list_" . '_filter_show_' . $post['frm_hpfilter']['show'];
			}

			return array("", "", "$descr Search", 'desc' => "$descr Search", 'help' => "$descr Search", "Search $descr");
		}

		if ($var === "addform") {
			$class = $laclass;

			if (isset($post['frm_dttype'])) {
				$subvar = $post['frm_dttype']['var'];
				$sub = $post['frm_dttype']['val'];
			} else {
				$sub = null;
			}

			if ($sub) {
				$desc = get_classvar_description($laclass, "{$subvar}_v_$sub");
			} else {
				$desc = get_classvar_description($laclass);
			}

			if ($sub) {
				$var = $sub . "_" . $var;
			}

			$descr = (is_array($desc) && isset($desc[2])) ? $desc[2] : (string) $laclass;

			$add = $login->getKeywordUc('add');

//			return array("", "", "Add $descr", 'desc' => "Add $descr", 'help' => "$add $descr", "$add $descr");
			return array("", "", "$add $descr", 'desc' => "$add $descr", 'help' => "$add $descr", "$add $descr");
		}

		if ($var === "updateform" || $var === "update") {
			if (isset($laclass)) {
				$class = $laclass;
			} else {
				$class = $suclass;
			}

			if (isset($post['frm_subaction'])) {
				$sub = "_" . $post['frm_subaction'];
			} else {
				$sub = null;
			}

			$var = $var . $sub;
			$desc = get_classvar_description($class, "__acdesc_update" . $sub);

			if ($desc) {
				if (csa($desc[2], "[%s]")) {
					$desc[2] = str_replace("[%s]", $name, $desc[3]);
				} else {
					$desc[2] .= "";
				}

				$desc['desc'] = $desc[2];

				return $desc;
			} else {
				$descr = $login->getKeywordUc('update') . " $sub";
			}

			$help = (is_array($desc) && isset($desc['help'])) ? $desc['help'] : $descr;
			return array("", '', $descr, 'desc' => $descr, 'help' => $help);
		}

		if ($var === "show" || $var === 'graph') {
			$realvar = $var;
			$class = $suclass;

			if (isset($post['frm_subaction'])) {
				$sub = "_" . $post['frm_subaction'];
			} else {
				$sub = null;
			}

			$var = $var . $sub;
			$desc = get_classvar_description($suclass, "__acdesc_$realvar" . $sub);

			if (!$desc) {
				$desc = get_classvar_description($suclass);
			}

			if (!is_array($desc) || !isset($desc[2])) {
				$descr = $suclass ? (string) $suclass : 'Show';
				$help = $descr;
			} else {
				if (isset($desc[0]) && csa($desc[0], "N")) {
					$ooo = (isset($post['frm_o_o']) && is_array($post['frm_o_o'])) ? $post['frm_o_o'] : array();
					if ($ooo) {
						$count = kcount($ooo) - 1;
						$var .= "_nn_" . fix_nname_to_be_variable($ooo[$count]['nname'] ?? '');
					}
				}

				$descr = $desc[2];
				$help = "{$login->getKeywordUc('show')} {$desc[2]}";
			}

			$desc = get_classvar_description($suclass);

			if (is_array($desc) && isset($desc[0]) && csa($desc[0], "N")) {
				$ooo = (isset($post['frm_o_o']) && is_array($post['frm_o_o'])) ? $post['frm_o_o'] : array();
				$count = $ooo ? kcount($ooo) - 1 : -1;
			}

			return array("", '', $descr, 'desc' => $descr, 'help' => $help);
		}

		$descvar = "__ac_desc_" . $class . "_" . $var;

		$dvar = ucfirst($var);

		return array("", '', $dvar, 'desc' => $dvar, 'help' => $dvar);
	}

	function getActionDetails($url, $psuedourl, $buttonpath, &$path, &$post, &$class, &$name, &$image, &$identity)
	{
		global $gbl, $sgbl, $login, $ghtml;

		try {
			if (!$psuedourl) {
				$psuedourl = $url;
			}

			$this->get_post_from_get($psuedourl, $path, $post);

			$descr = $this->getActionDescr($path, $post, $class, $name, $identity);
			if (!is_array($descr)) {
				$descr = array();
			}
			if (!isset($descr[2]) || $descr[2] === null) {
				$descr[2] = isset($descr['desc']) ? $descr['desc'] : '';
			}
			$descr['desc'] = $descr[2];
			if (!isset($descr['help'])) {
				$descr['help'] = $descr[2];
			}
			$image = $this->get_image($buttonpath, $class, $name, ".gif");

			$this->get_post_from_get($url, $path, $post);

			return $descr;
		} catch (Throwable $e) {
			log_log("error", "getActionDetails: " . $e->getMessage());
			$path = $post = $class = $name = $image = $identity = null;
			return array(0 => '', 1 => '', 2 => '', 'desc' => '', 'help' => '');
		}
	}

	function getTitleOnly($url)
	{
		global $gbl, $sgbl, $login, $ghtml;

		try {
			$url = $ghtml->getFullUrl($url);
			$path = $post = $class = $name = $image = $identity = null;
			$ret = $this->getActionDetails($url, '', '', $path, $post, $class, $name, $image, $identity);
			$t = '';
			if (is_array($ret) && isset($ret[2]) && $ret[2] !== null && $ret[2] !== '') {
				$t = $ret[2];
			} elseif (is_array($ret) && isset($ret['desc']) && $ret['desc'] !== null && $ret['desc'] !== '') {
				$t = $ret['desc'];
			}
			if (function_exists('kloxo_content_tab_label')) {
				$mapped = kloxo_content_tab_label(is_string($t) ? $t : '', is_string($url) ? $url : '');
				if ($mapped !== '') {
					return $mapped;
				}
			}
			if (is_string($t) && $t !== '') {
				return $t;
			}
		} catch (Throwable $e) {
			log_log("error", "getTitleOnly: " . $e->getMessage());
		}

		if (function_exists('kloxo_content_tab_label')) {
			$mapped = kloxo_content_tab_label('', is_string($url) ? $url : '');
			if ($mapped !== '') {
				return $mapped;
			}
		}

		return is_string($url) ? $url : '';
	}

	function print_div_for_divbutton($key, $imgflag, $linkflag, $formname, $name, $imagesrc, $descr)
	{
		global $gbl, $sgbl, $login;

		if (!is_array($descr)) {
			$descr = array();
		}
		if (!isset($descr[2])) {
			$descr[2] = isset($descr['desc']) ? $descr['desc'] : '';
		}
		if (!isset($descr['desc'])) {
			$descr['desc'] = $descr[2];
		}
		if (!isset($descr['help'])) {
			$descr['help'] = $descr[2];
		}

		$button_type = $this->kloxo_button_type();
		$cssclass = 'div_icons_text';

		// Hex-only skin colour (security III5).
		$skincolor = 'aaa';
		$skindir = '/theme/skin/simplicity/default/';
		try {
			if (is_object($login) && method_exists($login, 'getSkinColor')) {
				$skincolor = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
			}
			if (is_object($login) && method_exists($login, 'getSkinDir')) {
				$got = (string) $login->getSkinDir();
				if ($got !== '') {
					$skindir = $got;
				}
			}
		} catch (Throwable $e) {
			$skincolor = 'aaa';
		}
		if ($skincolor === '' || (strlen($skincolor) !== 3 && strlen($skincolor) !== 6 && strlen($skincolor) !== 8)) {
			$skincolor = 'aaa';
		}
		$shevron = "{$skindir}/images/shevron_line.gif";

		$help = $this->get_full_help($descr[2]);
		$help = $this->get_action_or_display_help($help, "action");

		$dummyimg = get_image_path() . "/untitled.gif";

		$help = $descr['help'];

		if ($button_type === 'reverse-font') {
			$selectcolor = '#abc';
		} else {
			$selectcolor = '#def';
		}

		$blackbordercolor = '#fff';
		$bgcolorstring = null;
		
		if ($button_type === 'reverse-font') {
			$forecolorstring = "color:#fff";
		} else {
			$forecolorstring = "color:#024";
		}

		if ($sgbl->isBlackBackground()) {
			$bgcolorstring = "bgcolor=#000";
			$forecolorstring = "color:#999";
			$selectcolor = '#444';
			$skincolor = '#000';
			$blackbordercolor = '#000';
			$imgflag = false;
		}

		// Allow-listed form id + escaped label (security BBB3).
		$formname = preg_replace('/[^A-Za-z0-9_]/', '', (string) $formname);
		if ($formname === '') {
			$formname = 'kloxoform';
		}
		$labelEsc = htmlspecialchars((string) ($descr[2] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$imgEsc = htmlspecialchars((string) $imagesrc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$foreEsc = htmlspecialchars((string) $forecolorstring, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		if ($linkflag) {
			$displayvar = '<span style="' . $foreEsc . '" class="icontextlink" id="aaid_' . $formname . '" '
				. 'href="javascript:document.form_' . $formname . '.submit()" '
				. 'onmouseover="style.textDecoration=\'underline\';" '
				. 'onmouseout="style.textDecoration=\'none\'"> ' . $labelEsc . ' </span>';
			$onclickvar = null;
			$alt = $help;
		} else {
			$displayvar = '<span title="You don\'t have permission" class="icontextlink">'
				. $labelEsc . ' (disabled)</span>';
			$alt = "You dont have permission";
			$onclickvar = null;
		}

		$idvar = null;

		if ($this->kloxo_ajax_enabled() && csb($key, "__v_dialog")) {
			$onclickvar = null;
			$idvar = "id=$key-comment";
		}

		if ($imgflag) {
			if ($button_type === 'image') {
				if ($linkflag) {
					$imgvar = '<img width="32" height="32" class="icontextlink" '
						. 'onMouseOver="getElementById(\'aaid_' . $formname . '\').style.textDecoration=\'underline\';" '
						. 'onMouseOut="getElementById(\'aaid_' . $formname . '\').style.textDecoration=\'none\';" '
						. 'src="' . $imgEsc . '" alt="">';
				} else {
					$imgvar = '<img width="32" height="32" class="icontextlink" src="' . $imgEsc . '" alt="">';
				}

			//	$txtalign = "text-align: center;";
				$cssclass = 'div_icons_text';
			} else {
				$b = $this->get_metro_color();

				$a = array_values(explode("_", (string) $formname));
				if (!isset($a[0])) { $a[0] = ''; }
				if (!isset($a[1])) { $a[1] = ''; }
				if (!isset($a[2])) { $a[2] = ''; }

				if (strpos($a[0], 'client') !== false) {
					if ($a[2] === 'all') {
						$x = "f134";
					} elseif ($a[2] === 'disable') {
						$x = "f5d1";
					} else {
						$x = "f161";
					}
				} elseif ($a[0] === 'auxiliary') {
					$x = "f133";
				} elseif ($a[0] === 'resourceplan') {
					$x = "f4c1";
				} elseif ($a[0] === 'custombutton') {
					$x = "f43d";
				} elseif ($a[0] === 'cron') {
					$x = "f0a1";
				} elseif ($a[0] === 'traceroute') {
					$x = "f0c5";
				} elseif ($a[0] === 'watchdog') {
					$x = "f67f";
				} elseif ($a[0] === 'lxguard') {
					$x = "f02e";
				} elseif ($a[0] === 'ufwfirewall') {
					// WebHostingHub glyph "firewall" (distinct from LxGuard shield f02e).
					$x = "f021";
				} elseif ($a[0] === 'fail2ban') {
					// WebHostingHub glyph "banuser".
					$x = "f5d2";
				} elseif ($a[0] === 'driver') {
					$x = "f09a";
				} elseif (strpos($a[0], 'server') !== false) {
					$x = "f027";
				} elseif ($a[0] === 'service') {
					$x = "1f4bb";
				} elseif ($a[0] === 'process') {
					$x = "1f4bb";
				} elseif ($a[0] === 'component') {
					$x = "1f4bb";
				} elseif ($a[0] === 'general') {
					$x = "f781";
				} elseif ($a[0] === 'genlist') {
					$x = "f781";
				} elseif (strpos($a[0], 'sp') !== false) {
					$x = "f159";
				} elseif (strpos($a[0], 'domain') !== false) {
					$x = "f052";
				} elseif (strpos($a[0], 'web') !== false) {
					$x = "f01c";
				} elseif (strpos($a[0], 'ftp') !== false) {
					$x = "f029";
				} elseif (strpos($a[0], 'php') !== false) {
					$x = "f09c";
				} elseif (strpos($a[0], 'mysql') !== false) {
					$x = "f5fc";
				} elseif (strpos($a[0], 'db') !== false) {
					$x = "f00b";
				} elseif (strpos($a[0], 'ffile') !== false) {
					$x = "f095";
				} elseif (strpos($a[0], 'ipaddr') !== false) {
					$x = "f08b";
				} elseif (strpos($a[0], 'ssl') !== false) {
					$x = "f04f";
				} elseif (strpos($a[0], 'ticket') !== false) {
					$x = "f3dc";
				} elseif (strpos($a[0], 'message') !== false) {
					$x = "f676";
				} elseif (strpos($a[0], 'notification') !== false) {
					$x = "f145";
				} elseif (strpos($a[0], 'dirindexlist') !== false) {
					$x = "f41a";
				} elseif (strpos($a[0], 'dirprotect') !== false) {
					$x = "f04d";
				} elseif (strpos($a[0], 'redirect') !== false) {
					$x = "f054";
				} elseif (strpos($a[0], 'dns') !== false) {
					$x = "f409";
				} elseif (strpos($a[0], 'backup') !== false) {
					$x = "f05f";
				} elseif (strpos($a[0], 'ssh') !== false) {
					$x = "f04e";
				} elseif (strpos($a[0], 'block') !== false) {
					$x = "f313";
				} elseif (strpos($a[0], 'hostdeny') !== false) {
					$x = "f313";
				} elseif (strpos($a[0], 'log') !== false) {
					$x = "f0c1";
				} elseif (strpos($a[0], 'utmp') !== false) {
					$x = "f765";
				} elseif (strpos($a[0], 'mail') !== false) {
					$x = "f136";
				} elseif ($a[0] === 'autoresponder') {
					$x = "2709";
				} elseif ($a[0] === 'forward') {
					$x = "2709";
				} elseif ($a[0] === 'general') {
					$x = "2353";
				} else {
					$x = "1f4d6";
				}

				if ($button_type === 'reverse-font') {
					$imgvar = "<span title='{$a[0]}' class='if32' style='color: #fff;'>&#x{$x};</span>";
				} else {
					$imgvar = "<span title='{$a[0]}' class='if32' style='color: {$b[0]};'>&#x{$x};</span>";
				}

				// Mail Account tiles use local Font Awesome Free SVGs.
				$faName = self::mailTileFaName($a);
				if ($faName !== '') {
					$faColor = ($button_type === 'reverse-font') ? '#fff' : $b[0];
					$faSvg = self::faTileIcon($faName, $faColor, $a[0]);
					if ($faSvg !== '') {
						$imgvar = "<span title='{$a[0]}' class='if32'>{$faSvg}</span>";
					}
				}

				if ($a[1] === 'show') {
					$x = "f0d5";
				} elseif ($a[1] === 'list') {
					$x = "f111";
				} elseif ($a[1] === 'updateform') {
					$x = "f47c";
				} elseif ($a[1] === 'addform') {
					$x = "f1b2";
				} else {
					$x = "f04a";
				}

				if ($button_type === 'reverse-font') {
					$imgvar .= "<span title='{$a[1]}' class='if16' style='color: #ddd'>&#x{$x};</span>";
				//	$txtalign = "display: table-cell; vertical-align: bottom; padding-bottom: 3px;";
					$cssclass = 'div_icons_text_reverse';
				} else {
					$imgvar .= "<span title='{$a[1]}' class='if16' style='color: {$b[1]};'>&#x{$x};</span>";
				//	$txtalign = "text-align: center;";
					$cssclass = 'div_icons_text';
				}
			}
		} else {
			$imgvar = null;
		}

?>

<?php
		// Escaped icon title (security EEE3).
		$tileAltEsc = htmlspecialchars((string) $alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$selectEsc = htmlspecialchars((string) $selectcolor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$cssEsc = htmlspecialchars((string) $cssclass, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
		<div <?= $idvar ?> <?= $onclickvar ?> class="div_container_icons" onmouseover="getElementById('aaid_<?= $formname ?>').style.textDecoration='none'; this.style.backgroundColor='<?= $selectEsc ?>';" onmouseout="this.style.backgroundColor=''; getElementById('aaid_<?= $formname ?>').style.textDecoration='none'">
			<div class="div_icons_image"><span title="<?= $tileAltEsc ?>"><?= $imgvar ?></span></div>
			<div class="<?= $cssEsc ?>"><span title="<?= $tileAltEsc ?>"><?= $displayvar ?></span></div>
		</div>
<?php
	}

	/**
	 * Font Awesome Free icon for a Mail Account dashboard tile, from the button
	 * form name parts (class, action, subaction); '' keeps the default glyph.
	 *
	 * @param array $a
	 * @return string
	 */
	static function mailTileFaName($a)
	{
		$c = isset($a[0]) ? (string) $a[0] : '';
		$x = isset($a[1]) ? (string) $a[1] : '';
		$y = isset($a[2]) ? (string) $a[2] : '';

		if ($c === 'mailaccount' && $x === 'updateform') {
			$map = array(
				'password' => 'key',
				'limit' => 'sliders',
				'filter' => 'filter',
				'configuration' => 'gear',
				'webmail' => 'envelope-open-text',
			);

			return isset($map[$y]) ? $map[$y] : '';
		}

		if ($c === 'forward') {
			return 'share';
		}

		if ($c === 'autoresponder' && $x === 'list') {
			return 'reply';
		}

		if ($c === 'mailcontent' && $x === 'list') {
			return 'shield-halved';
		}

		return '';
	}

	/**
	 * List row icons (status / type column and the action columns) are Font Awesome Free SVGs
	 * in the Atlas colours. Each returns array(fa-name, tone, legacy-glyph).
	 */
	static function rowIconStatus($property, $pname)
	{
		$tone = '';
		$fa = 'circle';
		if ($pname === 'on' || $pname === 'ok') {
			$tone = 'on';
			$fa = 'circle-check';
		} elseif ($pname === 'off') {
			$tone = 'off';
			$fa = 'circle-xmark';
		} elseif ($pname === 'dull') {
			$tone = 'dull';
			$fa = 'circle-check';
		} elseif ($pname === 'exceed') {
			$tone = 'warn';
			$fa = 'circle-exclamation';
		}

		// Mail Account list: Forward / Auto Responder are on/off switches, not decorative arrows.
		if (($pname === 'on' || $pname === 'off') && (strpos($property, 'forward_status_v_') === 0 || strpos($property, 'autorespond_status_v_') === 0)) {
			return array($pname === 'on' ? 'toggle-on' : 'toggle-off', $tone, '');
		}

		$map = array('maindomain' => 'globe', 'subdomain' => 'sitemap', 'cpstatus' => 'shield-halved',
			'ostype' => 'server', 'debian' => 'server', 'fedora' => 'server', 'rhel' => 'server',
			'customer' => 'user', 'reseller' => 'users', 'autorespond' => 'reply', 'forward' => 'share',
			'file' => 'file', 'directory' => 'folder', 'dirlink' => 'link');
		foreach ($map as $k => $v) {
			if (strpos($property, $k) !== false) {
				// CPS (control panel status): the shield turns red when the login is disabled.
				if ($k === 'cpstatus' && $pname === 'off') {
					return array($v, 'off', '');
				}
				return array($v, '', '');
			}
		}
		if (strpos($property, 'ttype_v_') === 0) {
			$t = substr($property, 8);
			if (in_array($t, array('zip', 'tgz', 'tbz2', 'gz', 'bz2', 'txz', 'xz', 'p7z', 'rar', 'tar'), true)) {
				return array('file-zipper', '', '');
			}
			if ($t === 'brokenlink') {
				return array('link-slash', 'off', '');
			}
			if ($t === 'back') {
				return array('arrow-turn-up', '', '');
			}
			if ($t === 'trash') {
				return array('trash-can', '', '');
			}
			if (strpos($t, 'link') !== false) {
				return array('link', '', '');
			}
		}

		return array($fa, $tone, '');
	}

	static function rowIconAction($name)
	{
		$tone = '';
		$fa = 'circle';
		if (strpos($name, '_start') !== false) {
			$tone = 'on';
			$fa = 'play';
		} elseif (strpos($name, '_stop') !== false) {
			$tone = 'off';
			$fa = 'stop';
		} elseif (strpos($name, '_restart') !== false) {
			$tone = 'info';
			$fa = 'rotate';
		} elseif (strpos($name, '_enable') !== false) {
			$tone = 'on';
			$fa = 'toggle-on';
		} elseif (strpos($name, '_disable') !== false) {
			$tone = 'off';
			$fa = 'toggle-off';
		}
		$map = array('password' => 'key', 'process' => 'microchip', 'ip' => 'location-dot',
			'service' => 'gears', 'usage' => 'gauge', 'file' => 'folder-open',
			'information' => 'circle-info', 'ticket' => 'ticket', 'utmp' => 'link',
			'limit' => 'sliders', 'phpmyadmin' => 'database', 'dns' => 'globe',
			'traffichistory' => 'chart-line', 'addondomain' => 'plus', 'phpinfo' => 'code',
			'pvview' => 'eye', 'dnvview' => 'magnifying-glass', 'webmail' => 'envelope',
			'stats' => 'chart-column', 'forward' => 'paper-plane', 'configuration' => 'gear',
			'filter' => 'filter', 'autorespond' => 'reply', 'mailcontent' => 'graduation-cap',
			'pvrename' => 'pen', 'pvdownload' => 'download');
		foreach ($map as $k => $v) {
			if (strpos($name, $k) !== false) {
				return array($v, $tone, '');
			}
		}

		return array($fa, $tone, '');
	}

	/** One row icon: inline SVG (currentColor) in a tone class. $altEsc is already escaped. */
	static function rowIconHtml($ic, $altEsc)
	{
		$svg = self::faTileIcon($ic[0], 'currentColor', '', 14);
		if ($svg === '') {
			$svg = self::faTileIcon('circle', 'currentColor', '', 14);
		}

		return '<span class="kloxo-ri' . ($ic[1] !== '' ? ' kloxo-ri-' . $ic[1] : '') . '" title="' . $altEsc . '">' . $svg . '</span>';
	}

	/**
	 * Font Awesome Free (solid) icon for a list toolbar button, by action name
	 * ("_copy" in "ffile_update_copy"); '' when there is none.
	 */
	static function toolbarFaName($var)
	{
		$map = array(
			array('delete', 'trash'), array('hardrefresh', 'rotate'), array('refresh', 'arrows-rotate'),
			array('sendmessage', 'paper-plane'), array('_view_quota', 'chart-pie'), array('_view_normal', 'list'),
			array('_show_nonclosed', 'filter'), array('_show_open', 'envelope-open'), array('_show_all', 'list'),
			array('_toggle_dot', 'eye'), array('_newdir', 'folder-plus'), array('_newfile', 'file-circle-plus'),
			array('_copy', 'copy'), array('_cut', 'scissors'), array('_paste', 'paste'),
			array('_filerealdelete', 'file-circle-xmark'), array('_filedelete', 'trash-can'),
			array('_restore_trash', 'trash-can-arrow-up'), array('_clear_trash', 'broom'),
			array('_zip_file', 'file-zipper'), array('_kill', 'skull'), array('_term', 'stop'),
			array('_mailqueuedelete', 'trash'), array('_mailqueueflush', 'share'),
			array('_train_as_spam', 'ban'), array('_train_as_system_spam', 'ban'),
			array('_train_as_ham', 'thumbs-up'), array('_train_as_system_ham', 'thumbs-up'),
			array('_whitelist', 'shield-halved'), array('_remove', 'xmark'), array('restart', 'rotate'),
		);
		foreach ($map as $m) {
			if ($var === $m[0] || ($m[0][0] === '_' && strpos($var, $m[0]) !== false)
				|| ($m[0][0] !== '_' && strpos($var, $m[0]) !== false && in_array($m[0], array('sendmessage', 'restart'), true))) {
				return $m[1];
			}
		}

		return 'play';
	}

	/**
	 * Inline Font Awesome Free solid SVG (theme/fontawesome/svgs/solid/NAME.svg,
	 * CC BY 4.0, see NOTICE) sized for a 32px dashboard tile.
	 *
	 * @return string
	 */
	static function faTileIcon($name, $color = '#333', $title = '', $height = 32)
	{
		static $cache = array();

		$name = preg_replace('/[^a-z0-9-]/', '', strtolower((string) $name));
		if (!isset($cache[$name])) {
			$cache[$name] = null;
			$file = dirname(__DIR__) . '/theme/fontawesome/svgs/solid/' . $name . '.svg';
			$raw = is_file($file) ? @file_get_contents($file) : false;
			if (is_string($raw)
				&& preg_match('/viewBox="0 0 (\d+) (\d+)"/', $raw, $vb) === 1
				&& preg_match('/<path[^>]*\sd="([^"]+)"/', $raw, $pd) === 1) {
				$cache[$name] = array((int) $vb[1], (int) $vb[2], $pd[1]);
			}
		}
		if ($cache[$name] === null) {
			return '';
		}

		list($vw, $vh, $d) = $cache[$name];
		$h = (int) $height;
		$w = (int) round($h * $vw / max(1, $vh));
		$t = htmlspecialchars((string) $title, ENT_QUOTES);
		$c = (preg_match('/^#[0-9a-fA-F]{3,6}$/', (string) $color) === 1 || $color === 'currentColor') ? $color : '#333';

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $vw . ' ' . $vh . '"'
			. ' width="' . $w . '" height="' . $h . '" role="img" aria-label="' . $t . '"'
			. ' style="fill:' . $c . ';vertical-align:middle"><title>' . $t . '</title>'
			. '<path d="' . htmlspecialchars($d, ENT_QUOTES) . '"/></svg>';
	}

	function get_metro_color()
	{
		// MR -- metro color from http://flatuicolors.com/

		$c = array('#1abc9c', '#40d47e', '#3498db', '#9b59b6', '#34495e',
			'#16a085', '#27ae60', '#2980b9', '#8e44ad', '#2c3e50',
			'#f1c40f', '#e67e22', '#e74c3c', '#95a5a6',
			'#f39c12', '#d35400', '#c0392b', '#bdc3c7', '#7f8c8d');

		$i = count($c) - 1;
		// CSPRNG (security JJ4).
		$r = random_int(0, $i);
		$b = $c[$r];

		$ret[0] = $b;

		$d = $r + 2;

		if ($d > $i) { $d = $d - $i; }

		$b = $c[$d];

		$ret[1] = $b;

		return $ret;
	}

	function createEncForm_name($name)
	{
		global $gbl, $sgbl;

		return $name;

		if ($sgbl->dbg > 0) {
			return $name;
		}

		$name = str_replace("_", "", $name);
		$name = str_replace("php", "", $name);
		$name = str_replace("a", "z", $name);
		$name = str_replace("e", "r", $name);
		$name = str_replace("i", "x", $name);
		$name = str_replace("s", "q", $name);
		$name = str_replace("o", "p", $name);
		$name = str_replace("r", "j", $name);

		return $name;
	}

	function resolve_int_ext(&$url, &$psuedourl, &$target)
	{
		if($this->is_special_url($url)) {
			if(isset($url->custom) && $url->custom) {
				$complete['url'] = $url->url;
				$complete['name'] = $url->name;
				$complete['bname'] = $url->bname;
				$target = $url->target;

				$url = $url->url;

				return $complete;
			} else {
				$nurl = $url->url;
				$psuedourl = $url->purl;
				$target = $url->target;
				$psuedourl = $this->getFullUrl($psuedourl);

				if(isset($url->__internal)) {
					$nurl = $this->getFullUrl($nurl);
				}

				$url = $nurl;
			}
		}
	}

	function print_toolbar()
	{
		$list = $this->get_favorite("ndskshortcut");

		foreach ((array)$list as $l) {
			if ($l['ttype'] === 'separator') {
?>

			<td nowrap width="20"></td>
<?php
				continue;
			}

?>

			<td valign="middle" align="left" width="5">
				<!-- <form method="get"> -->
<?php
			$l['ac_descr']['desc'] = "{$l['fullstr']} {$l['tag']}";
			$this->print_div_for_divbutton_on_header($l['url'], $l['target'], null, true, true, $l['url'], $l['__t_identity'], $l['_t_image'], $l['ac_descr']);
?>

				<!-- </form> -->
			</td>
<?php
		}
	}

	function print_div_button_on_header($type, $imgflag, $key, $url, $ddate = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$icondir = get_image_path();

		$obj = $gbl->__c_object;
		$psuedourl = null;
		$target = null;

		$buttonpath = get_image_path();

		$linkflag = true;

		if (csa($key, "__var_")) {
			$privar = strfrom($key, "__var_");
			if (!$obj->checkButton($privar)) {
				$linkflag = false;
			}
		}

		$complete = $this->resolve_int_ext($url, $psuedourl, $target);

		if (!$target) {
			$target = "mainframe";
		}

		if ($complete) {
			$this->get_post_from_get($url, $path, $post);
			$descr = $this->getActionDescr($path, $post, $class, $name, $identity);
			$complete['name'] = str_replace($complete['name'], "<", "&lt;");
			$complete['name'] = str_replace($complete['name'], ">", "&gt;");
			$name = $complete['name'];
			$bname = $complete['bname'];
			$descr[1] = $complete['name'];
			$descr[2] = $complete['name'];

			$file = $class;

			if (lxfile_exists("theme/custom/$bname.gif")) {
				$image = "/theme/custom/$bname.gif";
			} else {
				$image = "$icondir/custom_button.gif";
			}

			$__t_identity = $identity;
		} else {
			$url = str_replace("[%s]", $obj->nname, $url);

			$descr = $this->getActionDetails($url, $psuedourl, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);
		}

		$str = randomString(8);
		$form_name = $this->createEncForm_name("{$file}_{$name}_$str");
		$form_name = fix_nname_to_be_variable($form_name);

	/*
		if (csb($url, "http:/")) {
			$formmethod = "get";
		} else {
			$formmethod = $sgbl->method;
		}
	*/

		// Use get always. Only in forms should post be used.
		$formmethod = 'get';
?>

		<td valign="middle" align="left" width=5>
<?php

		if (csa($url, "javascript")) {
			$form_name = $url;
		}

		$this->print_div_for_divbutton_on_header($url, $target, $key, $imgflag, $linkflag, $form_name, $name, $image, $descr);
?>

		</td>
<?php
	}

	function print_div_for_divbutton_on_header($url, $target, $key, $imgflag, $linkflag, $formname, $name, $imagesrc, $descr)
	{
		global $gbl, $sgbl, $login;

		// Hex-only skin colour (security III5).
		$skincolor = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
		if ($skincolor === '' || (strlen($skincolor) !== 3 && strlen($skincolor) !== 6 && strlen($skincolor) !== 8)) {
			$skincolor = 'aaa';
		}
		$shevron = "{$login->getSkinDir()}/images/shevron_line.gif";

		$help = $this->get_full_help($descr[2]);
		$help = $this->get_action_or_display_help($help, "action");

		$dummyimg = get_image_path() . "/untitled.gif";

		$help = $descr['desc'];

		// Escaped onClick location/open (security DDD4).
		$nameId = preg_replace('/[^A-Za-z0-9_]/', '', (string) $name);
		if ($nameId === '') {
			$nameId = 'kloxolink';
		}
		$urlJs = json_encode((string) $url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$labelEsc = htmlspecialchars((string) ($descr[2] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$imgEsc = htmlspecialchars((string) $imagesrc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		if ($linkflag) {
			$displayvar = '<span style="color:#024" class="icontextlink" id="aaid_' . $nameId . '" '
				. 'onmouseover="style.textDecoration=\'underline\';" onmouseout="style.textDecoration=\'none\'">'
				. '</span>';

			if (csa((string) $formname, 'javascript')) {
				if (preg_match('/^javascript:top\.mainframe\.logOut\(\);?\s*$/i', (string) $formname)) {
					$onclickvar = 'onClick="top.mainframe.logOut();"';
				} else {
					$onclickvar = '';
				}
			} elseif ($target == 'mainframe') {
				$onclickvar = 'onClick="top.mainframe.window.location=' . htmlspecialchars($urlJs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
			} else {
				$onclickvar = 'onClick="top.window.open(' . htmlspecialchars($urlJs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ')"';
			}

			$alt = $help;
		} else {
			$displayvar = '<span title="You don\'t have permission" class="icontextlink">'
				. $labelEsc . ' (disabled)</span>';
			$alt = "You dont have permission";
			$onclickvar = null;
		}

		$idvar = null;

		if ($imgflag) {
			if ($linkflag) {
				$imgvar = '<img width="15" height="15" class="icontextlink" ' . $onclickvar
					. ' onMouseOver="getElementById(\'aaid_' . $nameId . '\').style.textDecoration=\'underline\';" '
					. 'onMouseOut="getElementById(\'aaid_' . $nameId . '\').style.textDecoration=\'none\';" '
					. 'src="' . $imgEsc . '" alt="">';
			} else {
				$imgvar = '<img width="15" height="15" class="icontextlink" src="' . $imgEsc . '" alt="">';
			}

		} else {
			$imgvar = null;
		}
?>

<?php
	// Escaped icon title/skin (security EEE3).
	$linkAltEsc = htmlspecialchars((string) $alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$skinHex = preg_replace('/[^0-9a-fA-F]/', '', (string) $skincolor) ?? '';
	if ($skinHex === '' || (strlen($skinHex) !== 3 && strlen($skinHex) !== 6 && strlen($skinHex) !== 8)) {
		$skinHex = 'aaa';
	}
	$nameIdSafe = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($nameId ?? $name)) ?: 'kloxolink';
?>
	<span title="<?= $linkAltEsc ?>">
		<table <?= $idvar ?> style="border: 1px solid #<?= $skinHex ?>; cursor: pointer" onmouseover="getElementById('aaid_<?= $nameIdSafe ?>').style.textDecoration='none'; this.style.backgroundColor='#fff'; this.style.border='1px solid #<?= $skinHex ?>';" onmouseout="this.style.border='1px solid #<?= $skinHex ?>'; this.style.backgroundColor=''; getElementById('aaid_<?= $nameIdSafe ?>').style.textDecoration='none';" cellpadding="3" cellspacing="3" height="10" width="10" valign="top">
			<tr>
				<td valign="top" align="center"><?= $imgvar ?></td>
			</tr>
			<tr valign="top" height="100%">
				<td width="10" align="center"><span title="<?= $linkAltEsc ?>"><?= $displayvar ?></span></td>
			</tr>
		</table>
	</span>

<?php
	}

	function getUrlInfo($url)
	{
		$buttonpath = get_image_path();

		if ($this->is_special_url($url)) {
			$psuedourl = $url->purl;
			$url = $url->url;
		} else {
			$psuedourl = $url;
		}

		$descr = $this->getActionDetails($url, $psuedourl, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);
		$ret['description'] = $descr;
		$ret['image'] = $image;

		return $ret;
	}

	function show_graph($maxval, $val, $info, $tabwidth = null, $unit = "MB", $type = "normal", $name = null, $varname = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($sgbl->isBlackBackground()) {
			return;
		}

		if (!is_unlimited($maxval) && ($maxval === null || $maxval === '' || (is_numeric($maxval) && (float) $maxval == 0))) {
			if ($varname !== 'sizeper') {
				return;
			}
			$maxval = 0;
		}

		if ($tabwidth > 0 && $tabwidth != null) {
			$width = $tabwidth;
		} else {
			$width = 100;
		}

		$path = get_general_image_path() . "/icon/";

		$gwhite = $path . "g_white.gif";
		$gorange = $path . "g_orange.gif";
		$gyellow = $path . "g_yellow.gif";
		$ggreen = $path . "g_green.gif";
		$gred = $path . "g_red.gif";

		$percentage_val = 0;

		if (is_unlimited($maxval) || $maxval === 'Na') {
			$percentage_val = 0;
		} else {
			if ($maxval) {
				$percentage_val = $val / $maxval;
			}
		}

		$usedval = round($percentage_val * 100);

		$realval = $usedval;

		$usedval = min(110, $usedval);

		$quotaimg = null;

		if ($usedval > 90) {
			$quotaimg = $gred;
		}

		if ($usedval > 75 && $usedval <= 90) {
			$quotaimg = $gorange;
		}

		if ($usedval > 50 && $usedval <= 75) {
			$quotaimg = $gyellow;
		}

		if ($usedval >= 0 && $usedval <= 50) {
			$quotaimg = $ggreen;
		}

		$text = "<span class='last'><span size=1></span></span>";
		$help = null;
		$alt = null;

		$maxval = Resource::privdisplay($varname, null, $maxval);

		if ($maxval === 'Unlimited') {
			// The real character, not "&#x221E;": $maxval_view is HTML-escaped below, which printed the entity text.
			$maxval_view = str_replace("Unlimited", "\u{221E}", $maxval);
		} else {
			if (strpos($varname, '_num') !== false) {
				$maxval_view = $maxval;
			} else {
				$maxval_view = number_format((int)$maxval, 0, '', ',');
			}
		}

		if (strpos($varname, 'domain_num') !== false) {
			if ($val) {
				$val_view = $val;
			} else {
				$val_view = '0';
			}
		} else {
			if ($val) {
				$val_view = number_format((int)$val, 2, '.', ',');
			} else {
				$val_view = '0.00';
			}
		}

		if (!$unit) { $unit = ''; }

		$val = Resource::privdisplay($varname, null, $val);

		// Escape resource chrome text before HTML/JS (security NNN7).
		$nameEsc = htmlspecialchars((string) $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$valEsc = htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$unitEsc = htmlspecialchars((string) $unit, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$realEsc = htmlspecialchars((string) $realval, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$maxEsc = htmlspecialchars((string) $maxval, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$valViewEsc = htmlspecialchars((string) $val_view, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$maxViewEsc = htmlspecialchars((string) $maxval_view, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		if ($type === "small") {
			$help = "<br /> <br /> <span style=color:blue>{$nameEsc} </span> uses {$valEsc} {$unitEsc} ({$realEsc}%) of {$maxEsc}";
			$alt = lx_strip_tags($help);
			$help = "<b> Message: </b>" . $help;
			$helpJs = self::jsString(' ' . (string) $help);
			$help = "onmouseover=\"changeContent('help',{$helpJs})\" onmouseout=\"changeContent('help','helparea')\"";
		} else {
			$text = "<span class=last> <span size=1>{$realEsc}%</span></span>";
		}

		// MR -- also need this process to fix title
		$alt = preg_replace("/_lxspan:([^:]*):([^:]*):/", "$2", $alt);

		$final_view = $valViewEsc . ($unitEsc !== '' ? " {$unitEsc}" : '') . " ({$realEsc}%) / {$maxViewEsc}";
?>

		<div <?= $help ?> style="float: left"><?= $final_view ?></div>
<?php
	}

	function form_header($title)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Escaped header title/imgs (security HHH2).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$skin = rtrim((string) $login->getSkinDir(), '/');
		$imgheadleft = $esc($skin . '/images/top_lt.gif');
		$imgheadright = $esc($skin . '/images/top_rt.gif');
		$imgheadbg = $esc($skin . '/images/top_bg.gif');
		$imgtopline = $esc($skin . '/images/top_line.gif');
		$titleEsc = $esc($title);

?>

		<table cellpadding=0 cellspacing=0 border=0 width=100%>
			<tr>
				<td width=60% valign=bottom>
					<table cellpadding=0 cellspacing=0 border=0 width=100%>
						<tr>
							<td width=100% height=2 background="<?= $imgtopline ?>"></td>
						</tr>
					</table>
				</td>
				<td align=right width=1%>
					<table cellpadding=0 cellspacing=0 border=0 width=100%>
						<tr>
							<td><img src="<?= $imgheadleft ?>" alt=""></td>
							<td nowrap width=100% background="<?= $imgheadbg ?>"><b><span style="color:#fff"><?= $titleEsc ?></span></b></td>
							<td><img src="<?= $imgheadright ?>" alt=""></td>
						</tr>
					</table>
				</td>
			</tr>
		</table>
<?php
	}

	function form_footer()
	{
?>

		<table cellpadding=0 cellspacing=0 border=0 width=100%>
			<tr>
				<td height=2 bgcolor="#ace"></td>
			</tr>
		</table>
<?php
	}

	function getgroupvarselect($_multivarname)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (isset($gbl->__group_mode) && $gbl->__group_mode) {
			return "
		<td>
			<select class=\"textbox\" name=\"$_multivarname\">
				<option value=\"nochange\"> Dont Change </option>
				<option value=\"change\"> Change </option>
			</select>\n
			<br />
		</td> ";
		} else {
			return null;
		}
	}

	function print_fancy_select($class, $src, $dst)
	{
		global $gbl, $login;

		$variablename = "frm_interface_template_c_{$class}_show_list";
		$ts_name1 = "ts_{$variablename}1";
		$ts_name2 = "ts_{$variablename}2";
		$variable_description = "";
		$dstname = "destination";

		$form = "fancy_select";

		$stylestring = "style='width: 300;' size=20";
		$iconpath = get_image_path();
		// Escaped fancy-select CSRF/labels (security MMM4).
		$fancyCsrf = htmlspecialchars((string) getCSRFToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$availEsc = htmlspecialchars((string) $login->getKeywordUc('available'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$selEsc = htmlspecialchars((string) $login->getKeywordUc('selected'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

		<form name="<?= $form ?>" action="/display.php" method="post" accept-charset="utf-8">
			<input type='hidden' name='frm_token' value='<?= $fancyCsrf ?>'>
			<table cellpadding='0' cellspacing='0'>
				<tr>
					<td></td>
					<td> <?= $variable_description ?> </td>
					<td>
						<table width='100%' cellspacing='0' cellpadding='0'>
							<tr align='center'>
								<td><b><?= $availEsc ?></b></td>
								<td></td>
								<td><b><?= $selEsc ?></b></td>
							</tr>
							<tr height='20' valign='middle'>
								<input type='hidden' id='frm_action' name='frm_action' value="update">
								<input type='hidden' id='frm_subaction' name='frm_subaction' value="update">
								<?= $this->html_variable_inherit("frm_o_o") ?>
								<input type='hidden' id="<?= trim($variablename) ?>" name="<?= trim($variablename) ?>" value="">
								<td class='col' width='100%' align='center' valign='middle'>
									<select class="textbox" <?= $stylestring ?> id="<?= $ts_name1 ?>" multiple name="<?= trim($srcname) ?>[]">
<?php
		foreach ($src as $k => $s) {
			if (csb($k, "__title")) {
				$desc = "----$k-----";
				$_t_image = null;
				$key = $k;
			} else {
				$key = base64_encode($s);
				$s = "j[class]=$class&$j[nname]=name&$s";
				$s = $this->getFullUrl($s, null);
				$ac_descr = $this->getActionDetails($s, null, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);
				$desc = $ac_descr[2];
				$_t_image = dirname($_t_image) . "/small/" . basename($_t_image);
			}
?>

<?php
			// Escaped option value/label/img (security HHH4).
			$keyEsc = htmlspecialchars((string) $key, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$descEsc = htmlspecialchars((string) $desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$imgEsc = ($_t_image !== null && $_t_image !== '')
				? htmlspecialchars((string) $_t_image, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
				: '';
			$bgStyle = $imgEsc !== ''
				? "vertical-align:middle;padding:0 0 0 25px; width:300px; height:20px; background:#edc url({$imgEsc}) no-repeat;"
				: 'vertical-align:middle;padding:0 0 0 25px; width:300px; height:20px;';
?>
										<option value="<?= $keyEsc ?>" style="<?= $bgStyle ?>"><?= $descEsc ?></option>
<?php
		}
?>

									</select>
								</td>
								<td class='col' width='15%' align='center'>
									<table align='center'>
										<tr>
<?php
		// Allow-listed multiselect ids (security EEE2).
		$msForm = preg_replace('/[^A-Za-z0-9_]/', '', (string) $form) ?: 'form';
		$msVar = preg_replace('/[^A-Za-z0-9_]/', '', trim((string) $variablename)) ?: 'var';
		$msTs1 = preg_replace('/[^A-Za-z0-9_]/', '', (string) $ts_name1) ?: 'ts1';
		$msTs2 = preg_replace('/[^A-Za-z0-9_]/', '', (string) $ts_name2) ?: 'ts2';
?>
											<td><INPUT TYPE='button' class='submitbutton' onClick="multiSelectPopulate('<?= $msForm ?>', '<?= $msVar ?>',  '<?= $msTs1 ?>', '<?= $msTs2 ?>')" VALUE="&nbsp;&#x00bb;&nbsp;"></td>
										</tr>
										<tr>
											<td><INPUT TYPE='button' class='submitbutton' onClick="multiSelectRemove('<?= $msForm ?>', '<?= $msVar ?>', '<?= $msTs2 ?>')" VALUE="&nbsp;&#x00ab;&nbsp;"></td>
										</tr>
									</table>
								</td>
								<td class='col' align='center' width='30%'>
<?php
		$msTs2Esc = htmlspecialchars((string) $ts_name2, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$msDstEsc = htmlspecialchars(trim((string) $dstname), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
									<select class="textbox" id="<?= $msTs2Esc ?>" <?= $stylestring ?> multiple name="<?= $msDstEsc ?>[]">
<?php

		foreach ($dst as $k => $d) {
			if (csb($d, "__title")) {
				$desc = $d;
				$_t_image = null;
			} else {
				$s = "j[class]=$class&$j[nname]=name&$d";
				$s = $this->getFullUrl($s, null);
				$ac_descr = $this->getActionDetails($s, null, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);
				$d = base64_encode($d);
				$_t_image = dirname($_t_image) . "/small/" . basename($_t_image);
				$desc = $ac_descr[2];
			}
			// Escaped option value/label/img (security HHH4).
			$dEsc = htmlspecialchars((string) $d, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$descEsc = htmlspecialchars((string) $desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$imgEsc = ($_t_image !== null && $_t_image !== '')
				? htmlspecialchars((string) $_t_image, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
				: '';
			$bgStyle = $imgEsc !== ''
				? "vertical-align:middle; padding:0 0 0 25px; width:300px; height:20px; background:#edc url({$imgEsc}) no-repeat;"
				: 'vertical-align:middle; padding:0 0 0 25px; width:300px; height:20px;';
?>
										<option value="<?= $dEsc ?>" style="<?= $bgStyle ?>"><?= $descEsc ?></option>
<?php
		}
?>

									</select>

									<script>
										createFormVariable('<?= $msForm ?>', '<?= $msVar ?>', '<?= $msTs2 ?>');
									</script>

								</td>
								<td>
<?php
		$msDstJs = preg_replace('/[^A-Za-z0-9_]/', '', trim((string) $dstname)) ?: 'dst';
?>
									<input type="button" class='submitbutton' value="&nbsp;&nbsp;Up&nbsp;&nbsp;" onclick="shiftOptionUp('<?= $msForm ?>', '<?= $msVar ?>', <?= $msDstJs ?>)"/><br/><br/>
									<input type="button" class='submitbutton' value="&nbsp;&nbsp;Down&nbsp;&nbsp;" onclick="shiftOptionDown('<?= $msForm ?>', '<?= $msVar ?>', <?= $msDstJs ?>)"/><br/><br/>
								</td>
							</tr>

						</table>
					</td>
				</tr>
				<tr>
					<td colspan=100 align=right><input type="submit" class="submitbutton" value="&nbsp;&nbsp;Update&nbsp;&nbsp;"></td>
				</tr>
			</table>
		</form>
<?php
	}

	static function fix_lt_gt($value)
	{
		$value = str_replace(array("<", ">"), array("&lt;", "&gt;"), kloxo_string($value));

		return $value;
	}

	function print_find($object)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (is_object($object) && (kloxo_skip_find_class($object->getClass())
			|| kloxo_skip_find_class($object->get__table())
			|| kloxo_skip_find_show_class($object->getClass())
			|| kloxo_skip_find_show_class($object->get__table()))) {
			return;
		}

		if ($sgbl->isBlackBackground()) {
			return;
		}

		$rows = 100;
		$cols = 240;
		$skindir = $login->getSkinDir();
		$value = $object->text_comment;
		$rclass = "frmtextarea";
		$variable = "frm_{$object->getClass()}_c_text_comment";

		$img_url = $this->get_expand_url();
?>

		<div class="div_note">
			<div class="div_note_title" style="background:#edc <?= $img_url ?>"><span style="font-weight:bold">&nbsp;Find</span></div>
			<div><input style="width: 100%; border:0; padding:2px;" type='text' name='find' onKeyUp="searchpage(this)"></div>
		</div>
		<br/>
<?php
	}

	function print_note($object)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$rows = 100;
		$cols = 240;
		$blackstyle = null;

		if ($sgbl->isBlackBackground()) {
			$blackstyle = "style='background:black;color:gray;border:1px solid gray;'";
?>

			<span style='color:gray'> note area </span>
<?php

			return;
		}

		$skindir = $login->getSkinDir();
		$value = $object->text_comment;
		$rclass = "frmtextarea";
		$url = $this->getFullUrl("a=updateform&sa=information");
		$variable = "frm_{$object->getClass()}_c_text_comment";
		// Escaped comments note link (security KKK3).
		$urlEsc = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$commentsEsc = htmlspecialchars((string) $login->getDescriptionUc('comments'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$editEsc = htmlspecialchars((string) $login->getDescriptionUc('edit'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

		<div class="div_note">
			<div class="div_note_title">
				<span style='font-weight:bold'>&nbsp;<?= $commentsEsc ?>&nbsp;[<a href="<?= $urlEsc ?>"><?= $editEsc ?></a>]
			</div>
		</div>
		<br/>
<?php
	}

	function print_multiselect($form, $variable, $rowuniqueid, $rowclass, $rowcount)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$_t_name = $this->getcgikey($variable->name);
		$this->checkForScript($this->$_t_name);
		$m_value = $this->$_t_name;
		$ts_name1 = "ts_{$variable->name}1";
		$ts_name2 = "ts_{$variable->name}2";
		$variable1 = $variable->variable1;
		$variable2 = $variable->variable2;

		$v2 = array();
		$prevvar = $gbl->getSessionV('__tmp_redirect_var');
		if (is_array($prevvar) && isset($prevvar[$variable->name])) {
			$raw = $prevvar[$variable->name];
			if (is_array($raw)) {
				$v2 = $raw;
			} elseif (is_string($raw) && $raw !== '') {
				$v2 = explode(',', $raw);
			}
		}
?>

<?php
		// Escaped field labels (security KKK2).
		$msDescEsc = htmlspecialchars((string) $variable->desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
		<?= $msDescEsc ?>

		<br />

		<table style="padding: 4px; border: 0;">
			<tr>
<?php
		// Escaped available/selected labels (security MMM4).
		$msAvailEsc = htmlspecialchars((string) $login->getKeywordUc('available'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$msSelEsc = htmlspecialchars((string) $login->getKeywordUc('selected'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
				<td><b><?= $msAvailEsc ?></b></td>
				<td colspan=1></td>
				<td><b><?= $msSelEsc ?></b></td>
				<td colspan=1></td>
			</tr>
			<tr>
				<td>
<?php
		// Escaped multiselect names/options (security HHH4).
		$msNameEsc = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$msV1Esc = htmlspecialchars((string) $variable1->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$msV2Esc = htmlspecialchars(trim((string) $variable2->name), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$msTs1Esc = htmlspecialchars((string) $ts_name1, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$msTs2Esc = htmlspecialchars((string) $ts_name2, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
					<input type='hidden' id="<?= $msNameEsc ?>" name="<?= $msNameEsc ?>" value="">
					<select class="textbox" id="<?= $msTs1Esc ?>" name="<?= $msV1Esc ?>[]" multiple size="5">
<?php
		foreach ($variable1->option as $k => $option) {
			$kEsc = htmlspecialchars((string) $k, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$optEsc = htmlspecialchars((string) $option, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

						<option value="<?= $kEsc ?>"><?= $optEsc ?></option>
<?php
		}
?>

					</select>
				</td>
				<td>
<?php
		// Allow-listed multiselect ids (security EEE2).
		$msForm = preg_replace('/[^A-Za-z0-9_]/', '', (string) $form) ?: 'form';
		$msVar = preg_replace('/[^A-Za-z0-9_]/', '', trim((string) $variable->name)) ?: 'var';
		$msTs1 = preg_replace('/[^A-Za-z0-9_]/', '', (string) $ts_name1) ?: 'ts1';
		$msTs2 = preg_replace('/[^A-Za-z0-9_]/', '', (string) $ts_name2) ?: 'ts2';
?>
					<INPUT TYPE="button" class="submitbutton" onClick="multiSelectPopulate('<?= $msForm ?>', '<?= $msVar ?>',  '<?= $msTs1 ?>', '<?= $msTs2 ?>')" VALUE="&nbsp;&#x00bb;&nbsp;">
					<INPUT TYPE="button" class="submitbutton" onClick="multiSelectRemove('<?= $msForm ?>', '<?= $msVar ?>', '<?= $msTs2 ?>')" VALUE="&nbsp;&#x00ab;&nbsp;">
				</td>
				<td>
					<select class="textbox" id="<?= $msTs2Esc ?>" name="<?= $msV2Esc ?>[]" multiple size="5">
<?php
		$v2count = 0;

		foreach ($v2 as $k => $option) {
			$v2count++;
			$optEsc = htmlspecialchars((string) $option, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

						<option value="<?= $optEsc ?>"><?= $optEsc ?></option>
<?php
		}

		if (!$v2count) {
			foreach ((array)$variable2->option as $k => $option) {
				$optEsc = htmlspecialchars((string) $option, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

						<option value="<?= $optEsc ?>"><?= $optEsc ?></option>
<?php
			}
		}
?>

					</select>

					<script>
						createFormVariable('<?= $msForm ?>', '<?= $msVar ?>', '<?= $msTs2 ?>');
					</script>

				</td>
				<td>
<?php
		$msV2Js = preg_replace('/[^A-Za-z0-9_]/', '', trim((string) $variable2->name)) ?: 'v2';
		$upLabel = htmlspecialchars((string) $login->getKeywordUc('up'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$downLabel = htmlspecialchars((string) $login->getKeywordUc('down'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
					<input type="button" name="upbutton" class="submitbutton" value="&nbsp;<?= $upLabel ?>&nbsp;" onclick="shiftOptionUp('<?= $msForm ?>', '<?= $msVar ?>', <?= $msV2Js ?>)"/>
					<input type="button" name="downbutton" class='submitbutton' value="&nbsp;<?= $downLabel ?>&nbsp;" onclick="shiftOptionDown('<?= $msForm ?>', '<?= $msVar ?>', <?= $msV2Js ?>)"/>

				</td>
			</tr>
		</table>
<?php
	}

	function print_checkboxwithtext($form, $variable, $rowuniqueid, $rowclass, $rowcount)
	{
		if ($variable->mode === "or") {
			$txtval = "true";
			$txtval1 = "false";
			$txtcn = "'textdisable'";
			$txtcn1 = "'textenable'";
			$ckclass = "ckbox1";
			$tdash1 = "-";
			$tdash2 = "";
		}

		$blockcount = "bdd";
		// Escaped field labels (security KKK2).
		$variable_description = htmlspecialchars((string) $variable->desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		if ($variable->mode === "depend") {
			$txtval = "false";
			$txtval1 = "true";
			$txtcn = "'textenable'";
			$txtcn1 = "'textdisable'";
			$ckclass = "ckbox2";
			$tdash1 = "";
			$tdash2 = "-";
		}

		if ($variable->checkbox->checked === "yes") {
			$tclass = "textdisable";
			$tdisabled = "disabled";
		} else {
			$tclass = "textenable";
			$tdisabled = "";
		}

		if ($variable->text->value != "" && $variable->text->value != "-") {
			$tval = $variable->text->value;
		} else {
			$tval = "";
		}

		if ($variable->checkbox->checked === "yes") {
			$checked = " CHECKED ";
		} else {
			$checked = " ";
		}
		// Escaped checkboxwithtext attrs/onclick (security JJJ2).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$tclassEsc = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $tclass) ?: 'textenable';
		$ckClassEsc = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $ckclass) ?: 'ckbox1';
		$textNameEsc = $esc($variable->text->name);
		$textValEsc = $esc($variable->text->value);
		$textHintEsc = $esc($variable->text->text ?? '');
		$cbDescEsc = $esc($variable->checkbox->desc ?? '');
		$cbNameEsc = $esc($variable->checkbox->name);
		$cbValEsc = $esc(trim((string) $variable->checkbox->value));
		$formJs = preg_replace('/[^A-Za-z0-9_]/', '', (string) $form) ?: 'form';
		$cbNameJs = preg_replace('/[^A-Za-z0-9_]/', '', (string) $variable->checkbox->name) ?: 'cb';
		$textNameJs = preg_replace('/[^A-Za-z0-9_]/', '', (string) $variable->text->name) ?: 'tx';
		$cbValJs = json_encode(trim((string) $variable->checkbox->value), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
		$textValJs = json_encode((string) $variable->text->value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
		// json_encode() wraps strings in raw double quotes; inside onclick="..." those closed the
		// attribute and cut the handler off (syntax error, Unlimited did nothing). Attribute-escape them.
		$cbValJs = htmlspecialchars($cbValJs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$textValJs = htmlspecialchars($textValJs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$descEsc = $esc($variable_description);
?>

		<?= $descEsc ?>

		<br/>
		<input class="<?= $tclassEsc ?>" <?= $tdisabled ?> type="text" name="<?= $textNameEsc ?>" value="<?= $textValEsc ?>" size="20">
		<span class="small"><?= $textHintEsc ?></span>
		<?= $cbDescEsc ?>
		<input class="<?= $ckClassEsc ?>" type="checkbox" name="<?= $cbNameEsc ?>" value="<?= $cbValEsc ?>" <?= $checked ?> onclick="checkBoxTextToggle('<?= $formJs ?>', '<?= $cbNameJs ?>', '<?= $textNameJs ?>', <?= $cbValJs ?>, <?= $textValJs ?>);">
<?php
	}

	function xml_print_page($full)
	{
		global $gbl, $sgbl, $ghtml, $login;

		$method = $sgbl->method;

		$frmvalidcount = -1;

		$skincolor = 'aaa';
		$skin_name = 'simplicity';
		try {
			if (is_object($login) && method_exists($login, 'getSkinColor')) {
				// Hex-only skin colour (security III5).
				$sc = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
				if ($sc !== '' && (strlen($sc) === 3 || strlen($sc) === 6 || strlen($sc) === 8)) {
					$skincolor = $sc;
				}
			}
		} catch (Throwable $e) {
		}
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && isset($sp->skin_name) && is_string($sp->skin_name) && $sp->skin_name !== '') {
					$skin_name = $sp->skin_name;
				}
			}
		} catch (Throwable $e) {
		}

		if ($skin_name === 'simplicity') {
			$wait = 'Wait';
			try {
				if (is_object($login) && method_exists($login, 'getKeywordUc')) {
					$kw = $login->getKeywordUc('wait');
					if (is_string($kw) && $kw !== '') {
						$wait = $kw;
					}
				}
			} catch (Throwable $e) {
			}
			// textContent + json_encode (security QQ3) — never interpolate into innerHTML.
			$waitJson = json_encode("\xc2\xa0" . (string) $wait . "\xc2\xa0", JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			if (!is_string($waitJson) || $waitJson === '') {
				$waitJson = '" Wait "';
			}
			$wait_text = "var __kloxoWait=document.getElementById('div_status');if(__kloxoWait){__kloxoWait.style.color='#fff';__kloxoWait.textContent={$waitJson};}";
		} else {
			$wait_text = "";
		}

		$backgroundcolor = '#fff';
		$bordertop = "#ddd";

		if ($sgbl->isBlackBackground()) {
			$skincolor = '333';
			$backgroundcolor = '#000';
			$bordertop = "#333";
		}

		$rowcount = -1;
		$rowclass = 1;
		$frmvalidcount++;
		$blockcount = "count";
		$width = "100%";

		$block = array_shift($full);
		if (!is_object($block)) {
			return;
		}

		// Escaped form open attrs (security KKK1).
		$formName = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($block->form ?? '')) ?: 'form';
		$formUrl = htmlspecialchars((string) ($block->url ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		if (preg_match('#^\s*(javascript|data|vbscript):#i', (string) ($block->url ?? ''))) {
			$formUrl = htmlspecialchars((string) ($_SERVER['PHP_SELF'] ?? '/display.php'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}
		$formEnc = '';
		$ft = trim((string) ($block->formtype ?? ''));
		if ($ft === 'enctype="multipart/form-data"' || stripos($ft, 'multipart/form-data') !== false) {
			$formEnc = 'enctype="multipart/form-data"';
		}
		$formTarget = '';
		$tgtRaw = trim((string) ($block->target ?? ''));
		$tgtLower = strtolower($tgtRaw);
		if (in_array($tgtLower, array('_blank', '_self', '_top'), true)
			|| preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $tgtRaw) === 1) {
			$formTarget = 'target="' . htmlspecialchars($tgtRaw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}
		$formBusy = !empty($block->nobusy) ? 'data-kloxo-nobusy="1"' : '';
		$csrfEsc = htmlspecialchars((string) getCSRFToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		// Single-quoted onsubmit so json_encode() double quotes in wait_text
		// do not end the attribute (security QQ3 follow-up / first-login forms).
		if ($gbl->__inside_ajax) {
			$js = $wait_text . 'return false;';
			$gbl->__ajax_form_name = $formName;
		} else {
			$js = $wait_text . "return check_for_needed_variables('{$formName}');";
?>

			<script>
				global_need_list = new Array();
				global_match_list = new Array();
				global_desc_list = new Array();
			</script>
<?php
		}
		$onsubmit = "onsubmit='" . htmlspecialchars($js, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'";

		// MR -- impossible enctype="" with 'get'; so force to 'post' to make sure
	//	if (strpos($block->formtype, "multipart/form-data") !== false) {
			$method = 'post';
	//	}
?>

			<div style="margin: 0 auto">
				<form name="<?= $formName ?>" id="<?= $formName ?>" action="<?= $formUrl ?>" <?= $formEnc ?> <?= $formTarget ?> <?= $formBusy ?> method="<?= $method ?>" <?= $onsubmit ?> accept-charset="utf-8">
				<input type='hidden' name='frm_token' value='<?= $csrfEsc ?>'>
<?php
	//	dprint($block->form);

		$full = array_flatten($full);
	//	dprintr($full);
	/*
		if ((strpos($block->form, "html_edit") !== false) || (strpos($block->form, "edit") !== false)) {
			if (strpos($block->form, "edit_mx") !== false) {
				$totalwidth = '600px';
			} else {
				$totalwidth = '900px';
			}
		} else {
			$totalwidth = '600px';
		}
	*/
		if (strpos($block->form, "html_edit") !== false) {
			$totalwidth = '900px';
		} else {
			$totalwidth = '600px';
		}

		if ($block->title) {
?>

					<div style="width: 400px; margin: 0 auto 10px auto; text-align:center; background-color:<?= $backgroundcolor ?>; border: 0; padding: 5px 0; border-top: 1px solid <?= $bordertop ?>;  border-bottom: 1px solid <?= $bordertop ?>">
						<span style='color: #333; font-weight:bold'><?= $block->title ?></span>
					</div>
<?php
		}

		$buttonexist = false;

		foreach ($full as $variable) {
			if (is_object($variable) && isset($variable->type) && $variable->type === 'button') {
				$buttonexist = true;
			}
		}

		if (!$buttonexist) {
			// MR -- make without button (like 'update home') not appear; so, disabled
		//	return;
		}


		$total = count($full);

		$count = 0;

?>

					<div align="center" style="background-color:<?= $backgroundcolor ?>; width:100%">
						<div align=left style="width:<?= $totalwidth ?>; border: 1px solid #<?= $skincolor ?>;">
<?php
		foreach ($full as $variable) {
			if (!is_object($variable) || !isset($variable->type)) {
				continue;
			}
			if ($variable->type == "subtitle") {
				// Escaped field labels (security KKK2).
				$subDescEsc = htmlspecialchars((string) $variable->desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

						</div>
						<div style='padding: 10px'><span style='font-weight:bold'><?= $subDescEsc ?></span></div>
						<div align=left style='display:hidden; width:<?= $totalwidth ?>; border: 1px solid #<?= $skincolor ?>'>
<?php
				$count = 0;

				continue;
			}

			if ($variable->type === 'hidden') {
				// Escaped hidden attrs (security III1).
				$hidName = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$hidVal = htmlspecialchars((string) $variable->value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

						<input type="hidden" id="<?= $hidName ?>" name="<?= $hidName ?>" value="<?= $hidVal ?>">
<?php

				continue;
			}

			if (isset($variable->need) && $variable->need === 'yes') {
				if ($gbl->__inside_ajax) {
					if (!isset($gbl->__ajax_need_var)) {
						$gbl->__ajax_need_var = array();
					}

					$gbl->__ajax_need_var[$variable->name] = $variable->desc;
				} else {
					// JSON keys/values for need list (security JJJ4).
					$needKey = json_encode((string) $variable->name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
					$needVal = json_encode((string) $variable->desc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
?>

						<script>
							global_need_list[<?= $needKey ?>] = <?= $needVal ?>;
						</script>
<?php
				}

			}

			if (isset($variable->match)) {
				if ($gbl->__inside_ajax) {
					if (!isset($gbl->__ajax_match_var)) {
						$gbl->__ajax_match_var = array();
					}

					if (!isset($gbl->__ajax_desc_var)) {
						$gbl->__ajax_desc_var = array();
					}

					$gbl->__ajax_match_var[$variable->name] = $variable->match;
					$gbl->__ajax_desc_var[$variable->name] = $variable->desc;
					$gbl->__ajax_desc_var[$variable->match] = $variable->matchdesc;
				} else {
					// JSON keys/values for match/desc lists (security JJJ4).
					$je = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
					$mName = json_encode((string) $variable->name, $je);
					$mMatch = json_encode((string) $variable->match, $je);
					$mDesc = json_encode((string) $variable->desc, $je);
					$mMatchDesc = json_encode((string) $variable->matchdesc, $je);
?>

						<script>
							global_match_list[<?= $mName ?>] = <?= $mMatch ?>;
							global_desc_list[<?= $mName ?>] = <?= $mDesc ?>;
							global_desc_list[<?= $mMatch ?>] = <?= $mMatchDesc ?>;
						</script>
<?php
				}
			}

			$this->print_variable($block, $variable, $count);
			$count++;
		}
?>

						</div>
					</div>
				</form>
			</div>
			<br/>
<?php
	}

	function print_modify($form, $variable, $rowuniqueid, $rowclass, $rowcount)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$icondir = get_image_path();

		$prevvar = (is_object($gbl) && method_exists($gbl, 'getSessionV'))
			? $gbl->getSessionV('__tmp_redirect_var') : null;

		$myneedstring = null;

		if (isset($variable->need) && $variable->need === "yes") {
			$myneedstring = "<span style='color:red'><sup>*</sup></span>";
		}

		// Escaped field labels (security KKK2).
		$variable_description = htmlspecialchars((string) $variable->desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$blackstyle = null;

		if ($sgbl->isBlackBackground()) {
			$variable_description = "<span style='color:#999'> $variable_description </span> ";
			$blackstyle = "style='background:black;color:gray;border:1px solid gray;'";
		}

		if ($variable->type === 'fileselect') {
			$fvalue = trim($variable->fvalue);
			$url = $this->getFullUrl("a=selectshow&l[class]=ffile&l[nname]=$fvalue");
			$url .= "&frm_selectshowbase=$fvalue";
		}

		$m_value = "";
		$realname = trim($variable->name);
		$realname = substr($realname, strlen('frm_'));

		// Don't Create extra variables 'pre-$var' and 'post-$var' if there are extra texts.

		if ($variable->value != "") {
			// Object/DB display values are not user script input — do not run
			// checkForScript here (it rejects legitimate quotes and forced
			// a pre-escape that showed &#039; in the UI).
			$m_value = $variable->value;
		} else {
			if (trim($variable->texttype) != "password") {
				$m_value = null;
				$index = trim($variable->name);

				if (isset($prevvar[$index])) {
					$this->checkForScript($prevvar[$index]);
					$m_value = $prevvar[$index];
				}
			}
		}

		if (trim($variable->text) != "") {
			$tbsize = 18;
		} else {
			$tbsize = 30;
		}

		if (trim($variable->texttype) == "") {
			$texttype = "text";
		} else {
			$texttype = $variable->texttype;
		}

		// Escaped textbox attrs (security HHH1).
		$nameEsc = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$classToken = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $variable->name) ?: 'textbox';
		$typeAllow = array('text', 'password', 'hidden', 'email', 'number', 'url', 'search', 'tel');
		$texttype = in_array(strtolower((string) $texttype), $typeAllow, true) ? strtolower((string) $texttype) : 'text';
		$valEsc = htmlspecialchars((string) $m_value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$preEsc = htmlspecialchars((string) ($variable->pretext ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$postEsc = htmlspecialchars((string) ($variable->posttext ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

?>

		<?= $variable_description ?> <?= $myneedstring ?>

		<br/>
		<?= $preEsc ?>
		<input class="<?= $classToken ?> textbox" type="<?= $texttype ?>" style="width: 45%; border: 1px solid #aaa; margin: 2px 0 2px 0; padding: 2px 0 2px 0" name="<?= $nameEsc ?>" value="<?= $valEsc ?>"> <?= $postEsc ?>
<?php

		if ($variable->type === 'fileselect') {
			/*--- issue #609 - "'<?=$url?>';);"><img" to "'<?=$url?>');"><img;" ---*/
			// Allow-listed form/field + escaped url/src (security EEE4).
			$fsForm = preg_replace('/[^A-Za-z0-9_]/', '', trim((string) $form)) ?: 'form';
			$fsField = preg_replace('/[^A-Za-z0-9_]/', '', trim((string) $variable->name)) ?: 'field';
			$fsUrl = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$fsIcon = htmlspecialchars(rtrim((string) $icondir, '/') . '/ffile_ttype_v_directory.gif', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

			<a href="javascript:void(0);" onclick="selectFolder(<?= $fsForm ?>.<?= $fsField ?>, '', '<?= $fsUrl ?>');"><img width="15" height="15" src="<?= $fsIcon ?>" border="0" alt="Select Folder" align="absmiddle"></a>
<?php
		}

		if (isset($variable->confirm_password) && $variable->confirm_password) {
			$divpop_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "divpop.js"));

			$this->print_jscript_source($divpop_path);
?>

<?php
			// Escaped password modal keywords (security LLL3).
			$pwBoxEsc = htmlspecialchars((string) $login->getKeywordUc('password_box'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$pwEscEsc = htmlspecialchars((string) $login->getKeywordUc('press_esc_to_close'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
			<div id="showimage" class="kloxo-modal kloxo-password-box" style="visibility: hidden; display: none;">
				<div style="background-color: #48c; border: 1px solid #ddd;">
					<div class="kloxo-modal-bar" style="background-color:#48c; border-bottom:1px solid #ddd; color:#fff;" onmousedown="kloxoPopupDrag(event, 'showimage')">
						<div class="kloxo-modal-title"><span style="color:#fff"><?= $pwBoxEsc ?></span><span class="kloxo-pw-esc"><?= $pwEscEsc ?></span></div>
						<a class="kloxo-modal-close" href="javascript:void(0)" onclick="password_hidebox('showimage'); return false;" title="Close"><span style="color:#fff; padding:2px">&#215;</span></a>
					</div>
					<div style="background-color: #fed; padding: 10px">
						<div id="password_container"></div>
					</div>
				</div>
			</div>
<?php
			$gpForm = preg_replace('/[^A-Za-z0-9_]/', '', (string) $form) ?: 'form';
			$gpVar = preg_replace('/[^A-Za-z0-9_]/', '', (string) $variable->name) ?: 'field';
?>
			<input style="margin: 2px; border: 1px solid #aaa; background-color: #eee;" class="textbox kloxo-genpass" type=button value="Generate Password" onclick="generatePass('<?= $gpForm ?>', '<?= $gpVar ?>');" width="10">
<?php
		}

		$postvar = $variable->postvar;

		if ($postvar) {
?>

<?php
			// Escaped postvar select (security HHH4).
			$pvNameEsc = htmlspecialchars((string) $postvar->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
			<select style="width: 45%; margin: 2px" name="<?= $pvNameEsc ?>" value="">
<?php
				foreach ($postvar->option as $vv) {
					$vvEsc = htmlspecialchars((string) $vv, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

				<option value="<?= $vvEsc ?>"><?= $vvEsc ?></option>
<?php
				}
?>

			</select>
<?php
		}
	}

	function print_radio($form, $variable, $list, $rowuniqueid, $rowclass, $rowcount)
	{
		// Escaped radio name/value/label (security NNN9).
		$varEsc = htmlspecialchars((string) $variable, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<?php
		foreach ((array) $list as $k => $l) {
			$kEsc = htmlspecialchars((string) $k, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$lEsc = htmlspecialchars((string) $l, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

			<input type="radio" name="radio_<?= $varEsc ?>" value="<?= $kEsc ?>"> <?= $lEsc ?> <br/>
<?php
		}
?>

		<input type="radio" name="radio_<?= $varEsc ?>" value="__provide__"> Provide
		<input type="textbox" name="<?= $varEsc ?>" value="">

<?php
	}

	function print_variable($block, $variable, $count)
	{
		global $gbl, $sgbl, $login, $ghtml;

		static $rowclass, $rowcount;

		if ($gbl->__inside_ajax && $variable->type === 'button') {
			if (strtolower($variable->value) === 'updateall') {
				$gbl->__ajax_allbutton = true;
			}

			return;
		}

		// Hex-only skin colour (security III5).
		$skincolor = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
		if ($skincolor === '' || (strlen($skincolor) !== 3 && strlen($skincolor) !== 6 && strlen($skincolor) !== 8)) {
			$skincolor = 'aaa';
		}

		$skindir = $login->getSkinDir();

		$imgheadleft = "{$skindir}/images/top_lt.gif";
		$imgheadright = "{$skindir}/images/top_rt.gif";
		$imgheadleft = "{$skindir}/images/top_lt.gif";
		$imgtablerowhead = "{$skindir}/images/tablerow_head.gif";
		$imgheadbg = "{$skindir}/images/top_bg.gif";
		$imgtopline = "{$skindir}/images/top_line.gif";
		$imgsubtitle1 = "{$skindir}/images/subtitle1.gif";
		$imgsubtitle2 = "{$skindir}/images/subtitle2.gif";
		$imgsubtitle3 = "{$skindir}/images/subtitle3.gif";
		$imgpointer = get_general_image_path("/button/pointer.gif");
		$imgblank = get_general_image_path("/button/blank.gif");

		$prevvar = $gbl->getSessionV('__tmp_redirect_var');

		$_error_list = array();

		if (isset($gbl->frm_ev_list)) {
			$_error_list = explode(",", $gbl->frm_ev_list);
		}

		$myneedstring = null;

		if ($variable->need === "yes") {
			$myneedstring = "<span style='color:red'><sup>*</sup></span>";
		}

		// Escaped field labels (security KKK2).
		$variable_description = htmlspecialchars((string) $variable->desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		$vname = $variable->name;

		if (csa($vname, "_aaa_")) {
			$vname = strtil($vname, "_aaa_");
		}

		$blackstyle = null;
		$filteropacitystringspan = null;
		$filteropacitystringspanend = null;
		$filteropacitystring = null;

		if ($sgbl->isBlackBackground()) {
			$variable_description = "<span style='color:#999'> $variable_description </span> ";
			$blackstyle = "style='background:black;color:gray;border:1px solid gray;'";
			$filteropacitystringspanend = "</span>";
			$filteropacitystringspan = "<span style='background:black'> ";
			$filteropacitystring = "style='background:black;color:#999;FILTER:progid;-moz-opacity:0.5'";
		}

		if (preg_match("/frm_.*_c_/", $vname)) {
			$vname = preg_replace("/frm_.*_c_/i", "", $vname);
		}

		if ($vname && array_search_bool($vname, $_error_list)) {
			$divstyle = 'background-color:#fffff8';
		} else {
			$borb = null;

			if ($count) {
				$borb = "border-top:1px solid #ddd;";

				if ($sgbl->isBlackBackground()) {
					$borb = "border-top:1px solid #333;";
				}
			}

			if ($rowclass) {
				$divstyle = "$borb background-color:#f8f8ff";
			} else {
				$divstyle = "$borb background-color:#f8fff8";
			}

			if ($sgbl->isBlackBackground()) {
				$divstyle = "$borb background-color:#000";
			}

			if ($variable->type === 'button') {
				if ($sgbl->isBlackBackground()) {
					$divstyle = "text-align:right;";
				} else {
					$divstyle = "text-align:right;$borb background:#eee";
				}
			}

			$rowclass = $rowclass ? 0 : 1;
		}

		$rowuniqueid = "id$vname";
		$rowcount++;

		if ($variable->type === 'htmltextarea') {
			$padding = '0';
		} else {
			$padding = '10px';
		}

?>

		<div align="left" style="padding:<?= $padding ?>; <?= $divstyle ?>; display:block">
<?php

		$variable_description = ucwords($variable_description);

		switch ($variable->type) {
			case "checkbox":
				$m_value = null;

				if (isset($prevvar[trim($variable->name)])) {
					$this->checkForScript($prevvar[trim($variable->name)]);
					$m_value = $prevvar[trim($variable->name)];
				}

				$checkedvalue = trim($variable->checked);
				$checkv = null;

				if ($checkedvalue === "yes") {
					$checkv = " CHECKED ";
				} else {
					if ($checkedvalue === 'disabled') {
						$checkv = " DISABLED";
					}
				}
?>

					<?= $filteropacitystringspan ?>

<?php
				// Escaped checkbox attrs (security III2).
				$cbName = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$cbVal = htmlspecialchars((string) $variable->value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
					<label class="kloxo-switch-row"><input class="kloxo-switch" role="switch" style="border: 1px solid #aaa;" <?= $filteropacitystring ?> <?= $blackstyle ?> type=checkbox name="<?= $cbName ?>" <?= $checkv ?> value="<?= $cbVal ?>">
					<span class="kloxo-switch-text"><?= $variable_description ?></span></label> <?= $filteropacitystringspanend ?>
<?php

				break;
			case "select":
				$m_value = null;

				if (isset($prevvar[trim($variable->name)])) {
					$this->checkForScript($prevvar[trim($variable->name)]);
					$m_value = $prevvar[trim($variable->name)];
				}

				// Escaped select name/options (security III3).
				$vEsc = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
					<?= $variable_description ?>

					<br/>
					<?= $filteropacitystringspan ?>

					<select style="border: 1px solid #aaa; margin: 2px" <?= $filteropacitystring ?> class="textbox" name="<?= $vEsc ?>">
<?php
				foreach ($variable->option as $k => $option) {
					$issel = false;

					if (csb($k, "__v_selected_")) {
						$k = strfrom($k, "__v_selected_");
						$issel = true;
					}

					$sel = '';

					if ($issel && !$m_value) {
						$sel = 'SELECTED';
					}

					if ($k === $m_value) {
						$sel = 'SELECTED';
					}

					$kEsc = htmlspecialchars((string) $k, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$optEsc = htmlspecialchars((string) $option, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

						<option <?= $sel ?> value="<?= $kEsc ?>"><?= $optEsc ?></option>
<?php
				}
?>

					</select> <?= $filteropacitystringspanend ?>
<?php

				break;
			case "multiselect":
				$this->print_multiselect($block->form, $variable, $rowuniqueid, $rowclass, $rowcount);

				break;
			case "checkboxwithtext":
				$this->print_checkboxwithtext($block->form, $variable, $rowuniqueid, $rowclass, $rowcount);

				break;
			default:
			case "nomodify" :
				$value = $variable->value;
				$value = self::fix_lt_gt($value);

				// Fields named *_nolink_f show an address as text (the Recovery Console URL must be readable).
				if (strpos((string) $variable->name, '_nolink_f') !== false) {
					$value = htmlspecialchars(html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				} else {
			//	if ($sgbl->isLxlabsClient()) {
					// Escaped https auto-link (security CCC1).
					$clickHere = htmlspecialchars((string) $login->getKeywordUc('click_here'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$value = preg_replace_callback(
						'+(https://[^ \n]*)+',
						static function (array $m) use ($clickHere): string {
							$url = (string) $m[1];
							if (!preg_match('#^https://[A-Za-z0-9._~:/?#\\[\\]@!$&\'()*+,;=%-]+$#', $url)) {
								return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
							}
							$href = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

							return '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" '
								. 'style="text-decoration:underline"> ' . $clickHere . ' </a>';
						},
						(string) $value
					);
			//	}
				}

				if ($value !== "") {
					$value = str_replace("\n", "\n<br />", trim($value, "\n"));
				} else {
					$value = "&nbsp;";
				}

				$ttname = $variable->name;

				// Don't ever make this hidden. It is absolutely not necessary. The value is available directly itself.
?>

					<?= $variable_description ?>
					<div style='border: 1px solid #aaa; background-color: #dfe; padding: 2px'><?= $value ?></div>

<?php
				break;
			case "warning" :
				$value = $variable->value;
				$value = self::fix_lt_gt($value);

			//	if ($sgbl->isLxlabsClient()) {
					// Escaped https auto-link (security CCC1).
					$clickHere = htmlspecialchars((string) $login->getKeywordUc('click_here'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$value = preg_replace_callback(
						'+(https://[^ \n]*)+',
						static function (array $m) use ($clickHere): string {
							$url = (string) $m[1];
							if (!preg_match('#^https://[A-Za-z0-9._~:/?#\\[\\]@!$&\'()*+,;=%-]+$#', $url)) {
								return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
							}
							$href = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

							return '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" '
								. 'style="text-decoration:underline"> ' . $clickHere . ' </a>';
						},
						(string) $value
					);
			//	}

				if ($value !== "") {
					$value = str_replace("\n", "\n<br />", trim($value, "\n"));
				} else {
					$value = "&nbsp;";
				}

				$ttname = $variable->name;

				// Don't ever make this hidden. It is absolutely not necessary. The value is available directly itself.
?>

					<span style="color:#f22;font-weight:bold"><?= $variable_description ?></span>
					<div style='border: 1px solid #ccc; background-color: #fdd; padding: 2px'><?= $value ?></div>

<?php
				break;
			case "image" :
				// Escaped image attrs (security JJJ3).
				$width = trim((string) $variable->width);
				$height = trim((string) $variable->height);
				$width = preg_match('/^[0-9]{1,4}%?$/', $width) ? $width : '100';
				$height = preg_match('/^[0-9]{1,4}%?$/', $height) ? $height : '100';
				$imgSrc = htmlspecialchars((string) $variable->value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				if (preg_match('#^\s*(javascript|data|vbscript):#i', (string) $variable->value)) {
					$imgSrc = '';
				}
				$imgDesc = htmlspecialchars((string) $variable_description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

					<?= $imgDesc ?> <br/>
					<img src="<?= $imgSrc ?>" width="<?= $width ?>" height="<?= $height ?>" alt="">
<?php

				break;
			case "fileselect":
			case "modify":
				$this->print_modify($block->form, $variable, $rowuniqueid, $rowclass, $rowcount);

				break;
			case "file":
				if ($block->form === 'upload_') {
// MR -- 'progress bar' taken from https://www.script-tutorials.com/pure-html5-file-upload/ and then modified
?>

<style>
/* * { margin:0; padding:0; } */
#progress_speed {
	float:left;
	width:100px;
}
#progress_remaining,#progress_percent {
	float:left;
	width:80px;
}
#transfered {
	float:right;
	text-align:right;
}
.clear_both {
	clear:both;
}
#progress_info {
	font-size:10pt;
	width:450px;
}
#progress_data {
	width:400px;
}
#progress_error2,#progress_abort,#progress_warnsize {
	color:#aaa;
	display:none;
	font-size:10pt;
	font-style:italic;
	margin-top:10px;
}
#progress {
	//border:1px solid #ccc;
	display:none;
	//float:left;
	height:18px;
	text-align: center;
	color: #fd0;

	background: -moz-linear-gradient(#66cc00, #4b9500);
	background: -ms-linear-gradient(#66cc00, #4b9500);
	background: -webkit-gradient(linear, left top, left bottom, color-stop(0%, #66cc00), color-stop(100%, #4b9500));
	background: -webkit-linear-gradient(#66cc00, #4b9500);
	background: -o-linear-gradient(#66cc00, #4b9500);
	filter: progid:DXImageTransform.Microsoft.gradient(startColorstr='#66cc00', endColorstr='#4b9500');
	-ms-filter: "progid:DXImageTransform.Microsoft.gradient(startColorstr='#66cc00', endColorstr='#4b9500')";
	background: linear-gradient(#66cc00, #4b9500);
}
#progress_base {
	width:400px;
	height:18px;
	background:#abc;
	float:left;
}
</style>
<script>
// common variables
var iBytesUploaded = 0;
var iBytesTotal = 0;
var iPreviousBytesLoaded = 0;
	// 5120 MiB: matches panel PHP upload_max_filesize and Hiawatha MaxUploadSize
	// (requires install-hiawatha 12.4-large-upload patch).
	var iMaxFilesize = 5368709120;
	var oTimer = 0;
	var sResultFileSize = '';
<?php
	global $g_language_mes;
	$__upload_toast_too_large = 'File over 5 GB. Use scp/SFTP into __backup or Upload (ftp), then Restore From File.';
	$__upload_toast_failed = 'Upload failed. For large or Kloxo-MR backups: scp into __backup, then Restore From File.';
	$__upload_toast_saving = 'Transfer finished; server is still saving into __backup. Keep this tab open — do not refresh until File Manager opens.';
	if (isset($g_language_mes) && is_object($g_language_mes)
		&& isset($g_language_mes->__emessage) && is_array($g_language_mes->__emessage)) {
		if (!empty($g_language_mes->__emessage['upload_file_too_large'])) {
			$__upload_toast_too_large = (string) $g_language_mes->__emessage['upload_file_too_large'];
		}
		if (!empty($g_language_mes->__emessage['upload_failed_use_scp'])) {
			$__upload_toast_failed = (string) $g_language_mes->__emessage['upload_failed_use_scp'];
		}
		if (!empty($g_language_mes->__emessage['upload_saving_refresh'])) {
			$__upload_toast_saving = (string) $g_language_mes->__emessage['upload_saving_refresh'];
		}
	}
	$__upload_toast_too_large = preg_replace('/\s+/', ' ', strip_tags($__upload_toast_too_large)) ?? $__upload_toast_too_large;
	$__upload_toast_failed = preg_replace('/\s+/', ' ', strip_tags($__upload_toast_failed)) ?? $__upload_toast_failed;
	$__upload_toast_saving = preg_replace('/\s+/', ' ', strip_tags($__upload_toast_saving)) ?? $__upload_toast_saving;
?>
	var uploadToastTooLarge = <?= json_encode($__upload_toast_too_large, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
	var uploadToastFailedScp = <?= json_encode($__upload_toast_failed, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
	var uploadToastSavingRefresh = <?= json_encode($__upload_toast_saving, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;

function uploadShowToast(msg, kind) {
	if (typeof msg !== 'string' || msg === '') {
		return;
	}
	if (window.KloxoToast && typeof window.KloxoToast.show === 'function') {
		window.KloxoToast.show(msg, kind || 'warning', 20000);
	}
}

function secondsToTime(secs) { // we will use this function to convert seconds in normal time format
	var hr = Math.floor(secs / 3600);
	var min = Math.floor((secs - (hr * 3600))/60);
	var sec = Math.floor(secs - (hr * 3600) -  (min * 60));

	if (hr < 10) {hr = "0" + hr; }
	if (min < 10) {min = "0" + min;}
	if (sec < 10) {sec = "0" + sec;}
	if (hr) {hr = "00";}
	return hr + ':' + min + ':' + sec;
}

function bytesToSize(bytes) {
	var sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
	if (!bytes || bytes <= 0) return 'n/a';
	var i = Math.min(sizes.length - 1, parseInt(Math.floor(Math.log(bytes) / Math.log(1024)), 10));
	if (isNaN(i) || i < 0) i = 0;
	return (bytes / Math.pow(1024, i)).toFixed(1) + ' ' + sizes[i];
}

function uploadFileTooLarge(inputEl) {
	var el = inputEl;
	if (!el || !el.files || !el.files[0]) {
		var byId = document.querySelector('input.filebox[type=file]');
		el = byId || el;
	}
	if (!el || !el.files || !el.files[0]) {
		return false;
	}
	return el.files[0].size > iMaxFilesize;
}

function uploadShowSizeWarning(show) {
	var w = document.getElementById('progress_warnsize');
	if (w) {
		w.style.display = show ? 'block' : 'none';
	}
}

function fileSelected(e) {

	// hide different warnings
	document.getElementById('progress_error2').style.display = 'none';
	document.getElementById('progress_abort').style.display = 'none';
	uploadShowSizeWarning(false);

	document.getElementById('progress').style.width = '0';
	// textContent for progress labels (security UU3).
	document.getElementById('progress').textContent = '';
	document.getElementById('progress_percent').textContent = '0%';
	document.getElementById('progress_speed').textContent = '0 KB/s';
	document.getElementById('progress_remaining').textContent = '00:00:00';
	document.getElementById('transfered').textContent = '0 KB / 0 KB';

	// get selected file element
	var oFile = document.getElementById(e.id).files[0];
	if (!oFile) {
		return;
	}

	// little test for filesize
	if (oFile.size > iMaxFilesize) {
		uploadShowSizeWarning(true);
		uploadShowToast(uploadToastTooLarge, 'warning');
		return;
	}

	if (typeof FileReader === "undefined") {
		document.getElementById('progress_error2').style.display = 'block';
		document.getElementById('progress_error2').textContent = 'Upload progress bar not work';
	} else {
		// prepare HTML5 FileReader
		var oReader = new FileReader();
		// read selected file as DataURL
		oReader.readAsDataURL(oFile);
	}
}

<?php
	$__upload_redir_q = array();
	parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $__upload_redir_q);
	if (!is_array($__upload_redir_q)) {
		$__upload_redir_q = array();
	}
	$__upload_redir_q['frm_action'] = 'show';
	unset($__upload_redir_q['frm_subaction'], $__upload_redir_q['a'], $__upload_redir_q['sa'],
		$__upload_redir_q['frm_smessage'], $__upload_redir_q['frm_emessage']);
	$__upload_redir_q['frm_smessage'] = 'file_uploaded';
	$__upload_redir_qs = http_build_query($__upload_redir_q);
	$__upload_is_backup = false;
	$__upload_backup_account = '';
	$__upload_lxbackup_nname = '';
	if (!empty($_REQUEST['frm_o_o']) && is_array($_REQUEST['frm_o_o'])) {
		foreach ($_REQUEST['frm_o_o'] as $__seg) {
			if (!is_array($__seg)) {
				continue;
			}
			$__cls = isset($__seg['class']) ? strtolower((string) $__seg['class']) : '';
			$__nn = isset($__seg['nname']) ? (string) $__seg['nname'] : '';
			if ($__cls === 'client' && $__nn !== ''
				&& preg_match('/^[A-Za-z0-9._-]{1,64}$/', $__nn) === 1) {
				$__upload_backup_account = $__nn;
			}
			if ($__cls === 'lxbackup') {
				$__upload_is_backup = true;
				if ($__nn !== '' && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $__nn) === 1) {
					$__upload_lxbackup_nname = $__nn;
				}
			}
			if ($__cls === 'ffile') {
				$__upload_is_backup = $__upload_is_backup
					|| str_contains((string) ($_SERVER['QUERY_STRING'] ?? ''), 'lxbackup');
			}
		}
	}
	if (!$__upload_is_backup && !empty($_SERVER['QUERY_STRING'])
		&& str_contains((string) $_SERVER['QUERY_STRING'], 'lxbackup')) {
		$__upload_is_backup = true;
	}
	// lxbackup nname is "client-admin" — File Manager uses client/<admin>/__backup.
	if ($__upload_is_backup && $__upload_backup_account === '' && $__upload_lxbackup_nname !== '') {
		if (!class_exists('KloxoBackup', false)) {
			$__kb = dirname(__DIR__) . '/lib/php/kloxo_backup.php';
			if (is_file($__kb)) {
				include_once $__kb;
			}
		}
		$__upload_backup_account = class_exists('KloxoBackup', false)
			? KloxoBackup::clientAccountName($__upload_lxbackup_nname)
			: $__upload_lxbackup_nname;
	}
	if ($__upload_is_backup && $__upload_backup_account === '') {
		global $login, $gbl;
		if (is_object($gbl) && isset($gbl->__c_object) && is_object($gbl->__c_object)) {
			$__walk = $gbl->__c_object;
			for ($__i = 0; $__i < 6 && is_object($__walk); $__i++) {
				if (isset($__walk->nname) && is_string($__walk->nname)
					&& method_exists($__walk, 'get__table')
					&& (string) $__walk->get__table() === 'client'
					&& preg_match('/^[A-Za-z0-9._-]{1,64}$/', $__walk->nname) === 1) {
					$__upload_backup_account = (string) $__walk->nname;
					break;
				}
				if (isset($__walk->__parent_o) && is_object($__walk->__parent_o)) {
					$__walk = $__walk->__parent_o;
					continue;
				}
				if (method_exists($__walk, 'getParentO')) {
					try {
						$__walk = $__walk->getParentO();
					} catch (Throwable $e) {
						break;
					}
					continue;
				}
				break;
			}
		}
		if ($__upload_backup_account === '' && is_object($login) && isset($login->nname)) {
			$__upload_backup_account = (string) $login->nname;
		}
	}
	if ($__upload_is_backup && $__upload_backup_account !== '') {
		if (!class_exists('KloxoBackup', false)) {
			$__kb2 = dirname(__DIR__) . '/lib/php/kloxo_backup.php';
			if (is_file($__kb2)) {
				include_once $__kb2;
			}
		}
		if (class_exists('KloxoBackup', false)) {
			$__upload_backup_account = KloxoBackup::clientAccountName($__upload_backup_account);
		}
	}
	$__upload_csrf = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
?>
var uploadRedirectUrl = <?= json_encode('/display.php?' . $__upload_redir_qs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>; // security CCC3
var uploadRedirectTimer = 0;
var uploadDidRedirect = false;
var uploadPollTimer = 0;
var uploadIsBackup = <?= $__upload_is_backup ? 'true' : 'false' ?>;
var uploadBackupAccount = <?= json_encode($__upload_backup_account, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
var uploadCsrfToken = <?= json_encode($__upload_csrf, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
var uploadExpectName = '';
var uploadExpectBytes = 0;
var uploadXhrDone = false;
var uploadFailTimer = 0;

function uploadRedirectFromForm(form) {
	if (!form || !form.elements) {
		return uploadRedirectUrl;
	}
	var parts = ['frm_action=show', 'frm_smessage=' + encodeURIComponent('file_uploaded')];
	var i, el, name;
	for (i = 0; i < form.elements.length; i++) {
		el = form.elements[i];
		name = el && el.name ? String(el.name) : '';
		if (name.indexOf('frm_o_o[') === 0 && el.value != null && String(el.value) !== '') {
			parts.push(encodeURIComponent(name) + '=' + encodeURIComponent(String(el.value)));
		}
	}
	return '/display.php?' + parts.join('&');
}

function uploadEnsureToast(url) {
	if (typeof url !== 'string' || url === '') {
		return uploadRedirectUrl;
	}
	if (url.indexOf('frm_smessage=') !== -1 || url.indexOf('frm_emessage=') !== -1) {
		return url;
	}
	return url + (url.indexOf('?') === -1 ? '?' : '&') + 'frm_smessage=' + encodeURIComponent('file_uploaded');
}

function uploadUrlFromResponse(text, xhr) {
	if (xhr && xhr.getResponseHeader) {
		try {
			var hdr = xhr.getResponseHeader('X-Kloxo-Redirect');
			if (hdr && typeof hdr === 'string' && hdr !== '') {
				return hdr.replace(/&amp;/g, '&');
			}
		} catch (eHdr) {
			// ignore
		}
	}
	if (typeof text !== 'string' || text === '') {
		return '';
	}
	var jm = text.match(/id=["']kloxo-redirect-json["'][^>]*>\s*(\{[^<]*\}|"[^"]+")\s*</i);
	if (jm && jm[1]) {
		try {
			var parsed = JSON.parse(jm[1]);
			if (typeof parsed === 'string' && parsed !== '') {
				return parsed.replace(/&amp;/g, '&');
			}
		} catch (eJson) {
			// fall through
		}
	}
	var dm = text.match(/data-kloxo-redirect=["']([^"']+)["']/i);
	if (dm && dm[1]) {
		return dm[1].replace(/&amp;/g, '&');
	}
	var m = text.match(/http-equiv=["']?Refresh["']?[^>]*content=["']?\s*\d+\s*;\s*URL=([^"'>\s]+)/i);
	if (!m) {
		m = text.match(/content=["']?\s*\d+\s*;\s*URL=([^"'>\s]+)["']?[^>]*http-equiv=["']?Refresh/i);
	}
	if (!m || !m[1]) {
		m = text.match(/<a\s+href=["']([^"']+)["'][^>]*>\s*click here/i);
	}
	if (!m || !m[1]) {
		return '';
	}
	var u = m[1].replace(/&amp;/g, '&');
	if (u.charAt(0) === '/') {
		return u;
	}
	if (u.indexOf('display.php') === 0) {
		return '/' + u;
	}
	return u;
}

function uploadIsLargeBackup() {
	return uploadExpectBytes > (5 * 1024 * 1024);
}

function uploadClearFailTimer() {
	if (uploadFailTimer) {
		clearTimeout(uploadFailTimer);
		uploadFailTimer = 0;
	}
}

function uploadArmFailTimer() {
	uploadClearFailTimer();
	// Small files must not sit on "Server is saving…" forever (hung PHP/backend).
	var ms = uploadIsLargeBackup() ? (10 * 60 * 1000) : (45 * 1000);
	uploadFailTimer = setTimeout(function () {
		if (uploadDidRedirect || uploadXhrDone) {
			return;
		}
		uploadFailBackup(
			uploadIsLargeBackup()
				? uploadToastFailedScp
				: 'Upload timed out. Refresh and try again, or as root: chown -R lxlabs:lxlabs /home/kloxo/client/'
					+ (uploadBackupAccount || '<account>')
		);
	}, ms);
}

function uploadSavingRemind() {
	// Only for large archives still writing after the browser finished sending.
	// Small files that hang are a server/dir problem — fail instead of this toast.
	if (uploadDidRedirect || uploadXhrDone) {
		return;
	}
	if (!uploadIsLargeBackup()) {
		return;
	}
	var info = document.getElementById('progress_info');
	if (info) {
		info.style.backgroundColor = '#fff8e1';
		info.style.textAlign = 'center';
		info.textContent = 'Server is saving into __backup — keep this tab open. File Manager opens when done.';
	}
	uploadShowToast(uploadToastSavingRefresh, 'warning');
	uploadStartPoll();
}

function uploadStopPoll() {
	if (uploadPollTimer) {
		clearInterval(uploadPollTimer);
		uploadPollTimer = 0;
	}
}

function uploadStartPoll() {
	if (!uploadIsBackup || !uploadBackupAccount || !uploadExpectName || uploadPollTimer) {
		return;
	}
	uploadPollTimer = setInterval(function () {
		if (uploadDidRedirect) {
			uploadStopPoll();
			return;
		}
		var q = '/theme/lbin/backup-upload.php?check=1'
			+ '&account=' + encodeURIComponent(uploadBackupAccount)
			+ '&file=' + encodeURIComponent(uploadExpectName)
			+ '&bytes=' + encodeURIComponent(String(uploadExpectBytes));
		var x = new XMLHttpRequest();
		x.open('GET', q, true);
		x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
		x.onload = function () {
			if (uploadDidRedirect || x.status < 200 || x.status >= 400) {
				return;
			}
			try {
				var j = JSON.parse(x.responseText || '{}');
				if (j && j.ready) {
					uploadGoNext(uploadRedirectUrl);
				} else if (j && j.partial) {
					var info = document.getElementById('progress_info');
					if (info) {
						info.textContent = 'Writing into __backup… ' + bytesToSize(j.size || 0)
							+ (uploadExpectBytes ? (' / ' + bytesToSize(uploadExpectBytes)) : '');
					}
				}
			} catch (ePoll) {
				// ignore
			}
		};
		x.send(null);
	}, 2000);
}

function uploadGoNext(nextUrl) {
	if (uploadDidRedirect) {
		return;
	}
	uploadDidRedirect = true;
	uploadXhrDone = true;
	uploadClearFailTimer();
	uploadStopPoll();
	if (uploadRedirectTimer) {
		clearTimeout(uploadRedirectTimer);
		uploadRedirectTimer = 0;
	}
	clearInterval(oTimer);
	window.location.href = uploadEnsureToast(nextUrl || uploadRedirectUrl);
}

function uploadBackupFailMessage(j, status) {
	if (j && typeof j.message === 'string' && j.message !== '') {
		return j.message;
	}
	var code = (j && j.error) ? String(j.error) : '';
	if (code === 'file_too_large') {
		return uploadToastTooLarge;
	}
	if (code === 'backup_dir_not_writable') {
		var p = (j && j.path) ? String(j.path) : '/home/kloxo/client/<account>/__backup';
		return 'Backup folder not writable: ' + p
			+ ' — as root: chown -R lxlabs:lxlabs ' + p.replace(/\/__backup\/?$/, '');
	}
	if (code === 'token_not_match') {
		return 'Upload failed: session expired — refresh the page and try again.';
	}
	if (code !== '') {
		return 'Upload failed (' + code.replace(/_/g, ' ') + ').';
	}
	if (status === 413) {
		return uploadToastTooLarge;
	}
	// Only suggest scp when we truly do not know — size is not the usual cause.
	return uploadToastFailedScp;
}

function uploadFailBackup(msg) {
	var text = (typeof msg === 'string' && msg !== '') ? msg : uploadToastFailedScp;
	uploadXhrDone = true;
	uploadClearFailTimer();
	var err = document.getElementById('progress_error2');
	if (err) {
		err.style.display = 'block';
		err.style.color = '#c0392b';
		err.style.fontStyle = 'normal';
		err.textContent = text;
	}
	var info = document.getElementById('progress_info');
	if (info) {
		info.style.backgroundColor = '#fdecea';
		info.style.textAlign = 'center';
		info.textContent = text;
	}
	clearInterval(oTimer);
	uploadStopPoll();
	if (uploadRedirectTimer) {
		clearTimeout(uploadRedirectTimer);
		uploadRedirectTimer = 0;
	}
	uploadShowToast(text, 'error');
}

function uploadFinishBackupRaw(xhr) {
	uploadXhrDone = true;
	uploadClearFailTimer();
	document.getElementById('progress_percent').textContent = '100%';
	document.getElementById('progress').style.width = '400px';
	document.getElementById('progress_remaining').textContent = '00:00:00';
	var status = (xhr && typeof xhr.status === 'number') ? xhr.status : 0;
	var body = (xhr && typeof xhr.responseText === 'string') ? xhr.responseText : '';
	var j = null;
	try {
		j = JSON.parse(body || '{}');
	} catch (eRaw) {
		j = null;
	}
	if (j && j.ok) {
		var infoOk = document.getElementById('progress_info');
		if (infoOk) {
			infoOk.style.backgroundColor = '#eafaf1';
			infoOk.style.textAlign = 'center';
			infoOk.textContent = 'Upload complete — opening File Manager…';
		}
		uploadGoNext((j.redirect) ? j.redirect : uploadRedirectUrl);
		return;
	}
	if (j && (j.error || j.message)) {
		uploadFailBackup(uploadBackupFailMessage(j, status));
		return;
	}
	if (status >= 200 && status < 400) {
		var next = uploadUrlFromResponse(body, xhr) || uploadRedirectUrl;
		uploadGoNext(next);
		return;
	}
	uploadFailBackup(uploadBackupFailMessage(null, status));
}

function startUploading(e) {
	// cleanup all temp states
	iPreviousBytesLoaded = 0;
	uploadDidRedirect = false;
	uploadXhrDone = false;
	uploadStopPoll();
	uploadClearFailTimer();
	if (uploadRedirectTimer) {
		clearTimeout(uploadRedirectTimer);
		uploadRedirectTimer = 0;
	}
	document.getElementById('progress_error2').style.display = 'none';
	document.getElementById('progress_abort').style.display = 'none';
	uploadShowSizeWarning(false);
	document.getElementById('progress_percent').textContent = '0%';
	var oProgress = document.getElementById('progress');
	oProgress.style.display = 'block';
	oProgress.style.width = '0px';
	var infoStart = document.getElementById('progress_info');
	if (infoStart) {
		infoStart.style.backgroundColor = '#eee';
		infoStart.style.textAlign = 'left';
	}

	if (typeof FormData !== "undefined") {
		// get form data for POSTing
		var uploadForm = document.getElementById(e.form.id);
		var fileInput = uploadForm
			? uploadForm.querySelector('input.filebox[type=file]')
			: null;
		if (uploadFileTooLarge(fileInput)) {
			uploadShowSizeWarning(true);
			uploadShowToast(uploadToastTooLarge, 'warning');
			oProgress.style.display = 'none';
			return false;
		}
		var formRedirectUrl = uploadRedirectFromForm(uploadForm);
		if (formRedirectUrl) {
			uploadRedirectUrl = formRedirectUrl;
		}
		var oFile = (fileInput && fileInput.files && fileInput.files[0]) ? fileInput.files[0] : null;
		uploadExpectName = oFile ? String(oFile.name).replace(/[\/\\'\0]/g, '') : '';
		uploadExpectBytes = oFile ? oFile.size : 0;

		// create XMLHttpRequest object, adding few event listeners, and POSTing our data
		var oXHR = new XMLHttpRequest();
		// Do not follow Location into File Manager show (that left the UI on
		// "Wait for redirecting..." while the full page loaded).
		try {
			if ('redirect' in oXHR) {
				oXHR.redirect = 'manual';
			}
		} catch (eRedir) {
			// older browsers
		}
		oXHR.upload.addEventListener('progress', uploadProgress, false);
		oXHR.addEventListener('load', function (ev) {
			// Backup raw upload: always parse JSON (4xx/5xx carry the real reason;
			// the old path always showed the "large file / scp" toast even for 16 KB).
			if (uploadIsBackup && uploadBackupAccount) {
				uploadFinishBackupRaw(oXHR);
				return;
			}
			if (oXHR.status >= 200 && oXHR.status < 400) {
				uploadFinish(ev, oXHR);
			} else if (oXHR.status >= 300 && oXHR.status < 400) {
				var loc = '';
				try {
					loc = oXHR.getResponseHeader('Location') || oXHR.getResponseHeader('X-Kloxo-Redirect') || '';
				} catch (eLoc) {
					loc = '';
				}
				uploadGoNext(loc || uploadRedirectUrl);
			} else {
				uploadError(ev);
			}
		}, false);
		oXHR.addEventListener('error', uploadError, false);
		oXHR.addEventListener('abort', uploadAbort, false);
		oXHR.addEventListener('timeout', function () {
			if (uploadIsBackup) {
				uploadFailBackup(uploadIsLargeBackup()
					? uploadToastFailedScp
					: 'Upload timed out. Refresh and try again.');
			} else {
				uploadShowToast(uploadToastFailedScp, 'error');
			}
		}, false);
		oXHR.timeout = 0;

		// Backup: stream the File raw into __backup (one write). Multipart
		// through display.php double-copies via $_FILES and never redirects.
		if (uploadIsBackup && uploadBackupAccount && oFile && uploadExpectName) {
			var rawUrl = '/theme/lbin/backup-upload.php'
				+ '?account=' + encodeURIComponent(uploadBackupAccount)
				+ '&file=' + encodeURIComponent(uploadExpectName)
				+ '&bytes=' + encodeURIComponent(String(uploadExpectBytes))
				+ '&token=' + encodeURIComponent(uploadCsrfToken || '')
				+ '&next=' + encodeURIComponent(uploadRedirectUrl);
			oXHR.open('POST', rawUrl);
			oXHR.setRequestHeader('Content-Type', 'application/octet-stream');
			oXHR.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
			uploadArmFailTimer();
			oXHR.send(oFile);
		} else {
			var vFD = new FormData(uploadForm);
			oXHR.open('POST', '/display.php');
			oXHR.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
			oXHR.send(vFD);
		}

		// set inner timer
		oTimer = setInterval(doInnerUpdates, 300);
   }
}

function doInnerUpdates() { // we will use this function to display upload speed
	var iCB = iBytesUploaded;
	var iDiff = iCB - iPreviousBytesLoaded;

	// if nothing new loaded - exit
	if (iDiff == 0)
		return;

	iPreviousBytesLoaded = iCB;
	iDiff = iDiff * 2;
	var iBytesRem = iBytesTotal - iPreviousBytesLoaded;
	var secondsRemaining = iBytesRem / iDiff;

	// update speed info
	var iSpeed = iDiff.toString() + ' B/s';
	if (iDiff > 1024 * 1024) {
		iSpeed = (Math.round(iDiff * 100/(1024*1024))/100).toString() + ' MB/s';
	} else if (iDiff > 1024) {
		iSpeed =  (Math.round(iDiff * 100/1024)/100).toString() + ' KB/s';
	}

	// textContent for progress numbers (security SS3).
	document.getElementById('progress_speed').textContent = iSpeed;
	document.getElementById('progress_remaining').textContent = secondsToTime(secondsRemaining);
}

function uploadProgress(e) { // upload process in progress
	if (e.lengthComputable) {
		iBytesUploaded = e.loaded;
		iBytesTotal = e.total;
		var iPercentComplete = Math.round(e.loaded * 100 / e.total);
		var iBytesTransfered = bytesToSize(iBytesUploaded);
		var iBytesiBytesTotal = bytesToSize(iBytesTotal);

		document.getElementById('progress').style.width = (iPercentComplete * 4).toString() + 'px';
		document.getElementById('progress').textContent = iPercentComplete.toString() + '%';
		document.getElementById('progress_percent').textContent = document.getElementById('progress').textContent;
		document.getElementById('transfered').textContent = iBytesTransfered + ' / ' + iBytesiBytesTotal;

		if (iPercentComplete == 100) {
			document.getElementById('progress_info').style.backgroundColor = '#eee';
			document.getElementById('progress_info').style.textAlign = 'center';
			document.getElementById('progress_info').textContent = uploadIsLargeBackup()
				? 'Transfer finished — server is saving into __backup…'
				: 'Transfer finished — waiting for server…';
			uploadArmFailTimer();
			// Large archives: poll disk while PHP finishes. Small files: wait for
			// the XHR JSON only (do not show the misleading "saving" toast).
			if (uploadIsLargeBackup()) {
				uploadStartPoll();
				if (!uploadRedirectTimer) {
					uploadRedirectTimer = setTimeout(function () {
						if (!uploadDidRedirect && !uploadXhrDone) {
							uploadSavingRemind();
						}
					}, 20000);
				}
			}
		}
	} else {
		document.getElementById('progress').textContent = 'unable to compute';
	}
}

function uploadFinish(e, xhr) { // upload finished (or timed out waiting for the server)
	document.getElementById('progress_percent').textContent = '100%';
	document.getElementById('progress').style.width = '400px';
	if (document.getElementById('filesize')) {
		document.getElementById('filesize').textContent = sResultFileSize;
	}
	document.getElementById('progress_remaining').textContent = '00:00:00';
	var next = '';
	if (xhr) {
		next = uploadUrlFromResponse(
			(typeof xhr.responseText === 'string') ? xhr.responseText : '',
			xhr
		);
	}
	uploadGoNext(next || uploadRedirectUrl);
}

function uploadError(e) { // upload error
	uploadXhrDone = true;
	uploadClearFailTimer();
	document.getElementById('progress_error2').style.display = 'block';
	clearInterval(oTimer);
	uploadStopPoll();
	if (uploadRedirectTimer) {
		clearTimeout(uploadRedirectTimer);
		uploadRedirectTimer = 0;
	}
	if (uploadIsBackup) {
		uploadFailBackup(uploadToastFailedScp);
		return;
	}
	uploadShowToast(uploadToastFailedScp, 'error');
}

function uploadAbort(e) { // upload abort
	uploadXhrDone = true;
	uploadClearFailTimer();
	document.getElementById('progress_abort').style.display = 'block';
	clearInterval(oTimer);
	uploadStopPoll();
	if (uploadRedirectTimer) {
		clearTimeout(uploadRedirectTimer);
		uploadRedirectTimer = 0;
	}
	uploadShowToast(uploadToastFailedScp, 'warning');
}
</script>

<?php
					// Escaped file input name/id (security GGG4).
					$fileNameEsc = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
					<?= $variable_description ?> <?= $myneedstring ?> <br/>
					<input class="filebox" type="file" name="<?= $fileNameEsc ?>" id="<?= $fileNameEsc ?>" size="30" onchange="fileSelected(this);">
					<div>&nbsp;</div>
					<div id="progress_error2">Upload failed. If the folder is not writable: as root chown -R lxlabs:lxlabs the client __backup. Large/Kloxo-MR archives: scp into __backup, then Restore From File.</div>
					<div id="progress_abort">The upload has been canceled by the user or the browser dropped the connection</div>
					<div id="progress_warnsize">File over 5&nbsp;GB. Use scp/SFTP into <code>__backup</code> or Upload (ftp), then Restore From File.</div>

					<div id="progress_info">
						<div id="progress_base"><div id="progress">0%</div></div>
						<div class="clear_both"></div>
						<div id="progress_data">
							<div id="progress_speed">0 KB/s</div>
							<div id="progress_remaining">00:00:00</div>
							<div id="progress_percent">0%</div>
							<div id="transfered">0 KB / 0 KB</div>
							<div class="clear_both"></div>
						</div>
					</div>
<?php
				} else {
					$fileNameEsc = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

					<?= $variable_description ?> <?= $myneedstring ?> <br/>
					<input class="filebox" type="file" name="<?= $fileNameEsc ?>" size="30">
<?php
				}
				break;
			case "htmltextarea":
				if ($variable->height != "") {
					$rows = $variable->height;
				} else {
					$rows = "5";
				}

				if ($variable->width != "") {
					$cols = $variable->width;
				} else {
					$cols = "100%";
				}

				if (trim($variable->readonly) === "yes") {
					$readonly = " readonly ";
					$rclass = "frmtextareadisable";
				} else {
					$readonly = " ";
					$rclass = "frmtextarea";
				}

				$value = "$variable->value";

				if (!$value) {
					if (isset($prevvar[trim($variable->name)])) {
						$value = $prevvar[trim($variable->name)];
					}
				}

				if (file_exists("../httpdocs/editor/ckeditor/ckeditor.js")) {
					$jsconfig = getLinkCustomfile("../httpdocs/editor/ckeditor", "kloxo.js");
					$jsconfig = str_replace('../httpdocs', '', $jsconfig);
?>

<?php
					// Escaped name/value/config (security CCC4).
					$ckeName = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$ckeValue = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$ckeConfig = htmlspecialchars((string) $jsconfig, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$ckeNameJs = json_encode((string) $variable->name, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
					$ckeConfigJs = json_encode((string) $jsconfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
<script type="text/javascript" src="/editor/ckeditor/ckeditor.js"></script>
<textarea class="ckeditor" name="<?= $ckeName ?>"><?= $ckeValue ?></textarea>
<script>
	CKEDITOR.replace( <?= $ckeNameJs ?> , { customConfig: <?= $ckeConfigJs ?> } );
</script>
<style>
	.cke_button__source_label { display: none; }
</style>
<?php
				} else {
					// Plain textarea fallback instead of raw FCKeditor Create (security GGG3).
					$fckName = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$fckValue = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<textarea class="frmtextarea" name="<?= $fckName ?>" rows="8" style="width:100%; border:1px solid #aaa; padding:2px;"><?= $fckValue ?></textarea>
<?php
				}

				break;
			case "textarea":
?>

					<?= $variable_description ?> <?= $myneedstring ?> <br/>
<?php

				if ($variable->height != "") {
					$rows = trim($variable->height);

					if ($ghtml->frm_subaction === 'edit') {
						$height = '300px';
					} else {
						$height = '120px';
					}
				} else {
					$rows = "5";
					$height = '120px';
				}

				if ($variable->width != "") {
					if ($ghtml->frm_subaction === 'edit') {
						$cols = '100%';
					} else {
						$cols = trim($variable->width);
					}
				} else {
					$cols = "85%";
				}

				if (trim($variable->readonly) === "yes") {
					$readonly = " readonly ";
					$rclass = "frmtextareadisable";
				} else {
					$readonly = " ";
					$rclass = "frmtextarea";
				}

				$value = "$variable->value";

				if (!$value) {
					if (isset($prevvar[$variable->name])) {
						$value = $prevvar[$variable->name];
					}
				}
				// Escaped textarea attrs/body (security GGG3).
				$taName = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$taValue = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$taRows = preg_match('/^[0-9]{1,3}$/', (string) $rows) ? $rows : '5';
				$taCols = preg_match('/^[0-9]{1,4}%?$/', (string) $cols) ? $cols : '85%';
				$taHeight = preg_match('/^[0-9]{1,4}px$/', (string) $height) ? $height : '120px';
				$taClass = ($rclass === 'frmtextareadisable') ? 'frmtextareadisable' : 'frmtextarea';
?>

					<textarea nowrap id="textarea_<?= $taName ?>" class="<?= $taClass ?>" rows="<?= $taRows ?>" style="margin:2px 0 2px 0;width:<?= $taCols ?>;height:<?= $taHeight ?>; border: 1px solid #aaa; padding: 2px;" name="<?= $taName ?>" <?= $readonly ?> size="30"><?= $taValue ?></textarea>

					<script type="text/javascript">
						// createTextAreaWithLines('textarea_<?=$variable->name?>');
					</script>

					<style>
						.textAreaWithLines {
							display: block;
							margin: 0;
							font-family: Tahoma, Verdana, Arial, Helvetica, Arial, sans-serif;
							font-size: 11px;
							border: 1px solid #aaa;
							border-right: 1px solid #<?=$skincolor?>;
							background: #<?=$skincolor?>;
						}
					</style>
<?php

				break;
			case "button":
				$string = null;
				$bgcolor = null;
				$onclick = null;

				$type = 'submit';

				if (strtolower($variable->value) === 'updateall') {
				//	$string = "Click Here to Update all the objects that appear in the top selectbox with the above values";
					$string = htmlspecialchars((string) $login->getKeywordUc("update_all"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
					$skinHexBtn = preg_replace('/[^0-9a-fA-F]/', '', (string) $skincolor) ?? '';
					if ($skinHexBtn === '' || (strlen($skinHexBtn) !== 3 && strlen($skinHexBtn) !== 6 && strlen($skinHexBtn) !== 8)) {
						$skinHexBtn = 'aaa';
					}
					$bgcolor = "bgcolor=#{$skinHexBtn}";
					$onclick = "onclick='return updateallWarning();'";
					// Escaped updateall JS strings (security III4).
					$w1 = json_encode((string) $login->getKeywordUc('updateall_warning1'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
					$w2 = json_encode((string) $login->getKeywordUc('updateall_warning2'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
?>
					<script>
						var updateallwarning1 = <?= $w1 ?>;
						var updateallwarning2 = <?= $w2 ?>;
					</script>
<?php
				} else {
					if ($block->form === 'upload_') {
						$onclick = "onclick='startUploading(this)'";
						$type = 'button';
					}
				}
				// Escaped submit attrs (security III4).
				$typeAllow = array('submit', 'button', 'reset');
				$type = in_array(strtolower((string) $type), $typeAllow, true) ? strtolower((string) $type) : 'submit';
				$btnName = htmlspecialchars((string) $variable->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$btnVal = htmlspecialchars((string) $variable->value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

					<?= $string ?>

					<input <?= $blackstyle ?> class="submitbutton" type="<?= $type ?>" <?= $onclick ?> id="<?= $btnName ?>" name="<?= $btnName ?>" value="&nbsp;&nbsp;<?= $btnVal ?>&nbsp;&nbsp;">
<?php
				// Extra submit buttons beside the main one (name posts as a normal form field; a
				// disabled one is not sent). Each: array('name' => ..., 'label' => ..., 'disabled' => bool).
				if (is_array($variable->extras)) {
					foreach ($variable->extras as $xb) {
						if (!is_array($xb) || !isset($xb['name'], $xb['label'])) {
							continue;
						}
						$xName = htmlspecialchars((string) $xb['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
						$xLabel = htmlspecialchars((string) $xb['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
						$xDis = !empty($xb['disabled']) ? ' disabled aria-disabled="true"' : '';
?>
					<input <?= $blackstyle ?> class="submitbutton kloxo-extra-btn" type="submit" id="<?= $xName ?>" name="<?= $xName ?>" value="&nbsp;&nbsp;<?= $xLabel ?>&nbsp;&nbsp;"<?= $xDis ?>>
<?php
					}
				}

				break;
		}
?>

		</div>
<?php
	}

	function print_information($place, $type, $class, $extr, $vlist = null)
	{
		global $gbl, $sgbl, $login, $ghtml;
		global $g_language_mes;

		$skin_name = 'simplicity';
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && isset($sp->skin_name) && is_string($sp->skin_name) && $sp->skin_name !== '') {
					$skin_name = $sp->skin_name;
				}
			}
		} catch (Throwable $e) {
		}

		$pinfo = null;
	/*
		if ($vlist) {
			$info = $vlist;
		} else {
			$info = implode("_", array($class, $type, $extr, $place));
		}
	*/

		$info = implode("_", array($class, $type, $extr, $place));

		if (isset($g_language_mes->__information[$info])) {
			$pinfo = $g_language_mes->__information[$info];
		}

		if (!$pinfo) {
			$info = implode("_", array($type, $extr, $place));

			if ($place !== 'post') {
				if (isset($g_language_mes->__information[$info])) {
					$pinfo = $g_language_mes->__information[$info];
				}
			}
		}

		$pinfo = $this->convert_message($pinfo);
		if (!is_string($pinfo)) {
			$pinfo = '';
		}

		$pinfo = explode("\n", $pinfo);
		$skip = false;
		$out = array();

		foreach ($pinfo as $p) {
			$p = trim($p);

			if (csb($p, "<%ifblock:")) {
				$name = strfrom($p, "<%ifblock:");
				$name = strtil($name, "%>");

				$forward = true;

				if ($name[0] === '!') {
					$forward = false;
					$name = strfrom($name, "!");
				}

				if (method_exists($login, $name)) {
					if ($forward) {
						if (!$login->$name()) {
							$skip = true;
						}
					} else {
						if ($login->$name()) {
							$skip = true;
						}
					}
				} else {
					$skip = true;
				}

				continue;
			}

			if ($p === "</%ifblock%>") {
				$skip = false;
				continue;
			}

			if ($skip) {
				continue;
			}

			$out[] = $p;
		}

		$pinfo = implode("\n", $out);

		$fontcolor = "#000";

	//	$pinfo = str_replace("\n", "<br />", $pinfo);
		$pinfo = str_replace("<b>", "<span style='font-weight: bold'>", $pinfo);
		$pinfo = str_replace("</b>", "</span>", $pinfo);

		// Escaped help <url:> (security BBB2).
		if (preg_match('/<url:([^>]*)>([^<]*)<\/url>/', $pinfo, $matches)) {
			$fullurl = $this->url_tag_href($matches[1]);
			$pinfo = preg_replace(
				'/<url:([^>]*)>([^<]*)<\/url>/',
				'<a class="insidelist" href="'
					. htmlspecialchars((string) $fullurl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
					. '"><span style="font-weight:bold">'
					. htmlspecialchars((string) $matches[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
					. '</span></a>',
				$pinfo,
				1
			);
		}

		if ($sgbl->isBlackBackground()) {
			$fontcolor = "#999";
		}

		$baselink = "a=" . $type;

		if ($extr !== '') { $baselink .= "&sa=" . $extr; }

		if ($class !== '') {
			if ($type === 'show') {
				$baselink .= "&o=" . $class;
			} else {
				$baselink .= "&c=" . $class;
			}
		}

		// MR -- to know help link
	//	xprint('baselink: ' . $baselink . '; ' . 'info: ' . $info);

		if ($pinfo !== '') {
			// Escaped help banner (security LLL4).
			$helpKwEsc = htmlspecialchars((string) $login->getKeywordUc('help'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$helpTitleEsc = htmlspecialchars((string) $this->getTitleOnly($baselink), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
		<div id="infomsg" class="kloxo-help-box" style="display: none; visibility: hidden; width: 600px; margin: 10px auto">
			<div style="padding: 4px 0; margin: 0 10px;"><span style="background-color: #f88; padding: 4px 8px; font-weight: bold; color: #ffc"><?= $helpKwEsc ?>: <?= $helpTitleEsc ?></span></div>
			<div  style="padding: 0 10px; background-color: #cff; border: 1px solid #f88">
<?php
		//	$this->print_curvy_table_start();
		}

		if ($sgbl->isBlackBackground()) {
?>

		<span style="color:#999">
<?php
		}

?>
			<?= $pinfo ?>
<?php

		if ($sgbl->isBlackBackground()) {
?>

		</span>;
<?php
		}

		if ($pinfo !== '') {
		//	$this->print_curvy_table_end();
?>
			</div>
		</div>
<?php
		}
	}

	function url_tag_href($raw)
	{
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}

		$parent = (strpos($raw, 'k[class]') !== false) ? null : 'default';

		return $this->getFullUrl($raw, $parent);
	}

	function convert_message($pinfo)
	{
		global $gbl, $sgbl, $login;

		if (!is_string($pinfo) || $pinfo === '' || !is_object($login)) {
			return is_string($pinfo) ? $pinfo : '';
		}

		$pinfo = str_replace("[%_program_%]", $sgbl->__var_program_name, $pinfo);

		$frm = (isset($this->frm_o_o) && is_array($this->frm_o_o)) ? $this->frm_o_o : array();
		$frm0 = (isset($frm[0]) && is_array($frm[0])) ? $frm[0] : array();
		$frm1 = (isset($frm[1]) && is_array($frm[1])) ? $frm[1] : array();
		$class0 = isset($frm0['class']) ? $frm0['class'] : '';
		$name0 = isset($frm0['nname']) ? $frm0['nname'] : '';
		$class1 = isset($frm1['class']) ? $frm1['class'] : '';
		$name1 = isset($frm1['nname']) ? $frm1['nname'] : '';

		if ($class0 === 'mailaccount') {
			$pinfo = str_replace("[%_mailaccount_%]", $name0, $pinfo);
		} else {
			$pinfo = str_replace("[%_mailaccount_%]", 'mailaccount@domain.com', $pinfo);
		}

		$server = (isset($login->syncserver) && $login->syncserver !== '') ? $login->syncserver : 'localhost';
		$pinfo = str_replace("[%_server_%]", $server, $pinfo);
		$pinfo = str_replace("[%_loginas_%]", $login->nname, $pinfo);
		$pinfo = str_replace("[%_programname_%]", 'Kloxo CP', $pinfo);

		if ($class0 === 'domain') {
			$pinfo = str_replace("[%_domain_%]", $name0, $pinfo);
		} else {
			$pinfo = str_replace("[%_domain_%]", 'domain.com', $pinfo);
		}

		if ($class0 === 'client') {
			$pinfo = str_replace("[%_client_%]", $name0, $pinfo);
		} elseif ($class1 === 'client') {
			$pinfo = str_replace("[%_client_%]", $name1, $pinfo);
		} else {
			$pinfo = str_replace("[%_client_%]", $login->nname, $pinfo);
		}

		return $pinfo;
	}

	// function print_curvy_table_start($width = "100")
	function print_curvy_table_start($width = "11")
	{
		global $gbl, $sgbl, $login;

		$a = $login->getSkinDir();

		$skin_col_dir = $login->getSpecialObject('sp_specialplay')->skin_color;

		// MR -- to minimize space, use default

		$a = str_replace($skin_col_dir, 'default', $a);

		if ($sgbl->isBlackBackground()) {
			return;
		}
?>

		<table cellpadding="0" align="center" cellspacing="0" width="100%">
			<tr>
				<td width="<?= $width ?>" align="right"><img src="<?= $a ?>/images/tl.gif" align="center"></td>
				<td style="background: url(<?= $a ?>/images/dot.gif) 0 0 repeat-x"></td>
				<td width="<?= $width ?>" align="left"><img src="<?= $a ?>/images/tr.gif" align="center"></td>
			</tr>
			<tr>
				<td style="background: url(<?= $a ?>/images/dot.gif) 0 0 repeat-y">
				</td>
				<td align="left">
<?php
	}

	// function print_curvy_table_end($width = "100")
	function print_curvy_table_end($width = "11")
	{
		global $gbl, $sgbl, $login;

		$a = $login->getSkinDir();

		$skin_col_dir = $login->getSpecialObject('sp_specialplay')->skin_color;

		// MR -- to minimize space, use default

		$a = str_replace($skin_col_dir, 'default', $a);

		if ($sgbl->isBlackBackground()) {
			return;
		}
?>

				</td>
				<td style="background: url(<?= $a ?>/images/dot.gif) 100% 0 repeat-y"></td>
			</tr>
			<tr>
				<td width="<?= $width ?>" align="right"><img src="<?= $a ?>/images/bl.gif" align="center"></td>
				<td style="background: url(<?= $a ?>/images/dot.gif) 0 95% repeat-x"></td>
				<td width="<?= $width ?>" align="left"><img src="<?= $a ?>/images/br.gif" align="center"></td>
			</tr>
		</table>
		&nbsp;
<?php
	}

	function print_on_status_bar($message)
	{
		$js = json_encode((string) $message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (!is_string($js) || $js === '') {
			$js = '""';
		}
?>

		<script>
			(function () {
				try {
					if (top.bottomframe && typeof top.bottomframe.updateStatusBar === 'function') {
						top.bottomframe.updateStatusBar(<?= $js ?>);
					}
				} catch (e) {}
			})();
		</script>
<?php
	}

	/**
	 * Coloured circle icon for a toast kind (original SVG, not Font Awesome).
	 *
	 * @return string
	 */
	static function toastIconHtml($kind)
	{
		$kind = function_exists('kloxo_toast_kind') ? kloxo_toast_kind('', (string) $kind) : 'info';
		$fill = array(
			'info' => '#3498db',
			'success' => '#27ae60',
			'warning' => '#f39c12',
			'error' => '#e74c3c',
		);
		$c = $fill[$kind];
		if ($kind === 'success') {
			$mark = '<path d="M7 12.5l3 3 7-7" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>';
		} elseif ($kind === 'warning') {
			$mark = '<path d="M12 4.5 L21 20 H3 Z" fill="' . $c . '"/><rect x="11" y="9" width="2" height="6" fill="#fff"/><rect x="11" y="16.5" width="2" height="2" fill="#fff"/>';
			return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">'
				. $mark . '</svg>';
		} elseif ($kind === 'error') {
			$mark = '<path d="M8 8 L16 16 M16 8 L8 16" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/>';
		} else {
			$mark = '<rect x="11" y="10" width="2" height="7" rx="1" fill="#fff"/><rect x="11" y="7" width="2" height="2" rx="1" fill="#fff"/>';
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">'
			. '<circle cx="12" cy="12" r="10" fill="' . $c . '"/>' . $mark . '</svg>';
	}

	function print_toast($body_html, $kind = 'info', $id = '', $display = null, $statusBar = false)
	{
		if (!is_string($body_html) || $body_html === '') {
			return;
		}
		$kind = function_exists('kloxo_toast_kind') ? kloxo_toast_kind('', (string) $kind) : 'info';
		// Status (#div_cfstatus) must not carry legacy inline-alert classes: those
		// are position:relative and jam a restore/backup message into the topbar.
		$legacy = '';
		if (!$statusBar && (string) $id !== 'div_cfstatus') {
			$legacy = 'kloxo-inline-alert';
			if ($kind === 'info') {
				$legacy .= ' kloxo-inline-info';
			}
		}
		$statusClass = ($statusBar || (string) $id === 'div_cfstatus') ? ' div_header_message_status' : '';
		$role = ($kind === 'error' || $kind === 'warning') ? 'alert' : 'status';
		$idAttr = ($id !== '') ? ' id="' . htmlspecialchars((string) $id, ENT_QUOTES) . '"' : '';
		$open = ($display === 'block' || $display === 'flex') ? ' kloxo-status-toast-open' : '';
		$style = '';
		if ($display !== null && $display !== '') {
			$style = ' style="display:' . htmlspecialchars((string) $display, ENT_QUOTES) . ';"';
		}
		$icon = self::toastIconHtml($kind);
		$class = trim('kloxo-toast kloxo-toast-' . $kind . ' ' . $legacy . $statusClass . $open);
?>
		<div<?= $idAttr ?> class="<?= htmlspecialchars($class, ENT_QUOTES) ?>" role="<?= $role ?>"<?= $style ?>>
			<span class="kloxo-toast-icon"><?= $icon ?></span>
			<div class="kloxo-toast-body"><?= $body_html ?></div>
		</div>
<?php
	}

	function print_inline_alert($body_html, $kind = 'alert')
	{
		$this->print_toast($body_html, $kind);
	}

	function isSimplicitySkin()
	{
		global $login;

		if (!is_object($login) || !method_exists($login, 'getSpecialObject')) {
			return false;
		}
		try {
			$sp = $login->getSpecialObject('sp_specialplay');
			return is_object($sp) && isset($sp->skin_name) && $sp->skin_name === 'simplicity';
		} catch (Throwable $e) {
			return false;
		}
	}

	function print_message($skin_name = null)
	{
		global $gbl, $sgbl, $login;

		global $g_language_mes;

		$img_path = get_general_image_path();
		// Status toast peeks; content print_message consumes. Simplicity does not print a second toast.
		$peek = ($skin_name === 'simplicity');

		$cgi_message = $this->cgi("frm_emessage");
		$this->checkForScript($cgi_message);

		$cgi_frm_smessage = $this->frm_smessage;

		if ($cgi_frm_smessage) {
			$value = $this->frm_m_smessage_data;
			$kind = function_exists('kloxo_toast_kind') ? kloxo_toast_kind((string) $cgi_frm_smessage, 'info') : 'info';
			$this->__toast_kind = $kind;
			$plain = function_exists('kloxo_toast_plain')
				? kloxo_toast_plain((string) $cgi_frm_smessage, $value)
				: (string) $cgi_frm_smessage;

			if ($peek) {
				return $plain;
			}

			unset($this->__http_vars['frm_smessage']);
			unset($this->__http_vars['frm_m_smessage_data']);

			if (!$this->isSimplicitySkin() && $plain !== '') {
				$this->print_inline_alert(htmlspecialchars($plain, ENT_QUOTES), $kind);
			}
			$this->print_on_status_bar($plain);

			return '';
		}

		if ($cgi_message) {
			$value = $this->frm_m_emessage_data;
			$kind = function_exists('kloxo_toast_kind') ? kloxo_toast_kind((string) $cgi_message, 'error') : 'error';
			$this->__toast_kind = $kind;
			$plain = function_exists('kloxo_toast_plain')
				? kloxo_toast_plain((string) $cgi_message, $value)
				: (string) $cgi_message;

			if ($peek) {
				return $plain;
			}

			unset($this->__http_vars['frm_emessage']);
			unset($this->__http_vars['frm_m_emessage_data']);

			if (!$this->isSimplicitySkin() && $plain !== '') {
				$this->print_inline_alert(htmlspecialchars($plain, ENT_QUOTES), $kind);
			}
			$this->print_on_status_bar($plain);
		}

		return '';
	}


	function show_error_message($mess, $message = null, $imgfile = null, $color = null, $style = null, $fontstyle = null)
	{
		global $gbl, $sgbl, $login;

		// Escaped modal attrs/body (security DDD1).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$cssSafe = static function ($s): string {
			return preg_replace('/[^a-zA-Z0-9#%:;,.() _\\/-]/', '', (string) $s) ?? '';
		};

		if(!$login) {
			$error_box = 'Error Box';
			$press_esc_to_close = '';
		} else {
			// Escaped error box title (security NNN5).
			$error_box = $esc($login->getKeywordUc('error_box'));
			$press_esc_to_close = '&nbsp;-&nbsp;' . $esc($login->getKeywordUc('press_esc_to_close'));
		}

		if (!$imgfile) {
			$img_path = get_general_image_path();
			$imgfile = $img_path . "/button/warningpic.gif";
			$color = 'brown';
			$message = '<span style="color:red"><b> Error: </b></span>';
			$style = 'border: 1px solid #f00; background:#fdd;';
			$fontstyle = 'color: #000';
		} else {
			$message = $esc($message);
		}

		$style = $cssSafe($style);
		$fontstyle = $cssSafe($fontstyle);
		$imgfile = $esc($imgfile);

		// MR -- impossible for login page with get_image_path()
	//	$icondir = get_image_path();
		$icondir = "/theme/icon/collage";

		$mess = $esc($this->convert_message($mess));
		$error_box = $esc($error_box);

		$divpop_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js", "divpop.js"));

		$this->print_jscript_source($divpop_path);

		static $kloxo_error_box_n = 0;
		$kloxo_error_box_n++;
		$error_id = ($kloxo_error_box_n === 1) ? 'kloxo-error-box' : ('kloxo-error-box-' . $kloxo_error_box_n);

?>

		<div id="<?= $error_id ?>" class="kloxo-modal kloxo-error-box" role="alertdialog" aria-labelledby="<?= $error_id ?>-title" style="visibility:visible; display:block;">
			<div style="<?= $style ?>">
				<div class="kloxo-modal-bar" onmousedown="kloxoPopupDrag(event, '<?= $error_id ?>')">
					<div class="kloxo-modal-title" id="<?= $error_id ?>-title"><?= $error_box ?><?= $press_esc_to_close ?></div>
					<a class="kloxo-modal-close" href="javascript:void(0)" onclick="kloxoHidePopup('<?= $error_id ?>'); return false;" title="Close">&#215;</a>
				</div>
				<div class="kloxo-modal-body" style="<?= $fontstyle ?>"><!-- <img src="<?= $imgfile ?>"> --><?= $message ?> <?= $mess ?></div>
			</div>
		</div>
<?php
	}

	function replace_url($mess, $mainframeflag)
	{
		// Escaped href/text (security BBB2).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$tstring = $mainframeflag ? ' target="mainframe"' : '';

		if (preg_match('/<url:([^>]*)>([^<]*)<\/url>/', (string) $mess, $matches)) {
			$fullurl = $this->url_tag_href($matches[1]);
			$mess = preg_replace(
				'/<url:([^>]*)>([^<]*)<\/url>/',
				'<a class="insidelist"' . $tstring . ' href="' . $esc($fullurl) . '"> '
					. $esc($matches[2]) . ' </a>',
				(string) $mess,
				1
			);
		} elseif (preg_match('/<burl:([^>]*)>([^<]*)<\/burl>/', (string) $mess, $matches)) {
			$fullurl = $this->getFullUrl(trim($matches[1]), null);
			$mess = preg_replace(
				'/<burl:([^>]*)>([^<]*)<\/burl>/',
				'<a class="insidelist"' . $tstring . ' href="' . $esc($fullurl) . '"> '
					. $esc($matches[2]) . ' </a>',
				(string) $mess,
				1
			);
		}

		return $mess;
	}

	function format_message($mess, $value, $mainframeflag)
	{
		$mess = $this->convert_message($mess);
		$mess = str_replace("[b]", "<span style='font-weight:bold'>", $mess);
		$mess = str_replace("[/b]", "</span>", $mess);
		$safe = htmlspecialchars(kloxo_string($value), ENT_QUOTES);
		$mess = str_replace("[%s]", "<span style='font-weight:bold; color:black'>$safe</span>", $mess);
		$mess = str_replace("[%cs]", $safe, $mess);
		$mess = $this->replace_url($mess, $mainframeflag);

		return $mess;
	}

	function print_xpsingle($treename, $url, $psuedourl = null, $target = null, $nameflag = false)
	{
		if ($url === 'a=show') {
			$home = true;
		}

		$img_path = get_image_path();

		$buttonpath = $iconpath = $img_path;

		$descr = $this->getActionDetails($url, $psuedourl, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);

		$desc = $descr[2];

		if ($nameflag) {
			$desc = "$__t_identity";
		}

		$help = $descr[3];

		$help = $this->get_action_or_display_help($help, "action");

		$desc = trim($desc);
		$open = 'false';
		$name = $file . "_" . $name;
		// JS identifier only (security TT5).
		if (!is_string($treename) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $treename) !== 1) {
			$treename = '_kloxo_tree';
		}
		$descJs = self::jsString('<span style="text-decoration: underline;">' . htmlspecialchars((string) $desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>');
		$urlJs = self::jsString((string) $url);
		$imageJs = self::jsString((string) $image);
?>

		createSubMenu(<?= $treename ?>, <?= $descJs ?>, <?= $urlJs ?>, '', '', <?= $imageJs ?>, 'mainframe');
<?php
	}

	function do_full_resource($object, $depth, $alistflag)
	{
		$treename = fix_nname_to_be_variable($object->nname);
		$this->do_resource(null, $object, $depth, $alistflag, "getResourceChildList", true, true);
	}

	function do_resource($tree, $object, $depth, $alistflag, $func, $complex = true, $showurlflag = true)
	{
		global $gbl, $sgbl, $login, $ghtml;

		static $scriptdone;

		if (!$scriptdone && $complex) {
			$dtree_css_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js/tree", "dtree.css"));
			$this->print_css_source($dtree_css_path);

			$dtree_js_path = str_replace(getcwd(), "", getLinkCustomfile("/theme/js/tree", "dtree.js"));
			$this->print_jscript_source($dtree_js_path);

			$scriptdone = true;
		}

		// JS identifier only (security TT5).
		$treename = "_" . fix_nname_to_be_variable($object->nname);
		if (!is_string($treename) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $treename) !== 1) {
			$treename = '_kloxo_tree';
		}
?>
		<div style="width: 600px; margin: 0 auto">
<?php
		if ($complex) {
?>

			<div class='dtree'>
				<script>
					<?=$treename?> = new dTree(<?= self::jsString($treename) ?>);
				</script>
<?php
		}

		$val = -1;

		if (!$tree) {
			$tree = $this->print_resource(null, $object, $this->frm_o_o, $object, $depth, $alistflag, $func, false, $showurlflag);
		}

		if ($complex) {
?>

				<script>
<?php
			if (isset($gbl->__tmp_checkbox_value)) {
?>

					var __treecheckboxcount = <?=$gbl->__tmp_checkbox_value?>;
<?php
			}
		}
					
		$total = -1;
		print_time('tree');
		$this->print_tree($treename, $tree, $total, $val, $complex);
					
		if ($complex) {
?>

					document.write(<?=$treename?>); // security TT5: treename is JS-ident allow-listed
				</script>

			</div>
<?php
		}

		print_time('tree', "Tree", 2);
?>

			<form name="__treeForm" id="__treeForm" method="post" action="/display.php" accept-charset="utf-8">
				<input type="hidden" id="frm_accountselect" name="frm_accountselect" value="">
<?php
		$this->print_current_input_vars(array('frm_action', 'frm_subaction'));

		if (cse($this->frm_subaction, "confirm_confirm")) {
			$this->print_input("hidden", "frm_action", "update");
			$sub = $this->frm_subaction;
			$actionimg = "finish.gif";
			// Escaped tree action label (security NNN3).
			$actiontxt = htmlspecialchars((string) $login->getKeywordUc('finish'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		} else {
			$this->print_input("hidden", "frm_action", "updateform");
			$sub = $this->frm_subaction . "_confirm";
			$actionimg = "next.gif";
			$actiontxt = htmlspecialchars((string) $login->getKeywordUc('next'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}

		$this->print_input("hidden", "frm_subaction", "$sub");

		if (isset($gbl->__tmp_checkbox_value)) {
?>
				<br/>
				<input type="button" style="width: 100px; padding: 2px" onClick="treeStoreValue()" value="<?= $actiontxt ?>"/>
<?php
		}
?>

			</form>
		</div>
<?php
	}

	function print_tree($treename, $tree, &$total, $level, $complex = true)
	{
		$tlist = $tree->getList('tree');
		$open = $tree->open ? $tree->open : 'false';
		$open = 'false';

		// JS identifier only (security TT5).
		if (!is_string($treename) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $treename) !== 1) {
			$treename = '_kloxo_tree';
		}

		if ($tree->imgstr) {
			$total++;

			if ($complex) {
				$imgstrJs = self::jsString((string) $tree->imgstr);
				$urlJs = self::jsString((string) $tree->url);
				$imgJs = self::jsString((string) $tree->img);
				$helpJs = self::jsString((string) $tree->help);
				$altJs = self::jsString((string) $tree->alt);
?>

			<?= $treename ?>.add(<?= (int) $total ?>, <?= (int) $level ?>, <?= $imgstrJs ?>, <?= $urlJs ?>, '', 'mainframe', <?= $imgJs ?>, <?= $imgJs ?>, <?= $open ?>, <?= $helpJs ?>, <?= $altJs ?>);
<?php
			} else {
				for ($i = 0; $i < $level; $i++) {
					dprint("Hello\n");
?>

			&nbsp;
			<?= $imgstr ?>

			<br/>
<?php
				}
			}
		}

		$level = $total;

		if ($tlist) {
			foreach ($tlist as $t) {
				$this->print_tree($treename, $t, $total, $level, $complex);
			}
		}
	}

	function print_resource($tree, $object, $cgi_o_o, $toplevelobject, $depth, $alistflag, $func, $childobjectflag = false, $showurlflag = true)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!is_array($cgi_o_o)) {
			$cgi_o_o = array();
		}

		// MR -- TODO - also font-type

		$button_type = $login->getSpecialObject('sp_specialplay')->button_type;

		$bgcolor = null;

		$path = $bpath = get_image_path();

		$class = $object->getClass();

		if (!$tree) {
			$tree = createTreeObject('name', null, null, null, null, null, null);
			$level = -1;
		} else {
			$level = 1;
		}

		$cnl = $object->$func();

		$alist = null;

		if ($level != -1) {
			if ($childobjectflag) {
				$url = $this->getFullUrl("a=show&o=$class", $cgi_o_o);
				$num = kcount($cgi_o_o);
				$cgi_o_o[$num]['class'] = $class;
			} else {
				$urlname = $object->nname;
				$url = $this->getFullUrl("a=show&l[class]=$class&l[nname]=$urlname", $cgi_o_o);
				$num = kcount($cgi_o_o);
				$cgi_o_o[$num]['class'] = $class;
				$cgi_o_o[$num]['nname'] = $object->nname;
			}

			$open = 'false';
			$alist = null;
		} else {
			$url = $this->getFullUrl("a=show", $cgi_o_o);
			$alist = $object->createShowAlist($alist);
			$open = 'true';
		}

		$list = $object->createShowTypeList();

		foreach ($list as $k => $v) {
			$type = $object->$k;
			$vtype = $k;
		}

		if ($childobjectflag) {
			$img = $this->get_image($path, $class, "show", ".gif");
		} else {
			$img = $this->get_image($path, $class, "{$vtype}_v_$type", ".gif");
		}

		if (isset($object->status) && $object->status) {
			if ($object->isOn('status')) {
				$hstr = "and is Enabled";
				$status = 'on';
			} else {
				$hstr = "and is Disabled";
				$status = 'off';
			}

			$stimg = $this->get_image($path, $class, "status_v_" . $status, ".gif");
			// Escaped tree/toolbar imgstr (security AAA4).
			$imgstr = '<img height="8" width="8" src="'
				. htmlspecialchars((string) $stimg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="">';
		} else {
			$imgstr = null;
			$hstr = null;
		}

		$homeimg = $this->get_image($path, $class, "show", ".gif");

		if ($childobjectflag) {
			$name = $this->get_class_description($class);
			$name = $name[2];
		} else {
			$name = $object->getId();
		}

		$help = "$class <span style='color:blue'> $name </span> is of Type $type $hstr";
		$alt = lx_strip_tags($help);
		$inputstr = null;

		if (!$showurlflag) {
			$url = null;
		}

		$nameEsc = htmlspecialchars((string) $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$imgEsc = htmlspecialchars((string) $img, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$imgstr = "{$inputstr} <img src=\"{$imgEsc}\" width=\"14\" height=\"14\" alt=\"\">   {$imgstr} {$nameEsc}";

		if (isset($object->__v_message)) {
			$imgstr .= " " . $object->__v_message;
		}

		$pttr = createTreeObject($name, $img, $imgstr, $url, $open, $help, $alt);
		$tree->addToList('tree', $pttr);

		$childdepth = 1;
		$ppp = $object;

		//	dprintr($depth);

		if ($object !== $toplevelobject) {
			while ($ppp = $ppp->getParentO()) {
				if ($ppp === $toplevelobject) {
					break;
				}

				$childdepth++;
			}

			if ($depth && ($childdepth >= $depth)) {
				return null;
			}
		}

		if ($alist && $alistflag) {
			$open = 'false';
			$homeEsc = htmlspecialchars((string) $homeimg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$imgstr = "<img src=\"{$homeEsc}\" width=\"14\" height=\"14\" alt=\"\"> <span style=\"color:#55a\"><b>Functions</b></span> ";
			$ttr = createTreeObject($name, '', $imgstr, $url, $open, $help, $alt);
			$pttr->addToList('tree', $ttr);
			$this->print_resourcelist($ttr, $alist, null);
			$open = 'true';
		}

		foreach ((array)$cnl as $v) {
			$name = $object->getChildNameFromDes($v);

			if (cse($v, "_o")) {
				$c = null;

				if ($object->isRealChild($name)) {
					$c = $object->getObject($name);
				}

				if ($c) {
					$this->print_resource($pttr, $c, $cgi_o_o, $toplevelobject, $depth, $alistflag, $func, true, $showurlflag);
				}

				continue;
			}

			$img = $this->get_image($path, $name, "list", ".gif");
			$url = $this->getFullUrl("a=list&c=$name");
			$desc = $this->get_class_description($name);
			$printname = get_plural($desc[2]);
		//	$help = "Click to Show $printname";
			// Escaped tree help/alt (security NNN3).
			$help = htmlspecialchars(
				(string) $login->getKeywordUc('click_to_show') . ' ' . (string) $printname,
				ENT_QUOTES | ENT_SUBSTITUTE,
				'UTF-8'
			);
			$alt = $help;
			$npttr = $pttr;

			if ($object === $toplevelobject) {
				$open = 'true';
				$gbl->__navigmenu[$level + 2] = array('show', $object);
				$gbl->__navig[$level + 2] = $this->get_post_from_get($url, $__tpath, $__tpost);
				$imgEsc2 = htmlspecialchars((string) $img, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$printEsc = htmlspecialchars((string) $printname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$imgstr = "<img src=\"{$imgEsc2}\" width=\"20\" height=\"20\" alt=\"\">{$printEsc}";

				if (!$showurlflag) {
					$url = null;
				}

				$npttr = createTreeObject($name, $homeimg, $imgstr, $url, $open, $help, $alt);
				$pttr->addToList('tree', $npttr);

				if ($alistflag) {
					$open = 'false';
					$imgstr = 'Functions';
					$nttr = createTreeObject($name, $homeimg, $imgstr, $url, $open, $help, $alt);
					$npttr->addToList('tree', $nttr);
					$lalist = exec_class_method($name, 'createListAlist', $object, $name);
					$this->print_resourcelist($nttr, $lalist, null);
				}
			}

			$open = 'true';

			$filtername = $object->getFilterVariableForThis($name);

			$pagesize = (int)$login->issetHpFilter($filtername, 'pagesize') ? $login->gethpfilter($filtername, 'pagesize') : exec_class_method($class, "perPage");

			if (isset($sgbl->__var_main_resource) && $sgbl->__var_main_resource) {
				$cl = $object->getList($name);
				$count = kcount($cl);

				$halfflag = false;
			} else {
				$halfflag = true;
				$cl = $object->getVirtualList($name, $count);
			}

			if ($object->isVirtual($name)) {
				continue;
			}

			if ($cl) {
				//Setting $prev to -ll; this is done to initialize prev.
				if ($object === $toplevelobject && $login->getSpecialObject('sp_specialplay')->isOn('lpanel_group_resource') && $alistflag) {
					$prev = "-ll";

					foreach ($cl as $c) {
						if ($c->nname[0] != $prev[0]) {
							$imgstr = "<b>{$c->nname[0]} ....</b> ";
							$ttr = createTreeObject($name, $homeimg, $imgstr, $url, $open, $help, $alt);
							$npttr->addToList('tree', $ttr);
						}

						$prev = $c->nname;
						$this->print_resource($ttr, $c, $cgi_o_o, $toplevelobject, $depth, $alistflag, $func, false, $showurlflag);
					}

				} else {
					foreach ($cl as $c) {
						$this->print_resource($npttr, $c, $cgi_o_o, $toplevelobject, $depth, $alistflag, $func, false, $showurlflag);
					}
				}

				if ($halfflag && $count > $pagesize) {
					$url = $this->getFullUrl("a=list&c=$name", $cgi_o_o);
					$ttr = createTreeObject($name, $homeimg, "More (Showing $pagesize of $count)", $url, $open, $help, $alt);
					$npttr->addToList('tree', $ttr);
				}
			}
		}

		// At the top client Make all the children virtual..
		// This assures that after viewing resources, the cache doesn't hogg the system.
		return $tree;
	}

	function getMenuDescrString($img, $descr, $endimg = null)
	{
		// Escaped menu HTML (security AAA4).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$endstr = null;
		$imgstr = null;

		if ($endimg) {
			$endstr = '<td> <img src="' . $esc($endimg) . '" alt=""> </td> <td width="4"> &nbsp; </td> ';
		}

		if ($img) {
			$imgstr = '<img width="14" height="14" src="' . $esc($img) . '" alt=""> ';
		}

		// hack hack using the hilite class ( the lighter one for images.. and the image class is used for hilite)
		$string = '<table width="100%" cellpadding="0" cellspacing="0"> <tr> '
			. '<td valign="middle" align="center" style="padding:0" height="25" nowrap width="30" class="menuhilite"> '
			. "{$imgstr} </td> <td style=\"size:7pt\" width=\"100%\">&nbsp;&nbsp;<span style=\"size:8pt\">"
			. $esc($descr) . '</span> '
			. "</td> {$endstr} </tr></table> ";

		return $string;
	}

	function print_resourcelist($tree, $alist, $base)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$skindir = $login->getSkinDir();

		$image = null;
		$open = 'false';
		$help = null;
		$alt = null;

		foreach ((array)$alist as $k => $a) {
			if (is_array($a)) {
				if ($k === 'home') {
					continue;
				}

				if (csb($k, "__title")) {
					$open = 'false';
					$a = strtil($a, "(");
					$a = strtil($a, "[");
					$ttr = createTreeObject($name, $image, $a, '', $open, $help, $alt);
					$tree->addToList($ttr);

					continue;
				}

				$desc = get_plural($k);
				$image = "$skindir/browse.gif";
				$endimg = "$skindir/right_point.gif";

				$desc = "$desc";
				$open = 'false';
				$help = $desc;
				$alt = lx_strip_tags($help);

				$ttr = createTreeObject('name', $image, $desc, null, $open, $help, $alt);
				$tree->addToList('tree', $ttr);

				foreach ($a as $nk => $nv) {
					$nv = $this->getFullUrl($nv, $base);
					$this->print_ressingle($ttr, $nv);
				}
			}
		}

		foreach ((array)$alist as $k => $a) {
			if ($k === 'home') {
				continue;
			}

			if (csb($k, "__title")) {
				$open = 'false';
				$a = strtil($a, "(");
				$a = strtil($a, "[");
				$a = strtil($a, ":");
				$a = strtil($a, ":");
				$ttr = createTreeObject('name', $image, $a, null, $open, $help, $alt);
				$tree->addToList('tree', $ttr);
				continue;
			}

			if (is_array($a)) {
				//
			} else {
				if (!csb($k, "__v_")) {
					$a = $this->getFullUrl($a, $base);

					if (isset($ttr)) {
						$this->print_ressingle($ttr, $a);
					} else {
						$this->print_ressingle($tree, $a);
					}
				}
			}
		}
	}

	function print_ressingle($tree, $url, $psuedourl = null, $target = null, $nameflag = false)
	{
		$img_path = get_image_path();
		$buttonpath = $iconpath = $img_path;

		$descr = $this->getActionDetails($url, $psuedourl, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);

		$desc = $descr[2];

		if ($nameflag) {
			$desc = $descr[2] . "  ($__t_identity)";
		}

		$help = $descr[2];

		$alt = lx_strip_tags($help);
		$help = $this->get_action_or_display_help($help, "action");

		$open = 'false';
		$name = $file . "_" . $name;

		// Hack hack... Just not setting frame for navigation menus. THis is not the way to do it.
		// a flag should be passed... is the correct way...
		// Escaped tree label (security AAA4).
		$imgstr = '<img src="' . htmlspecialchars((string) $image, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
			. '" width="14" height="14" alt="">'
			. htmlspecialchars((string) $descr[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$ttr = createTreeObject($name, $image, $imgstr, $url, $open, $help, $alt);
		$tree->addToList('tree', $ttr);
	}

	function print_menulist($name, $alist, $base, $type)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Allow-listed menu var name (security FFF3).
		$nameJs = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $name) ? (string) $name : 'navig';
		$name = $nameJs;

		$skindir = $login->getSkinDir();

		foreach ((array)$alist as $k => $a) {
			if (is_array($a)) {
				continue;

				if ($k === 'home') {
					continue;
				}
				if ($this->is_special_url($a)) {
					continue;
				}


				if (csb($k, "__title")) {
					continue;
				}

				$desc = get_plural($k);
				$menuimg = "$skindir/browse.gif";
				$endimg = "$skindir/right_point.gif";

				$desc = "<span style=font-weight:bold>$desc</span>";
				$mnu = $this->getMenuDescrString($menuimg, $desc, $endimg);
				$kJs = preg_replace('/[^A-Za-z0-9_]/', '', (string) $k) ?: 'k';

?>

			window.<?= $nameJs ?><?= $kJs ?> = new Menu(<?= json_encode($mnu, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, 100);
<?php

				foreach ($a as $nk => $nv) {
					$nv = $this->getFullUrl($nv, $base);
					$this->print_pmenu("$name$k", $nv);
				}
			}
		}

?>

			window.<?= $nameJs ?> = new Menu(<?= json_encode($nameJs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>,130);
<?php

		if ($type === 'slist') {
			$aa = $this->getFullUrl('a=show', $base);
			$this->print_pmenu($name, $aa);
		}

		foreach ((array)$alist as $k => $a) {
			if (!strcmp($k, 'home')) {
				continue;
			}

			if ($this->is_special_variable($a)) {
				continue;
			}

			if (csb($k, "__title")) {
				continue;
			}

			if (is_array($a)) {
				// Dont print property etc...
				continue;

				$aa = $this->getFullUrl($a[0], $base);
?>

				<?= $name ?>.addMenuItem(<?= $name ?><?= $k ?>, frame1+"<?= $aa ?>", 'Properties', 'mainframe');
<?php
			} else {
				// Hack hack...  NOt showing addforms in the top Menu... Also not showing in the tree view..
				if (csa(strtolower($a), "addform") || (csa(strtolower($a), 'update') && !csa(strtolower($a), 'updateform'))) {
					continue;
				}

				if (!csb($k, "__v_")) {
					$a = $this->getFullUrl($a, $base);
					$this->print_pmenu($name, $a);
				}
			}
		}
	}

	function print_pmenu($menu, $url, $psuedourl = null, $target = null, $nameflag = false)
	{
		global $gbl, $sgbl, $login;

		// Allow-listed menu id + json-encoded args (security DDD3).
		$menuJs = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $menu) ? (string) $menu : 'navig';

		$img_path = get_image_path();
		$buttonpath = $iconpath = $img_path;

		if (csb($url, "__blank|")) {
			$url = substr($url, 8);
			$image = $buttonpath . "/delete.gif";
			$string = $this->getMenuDescrString($image, $url);
?>

			<?= $menuJs ?>.addMenuItem(<?= json_encode($string, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, "", "0", "There is No History at this Point.", "0");
<?php

			return;
		}

		$descr = $this->getActionDetails($url, $psuedourl, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);

		$desc = $descr[2];

		if ($nameflag) {
			$desc = $descr[2] . "  ($__t_identity)";
		}

		$help = $descr[3];

		$help = $this->get_action_or_display_help($help, "action");

		$name = $file . "_" . $name;

		/// Hack hack... Just not setting frame for navigation menus.
		//THis is not the way to do it. a flag should be passed... is the correct way...
		$frame = null;
		$string = $this->getMenuDescrString($image, $desc);
		$stringJs = json_encode($string, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$urlJs = json_encode((string) $url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$helpJs = json_encode((string) $help, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		if (csb($menu, 'navig') || csb($menu, 'hist')) {
			$action = 'window.location=' . json_encode((string) $url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';';
?>

			<?= $menuJs ?>.addMenuItem(<?= $stringJs ?>, <?= json_encode($action, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, "0", <?= $helpJs ?>, "0");
<?php
		} else {
?>

			<?= $menuJs ?>.addMenuItem(<?= $stringJs ?>, frame1+<?= $urlJs ?>, "0", <?= $helpJs ?>, "0");
<?php
		}
	}

	function getUrl()
	{
		$url = ($_SERVER["HTTPS"] != 'on') ? 'http://' . $_SERVER["SERVER_HOST"] : 'https://' . $_SERVER["SERVER_HOST"];
		$url .= ($_SERVER["SERVER_PORT"] !== 80) ? ":" . $_SERVER["SERVER_PORT"] : "";

	//	$url .= $_SERVER["REQUEST_URI"];

		return $url;
	}

	function print_real_beginning()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$skin_name = $login->getSpecialObject('sp_specialplay')->skin_name;

		$as_simple_skin = $login->getSpecialObject('sp_specialplay')->isOn('simple_skin');

		// Hex-only skin colour (security FFF1).
		$skin_color = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
		if ($skin_color === '' || (strlen($skin_color) !== 3 && strlen($skin_color) !== 6 && strlen($skin_color) !== 8)) {
			$skin_color = 'aaa';
		}

		$skin_dir = $login->getSkinDir();

	//	$lightskincolor = $login->getSkinColor();
		$lightskincolor = "818fb0";

		$syncserver = $login->syncserver;
		$userid = $login->getId();

		if ($skin_name === 'feather') {
			$func = "onLoad=\"lxLoadBody();\"";
		} else {
			$func = "";
		}

		if ($sgbl->isBlackBackground()) {
			$bodycolor = "000";
		}

		if ($skin_name === 'simplicity') {
			$skin_background = $login->getSpecialObject('sp_specialplay')->skin_background;
			$bodybackground = "url(/theme/background/{$skin_background}) center; background-size: cover; background-attachment: fixed";
			$bodycolor = "ffffff";
		} else {
			$bodybackground = "";
			if ($as_simple_skin) {
				$bodycolor = $lightskincolor;
			} else {
				$bodycolor = "fff";
			}
		}
?>

<?php
		if ($skin_name === 'simplicity') {
?>
<?php
			// Atlas needs to know whether the metrics endpoint (admin only) may be polled.
			$atlasIsAdmin = (is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin()) ? '1' : '0';
			$atlasUser = (is_object($login) && isset($login->nname)) ? (string) $login->nname : '';
?>
		<body class="atlas" data-at-admin="<?= $atlasIsAdmin ?>" data-at-user="<?= htmlspecialchars($atlasUser, ENT_QUOTES, 'UTF-8') ?>" <?= $func ?>>
<?php
		} else {
?>
		<body <?= $func ?> style="background:#<?= $bodycolor ?> <?= $bodybackground ?>;">
<?php
		}
		if ($skin_name === 'simplicity') {
			if (file_exists("./login/images/user-logo.png")) {
?>
			<div class="div_fixed_logo_left"><img src="./login/images/user-logo.png" height="40"/></div>
<?php
			}

			$simplicity_topbar_left =getLinkCustomfile(getcwd() . $skin_dir, "topbar_left.php");
			$simplicity_menu = getLinkCustomfile(getcwd() . $skin_dir, "menu.php");
			$simplicity_topbar_right =getLinkCustomfile(getcwd() . $skin_dir, "topbar_right.php");
?>
			<div class="div_fixed_top shadow_all">
<?php
			try {
				include_once "{$simplicity_topbar_left}";
			} catch (Throwable $e) {
				log_log("error", "simplicity topbar_left: " . $e->getMessage());
			}
			try {
				include_once "{$simplicity_topbar_right}";
			} catch (Throwable $e) {
				log_log("error", "simplicity topbar_right: " . $e->getMessage());
?>
				<div class="div_fixed_right">
					<div id="div_status" class="div_header_message">&nbsp;Status&nbsp;</div>
					<a href="#" onClick="toggleVisibilityById('mmm'); return false;"><div id="div_showhide" class="div_header_message">&nbsp;Show/Hide&nbsp;</div></a>
					<div id="clock_div" class="div_header_message">&nbsp;<?= date('H:i:s') ?>&nbsp;</div>
				</div>
<?php
			}
			try {
				include_once "{$simplicity_menu}";
			} catch (Throwable $e) {
				log_log("error", "simplicity menu: " . $e->getMessage());
?>
			<div class="div_menu">
				<a href="/display.php?frm_action=show" style="color:#fff;padding:0 8px">Home</a>
				<a href="javascript:if (confirm('Do You Really Want To Logout?')) { location = '/lib/php/logout.php'; }" style="color:#fff;padding:0 8px">Logout</a>
			</div>
<?php
			}
?>
			</div>
			<script>if (window.AtlasChrome) { window.AtlasChrome.boot(); }</script>
<?php
			$kloxo_logo = '/login/images/kloxo.png';
			$kloxo_logo_abs = getcwd() . '/login/images/kloxo.png';
			if (is_file($kloxo_logo_abs)) {
				$kloxo_logo .= '?v=' . (int) filemtime($kloxo_logo_abs);
			}
?>
			<div class="div_fixed_logo_right"><a href="https://kloxocp.invalid" title="Kloxo CP"><img src="<?= htmlspecialchars($kloxo_logo, ENT_QUOTES) ?>" height="50" alt="Kloxo CP"/></a></div>
<?php
		}

		if (($as_simple_skin) || ($skin_name === 'simplicity')) {
			if ($skin_name === 'simplicity') {
				$mmmclass = 'div_mmm_simplicity';
			} else {
				$mmmclass = 'div_mmm_feather shadow_all';
			}
?>

			<div id="mmm" class="<?= $mmmclass ?>">
<?php
		}

		return;
	}

	function print_splash_js_function()
	{
?>

		<script>
			function coverScreen(flag) {
				var coverob = document.getElementById('coverscreen');

				if (!coverob) {
					return;
				}

				var x, y;

				if (self.innerHeight) {
					x = self.innerWidth;
					y = self.innerHeight;
				} else if (document.documentElement && document.documentElement.clientHeight) {
					x = document.documentElement.clientWidth;
					y = document.documentElement.clientHeight;
				} else if (document.body) {
					x = document.body.clientWidth;
					y = document.body.clientHeight;
				}

				x = x - 20;

				coverob.style.zIndex = 2;
				coverob.style.position = 'absolute';
				coverob.style.left = 0;
				coverob.style.top = 0;
				coverob.style.width = x;
				coverob.style.height = y;

				if (!flag) {
					coverob.style.display = 'none';
					coverob.style.visibility = 'hidden';
				} else {
					coverob.style.display = 'block';
					coverob.style.visibility = 'visible';
				}
			}

			function splashScreen(flag) {
				var splashob = document.getElementById('splashscreen');

				if (!splashob) {
					return;
				}

				var x, y;

				if (self.innerHeight) {
					x = self.innerWidth;
					y = self.innerHeight;
				} else if (document.documentElement && document.documentElement.clientHeight) {
					x = document.documentElement.clientWidth;
					y = document.documentElement.clientHeight;
				} else if (document.body) {
					x = document.body.clientWidth;
					y = document.body.clientHeight;
				}

				var top = 0;
				var left = x - 215;
				if (left <= 0) {
					left = 5;
				}

				if (flag) {
					splashob.style.visibility = 'visible';
					splashob.style.display = 'block';
				} else {
					splashob.style.visibility = 'hidden';
					splashob.style.display = 'none';
				}

				splashob.style.zIndex = 5;
				splashob.style.left = left + "px";
				splashob.style.top = top + "px";
				splashob.style.position = 'absolute';
			}
		</script>
<?php
	}

	function print_splash()
	{
	/*
			// MR -- it's only for 'default' skin
?>

			<script>
				if (top.topframe && typeof top.topframe.changeLogo == 'function') {
					top.topframe.changeLogo(1);
				}
			</script>

<?php
	*/
	}

	function print_start()
	{
		global $gbl, $sgbl, $login;

		$img_path = $login->getSkinDir();
		$tbg = $img_path . "/images/lp_bg.gif";
		$imgbordermain = $img_path . "/images/top_line_medium.gif";

		// MR -- move to <head>
	//	$this->print_include_jscript();

		if ($login->getSpecialObject('sp_specialplay')->skin_name === 'feather') {
			$bgcolor = "bgcolor=#fff";
		} else {
			$bgcolor = "";
		}
	}

	function fix_post_pre_stuff($key)
	{
		$val = $this->__http_vars[$key];
		$realname = substr($key, strlen('frm_'));
		$prevar = 'frm_pre_' . $realname;

		if ($this->frmiset($prevar)) {
			$val = $this->gfrm($prevar) . $val;
		}

		$prevar = 'frm_post_' . $realname;

		if ($this->frmiset($prevar)) {
			$val .= $this->gfrm($prevar);
		}

		return $val;
	}

	function do_modify_obj($cobj)
	{
		$class = strtolower(get_class($cobj));
	}

	function modify_object($cobj)
	{
		$this->do_modify_obj($cobj);
		$cobj->dbaction = "modify";
	}

	function print_about()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$img_path = $login->getSkinDir();

		$tbg = $img_path . "/images/lp_bg.gif";

		$imgbordermain = $img_path . "/images/top_line.gif";

		$icondir = get_image_path();
?>

		<table cellpadding=0 cellspacing=0>
			<tr>
				<td><img src='<?= $icondir ?>/aboutus.jpg'></td>
			</tr>
		</table>
<?php
	}

	function print_end()
	{
		global $gbl, $sgbl, $login;

		$img_path = $login->getSkinDir();
		$tbg = $img_path . "/images/lp_bg.gif";

		$imgbordermain = $img_path . "/images/top_line.gif";

		return;
	}

	function print_sortby($parent, $class, $unique_name, $sortby, $descr)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$filtername = $parent->getFilterVariableForThis($class);

		$desc = $descr[2];

		$help = $descr['help'];

		$alt = lx_strip_tags($help);
		$url = $_SERVER['PHP_SELF'];

		if (!$desc) {
			// Type-b icon stubs (pvview_f, check_dns_f, …) have no title; do not
			// fall back to the field name or the class ("domain").
			if (!isset($descr[0]) || !is_string($descr[0]) || !char_search_a($descr[0], "b")) {
				$desc = ucfirst($sortby);
			}
		}

		$help = str_replace('"', '', $help);
		$help = str_replace("'", "", $help);

		if (char_search_a($descr[0], "b") || char_search_a($descr[0], "S")) {
			// hack...
			if (!$alt) {
				$d = $alt;
			} else {
				$d = $desc;
			}
?>

			<span class="tableheadtext" onmouseover="changeContent('help',<?= self::jsString('<b>Message </b>: <br /> <br /> ' . (string) $help) ?>)" onmouseout="changeContent('help','helparea')"> <?= $d ?> </span>
<?php
			return;
		}

		$fil = $login->getHPFilter();
		$sortdir = null;
		$nsortby = null;

		if (isset($fil[$filtername]['sortby'])) {
			$nsortby = $fil[$filtername]['sortby'];
		}

		if (isset($fil[$filtername]['sortdir'])) {
			$sortdir = $fil[$filtername]['sortdir'];
		}

		if ($nsortby === $sortby) {
			$sortdir = ($sortdir === "desc") ? "asc" : "desc";
		}

		// Allow-listed form id + escaped label (security EEE3).
		$formname = 'lpform_' . preg_replace('/[^A-Za-z0-9_]/', '', (string) $unique_name . (string) $sortby);
		if ($formname === 'lpform_') {
			$formname = 'lpform_sort';
		}
		$urlEsc = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$altEsc = htmlspecialchars((string) $alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$descEsc = htmlspecialchars((string) $desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$filterEsc = htmlspecialchars((string) $filtername, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$sortbyEsc = htmlspecialchars((string) $sortby, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$sortdirEsc = htmlspecialchars((string) $sortdir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

?>

		<form name="<?= $formname ?>" method="get" action="<?= $urlEsc ?>" accept-charset="utf-8">
			<?= $this->print_current_input_vars(array('frm_hpfilter')) ?>

			<input type="hidden" id="frm_hpfilter[<?= $filterEsc ?>][sortby]" name="frm_hpfilter[<?= $filterEsc ?>][sortby]" value="<?= $sortbyEsc ?>">
			<input type="hidden" id="frm_hpfilter[<?= $filterEsc ?>][sortdir]" name="frm_hpfilter[<?= $filterEsc ?>][sortdir]" value="<?= $sortdirEsc ?>">
		</form>

		<span title="<?= $altEsc ?>"><a class="tableheadtext" href="javascript:document.<?= $formname ?>.submit()"><?= $descEsc ?> </a> </span>
<?php
	}

	function print_search($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (strtolower((string)$class) !== 'ffile'
			&& strtolower((string)$class) !== 'tickethistory'
			&& strtolower((string)$class) !== 'dns_record_a'
			&& (kloxo_skip_find_class($class)
			|| (is_object($parent) && kloxo_skip_find_class($parent->getClass())))) {
			return;
		}

		$skin_name = $login->getSpecialObject('sp_specialplay')->skin_name;
		$button_type = $login->getSpecialObject('sp_specialplay')->button_type;

		$url = $_SERVER['PHP_SELF'];
		$gen_image_path = get_general_image_path();
		$btnpath = $gen_image_path . "/icon/";

		$filtername = $parent->getFilterVariableForThis($class);
		// Escaped search toolbar fields (security LLL4 / MMM1).
		$filternameEsc = htmlspecialchars((string) $filtername, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$urlEsc = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$searchCsrf = htmlspecialchars((string) getCSRFToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$showallKw = htmlspecialchars((string) $login->getKeywordUc('showall'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$blackstyle = null;

		if ($sgbl->isBlackBackground()) {
			$blackstyle = "style='background:black;color:gray;border:1px solid gray;'";
		}

		$value = null;

		if ($login->issetHpFilter($filtername, 'searchstring')) {
			$value = $login->getHPFilter($filtername, 'searchstring');
		}
		$valueEsc = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		if ($button_type !== 'image') {
			$search_text = "<span title='Search' class='if16'>&#xf0c5;</span>";
			$showall_text = "<span title=\"{$showallKw}\" class='if16'>&#xf480;</span>";
		} else {
			$showallimg = htmlspecialchars("$btnpath/showall_b.gif", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$searchimg = htmlspecialchars("$btnpath/search_b.gif", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

			$search_text = "<img border='0' alt='Search' title='Search' name='search' src='{$searchimg}' height='15' width='15' " .
				"onMouseOver=\"changeContent('help','search');\" onMouseOut=\"changeContent('help','helparea');\">";
			$showall_text = "<img alt='{$showallKw}' title=\"{$showallKw}\" name='showall' " .
				"src='{$showallimg}' onMouseOver=\"changeContent('help','showall');\" onMouseOut=\"changeContent('help','helparea');\">";
		}

?>

		<table width="100%" border="0" cellpadding="0">
			<tr>
				<td>
					<table width="100%" cellpadding="0" cellspacing="0" border="0">
						<tr>
							<td width="60%">&nbsp;</td>
							<td height="22" width="40%" align="right">
								<table cellpadding="0" cellspacing="0" border="0" width="200">
									<tr>
										<td width="10" height="22"></td>
										<td height="22">
											<form name="lpform_search" method="post" action="<?= $urlEsc ?>" onsubmit="return checksearch(this,1);" accept-charset="utf-8">
												<input type='hidden' name='frm_token' value='<?= $searchCsrf ?>'>
												<?= $this->print_current_input_var_unset_filter($filtername, array('sortby', 'sortdir', 'pagenum')) ?>

												<?= $this->print_current_input_vars(array("frm_hpfilter")) ?>

												<input <?= $blackstyle ?> type="text" name="frm_hpfilter[<?= $filternameEsc ?>][searchstring]" value="<?= $valueEsc ?>" class='searchbox' size="18">
											</form>
										</td>
										<td width="10" height="22">&nbsp;</td>
										<td height="22" width="20"><a href='javascript:document.lpform_search.submit()'><?=$search_text;?></a></td>
										<td width="30" height="22">&nbsp;&nbsp;&nbsp;</td>
										<td width="70">
											<form name="lpform_showall" method="post" action="<?= $urlEsc ?>" accept-charset="utf-8">
												<input type='hidden' name='frm_token' value='<?= $searchCsrf ?>'>
												<?= $this->print_current_input_vars(array("frm_hpfilter")) ?>

												<input type="hidden" id="frm_clear_filter" name="frm_clear_filter" value="true">
												<table cellpadding="0" cellspacing="0" border="0" width="100%">
													<tr>
														<td width="31%" align="center" nowrap>&nbsp;<a href="javascript:document.lpform_showall.submit();"><?=$showall_text;?></a></td>
													</tr>
													<tr>
														<td width="69%" nowrap>&nbsp;<a href="javascript:document.lpform_showall.submit();" onMouseOver="changeContent('help','showall');" onMouseOut="changeContent('help','helparea');"><span class="small"><?= $showallKw ?></span></a></td>
													</tr>
												</table>
											</form>
										</td>
									</tr>
								</table>
							</td>
						</tr>
					</table>

				</td>
			</tr>
		</table>
<?php
	}

	function getClass()
	{
		return 'Html';
	}

	// 7th arg is the tab URL (legacy name was formname; security AAA2).
	function printTabForTabButton($key, $linkflag, $height, $imageheight, $sel, $imgbg, $url, $name, $imagesrc, $descr, $check)
	{
		global $gbl, $sgbl, $login;

		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$help = isset($descr['help']) ? (string) $descr['help'] : '';
		$label = isset($descr[2]) ? (string) $descr[2] : '';
		$imgstr = null;

		if ($imagesrc) {
			$imgstr = '<img width="' . $esc($imageheight) . '" height="' . $esc($imageheight)
				. '" src="' . $esc($imagesrc) . '" alt="">';
		}

		if ($linkflag) {
			if ($login->getSpecialObject('sp_specialplay')->isOn('enable_ajax') && csb($key, '__v_dialog')) {
				$displaystring = '<span title="' . $esc($help) . '"> ' . $esc($label) . ' </span>';
			} else {
				$displaystring = '<span title="' . $esc($help) . '"> <a href="'
					. $esc($url) . '">' . $esc($label) . '</a> </span>';
			}

		} else {
			$displaystring = '<span title="You don\'t have permission">' . $esc($label) . ' </span>';
		}

		if ($check) {
?>

			<td height="34" wrap class="alink" style='cursor: pointer; padding:3px 0 0 0; vertical-align:middle'><?= $imgstr ?> </td>
			<td height="<?= $height ?>" nowrap class="alink" style='cursor: pointer; padding:3px 0 0 0; vertical-align:middle'><span size=-1><?= $displaystring ?>
			</td>
<?php
		} else {
?>

			<td height="34" wrap class='alink' style='cursor: pointer; background: #edc; padding:3px 0 0 0; vertical-align:middle'><?= $imgstr ?> </td>
			<td height="<?= $height ?>" nowrap class='alink' style='cursor: pointer; background: #edc; padding:3px 0 0 0; vertical-align:middle'><span size=-'1'><?= $displaystring ?></td>
<?php
		}
	}

	function print_content_begin()
	{
		global $gbl, $sgbl, $login;

		$skin_name = 'simplicity';
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && !empty($sp->skin_name)) {
					$skin_name = (string) $sp->skin_name;
				}
			}
		} catch (Throwable $e) {
		}

		// MR -- trouble for height if using div-div; so change to div-table
?>

	<div id="content_wrapper" class="div_content">
<?php
		if ($skin_name === 'simplicity') {
?>
		<div class="verb4">
<?php
			try {
				print_navigation(isset($gbl->__navig) ? $gbl->__navig : array());
			} catch (Throwable $e) {
				log_log("error", "print_navigation: " . $e->getMessage());
			}
?>
		</div>
<?php
		}
?>
		<table class="tbl_content_content">
			<tr>
				<td class="td_top_align" style="width:100%;">
<?php
	}

	function print_content_end()
	{
?>
				</td>
			</tr>
		</table>
	</div>
<?php

	}

	function print_favorites()
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Quoted attrs + escaped text (security YY1 / YY4). Prefer frame_left
		// per-item createSubMenu (YY2); this HTML path stays for any other caller.
		$back = $login->getSkinDir();
		$list = $this->get_favorite("ndskshortcut");
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};

		$res = '';

		foreach ((array) $list as $l) {
			if (!is_array($l)) {
				continue;
			}
			$ttype = isset($l['ttype']) ? (string) $l['ttype'] : '';
			if ($ttype === 'separator') {
				$res .= '<tr valign="top" style="border-width:1px; background:url('
					. $esc($back) . '/a.gif);"><td></td></tr>';
				continue;
			}

			$_t_image = isset($l['_t_image']) ? (string) $l['_t_image'] : '';
			$url = isset($l['url']) ? (string) $l['url'] : '';
			$target = isset($l['target']) ? (string) $l['target'] : 'mainframe';
			if ($target !== '_blank' && $target !== 'mainframe') {
				$target = 'mainframe';
			}
			$__t_identity = isset($l['__t_identity']) ? (string) $l['__t_identity'] : '';
			$ac_descr = isset($l['ac_descr']) ? $l['ac_descr'] : array();
			$descr2 = (is_array($ac_descr) && isset($ac_descr[2])) ? (string) $ac_descr[2] : '';
			// get_favorite already runs kloxo_html on str; keep as HTML text.
			$str = isset($l['str']) ? (string) $l['str'] : '';
			$tag = isset($l['tag']) ? (string) $l['tag'] : '';
			$title = $esc($descr2 . ' for ' . $__t_identity);

			$res .= '<tr valign="top" style="border-width:1px; background:url('
				. $esc($back) . '/a.gif);"><td>'
				. '<span title="' . $title . '">'
				. '<img width="16" height="16" src="' . $esc($_t_image) . '"> '
				. '<a href="' . $esc($url) . '" target="' . $esc($target) . '">'
				. $str . ' ' . $esc($tag) . '</a></span></td></tr>';
		}

		return $res;
	}

	function get_favorite($class)
	{
		global $gbl, $sgbl, $login;

		$shortcut = $login->getVirtualList($class, $count);

		$res = null;
		$ret = null;
		$iconpath = get_image_path();

		if ($shortcut) {
			foreach ($shortcut as $k => $h) {
				if (!is_object($h)) {
					continue;
				}

				if ($h->isSeparator()) {
					$res['ttype'] = 'separator';
					$ret[] = $res;
					continue;
				}

				$res['ttype'] = 'favorite';

				$url = base64_decode($h->url);

				// If the link is from kloxo, it shouldn't throw up a lot of errors. Needs to fix this properly..
				$ac_descr = $this->getActionDetails($url, null, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);

				if ($sgbl->isHyperVM() && $h->vpsparent_clname) {
					$url = kloxo::generateKloxoUrl($h->vpsparent_clname, null, $url);
					$tag = "(l)";
				} else {
					$tag = null;
				}

				if (isset($h->description)) {
					$str = $h->description;
				} else {
					$str = "$ac_descr[2] $__t_identity";
				}

				$fullstr = $str;

				if (strlen($str) > 18) {
					$str = substr($str, 0, 18);
					$str .= "..";
				}

				$str = kloxo_html($str);
				$target = "mainframe";

				if (is_object($h) && $h->isOn('external')) {
					$target = "_blank";
				}

				$vvar_list = array(
					'_t_image' => $_t_image, 
					'url' => $url, 
					'target' => $target, 
					'__t_identity' => $__t_identity, 
					'ac_descr' => $ac_descr, 
					'str' => $str, 
					'tag' => $tag, 'fullstr' => $fullstr
				);

				foreach ($vvar_list as $k => $v) {
					$res[$k] = $v;
				}

				$ret[] = $res;
			}
		}

		return $ret;
	}

	function get_quick_action_list($object)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$class = $object->getClass();

		$object->createShowAlist($alist);

		foreach ($alist as $k => $v) {
			if (csb($k, "__title")) {
				$nalist[$k] = $v;
				continue;
			}

			if ($this->is_special_url($v)) {
				continue;
			}

			if (csa($v, "a=update&")) {
				continue;
			}

			if ($object->isLogin()) {
				$nalist[$k] = $this->getFullUrl($v);
			} else {
				$nalist[$k] = $this->getFullUrl("j[class]=$class&j[nname]=__tmp_lx_name__&$v");
			}
		}

		return $nalist;
	}

	function get_expand_url()
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Never throw from here: print_action_block calls this before any
		// Domain Home / dashboard section HTML. A failed sp_specialplay load
		// (security-wave get()/unserialize hardenings) used to blank every tile.
		$skindir = '/theme/skin/simplicity/default/';
		$skin_name = 'simplicity';
		try {
			if (is_object($login) && method_exists($login, 'getSkinDir')) {
				$got = (string) $login->getSkinDir();
				if ($got !== '') {
					$skindir = $got;
				}
			}
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && !empty($sp->skin_name)) {
					$skin_name = (string) $sp->skin_name;
				}
			}
		} catch (Throwable $e) {
			$skin_name = 'simplicity';
		}

		if ($skin_name !== 'simplicity') {
			$skindirEsc = htmlspecialchars($skindir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

			return "url({$skindirEsc}/images/expand.gif)";
		}

		return '';
	}

	/**
	 * Safe skin button_type for tile rendering. Defaults to font — never throws.
	 */
	function kloxo_button_type(): string
	{
		global $login;

		$button_type = 'font';
		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && !empty($sp->button_type)) {
					$button_type = (string) $sp->button_type;
				}
			}
		} catch (Throwable $e) {
			$button_type = 'font';
		}

		return $button_type !== '' ? $button_type : 'font';
	}

	/** Safe enable_ajax flag — never throws. */
	function kloxo_ajax_enabled(): bool
	{
		global $login;

		try {
			if (is_object($login) && method_exists($login, 'getSpecialObject')) {
				$sp = $login->getSpecialObject('sp_specialplay');
				if (is_object($sp) && method_exists($sp, 'isOn')) {
					return $sp->isOn('enable_ajax');
				}
			}
		} catch (Throwable $e) {
		}

		return false;
	}
}

