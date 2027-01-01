<?php

ignore_user_abort(true);

include_once "lib/html/displayinclude.php";
// include_once "lib/html/include.php";

function __ac_desc_desktop($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$skindir = $login->getSkinDir();
	// Hex-only skin colour (security EEE1).
	$col = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
	if ($col === '' || (strlen($col) !== 3 && strlen($col) !== 6 && strlen($col) !== 8)) {
		$col = 'aaa';
	}

	$imgpath = get_image_path();

	$sel = "des";
	$a = $ghtml->print_domcollapse($sel);
	$history = $login->dskhistory;
	$history = array_reverse($history);
	$shortcut = $login->dskshortcut_a;
	$shediturl = $ghtml->getFullUrl('a=list&c=dskshortcut_a');
	$ghtml->print_message();

?>

	<table cellpadding="0" width="90%" cellspacing="1" style='border:1px solid #<?= $col ?>; background:#fffafa;'>
		<tr></tr>
		<tr height="50">
			<td align="center">
				<form name="desktopsearch" method="get" action="/display.php" accept-charset="utf-8">
<?php

					$ghtml->print_input("hidden", "frm_action", "desktop");

?>

					<table cellpadding="0" cellspacing="0">
						<tr>
							<td>
<?php
								$ghtml->print_input("text", "frm_desksearch", $ghtml->frm_desksearch);
?>

				</form>
			</td>
			<td><a href="javascript:document.desktopsearch.submit()"> <img src="theme/general/icon/search_b.gif">
					Search </a> </td>
		</tr>
	</table>

	<table width="90%" cellpadding="0" valign="top" cellspacing="20" height="200">
		<tr>
			<td valign=top>
<?php
				$iconpath = get_image_path();
?>

				<div id="debug"></div>
				<div id="boundary">
					<div id="content">
						<h2 class="expanded" align="center" onMouseover="this.style.background='url(<?=$skindir?>/onexpand.gif)'" onMouseout="this.style.background='url(<?=$skindir?>/expand.gif)'"><code>History</code>
						</h2>
						<table cellpadding="0" cellspacing="0" style="background:#f0f0f0;">
<?php
							$count = 0;

							foreach ($history as $k => $h) {
								if ($h == 1) {
									$h = null;
								} else {
									$h = lxgettimewithoutyear($h);
								}

								$count++;
								$ac_descr = $ghtml->getActionDetails($k, null, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);
								$des = "$ac_descr[2] for $__t_identity ($h)";
?>

								<tr valign="center" style="background:#f0f0f0;height:25px" onMouseover="this.style.background='url(<?=$skindir?>/a.gif)'" onMouseout="this.style.background='url(<?=$skindir?>/b.gif)'">
									<td style="padding:0 0 0 20px;" nowrap><a href="<?=$k?>"><img src="<?=$_t_image?>" width="20" height="20"></td>
									<td width="100%" nowrap><a href="<?=$k?>">&nbsp; <?=$des?></td>
								</tr>
								<tr style="background:#ffffff;">
									<td></td>
									<td></td>
								</tr>
<?php
							}
?>

						</table>
			</td>
			</div></div>
		</tr>
	</table>
<?php
}

function __ac_desc_logout($object)
{
	include "lib/php/logout.php";
}

function __ac_desc_updateshow($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$subaction = $ghtml->frm_subaction;
	$post = $ghtml->__http_vars;

	$class = $object->getClass();

	$param = $ghtml->createCurrentParam($class);
	$post['frm_action'] = 'updateform';

	$url = $ghtml->get_get_from_post(null, $post);
	$url = "/display.php?$url";

	$ret = $object->updateShow($subaction, $param);

	$out = $ret['out'];

	if (isset($ret['url'])) {
		$url = $ret['url'];
	}

?>

	<table cellpadding="0" cellspacing="0" width="90%">
		<tr>
			<td> <?=$out?> </td>
		</tr>
	</table>
	<table cellpadding="0" cellspacing="0">
		<tr>
			<td> [<a href="<?= htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"> Go Back </a>]</td>
		</tr>
	</table>
<?php
}

