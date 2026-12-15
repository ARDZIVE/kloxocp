<?php

class ffile__common
{
	function __construct($a = null, $b = null, $c = null)
	{
	}

	static function clearFromTrash($root, $name)
	{
		if (basename($name)) {
			lxfile_rm("$root/.trash/.__trash_" . basename($name));
			lxfile_rm_rec("$root/.trash/" . basename($name));
		}
	}

	static function restoreFromTrash($user, $root, $name)
	{
		$trashcont = "$root/.trash/.__trash_" . basename($name);
		$dst = trim(lfile_get_contents($trashcont));

	//	new_process_mv_rec($user, "$root/.trash/" . basename($name), "$root/$dst");
		new_process_mv_rec('__system__', "$root/.trash/" . basename($name), "$root/$dst");

		lxfile_rm("$root/.trash/.__trash_" . basename($name));
	}


	static function moveToTrash($user, $root, $name)
	{
		$trashcont = "$root/.trash/.__trash_" . basename($name);
		$fullpath = "$root/$name";

		lxfile_rm_rec("$root/.trash/" . basename($name));
		lxfile_rm_rec($trashcont);
		$res = lxuser_mkdir($user, "$root/.trash/");
		lfile_put_contents($trashcont, $name . "\n");

	//	$res = new_process_mv_rec($user, $fullpath, "$root/.trash");
		$res = new_process_mv_rec('__system__', $fullpath, "$root/.trash");

	//	unlink($f);
	}

	function moveAllToTrash()
	{
		foreach ($this->main->filedelete_list as $f) {
			self::moveToTrash($this->main->__username_o, $this->main->root, "$f");
		}
	}

	function fileRealDelete()
	{
		foreach ($this->main->filerealdelete_list as $f) {
			if (!$f) {
				continue;
			}
			
			$fullname = "{$this->main->root}/$f";
			lxfile_rm_rec("$fullname");
		}

		return $this->main->root;
	}

	function resampimagejpg($forcedwidth, $forcedheight, $sourcefile, $destfile)
	{
		$fw = $forcedwidth;
		$fh = $forcedheight;
		$is = getimagesize($sourcefile);
		
		if ($is[0] >= $is[1]) {
			$orientation = 0;
		} else {
			$orientation = 1;
			$fw = $forcedheight;
			$fh = $forcedwidth;
		}
		
		if ($is[0] > $fw || $is[1] > $fh) {
			if (($is[0] - $fw) >= ($is[1] - $fh)) {
				$iw = $fw;
				$ih = ($fw / $is[0]) * $is[1];
			} else {
				$ih = $fh;
				$iw = ($ih / $is[1]) * $is[0];
			}
			
			$t = 1;
		} else {
			$iw = $is[0];
			$ih = $is[1];
			$t = 2;
		}

		if ($t == 1) {
			$img_src = imagecreatefromgif($sourcefile);
			$img_dst = imagecreatetruecolor($iw, $ih);
			imagecopyresampled($img_dst, $img_src, 0, 0, 0, 0, $iw, $ih, $is[0], $is[1]);
			
			if (!imagegif($img_dst, $destfile, 90)) {
				return;
			}
		} else if ($t == 2) {
			copy("$sourcefile", "$destfile");
		}
	}

	/**
	 * True when ImageMagick is available (Ubuntu imagemagick or RHEL ImageMagick).
	 * Do not use rpm -q: that always fails on Debian/Ubuntu.
	 */
	static function hasImageMagick()
	{
		foreach (array('/usr/bin/convert', '/usr/bin/magick', '/bin/convert', '/bin/magick') as $bin) {
			if (is_string($bin) && is_executable($bin)) {
				return true;
			}
		}

		return false;
	}

	function throw_if_not_magick()
	{
		global $login;

		if (self::hasImageMagick()) {
			return;
		}

		throw new lxException($login->getThrow('no_imagemagick'));
	}

