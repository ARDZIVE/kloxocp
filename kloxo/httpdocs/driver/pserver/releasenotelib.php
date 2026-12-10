<?php

class ReleaseNote extends Lxlclass
{
	static $__desc = array("S", "", "release_note");

	// Mysql
	static $__desc_nname = array("n", "", "note");
	static $__desc_version = array("n", "", "version");
	static $__desc_description = array("n", "", "description");
	static $__desc_over_r = array("e", "", "Past");
	static $__desc_over_r_v_dull = array("", "", "Old_version");
	static $__desc_over_r_v_on = array("", "", "Newer_Version");
	static $__desc_ttype = array("", "", "type");
	static $__desc_ttype_v_critical = array("s", "", "critical");
	static $__desc_ttype_v_feature = array("s", "", "enhancement");

	static function createListAlist($parent, $class)
	{
		// Same two tabs as the Update page: Update / Release Notes.
		$alist[] = "a=show";
		$alist[] = "a=list&c=$class";

		return $alist;
	}

	static function createListNlist($parent, $view)
	{
	//	$nlist['over_r'] = '5%';
		$nlist['version'] = '16%';
	//	$nlist['ttype'] = '5%';
		$nlist['description'] = '84%';
		return $nlist;
	}

	static function defaultSort() { return "nname"; }

	static function defaultSortDir() { return "desc"; }

	static function perPage() { return 20; }

	function isSelect()
	{
		return false;
	}

	static function createListBlist($parent, $class)
	{
		return null;
	}

	/** Notes shipped in file/release-notes.json (generated from the git history on every commit). */
	static function parseReleaseNote()
	{
		global $sgbl;

		$root = (is_object($sgbl) && isset($sgbl->__path_program_root) && $sgbl->__path_program_root !== '')
			? (string) $sgbl->__path_program_root
			: dirname(__DIR__, 3);

		$rows = KloxoReleaseNotes::rows(KloxoReleaseNotes::load($root));
		if ($rows === array()) {
			$rows[] = array('nname' => '00001', 'version' => getInstalledVersion(), 'over_r' => 'on', 'ttype' => 'feature',
				'description' => 'Release notes file (file/release-notes.json) is missing; see the git history of the repository.');
		}

		return $rows;
	}

	static function initThisList($parent, $class)
	{

		global $gbl, $sgbl, $login, $ghtml;

		return self::parseReleaseNote();
	}
}