function print_customer_mode($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	// Escaped mode-switch banner (security EEE1).
	$skin_color = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
	if ($skin_color === '' || (strlen($skin_color) !== 3 && strlen($skin_color) !== 6 && strlen($skin_color) !== 8)) {
		$skin_color = 'aaa';
	}

	$url = htmlspecialchars((string) $ghtml->getFullUrl('a=update&sa=customermode'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

	if ($object->isDomainOwnerMode()) {
		$mode = ucfirst((string) $object->cttype);
	} else {
		$mode = (string) $login->getKeywordUc('domainowner');
	}
	$modeEsc = htmlspecialchars($mode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$switchEsc = htmlspecialchars((string) $login->getKeywordUc('switchto'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$modeLabelEsc = htmlspecialchars((string) $login->getKeywordUc('mode'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

?>

	<div style="background: #<?= $skin_color ?>; padding: 4px; margin: 0 25px; text-align: center">
		<a href="<?= $url ?>">&nbsp;>>>> <?= $switchEsc ?> <?= $modeEsc ?> <?= $modeLabelEsc ?> <<<<&nbsp;</a>
	</div>
<?php
}

function __ac_desc_show($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	print_time("show_select");

	if (!$object) {
		$ghtml->print_content_begin();
		print("<div class=\"div_content\" style=\"padding:16px\">The requested object could not be loaded.</div>");
		$ghtml->print_content_end();
		return;
	}

	$selflist = null;
	try {
		$selflist = $object->getSelfList();
	} catch (Throwable $e) {
		log_log("error", "getSelfList: " . $e->getMessage());
	}

	$class = lget_class($object);
	$subaction = $ghtml->frm_subaction;

	// Legacy Log Manager file URLs: keep viewing on the Log Manager page.
	if ($class === 'ffile' && is_object($object)
		&& method_exists($object, 'isLogManagerView') && $object->isLogManagerView()
		&& class_exists('Llog') && is_callable(array('Llog', 'catalogKeyFromPath'))) {
		$key = Llog::catalogKeyFromPath(isset($object->nname) ? (string) $object->nname : '');
		try {
			$url = $ghtml->getFullUrl('goback=1&a=show');
			if (!is_string($url) || $url === '') {
				$url = '/display.php?frm_action=show';
			}
			if ($key !== '') {
				$url .= (strpos($url, '?') !== false ? '&' : '?')
					. 'frm_llog_file=' . rawurlencode($key);
			}
			$ghtml->print_redirect($url);

			return;
		} catch (Throwable $e) {
			log_log("error", "llog redirect from ffile: " . $e->getMessage());
		}
	}

	if (!$login->isAdmin()) {
	//	check_for_license();
	}

	try {
		$object->getAnyErrorMessage();
	} catch (Throwable $e) {
		log_log("error", "getAnyErrorMessage: " . $e->getMessage());
	}

	kloxo_print_object_property_tabs($object);

	$ghtml->print_content_begin();

	if ($sgbl->isKloxo() && $object->isLogin() && $object->isLte('reseller')) {
		// MR -- TODO: disable switch from domain to admin mode; make confuse for dev
	//	print_customer_mode($object);

		// MR -- for temporary until switch to 'user' mode
		if ($object->isDomainOwnerMode()) {
			print_customer_mode($object);
		}
	}

	if ($selflist) {
		try {
			$ghtml->printShowSelectBox($selflist);
		} catch (Throwable $e) {
			log_log("error", "printShowSelectBox: " . $e->getMessage());
		}
	}

	$printed_message = false;
	$nnalist = array();
	$aalist = array();
	$acalist = array();

	$clist = array();
	try {
		$clist = $object->createShowClist($subaction);
	} catch (Throwable $e) {
		log_log("error", "createShowClist: " . $e->getMessage());
	}
	if (!is_array($clist)) {
		$clist = array();
	}

	$sclist = null;
	try {
		$sclist = $object->createShowSclist();
	} catch (Throwable $e) {
		log_log("error", "createShowSclist: " . $e->getMessage());
	}

	if ($sclist) {
		do_select_list($object, $sclist);
	}

	$ghtml->print_message();

	$cname = $object->getClass();
	$extra = $object->getExtraId();

	try {
		$ghtml->print_information('pre', 'show', $cname, $extra, "");
	} catch (Throwable $e) {
		log_log("error", "print_information pre: " . $e->getMessage());
	}

	try {
		$ilist = $object->createShowInfolist($subaction);
	} catch (Throwable $e) {
		log_log("error", "createShowInfolist: " . $e->getMessage());
		$ilist = array();
	}
	try {
		$rlist = $object->createShowRlist($subaction);
	} catch (Throwable $e) {
		log_log("error", "createShowRlist: " . $e->getMessage());
		$rlist = array();
	}
	try {
		$plist = $object->createShowPlist($subaction);
	} catch (Throwable $e) {
		log_log("error", "createShowPlist: " . $e->getMessage());
		$plist = array();
	}

	$progname = $sgbl->__var_program_name;

	if (!$subaction || $subaction === 'config') {
		$class = $object->get__table();
		$var = "{$class}_show_list";
		$interf = null;
		$showalist = array();
		$advanced = array();
		try {
			$object->createShowAlist($showalist);
		} catch (Throwable $e) {
			log_log("error", "createShowAlist: " . $e->getMessage());
		}
		try {
			$object->createShowAlistConfig($advanced);
		} catch (Throwable $e) {
			log_log("error", "createShowAlistConfig: " . $e->getMessage());
		}
		if (!is_array($showalist)) {
			$showalist = array();
		}
		if (!is_array($advanced)) {
			$advanced = array();
		}

		if (isset($showalist['__v_message'])) {
?>

			<table cellpadding="16" width="100%" cellspacing="0" border="0">
				<tr>
					<td align="center">
						<table cellpadding="4" width="80%" cellspacing="13" border="1" height="80">
							<tr>
								<td>&nbsp;&nbsp;<img src="theme/general/button/warningpic.gif">&nbsp;<?=$showalist['__v_message']?></td>
							</tr>
						</table>
					</td>
				</tr>
			</table>
<?php
			unset($showalist['__v_message']);
			$printed_message = true;

			if (isset($showalist['__v_refresh'])) {
				unset($showalist['__v_refresh']);
			}
		}

		$total = lx_merge_good($showalist, $advanced);

		if ($interf) {
			foreach ($interf as $k => $v) {
				if (csb($v, "__title")) {
					$interf[$k] = $v;
				} else {
					$interf[$k] = base64_decode($v);
				}
			}
		}

		if (!$subaction) {
			if ($interf) {
				foreach ($interf as $k => $i) {
					if (csb($i, "__title")) {
						$nnalist[$i] = $total[$i];
						continue;
					}

					$res = search_url_in_array($i, $total);

					if ($res !== false) {
						$nnalist[$res] = $total[$res];
					}
				}
			} else {
				$nnalist = $showalist;
			}
		} else if ($subaction === 'config') {
			if ($interf) {
				foreach ($total as $k => $a) {
					if ($ghtml->is_special_variable($a)) {
						$u = $a->purl;
					} else {
						$u = $a;
					}

					if (csb($k, "__title")) {
						continue;
					}

					$res = search_url_in_array($u, $interf);

					if ($res === false) {
						$nnalist[$k] = $total[$k];
					}
				}

				$nnalist = lx_merge_good(array('__title_advanced' => 'advanced'), $nnalist);
			} else {
				$nnalist = $advanced;
			}
		}

		$aalist = $nnalist;
	}

	if (!$subaction && !$printed_message) {
		try {
			$object->createShowActionList($acalist);
		} catch (Throwable $e) {
			log_log("error", "createShowActionList: " . $e->getMessage());
			$acalist = array();
		}

		// Do not array_splice() an associative tile map — that reindexes string
		// keys and can drop __title_* sections (security/PHP8 cleanup side effect
		// when action lists became non-empty). Prepend with key-preserving merge.
		if (is_array($acalist) && $acalist !== array()) {
			if (!is_array($aalist) || $aalist === array()) {
				$aalist = $acalist;
			} else {
				$head = array();
				$rest = $aalist;
				foreach ($aalist as $k => $v) {
					if (is_string($k) && csb($k, '__title')) {
						$head[$k] = $v;
						unset($rest[$k]);
						break;
					}
				}
				$aalist = $head + $acalist + $rest;
			}
		}
	}

	$nalist = null;

	if ($aalist) {
		// We need the title to be the first one. Or else the insides wont' work.
		$gottitle = false;

		foreach ($aalist as $k => $a) {
			if (csb($k, "__title")) {
				$gottitle = true;
				$nalist[$k] = $a;

				break;
			}
		}

		if (!$gottitle) {
			$nalist['__title_resource'] = 'General_Get__Title_Error';
		}

		foreach ((array)$aalist as $k => $a) {
			if (csb($k, "__title")) {
				if (!$a) {
					$a = 'General_get_title_error';
				}

				$nalist[$k] = $a;
				continue;
			}

			if (!is_array($a)) {
				try {
					$nalist[$k] = $ghtml->getFullUrl($a);
				} catch (Throwable $e) {
					if (function_exists('log_log')) {
						log_log('error', 'getFullUrl show tile: ' . $e->getMessage());
					}
				}
			}
		}
	}

	// DURING try/catch wave: createShowAlist throw → empty $showalist → blank
	// right column while Info/Resource still show. Never leave Domain/Client
	// Home with a white void — seed a minimal tile map and log.
	if ((!$nalist || $nalist === array()) && !$subaction && is_object($object)
		&& method_exists($object, 'getClass')) {
		$oclass = strtolower((string) $object->getClass());
		if ($oclass === 'domain' || $oclass === 'client' || $oclass === 'domaina'
			|| $oclass === 'subdomain') {
			if (function_exists('log_log')) {
				log_log('error', "show tiles empty for {$oclass}; seeding fallback");
			}
			$nalist = array(
				'__title_resource' => 'Actions',
			);
			if ($oclass === 'client') {
				$nalist[0] = is_object($ghtml) ? $ghtml->getFullUrl('a=updateform&sa=limit') : 'a=updateform&sa=limit';
			}
			if ($oclass === 'domain' || $oclass === 'domaina' || $oclass === 'subdomain') {
				$nalist[0] = is_object($ghtml)
					? $ghtml->getFullUrl('n=web&a=show&l[class]=ffile&l[nname]=/')
					: 'n=web&a=show&l[class]=ffile&l[nname]=/';
				$nalist[1] = is_object($ghtml) ? $ghtml->getFullUrl('a=show&o=dns') : 'a=show&o=dns';
			}
		}
	}

	$show_class = strtolower((string) $object->getClass());
	$show_table = strtolower((string) $object->get__table());
	$show_find = !kloxo_skip_find_class($show_class) && !kloxo_skip_find_class($show_table)
		&& !kloxo_skip_find_show_class($show_class) && !kloxo_skip_find_show_class($show_table);
	$show_note = false;
	try {
		$show_note = (bool) $object->createShowNote();
	} catch (Throwable $e) {
		log_log("error", "createShowNote: " . $e->getMessage());
	}
	$show_left = $show_find || $ilist || $show_note || $rlist || $plist;
?>

	<table class="div_home_page" style="width:100%; table-layout:fixed; border:0; border-collapse:separate; border-spacing:12px 0; margin:10px 0;">
		<colgroup>
<?php
	if ($show_left) {
?>
			<col style="width:240px">
<?php
	}
?>
			<col>
		</colgroup>
		<tr>
<?php
	if ($show_left) {
?>
			<td class="div_home_left" style="width:240px; vertical-align:top; padding:0;">
<?php
			if ($show_find) {
				try {
					$ghtml->print_find($object);
				} catch (Throwable $e) {
					log_log("error", "print_find: " . $e->getMessage());
				}
			}

			if ($ilist) {
				try {
					$ghtml->printObjectTable(null, $object, 'information');
				} catch (Throwable $e) {
					log_log("error", "information table: " . $e->getMessage());
				}
			}

			if ($show_note) {
				try {
					$ghtml->print_note($object);
				} catch (Throwable $e) {
					log_log("error", "print_note: " . $e->getMessage());
				}
			}

			if ($rlist) {
				try {
					$ghtml->printObjectTable(null, $object, 'resource');
				} catch (Throwable $e) {
					log_log("error", "resource table: " . $e->getMessage());
				}
			}

			if ($plist) {
				try {
					$ghtml->printObjectTable(null, $object, 'permission');
				} catch (Throwable $e) {
					log_log("error", "permission table: " . $e->getMessage());
				}
			}
?>
			</td>
<?php
		// Stream the left column before tiles so a hung action-block cannot
		// leave Domain Home as a blank white right pane behind Please wait...
		if (function_exists('ob_get_level') && ob_get_level() > 0) {
			@ob_flush();
		}
		@flush();
	}
?>
			<td class="div_home_right" style="vertical-align:top; padding:0;">
<?php
			$tilesOk = false;
			if (isset($nalist) && $nalist) {
				try {
					$ghtml->print_object_action_block($object, $nalist, 6);
					$tilesOk = true;
				} catch (Throwable $e) {
					log_log("error", "action block: " . $e->getMessage());
					echo '<div class="kloxo-tile-fallback" style="padding:16px;border:1px solid #c66;background:#fff8f8;color:#600">'
						. 'Could not render actions: '
						. htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
						. '</div>';
					$tilesOk = true;
				}
			}
			// Form-only / raw-print / list show pages (Fail2Ban, SSH Terminal,
			// File Manager, LogWatch, …) have no tile map; their own content is
			// the page. Never print a developer "No actions available" box —
			// it looked like a broken page on every non-tile show.
			if (!$tilesOk && !$subaction && function_exists('log_log')) {
				$ocls = method_exists($object, 'getClass')
					? strtolower((string) $object->getClass()) : '';
				log_log('error', "show page has no action tiles for {$ocls} (ok if showRawPrint/forms)");
			}
			// Clear busy only when the main UI is already on screen. Tile homes
			// (Domain/Client) are ready after the action block; raw-print /
			// form / list pages (Fail2Ban, SSH Terminal, …) still have heavy
			// work below — clearing here hid the spinner while jails/console
			// were still streaming.
			$kloxoBusyCleared = false;
			if ($tilesOk) {
				echo '<script>(function(){try{sessionStorage.removeItem("kloxo-busy");'
					. '}catch(e0){}try{if(window.KloxoBusy){KloxoBusy.hide();}}catch(e1){}})();</script>';
				$kloxoBusyCleared = true;
			}
			if (function_exists('ob_get_level') && ob_get_level() > 0) {
				@ob_flush();
			}
			@flush();
?>
			</td>
		</tr>
	</table>
<?php

	try {
		$object->showRawPrint($subaction);
	} catch (lxException $e) {
		throw $e;
	} catch (Throwable $e) {
		log_log("error", "showRawPrint: " . $e->getMessage());
		echo '<div style="padding:16px">Could not display this page: '
			. htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</div>';
	}

	$aflist = array();
	try {
		$aflist = $object->createShowAddform();
	} catch (Throwable $e) {
		log_log("error", "createShowAddform: " . $e->getMessage());
	}
	$uflist = array();
	try {
		$uflist = $object->createShowUpdateform();
	} catch (Throwable $e) {
		log_log("error", "createShowUpdateform: " . $e->getMessage());
	}

	foreach ((array)$uflist as $k => $v) {
		try {
			do_updateform($object, $k);
		} catch (Throwable $e) {
			log_log("error", "do_updateform $k: " . $e->getMessage());
			if (is_object($object) && method_exists($object, 'getClass') && $object->getClass() === 'phpini') {
				$ghtml->print_inline_alert('Form could not be loaded.', 'error');
			}
		}
	}

	foreach ((array)$aflist as $k => $v) {
		try {
			do_addform($object, $k);
		} catch (Throwable $e) {
			log_log("error", "do_addform $k: " . $e->getMessage());
		}
	}

	foreach ((array)$clist as $k => $v) {
		try {
			make_show_all($object, $k);
			do_list_class($object, $k);
		} catch (Throwable $e) {
			log_log("error", "do_list_class $k: " . $e->getMessage());
			echo '<div style="padding:16px">Could not display this list: '
				. htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</div>';
		}
	}

	$ghtml->print_information('post', 'show', $cname, $subaction, "");

	if (empty($kloxoBusyCleared)) {
		echo '<script>(function(){try{sessionStorage.removeItem("kloxo-busy");'
			. '}catch(e0){}try{if(window.KloxoBusy){KloxoBusy.hide();}}catch(e1){}})();</script>';
	}

	$ghtml->print_content_end();
}

function search_url_in_array($url, $alist)
{
	global $gbl, $sgbl, $login, $ghtml;

	foreach ($alist as $k => $a) {
		if ($ghtml->is_special_variable($a)) {
			$u = $a->purl;
		} else {
			$u = $a;
		}

		if (csb($u, "__title")) {
			continue;
		}

		if (compare_action_urls($url, $u)) {
			return $k;
		}
	}

	return false;
}

function compare_action_urls($src, $dst)
{
	global $gbl, $sgbl, $login, $ghtml;

	$src = strtolower("display.php?$src");
	$dst = strtolower("display.php?$dst");
	$ghtml->get_post_from_get($src, $path, $srcpost);
	$ghtml->get_post_from_get($dst, $path, $dstpost);

	$arvar = array('a', 'o', 'n', 'c', 'l', 'sa');

	foreach ($arvar as $a) {
		if (!isset($srcpost[$a])) {
			$srcpost[$a] = null;
		}

		if (!isset($dstpost[$a])) {
			$dstpost[$a] = null;
		}
	}

	foreach ($arvar as $a) {
		if ($srcpost[$a] !== $dstpost[$a]) {
			return false;
		}
	}

	return true;
}

function __ac_desc_graph($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$subaction = $ghtml->frm_subaction;
	$selflist = $object->getSelfList();

	if (!$ghtml->frm_c_graph_time) {
		$ghtml->frm_c_graph_time = '1d';
	}

	$object->createShowPropertyList($alist);
	$object->createShowAlist($alist, $subaction);

	$nalist = null;

	if (!isset($alist['property'])) {
		$alist['property'] = array();
	}

	$nalist = lx_merge_good($nalist, $alist['property']);

	remove_if_older_than_a_minute_dir("__path_program_htmlbase/tmp/");

	$ghtml->print_tab_block($nalist);

	$ghtml->print_content_begin();

	if ($selflist) {
		$ghtml->printShowSelectBox($selflist);
	}
	if (cse($ghtml->frm_subaction, 'base')) {
		$core = strtil($ghtml->frm_subaction, "base");
		$ghtml->__http_vars['frm_subaction'] = "{$core}traffic";
		$subaction = "{$core}traffic";
	}

	$galist = $object->createGraphList();

	$ghtml->print_tab_block($galist);

	$graphtlist = array('1h' => '1h', '12h' => '12h', '1d' => '1d', '2d' => '2d', '1week' => '1week', '1month' => '1month');
	$gtlistsec = array('1h' => 3600, '12h' => 12 * 3600, '1d' => 24 * 3600, '2d' => 2 * 24 * 3600, '1week' => 7 * 24 * 3600, '1month' => 30 * 24 * 3600, '1year' => 365 * 24 * 3600);
	$ghtml->printGraphSelect($graphtlist);
	lxfile_mkdir("__path_program_htmlbase/tmp");
	$tmpgraph = ltempnam("__path_program_htmlbase/tmp/", "graph");

	$object->setUpdateSubaction("graph_$subaction");
	$time = $ghtml->frm_c_graph_time;

	$object->rrdtime = $gtlistsec[$time];

	try {
		$object->createExtraVariables();
		$file = rl_exec_set(null, $object->syncserver, $object);
	} catch (lxException $e) {
		$ghtml->print_curvy_table_start();
?>

		Graph Failed due to <?=$e->getMessage()?> <?=$e->value?>
<?php
		$ghtml->print_curvy_table_end();
		$object->dbaction = 'clean';

		return;
	}

	$object->dbaction = 'clean';

	lfile_put_contents($tmpgraph, $file);

	$tmpgraph = basename($tmpgraph);

?>

	<img src="/tmp/<?=$tmpgraph?>">
<?php
	$ghtml->print_content_end();
}

function kloxo_print_object_property_tabs($object)
{
	global $ghtml;

	$prlist = array('property' => array());
	if (is_object($object) && method_exists($object, 'createShowPropertyList')) {
		try {
			$object->createShowPropertyList($prlist);
		} catch (Throwable $e) {
			log_log("error", "createShowPropertyList: " . $e->getMessage());
		}
	}
	if (!isset($prlist['property']) || !is_array($prlist['property'])) {
		$prlist['property'] = array();
	}

	$class = (is_object($object) && method_exists($object, 'getClass'))
		? $object->getClass() : '';

	$sa = (is_object($ghtml) && is_string($ghtml->frm_subaction)) ? $ghtml->frm_subaction : '';
	$urlHint = '';
	if (is_object($ghtml) && method_exists($ghtml, 'get_get_from_current_post')) {
		try {
			$got = $ghtml->get_get_from_current_post(null);
			$urlHint = is_string($got) ? ('display.php?' . $got) : '';
		} catch (Throwable $e) {
			$urlHint = '';
		}
	}
	$phpiniUrl = $urlHint !== '' && function_exists('kloxo_url_has_phpini')
		&& kloxo_url_has_phpini($urlHint);
	$phpiniSa = ($sa === 'extraedit' || $sa === 'edit');
	// PHP Configure and Advanced PHP Configure are one page now: exactly one tab.
	if ($class === 'phpini' && class_exists('phpini') && is_callable(array('phpini', 'phpiniPropertyTabs'))) {
		$prlist['property'] = phpini::phpiniPropertyTabs();
	} elseif (($phpiniUrl || $phpiniSa) && ($class === 'pserver' || $class === 'client')
		&& class_exists('phpini') && is_callable(array('phpini', 'phpiniPropertyTabsForParent'))) {
		$prlist['property'] = phpini::phpiniPropertyTabsForParent();
	} elseif ($phpiniUrl && class_exists('phpini') && is_callable(array('phpini', 'phpiniPropertyTabs'))) {
		$prlist['property'] = phpini::phpiniPropertyTabs();
	}

	$disablePolicyForced = false;
	if (($class === 'client' || $class === 'lxclient') && $sa === 'disable_per'
		&& class_exists('Lxclient') && is_callable(array('Lxclient', 'disablePolicyPropertyTabs'))) {
		$prlist['property'] = Lxclient::disablePolicyPropertyTabs();
		$disablePolicyForced = true;
	} elseif ($class === 'general' && $sa === 'disableper'
		&& class_exists('General') && is_callable(array('General', 'disablePolicyPropertyTabs'))) {
		$prlist['property'] = General::disablePolicyPropertyTabs();
		$disablePolicyForced = true;
	}

	if ($class === 'sshconfig' && class_exists('sshconfig') && is_callable(array('sshconfig', 'sshconfigPropertyTabs'))) {
		$prlist['property'] = sshconfig::sshconfigPropertyTabs();
	}

	$ufwSa = in_array($sa, array(
		'ufwenable', 'ufwdisable', 'ufwdefaults', 'addrule', 'editrule',
		'deleterule', 'deleterules', 'suspendrule', 'unsuspendrule',
	), true);
	if ($class === 'ufwfirewall' && class_exists('ufwfirewall')
		&& is_callable(array('ufwfirewall', 'ufwPropertyTabs'))) {
		$prlist['property'] = ufwfirewall::ufwPropertyTabs();
	} elseif ($class === 'pserver' && $ufwSa && class_exists('ufwfirewall')
		&& is_callable(array('ufwfirewall', 'ufwPropertyTabsForPserver'))) {
		$prlist['property'] = ufwfirewall::ufwPropertyTabsForPserver();
	}
	if ($class === 'fail2ban' && class_exists('fail2ban')
		&& is_callable(array('fail2ban', 'fail2banPropertyTabs'))) {
		$prlist['property'] = fail2ban::fail2banPropertyTabs();
	}
	if ($class === 'logwatch' && class_exists('logwatch')
		&& is_callable(array('logwatch', 'logwatchPropertyTabs'))) {
		$prlist['property'] = logwatch::logwatchPropertyTabs();
	}
	if ($class === 'pserver' && ($sa === 'reboot' || $sa === 'poweroff')
		&& $prlist['property'] === array()
		&& class_exists('pserver') && is_callable(array('pserver', 'rebootPropertyTabs'))) {
		$prlist['property'] = pserver::rebootPropertyTabs();
	}

	if ($class === 'pserver' && $sa === 'switchprogram'
		&& $prlist['property'] === array()
		&& class_exists('pserver') && is_callable(array('pserver', 'switchProgramPropertyTabs'))) {
		$prlist['property'] = pserver::switchProgramPropertyTabs();
	}

	$isBackupPage = function_exists('kloxo_object_is_backup_page') && kloxo_object_is_backup_page($object);
	$backupUrl = $urlHint !== '' && function_exists('kloxo_url_has_lxbackup')
		&& kloxo_url_has_lxbackup($urlHint);
	if (($isBackupPage || $backupUrl || $class === 'lxbackup')
		&& class_exists('lxbackup') && is_callable(array('lxbackup', 'backupPropertyTabs'))) {
		$tabs = lxbackup::backupPropertyTabs();
		if (($class === 'ffile' || ($backupUrl && function_exists('kloxo_url_has_ffile')
				&& kloxo_url_has_ffile($urlHint))) && is_array($tabs)) {
			foreach ($tabs as $k => $v) {
				if (is_string($v) && $v !== '' && !str_starts_with($v, 'goback=')) {
					$tabs[$k] = 'goback=1&' . $v;
				}
			}
		}
		$prlist['property'] = $tabs;
	}

	if (($class === 'dns' || $class === 'dnstemplate') && $prlist['property'] === array()
		&& class_exists('Dnsbase') && is_callable(array('Dnsbase', 'dnsPropertyTabs'))) {
		// Templates have no Rebuild tab (that is for live Manage DNS zones).
		$prlist['property'] = Dnsbase::dnsPropertyTabs($class === 'dns');
	}

	if ($class === 'serverftp' && $prlist['property'] === array()
		&& class_exists('serverftp') && is_callable(array('serverftp', 'ftpPropertyTabs'))) {
		$prlist['property'] = serverftp::ftpPropertyTabs();
	}

	$mailUrl = $urlHint !== '' && function_exists('kloxo_url_has_servermail')
		&& kloxo_url_has_servermail($urlHint);
	if (($class === 'servermail' || $class === 'mail_graylist_wlist_a' || $mailUrl)
		&& class_exists('ServerMail') && is_callable(array('ServerMail', 'servermailPropertyTabs'))) {
		$tabs = ServerMail::servermailPropertyTabs();
		if ($class === 'mail_graylist_wlist_a' && is_array($tabs)) {
			foreach ($tabs as $k => $v) {
				if (is_string($v) && $v !== '' && !str_starts_with($v, 'goback=')) {
					$tabs[$k] = 'goback=1&' . $v;
				}
			}
		}
		$prlist['property'] = $tabs;
	}

	if (!$prlist['property'] && $class !== 'phpini' && !$phpiniUrl && $class !== 'sshconfig'
		&& $class !== 'ufwfirewall' && $class !== 'fail2ban' && $class !== 'logwatch'
		&& $class !== 'lxbackup' && !$isBackupPage && !$backupUrl
		&& $class !== 'servermail' && $class !== 'mail_graylist_wlist_a' && !$mailUrl
		&& !$generalForced && !$disablePolicyForced) {
		$parent = (is_object($object) && method_exists($object, 'getParentO'))
			? $object->getParentO() : null;
		if (is_object($parent) && method_exists($parent, 'createShowPropertyList')) {
			try {
				$parent->createShowPropertyList($prlist);
			} catch (Throwable $e) {
				log_log("error", "parent createShowPropertyList: " . $e->getMessage());
			}
			if (isset($prlist['property']) && is_array($prlist['property'])) {
				foreach ($prlist['property'] as $k => $v) {
					$prlist['property'][$k] = "goback=1&" . kloxo_string($v);
				}
			}
		}
	}

	if (!empty($prlist['property']) && is_object($ghtml) && method_exists($ghtml, 'print_tab_block')) {
		try {
			$ghtml->print_tab_block($prlist['property']);
		} catch (Throwable $e) {
			log_log("error", "print_tab_block: " . $e->getMessage());
		}
	}
}

function showParentProperty($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	kloxo_print_object_property_tabs($object);
}

function do_select_list($object, $sclist)
{
	global $gbl, $sgbl, $login, $ghtml;

	$class = lget_class($object);

	// Log Manager: picker + content on the same page (no ffile navigation).
	if ($class === 'llog' && isset($sclist['ffile']) && is_array($sclist['ffile'])) {
		kloxo_print_llog_picker($object, $sclist['ffile']);
		kloxo_print_llog_content($object);

		return;
	}

	$desc = get_classvar_description($class);

	foreach ($sclist as $k => $s) {
		$cg = $ghtml->frm_o_o;
		if (!is_array($cg)) {
			$cg = array();
		}
		$n = kcount($cg);
		$cg[$n]['frm_o_o']['class'] = $k;
		$string[] = $ghtml->object_variable_startblock($object, $class, "{$desc[2]}");
		$string[] = $ghtml->object_inherit_classpath();
		$string[] = $ghtml->object_variable_hidden("frm_o_o[$n][class]", $k);
		$string[] = $ghtml->object_variable_hidden("frm_action", 'show');
		$string[] = $ghtml->object_variable_show_select($object, "frm_o_o[$n][nname]", $s);
		$string[] = $ghtml->object_variable_button('Show');
		$ghtml->xml_print_page($string);
	}
}

/**
 * Object path for Log Manager forms. Read frm_o_o from __http_vars only —
 * HtmlLib has no __isset, so a property isset() on frm_o_o is always false
 * and the path was dropped (submit then landed on Home).
 *
 * @return array<int|string,array<string,string>>
 */
function kloxo_llog_cgi_path()
{
	global $ghtml;

	if (!is_object($ghtml)) {
		return array();
	}
	$oo = null;
	if (isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)
		&& isset($ghtml->__http_vars['frm_o_o']) && is_array($ghtml->__http_vars['frm_o_o'])) {
		$oo = $ghtml->__http_vars['frm_o_o'];
	} else {
		$got = $ghtml->frm_o_o;
		if (is_array($got)) {
			$oo = $got;
		}
	}
	if (!is_array($oo)) {
		return array();
	}
	$out = array();
	foreach ($oo as $k => $v) {
		if (!is_array($v) || !isset($v['class']) || (string) $v['class'] === '') {
			continue;
		}
		$row = array('class' => (string) $v['class']);
		if (isset($v['nname']) && (string) $v['nname'] !== '') {
			$row['nname'] = (string) $v['nname'];
		}
		$out[$k] = $row;
	}

	return $out;
}

/**
 * Build a Log Manager show URL that keeps the object path and optional app/file.
 *
 * @param array<int|string,array<string,string>> $cgi_o_o
 * @param string $app
 * @param string $file
 * @return string
 */
function kloxo_llog_show_url($cgi_o_o, $app = '', $file = '')
{
	$q = array('frm_action' => 'show');
	foreach ((array) $cgi_o_o as $k => $v) {
		if (!is_array($v) || !isset($v['class']) || (string) $v['class'] === '') {
			continue;
		}
		$q['frm_o_o[' . $k . '][class]'] = (string) $v['class'];
		if (isset($v['nname']) && (string) $v['nname'] !== '') {
			$q['frm_o_o[' . $k . '][nname]'] = (string) $v['nname'];
		}
	}
	if ((string) $app !== '') {
		$q['frm_llog_app'] = (string) $app;
	}
	if ((string) $file !== '') {
		$q['frm_llog_file'] = (string) $file;
	}

	return '/display.php?' . http_build_query($q);
}

/**
 * Log Manager picker: application + file + refresh on one toolbar.
 *
 * @param object $object
 * @param array<string,string> $list unused (apps come from Llog::logApps)
 */
function kloxo_print_llog_picker($object, $list)
{
	global $sgbl, $login, $ghtml;

	$apps = (class_exists('Llog') && is_callable(array('Llog', 'logApps')))
		? Llog::logApps() : array();
	if (!is_array($apps) || $apps === array()) {
		return;
	}

	$cgi_o_o = kloxo_llog_cgi_path();
	$hasLlog = false;
	foreach ($cgi_o_o as $v) {
		if (isset($v['class']) && strtolower((string) $v['class']) === 'llog') {
			$hasLlog = true;
			break;
		}
	}
	if (!$hasLlog) {
		$cgi_o_o[kcount($cgi_o_o)] = array('class' => 'llog');
	}

	$selectedApp = class_exists('Llog') ? Llog::selectedLogApp() : '';
	$selectedFile = class_exists('Llog') ? Llog::selectedLogKey() : '';
	$files = array();
	$hint = '';
	if ($selectedApp !== '' && isset($apps[$selectedApp])) {
		$hint = (string) ($apps[$selectedApp]['hint'] ?? '');
		if (is_object($object) && method_exists($object, 'listAppFilesLive')) {
			$files = $object->listAppFilesLive($selectedApp);
		} elseif (class_exists('Llog')) {
			$files = Llog::listAppFiles($selectedApp);
		}
		if (!is_array($files)) {
			$files = array();
		}
	}

	$effectiveFile = (class_exists('Llog') && is_callable(array('Llog', 'effectiveLogKey')))
		? Llog::effectiveLogKey($files) : $selectedFile;
	if ($effectiveFile === '' && $selectedFile !== '') {
		$effectiveFile = $selectedFile;
	}

	$skin_color = 'aaa';
	try {
		if (is_object($login) && method_exists($login, 'getSkinColor')) {
			$sc = $login->getSkinColor();
			if (is_string($sc) && $sc !== '') {
				$skin_color = $sc;
			}
		}
	} catch (Throwable $e) {
	}

	$img_url = '';
	try {
		if (is_object($ghtml) && method_exists($ghtml, 'get_expand_url')) {
			$img_url = (string) $ghtml->get_expand_url();
		}
	} catch (Throwable $e) {
		$img_url = '';
	}

	$ststring = '';
	$forecolorstring = '';
	if (is_object($sgbl) && method_exists($sgbl, 'isBlackBackground') && $sgbl->isBlackBackground()) {
		$ststring = "style='background:black;color:gray'";
		$forecolorstring = "color=gray";
	}

	$frm_consumedlogin = '';
	if (is_object($ghtml)) {
		if (isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)
			&& isset($ghtml->__http_vars['frm_consumedlogin'])) {
			$frm_consumedlogin = htmlspecialchars(kloxo_string($ghtml->__http_vars['frm_consumedlogin']), ENT_QUOTES);
		} else {
			$frm_consumedlogin = htmlspecialchars(kloxo_string($ghtml->frm_consumedlogin), ENT_QUOTES);
		}
	}

	$hiddenPath = '';
	foreach ($cgi_o_o as $k => $v) {
		if (!is_array($v)) {
			continue;
		}
		$ek = htmlspecialchars(kloxo_string($k), ENT_QUOTES);
		$eclass = htmlspecialchars(kloxo_string($v['class'] ?? ''), ENT_QUOTES);
		$enname = htmlspecialchars(kloxo_string($v['nname'] ?? ''), ENT_QUOTES);
		$hiddenPath .= '<input type="hidden" name="frm_o_o[' . $ek . '][class]" value="' . $eclass . '"/>';
		if ($enname !== '') {
			$hiddenPath .= '<input type="hidden" name="frm_o_o[' . $ek . '][nname]" value="' . $enname . '"/>';
		}
	}
	if ($frm_consumedlogin !== '') {
		$hiddenPath .= '<input type="hidden" name="frm_consumedlogin" value="' . $frm_consumedlogin . '"/>';
	}
	$hiddenPath .= '<input type="hidden" name="frm_action" value="show"/>';

	$refreshUrl = kloxo_llog_show_url($cgi_o_o, $selectedApp, $effectiveFile);
	$fileCount = count($files);
?>
		<div class="kloxo-llog-toolbar div_select_switch" style="background: #<?= htmlspecialchars($skin_color, ENT_QUOTES) ?> <?= $img_url ?>">
			<div class="kloxo-llog-toolbar-row">
				<label class="kloxo-llog-label" <?= $forecolorstring ?> for="llog-app-select">Application</label>
				<form class="kloxo-llog-form" name="llogappselect" method="get" action="/display.php" accept-charset="utf-8">
					<?= $hiddenPath ?>
					<select id="llog-app-select" <?= $ststring ?> class="textbox select_switch kloxo-llog-select" onChange="document.llogappselect.submit()" name="frm_llog_app">
						<option value="">— select application —</option>
<?php
	foreach ($apps as $appId => $meta) {
		$lab = is_array($meta) ? (string) ($meta['label'] ?? $appId) : (string) $meta;
		$ea = htmlspecialchars(kloxo_string($appId), ENT_QUOTES);
		$el = htmlspecialchars(kloxo_string($lab), ENT_QUOTES);
		$sel = ((string) $appId === (string) $selectedApp) ? ' selected' : '';
?>
						<option value="<?= $ea ?>"<?= $sel ?>><?= $el ?></option>
<?php
	}
?>
					</select>
				</form>
<?php
	if ($selectedApp !== '') {
?>
				<label class="kloxo-llog-label" <?= $forecolorstring ?> for="llog-file-select">Log file<?= $fileCount > 0 ? ' (' . (int) $fileCount . ')' : '' ?></label>
				<form class="kloxo-llog-form" name="llogfileselect" method="get" action="/display.php" accept-charset="utf-8">
					<?= $hiddenPath ?>
					<input type="hidden" name="frm_llog_app" value="<?= htmlspecialchars($selectedApp, ENT_QUOTES) ?>"/>
					<select id="llog-file-select" <?= $ststring ?> class="textbox select_switch kloxo-llog-select kloxo-llog-select-file" onChange="document.llogfileselect.submit()" name="frm_llog_file">
<?php
		if ($files === array()) {
?>
						<option value="">— no log files found —</option>
<?php
		} else {
			foreach ($files as $row) {
				if (!is_array($row) || !isset($row['path'])) {
					continue;
				}
				$ep = htmlspecialchars(kloxo_string($row['path']), ENT_QUOTES);
				$lab = (class_exists('Llog') && is_callable(array('Llog', 'fileOptionLabel')))
					? Llog::fileOptionLabel($row)
					: (string) ($row['label'] ?? basename((string) $row['path']));
				$el = htmlspecialchars(kloxo_string($lab), ENT_QUOTES);
				$sel = ((string) $row['path'] === (string) $effectiveFile) ? ' selected' : '';
?>
						<option value="<?= $ep ?>"<?= $sel ?>><?= $el ?></option>
<?php
			}
		}
?>
					</select>
				</form>
<?php
		if ($effectiveFile !== '') {
?>
				<a class="kloxo-llog-refresh" href="<?= htmlspecialchars($refreshUrl, ENT_QUOTES) ?>" title="Reload this log">Refresh</a>
<?php
		}
	}
?>
			</div>
		</div>
<?php
	if ($hint !== '') {
		echo '<div class="kloxo-llog-hint">'
			. htmlspecialchars($hint, ENT_QUOTES) . '</div>';
	}
	if ($selectedApp !== '' && $files === array()) {
		$empty = 'No log files found yet for this application on the server.';
		if ($selectedApp === 'logwatch') {
			$empty .= ' Configure and run Security → LogWatch to create reports in /var/log/logwatch/.';
		}
		echo '<div class="kloxo-llog-empty">' . htmlspecialchars($empty, ENT_QUOTES) . '</div>';
	}
}

/**
 * Log content directly under the Log Manager dropdown (same page).
 *
 * @param object $object
 */
function kloxo_print_llog_content($object)
{
	if (!is_object($object) || !method_exists($object, 'readLogView')) {
		return;
	}
	if (!class_exists('Llog') || !is_callable(array('Llog', 'selectedLogKey'))) {
		return;
	}

	$app = Llog::selectedLogApp();
	$files = array();
	if ($app !== '') {
		if (method_exists($object, 'listAppFilesLive')) {
			$files = $object->listAppFilesLive($app);
		} else {
			$files = Llog::listAppFiles($app);
		}
		if (!is_array($files)) {
			$files = array();
		}
	}

	$key = is_callable(array('Llog', 'effectiveLogKey'))
		? Llog::effectiveLogKey($files) : Llog::selectedLogKey();
	if ($key === '') {
		$msg = $app !== ''
			? 'No log file is available for this application yet.'
			: 'Choose an application above. The newest matching log opens automatically; switch files with the Log file list.';
		echo '<div class="kloxo-llog-view kloxo-llog-placeholder">'
			. htmlspecialchars($msg, ENT_QUOTES)
			. '</div>';

		return;
	}

	$view = array();
	try {
		$view = $object->readLogView($key);
	} catch (Throwable $e) {
		$view = array(
			'key' => $key,
			'label' => basename($key),
			'path' => class_exists('Llog') ? Llog::resolveLogPath($key) : $key,
			'content' => '',
			'truncated' => false,
			'missing' => true,
			'binary' => false,
			'size' => 0,
			'mtime' => 0,
			'error' => $e->getMessage(),
		);
	}
	if (!is_array($view)) {
		$view = array();
	}

	$h = static function ($v) {
		return htmlspecialchars((string) $v, ENT_QUOTES);
	};
	$label = $h($view['label'] ?? basename($key));
	$path = $h($view['path'] ?? $key);
	$err = trim((string) ($view['error'] ?? ''));
	$content = (string) ($view['content'] ?? '');
	$truncated = false;
	$binary = !empty($view['binary']);
	$missing = !empty($view['missing']) && $content === '' && $err === '' && !$binary;
	$size = class_exists('Llog') && is_callable(array('Llog', 'formatBytes'))
		? Llog::formatBytes((int) ($view['size'] ?? 0)) : '';
	$age = class_exists('Llog') && is_callable(array('Llog', 'formatAge'))
		? Llog::formatAge((int) ($view['mtime'] ?? 0)) : '';
	$mtimeAbs = ((int) ($view['mtime'] ?? 0) > 0)
		? date('Y-m-d H:i:s', (int) $view['mtime']) : '';

	$cgi_o_o = kloxo_llog_cgi_path();
	$hasLlog = false;
	foreach ($cgi_o_o as $v) {
		if (isset($v['class']) && strtolower((string) $v['class']) === 'llog') {
			$hasLlog = true;
			break;
		}
	}
	if (!$hasLlog) {
		$cgi_o_o[kcount($cgi_o_o)] = array('class' => 'llog');
	}
	$refreshUrl = kloxo_llog_show_url($cgi_o_o, $app, $key);

	echo '<div class="kloxo-llog-view">';
	echo '<div class="kloxo-llog-head">';
	echo '<div class="kloxo-llog-head-main">';
	echo '<div class="kloxo-llog-title">' . $label . '</div>';
	echo '<div class="kloxo-llog-path" title="' . $path . '">' . $path . '</div>';
	echo '</div>';
	echo '<div class="kloxo-llog-head-meta">';
	if ($size !== '') {
		echo '<span class="kloxo-llog-badge">' . $h($size) . '</span>';
	}
	if ($age !== '') {
		echo '<span class="kloxo-llog-badge" title="' . $h($mtimeAbs) . '">' . $h($age) . '</span>';
	}
	$canCopy = ($err === '' && !$missing && !$binary && $content !== '');
	$canDownload = ($err === '' && !$missing);
	if ($canCopy) {
		echo '<button type="button" class="kloxo-llog-refresh kloxo-llog-copy" id="kloxo-llog-copy" data-kloxo-nobusy="1"'
			. ' title="Copy the log text shown below to the clipboard">Copy</button>';
	}
	if ($canDownload) {
		$dl = '/theme/lbin/llog-download.php?frm_llog_file=' . rawurlencode((string) ($view['path'] ?? $key));
		echo '<a class="kloxo-llog-refresh kloxo-llog-download" href="' . $h($dl) . '" download data-kloxo-nobusy="1"'
			. ' title="Download this log file">Download</a>';
	}
	echo '<a class="kloxo-llog-refresh" href="' . $h($refreshUrl) . '">Refresh</a>';
	echo '</div></div>';

	if ($err !== '') {
		echo '<div class="kloxo-llog-error">' . $h($err) . '</div></div>';

		return;
	}
	if ($missing) {
		echo '<div class="kloxo-llog-placeholder">This log file is missing or empty on the server.</div></div>';

		return;
	}
	if ($binary) {
		echo '<div class="kloxo-llog-placeholder">This log file is compressed. Download it to open the full file.</div></div>';

		return;
	}

	echo '<pre class="kloxo-llog-pre" id="kloxo-llog-pre">' . $h($content) . '</pre>';
	echo '<script>(function(){var p=document.getElementById("kloxo-llog-pre");'
		. 'if(p){p.scrollTop=p.scrollHeight;}})();</script>';
	echo '<script>(function(){'
		. 'var b=document.getElementById("kloxo-llog-copy"),p=document.getElementById("kloxo-llog-pre");'
		. 'if(!b||!p){return;}'
		. 'function say(t,k){b.textContent=t;if(window.KloxoToast&&KloxoToast.show){KloxoToast.show(k==="error"?"Could not copy the log":"Log copied to the clipboard",k,4000);}'
		. 'setTimeout(function(){b.textContent="Copy";},2000);}'
		. 'function legacy(txt){var a=document.createElement("textarea");a.value=txt;a.setAttribute("readonly","");'
		. 'a.style.cssText="position:fixed;left:-9999px;top:0;opacity:0";document.body.appendChild(a);a.select();'
		. 'var ok=false;try{ok=document.execCommand("copy");}catch(e){ok=false;}document.body.removeChild(a);return ok;}'
		. 'b.addEventListener("click",function(){var txt=p.textContent||"";'
		. 'if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(txt).then(function(){say("Copied","success");},'
		. 'function(){if(legacy(txt)){say("Copied","success");}else{say("Copy failed","error");}});}'
		. 'else if(legacy(txt)){say("Copied","success");}else{say("Copy failed","error");}});'
		. '})();</script>';
	echo '</div>';
}

function __ac_desc_delete($object)
{
	global $gbl, $sgbl, $login, $ghtml;
	global $g_language_mes;

	if (function_exists('kloxo_assert_auxiliary_may_delete')) {
		kloxo_assert_auxiliary_may_delete();
	}

	$cname = $ghtml->frm_o_cname;

	$ghtml->print_message();

	$ll = explode(',', $ghtml->frm_accountselect);

	if ($ghtml->frm_confirmed === "yes") {
		if ($cname === 'all_mailaccount') {
			// Rows are a read-only view: delete the real mailboxes through their domain.
			kloxo_delete_all_mailaccounts($ll);
		} else {
			do_desc_delete($object, $cname, $ll);
		}
		// Admin → Clients → mesrob → Domains: deletes sit on $object (mesrob),
		// but lx_frm_inc only calls $login->was() (admin). Write the list
		// deletes on the real parent so SQLite actually drops the rows.
		if (function_exists('kloxo_finish_list_delete') && is_object($object)
			&& is_string($cname) && $cname !== '' && $cname !== 'dnstemplate' && $cname !== 'all_mailaccount') {
			try {
				kloxo_finish_list_delete($object, $cname, $ll);
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'finish list delete: ' . $e->getMessage());
				}
			}
		}
		$desc = get_classvar_description($cname);
		$ret = $gbl->getSessionV("lx_delete_return_url");
		if (!is_string($ret) || $ret === '') {
			// Confirm step never saved a return URL (or session lost it).
			// Prefer the class list — never fall through to bare Home.
			$ret = is_object($ghtml) && method_exists($ghtml, 'getFullUrl')
				? (string) $ghtml->getFullUrl("a=list&c={$cname}")
				: "/display.php?frm_action=list&frm_o_cname={$cname}";
		}
		$msg = is_array($desc) && isset($desc[2]) ? (string) $desc[2] : $cname;
		if (function_exists('kloxo_toast_resolve_label')) {
			$resolved = kloxo_toast_resolve_label($msg);
			if ($resolved !== '') {
				$msg = $resolved;
			}
		}
		$sep = str_contains($ret, '?') ? '&' : '?';
		$gbl->__this_redirect = $ret . $sep . 'frm_smessage=deleted_successfully'
			. '&frm_m_smessage_data=' . rawurlencode($msg);

		if ($cname === 'domain' || $cname === 'client' || $cname === 'vps') {
			$gbl->setSessionV('__refresh_lpanel', 'true');
		}
		// DNS templates are panel-DB only; deleteSpecific already wrote the row.
		// Redirect now — do not return to lx_frm_inc / login->was() (20s hang).
		if ($cname === 'dnstemplate') {
			if (function_exists('kloxo_finish_local_redirect')) {
				kloxo_finish_local_redirect();
			}
			$gbl->__kloxo_skip_was = true;
			$GLOBALS['kloxo_skip_was'] = true;
		}
	} else {
		$gbl->setSessionV("lx_delete_return_url", $gbl->getHttpReferer());

		if ($login->isCustomer()) {
			$warning = $g_language_mes->__information['general_delete_warning_customer'];
		} else {
			$warning = $g_language_mes->__information['general_delete_warning'];
		}
		$h = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		// Say what THIS kind of object takes with it instead of listing every kind.
		$scope = $g_language_mes->__information['general_delete_scope'] ?? array();
		if (is_string($cname) && isset($scope[$cname]) && preg_match('~<p>~', $warning)) {
			$foot = substr($warning, (int) strpos($warning, '<p>'));
			if (!in_array($cname, array('client', 'domain', 'subdomain'), true)
				&& preg_match_all('~<p>.*?</p>~s', $foot, $pm) && $pm[0] !== array()) {
				$foot = end($pm[0]); // the shared-folder note only matters for sites
			}
			$warning = '<b class="kloxo-del-title">This deletion is permanent</b>'
				. '<ul><li>' . $h($scope[$cname]) . '</li></ul>' . $foot;
		}
?>

		<div class="div_mmm_inside">
			<div class="div_mmm_warning kloxo-del-warn" role="alert">
				<?=$warning?>
			</div>

<?php
			// Client delete: list domains, mail, DBs, FTP, etc. that will go with it.
			if ($cname === 'client') {
				foreach ($ll as $l) {
					$l = trim((string) $l);
					if ($l === '') {
						continue;
					}
					try {
						$o = $object->getFromList($cname, $l);
					} catch (Throwable $e) {
						$o = null;
					}
					if (!is_object($o)) {
						continue;
					}
					$preview = method_exists($o, 'getDeleteCascadePreview')
						? $o->getDeleteCascadePreview() : array();
					echo '<div class="kloxo-delete-cascade">';
					echo '<p class="kloxo-del-lead"><b>Deleting client '
						. $h($o->nname ?? $l)
						. ' will also permanently delete:</b></p>';
					if ($preview === array()) {
						echo '<p>No domains, databases, mail accounts or FTP users found under this client.</p>';
					} else {
						echo '<ul>';
						foreach ($preview as $block) {
							$label = $h($block['label'] ?? $block['class'] ?? '');
							$names = array_map($h, (array) ($block['names'] ?? array()));
							echo '<li><b>' . $label . '</b> ('
								. count($names) . '): ' . implode(', ', $names) . '</li>';
						}
						echo '</ul>';
					}
					echo '<p class="kloxo-del-note">No recovery except restore from backup.</p>';
					echo '</div>';
				}
			} elseif (exec_class_method($cname, 'isTreeForDelete')) {
?>
				<div>These objects under the selected <?= $h(get_plural($cname)) ?> will also be deleted.</div>
<?php
				foreach ($ll as $l) {
					$l = trim((string) $l);
					if ($l === '') {
						continue;
					}
					try {
						$o = $object->getFromList($cname, $l);
						if (is_object($o) && is_object($ghtml) && method_exists($ghtml, 'do_resource')) {
							$ghtml->do_resource(null, $o, 6, false, 'getResourceChildList', true, false);
						}
					} catch (Throwable $e) {
						if (function_exists('log_log')) {
							log_log('error', 'delete confirm tree: ' . $e->getMessage());
						}
					}
				}
			}
			do_list_class($object, $cname);
?>
		</div>
<?php
	}
}

function __ac_desc_backup($object)
{
	global $gbl, $sgbl, $login, $ghtml;
}

function do_list_class($object, $cname)
{
	global $gbl, $sgbl, $login, $ghtml;

	$rclass = $cname;
	$blist = exec_class_method($rclass, "createListBlist", $object, $rclass);
	if (function_exists('kloxo_filter_auxiliary_delete_blist')) {
		$blist = kloxo_filter_auxiliary_delete_blist($blist);
	}

	if ($blist) {
		foreach ($blist as $k => &$a) {
			if (is_numeric($k)) {
				$a[0] = $ghtml->getFullUrl($a[0]);
			}
		}
	}

	if (is_string($cname) && $cname === 'ffile' && is_callable(array('Ffile', 'printListExtra'))) {
		try {
			Ffile::printListExtra($object);
		} catch (Throwable $e) {
			log_log("error", "printListExtra ffile: " . $e->getMessage());
		}
	}
	$ghtml->printObjectTable(null, $object, $cname, $blist);
	// Optional machine-readable companion data for a rebuilt list view (Messages inbox).
	if (is_string($cname) && $cname === 'smessage' && is_callable(array('Smessage', 'printListExtra'))) {
		try {
			Smessage::printListExtra($object);
		} catch (Throwable $e) {
			log_log("error", "printListExtra: " . $e->getMessage());
		}
	}
	if (is_string($cname) && ($cname === 'ticket' || $cname === 'tickethistory')) {
		$extraClass = ($cname === 'ticket') ? 'Ticket' : 'TicketHistory';
		if (is_callable(array($extraClass, 'printListExtra'))) {
			try {
				$extraClass::printListExtra($object);
			} catch (Throwable $e) {
				log_log("error", "printListExtra $cname: " . $e->getMessage());
			}
		}
	}
	if (is_string($cname) && ($cname === 'client' || $cname === 'all_client') && is_callable(array('Client', 'printListExtra'))) {
		try {
			Client::printListExtra($object, $cname);
		} catch (Throwable $e) {
			log_log("error", "printListExtra $cname: " . $e->getMessage());
		}
	}
	if (is_string($cname) && $cname === 'ipaddress' && is_callable(array('Ipaddress', 'printListExtra'))) {
		try {
			Ipaddress::printListExtra($object);
		} catch (Throwable $e) {
			log_log("error", "printListExtra ipaddress: " . $e->getMessage());
		}
	}
	$ghtml->print_information('post', 'list', $cname, "", "");
}

function check_for_license()
{
	global $gbl, $sgbl, $login, $ghtml;

	$lic = $login->getObject('license')->licensecom_b;

	$prgm = $sgbl->__var_program_name;

	if ($prgm === 'lxlabsclient') {
		return;
	}

	$list = get_admin_license_var();

	foreach ($list as $k => $l) {
		$res = strfrom($k, "used_q_");
		$licv = "lic_$res";

		if ($licv === "lic_maindomain_num" && !isset($lic->$licv)) {
			$lic->$licv = $lic->lic_domain_num;
		}

		if ($l > $lic->$licv) {
			if ($login->isAdmin()) {
				$mess = $ghtml->show_error_message("The system is not at present working because there is not enough license for $res. " .
					"Please go to [b]  admin home -> advanced -> license update [/b]  and click on [b] get license from lxlabs [/b]. " .
					"You will have to first create a valid license at client.lxlabs.com.");
			} else {
				$mess = $ghtml->show_error_message("The system is not at present working because there is not enough license for $res. " .
					"Please contact your administrator.");
			}

			exit;
		}
	}
}

function __ac_desc_list($object, $cname = null)
{
	global $gbl, $sgbl, $login, $ghtml;

	if (!$cname) {
		$cname = $ghtml->frm_o_cname;
	}

	// Auxiliary Logins and All Auxiliaries are one page: for the admin the add form and tab are the
	// `auxiliary` class and the table lists every auxiliary login (`all_auxiliary`, with a Parent column).
	$listClass = $cname;
	if (($cname === 'auxiliary' || $cname === 'all_auxiliary') && is_object($object)
		&& method_exists($object, 'isAdmin') && $object->isAdmin()) {
		$cname = 'auxiliary';
		$listClass = 'all_auxiliary';
	}

	$rclass = $cname;

	$selflist = null;
	try {
		$selflist = $object->getSelfList();
	} catch (Throwable $e) {
		log_log("error", "getSelfList: " . $e->getMessage());
	}

//	check_for_license();
	$refresh = $ghtml->frm_list_refresh;

	if ($refresh === 'yes') {
		$object->clearList($cname);
		if ($listClass !== $cname) {
			$object->clearList($listClass);
		}
	}

	$alist = exec_class_method($rclass, "createListAlist", $object, $cname);

	if ($alist) {
		$ghtml->print_tab_block($alist);
	}

	$ghtml->print_content_begin();

	if ($selflist) {
		try {
			$ghtml->printShowSelectBox($selflist);
		} catch (Throwable $e) {
			log_log("error", "printShowSelectBox: " . $e->getMessage());
		}
	}

	$ghtml->print_message();

	// Auto Responders: one screen replaces the list, add, set and enable pages.
	if ($cname === 'autoresponder') {
		if (!class_exists('Autoresponder', false)) {
			$arLib = dirname(__DIR__) . '/driver/mmail/autoresponderlib.php';
			if (is_file($arLib)) {
				include_once $arLib;
			}
		}
	}
	if ($cname === 'autoresponder' && is_callable(array('Autoresponder', 'printStudio'))) {
		try {
			Autoresponder::printStudio($object);
		} catch (Throwable $e) {
			log_log("error", "printStudio autoresponder: " . $e->getMessage());
			$ghtml->print_inline_alert('The auto responder screen could not be loaded.', 'error');
		}
		$ghtml->print_content_end();

		return;
	}

	try {
		$updatelist = exec_class_method($rclass, "createListUpdateForm", $object, $cname);
	} catch (Throwable $e) {
		log_log("error", "createListUpdateForm $rclass: " . $e->getMessage());
		$updatelist = null;
	}

	if ($updatelist) {
		foreach ($updatelist as $u) {
			try {
				do_updateform($object, $u);
			} catch (Throwable $e) {
				log_log("error", "do_updateform $rclass $u: " . $e->getMessage());
			}
		}
	}

	try {
		if (exec_class_method($rclass, "createListAddForm", $object, $cname)) {
			// Collapsed until the Add button is clicked.
			$ghtml->printCollapsedAddForm($object, $cname, function () use ($object, $cname) {
				do_addform($object, $cname, null, true);
			});
		}
	} catch (Throwable $e) {
		log_log("error", "createListAddForm $rclass: " . $e->getMessage());
	}

	make_show_all($object, $cname);

	$pre = $post = null;

	if (isset($vlist['__m_message_pre'])) {
		$pre = $vlist['__m_message_pre'];
	}

	if (isset($vlist['__m_message_post'])) {
		$post = $vlist['__m_message_post'];
	}

	$ghtml->print_information('pre', 'list', $cname, "", $pre);

	try {
		if (exec_class_method($cname, "addListForm", $object, $cname)) {
			$ghtml->printListAddForm($object, $cname);
		}
	} catch (Throwable $e) {
		log_log("error", "addListForm $cname: " . $e->getMessage());
	}

	do_search($object, $listClass);

	do_list_class($object, $listClass);

	$ghtml->print_content_end();
}

function make_show_all($object, $cname)
{
	global $gbl, $sgbl, $login, $ghtml;

	dprint($ghtml->frm_clear_filter);

	if ($ghtml->frm_clear_filter === 'true') {
		$name = $object->getFilterVariableForThis($cname);
		unset($ghtml->__http_vars['frm_clear_filter']);
		$login->hpfilterUnset($name);
		$login->setUpdateSubaction();
	}
}

function __ac_desc_selectShow($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$cnamelist = $object->createShowClist("");
	$cname = "ffile";

	foreach ($cnamelist as $k => $v) {
		$cname = $k;

		break;
	}

?>

	<br/>
	<div style="background-color:#eee">
		<br/>
<?php

	$object->showRawPrint();
	$nlist = exec_class_method($cname, 'createSelectListNlist', $object);
	$ghtml->printSelectObjectTable($nlist, $object, $cname, null);
?>
	</div>
<?php
}

function get_return_url($action)
{
	global $gbl, $sgbl, $login, $ghtml;

	$var = "lx_{$action}_return_url";

	$url = $gbl->getSessionV("lx_http_referer");

	return $url;
}

function __ac_desc_showform($object)
{
}

function __ac_desc_Update($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$subaction = $ghtml->frm_subaction;
	$class = $ghtml->frm_o_cname;

	$list = null;

	if ($ghtml->frm_accountselect) {
		$list = explode(",", $ghtml->frm_accountselect);
	}

	// frm_change=updateall (update every object in Switch To Another) is no longer honoured:
	// the form has no such button and a hand-made request is treated as a plain update.

	if (!$class) {
		$ret = do_update($object, $subaction, $list);
	} else {
		$desc = get_classvar_description($class);

		if (csa($desc[0], "P")) {
			// Special object... UPdation Happens only to the parent and not to the select ed children. 
			// Example is the ffile class...

			$subaction = "{$class}_$subaction";

			$ret = do_update($object, $subaction, $list);
		} else {
			if (!$list) {
			//	print_die("List not set for Multiple Update");
			}

			foreach ($list as $l) {
				$ob = $object->getFromList($class, $l);
				$ret = do_update($ob, $subaction, null);
				// Multi-select update under a non-login parent: persist each
				// child now so a later $login->was() cannot skip the row.
				if (is_object($ob) && isset($ob->nname)
					&& function_exists('kloxo_finish_list_child_was')) {
					try {
						kloxo_finish_list_child_was($object, (string) $class, (string) $ob->nname);
					} catch (Throwable $e) {
						if (function_exists('log_log')) {
							log_log('error', 'finish list update was: ' . $e->getMessage());
						}
					}
				}
			}
		}
	}

	if (!isset($gbl->__this_redirect)) {
		if ($ret) {
			$pair = function_exists('kloxo_toast_update_pair')
				? kloxo_toast_update_pair($object, $subaction, is_string($class) ? $class : null)
				: array('updated_successfully', 'Settings');
			$gbl->__this_redirect = get_return_url("update")
				. '&frm_smessage=' . rawurlencode((string) $pair[0])
				. '&frm_m_smessage_data=' . rawurlencode((string) $pair[1]);
		} else {
			$what = function_exists('kloxo_toast_update_what')
				? kloxo_toast_update_what($object, $subaction, is_string($class) ? $class : null)
				: 'Settings';
			$gbl->__this_redirect = get_return_url("update")
				. '&frm_emessage=update_failed'
				. '&frm_m_emessage_data=' . rawurlencode($what);
		}
	}

	return $ret;
}

function security_check($oldvlist, $param)
{
	global $login;

	foreach ((array)$oldvlist as $k => $v) {
		if (csb($k, "__v")) {
			continue;
		}

		if ($v && $v[0] === 'M') {
			continue;
		}

		// Php treats null variables as unset. So we need to forcibly create a value for the variables 
		// that has been defined in the updateform. Stupdi php.
		$tmpvlist[$k] = 'newval';
	}

	// A submit button the form declares in __v_extra_buttons (e.g. Update Now) posts its own variable.
	if (is_array($oldvlist) && isset($oldvlist['__v_extra_buttons']) && is_array($oldvlist['__v_extra_buttons'])) {
		foreach ($oldvlist['__v_extra_buttons'] as $xb) {
			if (is_array($xb) && isset($xb['name']) && is_string($xb['name'])
				&& preg_match('/^frm_[a-z0-9_]+?_c_([a-z0-9_]+)$/i', $xb['name'], $xm) === 1) {
				$tmpvlist[$xm[1]] = 'newval';
			}
		}
	}

	unset($param['_accountselect']);

	foreach ((array)$param as $k => $v) {
		if (csb($k, "priv_s_")) {
			$k = strfrom($k, "priv_s_");
		}

		if (csb($k, "listpriv_s_")) {
			$k = strfrom($k, "listpriv_s_");
		}

		if (!isset($tmpvlist[$k])) {
			throw new lxException($login->getThrow("trying_to_access_an_unsettable_variable"), '', $k);
		}
	}
}

function do_update($object, $subaction, $list)
{
	global $gbl, $sgbl, $login, $ghtml;

	$class = lget_class($object);
	// LogWatch: a prior failed save left "--Select One--" in the POST/session.
	// Replace those with safe defaults before check_for_select_one aborts.
	if ($class === 'logwatch' && is_object($ghtml) && isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)) {
		$lwDefaults = array(
			'lw_format' => 'text',
			'lw_detail' => 'Low',
			'lw_range' => 'Yesterday',
			'lw_frequency' => 'daily',
			'lw_hour' => '6',
			'lw_minute' => '0',
		);
		foreach ($lwDefaults as $field => $def) {
			$k = 'frm_logwatch_c_' . $field;
			if (!array_key_exists($k, $ghtml->__http_vars)) {
				continue;
			}
			$v = $ghtml->__http_vars[$k];
			if ($v === '--Select One--' || $v === '' || $v === null) {
				$ghtml->__http_vars[$k] = $def;
			}
		}
		if (is_object($object) && method_exists($object, 'rememberShowReferer')) {
			$object->rememberShowReferer();
		}
	}
	$param = $ghtml->createCurrentParam($class);

	if ($list) {
		$param['_accountselect'] = $list;
	}

	// Finish already confirmed the tree. Re-running updateform extracts the
	// archive again under the panel worker and can die as HTTP 500.
	$oldvlist = array();
	if (!($class === 'lxbackup' && (string) $subaction === 'restore_confirm_confirm')) {
		$oldvlist = $object->updateform($subaction, $param);
	}

	if ($class !== 'lxbackup' && $class !== 'ufwfirewall' && $class !== 'fail2ban' && $class !== 'logwatch') {
		security_check($oldvlist, $param);
	}

	return do_desc_update($object, $subaction, $param);
}

function do_search($object, $cname)
{
	global $gbl, $sgbl, $login, $ghtml;

	$rclass = $cname;
	$nlist = exec_class_method($rclass, "createListSlist", $object);

	if ($nlist) {
		$ghtml->printSearchTable($nlist, $object, $cname);
	}
}

function __ac_desc_UpdateForm($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	if (!$object) {
		$ghtml->print_content_begin();
		$ghtml->print_inline_alert('Form could not be loaded.', 'error');
		$ghtml->print_content_end();

		return;
	}

	$selflist = null;
	try {
		$selflist = $object->getSelfList();
	} catch (Throwable $e) {
		log_log("error", "getSelfList: " . $e->getMessage());
	}
	$subaction = $ghtml->frm_subaction;

	kloxo_print_object_property_tabs($object);

	$ghtml->print_content_begin();

	try {
		$object->showRawPrint();
	} catch (lxException $e) {
		throw $e;
	} catch (Throwable $e) {
		log_log("error", "showRawPrint: " . $e->getMessage());
		echo '<div style="padding:16px">Could not display this page: '
			. htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</div>';
	}

	$ghtml->print_message();

	$sublist = $object->getMultiUpload($subaction);
	$formHtml = '';
	$contentNotice = '';
	$contentNoticeKind = 'info';
	$contentError = '';

	ob_start();
	try {
		if (is_array($sublist)) {
			foreach ($sublist as $subaction) {
				do_updateform($object, $subaction);
				echo "\n<br/> <br/> <br/>\n";
			}
		} else {
			do_updateform($object, $sublist);
		}
		$formHtml = (string) ob_get_clean();
	} catch (lxInfoException $e) {
		ob_end_clean();
		// Plain notice (e.g. "First add some autoresponders"): show at the
		// top of the content, above Switch To Another.
		$contentNotice = trim((string) $e->getMessage());
		$contentNoticeKind = 'info';
	} catch (lxException $e) {
		ob_end_clean();
		log_log("error", "do_updateform: " . $e->getMessage());
		$msg = trim((string) $e->getMessage());
		$val = (isset($e->value) && is_string($e->value)) ? trim($e->value) : '';
		if ($msg === '') {
			$msg = 'Form could not be loaded.';
		}
		$contentError = $msg . ($val !== '' ? ' ' . $val : '');
	} catch (Throwable $e) {
		ob_end_clean();
		log_log("error", "do_updateform: " . $e->getMessage());
		$contentError = 'Form could not be loaded.';
	}

	if ($contentNotice !== '') {
		$ghtml->print_inline_alert(htmlspecialchars($contentNotice, ENT_QUOTES), $contentNoticeKind);
	}
	if ($contentError !== '') {
		$ghtml->print_inline_alert(htmlspecialchars($contentError, ENT_QUOTES), 'error');
	}

	if ($selflist) {
		$ghtml->printShowSelectBox($selflist);
	}

	if ($formHtml !== '') {
		echo $formHtml;
	}

	$ghtml->print_content_end();
}

function do_updateform($object, $subaction)
{
	global $gbl, $sgbl, $login, $ghtml;

	if (function_exists('kloxo_refuse_stats_protect')) {
		kloxo_refuse_stats_protect($subaction);
	}

	$class = lget_class($object);
	$parent = null;
	try {
		$parent = $object->getParentO();
	} catch (Throwable $e) {
		log_log("error", "do_updateform getParentO: " . $e->getMessage());
	}
	$qparent = is_object($parent) ? $parent : $object;
	$_tsubaction = null;

	if ($subaction) {
		$_tsubaction = "_" . $subaction;

		$udesc = get_classvar_description($class, "__acdesc_update" . $_tsubaction);
		$title = null;

		if ($udesc) {
			$title = $udesc[2];
		}

		$gbl->setSessionV("lx_update_return_url", "/display.php?" . $ghtml->get_get_from_current_post(null));

		$param = $ghtml->createCurrentParam($class);

		if ($ghtml->frm_accountselect) {
			$list = explode(",", $ghtml->frm_accountselect);
			$param['_accountselect'] = $list;
		}

		$vlist = $object->updateform($subaction, $param);
		if (!is_array($vlist)) {
			$vlist = array();
		}

		$tparam = null;

		if (isset($vlist['__v_param'])) {
			$tparam = $vlist['__v_param'];
		}

		if (isset($vlist['__v_childheir'])) {
			if ($vlist['__v_childheir']) {
				$var = $vlist['__v_childheir'];
				$o = $object->$var;
			} else {
				$o = $object;
			}

			/// Hack mega hack.. Adding tparam to the http_vars variable so that do_resource will get them.
			if ($tparam) {
				foreach ($tparam as $k => $v) {
					$param["frm_" . $class . "_c_" . $k] = $v;
					$ghtml->__http_vars["frm_{$class}_c_{$k}"] = $v;
				}
			}

			$ghtml->do_resource($gbl->__var_restore_tree, $o, 0, false, $vlist['__v_resourcefunc'], true, false);

			if ($vlist['__v_showcheckboxflag']) {
				print_time('full', "Page Generation Took");

				return;
			}
		}

		// Hack Hack Hack... Cannot handle file permissions neatly now... Just calling the whole thing..
		if (isset($vlist['file_permission_f'])) {
			$ghtml->print_file_permissions($object);
			if (class_exists('Ffile') && is_callable(array('Ffile', 'printBoard'))) {
				Ffile::printBoard($object, 'perm');
			}

			return;
		}

		if (isset($vlist['file_ownership_f'])) {
			$ghtml->print_file_ownership($object);
			if (class_exists('Ffile') && is_callable(array('Ffile', 'printBoard'))) {
				Ffile::printBoard($object, 'own');
			}

			return;
		}

		$header = $ghtml->object_variable_startblock($object, null, $title);
		if (is_object($header)) {
			if (!empty($vlist['__v_form_target']) && is_string($vlist['__v_form_target'])) {
				$tgt = trim($vlist['__v_form_target']);
				$tgtLower = strtolower($tgt);
				if (in_array($tgtLower, array('_blank', '_self', '_top'), true)
					|| preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $tgt) === 1) {
					$header->target = $tgtLower === $tgt ? $tgtLower : $tgt;
				}
			}
			if (!empty($vlist['__v_form_nobusy'])) {
				$header->nobusy = true;
			}
		}
		$string[] = $header;
		$string[] = $ghtml->object_inherit_classpath();
		$ret['variable'] = $vlist;

		if (!empty($vlist['__v_form_iframe']) && is_string($vlist['__v_form_iframe'])
			&& preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $vlist['__v_form_iframe']) === 1) {
			$iframeName = $vlist['__v_form_iframe'];
			echo '<iframe name="' . htmlspecialchars($iframeName, ENT_QUOTES)
				. '" id="' . htmlspecialchars($iframeName, ENT_QUOTES)
				. '" title="Database backup download" '
				. 'style="position:absolute;width:0;height:0;border:0;clip:rect(0,0,0,0)" '
				. 'aria-hidden="true"></iframe>';
		}

		if (isset($vlist['__v_next'])) {
			$ret['action'] = 'updateform';
			$ret['subaction'] = $vlist['__v_next'];
		} else {
			$ret['action'] = "update";
			$ret['subaction'] = $subaction;
		}

		$param = null;

		if ($tparam) {
			foreach ($tparam as $k => $v) {
				$param["frm_{$class}_c_$k"] = $v;
			}

			$string[] = $ghtml->object_variable_hiddenlist($param);
		}

		$string[] = create_xml($qparent, $object, $ret);

		$pre = $post = null;

		if (isset($vlist['__m_message_pre'])) {
			$pre = $vlist['__m_message_pre'];
		}

		if (isset($vlist['__m_message_post'])) {
			$post = $vlist['__m_message_post'];
		}

		try {
			$ghtml->print_information('pre', 'updateform', $class, $subaction, $pre);
		} catch (Throwable $e) {
			log_log("error", "print_information pre: " . $e->getMessage());
		}

		$ghtml->xml_print_page($string);

		try {
			$ghtml->print_information('post', 'updateform', $class, $subaction, $post);
		} catch (Throwable $e) {
			log_log("error", "print_information post: " . $e->getMessage());
		}
	}
}

