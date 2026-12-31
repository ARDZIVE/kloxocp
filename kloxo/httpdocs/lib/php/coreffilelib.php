<?php

class coreFfile
{
	static function get_full_stat($__username_o, $root, $path, $duflag)
	{
		self::check_for_break($root, $path);

		if (!is_string($path) || $path === '' || (!is_dir($path) && !is_link($path))) {
			return array();
		}

		$ret = lxfile_dstat($path, $duflag);
		if (!is_array($ret)) {
			return array();
		}

		foreach ($ret as &$r) {
			$r = self::createFfileVariables($r);
		}
		unset($r);

		return $ret;
	}

	static function getRealpath($_path)
	{
		$__path = $_path;

	/*
		if ( isRelative( $_path ) ) {
			$__curdir = unifyPath( realpath( "." ) . _PL_OS_SEP );
			$__path = $__curdir . $__path;
		}
	*/
		$__realparts = array();
		$__parts = explode("/", $__path);
		
		for ($i = 0; $i < count($__parts); $i++) {
			if (strlen($__parts[$i]) === 0 || $__parts[$i] === ".") {
				continue;
			}
			
			if ($__parts[$i] === "..") {
				if (count($__realparts) > 0) {
					array_pop($__realparts);
				}
			} else {
				array_push($__realparts, $__parts[$i]);
			}
		}

		return implode("/", $__realparts);
	}

	static function check_for_break($root, $path)
	{
		global $login;

		if (lis_link($path)) {
			$rpath = lreadlink($path);
		} else {
			$rpath = $path;
		}

		dprint("$rpath $root\n");
		
		if (!$login->isAdmin()) {
			if (!csb($rpath, $root)) {
				throw new lxException($login->getThrow("trying_to_go_outside_root"), '', $rpath);
			}
		}
	}

	static function getLxStat($__username_o, $root, $path, $numlines = null, $duflag = null)
	{
		dprint("$path\n");
		self::check_for_break($root, $path);

	//	dprint("In getLxstat $path $duflag\n");

		$stat = lxfile_stat($path, $duflag);
		$stat = self::createFfileVariables($stat);

		if ($numlines === 'download') {
			$ret = cp_fileserv($path);
			$stat['serverfile_data'] = $ret;
		}

		$stat['duflag'] = $duflag;

		return $stat;
	}

	static function get_image_info($path)
	{
	//	self::load_gd();
		$path = expand_real_root($path);
		$info = @getimagesize($path);
		$stat['image_width'] = is_array($info) ? $info[0] : 0;
		$stat['image_height'] = is_array($info) ? $info[1] : 0;
		$stat['image_type'] = is_array($info) ? $info[2] : 0;
		$stat['image_attr'] = is_array($info) ? ($info[3] ?? '') : '';
		$stat['image_content'] = lfile_get_contents($path);
	
	//	dprintr($stat);
		
		return $stat;
	}

	static function load_gd()
	{
		if (!extension_loaded("gd")) {
			dprint("Warning No gd <br> ");
			return false;
		}
	}

	static function is_image($path)
	{
		$ext = self::getExtension($path);
		$list = array("GIF", "JPG", "JPEG", "PNG", "WEBP", "ICO", "SVG", "SWF", "SWC", "PSD", "TIFF", "BMP", "IFF", "JP2", "JPX", "JB2", "JPC", "XBM");
		$ext = strtoupper($ext);
		
		if (array_search_bool($ext, $list)) {
			return true;
		}
		
		return false;
	}

	static function getExtension($path)
	{
		return pathinfo($path, PATHINFO_EXTENSION);
	}

	static function getWithoutExtension($path)
	{
		$array = pathinfo($path);
		
		return "{$array['dirname']}/{$array['filename']}";
	}