	function resizeImage()
	{
		$this->throw_if_not_magick();

		$oldimage = coreFfile::getRealPath($this->main->old_image_name_f);
		
		if ($this->main->isOn('copy_old_image_flag_f')) {
			lxfile_cp($this->main->getFullPath(), "{$this->main->root}/$oldimage");
		}
		
		$tfile = lx_tmp_file("resizeimage");
		lxfile_rm($tfile);
		$fp = $this->main->getFullPath();
		$fp = expand_real_root($fp);
		$ext = coreFfile::getExtension($fp);
		$tfile .= ".$ext";

		$geom = "{$this->main->image_width}x{$this->main->image_height}";
		lxfile_cp($this->main->getFullPath(), "$tfile");
		lxuser_return($this->main->__username_o, "convert", "-scale", $geom, "$tfile", $this->main->getFullPath());
	//	lxshell_return("convert", "-scale", $geom, "$tfile", $this->main->getFullPath());
		lxfile_rm("$tfile");
	}

	function createThumbnail()
	{
		$this->throw_if_not_magick();

		$dir = $this->main->getFullPath();
		$list = lscandir_without_dot($dir);
		lxfile_mkdir("$dir/thumbs");
		$geom = "{$this->main->image_width}x{$this->main->image_height}";
		dprintr($list);
		
		foreach ($list as $l) {
			if (!coreFfile::is_image($l)) {
				continue;
			}
			
			$newf = "$dir/thumbs/th_$l";
			lxuser_return($this->main->__username_o, "convert", "-scale", $geom, "$dir/$l", "$newf");
		//	lxshell_return("convert", "-scale", $geom, "$dir/$l", "$newf");
		}
	}

	function convertImage()
	{
		$this->throw_if_not_magick();

		$fp = $this->main->getFullPath();
		$file = coreFfile::getWithoutExtension($fp);
		$newfile = "$file.{$this->main->new_format_f}";
		lxuser_return($this->main->__username_o, "convert", $fp, "$newfile");
	//	lxshell_return("convert", $fp, $newfile);
	}

	function restoreTrash()
	{
		foreach ($this->main->restore_trash_list as $f) {
			ffile__common::restoreFromTrash($this->main->__username_o, $this->main->root, "$f");
		}
	}

	function clearTrash()
	{
		foreach ($this->main->clear_trash_list as $f) {
			ffile__common::clearFromTrash($this->main->root, "$f");
		}
	}

	function downloadFromHttp()
	{
		global $login;

		$file = basename($this->main->download_url_f);
		
		if (!$file) {
			throw new lxException($login->getThrow('please_type_full_url_including_file_name'), '', $file);
		}
		
		$fullpath = $this->main->getFullPath() . "/" . $file;
		check_file_if_owned_by_and_throw($fullpath, $this->main->__username_o);
		
		if (lxfile_exists($fullpath) && !$this->main->isOn('download_overwrite_f')) {
			throw new lxException($login->getThrow('file_exists'), '', $fullpath);
		}
		
		download_file($this->main->download_url_f, $fullpath);
		
		return $fullpath;
	}

	function downloadFromFtp()
	{
		global $login;

		$file = basename($this->main->download_ftp_file_f);
		
		if (!$file) {
			throw new lxException($login->getThrow('please_type_full_url_including_file_name'), '', $file);
		}
		
		$fullpath = $this->main->getFullPath() . "/" . $file;
		check_file_if_owned_by_and_throw($fullpath, $this->main->__username_o);
		
		if (lxfile_exists($fullpath) && !$this->main->isOn('download_overwrite_f')) {
			throw new lxException($login->getThrow('file_exists'), '', $fullpath);
		}
		
		download_from_ftp($this->main->download_ftp_f, $this->main->download_username_f, 
			$this->main->download_password_f, $this->main->download_ftp_file_f, $fullpath);

		return $fullpath;
	}