function __ac_desc_add($object, $param = null)
{
	global $gbl, $sgbl, $login, $ghtml;

	$class = $ghtml->frm_o_cname;

	if (!$param) {
		$param = $ghtml->createCurrentParam($class);
	}

	// Traceroute: session host + hop list only — never create a DB child or
	// touch quota (admin and client both use a=list&c=traceroute + Trace).
	if ($class === 'traceroute') {
		if (!class_exists('traceroute', false)) {
			include_once dirname(__DIR__) . '/lib/html/traceroute.php';
		}
		if (class_exists('traceroute', false)
			&& method_exists('traceroute', 'submitTraceAndRedirect')) {
			traceroute::submitTraceAndRedirect(is_array($param) ? $param : array());
		}
		return;
	}

	// Add Client / Domain: hold sync spawns and skip kloxo-backend until after
	// the redirect is flushed (busy spinner used to wait on useradd / nginx -t).
	if ($class === 'client' || $class === 'domain' || $class === 'subdomain') {
		if (function_exists('kloxo_hold_background_spawn')) {
			kloxo_hold_background_spawn(true);
		}
		if (function_exists('kloxo_skip_was_now')) {
			kloxo_skip_was_now();
		} else {
			$GLOBALS['kloxo_skip_was'] = true;
			if (is_object($gbl)) {
				$gbl->__kloxo_skip_was = true;
			}
		}
	}

	do_desc_add($object, $class, $param);

	if (!isset($gbl->__this_redirect)) {
		if (exec_class_method($class, "createListAlist", $object, $class)) {
			$gbl->__this_redirect = $ghtml->getFullUrl("a=list&c=$class");
		} else {
			$gbl->__this_redirect = $ghtml->getFullUrl("a=show");
		}
	}

	$descr = get_description($class);
	if (function_exists('kloxo_toast_resolve_label')) {
		$resolved = kloxo_toast_resolve_label((string) $descr);
		if ($resolved !== '') {
			$descr = $resolved;
		}
	}
	$gbl->__this_redirect .= '&frm_smessage=added_successfully'
		. '&frm_m_smessage_data=' . rawurlencode((string) $descr);

	if ($class === 'domain' || $class === 'subdomain' || $class === 'client' || $class === 'vps') {
		$gbl->setSessionV('__refresh_lpanel', 'true');
	}
	// DNS templates already wrote in postAdd; redirect now so the browser
	// is not held on login->was() / kloxo-backend (record is already saved).
	if ($class === 'dnstemplate') {
		if (function_exists('kloxo_finish_local_redirect')) {
			kloxo_finish_local_redirect();
		}
		$gbl->__kloxo_skip_was = true;
		$GLOBALS['kloxo_skip_was'] = true;
	}
	// Add Client: SQLite write + redirect + fastcgi_finish_request, then spawn.
	if ($class === 'client' && function_exists('kloxo_finish_client_add')) {
		$nname = '';
		if (is_array($param) && isset($param['nname'])) {
			$nname = trim((string) $param['nname']);
		}
		if ($nname === '' && is_object($ghtml) && isset($ghtml->__http_vars['frm_client_c_nname'])) {
			$nname = trim((string) $ghtml->__http_vars['frm_client_c_nname']);
		}
		kloxo_finish_client_add($nname, $object);
	}
	// Add Domain / Subdomain: same pattern — do not wait on nginx/DNS/mail sync.
	if (($class === 'domain' || $class === 'subdomain') && function_exists('kloxo_finish_domain_add')) {
		$nname = '';
		if (is_array($param) && isset($param['nname'])) {
			$nname = trim((string) $param['nname']);
		}
		if ($nname === '' && is_object($ghtml)) {
			$key = 'frm_' . $class . '_c_nname';
			if (isset($ghtml->__http_vars[$key])) {
				$nname = trim((string) $ghtml->__http_vars[$key]);
			}
		}
		// A subdomain posts only its first label; do_desc_add works on a copy of
		// $param, so append the parent here or the new row is never matched.
		if ($class === 'subdomain' && function_exists('kloxo_added_domain_name')) {
			$sp = is_array($param) ? $param : array();
			$sp['nname'] = $nname;
			if (!isset($sp['subdomain_parent']) && is_object($ghtml)
				&& isset($ghtml->__http_vars['frm_subdomain_c_subdomain_parent'])) {
				$sp['subdomain_parent'] = (string) $ghtml->__http_vars['frm_subdomain_c_subdomain_parent'];
			}
			$nname = kloxo_added_domain_name('subdomain', $sp, $object);
		}
		kloxo_finish_domain_add($nname, $object);
	}
	// Add Database / FTP / Mail / Cron / SSL / etc. under a client or domain:
	// write the new child on the real parent (same toast-without-row class as
	// domain delete). Domain/Client/DNS template already exited above.
	if ($class !== 'client' && $class !== 'domain' && $class !== 'subdomain'
		&& $class !== 'dnstemplate' && $class !== 'vps'
		&& is_object($object) && function_exists('kloxo_finish_list_adds')) {
		try {
			kloxo_finish_list_adds($object, (string) $class);
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'finish list adds: ' . $e->getMessage());
			}
		}
	}
}

