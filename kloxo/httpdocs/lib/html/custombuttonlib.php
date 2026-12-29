<?php

class custombutton extends lxdb 
{
	static $__desc = array("", "",  "custom_button");
	static $__desc_nname = array("", "",  "name", "a=show");
	static $__desc_description = array("", "",  "description", "a=show");
	static $__desc_class = array("", "",  "class");
	static $__desc_upload = array("F", "",  "upload");
	static $__desc_image = array("F", "",  "image");
	static $__desc_url = array("", "",  "url");
	static $__desc_icon = array("icon", "",  "custom_button_icon");
	static $__desc_shorttext = array("", "",  "custom_button_short");
	static $__acdesc_update_update = array("", "",  "update");

	static function add($parent, $class, $param)
	{
	//	$param['nname'] = incrementVar($class, "nname", 1, 1);
		if (class_exists('KloxoCustomIcon', false)) {
			KloxoCustomIcon::ensureColumn();
			if (is_array($param)) {
				$param = KloxoCustomIcon::applyParam($param);
			}
		}

		return $param;
	}

	function createShowUpdateform()
	{
		$alist["update"] = null;
		
		return $alist;
	}

	static function createListAlist($parent, $class)
	{
		$alist[] = "a=list&c=$class";
	//	$alist['__v_dialog_add'] = "a=addform&c=$class";
		
		return $alist;
	}

	static function createListNlist($parent, $view)
	{
		if (class_exists('KloxoCustomIcon', false)) {
			KloxoCustomIcon::ensureColumn();
		}
		$nlist['icon'] = '6%';
		$nlist['nname'] = '14%';
		$nlist['description'] = '22%';
		$nlist['shorttext'] = '24%';
		$nlist['url'] = '34%';
		
		return $nlist;
	}

	function display($var)
	{
		if ($var === 'icon') {
			return $this->iconListCell();
		}
		if ($var === 'url') {
			return $this->urlListCell();
		}
		if ($var === 'shorttext') {
			$text = isset($this->shorttext) && is_string($this->shorttext) ? $this->shorttext : '';
			if (class_exists('KloxoCustomIcon', false)) {
				return KloxoCustomIcon::cleanShort($text);
			}

			return '';
		}

		return parent::display($var);
	}

	/**
	 * List cell: a marker the renderer turns into a link when the stored URL is safe.
	 */
	function urlListCell(): string
	{
		$url = isset($this->url) && is_string($this->url) ? trim($this->url) : '';
		if ($url === '') {
			return '';
		}

		return '_lxhref:' . $url;
	}