	function zipExtract()
	{
		global $login;

		$extractdir = coreFfile::getRealPath($this->main->zip_extract_dir_f);
		$fulzippath = "{$this->main->root}/$extractdir";

		// MR -- file automatically with .tar extension if enabled
		$extracttotar = $this->main->extract_to_tar_f;

		$zipd = trim($this->main->zip_extract_dir_f);
		$zipd = trim($this->main->zip_extract_dir_f, "/");

		if (!$zipd) {
			// MR -- no reason not able unzip in root because root mean docroot
		//	throw new lxException($login->getThrow('can_not_unzip_in_root'), '', $this->main->root);
		}

		if (lxfile_exists($fulzippath) && $this->main->__username_o === 'root') {
		//	throw new lxexception($login->getThrow("root_can_not_extract_to_existing_dir"), '', $fulzippath);
		}

		lxfile_mkdir($fulzippath);
		lxfile_unix_chown($fulzippath, $this->main->__username_o);

		$dir = expand_real_root($fulzippath);
		$file = expand_real_root($this->main->getFullPath());

		if ($file[0] !== '/') {
			$fullpath = getcwd() . "/$file";
		} else {
			$fullpath = $file;
		}

		$fullpath = expand_real_root($fullpath);

		if ($this->main->ttype === "zip") {
			$cmd = "/usr/bin/unzip -oq '$fullpath'";
		} else if ($this->main->ttype === "tgz") {
			if ($extracttotar) {
				$cmd = "/bin/gzip -dfN '$fullpath'";
			} else {
				$cmd = "/bin/tar -xzf '$fullpath'";
			}
		} else if ($this->main->ttype === "tbz2") {
			if ($extracttotar) {
				$cmd = "/usr/bin/bzip2 -dfk '$fullpath'";
			} else {
				$cmd = "/bin/tar -xjf '$fullpath'";
			}
		} else if ($this->main->ttype === "gz") {
			$cmd = "/bin/gzip -dfN '$fullpath'";
		} else if ($this->main->ttype === "bz2") {
			$cmd = "/usr/bin/bzip2 -dfk '$fullpath'";
		} else if ($this->main->ttype === "txz") {
			if ($extracttotar) {
				$cmd = "/usr/bin/xz -dfk '$fullpath'";
			} else {
				$cmd = "/bin/tar -xJf '$fullpath'";
			}
		} else if ($this->main->ttype === "xz") {
			$cmd = "/usr/bin/xz -dfk '$fullpath'";
		} else if ($this->main->ttype === "p7z") {
			$cmd = "/usr/bin/7za e -y '$fullpath'";
		} else if ($this->main->ttype === "rar") {
			$cmd = "/usr/bin/unrar e -y '$fullpath'";
		} else {
			// MR -- as .tar
			$cmd = "/bin/tar -xf '$fullpath'";
		}

		new_process_cmd($this->main->__username_o, $dir, $cmd);
	//	new_process_cmd('__system__', $dir, $cmd);

		return $dir;
	}


	static function zipDirName()
	{
		return '__zip';
	}

	/**
	 * Disk folder that holds every File Manager zip (like __backup).
	 */
	static function zipStoreDir($fullpath)
	{
		$fullpath = rtrim(str_replace('\\', '/', (string) $fullpath), '/');
		if ($fullpath === '') {
			$fullpath = '/';
		}
		if (basename($fullpath) === self::zipDirName()) {
			return $fullpath;
		}

		return $fullpath . '/' . self::zipDirName();
	}

	/**
	 * Panel ffile nname of that folder (redirect target).
	 */
	static function zipFolderNname($nname)
	{
		$n = '/' . trim(str_replace('\\', '/', (string) $nname), '/');
		if (basename($n) === self::zipDirName()) {
			return $n;
		}
		if ($n === '/') {
			return '/' . self::zipDirName();
		}

		return $n . '/' . self::zipDirName();
	}

	/**
	 * Visible archive name: selected-item-YYYY-mm-dd-HHMMSS.zip
	 *
	 * @param array<int, string> $names
	 */
	static function zipArchiveBasename($names)
	{
		$stamp = date('Y-m-d-His');
		$clean = array();
		foreach ((array) $names as $n) {
			$b = basename(str_replace('\\', '/', (string) $n));
			if ($b === '' || $b === '.' || $b === '..') {
				continue;
			}
			$clean[] = $b;
		}
		if (count($clean) === 1) {
			$base = preg_replace('/[^A-Za-z0-9._-]+/', '_', $clean[0]);
			$base = trim((string) $base, '._-');
			$base = preg_replace('/\.zip$/i', '', (string) $base);
			if ($base === '') {
				$base = 'Archive';
			}

			return $base . '-' . $stamp . '.zip';
		}

		return 'Archive-' . $stamp . '.zip';
	}

	static function zipSafeBasename($name)
	{
		$b = basename(str_replace('\\', '/', (string) $name));
		if ($b === '' || $b === '.' || $b === '..') {
			return '';
		}
		if (!preg_match('/^[A-Za-z0-9._-]+\.zip$/', $b)) {
			return '';
		}

		return $b;
	}