function check_for_select_one($param)
{
	global $gbl, $sgbl, $login, $ghtml;

	foreach ((array)$param as $k => $v) {
		if ($ghtml->isSelectOne($v)) {
			throw new lxException($login->getThrow("please_select_value"), '', $k);
		}
	}
}

function __ac_desc_continue($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$cname = $ghtml->frm_o_cname;

	$numvar = $cname . "_num";

	if (is_object($object) && method_exists($object, 'ensureAdminResourcePriv')) {
		$object->ensureAdminResourcePriv();
	}
	if (is_object($object) && $object->isQuotaVariable($numvar)
		&& isset($object->used) && is_object($object->used)
		&& isset($object->priv) && is_object($object->priv)) {
		if (isQuotaGreaterThan($object->used->$numvar ?? 0, $object->priv->$numvar ?? 'Unlimited')) {
			throw new lxException($login->getThrow("quota_exceeded"), '', "{$cname} - {$numvar}");
		}
	}

	$param = $ghtml->createCurrentParam($cname);

	$continueaction = $ghtml->frm_continueaction;
	$ret = exec_class_method($cname, 'continueForm', $object, $cname, $param, $continueaction);
	if (!is_array($ret)) {
		$ret = array('action' => 'add', 'variable' => array(), 'param' => is_array($param) ? $param : array());
	}

	if (($ret['action'] ?? '') === 'addnow') {
		__ac_desc_add($object, $ret['param']);

		return;
	}

	// continue was deferred (Add Client plan→addnow must not flush chrome
	// first). This step needs the normal page shell for the next form.
	if (function_exists('kloxo_flush_deferred_chrome_for_form')) {
		kloxo_flush_deferred_chrome_for_form();
	}

	$alist = exec_class_method($cname, "createListAlist", $object, $cname);

	if ($alist) {
		$ghtml->print_tab_block($alist);
	}

	$ghtml->print_content_begin();

	$ghtml->print_message();

	$string[] = $ghtml->object_variable_startblock($object, $cname, "Continue Add $cname");

	$string[] = $ghtml->object_inherit_classpath();
	$string[] = $ghtml->object_variable_hidden("frm_o_cname", $cname);

	$tparam = $ret['param'];
	$vlist = $ret['variable'];

	if (isset($tparam['nname']) && exists_in_db($object->__masterserver, $cname, $tparam['nname'])) {
		throw new lxException($login->getThrow("already_exists"), '', "{$tparam['nname']} in {$cname}");
	}

	$param = null;

	foreach ($tparam as $k => $v) {
		$param["frm_" . $cname . "_c_" . $k] = $v;
	}

	$string[] = $ghtml->object_variable_hiddenlist($param);

	$string[] = create_xml($object, $cname, $ret);

	$pre = $post = null;

	if (isset($vlist['__m_message_pre'])) {
		$pre = $vlist['__m_message_pre'];
	}
	if (isset($vlist['__m_message_post'])) {
		$post = $vlist['__m_message_post'];
	}

	$ghtml->print_information('pre', 'continueform', "", $continueaction, $pre);
	$ghtml->xml_print_page($string);
	$ghtml->print_information('post', 'continueform', "", $continueaction, $post);

	$ghtml->print_content_end();
}