	static function getContent($__username_o, $root, $path, $stat, $numlines)
	{
		if ($stat['ttype'] === "zip" || $stat['ttype'] === 'tar'
				|| $stat['ttype'] === 'tgz' || $stat['ttype'] === 'tbz2'
				|| $stat['ttype'] === 'txz' || $stat['ttype'] === 'p7z'
				|| $stat['ttype'] === 'rar') {
			$res = lxshell_getzipcontent($path);
		//	$res = str_replace(" ", "&nbsp;  ", $res);
			$list = explode("\n", $res);
			$list = preg_grep("/Archive:/", $list, PREG_GREP_INVERT);
			$stat['zipcontent'] = implode("\n", $list);
		} else if ($stat['ttype'] === 'gz' || $stat['ttype'] === 'bz2'
				|| $stat['ttype'] === 'xz') {
			$stat = "{$stat['ttype']} without tar";
		} else if (self::is_image($path)) {
			$stat = self::get_image_info($path);
		} else if (!coreFfile::is_a_directory($stat['mode'])) {
			$stat = self::getFile($stat, $path, $numlines);
		}

		return $stat;
	}

	/**
	 * Full bytes of one Log Manager file. The path must be in the log catalog.
	 *
	 * @return array{path:string,name:string,size:int,mtime:int,missing:bool,binary:bool,content:string}
	 */
	static function readLogFile($path)
	{
		if (!class_exists('Llog')) {
			include_once dirname(__DIR__, 2) . '/driver/pserver/lloglib.php';
		}
		$out = array(
			'path' => is_string($path) ? $path : '',
			'name' => is_string($path) ? basename($path) : '',
			'size' => 0,
			'mtime' => 0,
			'missing' => true,
			'binary' => false,
			'content' => '',
		);
		if (!is_string($path) || !class_exists('Llog') || !Llog::isSafeLogPath($path)) {
			throw new lxException('', '', 'Invalid log file.');
		}
		$real = realpath($path);
		if ($real === false || !is_file($real)) {
			return $out;
		}
		if ($real !== $path && !Llog::isSafeLogPath($real)) {
			throw new lxException('', '', 'Invalid log file.');
		}
		$size = (int) (@filesize($real) ?: 0);
		$mtime = (int) (@filemtime($real) ?: 0);
		$raw = @file_get_contents($real);
		if (!is_string($raw)) {
			throw new lxException('', '', 'Could not read the log file.');
		}
		$binary = str_starts_with($raw, "\x1f\x8b") || str_contains($raw, "\0");
		$out['size'] = $size;
		$out['mtime'] = $mtime;
		$out['missing'] = false;
		$out['binary'] = $binary;
		$out['content'] = $raw;

		return $out;
	}

	static function getFile($stat, $file, $lines = null)
	{
		if (!lfile_exists($file)) {
			$stat['not_full_size'] = 'off';
			$stat['content'] = null;
			
			return $stat;
		}

		$size = lxfile_size($file);

		if ($lines !== 'all' && $size > 1000 * 1000) {
			$lines = 20;
		}
		if ($lines === 'all') {
			$lines = null;
		}

		if ($lines) {
			$getsize = $lines * 1000;
			$stat['not_full_size'] = 'on';
			$stat['content'] = lxfile_tail($file, $getsize);
			$stat['numlines'] = $lines;
		} else {
			$stat['not_full_size'] = 'off';
			$stat['content'] = lfile_get_contents($file);
		}
		
		return $stat;
	}

	static function is_a_directory($mode)
	{
		if ($mode & 040000) {
			return true;
		}
		
		return false;
	}

	static function createFfileVariables($stat)
	{
		if (!is_array($stat)) {
			return array();
		}

		$uid = isset($stat['uid']) ? $stat['uid'] : 0;
		$gid = isset($stat['gid']) ? $stat['gid'] : 0;
		$user = os_get_user_from_uid($uid);
		$group = os_get_group_from_gid($gid);

		$stat['other_username'] = "{$user}:{$group}";
		
		return $stat;
	}

	static function removeLeadingSlash($f)
	{
		if (!is_string($f) || $f === '') {
			return '';
		}

		while (isset($f[0]) && $f[0] === '/') {
			$f = substr($f, 1);
		}
		
		return $f;
	}
}