	function zipFile()
	{
		global $login;

		$fullpath = expand_real_root($this->main->fullpath);
		if (!is_string($fullpath) || $fullpath === '' || !is_dir($fullpath)) {
			throw new lxException($login->getThrow('could_not_zip_file'), '',
				is_string($fullpath) ? $fullpath : '');
		}

		$names = array();
		$list = isset($this->main->zip_file_list) ? $this->main->zip_file_list : array();
		$skip = self::zipDirName();
		foreach ((array) $list as $f) {
			$b = basename(str_replace('\\', '/', (string) $f));
			if ($b === '' || $b === '.' || $b === '..' || $b === $skip || str_contains($b, "\0")) {
				continue;
			}
			$src = $fullpath . '/' . $b;
			if (!file_exists($src) || is_link($src)) {
				continue;
			}
			$names[] = $b;
		}
		if ($names === array()) {
			throw new lxException($login->getThrow('please_select_an_entry'));
		}

		$store = self::zipStoreDir($fullpath);
		if (!is_dir($store)) {
			if (function_exists('lxfile_mkdir')) {
				lxfile_mkdir($store);
			} else {
				@mkdir($store, 0755, true);
			}
		}
		if (!is_dir($store)) {
			throw new lxException($login->getThrow('could_not_zip_file'), '', $store);
		}

		$archive = self::zipSafeBasename(isset($this->main->zip_file_f) ? $this->main->zip_file_f : '');
		if ($archive === '') {
			$archive = self::zipArchiveBasename($names);
		}
		$dest = $store . '/' . $archive;
		if (in_array($archive, $names, true)) {
			$names = array_values(array_diff($names, array($archive)));
		}
		if (file_exists($dest)) {
			$archive = self::zipArchiveBasename($names);
			$dest = $store . '/' . $archive;
		}

		$ok = $this->zipWriteArchive($fullpath, $dest, $names);
		if (!$ok || !is_file($dest) || filesize($dest) < 22) {
			@unlink($dest);
			throw new lxException($login->getThrow('could_not_zip_file'), '', $archive);
		}

		$user = isset($this->main->__username_o) ? (string) $this->main->__username_o : '';
		if ($user !== '' && $user !== 'root' && $user !== '__system__') {
			lxfile_generic_chown($store, $user . ':' . $user);
			lxfile_generic_chown($dest, $user . ':' . $user);
		}
		if (function_exists('lxfile_generic_chmod')) {
			lxfile_generic_chmod($dest, '0644');
		}

		return $dest;
	}

	/**
	 * @param array<int, string> $names Basenames in $dir
	 */
	function zipWriteArchive($dir, $dest, $names)
	{
		if (class_exists('ZipArchive')) {
			$zip = new ZipArchive();
			if ($zip->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
				foreach ($names as $n) {
					$this->zipAddPath($zip, $dir . '/' . $n, $n);
				}
				$nfiles = $zip->numFiles;
				$zip->close();
				return $nfiles > 0 && is_file($dest);
			}
		}

		$bin = is_file('/usr/bin/zip') ? '/usr/bin/zip' : 'zip';
		$cmd = array($bin, '-qr', $dest);
		foreach ($names as $n) {
			$cmd[] = $n;
		}
		$ret = new_process_cmd('__system__', $dir, $cmd);

		return (int) $ret === 0 && is_file($dest);
	}

	function zipAddPath($zip, $abs, $local)
	{
		if ($local === '' || str_contains($local, "\0") || is_link($abs)) {
			return;
		}
		if (is_dir($abs)) {
			$zip->addEmptyDir($local);
			$dh = @opendir($abs);
			if ($dh === false) {
				return;
			}
			while (($e = readdir($dh)) !== false) {
				if ($e === '.' || $e === '..') {
					continue;
				}
				$this->zipAddPath($zip, $abs . '/' . $e, $local . '/' . $e);
			}
			closedir($dh);

			return;
		}
		if (is_file($abs)) {
			$zip->addFile($abs, $local);
		}
	}

	function newDir()
	{
		global $login;

		$rpath = $this->main->fullpath;
		$name = $this->main->newfolder_f;
		$path = "$rpath/$name";
		
		if (lxfile_exists($path)) {
			throw new lxException($login->getThrow('file_exists'), '', $path);
		}
		
		lxfile_mkdir($path);
		
		return $path;
	}