function __ac_desc_addform($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$cname = $ghtml->frm_o_cname;
	$dttype = $ghtml->frm_dttype;

	if (exec_class_method($cname, "consumeUnderParent")) {
		showParentProperty($object);
	}

	$selflist = $object->getSelfList();

	$alist = exec_class_method($cname, "createAddformAlist", $object, $cname, $dttype);

	if ($alist) {
		$ghtml->print_tab_block($alist);
	} else {
		$object->createShowPropertyList($alist);

		$nalist = $alist['property'];
		$ghtml->print_tab_block($nalist);
	}

	$ghtml->print_content_begin();

	if ($selflist) {
		$ghtml->printShowSelectBox($selflist);
	}

	$ghtml->print_message();

	do_addform($object, $cname, $dttype);

	if (exec_class_method($cname, "createAddformList", $object, $cname)) {
		do_list_class($object, $cname);
	}

	$ghtml->print_content_end();
}

function do_addform($object, $class, $dttype = null, $notitleflag = false)
{
	global $gbl, $sgbl, $login, $ghtml;

	$gbl->setSessionV("lx_add_return_url", "/display.php?" . $ghtml->get_get_from_current_post(null));

	$cdesc = get_description($class);
	if (is_array($dttype) && isset($dttype['val']) && $dttype['val'] !== '') {
		$cdesc = $dttype['val'];
	}

	$ret = exec_class_method($class, 'addform', $object, $class, $dttype);
	if (!is_array($ret)) {
		$ret = array('variable' => array(), 'action' => 'add');
	}
	if (!isset($ret['variable']) || !is_array($ret['variable'])) {
		$ret['variable'] = array();
	}

	if ($notitleflag) {
		$title = null;
	} elseif (isset($ret['variable']['__v_title']) && is_string($ret['variable']['__v_title'])
		&& $ret['variable']['__v_title'] !== '') {
		$title = $ret['variable']['__v_title'];
	} else {
		$title = "Add $cdesc";
	}
	$string[] = $ghtml->object_variable_startblock($object, $class, $title);

	$string[] = $ghtml->object_inherit_classpath();
	$string[] = $ghtml->object_variable_hidden("frm_o_cname", $class);
	$string[] = $ghtml->object_variable_hidden("frm_dttype", $dttype);

	if (is_array($dttype) && isset($dttype['var'])) {
		$ret['variable'][$dttype['var']] = array('h', $dttype['val'] ?? '');
	}

	$string[] = create_xml($object, $class, $ret);

	$vlist = $ret['variable'];

	$pre = $post = null;

	if (isset($vlist['__m_message_pre'])) {
		$pre = $vlist['__m_message_pre'];
	}
	if (isset($vlist['__m_message_post'])) {
		$post = $vlist['__m_message_post'];
	}

	$dtval = (is_array($dttype) && isset($dttype['val'])) ? $dttype['val'] : '';
	$ghtml->print_information('pre', 'addform', $class, $dtval, $pre);
	$ghtml->xml_print_page($string);
	$ghtml->print_information('post', 'addform', $class, $dtval, $post);
}

