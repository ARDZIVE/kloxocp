<?php

include_once "lib/php/coreffilelib.php";
include_once "driver/pserver/ffile__commonlib.php";

class Ffile extends Lxclass
{
	// Core
	static $__ttype = "transient";
	static $__desc = array("PN", "", "file");

	// Data
	static $__desc_nname = array("", "", "file_name", "a=show");
	static $__desc_description = array("", "", "file_name", "a=show");
	static $__desc_fullpath = array("", "", "file_name");
	static $__desc_base = array("", "", "file_name");
	static $__desc___parent_o = array("", "", "parent");
	static $__desc_ttype = array("e", "", "t", "a=show");
	static $__desc_ttype_v_back = array("", "", "previous");
	static $__desc_ttype_v_trash = array("", "", "trash");
	static $__desc_ttype_v_directory = array("", "", "directory");
	static $__desc_ttype_v_link = array("", "", "link");
	static $__desc_ttype_v_dirlink = array("", "", "directory_link");
	static $__desc_ttype_v_filelink = array("", "", "file_link");
	static $__desc_ttype_v_brokenlink = array("", "", "broken_link");
	static $__desc_ttype_v_directory_copy = array("", "", "directory_copy");
	static $__desc_ttype_v_zip = array("", "", "zip");
	static $__desc_ttype_v_tgz = array("", "", "tgz");
	static $__desc_ttype_v_tbz2 = array("", "", "tbz2");
	static $__desc_ttype_v_gz = array("", "", "gz");
	static $__desc_ttype_v_bz2 = array("", "", "bz2");
	static $__desc_ttype_v_txz = array("", "", "txz");
	static $__desc_ttype_v_xz = array("", "", "xz");
	static $__desc_ttype_v_p7z = array("", "", "p7z");
	static $__desc_ttype_v_rar = array("", "", "rar");
	static $__desc_ttype_v_tar = array("", "", "tar");
	static $__desc_ttype_v_directory_cut = array("", "", "directory_cut");
	static $__desc_ttype_v_file = array("", "", "file");
	static $__desc_ttype_v_file_copy = array("", "", "file_copy");
	static $__desc_ttype_v_file_cut = array("", "", "file_cut");
	static $__desc_ttype_v_ahtml = array("", "", "file_(html)");
//	static $__desc_protect = array("e", "",  "p", "__int|goback=1&a=show&l[class]=dirprotect&l[nname]=hello");
	static $__desc_protect = array("e", "", "p");
	static $__desc_protect_v_on = array("", "", "protected");
	static $__desc_protect_v_off = array("", "", "not_protected");
	static $__desc_protect_v_na = array("", "", "not_applicable");
	static $__desc_mode = array("", "", "perm", "a=updateform&sa=perm");
	static $__desc_uid = array("", "", "user");
	static $__desc_content = array("t", "", "file");
	static $__desc___username_o = array("", "", "user_name");
//	static $__desc_other_username = array("", "", "owner");
	static $__desc_other_username = array("", "", "owner", "a=updateform&sa=own");
	static $__desc_pvrename = array("b", "", "ren", "a=updateform&sa=rename");
	static $__desc_pvrename_v_rename = array("", "", "rename");
	static $__desc_pvdownload = array("b", "", "dn", "a=update&sa=download");
	static $__desc_pvdownload_v_download = array("", "", "download");
	static $__desc_gid = array("", "", "file_name");
	static $__desc_mtime = array("", "", "modified");
	static $__desc_atime = array("", "", "file_name");
	static $__desc_size = array("", "", "Size");
	static $__desc_realsize = array("", "", "real_size");
	static $__desc_diskspace = array("", "", "disk_space");
	static $__desc_zipcontent = array("T", "", "contents_of_the_archive");
	static $__desc_sizeper = array("p", "", "%_of_tot");

	static $__desc_download_ftp_f = array("n", "", "ftp_server");
	static $__desc_download_ftp_file_f = array("n", "", "file_name");
	static $__desc_download_username_f = array("n", "", "username");
	static $__desc_download_password_f = array("n", "", "password");
	static $__desc_download_url_f = array("n", "", "upload_from_url");
	static $__desc_download_overwrite_f = array("f", "", "overwrite_file");
	static $__desc_file_permission_f = array("", "", "size_k");
	static $__desc_file_ownership_f = array("", "", "size_k");
	static $__desc_new_name_f = array("", "", "new_name");
	static $__desc_newfolder_f = array("", "", "folder_name");
	static $__desc_newfile_f = array("", "", "file_name");
	static $__desc_zip_file_f = array("", "", "zip_file_name");
	static $__desc_upload_file_f = array("F", "", "upload_file");
	static $__desc_upload_overwrite_f = array("", "", "overwrite_file");
	static $__desc_zip_overwrite_f = array("f", "", "overwrite_existing_files");
	static $__desc_zip_extract_dir_f = array("", "", "extract_zip_to_here");
	static $__desc_extract_to_tar_f = array("f", "", "extract_to_tar_file");
	static $__desc_fake_f = array("", "", "");
	static $__desc_new_format_f = array("", "", "convert_to_format");

	static $__desc_image_content = array("", "", "image");
	static $__desc_image_height = array("", "", "height");
	static $__desc_image_width = array("", "", "width");
	static $__desc_image_type = array("", "", "type");
	static $__desc_copy_old_image_flag_f = array("f", "", "keep_a_copy_of_the_image");
	static $__desc_old_image_name_f = array("", "", "copy_name");

	//  lists
	static $__desc_ffile_l = array("R", "", "file_name");

	static $__acdesc_update_rename = array("", "", "rename");
	static $__acdesc_update_paste = array("", "", "paste");
	static $__acdesc_update_paste_inactive = array("", "", "paste");
	static $__acdesc_update_download_from_url = array("", "", "upload_from_url");
	static $__acdesc_update_download_from_http = array("", "", "upload_http");
	static $__acdesc_update_download_from_ftp = array("", "", "upload_ftp");
	static $__acdesc_update_copy = array("", "", "copy");
	static $__acdesc_update_fancyedit = array("", "", "html_edit");
	static $__acdesc_update_cut = array("", "", "cut");
	static $__acdesc_update_perm = array("", "", "change_permissions");
	static $__acdesc_update_own = array("", "", "change_ownership");
	static $__acdesc_update_newdir = array("", "", "newdir");
	static $__acdesc_update_newfile = array("", "", "newfile");
	static $__acdesc_update_filedelete = array("", "", "trash");
	static $__acdesc_update_filerealdelete = array("", "", "Remove");
	static $__acdesc_update_go_home = array("", "", "home");
	static $__acdesc_update_go_up = array("", "", "up");
	static $__acdesc_update_restore_trash = array("", "", "restore");
	static $__acdesc_update_zip_file = array("", "", "zip");
	static $__acdesc_update_clear_trash = array("", "", "clear");
	static $__acdesc_update_unzip = array("", "", "unzip");
	static $__acdesc_update_thumbnail = array("", "", "thumbnail");
	static $__acdesc_update_convert_image = array("", "", "convert_format");
	static $__acdesc_update_diskspace = array("", "", "disk_usage");
	static $__acdesc_update_toggle_dot = array("", "", "t_hidden");
	static $__acdesc_update_upload = array("", "", "upload");
	static $__acdesc_update_upload_s = array("", "", "upload");
	static $__acdesc_update_zipextract = array("", "", "extract_archive");
	static $__acdesc_update_content = array("", "", "contents");
	static $__acdesc_update_edit = array("", "", "edit");
	static $__acdesc_update_archive = array("", "", "browse_archive");
	static $__acdesc_update_backupftpupload = array("", "", "ftp_upload");

	static $__acdesc_show = array("", "", "file_manager");
	static $__acdesc_update_download = array("", "", "download");

	function __construct($masterserver, $readserver, $root, $name, $__username_o)
	{
		global $sgbl;

		// MR -- trouble if $root with format '__path_' and then converted!
		if (is_string($root) && strpos($root, '__path_') !== false) {
			$a = explode('/', $root);
			$key = $a[0];
			if (is_object($sgbl) && isset($sgbl->$key) && is_string($sgbl->$key)) {
				$a[0] = $sgbl->$key;
			} elseif ($key === '__path_root_base') {
				$a[0] = '/';
			}
			$this->root = implode('/', $a);
		} else {
			$this->root = $root;
		}

		$this->__username_o = $__username_o;

		parent::__construct($masterserver, $readserver, $name);
	}

	function getFullPath()
	{
		$this->fullpath = preg_replace('/(\/){1,3}(.*)/', '/$2', "{$this->root}/{$this->nname}");
		return $this->fullpath;
	}

	function isButton($name)
	{
		if ($this->base === ".trash") {
			return false;
		}

		return true;
	}

	function getMultiUpload($var)
	{
		if ($var === 'upload') {
			return array('upload_s', 'download_from_http', 'download_from_ftp');
		}

		return $var;
	}

	function isSelect()
	{
		if ($this->base === '__backup') {
			return false;
		}
		if ($this->base === "..") {
			return false;
		}

		if ($this->base === ".trash") {
			return false;
		}

		return true;
	}

	function isAction($var)
	{
		// hackhack Using ghtml here itself.
		global $gbl, $sgbl, $login, $ghtml;

		if ($ghtml->frm_action === 'selectshow') {
			if (!$this->is_dir()) {
				return false;
			}
		}

		if ($this->base === '__backup' && $var === 'pvrename') {
			return false;
		}

		if ($this->isInsideTrash()) {
			return false;
		}

		if ($var === "protect") {
			if ($this->protect === "na") {
				return false;
			}
		}

		if ($var === 'pvdownload') {
			if ($this->is_dir()) {
				return $this->isPanelFileManager() && $this->nname !== '/' && $this->base !== '..';
			}

			return true;
		}

		return true;
	}

	static function perPage()
	{
		return 20;
	}

	/** Show choices under a File Manager list: 20, 40, 60, and so on. */
	static function pageSizes()
	{
		return array(20, 40, 60, 80, 100, 120);
	}

	function print_back()
	{
?>
	<table width='90%'>
		<tr>
			<td>
				<a href="<?php echo $_SERVER['PHP_SELF'] ?>?frm_action=show&frm_o_nname=<?php echo dirname($this->nname) ?>"> Back </a>
			</td>
		</tr>
	</table>
<?php
	}

	function isDisplay($fpath = NULL)
	{
		static $dot;

		global $gbl, $sgbl, $login, $ghtml;

		if (!$dot) {
			$dot = $gbl->getSessionV('frm_show_dot');
		}

		if ($this->base === "..") {
			return false;
		}

		if (csb($this->base, ".__trash")) {
			return false;
		}

		// Sidecar from an in-progress Upload; never list as a restoreable archive.
		if (is_string($this->base) && str_contains($this->base, '.uploading.')) {
			return false;
		}

		if (!isOn($dot)) {
			if (csb($this->base, ".") && !csa($this->base, ".trash")) {
				return false;
			}
		}

		return true;
	}