	function filePaste()
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		if ($this->main->paste_list) {
			// Hack... Specifically checking for pasteaction. Should just use it directly in the command.
			$arglist[] = $this->main->__username_o;
			
			foreach ($this->main->paste_list as &$_tl) {
				$_tl = "{$this->main->pasteroot}/$_tl";
			}
			
		//	$arglist = array_merge($arglist, $this->main->paste_list);
			$arglist[] = $this->main->paste_list;
			$arglist[] = $this->main->fullpath;

			if ($this->main->syncserver !== $this->main->pasteserver) {
				foreach ($this->main->paste_list as $p) {
					$this->getFromRemote($p);
				}
			} else {
				if ($this->main->pasteaction === 'copy') {
					foreach ($this->main->paste_list as $p) {
					//	new_process_cp_rec($this->main->__username_o, $p, $this->main->fullpath);
						new_process_cp_rec('__system__', $p, $this->main->fullpath);
					}
				} else {
					foreach ($this->main->paste_list as $p) {
					//	new_process_mv_rec($this->main->__username_o, $p, $this->main->fullpath);
						new_process_mv_rec('__system__', $p, $this->main->fullpath);
					}
				}
			}

			if ($sgbl->isKloxo()) {
				$pp = basename($p);
			//	lxfile_unix_chown_rec("{$this->main->fullpath}/$pp", $this->main->__username_o);
			}
		}
	}

	function getFromRemote($p)
	{
		$filepass = $this->main->filepass;
		getFromRemote($this->main->pasteserver_realip, $filepass[$p], $this->main->fullpath, $p);
		
		return;

		$bp = basename($p);
		
		if ($filepass[$p]['type'] === 'dir') {
			$tfile = lx_tmp_file("__path_tmp", "lx_$bp");
			getFromFileserv($this->main->pasteserver, $this->main->filepass[$p], $tfile);
			lxfile_mkdir("{$this->main->fullpath}/$bp");
			lxshell_unzip("__system__", "{$this->main->fullpath}/$bp", $tfile);
			lunlink($tfile);
		} else {
			getFromFileserv($this->main->pasteserver, $this->main->filepass[$p], "{$this->main->fullpath}/$bp");
		}
	}

	function uploadDirect()
	{
		global $login;

		$filename = "{$this->main->getFullPath()}/{$this->main->upload_file_name}";
		check_file_if_owned_by_and_throw($filename, $this->main->__username_o);
		
		dprintr($this->main->upload_overwrite_f);
		
		if (lfile_exists($filename) && !$this->main->isOn('upload_overwrite_f')) {
			throw new lxException($login->getThrow('file_upload_already_exists'), '', $filename);
		}

		dprintr($this->main);

		// Write to a sidecare then rename so a failed fileserv copy cannot
		// leave a 0-byte archive that Restore then rejects as truncated.
		$part = $filename . '.uploading.' . getmypid();
		if (lfile_exists($part)) {
			lxfile_rm($part);
		}
		getFromFileserv($this->main->__var_upload_tmp_server, $this->main->__var_upload_filepass, $part);
		$size = @filesize($part);
		if (!is_file($part) || $size === false || (int) $size < 1) {
			if (lfile_exists($part)) {
				lxfile_rm($part);
			}
			throw new lxException($login->getThrow('no_file_in_upload'), '',
				'empty upload after fileserv (0 bytes)');
		}
		if (lfile_exists($filename)) {
			lxfile_rm($filename);
		}
		if (!@rename($part, $filename)) {
			lxfile_cp($part, $filename);
			lxfile_rm($part);
		}
		if (!is_file($filename) || (int) @filesize($filename) < 1) {
			throw new lxException($login->getThrow('no_file_in_upload'), '',
				'could not install uploaded file');
		}

		return $filename;
	}

	function reName()
	{
		global $login;

		$directory = dirname($this->main->fullpath);
		$new = $directory . "/" . $this->main->newname;
		
		if (lfile_exists($new)) {
			throw new lxException($login->getThrow('file_rename_already_exists'), '', $new);
		}
		
	//	new_process_mv_rec($this->main->__username_o, $this->main->fullpath, "$new");
		new_process_mv_rec('__system__', $this->main->fullpath, "$new");
	}
}