function create_xml($object, $stuff, $ret)
{
	global $gbl, $sgbl, $login, $ghtml;

	if (is_object($stuff)) {
		$class = lget_class($stuff);
	} else {
		$class = $stuff;
	}

	$vlist = isset($ret['variable']) && is_array($ret['variable']) ? $ret['variable'] : array();
	$action = $ret['action'] ?? 'update';

	$string = null;

	foreach ($vlist as $k => $v) {
		if (csb($k, "__c_")) {
			$cmd = substr($k, 4);
			$cmd = substr($cmd, 0, strpos($cmd, '_'));
			$string[] = $ghtml->object_variable_command($cmd, $v);

			continue;
		}

		if (csb($k, "__v_") || csb($k, "__m_")) {
			continue;
		}

		// Hack hack:: used_s is handled separately.. There is no other way, since without any other way to recognize it, 
		// quota variables  defaults to priv...
		$descr = array('', '', is_string($k) ? $k : '');
		if (!csb($k, "used_s")) {
			if (is_array($v) && isset($v[1]) && $ghtml->is_special_variable($v[1])) {
				//
			} else {
				$descr = $ghtml->get_classvar_description_after_overload($class, $k);

				if (!is_array($descr) || count($descr) < 3) {
					dprint("Variable $k in $class Not Defined... <br/> \n");
					$descr = array($class, $k, "Not Defined");
				}
			}

			lxclass::resolve_class_differences($class, $k, $dclass, $dk);
		}

		if ($k === "old_password_f" || $k === "reveal_password_f") {
			$string[] = $ghtml->object_variable_oldpassword($dclass, $k, $descr);

			continue;
		}

		if ($k === "password" || $k === "dbpassword") {
			$string[] = $ghtml->object_variable_password($class, $k);

			continue;
		}

		if (is_array($v) && isset($v[0])) {
			if ($v[0] === 'icon') {
				$opt = (isset($v[1]) && is_array($v[1])) ? $v[1] : array('value' => $v[1] ?? '');
				$string[] = $ghtml->object_variable_icon($stuff, $k, $opt);
				$opt = null;

				continue;
			}

			if (csa($v[0], 'I')) {
				if ($v[1] && is_array($v[1])) {
					$opt = $v[1];
				} else {
					$opt['value'] = $v[1];
				}

				$string[] = $ghtml->object_variable_image($stuff, $k, $opt);
				$opt = null;

				continue;
			}

			if (csa($v[0], 'L')) {
				if ($v[1] && is_array($v[1])) {
					$opt = $v[1];
				} else {
					$opt['fvalue'] = $v[1];
				}

				$string[] = $ghtml->object_variable_fileselect($stuff, $k, $opt);
				$opt = null;

				continue;
			}

			if (csa($v[0], 'm')) {
				if ($v[1] && is_array($v[1])) {
					$opt = $v[1];
				} else {
					$opt['value'] = $v[1];
				}

				$string[] = $ghtml->object_variable_modify($stuff, $k, $opt);
				$opt = null;

				continue;
			}

			if (csa($v[0], 'E')) {
				if (!$v[1]) {
					$list = exec_class_method($dclass, "getSelectList", $object, $dk);
				} else {
					$list = $v[1];
				}

				$string[] = $ghtml->object_variable_selectradio($class, $k, $list);
				$list = null;

				continue;
			}

			if (csa($v[0], 's')) {
				if (!isset($v[1]) || $v[1] === null || $v[1] === false || $v[1] === '') {
					$list = exec_class_method($dclass, "getSelectList", $object, $dk);
				} else {
					$list = $v[1];
				}
				if (!is_array($list)) {
					$list = array();
				}

				$string[] = $ghtml->object_variable_select($stuff, $k, $list);
				$list = null;

				continue;
			}

			if (csa($v[0], 'A')) {
				if (!$v[1]) {
					$list = exec_class_method($dclass, "getSelectList", $object, $dk);
				} else {
					$list = $v[1];
				}

				$string[] = $ghtml->object_variable_select($stuff, $k, $list, true);
				$list = null;

				continue;
			}

			if (csa($v[0], 'Q')) {
				$string[] = $ghtml->object_variable_listquota($object, $stuff, $k, $v[1]);

				continue;
			}

			if (csa($v[0], 'U')) {
				if (!$v[1]) {
					$list = exec_class_method($dclass, "getSelectList", $object, $dk);
				} else {
					$list = $v[1];
				}

				$string[] = $ghtml->object_variable_multiselect($stuff, $k, $list);
			//	$list = null;

				continue;
			}

			if (csa($v[0], 'V')) {
				$string[] = $ghtml->object_variable_htmltextarea($stuff, $k, $v[1]);

				continue;
			}

			if (csa($v[0], 't')) {
				$string[] = $ghtml->object_variable_textarea($stuff, $k, $v[1]);

				continue;
			}

			if (csa($v[0], 'T')) {
				$string[] = $ghtml->object_variable_textarea($stuff, $k, $v[1], true);

				continue;
			}

			if (csa($v[0], 'h')) {
				$string[] = $ghtml->object_variable_hidden("frm_" . $class . "_c_" . $k, $v[1]);

				continue;
			}

			if (csa($v[0], 'f')) {
				$string[] = $ghtml->object_variable_check($stuff, $k, $v[1]);

				continue;
			}

			if (csa($v[0], 'M')) {
				$string[] = $ghtml->object_variable_nomodify($stuff, $k, $v[1]);

				continue;
			}

			if (csa($v[0], 'W')) {
				$string[] = $ghtml->object_variable_warning($stuff, $k, $v[1]);

				continue;
			}
		}

		if (csa($descr[0], 'F')) {
			$string[] = $ghtml->object_variable_file($stuff, $k);

			continue;
		}

		if (csa($descr[0], 'E')) {
			$list = exec_class_method($dclass, "getSelectList", $object, $dk);
			$string[] = $ghtml->object_variable_selectradio($stuff, $k, $list);

			continue;
		}

		if (csa($descr[0], 'U')) {
			$list = exec_class_method($dclass, "getSelectList", $object, $dk);
			$string[] = $ghtml->object_variable_multiselect($stuff, $k, $list);

			continue;
		}

		if (csa($descr[0], 'f')) {
			$string[] = $ghtml->object_variable_check($stuff, $k);

			continue;
		}

		if (csa($descr[0], 'e') || csa($descr[0], 's')) {
			$list = exec_class_method($dclass, "getSelectList", $object, $dk);
			$string[] = $ghtml->object_variable_select($stuff, $k, $list, false);

			continue;
		}

		if (csa($descr[0], 'A')) {
			$list = exec_class_method($dclass, "getSelectList", $object, $dk);
			$string[] = $ghtml->object_variable_select($stuff, $k, $list, true);

			continue;
		}

		if (csa($descr[0], 't')) {
			$string[] = $ghtml->object_variable_textarea($stuff, $k);

			continue;
		}

		if (csa($descr[0], 'T')) {
			$string[] = $ghtml->object_variable_textarea($stuff, $k, null, true);

			continue;
		}

		if (csa($descr[0], 'q')) {
			$string[] = $ghtml->object_variable_quota($object, $stuff, $k);

			continue;
		}

		if (csa($descr[0], 'Q')) {
			$string[] = $ghtml->object_variable_listquota($object, $stuff, $k);

			continue;
		}

		$string[] = $ghtml->object_variable_modify($stuff, $k);
	}

/*
	if (isset($gbl->c_session->ssession_vars['__tmp_csrf_token'])) {
		$token = $gbl->c_session->ssession_vars['__tmp_csrf_token'];
	} else {
		$token = randomString(64);

		$gbl->setSessionV('__tmp_csrf_token', $token);
		$gbl->c_session->write();
	}
*/
//	$token = getCSRFToken();

//	$string[] = $ghtml->object_variable_hidden("frm_token", $token);

	$string[] = $ghtml->object_variable_hidden("frm_action", $action);

	if (isset($ret['subaction'])) {
		$string[] = $ghtml->object_variable_hidden("frm_subaction", $ret['subaction']);
	}

	if (isset($ret['continueaction'])) {
		$string[] = $ghtml->object_variable_hidden("frm_continueaction", $ret['continueaction']);
	}

	$button = null;

	if (isset($vlist['__v_button'])) {
		if ($vlist['__v_button']) {
			$button = $vlist['__v_button'];
		}
	} else {
		$button = $action;
	}

	// MR -- change frm_change to hidden and button with frm_submit/frm_submit_all
	// for fix updateall issue

	$string[] = $ghtml->object_variable_hidden("frm_change", $button);

	if ($button) {
		$btnVar = $ghtml->object_variable_button($button);
		if (isset($vlist['__v_extra_buttons']) && is_array($vlist['__v_extra_buttons'])) {
			$btnVar->extras = $vlist['__v_extra_buttons'];
		}
		$string[] = $btnVar;
	}

	// No Updateall button: a form updates the object on screen only (the button applied the
	// same values to every object in Switch To Another). `__v_updateall_button` entries in the
	// form lists are inert.

	return $string;
}

function resolve_single_child($object, $class, $nname)
{
	if (char_search_a($class, "_s_") || char_search_a($class, "-")) {
		if (csa($class, "_s_")) {
			$olist = explode("_s_", $class);
		} else if (csa($class, "-")) {
			$olist = explode('-', $class);
		}

		$object = $object->getFromList($olist[0], $nname);
		$olist[0] = null;
		unset($olist[0]);

		foreach ($olist as $o) {
			$object = $object->getObject($o);
		}
	} else {
		$object = $object->getFromList($class, $nname);
	}

	return $object;
}