	static function searchVar()
	{
		return "base";
	}

	function write() { }

	function createShowClist($subaction)
	{
		if ($this->is_dir()) {
			$clist['ffile'] = null;
			return $clist;
		} else {
			return null;
		}
	}

	function updateUpload_s($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Multi-GB: client may close/navigate; finish writing into __backup anyway.
		@ignore_user_abort(true);
		@set_time_limit(0);

		$tmp = isset($_FILES['upload_file_f']['tmp_name'])
			? (string) $_FILES['upload_file_f']['tmp_name'] : '';
		$this->upload_file_name = isset($_FILES['upload_file_f']['name'])
			? (string) $_FILES['upload_file_f']['name'] : '';
		$uploadErr = isset($_FILES['upload_file_f']['error']) ? (int) $_FILES['upload_file_f']['error'] : UPLOAD_ERR_NO_FILE;
		$uploadSize = isset($_FILES['upload_file_f']['size']) ? (int) $_FILES['upload_file_f']['size'] : 0;

		if ($uploadErr !== UPLOAD_ERR_OK || $this->upload_file_name === '' || $tmp === '' || !is_uploaded_file($tmp)) {
			$hint = $this->upload_file_name;
			if ($uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE) {
				$hint = 'file too large for upload_max_filesize/post_max_size';
			} elseif ($uploadErr !== UPLOAD_ERR_OK && $uploadErr !== UPLOAD_ERR_NO_FILE) {
				$hint = 'upload error ' . $uploadErr;
			}
			throw new lxException($login->getThrow('no_file_in_upload'), '', $hint);
		}

		$tmpSize = @filesize($tmp);
		if ($uploadSize < 1 || $tmpSize === false || $tmpSize < 1) {
			throw new lxException($login->getThrow('no_file_in_upload'), '',
				'empty upload (0 bytes) — choose the backup .tgz again');
		}

		$this->upload_file_name = str_replace(array("'", "\0", "/", "\\"), '', $this->upload_file_name);
		if ($this->upload_file_name === '' || $this->upload_file_name === '.' || $this->upload_file_name === '..') {
			throw new lxException($login->getThrow('no_file_in_upload'), '', $this->upload_file_name);
		}

		$this->upload_overwrite_f = 'on';
		$gbl->__this_redirect = $this->uploadSuccessRedirectUrl();

		// Backup / Restore __backup: write in-process so the XHR does not sit
		// on "Wait for redirecting..." while kloxo-backend reads PrivateTmp.
		$destDir = '';
		try {
			$destDir = (string) $this->getFullPath();
		} catch (Throwable $e) {
			$destDir = '';
		}
		if ($this->isBackupStorePath($destDir)) {
			$destDir = rtrim($destDir, '/');
			if ($destDir !== '' && !is_dir($destDir)) {
				@mkdir($destDir, 0755, true);
			}
			// Backup Now as root can leave the folder root-owned; FPM is lxlabs
			// and cannot chown — ask the backend, then retry local write.
			if ($destDir !== '' && is_dir($destDir) && !is_writable($destDir)) {
				if (function_exists('lxfile_generic_chown')) {
					lxfile_generic_chown($destDir, 'lxlabs');
				}
				@chmod($destDir, 0755);
				if (!is_writable($destDir) && function_exists('rl_exec_get')
					&& class_exists('lxbackup', false)) {
					try {
						$srv = isset($this->syncserver) && is_string($this->syncserver) && $this->syncserver !== ''
							? $this->syncserver : 'localhost';
						rl_exec_get(null, $srv, array('lxbackup', 'MakeSureDirectoryExists'), array($destDir . '/'));
					} catch (Throwable $e) {
						if (function_exists('log_log')) {
							log_log('error', 'backup upload chown: ' . $e->getMessage());
						}
					}
				}
			}
			if ($destDir !== '' && is_dir($destDir) && is_writable($destDir)) {
				$dest = $destDir . '/' . $this->upload_file_name;
				$part = $dest . '.uploading.' . getmypid();
				@unlink($part);
				$ok = @move_uploaded_file($tmp, $part);
				if (!$ok) {
					$ok = self::streamCopyUpload($tmp, $part);
				}
				$written = $ok ? @filesize($part) : false;
				$expect = max((int) $uploadSize, (int) $tmpSize);
				if ($ok && is_numeric($written) && (int) $written > 0
					&& ($expect < 1 || (int) $written === $expect || (int) $written === (int) $tmpSize)) {
					@chmod($part, 0640);
					if (function_exists('lxfile_generic_chown')) {
						lxfile_generic_chown($part, 'lxlabs');
					}
					// Atomic replace: never leave a 0-byte dest if the write fails.
					if (!@rename($part, $dest)) {
						@unlink($dest);
						$ok = @rename($part, $dest) || (self::streamCopyUpload($part, $dest) && @unlink($part));
					}
					$final = $ok ? @filesize($dest) : false;
					if ($ok && is_file($dest) && is_numeric($final) && (int) $final > 0) {
						$this->dbaction = 'clean';
						$this->subaction = null;
						// File is already on disk: skip login->was() so the XHR
						// gets a tiny 200 redirect body (not Location → full page).
						if (function_exists('kloxo_skip_was_now')) {
							kloxo_skip_was_now();
						} else {
							$gbl->__kloxo_skip_was = true;
							$GLOBALS['kloxo_skip_was'] = true;
						}
						$gbl->__this_redirect = $this->uploadSuccessRedirectUrl();
						$this->finishUploadRedirectNow();

						return null;
					}
				}
				@unlink($part);
				throw new lxException($login->getThrow('no_file_in_upload'), '',
					'could not save upload to ' . $this->upload_file_name
					. (is_numeric($written) ? (' (wrote ' . (int) $written . ' of ' . $expect . ' bytes)') : ''));
			}
			// Multi-GB archives must not fall through to kloxo-backend fileserv
			// (PrivateTmp + hung was() left a success toast with an empty list).
			$hintDir = $destDir !== '' ? $destDir : '(unknown __backup path)';
			$chownHint = $destDir !== '' ? dirname($destDir) : '/home/kloxo/client/<name>';
			throw new lxException($login->getThrow('no_file_in_upload'), '',
				'backup folder not writable: ' . $hintDir
				. ' — as root: chown -R lxlabs:lxlabs ' . $chownHint);
		}

		$this->up_temp_file_name = $tmp;
		$this->__var_upload_filepass = cp_fileserv($tmp);
		$this->__var_upload_tmp_server = getOneIPForLocalhost($this->syncserver);
		$this->setUpdateSubaction('upload_s');

		return null;
	}

	function isBackupStorePath($destDir = null)
	{
		if ($destDir === null) {
			try {
				$destDir = (string) $this->getFullPath();
			} catch (Throwable $e) {
				$destDir = '';
			}
		}
		$destDir = (string) $destDir;
		$rootBase = basename(rtrim((string) ($this->root ?? ''), '/'));
		if ($rootBase === '__backup' || basename(rtrim($destDir, '/')) === '__backup'
			|| str_ends_with($destDir, '/__backup') || str_ends_with($destDir, '/__backup/')) {
			return true;
		}
		try {
			$po = $this->getParentO();
			if (is_object($po) && method_exists($po, 'isClass') && $po->isClass('lxbackup')) {
				return true;
			}
		} catch (Throwable $e) {
		}

		return false;
	}

	/**
	 * File Manager / Backup Upload: show the directory list with a success toast.
	 * Prefer the object parent chain so a bare XHR POST still lands on
	 * Backup / Restore → File Manager (not a pathless ffile show).
	 */
	function uploadSuccessRedirectUrl()
	{
		global $ghtml;

		$url = '';
		$path = $this->backupFileManagerPathArray();
		if ($path !== array() && is_object($ghtml) && method_exists($ghtml, 'get_get_from_post')) {
			$npost = array(
				'frm_action' => 'show',
				'frm_o_o' => $path,
				'frm_smessage' => 'file_uploaded',
			);
			$url = '/display.php?' . $ghtml->get_get_from_post(null, $npost);
		}
		if ($url === '' || !is_string($url)) {
			try {
				$url = $this->getCurDirUrl();
			} catch (Throwable $e) {
				$url = '';
			}
		}
		if (!is_string($url) || $url === '') {
			$url = '/display.php?frm_action=show';
		}
		if (!str_contains($url, 'frm_smessage=')) {
			$url .= (str_contains($url, '?') ? '&' : '?')
				. 'frm_smessage=' . rawurlencode('file_uploaded');
		}

		return $url;
	}