	/**
	 * List cell: uploaded GIF when present, otherwise the chosen Font Awesome icon.
	 * The renderer turns the marker into markup after the name is allow-listed.
	 */
	function iconListCell(): string
	{
		$name = isset($this->nname) ? (string) $this->nname : '';
		if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $name) === 1
			&& function_exists('lxfile_exists')
			&& lxfile_exists('theme/custom/' . $name . '.gif')) {
			return '_lximg:/theme/custom/' . $name . '.gif:28:28:';
		}
		$icon = '';
		if (isset($this->icon) && is_string($this->icon) && class_exists('KloxoCustomIcon', false)) {
			$icon = KloxoCustomIcon::clean($this->icon);
		}
		if ($icon !== '') {
			return '_lxfa:' . $icon . ':';
		}

		return '';
	}

	function updateUpdate($param)
	{
		lxfile_mkdir("theme/custom");

		if ($_FILES['upload']['tmp_name']) {
			lxfile_rm("theme/custom/{$this->nname}.gif");
			lxfile_mv($_FILES['upload']['tmp_name'], "theme/custom/{$this->nname}.gif");
			lxfile_generic_chmod("theme/custom/{$this->nname}.gif", "0755");
		}
		if (class_exists('KloxoCustomIcon', false)) {
			KloxoCustomIcon::ensureColumn();
			if (is_array($param)) {
				$param = KloxoCustomIcon::applyParam($param);
			}
		}

		return $param;
	}

	function postUpdate()
	{
		$this->redirectToList(true);
	}

	function postAdd()
	{
		$this->redirectToList(false);
	}

	/**
	 * After a successful add or update, open the Custom Buttons list.
	 * Add already sits on the parent path. Update sits on the button, so go back one step.
	 * The add handler appends its own message; the update handler does not once a redirect is set.
	 */
	function redirectToList(bool $withUpdateMessage): void
	{
		global $gbl, $ghtml;

		if (!is_object($gbl) || !is_object($ghtml) || !method_exists($ghtml, 'getFullUrl')) {
			return;
		}

		$path = array();
		if (isset($ghtml->frm_o_o) && is_array($ghtml->frm_o_o) && $ghtml->frm_o_o !== array()) {
			$path = $ghtml->frm_o_o;
		} elseif (isset($ghtml->__http_vars['frm_o_o']) && is_array($ghtml->__http_vars['frm_o_o'])) {
			$path = $ghtml->__http_vars['frm_o_o'];
		} elseif (method_exists($ghtml, 'pathArrayFromCurrentObject')) {
			$fromObj = $ghtml->pathArrayFromCurrentObject();
			if (is_array($fromObj)) {
				$path = $fromObj;
			}
		}
		$path = array_values($path);
		while ($path !== array()) {
			$last = $path[count($path) - 1];
			if (!is_array($last) || (($last['class'] ?? '') !== 'custombutton')) {
				break;
			}
			array_pop($path);
		}

		$redirect = $ghtml->getFullUrl('a=list&c=custombutton', $path !== array() ? $path : 'default');
		if ($withUpdateMessage) {
			$pair = function_exists('kloxo_toast_update_pair')
				? kloxo_toast_update_pair($this, 'update', null)
				: array('updated_successfully', 'Update');
			$redirect .= '&frm_smessage=' . rawurlencode((string) $pair[0])
				. '&frm_m_smessage_data=' . rawurlencode((string) $pair[1]);
		}

		$gbl->__this_redirect = $redirect;
	}

	function updateform($subaction, $param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->image = null;
		$this->upload = null;
		
		$list = array("client"); if ($sgbl->isHyperVm()) { $list = lx_array_merge(array($list, array("vps"))); }
		if (class_exists('KloxoCustomIcon', false)) {
			KloxoCustomIcon::ensureColumn();
		}
		$vlist['class'] = array('s', $list);
		$vlist['description'] = null;
		$vlist['shorttext'] = null;
		$vlist['url'] = null;
		$icon = '';
		if (isset($this->icon) && is_string($this->icon)) {
			$icon = $this->icon;
		}
		$vlist['icon'] = array('icon', array('value' => $icon));
		$ipt = "theme/custom/{$this->nname}.gif";
		
		if (lxfile_exists($ipt)) {
			$vlist['image'] = array('I', array('width' => 32, 'height' => 32, 'value' => $ipt));
		} else {
			$vlist['image'] = array('M', "No Image");
		}
		
		$vlist['upload'] = array('F', null);
		
		return $vlist;
	}

	static function AddListForm($parent, $class)
	{
		return self::addform($parent, $class);
	}

	static function addform($parent, $class, $typetd = null)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$list = array("client"); if ($sgbl->isHyperVm()) { $list = lx_array_merge(array($list, array("vps"))); }

		if (class_exists('KloxoCustomIcon', false)) {
			KloxoCustomIcon::ensureColumn();
		}
		$vlist['nname'] = null;
		$vlist['description'] = null;
		$vlist['shorttext'] = null;
		$vlist['class'] = array('s', $list);
		$vlist['url'] = array('m', "http://");
		$vlist['icon'] = array('icon', array('value' => ''));
		$ret['action'] = 'add';
		$ret['variable'] = $vlist;
		
		return $ret;
	}
}