function print_navigation($navig)
{
	global $gbl, $sgbl, $login, $ghtml;

	$skin_name = 'simplicity';
	$button_type = $login->getSpecialObject('sp_specialplay')->button_type;

	if ($ghtml->isSelectShow()) {
		return;
	}

	$img_path = $login->getSkinDir();
	$imgleftpoint = "$img_path/images/left_point.gif";
	$imgrightpoint = "$img_path/images/right_point.gif";
	$xpos = 0;
	$navigmenu = isset($gbl->__navigmenu) && is_array($gbl->__navigmenu) ? $gbl->__navigmenu : array();

	$icondir = get_image_path();

	if ($login->getSpecialObject('sp_specialplay')->isOn('show_navig')) {
		$vis = 'visible';
		$imgpoint = $imgleftpoint;
	} else {
		$vis = 'hidden';
		$imgpoint = $imgrightpoint;
	}

	if ($gbl->isOn('show_lpanel')) {
		$imgleftpanel = $imgleftpoint;
	} else {
		$imgleftpanel = $imgrightpoint;
	}

	$imgpoint = null;

	$navtxt = null;
	$navigpoint = null;

	$buttonpath = get_image_path();

	$url = $ghtml->get_get_from_current_post(null);

	$url = '/display.php?' . $url;
	$description = array(2 => '', 'desc' => '', 'help' => '');
	$path = $post = $file = $name = $image = $__t_identity = null;
	try {
		$description = $ghtml->getActionDetails($url, null, $buttonpath, $path, $post, $file, $name, $image, $__t_identity);
		if (!is_array($description)) {
			$description = array(2 => '', 'desc' => '', 'help' => '');
		}
		if (!isset($description['desc'])) {
			$description['desc'] = isset($description[2]) ? $description[2] : '';
		}
	} catch (Throwable $e) {
		log_log("error", "print_navigation details: " . $e->getMessage());
	}

	$ghtml->save_non_existant_image($image);
	$demoimg = null;
	$ob = $gbl->__c_object;

	// Hack to fix a bug reported by samuel.

	if (!$ob) {
		return;
	}

	$imgstr = null;

	if ($ghtml->frm_action === 'show') {
		$list = $ob->createShowMainImageList();

		// Escaped title/src (security ZZ4).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		foreach ((array)$list as $k => $v) {
			if ($v) {
				if (isset($ob->$k)) {
					$img = $ghtml->get_image($buttonpath, $ob->getClass(), "{$k}_v_" . $ob->$k, ".gif");
					$imgstr[] = '<span title="' . $esc($k . ' is ' . $ob->$k) . '"><img src="'
						. $esc($img) . '" width="20" height="20" alt=""></span>';
				}
			} else {
				$disp = $ob->display($k);
				$img = $ghtml->get_image($buttonpath, $ob->getClass(), "{$k}_v_" . $disp, ".gif");
				$imgstr[] = '<span title="' . $esc($k . ' is ' . $disp) . '"><img src="'
					. $esc($img) . '" width="20" height="20" alt=""></span>';
			}
		}
	}

	if ($imgstr) {
		$imgstr = implode(" ", $imgstr);
	}

	if ($ob->isLxclient() && $ob->getSpecialObject('sp_specialplay') && $ob->getSpecialObject('sp_specialplay')->isOn('demo_status')) {
		$_timg = $ghtml->get_image($buttonpath, $ob->getClass(), "updateform_demo_status", ".gif");
		$demoimg = '<span title="Account is Demo"><img src="'
			. htmlspecialchars((string) $_timg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt=""></span>';
	}

	if ($sgbl->isBlackBackground()) {
		$imgstr = null;
		$image = "$icondir/black.gif";
	}

	// MR -- need add table around div to resolv div height!
	$padd = "2px";
?>
	<script>
		var gl_imgrightpoint = '<?=$imgleftpoint?>';
		var gl_imgleftpoint = '<?=$imgrightpoint?>';
	</script>

<table class="tbl_navigation"><tr><td nowrap='nowarp'>
<div style="padding: 2px">
<?php
		if ($button_type !== 'image') {
			$class = 'if16';
?>
			<?php
			// Atlas crumb icon: a Font Awesome Free SVG for the kind of object shown, in a soft tile.
			// The old icon-font glyph (red, same on every page) stays only as the fallback when no SVG is found.
			$crumbIco = kloxo_crumb_icon_svg($ob);
			if ($crumbIco !== '') {
			?>
			<div style="float: left;margin-top: 0"><span class="kloxo-crumb-ico"><?= $crumbIco ?></span></div>
			<?php } else { ?>
			<div style="float: left;margin-top: 0">&nbsp;<span class="<?= $class ?>" style="color: #c22">&#xf009;</span>&nbsp;</div>
			<?php } ?>
<?php
		} else {
			$img_height = '20';
?>
			<div style="float: left"><?="$imgstr $demoimg"?><img height="<?= $img_height ?>" src="<?=$image?>"></div>
<?php
		}

		$forecolorstring = null;

		if ($sgbl->isBlackBackground()) {
			$forecolorstring = "style='color:gray'";
		}

		foreach ((array)$navig as $k => $h) {
			$menu0 = (isset($navigmenu[$k][0]) && is_string($navigmenu[$k][0])) ? $navigmenu[$k][0] : '';
			$menuObj = (isset($navigmenu[$k][1]) && is_object($navigmenu[$k][1])) ? $navigmenu[$k][1] : null;
			$nextObj = (isset($navigmenu[$k + 1][1]) && is_object($navigmenu[$k + 1][1])) ? $navigmenu[$k + 1][1] : null;
			if ($k > 0 && $menuObj && function_exists('kloxo_navig_skip_crumb')
				&& kloxo_navig_skip_crumb($menuObj)) {
				continue;
			}
			if ($k > 0 && $menu0 === 'list' && $nextObj && function_exists('kloxo_navig_skip_crumb')
				&& kloxo_navig_skip_crumb($nextObj)) {
				continue;
			}
			//You have to actually get only the filters of the parents of this object. But let us just print all the filters anyway.
			$url = $ghtml->get_get_from_post(null, $h);
			$url = "/display.php?$url";
			$desc = $ghtml->getActionDescr('', $h, $class, $var, $name);
			$image = $ghtml->get_image($buttonpath, $class, $var, ".gif");
			$desc['help'] = $ghtml->get_action_or_display_help($desc['help'], 'action');
		//	$nname = substr($name, 0, 19);
			$nname = $name;

			$bracketedname = null;

			if (!isset($navigmenu[$k][0]) || $navigmenu[$k][0] != 'list') {
			//	$bracketedname = "&nbsp;($nname)";
				$bracketedname = '';
				$desc['desc'] = "$nname";
			}

			$menustring = null;
			// Escaped breadcrumb href/label (security GGG1).
			$urlEsc = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$descEsc = htmlspecialchars((string) ($desc['desc'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$brEsc = htmlspecialchars((string) $bracketedname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$paddEsc = htmlspecialchars((string) $padd, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

			<div style="float:left; padding-top: <?= $paddEsc ?>;">&nbsp;<a href="<?= $urlEsc ?>"><b><?= $descEsc ?><?= $brEsc ?></b></a>&nbsp;&#x0097;</div>
<?php
		}


		$ob = $gbl->__c_object;
		$name = $ob->getId();
		$imgstr = array();

		if ($ghtml->frm_action === 'show') {

			$list = $ob->createShowImageList();

			// Escaped title/src (security ZZ4).
			$esc = static function ($s): string {
				return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			};
			foreach ((array)$list as $k => $v) {
				if ($v) {
					if (isset($ob->$k)) {
						$img = $ghtml->get_image($buttonpath, $ob->getClass(), "{$k}_v_" . $ob->$k, ".gif");
						$imgstr[] = '<span title="' . $esc($k . ' is ' . $ob->$k) . '"><img src="'
							. $esc($img) . '" width="9" height="9" alt=""></span>';
					}
				} else {
					$disp = $ob->display($k);
					$img = $ghtml->get_image($buttonpath, $ob->getClass(), "{$k}_v_{$disp}", ".gif");
					$imgstr[] = '<span title="' . $esc($k . ' is ' . $disp) . '"><img src="'
						. $esc($img) . '" width="9" height="9" alt=""></span>';
				}
			}
		}

		if ($sgbl->isKloxo() && isset($gbl->c_session) && is_object($gbl->c_session)
			&& isset($gbl->c_session->ssl_param['backbase']) && $gbl->c_session->ssl_param['backbase']) {
			$s = $gbl->c_session->ssl_param;
			$v = $s['backbase'];
			$pcl = $s['parent_clname'];
			$selfip = $_SERVER['SERVER_NAME'];
			$curl = "/display.php?{$ghtml->get_get_from_current_post(array('frm_emessage', 'frm_ssl'))}";
			$kloxourl = "&frm_ndskshortcut_c_vpsparent_clname=$pcl";

		} else {
			$v = "/display.php";
			$curl = "/display.php?{$ghtml->get_get_from_current_post(null)}";
			$kloxourl = null;
		}

		$iconpath = get_image_path();
		$ac_descr = $ghtml->getActionDetails($curl, null, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);
		$curl = base64_encode($curl);
		$desc = "{$ac_descr['desc']} $__t_identity";
		$desc = urlencode($desc);

		$shurl = "$v?frm_o_cname=ndskshortcut&frm_ndskshortcut_c_ttype=favorite&frm_ndskshortcut_c_url=$curl&frm_action=add&frm_ndskshortcut_c_description=$desc$kloxourl";

		$clienttype = null;

		if ($ob->isClient() && $ghtml->frm_action === 'show') {
			$clienttype = ucfirst($ob->cttype);
			$clienttype = "$clienttype ";
		}

		$fullimgstr = implode(" ", $imgstr);
		// Escaped nav chrome (security NNN1).
		$esc = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$clienttypeEsc = $esc($clienttype);
		$descEsc = $esc(trim((string) ($description['desc'] ?? '')));
		// A parent opening a client's Home reads "admin — Clients — {Customer Home}"
		// with no hint which client it is; name the client instead
		// ("admin — Clients — hitpublish") and drop the generic braces.
		$crumbOpen = '{';
		$crumbClose = '}';
		if (function_exists('kloxo_crumb_client_name')) {
			$crumbName = kloxo_crumb_client_name($ob, $login, (string) $ghtml->frm_action);
			if ($crumbName !== null) {
				$crumbOpen = '<b>';
				$crumbClose = '</b>';
				$clienttypeEsc = '';
				$descEsc = $esc($crumbName);
			}
		}
		$kEsc = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $k) ?: '0';
		$paddEsc = preg_match('/^[0-9.]+(px|em|%)?$/', (string) $padd) ? (string) $padd : '0';
		$logoutConfirm = json_encode(
			(string) $login->getKeywordUc('is_want_logout'),
			JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
		);
		$helpKwEsc = $esc($login->getKeywordUc('help'));
		$favKwEsc = $esc($login->getKeywordUc('add_to_favorites'));
		$shurlEsc = $esc($shurl);
		$loginAsEsc = $esc($login->getKeywordUc('login_as'));
		$nnameEsc = $esc($login->nname);
		$clickHelpEsc = $esc($login->getKeywordUc('click_help'));
?>

		<div style="float:left; padding-top: <?= $paddEsc ?>;" id="tnavig<?= $kEsc ?>" onMouseOut="changeContent('help', 'helparea');">&nbsp;<?= $crumbOpen ?><?= $clienttypeEsc ?><?= $descEsc ?><?= $crumbClose ?><?= $fullimgstr ?></div>
<?php

		$hypervm = null;

		if ($sgbl->isKloxo() && $gbl->c_session->ssl_param) {
			$hypervm = "HyperVM";
		}

?>
	</div>
</td>
<td align="right"><div style="padding: 2px"><span style='font-weight: bold; color: #3498db'><?= $loginAsEsc ?>&nbsp;'<?= $nnameEsc ?>'&nbsp;&mdash;&nbsp;<?= $clickHelpEsc ?><span>&nbsp;</div></td>
</tr></table>

<?php
}

function create_navmenu($n, $action, $stuff)
{
	global $gbl, $sgbl, $login, $ghtml;

	if (is_object($stuff)) {
		$class = lget_class($stuff);
	} else {
		$class = $stuff;
	}

	if (is_object($stuff)) {
		$stuff->createShowAlist($alist);
		$type = 'slist';
	} else {
		$type = 'llist';
		$alist = exec_class_method($stuff, "createListAlist", $login, $stuff);
	}

	$f = null;

	if (isset($gbl->__navig[$n]['frm_o_o'])) {
		$f = $gbl->__navig[$n]['frm_o_o'];
	}

	$ghtml->print_menulist("navig$n", $alist, $f, $type);
}

function __ac_desc_resource($object)
{
	global $gbl, $sgbl, $login, $ghtml;

	$sgbl->__var_main_resource = true;

	$treename = fix_nname_to_be_variable($object->nname);
?>

	<table valign=top>
		<tr align=left>
			<td width='10'><input class='submitbutton' onClick='<?=$treename?>.closeAll();' type='button' value="Close">
			</td>
			<td align='left' width='10'><input class='submitbutton' onClick='<?=$treename?>.openAll();' type='button' value="Open"></td>
			<td width='100%'></td>
		</tr>
	</table>
<?php
	$ghtml->do_full_resource($object, 0, false);
}

function print_warning()
{
	global $gbl, $sgbl, $login, $ghtml;

	if ($gbl->getSessionV('__v_not_first_time')) {
		return;
	}

	$sesss = $login->getList('ssession');

	if (kcount($sesss) > 1) {
		$ghtml->__http_vars['frm_emessage'] = "more_than_one_user";
	}

	$gbl->setSessionV('__v_not_first_time', 1);
	$gbl->__v_first_time = 1;
}

function license_check()
{
	global $gbl, $sgbl, $login, $ghtml;

	// Don't check for license if you are currently doing license management.
	if (csb($ghtml->frm_action, 'update') && $ghtml->frm_subaction === 'license') {
		return;
	}

	if ($gbl->getSessionV('__v_not_first_time')) {
		return;
	}

	// First time;
	dprint("First time");
	$time = getLicense('lic_expiry_date');
	$iip = getLicense('lic_ipaddress');
	$ipdb = new Sqlite(null, 'ipaddress');
	$iplist = $ipdb->getRowsWhere("syncserver = 'localhost'", array('ipaddr'));
	$match = false;

	// Lack of ip should give a warning. Or allow people to reread the ip address.

	foreach ((array)$iplist as $ip) {
		if ($ip['ipaddr'] === $iip) {
			$match = true;
		}
	}

	$time = intval($time);

	if ($time < time()) {
		$mess = "License Expired";
?>

		<br/> <br/>
		<?=$mess?>
<?php

		if ($login->isAdmin()) {
			do_updateform($login, "license");
		}

		exit;
	}

	if ($login->isAdmin()) {
		if (($time - time()) < 24 * 3600 * 27) {
			// Putting it into http error messaeg. Should actually move this to gbl.
			$expire = ($time - time()) / (24 * 3600);
			$ghtml->__http_vars['frm_emessage'] = "license_will_expire";
			$ghtml->__http_vars['frm_m_emessage_data'] = round($expire);
		}

		if (!$match) {
			$ghtml->__http_vars['frm_emessage'] = "license_doesnt_match_ip";
		}
	}

	$gbl->setSessionV('__v_not_first_time', 1);
	$gbl->__v_first_time = 1;
}

/**
 * Run an updateform for the signed-in client inside a required modal,
 * without inheriting the page object's frm_o_o (same issue as password force).
 */
function kloxo_force_modal_updateform($object, string $subaction, string $evList = ''): void
{
	global $gbl, $ghtml;

	$savedHttpOo = $ghtml->__http_vars['frm_o_o'] ?? null;
	$savedHttpCname = $ghtml->__http_vars['frm_o_cname'] ?? null;
	$savedHttpConsumed = $ghtml->__http_vars['frm_consumedlogin'] ?? null;
	$savedOo = $ghtml->frm_o_o ?? null;
	$savedCname = $ghtml->frm_o_cname ?? null;
	unset($ghtml->__http_vars['frm_o_o'], $ghtml->__http_vars['frm_o_cname'], $ghtml->__http_vars['frm_consumedlogin']);
	$ghtml->frm_o_o = null;
	$ghtml->frm_o_cname = null;
	if ($evList !== '') {
		$gbl->frm_ev_list = $evList;
	}
	try {
		do_updateform($object, $subaction);
	} finally {
		if ($savedHttpOo !== null) {
			$ghtml->__http_vars['frm_o_o'] = $savedHttpOo;
		}
		if ($savedHttpCname !== null) {
			$ghtml->__http_vars['frm_o_cname'] = $savedHttpCname;
		}
		if ($savedHttpConsumed !== null) {
			$ghtml->__http_vars['frm_consumedlogin'] = $savedHttpConsumed;
		}
		$ghtml->frm_o_o = $savedOo;
		$ghtml->frm_o_cname = $savedCname;
	}
}

function password_contact_check()
{
	global $gbl, $sgbl, $login, $ghtml;

	if (!$login->isAdmin()) {
		return;
	}

	if (csb($ghtml->frm_action, 'update') && $ghtml->frm_subaction === 'password') {
		return;
	}

	if (check_raw_password('client', 'admin', 'admin')) {
		global $g_language_mes;
		$warn = 'The default admin/admin password must be changed before you can use the panel. Choose a new password now.';
		if (isset($g_language_mes->__emessage['security_warning'])) {
			$warn = $g_language_mes->__emessage['security_warning'];
		}
		$title = 'Change Password';
?>

		<div id="kloxo-password-force-backdrop" class="kloxo-modal-backdrop" aria-hidden="true"></div>
		<div id="kloxo-password-force" class="kloxo-modal kloxo-password-force kloxo-modal-required" role="dialog" aria-modal="true" aria-labelledby="kloxo-password-force-title">
			<div class="kloxo-modal-bar">
				<div class="kloxo-modal-title" id="kloxo-password-force-title"><?= htmlspecialchars($title, ENT_QUOTES) ?></div>
			</div>
			<div class="kloxo-modal-body">
<?php
		$ghtml->print_inline_alert(htmlspecialchars((string) $warn, ENT_QUOTES), 'warning');
?>
<?php
		try {
			$ghtml->print_message();
		} catch (Throwable $e) {
			log_log("error", "password force print_message: " . $e->getMessage());
		}
		try {
			kloxo_force_modal_updateform($login, 'password', 'old_password_f');
		} catch (Throwable $e) {
			log_log("error", "password force form: " . $e->getMessage());
			$ghtml->print_inline_alert('Password form unavailable. Sign out and try again.', 'error');
		}
?>
			</div>
		</div>
<?php
		return;
	}

	// After the password change: force admin contact email + mail FQDN so
	// welcome/notify mail to users and watchdog alerts have a real From/To.
	if (csb($ghtml->frm_action, 'update') && $ghtml->frm_subaction === 'mailsetup') {
		return;
	}
	if (!function_exists('kloxo_admin_mail_setup_needed') || !kloxo_admin_mail_setup_needed($login)) {
		return;
	}

	global $g_language_mes;
	$warn = 'Set the admin contact email and a dotted server hostname (FQDN) so the panel can send mail to users and receive system alerts. Use a real inbox you can open — not example.com.';
	if (isset($g_language_mes->__emessage['mail_setup_required'])) {
		$warn = $g_language_mes->__emessage['mail_setup_required'];
	}
	$title = 'Mail Setup';
	if (isset($g_language_mes->__information['client_updateform_mailsetup_title'])) {
		$title = $g_language_mes->__information['client_updateform_mailsetup_title'];
	}
	$gaps = function_exists('kloxo_admin_mail_setup_gaps') ? kloxo_admin_mail_setup_gaps($login) : array();
	$ev = isset($gaps['contactemail']) ? 'contactemail' : 'mail_hostname_f';
?>

		<div id="kloxo-mail-setup-force-backdrop" class="kloxo-modal-backdrop" aria-hidden="true"></div>
		<div id="kloxo-mail-setup-force" class="kloxo-modal kloxo-password-force kloxo-mail-setup-force kloxo-modal-required" role="dialog" aria-modal="true" aria-labelledby="kloxo-mail-setup-force-title">
			<div class="kloxo-modal-bar">
				<div class="kloxo-modal-title" id="kloxo-mail-setup-force-title"><?= htmlspecialchars((string) $title, ENT_QUOTES) ?></div>
			</div>
			<div class="kloxo-modal-body">
<?php
	$ghtml->print_inline_alert(htmlspecialchars((string) $warn, ENT_QUOTES), 'warning');
	try {
		$ghtml->print_message();
	} catch (Throwable $e) {
		log_log('error', 'mail setup force print_message: ' . $e->getMessage());
	}
	try {
		kloxo_force_modal_updateform($login, 'mailsetup', $ev);
	} catch (Throwable $e) {
		log_log('error', 'mail setup force form: ' . $e->getMessage());
		$ghtml->print_inline_alert('Mail setup form unavailable. Sign out and try again.', 'error');
	}
?>
			</div>
		</div>
<?php
}

function do_display_init()
{
	global $gbl, $sgbl, $login, $ghtml;

	check_if_disabled_and_exit();

	// Restore Next/Finish must outlive the pool 90s / 256M cap. A fatal
	// there is otherwise Hiawatha's generic Internal Server Error card.
	if (function_exists('kloxo_prepare_restore_request')) {
		kloxo_prepare_restore_request();
	}

	// Domain/Client Home must not hold an FPM worker for minutes. Unlimited
	// memory_limit + 12000s terminate used to OOM the host (systemd killed)
	// once mesrob.com Domain Home hung. Cap this request; pool conf also caps.
	$act = is_object($ghtml) && isset($ghtml->frm_action) ? (string) $ghtml->frm_action : '';
	if ($act === 'show' || $act === '' || $act === 'list') {
		$llog = function_exists('kloxo_is_llog_request') && kloxo_is_llog_request();
		if (function_exists('set_time_limit')) {
			@set_time_limit($llog ? 90 : 45);
		}
		@ini_set('default_socket_timeout', $llog ? '90' : '15');
		if (is_object($sgbl)) {
			$sgbl->__var_no_sync = true;
		}
	}

	// NEVER auto-reload left/top frames after Add Domain / Domain Home.
	// That second FPM request stacked on a hung Domain Home worker, held the
	// session/SQLite path, kept the browser tab "working", and OOMed the host
	// (security-wave era + fresh installs). Clear busy only; the next click
	// navigates the left tree normally.
	if ($gbl->getSessionV('__refresh_lpanel') == 'true'
		|| (is_object($ghtml) && isset($ghtml->frm_refresh_lpanel)
			&& (string) $ghtml->frm_refresh_lpanel === 'true')) {
		if (is_object($ghtml) && isset($ghtml->__http_vars['frm_refresh_lpanel'])) {
			unset($ghtml->__http_vars['frm_refresh_lpanel']);
		}
		$gbl->unsetSessionV('__refresh_lpanel');
		print('<script>(function(){try{sessionStorage.setItem("kloxo-busy-suppress",String(Date.now()+15000));'
			. 'sessionStorage.removeItem("kloxo-busy");}catch(e0){}'
			. 'try{if(window.KloxoBusy)KloxoBusy.hide();}catch(e1){}})();</script>');
	}

	createPrincipleObject();

	if (!class_exists('Autoresponder', false)) {
		$arLib = dirname(__DIR__) . '/driver/mmail/autoresponderlib.php';
		if (is_file($arLib)) {
			include_once $arLib;
		}
	}
	if (class_exists('Autoresponder', false) && is_callable(array('Autoresponder', 'redirectLegacyPages'))) {
		Autoresponder::redirectLegacyPages();
	}

	if (function_exists('kloxo_is_file_download') && kloxo_is_file_download()) {
		$gbl->__this_redirect = null;

		return;
	}
	// Backup/Restore: no chrome until the backend finishes (avoids blank page).
	// Buffer every print() from doCoreBackup/doCoreRestore so the body is not
	// flushed early — that blocked Location and left a blank/incomplete page.
	if (function_exists('kloxo_is_long_backend_update') && kloxo_is_long_backend_update()) {
		$gbl->__this_redirect = null;
		$gbl->__kloxo_defer_chrome = true;
		@ini_set('default_socket_timeout', '86400');
		@ini_set('zlib.output_compression', '0');
		@ini_set('output_buffering', '0');
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
		@ob_start();

		return;
	}
	// Modify POSTs that redirect (update / add / continue→addnow / confirmed
	// delete): do NOT print Home chrome first — that flushed headers so the
	// Add Client continue→addnow path streamed chrome, then hung on
	// login->was()/useradd while the busy overlay sat on a half-built page.
	// Do NOT defer unconfirmed delete (needs the confirm UI).
	$deferModify = false;
	$act = is_object($ghtml) ? strtolower((string) ($ghtml->frm_action ?? '')) : '';
	if ($act === 'continue') {
		// Add Client with a Resource Plan POSTs continue and addnow's in-request.
		$deferModify = true;
	} elseif (function_exists('isModifyAction') && isModifyAction() && is_object($ghtml)) {
		if ($act === 'update' || $act === 'add') {
			$deferModify = true;
		} elseif ($act === 'delete'
			&& strtolower((string) ($ghtml->frm_confirmed ?? '')) === 'yes') {
			$deferModify = true;
		}
	}
	if ($deferModify) {
		$gbl->__this_redirect = null;
		$gbl->__kloxo_defer_chrome = true;
		@ini_set('zlib.output_compression', '0');
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
		@ob_start();

		return;
	}

	kloxo_print_display_chrome();
}

/**
 * Page chrome skipped when __kloxo_defer_chrome is set. Called from
 * do_display_init for normal pages, and from __ac_desc_continue when a
 * multi-step continue must show the next form (not addnow).
 */
function kloxo_print_display_chrome(): void
{
	global $gbl, $sgbl, $login, $ghtml;

	$skindir = $login->getSkinDir();
	// Hex-only skin colour (security HHH3).
	$col = preg_replace('/[^0-9a-fA-F]/', '', (string) $login->getSkinColor()) ?? '';
	if ($col === '' || (strlen($col) !== 3 && strlen($col) !== 6 && strlen($col) !== 8)) {
		$col = 'aaa';
	}
	$buttontype = $login->getSpecialObject('sp_specialplay')->button_type;
?>
<!DOCTYPE html>
	<html<?php
		$htmlClass = array();
		if (class_exists('Ffile') && is_callable(array('Ffile', 'isPanelFileManagerRequest'))
			&& Ffile::isPanelFileManagerRequest()) {
			$htmlClass[] = 'at-fm-page';
		}
		if (class_exists('Client') && is_callable(array('Client', 'isBoardListRequest'))
			&& Client::isBoardListRequest()) {
			$htmlClass[] = 'at-cl-page';
		}
		echo $htmlClass ? ' class="' . implode(' ', $htmlClass) . '"' : '';
	?>>
	<head>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
		<meta name="color-scheme" content="light dark">
		<title>Vahanak</title>
<?php
		print_meta_lan();
?>

		<meta http-equiv="expires" content="Wed, 26 Feb 1997 08:21:57 GMT">
<?php
	if ($buttontype !== 'image') {
?>
	 <link rel="stylesheet" type="text/css" media="all" href="/theme/fonts/font.css" />
<?php
	}

	$ghtml->print_include_jscript();
?>
	</head>
<?php
	$ghtml->print_real_beginning();

	if (!$login->isDefaultSkin()) {
		print_head_image();
	}

	if ($sgbl->isKloxo() && $gbl->c_session->ssl_param) {
		// Escaped HyperVM back link (security GGG1).
		$url = htmlspecialchars((string) ($gbl->c_session->ssl_param['backurl'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$parent = htmlspecialchars((string) ($gbl->c_session->ssl_param['parent_clname'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$skinBg = htmlspecialchars(rtrim((string) $skindir, '/') . '/expand.gif', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

		<table cellpadding='0' height='26' cellspacing='0' background="<?= $skinBg ?>">
			<tr>
				<td nowrap><a href="<?= $url ?>"> Back to HyperVM (<?= $parent ?>) </a></td>
				<td width='10'>&nbsp;|&nbsp;</td>
				<td> Kloxo CP</td>
				<td width='10'>&nbsp;|&nbsp;</td>
				<td><a href="/display.php?frm_action=show">Home</a></td>
				<td width='10'>&nbsp;|&nbsp;</td>
				<td><a href="/display.php?frm_action=list&frm_o_cname=all_domain">All </a></td>
				<td width='10'>&nbsp;|&nbsp;</td>
				<td><a href="/display.php?frm_action=list&frm_o_cname=client">Clients</a></td>
				<td width="100%"></td>
				<td><a href="/lib/php/logout.php"> Logout </a></td>
			</tr>
		</table>
<?php
	}

	$ghtml->print_splash();

	$ghtml->print_start();

	$gbl->__this_redirect = null;

	try {
		main_system_lock();

		// Atlas prints the breadcrumb inside the content card.

		print_warning();
		password_contact_check();
		if (function_exists('kloxo_admin_email_notice_on_dashboard')
			&& function_exists('kloxo_print_admin_email_notice')
			&& kloxo_admin_email_notice_on_dashboard($login, $ghtml)) {
			kloxo_print_admin_email_notice();
		}
	} catch (Throwable $e) {
		log_log("redirect_error", "exception");
		$gbl->setSessionV('__tmp_redirect_var', $ghtml->__http_vars);
		$gbl->c_session->write();

		$evlist = '';
		if (is_object($e) && isset($e->variable)) {
			$evlist = is_array($e->variable) ? implode(",", $e->variable) : $e->variable;
		}
		$eval = (is_object($e) && isset($e->value)) ? $e->value : null;

		$ghtml->print_redirect_back($e->getMessage(), $evlist, $eval);

		exit;
	}
}

/**
 * After a deferred continue that needs another form step (not addnow):
 * drop the empty buffer and print normal page chrome so the form has a shell.
 */
function kloxo_flush_deferred_chrome_for_form(): void
{
	global $gbl;

	if (!is_object($gbl) || empty($gbl->__kloxo_defer_chrome)) {
		return;
	}
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	$gbl->__kloxo_defer_chrome = false;
	kloxo_print_display_chrome();
}

function do_display_exec()
{
	global $gbl;

	display_exec();
	if (function_exists('kloxo_is_file_download') && kloxo_is_file_download()) {
		return;
	}
	if (is_object($gbl) && !empty($gbl->__kloxo_defer_chrome)) {
		return;
	}
?>

	</div>
	</body>
	</html>
<?php
}

function __ac_desc_about()
{
	global $gbl, $sgbl, $login, $ghtml;

	$ghtml->print_about();
}

function main_system_lock()
{
	global $gbl, $sgbl, $login, $ghtml;

	// Not needed for hyperVM. HyperVM has more intelligent per vps locking.
	if ($sgbl->isHyperVm()) {
		return;
	}

	return;

	$lname = null;
	$nlname = $login->getClName();

	if ($nlname !== $lname && isModifyAction() && lx_core_lock($nlname)) {
		$ghtml->print_redirect_back('system_is_locked_by_u', '');

		exit;
	}
}

function display_init()
{
	global $gbl, $sgbl, $login, $ghtml;

	initProgram();
	init_language();

	if ($sgbl->is_this_slave()) {
		display_die("Slave Server");
	}

	// The only thing that gets modified when the dbaction is not a modify action, is the ssession table. 
	// Other tables should get modified only inside non-form actions.
	if (isModifyAction() && isUpdating()) {
		$ghtml->print_redirect_back('system_is_updating_itself', '');

		exit;
	}

	do_display_init();

	if ($ghtml->frm_filter) {
		$filtername = $gbl->__c_object->getFilterVariableForThis($ghtml->frm_o_cname);
		$list[$filtername] = $ghtml->frm_filter;
		$login->setupHpFilter($list);
		$login->setUpdateSubaction();
	}

	if ($ghtml->frm_hpfilter) {
		$login->setupHpFilter($ghtml->frm_hpfilter);
		$login->setUpdateSubaction();
	}

	do_display_exec();
}

/**
 * A stale form (the Update page left open, a token the session no longer has)
 * used to die with a blank "Post token not match" page. Send the browser back
 * to the same screen, which is rendered with a current token. The action is
 * not run.
 */
function kloxo_csrf_mismatch_redirect()
{
	global $ghtml;

	if (!function_exists('kloxo_csrf_return_url')) {
		require_once dirname(__DIR__) . '/lib/php/kloxo_session_csrf.php';
	}
	$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
	$ref = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
	$url = kloxo_csrf_return_url($ref, $host);
	if (is_object($ghtml) && method_exists($ghtml, 'print_redirect')) {
		$ghtml->print_redirect($url);
	}
	if (!headers_sent()) {
		header('Content-Type: text/html; charset=utf-8');
		http_response_code(200);
	}
	$esc = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta http-equiv="refresh" content="0;url='
		. $esc . '"></head><body><a href="' . $esc . '">Continue</a></body></html>';
	exit;
}

function lx_frm_inc()
{
	global $gbl, $sgbl, $login, $ghtml;

	if (!$ghtml->iset("frm_action")) {
		display_die('Action Not set');
	}

//	if (isRemotePost()) {
//		display_die('Remote post not permit');
//	}

	// CSRF is always enforced (security N12). The legacy not_use_token.flg
	// kill-switch is ignored so a single flag cannot disable protection.
	if (!isCSRFTokenMatch()) {
		kloxo_csrf_mismatch_redirect();
	}

	$caction = $ghtml->frm_action;
	if (function_exists('kloxo_refuse_stats_protect')) {
		kloxo_refuse_stats_protect();
	}
//	$cgi_action = "__ac_desc_{$ghtml->frm_action}";
	$cgi_action = "__ac_desc_{$caction}";

	$cobject = $gbl->__c_object;

	if (!function_exists($cgi_action)) {
		display_die('Action not supported');
	}

	try {
		switch ($caction) {
			case "add":
				__ac_desc_add($cobject);
				break;
			case "addform":
				__ac_desc_addform($cobject);
				break;
			case "update":
				__ac_desc_update($cobject);
				break;
			case "delete":
				__ac_desc_delete($cobject);
				break;
			default:
				$cgi_action($cobject);
				break;
		}

		// Local Backup Upload / DNS template / password already wrote SQLite.
		// Redirect now — never fall through to login->was() / kloxo-backend.
		$skipWas = function_exists('kloxo_should_skip_was')
			? kloxo_should_skip_was()
			: (!empty($GLOBALS['kloxo_skip_was']) || !empty($gbl->__kloxo_skip_was));
		if ($skipWas) {
			if (empty($gbl->__this_redirect) || !is_string($gbl->__this_redirect)) {
				$gbl->__this_redirect = '/display.php?frm_action=show';
			}
			if (function_exists('kloxo_finish_local_redirect')) {
				kloxo_finish_local_redirect();
			}
			// Unreachable if finish exits; keep a hard stop anyway.
			if (is_object($ghtml) && method_exists($ghtml, 'print_redirect')) {
				$ghtml->print_redirect((string) $gbl->__this_redirect);
			}
			exit(0);
		}
		// Domain Home / lists: HTML is already on the wire. Close the client
		// before login->was() so the tab stops "working"; __var_no_sync (set in
		// do_display_init) makes syncToSystem skip rl_exec so was() is local-only.
		$actNow = is_object($ghtml) && isset($ghtml->frm_action) ? (string) $ghtml->frm_action : '';
		if (($actNow === 'show' || $actNow === 'list' || $actNow === '')
			&& empty($gbl->__this_redirect)
			&& function_exists('kloxo_close_client_connection')) {
			kloxo_close_client_connection();
		}
		try {
			// Mutations (delete domain under a client, etc.) live on $cobject.
			// $login->was() alone never walks that tree when admin is not the parent.
			if (function_exists('kloxo_persist_cobject_was')) {
				kloxo_persist_cobject_was($cobject);
			} elseif (is_object($cobject) && $cobject !== $login
				&& method_exists($cobject, 'was')) {
				try {
					$cobject->was();
				} catch (Throwable $coEx) {
					log_log('error', 'cobject was: ' . $coEx->getMessage());
					if (function_exists('kloxo_skip_was_now')) {
						kloxo_skip_was_now();
					}
					try {
						$cobject->metadbaction = 'writeonly';
						$cobject->was();
					} catch (Throwable $coEx2) {
						log_log('error', 'cobject writeonly was: ' . $coEx2->getMessage());
					}
					$GLOBALS['kloxo_skip_was'] = false;
					if (is_object($gbl)) {
						$gbl->__kloxo_skip_was = false;
					}
				}
			}
			$login->was();
		} catch (Throwable $wasEx) {
			// Only Backup/Restore may keep a success redirect after was() fails
			// (stage already on disk). For Add Domain / Add Client / etc.,
			// swallowing here showed "added successfully" with nothing in the
			// list — sync threw before writeEntireObject ran.
			$backupWas = function_exists('kloxo_is_long_backend_update')
				&& kloxo_is_long_backend_update()
				&& is_object($gbl) && !empty($gbl->__this_redirect);
			if ($backupWas) {
				log_log('error', 'post backup/restore was: ' . $wasEx->getMessage());
			} else {
				// Persist panel.sqlite even when kloxo-backend sync failed
				// (e.g. client Unix user still pending) so the Domains list
				// is not empty after a failed add.
				try {
					if (function_exists('kloxo_skip_was_now')) {
						kloxo_skip_was_now();
					}
					if (function_exists('kloxo_persist_cobject_was')) {
						kloxo_persist_cobject_was($cobject);
					} elseif (is_object($cobject) && $cobject !== $login
						&& method_exists($cobject, 'was')) {
						$cobject->was();
					}
					if (is_object($login) && method_exists($login, 'was')) {
						$login->was();
					}
				} catch (Throwable $writeEx) {
					log_log('error', 'post-sync local write: ' . $writeEx->getMessage());
				}
				throw $wasEx;
			}
		}

		if ($login->isAuxiliary()) {
			$login->__auxiliary_object->setUpdateSubaction();
			$login->__auxiliary_object->write();
		}

		$gbl->unsetSessionV('__tmp_redirect_var');
	} catch (Throwable $e) {
		log_log("redirect_error", "exception");
		$gbl->setSessionV('__tmp_redirect_var', $ghtml->__http_vars);
		$gbl->c_session->write();

		$evlist = '';
		if (is_object($e) && isset($e->variable)) {
			$evlist = is_array($e->variable) ? implode(",", $e->variable) : $e->variable;
		}
		$eval = (is_object($e) && isset($e->value)) ? $e->value : null;

		if ($e instanceof lxInfoException) {
			$ghtml->print_redirect_back_success($e->getMessage(), $evlist, $eval);
		} else {
			$ghtml->print_redirect_back($e->getMessage(), $evlist, $eval);
		}

		exit;
	}

	// If redirecting, too, ssession wont be saved....

	if ($gbl->__this_redirect) {
		try {
			save_login();
		} catch (Throwable $e) {
			log_log('error', 'save_login after redirect: ' . $e->getMessage());
		}

		if ($gbl->__this_warning) {
			$m = $gbl->__this_warning['message'];
			$gbl->__this_redirect .= "&frm_emessage=$m";
		}

		$windowurl = null;

		if (isset($gbl->__this_window_url)) {
			$windowurl = $gbl->__this_window_url;
		}

		$ghtml->print_redirect($gbl->__this_redirect, $windowurl);
	}

	// Deferred Backup/Restore must never end with an empty body: if the
	// action forgot to set a redirect, send the user back to Backup / Restore.
	// Do not use this for ordinary modify defer (unconfirmed delete must keep
	// its confirm HTML — redirecting to Home skipped the delete entirely).
	if (is_object($gbl) && !empty($gbl->__kloxo_defer_chrome) && empty($gbl->__this_redirect)
		&& function_exists('kloxo_is_long_backend_update') && kloxo_is_long_backend_update()
		&& is_object($ghtml) && method_exists($ghtml, 'print_redirect')) {
		$url = method_exists($ghtml, 'getFullUrl') ? $ghtml->getFullUrl('a=show') : 'display.php?frm_action=show';
		if (!is_string($url) || $url === '') {
			$url = 'display.php?frm_action=show';
		}
		$ghtml->print_redirect($url);
	}

	// This is a misnomer.. It just saves the lx_http_refer, ssession variables... And also saves the login, if it exists.
	exit_program();

	if (function_exists("after_exit_program")) {
		after_exit_program();
	}

	if (isset($gbl->__this_function)) {
		dprint("Calling $gbl->__this_function <br/> <br/> ");

		// workaround for the following php bug:
		//   http://bugs.php.net/bug.php?id=47948
		//   http://bugs.php.net/bug.php?id=51329

		if (is_array($gbl->__this_function) && count($gbl->__this_function) > 0) {
			$class = $gbl->__this_function[0];
			class_exists($class);
		}

		// ---
		call_user_func_array($gbl->__this_function, $gbl->__this_functionargs);
	}
}

function exit_if_under_maintenance()
{
	global $gbl, $sgbl, $login, $ghtml;

	if ($login->isAdmin()) {
		return;
	}

	$g = $login->getObject('general');
	$gen = $login->getObject('general')->generalmisc_b;

	if ($gen->isOn("maintenance_flag")) {
		kloxo_print_maintenance_page((string) $g->text_maintenance_message);
	}
}

/**
 * The page a non-admin login gets while the panel is under maintenance: an illustration, a title, the
 * admin's message (escaped, line breaks kept) and two actions. Pure markup + CSS classes (kloxo-maint*),
 * no external image; ends the request like display_die().
 */
function kloxo_print_maintenance_page($message)
{
	$h = static function ($v) {
		return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	};
	$message = trim((string) $message);
	if ($message === '') {
		$message = 'We are carrying out scheduled maintenance. Please check back shortly.';
	}

	$svg = '<svg class="kloxo-maint-art" viewBox="0 0 240 150" role="img" aria-label="Maintenance in progress" xmlns="http://www.w3.org/2000/svg">'
		. '<ellipse class="km-ground" cx="120" cy="136" rx="86" ry="8"/>'
		. '<circle class="km-halo" cx="120" cy="70" r="62"/>'
		. '<g transform="translate(100 76)"><g class="km-gear">'
		. '<circle class="km-teeth" r="38" fill="none" stroke-width="12" stroke-dasharray="9.9 9.9"/>'
		. '<circle class="km-body" r="33"/><circle class="km-hole" r="13"/>'
		. '<circle class="km-spoke" r="23" fill="none" stroke-width="4" stroke-dasharray="3 10" stroke-linecap="round"/></g></g>'
		. '<g transform="translate(160 36)"><g class="km-gear km-gear-small">'
		. '<circle class="km-teeth km-teeth-b" r="21" fill="none" stroke-width="8" stroke-dasharray="6.6 6.6"/>'
		. '<circle class="km-body km-body-b" r="18"/><circle class="km-hole" r="7"/></g></g>'
		. '<g transform="translate(146 100) rotate(-38)">'
		. '<rect class="km-wrench-bar" x="-4.5" y="6" width="9" height="46" rx="4.5"/>'
		. '<path class="km-wrench-head" d="M-5 -14.1 A15 15 0 1 0 5 -14.1 L5 -4 L-5 -4 Z"/></g>'
		. '<g class="km-spark"><path d="M44 36l3 7 7 3-7 3-3 7-3-7-7-3 7-3z"/><path d="M200 96l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"/></g>'
		. '</svg>';

	echo '<div class="kloxo-maint" role="status">'
		. '<div class="kloxo-maint-card">'
		. '<div class="kloxo-maint-hero">' . $svg . '</div>'
		. '<div class="kloxo-maint-body">'
		. '<span class="kloxo-maint-chip">Under maintenance</span>'
		. '<h1 class="kloxo-maint-title">We&rsquo;ll be right back</h1>'
		. '<p class="kloxo-maint-msg">' . nl2br($h($message), false) . '</p>'
		. '<div class="kloxo-maint-actions">'
		. '<a class="kloxo-maint-btn kloxo-maint-btn-primary" href="/display.php?frm_action=show">Try again</a>'
		. '<a class="kloxo-maint-btn" href="/lib/php/logout.php">Sign out</a>'
		. '</div></div></div></div>';
	exit(0);
}

function display_exec()
{
	global $gbl, $sgbl, $login, $ghtml;

	exit_if_under_maintenance();

	$notifySa = '';
	if (is_object($ghtml) && isset($ghtml->frm_subaction) && is_string($ghtml->frm_subaction)) {
		$notifySa = $ghtml->frm_subaction;
	} elseif (isset($_GET['frm_subaction']) && is_string($_GET['frm_subaction'])) {
		$notifySa = $_GET['frm_subaction'];
	}
	if ($notifySa === 'notifyview' && class_exists('KloxoNotifyInbox')
		&& is_object($login) && method_exists($login, 'getClName')) {
		$recipient = (string) $login->getClName();
		if (KloxoNotifyInbox::recipientOk($recipient)) {
			$nid = KloxoNotifyInbox::readNotificationId();
			$dest = KloxoNotifyInbox::withConsumed(KloxoNotifyInbox::viewUrl($nid));
			if (is_object($ghtml) && method_exists($ghtml, 'print_redirect')) {
				$ghtml->print_redirect($dest);
			} else {
				header('Location: ' . $dest, true, 302);
			}

			return;
		}
	}
	if ($notifySa === 'notifyinbox' && class_exists('KloxoNotifyInbox')
		&& is_object($login) && method_exists($login, 'getClName')) {
		$recipient = (string) $login->getClName();
		$token = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
		if (KloxoNotifyInbox::recipientOk($recipient)) {
			if (is_object($ghtml) && method_exists($ghtml, 'print_content_begin')) {
				$ghtml->print_content_begin();
			}
			KloxoNotifyInbox::printPage($recipient, $token);
			if (is_object($ghtml) && method_exists($ghtml, 'print_content_end')) {
				$ghtml->print_content_end();
			}

			return;
		}
	}

	try {
		lx_frm_inc();
	} catch (Throwable $e) {
		log_redirect("Caught except");
		log_log("error", "display_exec: " . $e->getMessage());
		$defer = is_object($gbl) && !empty($gbl->__kloxo_defer_chrome);
		if ($defer && is_object($ghtml) && method_exists($ghtml, 'print_redirect_back')) {
			$evlist = '';
			if (isset($e->variable)) {
				$evlist = is_array($e->variable) ? implode(',', $e->variable) : (string) $e->variable;
			}
			$eval = isset($e->value) ? $e->value : null;
			$ghtml->print_redirect_back($e->getMessage(), $evlist, $eval);
			exit(0);
		}
?>
		<div class="div_content" style="padding: 16px">
			The resource you requested could not be retrieved... <?= kloxo_html($e->getMessage()) ?>
		</div>
<?php
	}
}

function print_head_image()
{
	// The old feather header image is gone. Atlas prints its own chrome.
}

function print_favorites()
{
	global $gbl, $sgbl, $login, $ghtml;

	// Quoted attrs + escaped text (security YY1). Prefer frame_left per-item
	// createSubMenu (YY2); this HTML path stays for any other caller.
	$back = $login->getSkinDir();
	$list = $ghtml->get_favorite("ndskshortcut");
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

function print_quick_action($class)
{
	global $gbl, $sgbl, $login, $ghtml;

	$iconpath = get_image_path();

	if ($class === 'self') {
		$object = $login;
		$class = $login->getClass();
	} else {
		$list = $login->getVirtualList($class, $count);
		$object = getFirstFromList($list);
	}

	if (!$object) {
		return "No Object";
	}

	$namelist = get_namelist_from_objectlist($list);

	$alist = get_quick_action_list($object);

	foreach ($alist as $a) {
		$ac_descr = $ghtml->getActionDetails($a, null, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);
	}

	$stylestr = "style=\"font-size: 10px\"";
	$esc = static function ($s): string {
		return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	};
	$method = strtolower((string) ($sgbl->method ?? 'post'));
	$method = ($method === 'get') ? 'get' : 'post';

	$res = null;
	$res .= " <tr style=\"background:#d6dff7\"> <td >";
	// Escaped quick-action options (security NNN8).
	$res .= "<form name='quickaction' method='{$method}' target='mainframe' action=\"/theme/lbin/redirect.php\">";

	$desc = $ghtml->get_class_description($class);

	if (!$object->isLogin()) {
		$res .= "<select $stylestr name=frm_redirectname>";

		foreach ($namelist as $l) {
			$pl = substr((string) $l, 0, 26);
			$res .= '<option ' . $stylestr . ' value="' . $esc($l) . '" >' . $esc($pl) . '</option>';
		}

		$res .= "</select> </td> </tr>  ";
	}

	$res .= " <tr style=\"background:#d6dff7\"> <td ><select $stylestr name='frm_redirectaction'>";

	foreach ($alist as $k => $a) {
		if (csb($k, "__title")) {
			$res .= '<option value="" >------' . $esc($a) . '----</option>';

			continue;
		}

		$ac_descr = $ghtml->getActionDetails($a, null, $iconpath, $path, $post, $_t_file, $_t_name, $_t_image, $__t_identity);

		$aEnc = base64_encode((string) $a);

		$desc = substr((string) ($ac_descr[2] ?? ''), 0, 20);
		$res .= '<option ' . $stylestr . ' value="' . $esc($aEnc) . '" >' . $esc($desc) . '</option>';
	}

	$res .= "</select> </td> </tr> ";
	$res .= "</form> <tr> <td align='right'> <a href='javascript:quickaction.submit()'> Go </a> </td> </tr> ";

	return $res;
}

function display_die($string)
{
	// Escaped fatal chrome (security NNN8).
	die("<div class='div_display_die'>" . htmlspecialchars((string) $string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</div>");
}