	/**
	 * @return list<array{class:string,nname?:string}>
	 */
	function backupFileManagerPathArray()
	{
		$path = array();
		$chain = array($this);
		$guard = 0;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}
		while (is_object($parent) && $guard < 20) {
			$guard++;
			$chain[] = $parent;
			$stop = false;
			if (method_exists($parent, 'getClass')) {
				try {
					$pc = strtolower((string) $parent->getClass());
					// Walk up to the account client (admin or reseller customer).
					if ($pc === 'client') {
						$stop = true;
					}
				} catch (Throwable $e) {
				}
			}
			if ($stop) {
				break;
			}
			try {
				$parent = method_exists($parent, 'getParentO') ? $parent->getParentO() : null;
			} catch (Throwable $e) {
				$parent = null;
			}
		}
		$chain = array_reverse($chain);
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
			if (isset($o->nname) && is_scalar($o->nname) && (string) $o->nname !== '') {
				$entry['nname'] = (string) $o->nname;
			}
			$path[] = $entry;
		}
		if ($path === array()) {
			$path[] = array(
				'class' => 'ffile',
				'nname' => isset($this->nname) ? (string) $this->nname : '/',
			);
		}

		return $path;
	}

	/**
	 * Flush the File Manager redirect for XHR Upload without waiting for
	 * the rest of display.php (save_login still runs when possible).
	 */
	function finishUploadRedirectNow()
	{
		global $gbl, $ghtml;

		$url = '';
		if (is_object($gbl) && !empty($gbl->__this_redirect) && is_string($gbl->__this_redirect)) {
			$url = (string) $gbl->__this_redirect;
		}
		if ($url === '') {
			$url = $this->uploadSuccessRedirectUrl();
		}
		if (function_exists('save_login')) {
			try {
				save_login();
			} catch (Throwable $e) {
				if (function_exists('log_log')) {
					log_log('error', 'save_login after upload: ' . $e->getMessage());
				}
			}
		}
		// XHR must not get Location (browser follows into File Manager show).
		if (function_exists('kloxo_is_xhr_request') && kloxo_is_xhr_request()
			&& function_exists('kloxo_xhr_redirect_response')) {
			kloxo_xhr_redirect_response($url);
		}
		if (is_object($ghtml) && method_exists($ghtml, 'print_redirect')) {
			$ghtml->print_redirect($url);
		}
		if (function_exists('kloxo_finish_local_redirect')) {
			if (is_object($gbl)) {
				$gbl->__this_redirect = $url;
			}
			kloxo_finish_local_redirect();
		}
		exit(0);
	}

	/**
	 * Real folder path for a File Manager download, or empty when it is outside the root.
	 */
	static function folderInsideRoot($root, $path)
	{
		$rootReal = realpath((string) $root);
		$pathReal = realpath((string) $path);
		if ($rootReal === false || $pathReal === false || !is_dir($pathReal)) {
			return '';
		}
		$rootReal = rtrim(str_replace('\\', '/', $rootReal), '/');
		$pathReal = str_replace('\\', '/', $pathReal);
		if ($pathReal === $rootReal || strpos($pathReal, $rootReal . '/') !== 0) {
			return '';
		}

		return $pathReal;
	}

	function downloadFolder()
	{
		global $login;

		if (!$this->isPanelFileManager() || $this->nname === '/' || str_contains((string) $this->nname, '..')) {
			throw new lxException($login->getThrow('could_not_download_here'), '',
				isset($this->nname) ? (string) $this->nname : '');
		}
		$full = self::folderInsideRoot((string) $this->root, $this->getFullPath());
		if ($full === '' || !class_exists('ZipArchive')) {
			throw new lxException($login->getThrow('could_not_download_here'), '',
				isset($this->nname) ? (string) $this->nname : '');
		}
		$tmp = tempnam(sys_get_temp_dir(), 'kloxo-dl-');
		if ($tmp === false) {
			throw new lxException($login->getThrow('could_not_download_here'), '',
				isset($this->nname) ? (string) $this->nname : '');
		}
		@unlink($tmp);
		$zip = new ZipArchive();
		if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			@unlink($tmp);
			throw new lxException($login->getThrow('could_not_download_here'), '',
				isset($this->nname) ? (string) $this->nname : '');
		}
		$base = basename($full);
		$this->zipFolderInto($zip, $full, $base);
		$zip->close();
		if (!is_file($tmp)) {
			throw new lxException($login->getThrow('could_not_download_here'), '',
				isset($this->nname) ? (string) $this->nname : '');
		}
		$size = (int) filesize($tmp);
		kloxo_send_download_headers($base . '.zip', $size);
		readfile($tmp);
		@unlink($tmp);
		flush();
		exit;
	}

	function zipFolderInto($zip, $abs, $local)
	{
		if ($local === '' || str_contains($local, "\0") || str_contains($local, '..') || is_link($abs)) {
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
				$this->zipFolderInto($zip, $abs . '/' . $e, $local . '/' . $e);
			}
			closedir($dh);

			return;
		}
		if (is_file($abs)) {
			$zip->addFile($abs, $local);
		}
	}

	function updateDownload($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$gen = $login->getObject('general')->generalmisc_b;

		ignore_user_abort(false);
		log_log("download", "ignored user abort");
		if ($this->is_dir()) {
			$this->downloadFolder();
			return;
		}
		$this->download_f = true;
		$this->get();
		$ret = $this->serverfile_data;
		if (!is_array($ret) || !isset($ret['file'])) {
			throw new lxException($login->getThrow('could_not_download_here'), '',
				isset($this->nname) ? (string) $this->nname : '');
		}

		$fname = isset($this->base) ? (string) $this->base : '';
		if ($fname === '' && isset($this->nname)) {
			$fname = (string) $this->nname;
		}
		$size = 0;
		if (isset($ret['size']) && is_numeric($ret['size'])) {
			$size = (int) $ret['size'];
		} elseif (isset($this->size) && is_numeric($this->size)) {
			$size = (int) $this->size;
		}

		// Always stream through this authenticated panel request. The old
		// redirect to theme/lbin/filedownload.php?frm_info=… unserialized
		// client input with no session (security F4).
		kloxo_send_download_headers($fname, $size);
		printFromFileServ($this->__readserver, $ret);
		flush();
		exit;
	}

	function updateRename($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->newname = $param['new_name_f'];
		$this->setUpdateSubaction('rename');
		$gbl->__this_redirect = $this->getParentDirUrl();

		return null;
	}

	function updateRestore_trash($param)
	{
		$this->updateAccountSel($param, 'restore_trash');

		return null;
	}

	function updateclear_trash($param)
	{
		$this->updateAccountSel($param, 'clear_trash');

		return null;
	}

	function updatezipextract($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$gbl->__this_redirect = $this->getDirUrl($param['zip_extract_dir_f']);

		return $param;
	}

	function updatezip_file($param)
	{
		global $gbl, $login, $ghtml;

		$this->updateAccountSel($param, 'zip_file');
		$names = array();
		if (isset($this->zip_file_list) && is_array($this->zip_file_list)) {
			foreach ($this->zip_file_list as $f) {
				$b = basename(str_replace('\\', '/', (string) $f));
				if ($b !== '' && $b !== '.' && $b !== '..') {
					$names[] = $b;
				}
			}
		}
		if ($names === array()) {
			throw new lxException($login->getThrow('please_select_an_entry'));
		}
		$this->zip_file_f = ffile__common::zipArchiveBasename($names);
		$url = $this->getDirUrl(ffile__common::zipFolderNname(
			isset($this->nname) ? (string) $this->nname : '/'
		));
		$sep = (strpos((string) $url, '?') === false) ? '?' : '&';
		$gbl->__this_redirect = $url . $sep
			. 'frm_smessage=file_zipped'
			. '&frm_m_smessage_data=' . rawurlencode($this->zip_file_f);

		return null;
	}

	function Updatefiledelete($param)
	{
		$this->updateAccountSel($param, 'filedelete');

		return null;
	}

	function Updatefilerealdelete($param)
	{
		$this->updateAccountSel($param, 'filerealdelete');

		return null;
	}

	function updatePaste($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$list = $gbl->getSessionV("frm_clip_list");
		$this->pasteaction = $gbl->getSessionV("frm_clip_action");
		$this->pasteserver = $gbl->getSessionV("frm_clip_server");
		$this->pasteroot = $gbl->getSessionV("frm_clip_root");

		if ($this->pasteserver !== $this->syncserver) {
			$filepass = rl_exec_get(null, $this->pasteserver, "cp_fileserv_list", array($this->pasteroot, $list));
		}

		$this->pasteserver_realip = getFQDNforServer($this->pasteserver);

		$fflist = $this->getList("ffile");

		foreach ($list as $l) {
			$baselist[] = basename($l);
		}

		$error_exist = NULL;

		foreach ((array)$fflist as $ff) {
			if (array_search_bool($ff->base, $baselist)) {
				$error_exist .= "$ff->base, ";
				$list = array_remove($list, $ff->nname);
			}
		}

		if ($error_exist) {
			$error_exist = preg_replace("/, $/", "", $error_exist);
			$error_exist .= "&frm_emessage=file_exists";
			$error_exist .= "&frm_m_emessage_data=$error_exist";
			$gbl->__this_redirect = $this->getCurDirUrl();
			$gbl->__this_redirect .= $error_exist;
		}

		$this->paste_list = $list;
		$this->filepass = $filepass;
		$this->setUpdateSubaction('paste');

		return null;
	}

	function updateToggle_dot($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$v = $gbl->getSessionV("frm_show_dot");

		if (isOn($v)) {
			$v = 'off';
		} else {
			$v = 'on';
		}

		$gbl->setSessionV("frm_show_dot", $v);
	}

	function updateDiskSpace($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$gbl->setSessionV("ffile_duflag", true);
		$gbl->__no_debug_redirect = true;
		// Land on show&sa=diskspace so the Disk Usage tab stays selected
		// and createListNlist can show the % Of Tot column.
		$url = "a=show&sa=diskspace&l[class]=ffile&l[nname]=" . $this->nname;
		$gbl->__this_redirect = (is_object($ghtml) && method_exists($ghtml, 'getFullUrl'))
			? $ghtml->getFullUrl($url) : $this->getCurDirUrl();

		return null;
	}

	function updateCopyOrCut($param, $action)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$gbl->setSessionV("frm_clip_action", $action);
		$flist = $param['_accountselect'];

		foreach ($flist as $ff) {
			$fpathlist[] = $ff;
		}

		$this->dbaction = "clean";
		$gbl->setSessionV("frm_clip_list", $fpathlist);
		$gbl->setSessionV("frm_clip_server", $this->syncserver);
		$gbl->setSessionV("frm_clip_root", $this->root);
		$gbl->setSessionV("frm_clip_rootname", $this->getParentO()->nname);

		return null;
	}

	static function getTextAreaProperties($var)
	{
		return array("height" => 30, "width" => "90%");
	}

	function updateCopy($param)
	{
		$this->updateCopyOrCut($param, "copy");

		return null;
	}

	function updateCut($param)
	{
		$this->updateCopyOrCut($param, "cut");

		return null;
	}

	function isShowHeader()
	{
		return $this->__flag_showheader;
	}

	function showRawPrint($subaction = null)
	{
		if (!is_string($subaction) || $subaction === '') {
			$subaction = self::requestSubaction();
		}
		$view = is_string($subaction) && $subaction !== '' ? $subaction : 'show';
		// Island first so Atlas CSS can hide the legacy table before it paints.
		if ($this->isPanelFileManager()) {
			self::printBoard($this, $view);
		}
		if ($this->isShowHeader()) {
			$this->printFullUrl();
		}
	}

	function printFullUrl()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$base = is_object($ghtml) && isset($ghtml->frm_selectshowbase)
			? $ghtml->frm_selectshowbase : null;

		if (is_object($ghtml) && method_exists($ghtml, 'isSelectShow') && $ghtml->isSelectShow()) {
			$url = "a=selectshow&l[class]=ffile&l[nname]=/$base";
		} else {
			$url = "a=show&l[class]=ffile&l[nname]=/";
		}

		$url = is_object($ghtml) && method_exists($ghtml, 'getFullUrl')
			? $ghtml->getFullUrl($url) : $url;

		if ($base) {
			$url .= "&frm_selectshowbase=$base";
		}

		$parent = null;
		try {
			$parent = $this->getParentO();
		} catch (Throwable $e) {
			$parent = null;
		}
		$desc = is_object($parent) ? get_classvar_description($parent->getClass()) : null;
		$desc_label = (is_array($desc) && isset($desc[2])) ? kloxo_string($desc[2]) : '';
		$isBackupFm = false;
		if (is_object($parent) && method_exists($parent, 'getClass')
			&& strtolower((string) $parent->getClass()) === 'lxbackup') {
			$desc_label = 'Backup / Restore';
			$isBackupFm = true;
		}
		$parent_id = '';
		if (is_object($parent) && method_exists($parent, 'getId')) {
			try {
				$parent_id = kloxo_string($parent->getId());
			} catch (Throwable $e) {
				$parent_id = isset($parent->nname) ? kloxo_string($parent->nname) : '';
			}
		}

		$diskPath = '';
		try {
			if (method_exists($this, 'isBackupStorePath') && $this->isBackupStorePath()) {
				$diskPath = rtrim((string) $this->getFullPath(), '/');
				$isBackupFm = true;
			}
		} catch (Throwable $e) {
			$diskPath = '';
		}

		$urlEsc = htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$descEsc = htmlspecialchars((string) $desc_label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$parentEsc = htmlspecialchars((string) $parent_id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		// Path crumbs (keep links for navigation).
		$crumbHtml = '';
		$list = explode('/', kloxo_string($this->nname));
		$nlist = array();
		for ($j = 0; $j < count($list); $j++) {
			$nlist[] = $list[$j];
			$newname = implode('/', $nlist);
			if ($base && strlen($newname) < strlen((string) $base)) {
				continue;
			}
			$curl = $base
				? ('a=selectshow&l[class]=ffile&l[nname]=' . $newname)
				: ('a=show&l[class]=ffile&l[nname]=' . $newname);
			$curl = is_object($ghtml) && method_exists($ghtml, 'getFullUrl')
				? $ghtml->getFullUrl($curl) : $curl;
			if ($base) {
				$curl .= '&frm_selectshowbase=' . $base;
			}
			$seg = htmlspecialchars((string) $list[$j], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$curlEsc = htmlspecialchars((string) $curl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			if ($j === count($list) - 1) {
				$crumbHtml .= '<span>/ ' . $seg . '</span>';
			} elseif ($list[$j] !== '') {
				$crumbHtml .= '<span>/ <a class="insidelist" href="' . $curlEsc . '">'
					. $seg . '</a></span>';
			}
		}

		$addrHtml = 'Address: (' . $descEsc . ': <a class="insidelist" href="'
			. $urlEsc . '">' . $parentEsc . '</a>)' . $crumbHtml;
		$bodyHtml = '<p style="margin:6px 0">' . $addrHtml . '</p>';
		if ($diskPath !== '') {
			$diskEsc = htmlspecialchars($diskPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$bodyHtml .= '<p style="margin:6px 0">On disk: <code>' . $diskEsc . '</code>. '
				. 'Each client has its own folder — admin archives are under '
				. '<code>/home/kloxo/client/admin/__backup</code>.</p>';
			$bodyHtml .= '<p style="margin:6px 0">Use <b>Schedule Backup</b> to create an archive here, '
				. 'or the <b>Upload</b> tab / scp/SFTP into this folder, then '
				. '<b>Restore From File</b> on Backup / Restore.</p>';
		}
?>

<div class="kloxo-help-box" style="width:600px;max-width:95%;margin:10px auto">
	<div style="padding:8px 10px;background-color:#cff;border:1px solid #f88;text-align:left">
		<?= $bodyHtml ?>
	</div>
</div>
<br/>
<?php
		$list = null;
		if (is_object($gbl) && method_exists($gbl, 'getSessionV')) {
			try {
				$list = $gbl->getSessionV("frm_clip_list");
			} catch (Throwable $e) {
				$list = null;
			}
		}

		if (is_array($list) && $list) {
			$flat = array();
			foreach ($list as $item) {
				$flat[] = kloxo_string($item);
			}
			$file = implode(", ", $flat);

			if (strlen($file) > 30) {
				$file = substr($file, 0, 30) . " ...";
			}
?>
<div class="div_showhide">
	<table cellpadding="0" cellspacing="0" width="100%">
		<tr>
			<td width="100%" align="center">Global Clipboard - (<?= $gbl->getSessionV("frm_clip_rootname") ?>): <?= $file ?></td>
		</tr>
	</table>
</div>
<?php
		}
	}

	function getCurDirUrl()
	{
		return $this->getDirUrl($this->nname);
	}

	function getParentDirUrl()
	{
		return $this->getDirUrl(dirname($this->nname));
	}

	function getDirUrl($dir)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		$url = "a=show&l[class]=ffile&l[nname]=$dir";
		$url = $ghtml->getFullUrl($url);
		
		return $url;
	}

	function updatePerm($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Hack Hack.. This should be done by display.php itself. But permissions are now handled separately..
		$this->setUpdateSubaction('perm');

		$this->recursive_f = $param['recursive_f'];
		$this->target_f = $param['target_f'];
		$this->newperm = $param['file_permission_f'];

		$gbl->__this_redirect = $this->getParentDirUrl();

		return null;
	}

	function updateOwn($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// Hack Hack.. This should be done by display.php itself. But permissions are now handled separately..
		$this->setUpdateSubaction('own');

		$this->recursive_f = $param['recursive_f'];
		$this->user_f = $param['user_f'];
		$this->group_f = $param['group_f'];
		$this->newown = $param['file_ownership_f'];

		$gbl->__this_redirect = $this->getParentDirUrl();

		return null;
	}

	function updateNewDir($param)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (strpos($param['newfolder_f'], '../') !== false) {
			throw new lxException($login->getThrow("folder_name_may_not_contain_doubledotsslash"), '', $param['newfolder_f']);
		}

		$this->setUpdateSubaction('newdir');
		$this->newfolder_f = $param['newfolder_f'];
		$gbl->__this_redirect = $this->getDirUrl($this->nname);

		return null;
	}

	function updateNewFile($param)
	{
		global $gbl, $sgbl, $login, $ghtml;
		
		if (strpos($param['newfile_f'], '../') !== false) {
			throw new lxException($login->getThrow("file_name_may_not_contain_doubledotsslash"), '', $param['newfile_f']);
		}

		$this->newfile_f = $param['newfile_f'];

		$file = "$this->nname/$this->newfile_f";

		$url = 'a=updateForm&sa=edit&l[class]=ffile&l[nname]=' . $file;
		$url = $ghtml->getFullUrl($url);
		$gbl->__this_redirect = $url;

		return null;
	}

	function show_content($param)
	{
		$this->getContent();

		if (coreFfile::is_image($this->nname)) {
			$name = basename($this->nname);
			remove_if_older_than_a_minute_dir("tmp");
			if (!file_exists("tmp/")) {
				mkdir("tmp/");
			}
			$thumb = tempnam("tmp/", "image");
			lxfile_mv($thumb, "$thumb.$name");
			$thumb = "$thumb.$name";
			lfile_put_contents($thumb, $this->image_content);
			$thumb = "tmp/" . basename($thumb);
			lxfile_generic_chmod($thumb, "0755");
			$vlist['image_content'] = array('I', array("width" => "400", "height" => "100%", "value" => "$thumb"));
			$vlist['image_width'] = null;
			$vlist['image_height'] = null;
		//	$vlist['image_type'] = null;
			$vlist['copy_old_image_flag_f'] = null;
			$dir = dirname($this->nname);
			$vlist['old_image_name_f'] = array('m', str_replace("//", "/", "$dir/copy-$name"));
			$vlist['__v_button'] = "Resize";
		} else {
			if ($this->isOn('not_full_size')) {
				$vlist['fake_f'] = array('M', "Showing only the last {$this->numlines} KiloBytes of the file");
			}

			$vlist['content'] = null;
			$vlist['__v_button'] = "";
		}

		return $vlist;
	}

	function updateform($subaction, $param)
	{
		global $login;

		$vlist = null;

		switch ($subaction) {
			case "thumbnail":
				$this->image_width = '20';
				$this->image_height = '20';
				$vlist['image_width'] = null;
				$vlist['image_height'] = null;
				$vlist['__v_button'] = 'Update';

				break;

			case "convert_image":
				$extlist = array('gif' => 'gif', 'jpg' => 'jpg', 'png' => 'png');
				$ext = coreFfile::getExtension($this->nname);
				unset($extlist[$ext]);
				$vlist['nname'] = array('M', null);
				$vlist['new_format_f'] = array('s', $extlist);

				break;

			case "diskspace":
				$vlist['diskspace'] = array('M', "calculate disk space");
				$vlist['__v_button'] = 'calculate disk space';

				break;

			case "zip_file":
				$vlist['zip_file_f'] = null;

				break;

			case "newdir":
				$vlist['newfolder_f'] = null;

				break;

			case "newfile":
				$vlist['newfile_f'] = null;

				break;

			case "content":
				return $this->show_content($param);

			case "fancyedit":
				$this->getContent();

				if ($this->isOn('not_full_size')) {
					$vlist['fake_f'] = array('M', "File Too Large to Edit");
					$vlist['__v_button'] = array();
				} else {
					$vlist['content'] = array('V', $this->content);
					$vlist['__v_button'] = array();
				}

				break;

			case "edit":
				$this->getContent();
				
				if ($this->isOn('not_full_size')) {
					$vlist['fake_f'] = array('M', "File Too Large to Edit");
					$vlist['__v_button'] = array();
				} else {
					$vlist['content'] = null;
					$vlist['__v_button'] = "Save";
				}

				break;

			case "zipextract":
				$this->getContent();
				$vlist['zipcontent'] = null;
				$vlist['zip_extract_dir_f'] = array('m', dirname($this->nname));
			
			//	$vlist['zip_overwrite_f'] = null;

				if (($this->ttype === 'tgz')
						|| ($this->ttype === 'tbz2')
						|| ($this->ttype === 'txz')) {

					$vlist['extract_to_tar_f'] = null;
				}

				$vlist['__v_button'] = "Extract";

				break;

			case "perm":
				$vlist['file_permission_f'] = array();
				$vlist['target_f'] = array();
				$vlist['recursive_f'] = array();

				break;

			case "own":
				$vlist['file_ownership_f'] = array();
				$vlist['user_f'] = array();
				$vlist['group_f'] = array();
				$vlist['recursive_f'] = array();

				break;

			case "rename":
				$vlist['new_name_f'] = array('m', basename($this->nname));
				$vlist['__v_button'] = "Rename";

				break;

			case "upload_s":	
				// MR -- overwrite not work for upload with progress bar
				$warn = 'WARNING: Existing file will be overwritten by uploaded file';
				if (is_object($login) && method_exists($login, 'getKeywordUc')) {
					try {
						$kw = $login->getKeywordUc('upload_overwrite_warning');
						if (is_string($kw) && $kw !== '' && $kw !== 'Upload_overwrite_warning') {
							$warn = $kw;
						}
					} catch (Throwable $e) {
						// keep default warning text
					}
				}
				$vlist['upload_overwrite_f'] = array('W', $warn);
				$vlist['upload_file_f'] = null;
				$vlist['__v_button'] = "Upload";
				break;

			case "download_from_ftp":
				$vlist['download_ftp_f'] = null;
				$vlist['download_username_f'] = null;
				$vlist['download_password_f'] = null;
				$vlist['download_ftp_file_f'] = null;
				$vlist['download_overwrite_f'] = null;
				$vlist['__v_button'] = "Upload";

				break;

			case "backupftpupload":
				$this->downloadFromBackup($vlist);

				break;

			case "download_from_http":
				$vlist['download_url_f'] = null;
				$vlist['download_overwrite_f'] = null;
				$vlist['__v_button'] = "Upload";

				break;
		}

	//	dprint($subaction);

		return $vlist;
	}

	function downloadFromBackup(&$vlist)
	{
		global $login;

		$parent = $this->getParentO();

		if (!$parent->isClass('lxbackup')) {
			throw new lxException($login->getThrow('only_in_backup'));
		}

		if (!$parent->ftp_server) {
			throw new lxException($login->getThrow('ftp_server_not_set'));
		}

		$fn = lxftp_connect($parent->ftp_server);
		$mylogin = ftp_login($fn, $parent->rm_username, $parent->rm_password);

		if ($parent->rm_directory) {
			ftp_chdir($fn, $parent->rm_directory);
		}
		$list = ftp_nlist($fn, ".");

		$vlist['download_ftp_f'] = array('M', $parent->ftp_server);
		$vlist['download_username_f'] = array('M', $parent->rm_username);
		$vlist['download_ftp_file_f'] = array('s', $list);
		$vlist['__v_button'] = "Upload";
	}

	function getExtraId()
	{
		if (isset($this->__var_extraid)) {
			return $this->__var_extraid;
		} else {
			return null;
		}
	}

	function getId()
	{
		if (isset($this->__var_extraid)) {
			return strfrom($this->__var_extraid, "__lx_");
		} else {
			if (csa($this->nname, "_s_vv_p_")) {
				return strfrom($this->nname, "_s_vv_p_");
			} else {
				$pdesc = get_classvar_description($this->getParentO()->getClass());

			//	return "$pdesc[2]: {$this->getParentO()->getId()} $this->nname";
				return "$this->nname";
			}
		}
	}

	function getContent()
	{
		$stat['mode'] = $this->mode;
		$stat['ttype'] = $this->ttype;
	//	$stat['ttype'] = os_getZipType($this->getFullPath());

		$stat = rl_exec_get(null, $this->__readserver, array("coreFfile", "getContent"), array($this->__username_o, $this->root, $this->getFullPath(), $stat, $this->numlines));

		$this->modify($stat);
		$this->dbaction = 'clean';
	}

	/**
	 * True when this file is opened from Log Manager (read-only log viewer).
	 */
	function isLogManagerView()
	{
		try {
			$po = $this->getParentO();
		} catch (Throwable $e) {
			return false;
		}
		if (!is_object($po)) {
			return false;
		}
		if (method_exists($po, 'is__table') && $po->is__table('llog')) {
			return true;
		}
		if (method_exists($po, 'getClass') && strtolower((string) $po->getClass()) === 'llog') {
			return true;
		}

		return false;
	}

	/**
	 * Keep the log picker visible while reading a log (no need to go back).
	 */
	function getSelfList()
	{
		if ($this->isLogManagerView() && class_exists('Llog') && is_callable(array('Llog', 'logSwitchList'))) {
			return Llog::logSwitchList();
		}

		return parent::getSelfList();
	}

	function createShowPropertyList(&$alist)
	{
		if ($this->base === ".trash") {
			$alist['property'][] = 'a=show';

			return null;
		}

		if ($this->isLogManagerView()) {
			$alist['property'][] = 'goback=1&a=show';
			$alist['property'][] = 'a=show';
			if (!$this->is_dir()) {
				$alist['property'][] = 'a=update&sa=download';
			}

			return $alist;
		}

		$backupParent = false;
		try {
			$po = $this->getParentO();
			$backupParent = is_object($po) && method_exists($po, 'isClass') && $po->isClass('lxbackup');
		} catch (Throwable $e) {
			$backupParent = false;
		}
		$rootBase = basename(rtrim((string) $this->root, '/'));
		if ($backupParent || $this->base === "__backup" || $rootBase === "__backup") {
			if (class_exists('lxbackup') && is_callable(array('lxbackup', 'backupPropertyTabs'))) {
				$alist['property'] = lxbackup::backupPropertyTabs();
			} else {
				$po = $this->getParentO();
				if (is_object($po) && method_exists($po, 'createShowPropertyList')) {
					$po->createShowPropertyList($alist);
				}
			}
			if (isset($alist['property']) && is_array($alist['property'])) {
				foreach ($alist['property'] as &$__a) {
					if (is_string($__a) && $__a !== '' && !str_starts_with($__a, 'goback=')) {
						$__a = "goback=1&$__a";
					}
				}
				unset($__a);
			}

			return $alist;
		}

		if ($this->isOn('browsebackup')) {
			$alist['property'][] = "goback=1&a=show";
			$alist['property'][] = "a=show";

			return $alist;
		}

		$parentO = $this->getParentO();
		if (is_object($parentO) && method_exists($parentO, 'isClass') && $parentO->isClass('mailinglist')) {
			$parentO->createShowPropertyList($alist);
			
			foreach ($alist['property'] as &$__a) {
				if (is_object($__a)) {
					$__a->url = "goback=1&$__a->url";
				} else {
					$__a = "goback=1&$__a";
				}
			}
			
			return $alist;
		}

		$alist['property'][] = 'a=show';

		$alist['property'][] = "a=updateform&sa=perm";
		$alist['property'][] = "a=updateform&sa=own";

		if ($this->nname !== '/') {
			$alist['property'][] = "a=updateform&sa=rename";
		}

		if ($this->isOn('readonly')) {
			if (!$this->is_dir()) {
				$alist['property'][] = "a=update&sa=download";
			} else {
				$alist['property'][] = "a=show&sa=diskspace";
			}

			return $alist;
		}

		if ($this->is_dir()) {
			$alist['property'][] = "a=show&sa=diskspace";
			$alist['property'][] = "a=updateform&sa=upload";
			// Lowercase updateform so compare_urls selects Thumbnail.
			$alist['property'][] = "a=updateform&sa=thumbnail";
		} else {
			if ($this->is_image()) {
				$alist['property'][] = "a=updateform&sa=convert_image";
			} else if (!$this->is_zip()) {
				$alist['property'][] = "a=updateform&sa=edit";
				$alist['property'][] = "a=updateform&sa=fancyedit";
			}

			$alist['property'][] = "a=update&sa=download";
		}

		if (!$this->is_top()) {
		//	$alist['property'][] = "a=updateform&sa=rename";
		//	$alist['property'][] = "a=updateform&sa=perm";
		}
	}

	function createShowAlist(&$alist, $subaction = null)
	{
		if ($this->base === ".trash") {
			return null;
		}

		return $alist;
	}

	function createShowUpdateform()
	{
		if ($this->is_dir()) {
			// Hidden by Atlas and used as the real drop-zone POST. If atlas-files.js
			// never runs, the legacy Upload form sits under the file list.
			if ($this->isPanelFileManager() && !$this->isOn('readonly')) {
				return array('upload_s' => null);
			}

			return null;
		} else if ($this->is_zip()) {
			$uflist['zipextract'] = null;
			return $uflist;
		} else {
			$uflist['content'] = null;
			return $uflist;
		}
	}

	/**
	 * Client/domain File Manager (not Backup File Manager, Log Manager, or the folder picker).
	 */
	function isPanelFileManager()
	{
		if ($this->isLogManagerView()) {
			return false;
		}
		if ($this->isOn('browsebackup') || $this->isOn('ostemplate')) {
			return false;
		}
		if ($this->base === '__backup' || basename(rtrim((string) $this->root, '/')) === '__backup') {
			return false;
		}
		try {
			$po = $this->getParentO();
			if (is_object($po) && method_exists($po, 'isClass') && $po->isClass('lxbackup')) {
				return false;
			}
			if (is_object($po) && method_exists($po, 'getClass')
				&& strtolower((string) $po->getClass()) === 'mailinglist') {
				return false;
			}
		} catch (Throwable $e) {
		}

		return true;
	}

	/**
	 * True when this request is the client/domain File Manager (not Backup, logs, picker).
	 * Used to hide the legacy table from the first paint (html.at-fm-page).
	 */
	static function isPanelFileManagerRequest($html = null)
	{
		global $ghtml;

		$h = is_object($html) ? $html : (is_object($ghtml) ? $ghtml : null);
		if (!is_object($h)) {
			return false;
		}
		if (method_exists($h, 'isSelectShow') && $h->isSelectShow()) {
			return false;
		}
		$v = (isset($h->__http_vars) && is_array($h->__http_vars)) ? $h->__http_vars : array();
		$action = isset($v['frm_action']) ? strtolower((string) $v['frm_action']) : '';
		if ($action === 'selectshow') {
			return false;
		}
		$classes = array();
		$names = array();
		if (!empty($v['frm_o_cname'])) {
			$classes[] = strtolower((string) $v['frm_o_cname']);
		}
		if (!empty($v['frm_o_o']) && is_array($v['frm_o_o'])) {
			foreach ($v['frm_o_o'] as $row) {
				if (!is_array($row)) {
					continue;
				}
				if (isset($row['class'])) {
					$classes[] = strtolower((string) $row['class']);
				}
				if (isset($row['nname'])) {
					$names[] = (string) $row['nname'];
				}
			}
		}
		if (!in_array('ffile', $classes, true)) {
			return false;
		}
		foreach (array('lxbackup', 'mailinglist', 'llog') as $skip) {
			if (in_array($skip, $classes, true)) {
				return false;
			}
		}
		foreach ($names as $n) {
			if ($n === '__backup' || str_contains($n, '/__backup') || str_ends_with($n, '__backup')) {
				return false;
			}
		}

		return true;
	}

	/**
	 * FileGator open URL for the panel list, or empty when the service is down.
	 *
	 * @param list<array{class:string,nname:string}> $oo
	 */
	static function filegatorOpenUrl($panel, $oo, $view, $root = '')
	{
		if (!$panel || !is_array($oo)) {
			return '';
		}
		if (!class_exists('KloxoFilegator', false)) {
			$lib = dirname(__DIR__, 2) . '/lib/php/kloxo_filegator.php';
			if (is_file($lib)) {
				include_once $lib;
			}
		}
		if (!class_exists('KloxoFilegator', false)) {
			return '';
		}

		return KloxoFilegator::boardOpenUrl($oo, (string) $view, (string) $root);
	}

	/**
	 * JSON island for theme/js/atlas-files.js (plain data, JSON_HEX_*).
	 */
	static function printListExtra($parent)
	{
		if (!is_object($parent) || !method_exists($parent, 'getClass')
			|| strtolower((string) $parent->getClass()) !== 'ffile') {
			return;
		}
		if (method_exists($parent, 'isPanelFileManager') && !$parent->isPanelFileManager()) {
			return;
		}
		self::printBoard($parent, 'list');
	}

	static function printBoard($ffile, $view)
	{
		static $printed = false;
		if ($printed) {
			return;
		}
		if (is_object($ffile) && method_exists($ffile, 'isPanelFileManager')
			&& !$ffile->isPanelFileManager()) {
			return;
		}
		$json = json_encode(
			self::boardData($ffile, (string) $view),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			| JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
		);
		if (is_string($json)) {
			echo '<script type="application/json" id="kloxo-fm-data">' . $json . '</script>';
			$printed = true;
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	static function boardData($ffile, $view = 'list')
	{
		global $gbl, $ghtml;

		$path = (is_object($ffile) && isset($ffile->nname)) ? (string) $ffile->nname : '/';
		if ($path === '') {
			$path = '/';
		}
		$panel = is_object($ffile) && method_exists($ffile, 'isPanelFileManager')
			&& $ffile->isPanelFileManager();
		$readonly = is_object($ffile) && method_exists($ffile, 'isOn') && $ffile->isOn('readonly');
		$disk = self::listShowsDiskUsage($ffile);
		$clip = null;
		if (is_object($gbl) && method_exists($gbl, 'getSessionV')) {
			try {
				$list = $gbl->getSessionV('frm_clip_list');
				$act = $gbl->getSessionV('frm_clip_action');
				if (is_array($list) && $list) {
					$names = array();
					foreach ($list as $item) {
						$n = kloxo_string($item);
						if ($n !== '') {
							$names[] = $n;
						}
					}
					if ($names) {
						$clip = array(
							'action' => is_string($act) ? $act : '',
							'names' => $names,
						);
					}
				}
			} catch (Throwable $e) {
			}
		}
		$crumbs = array();
		$parts = explode('/', $path);
		$acc = array();
		foreach ($parts as $i => $seg) {
			$acc[] = $seg;
			$newname = implode('/', $acc);
			if ($newname === '') {
				$newname = '/';
			}
			$href = '';
			if (is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
				try {
					$href = $ghtml->getFullUrl('a=show&l[class]=ffile&l[nname]=' . $newname);
				} catch (Throwable $e) {
					$href = '';
				}
			}
			$crumbs[] = array(
				'name' => ($i === 0 && $seg === '') ? '/' : (string) $seg,
				'href' => $href,
			);
		}
		$parentLabel = '';
		try {
			$po = is_object($ffile) && method_exists($ffile, 'getParentO') ? $ffile->getParentO() : null;
			if (is_object($po) && method_exists($po, 'getId')) {
				$parentLabel = kloxo_string($po->getId());
			}
		} catch (Throwable $e) {
		}

		$zipped = '';
		$zippedDownload = '';
		if (is_object($ghtml)) {
			$msg = isset($ghtml->frm_smessage) ? (string) $ghtml->frm_smessage : '';
			$data = isset($ghtml->frm_m_smessage_data) ? (string) $ghtml->frm_m_smessage_data : '';
			if ($msg === 'file_zipped') {
				$zipped = ffile__common::zipSafeBasename($data);
			}
		}
		if ($zipped !== '' && is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
			$dir = rtrim($path, '/');
			$nname = ($dir === '' || $dir === '/') ? '/' . $zipped : $dir . '/' . $zipped;
			try {
				$zippedDownload = $ghtml->getFullUrl(
					'a=update&sa=download&l[class]=ffile&l[nname]=' . $nname
				);
			} catch (Throwable $e) {
				$zippedDownload = '';
			}
		}

		$oo = array();
		if (is_object($ghtml) && isset($ghtml->__http_vars['frm_o_o']) && is_array($ghtml->__http_vars['frm_o_o'])) {
			foreach ($ghtml->__http_vars['frm_o_o'] as $step) {
				if (!is_array($step)) {
					continue;
				}
				$class = isset($step['class']) ? (string) $step['class'] : '';
				$nname = isset($step['nname']) ? (string) $step['nname'] : '';
				if (strtolower($class) === 'ffile' && $nname === '') {
					$nname = '/';
				}
				$oo[] = array(
					'class' => $class,
					'nname' => $nname,
				);
			}
		}
		$showDot = false;
		if (is_object($gbl) && method_exists($gbl, 'getSessionV')) {
			try {
				$dot = $gbl->getSessionV('frm_show_dot');
				$showDot = function_exists('isOn') ? (bool) isOn($dot) : ($dot === 'on' || $dot === true || $dot === 1 || $dot === '1');
			} catch (Throwable $e) {
				$showDot = false;
			}
		}

		$images = array();
		$sub = strtolower((string) $view);
		if ($sub !== 'thumbnail') {
			$sub = strtolower(self::requestSubaction());
		}
		if ($sub === 'thumbnail') {
			$images = self::thumbnailImages($ffile);
		}

		return array(
			'view' => (string) $view,
			'path' => $path,
			'base' => is_object($ffile) && isset($ffile->base) ? (string) $ffile->base : '',
			'parent' => $parentLabel,
			'crumbs' => $crumbs,
			'clip' => $clip,
			'readonly' => $readonly,
			'disk' => $disk,
			'panel' => $panel,
			'canWrite' => $panel && !$readonly,
			'mode' => is_object($ffile) && isset($ffile->mode) ? (string) $ffile->mode : '',
			'owner' => is_object($ffile) && isset($ffile->other_username)
				? (string) $ffile->other_username : '',
			'zipped' => $zipped,
			'zippedDownload' => $zippedDownload,
			'images' => $images,
			'oo' => $oo,
			'showDot' => $showDot,
			'tree' => '/theme/lbin/file-tree.php',
			'filegator' => self::filegatorOpenUrl(
				$panel,
				$oo,
				(string) $view,
				is_object($ffile) && isset($ffile->root) ? (string) $ffile->root : ''
			),
		);
	}

	/**
	 * Images in the current File Manager folder, for the Thumbnail preview.
	 *
	 * @return list<array{name:string,href:string,src:string}>
	 */
	static function thumbnailImages($ffile)
	{
		global $ghtml;

		if (!is_object($ffile) || !method_exists($ffile, 'is_dir') || !$ffile->is_dir()) {
			return array();
		}
		if (!class_exists('KloxoFilePreview', false)) {
			$lib = dirname(__DIR__, 2) . '/lib/php/kloxo_filepreview.php';
			if (is_file($lib)) {
				include_once $lib;
			}
		}
		if (!class_exists('KloxoFilePreview', false)) {
			return array();
		}

		$dir = method_exists($ffile, 'getFullPath') ? (string) $ffile->getFullPath() : '';
		$dir = preg_replace('#/+#', '/', $dir) ?? $dir;
		$list = null;
		if ($dir !== '') {
			try {
				$list = rl_exec_get(
					isset($ffile->__masterserver) ? $ffile->__masterserver : null,
					isset($ffile->__readserver) ? $ffile->__readserver : null,
					array('coreFfile', 'get_full_stat'),
					array($ffile->__username_o, $ffile->root, $dir, false)
				);
			} catch (Throwable $e) {
				$list = null;
			}
			if (!is_array($list)) {
				try {
					$list = coreFfile::get_full_stat($ffile->__username_o, $ffile->root, $dir, false);
				} catch (Throwable $e) {
					$list = null;
				}
			}
		}
		if (!is_array($list)) {
			return array();
		}

		$folder = isset($ffile->nname) ? (string) $ffile->nname : '/';
		if ($folder === '') {
			$folder = '/';
		}
		$baseOo = array();
		if (is_object($ghtml) && isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)
			&& isset($ghtml->__http_vars['frm_o_o']) && is_array($ghtml->__http_vars['frm_o_o'])) {
			$baseOo = $ghtml->__http_vars['frm_o_o'];
		}
		$out = array();
		foreach ($list as $stat) {
			if (count($out) >= 80) {
				break;
			}
			if (!is_array($stat) || !isset($stat['name'])) {
				continue;
			}
			$name = basename((string) $stat['name']);
			if ($name === '' || $name === '.' || $name === '..' || !KloxoFilePreview::isPreviewName($name)) {
				continue;
			}
			if (isset($stat['size']) && is_numeric($stat['size']) && (int) $stat['size'] > KloxoFilePreview::MAX_BYTES) {
				continue;
			}
			$nname = ($folder === '/' ? '' : rtrim($folder, '/')) . '/' . $name;
			if (KloxoFilePreview::safePanelPath($nname) === null) {
				continue;
			}
			$href = '';
			$src = '';
			if (is_object($ghtml) && method_exists($ghtml, 'getFullUrl')) {
				try {
					$href = $ghtml->getFullUrl('a=show&l[class]=ffile&l[nname]=' . $nname);
				} catch (Throwable $e) {
					$href = '';
				}
			}
			$oo = $baseOo;
			if ($oo !== array()) {
				$last = count($oo) - 1;
				if (isset($oo[$last]) && is_array($oo[$last])) {
					$oo[$last]['nname'] = $nname;
				}
				$src = '/theme/lbin/file-preview.php?' . http_build_query(array('frm_o_o' => $oo));
			}
			if ($src === '') {
				continue;
			}
			$out[] = array('name' => $name, 'href' => $href, 'src' => $src);
		}

		return $out;
	}


	function getDomainName()
	{
		list($dom,) = explode('/', $this->nname, 2);

		return $dom;
	}

	function getRest()
	{
		if (strpos($this->nname, '/') !== false) {
			list($dom, $rest) = explode('/', $this->nname, 2);
			return $rest;
		}

		return "";
	}

	function is_link()
	{
		if ($this->mode & 0120000) {
			return true;
		}

		return false;
	}

	function is_image()
	{
		return coreFfile::is_image($this->nname);
	}

	function is_zip()
	{
		if ($this->ttype === 'zip' || $this->ttype === 'tar' 
				|| $this->ttype === 'tgz' || $this->ttype === 'tbz2'
				|| $this->ttype === 'gz'  || $this->ttype === 'bz2'
				|| $this->ttype === 'txz' || $this->ttype === 'xz'
				|| $this->ttype === 'p7z' || $this->ttype === 'rar') {
			return true;
		}

		return false;
	}

	function is_dirlink()
	{
		return ($this->ttype === 'dirlink');
	}

	function is_dir()
	{
		return ($this->ttype === 'directory' || $this->ttype === 'dirlink' || $this->ttype === 'trash');

		if ($this->mode & S_IFDIR) {
			return true;
		}

		return false;
	}

	function getPermissions(&$perm_number)
	{
		$val1 = is_numeric($this->mode) ? (int) $this->mode : 0;
		$perm_number = is_scalar($perm_number) ? (string) $perm_number : '';
		$str = array(0 => "---", 1 => "x--", 2 => "-w-", 3 => "wx-", 4 => "--r", 5 => "x-r", 6 => "-wr", 7 => "xwr");
		$n = '-3';
		$m = 3;
		$perm = "";

		for ($i = 0; $i < 3; $i++) {
			$val2 = base_convert($val1, 10, 2);
			$val3 = substr($val2, $n, $m);
			$val4 = base_convert($val3, 2, 10);
			$perm_number = $val4 . $perm_number;

			foreach ($str as $key => $value) {
				if ($key == $val4) {
					$perm .= $value;
				}
			}

			$n += -3;
		}

		$perm = strrev($perm);

		return $perm;
	}

	static function requestSubaction()
	{
		global $ghtml;

		if (!is_object($ghtml)) {
			return '';
		}
		// frm_subaction lives in __http_vars and is read via __get.
		// isset($ghtml->frm_subaction) is always false (no __isset).
		if (isset($ghtml->__http_vars) && is_array($ghtml->__http_vars)
			&& isset($ghtml->__http_vars['frm_subaction'])
			&& is_string($ghtml->__http_vars['frm_subaction'])) {
			return $ghtml->__http_vars['frm_subaction'];
		}
		$sa = $ghtml->frm_subaction;

		return is_string($sa) ? $sa : '';
	}

	static function isDiskUsageView()
	{
		return self::requestSubaction() === 'diskspace';
	}

	static function listShowsDiskUsage($parent)
	{
		if (is_object($parent) && !empty($parent->duflag)) {
			return true;
		}

		return self::isDiskUsageView();
	}

	function diskUsageTotal()
	{
		if (isset($this->__du_total) && is_numeric($this->__du_total) && (float) $this->__du_total > 0) {
			return (float) $this->__du_total;
		}
		$p = null;
		try {
			$p = $this->getParentO();
		} catch (Throwable $e) {
			$p = null;
		}
		// Children set __parent_o to the client, not the directory. Only use
		// a parent size when that parent is another ffile.
		if (is_object($p) && isset($p->size) && is_numeric($p->size) && (float) $p->size > 0) {
			$isFfile = (method_exists($p, 'getClass') && $p->getClass() === 'ffile')
				|| (method_exists($p, 'get__table') && $p->get__table() === 'ffile');
			if ($isFfile) {
				return (float) $p->size;
			}
		}

		return 0.0;
	}

	function formatSizePer()
	{
		$sz = (isset($this->size) && is_numeric($this->size)) ? (float) $this->size : 0.0;
		$tot = $this->diskUsageTotal();
		$pct = ($tot > 0.0) ? (int) round(($sz / $tot) * 100) : 0;

		// Kloxo-MR Disk Usage: "16,384.00 (13%) / 0"
		return number_format($sz, 2, '.', ',') . ' (' . $pct . '%) / 0';
	}

	function perDisplay($var)
	{
		if ($var === 'sizeper') {
			$sz = (isset($this->size) && is_numeric($this->size)) ? (float) $this->size : 0.0;

			return array($this->diskUsageTotal(), $sz, '');
		}

		return array(0, 0, '');
	}

	function display($var)
	{
		switch ($var) {

			case "sizeper":
				return $this->formatSizePer();

			case "pvrename":
				return "rename";

			case "pvdownload":
				return "download";

			case "nname":
				if ($this->base === ".trash") {
					return "Trash";
				}

				if ($this->nname === '/') {
					return $this->getParentO()->nname;
				}

				if (isset($this->linkto)) {
					return "$this->base -> $this->linkto";
				}

				return $this->base;

				break;

			case "mode":
				if ($this->base === ".." || $this->base === ".trash") {
					return "";
				}
				
				return $this->getPermissions($dummy);
				
				break;

			case "realsize":
			case "size":
				$size = is_numeric($this->size) ? (int) $this->size : 0;
				if ($size < 1024) {
					return $size . 'B';
				}

				if ($size < 1024 * 1024) {
					return round($size / (1024), 0) . "K";
				}

				if ($size < 1024 * 1024 * 1024) {
					return round($size / (1024 * 1024), 1) . "M";
				}

				return round($size / (1024 * 1024 * 1024), 3) . "G";

			case "mtime":
				$mtime = is_numeric($this->mtime) ? (int) $this->mtime : time();
				return lxgettime($mtime);

			default:
				return parent::display($var);

				break;
		}
	}

	function isInsideTrash()
	{
		if (basename(dirname($this->fullpath)) === ".trash") {
			return 1;
		}

		return 0;
	}

	function getSortTop($direction)
	{
		if ($direction === "r") {
			if ($this->ttype === "trash") {
				return "z";
			}
		}

		if ($this->ttype === "trash") {
			return "a";
		}

		if (!strncmp($this->ttype, "directory", 9)) {
			return "d";
		}

		return "e";
	}

	function setFileType()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$this->base = basename($this->nname);

		$this->fullpath = $this->getFullPath();

		$sel_append = NULL;

		if (isset($gbl->c_session->ssession_vars["frm_clip_action"]) && 
				$gbl->c_session->ssession_vars['frm_clip_root'] == $this->root && 
				$gbl->c_session->ssession_vars['frm_clip_server'] === $this->syncserver) {
			$selaction = $gbl->c_session->ssession_vars["frm_clip_action"];
			$sellist = $gbl->c_session->ssession_vars["frm_clip_list"];

			if (array_search_bool($this->nname, $sellist)) {
				$sel_append = "_" . $selaction;
			}

		}

		if ($this->base === "..") {
			$this->ttype = "back";
			return;
		}

		if ($this->base === ".trash") {
			$this->ttype = "trash";
			$this->protect = "na";
			return;
		}

		if ($this->isInsideTrash()) {
			$this->protect = "na";
		}
	/*
		if ($this->is_link()) {
			$this->ttype = "link";
			return;
		}
	*/

		$this->ttype = "{$this->ttype}$sel_append";

		if ($this->is_dir()) {
		//	if ($this->getParentO()->is__table('web')) {
			$parent = $this->getParentO();
			if (is_object($parent) && $parent->getClass() === 'web') {
				if (strpos(dirname($this->nname), '/') === false || dirname($this->nname) === '/') {
					if ($this->base != "www") {
						$this->protect = "na";
					}
				}

				if (!isset($this->protect)) {
					try {
						$protname = $this->getParentO()->nname . "_" . coreFfile::getRealPath($this->nname);
						$prot = $this->getParentO()->getFromList("dirprotect", $protname);
						if ($prot->status != 'nonexistant') {
							$this->protect = "on";
						} else {
							$this->protect = 'off';
						}
					} catch (exception $e) {
						$this->protect = "off";
					}
				}
			}

			return;
		}

		$this->protect = "na";
	}

	function isExist($name)
	{
		if (lfile_exists($name)) {
			return true;
		}

		return false;
	}

	function getUploaddir()
	{
		return $this->fullpath;
	// 	return $this->root . "upload/";
	}

	function is_top()
	{
		if ($this->nname === "/") {
			return true;
		}

		return false;
	}

	function getCore()
	{
		list($core,) = explode("/", $this->nname, 2);

		return "{$this->root}$core";
	}

	/**
	 * Local __backup Directory stat (no backend round trip).
	 */
	function getLocalBackupStat()
	{
		$path = $this->getFullPath();
		if (!is_string($path) || $path === '') {
			throw new Exception('empty backup path');
		}
		if (!is_dir($path) && $this->nname === '/') {
			@mkdir($path, 0755, true);
		}
		self::promoteBackupUploadingSidecars($path);
		$stat = null;
		if (class_exists('coreFfile', false) && is_callable(array('coreFfile', 'getLxStat'))) {
			$stat = coreFfile::getLxStat($this->__username_o, $this->root, $path, null, false);
		}
		if (!is_array($stat)) {
			$stat = array('name' => $path, 'size' => 0, 'ttype' => 'directory');
		}
		if (!isset($stat['ttype']) || $stat['ttype'] === '') {
			$stat['ttype'] = 'directory';
		}
		$this->readonly = 'off';
		$this->__flag_showheader = true;
		$this->setFromArray($stat);
		$this->setFileType();
		if ($this->nname === '/') {
			$this->ttype = 'directory';
		}
	}

	/** Stream copy for multi-GB uploads when rename/move_uploaded_file cannot. */
	static function streamCopyUpload($from, $to)
	{
		$from = (string) $from;
		$to = (string) $to;
		if ($from === '' || $to === '' || !is_file($from)) {
			return false;
		}
		$in = @fopen($from, 'rb');
		if ($in === false) {
			return false;
		}
		$out = @fopen($to, 'wb');
		if ($out === false) {
			fclose($in);

			return false;
		}
		$copied = @stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		if ($copied === false) {
			@unlink($to);

			return false;
		}
		$src = @filesize($from);
		$dst = @filesize($to);

		return is_numeric($src) && is_numeric($dst) && (int) $src === (int) $dst && (int) $dst > 0;
	}

	/**
	 * Finish interrupted Upload writes: rename name.ext.uploading.PID → name.ext
	 * when the sidecar has content and the final name is missing or empty.
	 */
	static function promoteBackupUploadingSidecars($dir)
	{
		$dir = rtrim((string) $dir, '/');
		if ($dir === '' || !is_dir($dir)) {
			return 0;
		}
		$n = 0;
		$entries = @scandir($dir);
		if (!is_array($entries)) {
			return 0;
		}
		foreach ($entries as $name) {
			if ($name === '.' || $name === '..' || !str_contains($name, '.uploading.')) {
				continue;
			}
			$part = $dir . '/' . $name;
			if (!is_file($part)) {
				continue;
			}
			$psz = @filesize($part);
			if ($psz === false || (int) $psz < 1) {
				@unlink($part);
				continue;
			}
			$destName = preg_replace('/\.uploading\.\d+$/', '', $name);
			if (!is_string($destName) || $destName === '' || $destName === $name) {
				continue;
			}
			$dest = $dir . '/' . $destName;
			$dsz = is_file($dest) ? (int) @filesize($dest) : 0;
			if ($dsz > 0 && $dsz >= (int) $psz) {
				@unlink($part);
				continue;
			}
			if (is_file($dest) && $dsz < 1) {
				@unlink($dest);
			}
			if (@rename($part, $dest) || (@copy($part, $dest) && @unlink($part))) {
				@chmod($dest, 0640);
				if (function_exists('lxfile_generic_chown')) {
					lxfile_generic_chown($dest, 'lxlabs');
				}
				$n++;
			}
		}

		return $n;
	}

	static function initThisList($parent, $class)
	{
		$fpathp = $parent->fullpath;
		if ((!is_string($fpathp) || $fpathp === '') && method_exists($parent, 'getFullPath')) {
			try {
				$fpathp = (string) $parent->getFullPath();
				$parent->fullpath = $fpathp;
			} catch (Throwable $e) {
				$fpathp = '';
			}
		}

		if (!$parent->is_dir()) {
			return null;
		}

		$duflag = self::listShowsDiskUsage($parent);
		$parent->duflag = $duflag;

		$preferLocal = false;
		if (is_object($parent) && method_exists($parent, 'isBackupStorePath')) {
			try {
				$preferLocal = $parent->isBackupStorePath($fpathp);
			} catch (Throwable $e) {
				$preferLocal = false;
			}
		} elseif (function_exists('kloxo_ffile_is_backup_list')) {
			$preferLocal = kloxo_ffile_is_backup_list($parent);
		}

		$list = null;
		if ($preferLocal) {
			try {
				self::promoteBackupUploadingSidecars($fpathp);
				$list = coreFfile::get_full_stat($parent->__username_o, $parent->root, $fpathp, $duflag);
			} catch (Throwable $e) {
				$list = null;
			}
		}
		if (!is_array($list)) {
			try {
				$list = rl_exec_get($parent->__masterserver, $parent->__readserver, array("coreFfile", "get_full_stat"),
					array($parent->__username_o, $parent->root, $fpathp, $duflag));
			} catch (Throwable $e) {
				try {
					$list = coreFfile::get_full_stat($parent->__username_o, $parent->root, $fpathp, $duflag);
				} catch (Throwable $e2) {
					return null;
				}
			}
		}

		if (!is_array($list)) {
			return null;
		}

		foreach ($list as $stat) {
			if (!is_array($stat) || !isset($stat['name'])) {
				continue;
			}
			$file = basename($stat['name']);

			if ($file === "") {
				continue;
			}
			if ($file === ".") {
				continue;
			}

		//	$fpath = str_replace("//", "/", $fpathp . "/" . $file);
		//	$file = str_replace("//", "/", $parent->nname . "/" . $file);

			$fpath = preg_replace('/(\/){1,3}(.*)/', '/$2', "{$fpathp}/{$file}");
			$file = preg_replace('/(\/){1,3}(.*)/', '/$2', "{$parent->nname}/{$file}");
			
			if (!isset($parent->ffile_l) || !is_array($parent->ffile_l)) {
				$parent->ffile_l = array();
			}

			$parent->ffile_l[$file] = new Ffile($parent->__masterserver, $parent->__readserver, $parent->root, $file, 
				$parent->__username_o);
			$parent->ffile_l[$file]->setFromArray($stat);
			$parent->ffile_l[$file]->__parent_o = $parent->getParentO();
			$parent->ffile_l[$file]->setFileType();

		}

		if (!isset($parent->ffile_l) || !is_array($parent->ffile_l)) {
			$parent->ffile_l = array();
		}

		self::addMissingSubdomainFolders($parent);

		$total = 0.0;
		if (isset($parent->size) && is_numeric($parent->size) && (float) $parent->size > 0) {
			$total = (float) $parent->size;
		} else {
			foreach ($parent->ffile_l as $child) {
				if (is_object($child) && isset($child->size) && is_numeric($child->size)) {
					$total += (float) $child->size;
				}
			}
		}
		foreach ($parent->ffile_l as $child) {
			if (is_object($child)) {
				$child->__du_total = $total;
			}
		}

		$__tv = null;

		return $__tv;
	}

	function get()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (isset($this->download_f) && $this->download_f) {
			$numlines = 'download';
		} else {
			$parent = $this->getParentO();
			if (is_object($parent) && $parent->is__table('llog')) {
				$numlines = 20;
			} else {
				$numlines = null;
			}
		}

		$this->duflag = false;
		if (is_object($gbl) && method_exists($gbl, 'getSessionV')) {
			$sv = $gbl->getSessionV('ffile_duflag');
			$this->duflag = ($sv === true || $sv === 'on' || $sv === 1 || $sv === '1');
		}
		if (is_object($gbl) && method_exists($gbl, 'setSessionV')) {
			$gbl->setSessionV('ffile_duflag', false);
		}
		// Disk Usage tab is a=show&sa=diskspace: enable % Of Tot for that view.
		if (!$this->duflag && self::isDiskUsageView()) {
			$this->duflag = true;
		}
		$this->numlines = $numlines;
		$stat = null;
		$path = $this->getFullPath();
		if ($numlines !== 'download' && $this->isBackupStorePath($path)) {
			try {
				$this->getLocalBackupStat();
				return;
			} catch (Throwable $e) {
				log_log("error", "ffile local backup get: " . $e->getMessage());
			}
		}
		try {
			$stat = rl_exec_get($this->__masterserver, $this->__readserver, array("coreFfile", "getLxStat"),
				array($this->__username_o, $this->root, $path, $numlines, $this->duflag));
		} catch (Throwable $e) {
			log_log("error", "ffile getLxStat: " . $e->getMessage());
			$stat = array('name' => $path, 'size' => 0, 'ttype' => 'directory');
		}

	//	dprintr($stat);

		if (!isset($this->readonly)) {
			$this->readonly = 'off';
		}

		if (!is_array($stat)) {
			$stat = array('name' => $this->getFullPath(), 'size' => 0, 'ttype' => 'directory');
		}

		$path = $this->getFullPath();
		if ((!isset($stat['ttype']) || $stat['ttype'] === '') && ($this->nname === '/' || (is_string($path) && is_dir($path)))) {
			$stat['ttype'] = 'directory';
		}
		if ($this->nname === '/' && (!isset($stat['ttype']) || $stat['ttype'] === 'file')) {
			$stat['ttype'] = 'directory';
		}

		$this->setFromArray($stat);

		if (!$this->isOn('readonly')) {
			$this->__flag_showheader = true;
		}

		$this->setFileType();
	}

	/**
	 * Client File Manager root: show a subdomain folder when its files sit
	 * inside the parent domain and the sibling directory was never created.
	 */
	static function addMissingSubdomainFolders($parent)
	{
		global $sgbl;

		if (!is_object($parent) || !isset($parent->nname) || (string) $parent->nname !== '/') {
			return;
		}
		if (!class_exists('Web') || !method_exists('Web', 'subdomainFoldersForClient')) {
			return;
		}
		$root = isset($parent->root) ? rtrim((string) $parent->root, '/') : '';
		$customerRoot = (is_object($sgbl) && isset($sgbl->__path_customer_root))
			? rtrim((string) $sgbl->__path_customer_root, '/') : '';
		if ($root === '' || $customerRoot === '' || strpos($root, $customerRoot . '/') !== 0) {
			return;
		}
		$customer = basename($root);
		if ($customer === '' || $root !== $customerRoot . '/' . $customer) {
			return;
		}

		foreach (Web::subdomainFoldersForClient($customer) as $name) {
			$key = '/' . $name;
			if (isset($parent->ffile_l[$key])) {
				continue;
			}
			$related = Web::relatedRelativeForSubdomain($customer, $name);
			if ($related === '') {
				continue;
			}
			$path = $root . '/' . $related;
			$stat = null;
			try {
				$stat = rl_exec_get($parent->__masterserver, $parent->__readserver,
					array('coreFfile', 'getLxStat'),
					array($parent->__username_o, $parent->root, $path, null, false));
			} catch (Throwable $e) {
				$stat = null;
			}
			if (!is_array($stat)) {
				try {
					$stat = coreFfile::getLxStat($parent->__username_o, $root, $path, null, false);
				} catch (Throwable $e) {
					$stat = array('name' => $path, 'size' => 0, 'ttype' => 'directory');
				}
			}
			if (!is_array($stat)) {
				$stat = array('name' => $path, 'size' => 0, 'ttype' => 'directory');
			}
			$stat['name'] = $path;
			$stat['ttype'] = 'directory';
			$parent->ffile_l[$key] = new Ffile($parent->__masterserver, $parent->__readserver,
				$parent->root, $key, $parent->__username_o);
			$parent->ffile_l[$key]->setFromArray($stat);
			$parent->ffile_l[$key]->__parent_o = $parent->getParentO();
			$parent->ffile_l[$key]->setFileType();
		}
	}

	static function createListBlist($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$base = dirname($parent->nname);
		$top = $parent->root;

		if (!$parent->is_top()) {
		//	$blist[] = array("__ext|a=show&frm_o_o[nname]=$base|a=update&sa=go_home|", 1);
		//	$blist[] = array("__ext|a=show&frm_o_o[nname]=$top|a=update&sa=go_up|", 1);
		}

		$blist = null;
		
		if ($parent->isOn('readonly')) {
			return $blist;
		}

		$blist[] = array("a=update&sa=toggle_dot", 1);

		if ($parent->isOn('ostemplate')) {
			$blist[] = array("a=update&sa=filerealdelete", 0, NULL, 1);

			return $blist;
		}

		if ($parent->base === ".trash") {
			$blist[] = array("a=update&sa=restore_trash");
			$blist[] = array("a=update&sa=clear_trash");
		} else if ((function_exists('kloxo_ffile_is_backup_list') && kloxo_ffile_is_backup_list($parent))
			|| $parent->base === "__backup" || basename((string) $parent->root) === '__backup') {
			$blist[] = array("a=update&sa=filerealdelete", 0, NULL, 1);
			$blist[] = array("a=update&sa=copy");
		} else if ($parent->isOn('browsebackup')) {
			$blist[] = array("a=update&sa=copy");
		} else {
			$blist[] = array("a=updateform&sa=newdir", 1);
			$blist[] = array("a=updateform&sa=newfile", 1);
			$blist[] = array("a=update&sa=copy");
			$blist[] = array("a=update&sa=cut");
			
			if ($gbl->isetSessionV("frm_clip_action")) {
				$inactive = NULL;
			} else {
				$inactive = "_inactive";
			}

			$blist[] = array("a=update&sa=paste$inactive", 1, $inactive);

			$blist[] = array("a=update&sa=filedelete");
			$blist[] = array("a=update&sa=filerealdelete", 0, NULL, 1);

			$blist[] = array("a=update&sa=zip_file");
		}

		return $blist;
	}

	static function createListAlist($parent, $class)
	{
		return null;
	}

	static function createSelectListNlist($parent)
	{
		$nlist['ttype'] = '2%';
		$nlist['nname'] = '80%';
		$nlist["size"] = "10%";
		$nlist["mtime"] = "10%";

		return $nlist;
	}

	static function createListNlist($parent, $view)
	{
		global $gbl, $sgbl, $login, $ghtml; 

		try {
			$gbl->getSyncClass($parent->__masterserver, $parent->__readserver, 'ffile');
		} catch (Throwable $e) {
			log_log("error", "ffile createListNlist: " . $e->getMessage());
		}

		$nlist["ttype"] = "2%";

		$nlist["size"] = "10%";
		if (self::listShowsDiskUsage($parent)) {
			$nlist["sizeper"] = "10%";
		}

		$nlist["nname"] = "70%";

		$gp = null;
		try {
			$gp = $parent->getParentO();
		} catch (Throwable $e) {
			$gp = null;
		}
		if (is_object($gp) && method_exists($gp, 'getClass') && $gp->getClass() === 'web') {
			$nlist["protect"] = "3%";
		}

		$nlist["mtime"] = "10%";

		$nlist["other_username"] = "10%";

		$nlist["mode"] = "10%";

		$nlist["pvrename"] = "2%";
		$nlist["pvdownload"] = "2%";

		return $nlist;
	}
}

