<?php
declare(strict_types=1);

/**
 * Account backup/restore helpers for admin and client Backup Now / Restore.
 * Paths, MariaDB dump/restore, /var/vmail packs, archive extract, and the
 * background launch of bin/common/backup.php and restore.php. Argument-array
 * proc_open only (never a shell string).
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoBackupException extends RuntimeException
{
}

final class KloxoBackup
{
	/** Tests point every absolute path under this directory. Never set from input. */
	public static string $fsPrefix = '';

	/** @var callable|null fn(list<string> $argv): array{code:int,out:string} */
	public static $runCmd = null;

	/** Tests skip systemd-run and only record the php argv. */
	public static bool $launchDirect = false;

	/**
	 * Soft warnings collected during Backup Now (e.g. panel DB row with no
	 * MariaDB schema). Cleared by takeBackupWarnings() after the job.
	 *
	 * @var list<string>
	 */
	public static array $backupWarnings = array();

	public static function noteBackupWarning(string $msg): void
	{
		$msg = trim($msg);
		if ($msg === '') {
			return;
		}
		self::$backupWarnings[] = $msg;
	}

	/** @return list<string> */
	public static function takeBackupWarnings(): array
	{
		$w = self::$backupWarnings;
		self::$backupWarnings = array();

		return $w;
	}

	/** Stage text: "done" or "done — skipped missing DB: …". */
	public static function doneBackupStage(?array $warnings = null): string
	{
		if ($warnings === null) {
			$warnings = self::takeBackupWarnings();
		}
		if ($warnings === array()) {
			return 'done';
		}
		$bits = array();
		foreach ($warnings as $w) {
			$w = trim((string) $w);
			if ($w !== '') {
				$bits[] = $w;
			}
		}
		if ($bits === array()) {
			return 'done';
		}

		return 'done — ' . implode('; ', $bits);
	}

	/** True when mysqldump/MariaDB says the schema is gone (panel orphan row). */
	public static function isUnknownDatabaseError(string $detail): bool
	{
		$d = strtolower($detail);

		return str_contains($d, 'unknown database')
			|| preg_match('/\b1049\b/', $d) === 1;
	}

	public static function programRoot(): string
	{
		if (function_exists('kloxo_program_root')) {
			$r = kloxo_program_root();
			if (is_string($r) && $r !== '') {
				return rtrim($r, '/');
			}
		}

		return dirname(__DIR__, 3);
	}

	public static function phpBinary(): string
	{
		if (function_exists('kloxo_php_binary')) {
			$p = kloxo_php_binary();
			if (is_string($p) && $p !== '') {
				return $p;
			}
		}

		return defined('PHP_BINARY') && PHP_BINARY !== '' ? PHP_BINARY : '/usr/bin/php';
	}

	public static function backupScript(): string
	{
		return self::programRoot() . '/bin/common/backup.php';
	}

	public static function restoreScript(): string
	{
		return self::programRoot() . '/bin/common/restore.php';
	}

	public static function programHome(): string
	{
		global $sgbl;
		if (is_object($sgbl) && isset($sgbl->__path_program_home)
			&& is_string($sgbl->__path_program_home) && $sgbl->__path_program_home !== '') {
			return rtrim($sgbl->__path_program_home, '/');
		}

		return '/home/kloxo';
	}

	public static function customerRoot(): string
	{
		global $sgbl;
		if (is_object($sgbl) && isset($sgbl->__path_customer_root)
			&& is_string($sgbl->__path_customer_root) && $sgbl->__path_customer_root !== '') {
			return rtrim((string) $sgbl->__path_customer_root, '/');
		}

		return '/home';
	}

	public static function mailRoot(): string
	{
		$p = self::p('/var/vmail');
		if (is_object($GLOBALS['sgbl'] ?? null) && isset($GLOBALS['sgbl']->__path_mail_data)
			&& is_string($GLOBALS['sgbl']->__path_mail_data) && $GLOBALS['sgbl']->__path_mail_data !== '') {
			return self::p(rtrim($GLOBALS['sgbl']->__path_mail_data, '/'));
		}

		return $p;
	}

	public static function backupDir(string $table, string $name): string
	{
		$table = self::token($table);
		$name = self::token($name, true);
		if ($table === '' || $name === '') {
			throw new KloxoBackupException('invalid backup directory');
		}

		return self::programHome() . '/' . $table . '/' . $name . '/__backup';
	}

	/**
	 * Client account folder under /home/kloxo/client/<account>/__backup.
	 * Accepts a plain client nname ("admin") or an lxbackup nname ("client-admin").
	 * Never returns the composite "client-admin" as the folder name — that was
	 * why raw uploads landed outside the File Manager directory.
	 */
	public static function clientAccountName(string $accountOrLxbackup): string
	{
		$raw = trim($accountOrLxbackup);
		if ($raw === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $raw) !== 1) {
			return '';
		}
		if (preg_match('/^client-(.+)$/', $raw, $m) !== 1) {
			return $raw;
		}
		$maybe = (string) $m[1];
		if ($maybe === '' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $maybe) !== 1) {
			return $raw;
		}
		$home = self::programHome();
		$asClient = $home . '/client/' . $maybe . '/__backup';
		$asComposite = $home . '/client/' . $raw . '/__backup';
		// Prefer the File Manager path (client/<name>/__backup). Keep the rare
		// literal client nname "client-*" only when that folder already exists
		// and the stripped path does not.
		if (is_dir($asClient) || !is_dir($asComposite)) {
			return $maybe;
		}

		return $raw;
	}

	/**
	 * Archive path for a restore. The account folder is checked first.
	 * An admin restore of a client also accepts the same file name in
	 * admin's __backup, which is where a client upload landed when the
	 * Backup page listed the admin folder.
	 */
	public static function locateArchive(string $account, string $fileName, bool $adminFolderFallback): ?string
	{
		$account = self::clientAccountName($account);
		$base = basename(str_replace('\\', '/', $fileName));
		if ($account === '' || $base === '' || $base === '.' || $base === '..'
			|| str_contains($base, "\0") || ($base[0] ?? '') === '-' || ($base[0] ?? '') === '.') {
			return null;
		}
		$dirs = array(self::p(self::backupDir('client', $account)));
		if ($adminFolderFallback && $account !== 'admin') {
			$dirs[] = self::p(self::backupDir('client', 'admin'));
		}
		foreach ($dirs as $dir) {
			$realDir = @realpath($dir);
			if ($realDir === false || !is_dir($realDir)) {
				continue;
			}
			$path = $realDir . '/' . $base;
			if (is_link($path) || !is_file($path)) {
				continue;
			}
			$real = @realpath($path);
			if ($real !== false && dirname($real) === $realDir) {
				return $real;
			}
		}

		return null;
	}

	/**
	 * Directory listed by Backup / Restore → File Manager. Creates it and
	 * gives it to lxlabs so the panel can list and download archives.
	 * Panel FPM runs as lxlabs; if a parent is root-owned, mkdir fails and we
	 * ask kloxo-backend (root) via lxbackup::MakeSureDirectoryExists.
	 */
	public static function ensureDir(string $table, string $name): string
	{
		$dir = self::p(self::backupDir($table, $name));
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		if (!is_dir($dir) || !self::dirWritableByPanel($dir)) {
			self::ensureDirViaBackend($dir);
		}
		if (!is_dir($dir)) {
			throw new KloxoBackupException(
				'could not create File Manager backup directory: ' . $dir
				. ' (as root: mkdir -p ' . $dir . ' && chown -R lxlabs:lxlabs '
				. dirname($dir) . ')'
			);
		}
		self::chownLxlabs($dir, 0755);
		if (!self::dirWritableByPanel($dir)) {
			self::ensureDirViaBackend($dir);
		}
		if (!self::dirWritableByPanel($dir) && !self::runningAsRoot()) {
			throw new KloxoBackupException(
				'File Manager backup directory is not writable by the panel: ' . $dir
				. ' (as root: chown -R lxlabs:lxlabs ' . dirname($dir) . ')'
			);
		}

		return $dir;
	}

	/** True when lxlabs (or root) can create files in $dir. */
	private static function dirWritableByPanel(string $dir): bool
	{
		if ($dir === '' || !is_dir($dir)) {
			return false;
		}
		if (is_writable($dir)) {
			return true;
		}
		// is_writable can lie under some open_basedir setups; probe.
		$probe = rtrim($dir, '/') . '/.kloxo-write.' . getmypid();
		$ok = @file_put_contents($probe, '1') !== false;
		if ($ok) {
			@unlink($probe);
		}

		return $ok;
	}

	private static function runningAsRoot(): bool
	{
		return function_exists('posix_geteuid') && @posix_geteuid() === 0;
	}

	/**
	 * Create/chown __backup as root. No-op under $fsPrefix (unit tests).
	 */
	private static function ensureDirViaBackend(string $dir): void
	{
		$dir = rtrim($dir, '/');
		if ($dir === '' || self::$fsPrefix !== '') {
			return;
		}
		if (self::runningAsRoot()) {
			if (!is_dir($dir)) {
				@mkdir($dir, 0755, true);
			}
			self::chownLxlabs($dir, 0755);
			$parent = dirname($dir);
			if (is_dir($parent)) {
				self::chownLxlabs($parent, 0755);
			}

			return;
		}
		if (!function_exists('rl_exec_get')) {
			return;
		}
		if (!class_exists('lxbackup', false) && is_file(dirname(__DIR__) . '/html/lxbackuplib.php')) {
			include_once dirname(__DIR__) . '/html/lxbackuplib.php';
		}
		try {
			rl_exec_get(null, 'localhost', array('lxbackup', 'MakeSureDirectoryExists'), array($dir . '/'));
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'ensureDirViaBackend: ' . $e->getMessage());
			}
		}
	}

	/**
	 * Put an archive into the File Manager folder (same path Backup Now and
	 * the File Manager tab use). Moves if it was written elsewhere.
	 */
	public static function installFile(string $path, string $table, string $name): string
	{
		$dir = self::ensureDir($table, $name);
		$base = basename($path);
		if ($base === '' || $base === '.' || $base === '..' || str_contains($base, "\0")) {
			throw new KloxoBackupException('invalid backup filename');
		}
		$dest = $dir . '/' . $base;
		if (is_file($path)) {
			$srcReal = @realpath($path);
			$dstReal = is_file($dest) ? @realpath($dest) : false;
			if ($srcReal === false || $dstReal === false || $srcReal !== $dstReal) {
				if ($path !== $dest) {
					if (!@rename($path, $dest) && !@copy($path, $dest)) {
						throw new KloxoBackupException('could not store backup in File Manager');
					}
					if (is_file($path) && $path !== $dest) {
						@unlink($path);
					}
				}
			}
		}
		if (is_file($dest)) {
			self::chownLxlabs($dest, 0640);
		}

		return $dest;
	}

	public static function webGroup(): string
	{
		if (class_exists('KloxoIpaddr', false) && is_callable(array('KloxoIpaddr', 'isUbuntu'))
			&& KloxoIpaddr::isUbuntu()) {
			return 'www-data';
		}
		if (function_exists('posix_getgrnam') && @posix_getgrnam('www-data')) {
			return 'www-data';
		}

		return 'apache';
	}

	/** Basename fragment: letters, digits, dash, underscore, dot. */
	public static function safeName(string $name): string
	{
		$n = preg_replace('/[^A-Za-z0-9._-]/', '', $name) ?? '';
		$n = trim($n, '.-');

		return $n !== '' ? substr($n, 0, 80) : 'kloxo';
	}

	/**
	 * Client/domain names from etc/list/unbackup.lst (never back these up).
	 *
	 * @return list<string>
	 */
	public static function unbackupNames(): array
	{
		$root = self::programRoot();
		$file = $root . '/etc/list/unbackup.lst';
		if (!is_file($file)) {
			return array('backuper', 'rpms', 'excluder');
		}
		$c = trim((string) file_get_contents($file));
		if ($c === '') {
			return array();
		}
		$out = array();
		foreach (explode(',', $c) as $n) {
			$n = trim($n);
			if ($n !== '') {
				$out[] = $n;
			}
		}

		return $out;
	}

	public static function mailDomainDir(string $domain): string
	{
		$d = strtolower($domain);
		if (preg_match('/^[A-Za-z0-9.-]+$/', $d) !== 1 || $d === '' || str_contains($d, '..')) {
			throw new KloxoBackupException('invalid mail domain');
		}

		return rtrim(self::mailRoot(), '/') . '/' . $d;
	}

	/**
	 * @return list<string>
	 */
	public static function backupArgv(string $class, string $name, string $filePrefix, array $extra = array()): array
	{
		$class = self::token($class);
		$name = self::token($name, true);
		if ($class === '' || $name === '') {
			throw new KloxoBackupException('invalid backup class or name');
		}
		$argv = array(
			self::phpBinary(),
			self::backupScript(),
			'--class=' . $class,
			'--name=' . $name,
			'--v-backup_file_name=' . self::safeName($filePrefix),
		);
		foreach ($extra as $k => $v) {
			if (!is_string($k) || !str_starts_with($k, 'backupextra_')) {
				continue;
			}
			$key = self::token($k);
			if ($key === '') {
				continue;
			}
			$argv[] = '--v-' . $key . '=' . self::safeName((string) $v);
		}

		return $argv;
	}

	/**
	 * @param list<string> $accounts
	 * @return list<string>
	 */
	public static function restoreArgv(string $class, string $name, string $file, array $accounts = array(), bool $lowPriority = false): array
	{
		$class = self::token($class);
		$name = self::token($name, true);
		if ($class === '' || $name === '' || $file === '' || str_contains($file, "\0")) {
			throw new KloxoBackupException('invalid restore class, name or file');
		}
		if ($accounts === array()) {
			$acc = 'all';
		} else {
			$parts = array();
			foreach ($accounts as $a) {
				$a = str_replace(array(';', "\n", "\r"), '', (string) $a);
				$a = str_replace('-', ':', $a);
				if ($a !== '') {
					$parts[] = $a;
				}
			}
			$acc = $parts !== array() ? implode(',', $parts) : 'all';
		}

		$argv = array(
			self::phpBinary(),
			self::restoreScript(),
			'--class=' . $class,
			'--name=' . $name,
			'--restore',
			'--accounts=' . $acc,
		);
		if ($lowPriority) {
			$argv[] = '--priority=low';
		}
		$argv[] = $file;

		return $argv;
	}

	/**
	 * Backup Now: run backup.php and wait until it finishes.
	 *
	 * @param array<string,mixed> $extra
	 * @return array{code:int,out:string}
	 */
	public static function runBackup(string $class, string $name, string $filePrefix, array $extra = array()): array
	{
		return self::run(self::backupArgv($class, $name, $filePrefix, $extra));
	}

	/** Scheduled / background backup (cron). Backup Now must use runBackup(). */
	public static function launchBackup(string $class, string $name, string $filePrefix, array $extra = array()): void
	{
		self::launch(self::backupArgv($class, $name, $filePrefix, $extra), 'backup');
	}

	/**
	 * @param list<string> $accounts
	 */
	public static function launchRestore(string $class, string $name, string $file, array $accounts = array()): void
	{
		// Low priority sleep is for scheduled/background restores only.
		self::launch(self::restoreArgv($class, $name, $file, $accounts, true), 'restore');
	}

	/**
	 * Panel Restore From File: start restore.php and return at once.
	 *
	 * @param list<string> $accounts
	 */
	public static function launchRestoreNow(string $class, string $name, string $file, array $accounts = array()): void
	{
		self::launch(self::restoreArgv($class, $name, $file, $accounts, false), 'restore');
	}

	/**
	 * Restore From File: run restore.php and wait until it finishes (same as Backup Now).
	 *
	 * @param list<string> $accounts
	 * @return array{code:int,out:string}
	 */
	public static function runRestore(string $class, string $name, string $file, array $accounts = array()): array
	{
		return self::run(self::restoreArgv($class, $name, $file, $accounts, false));
	}

	/**
	 * Write a 0600 MySQL client defaults file (security BB2).
	 * Password never appears on argv / in `ps`.
	 * Default host is 127.0.0.1 so kloxo_pma works (root@localhost is unix_socket).
	 */
	public static function mysqlDefaultsFile(string $user, string $pass, string $host = '127.0.0.1'): string
	{
		if ($user === '' || preg_match('/^[A-Za-z0-9_]+$/', $user) !== 1) {
			throw new KloxoBackupException('invalid dump user');
		}
		if (str_contains($pass, "\0")) {
			throw new KloxoBackupException('invalid dump password');
		}
		$host = trim($host);
		if ($host === '' || !in_array($host, array('127.0.0.1', 'localhost'), true)) {
			$host = '127.0.0.1';
		}
		$dir = self::programRoot() . '/pid';
		if (!is_dir($dir)) {
			@mkdir($dir, 0750, true);
		}
		$file = @tempnam($dir, 'bakmyc-');
		if ($file === false) {
			throw new KloxoBackupException('cannot write mysql defaults file');
		}
		@chmod($file, 0600);
		$body = "[client]\n"
			. 'user=' . $user . "\n"
			. 'host=' . $host . "\n";
		if ($pass !== '') {
			$passEsc = str_replace(array('\\', '"', "\n", "\r"), array('\\\\', '\\"', '', ''), $pass);
			$body .= 'password="' . $passEsc . "\"\n";
		}
		if ($host === 'localhost') {
			$sock = self::mysqlSocketPath();
			if ($sock !== '') {
				$body .= 'socket=' . $sock . "\n";
			}
		}
		if (@file_put_contents($file, $body) === false) {
			@unlink($file);
			throw new KloxoBackupException('cannot write mysql defaults file');
		}
		@chmod($file, 0600);

		return $file;
	}

	/** Live mysqld unix socket, or empty. */
	public static function mysqlSocketPath(): string
	{
		foreach (array(
			'/run/mysqld/mysqld.sock',
			'/var/run/mysqld/mysqld.sock',
			'/tmp/mysql.sock',
		) as $s) {
			if (@is_string($s) && $s !== '' && @file_exists($s)) {
				return $s;
			}
		}

		return '';
	}

	/**
	 * Login for mysqldump / mysql restore on Ubuntu.
	 * Prefer kloxo_pma@127.0.0.1 (pma.pass); never use root over TCP (unix_socket / 1698).
	 *
	 * @return array{user:string,pass:string,host:string}
	 */
	public static function mysqlLoginForDump(string $dbadmin = '', string $dbpass = '', string $dbUser = '', string $dbUserPass = ''): array
	{
		if (!function_exists('kloxo_pma_login')) {
			$pma = self::programRoot() . '/httpdocs/lib/php/kloxo_pma.php';
			if (is_file($pma)) {
				include_once $pma;
			}
		}
		if (function_exists('kloxo_pma_login')) {
			try {
				$cred = kloxo_pma_login(self::programRoot());
				$u = isset($cred['user']) ? trim((string) $cred['user']) : '';
				$p = isset($cred['pass']) ? (string) $cred['pass'] : '';
				if ($u !== '' && $p !== '' && preg_match('/^[A-Za-z0-9_]+$/', $u) === 1) {
					return array('user' => $u, 'pass' => $p, 'host' => '127.0.0.1');
				}
			} catch (Throwable $e) {
				// fall through
			}
		}
		$dbadmin = trim($dbadmin);
		if ($dbadmin !== '' && strtolower($dbadmin) !== 'root'
			&& preg_match('/^[A-Za-z0-9_]+$/', $dbadmin) === 1 && $dbpass !== '') {
			return array('user' => $dbadmin, 'pass' => $dbpass, 'host' => '127.0.0.1');
		}
		$dbUser = trim($dbUser);
		if ($dbUser !== '' && preg_match('/^[A-Za-z0-9_]+$/', $dbUser) === 1 && $dbUserPass !== '') {
			return array('user' => $dbUser, 'pass' => $dbUserPass, 'host' => '127.0.0.1');
		}
		// Root via unix_socket only when this process is root (kloxo-backend).
		if (function_exists('posix_geteuid') && @posix_geteuid() === 0 && self::mysqlSocketPath() !== '') {
			return array('user' => 'root', 'pass' => '', 'host' => 'localhost');
		}
		throw new KloxoBackupException(
			'no MariaDB dump login (need etc/conf/pma.pass / kloxo_pma, or a database user password)'
		);
	}

	/**
	 * @return list<string>
	 */
	public static function dumpArgv(string $mysqldump, string $dbname, string $user, string $pass, string $defaultsFile = ''): array
	{
		if (!self::dbIdent($dbname) || $mysqldump === '') {
			throw new KloxoBackupException('invalid mysqldump or database');
		}
		if ($user === '' || preg_match('/^[A-Za-z0-9_]+$/', $user) !== 1) {
			throw new KloxoBackupException('invalid dump user');
		}
		$argv = array($mysqldump);
		// Prefer defaults-extra-file — never --password= on argv (security BB2).
		if ($defaultsFile !== '') {
			$argv[] = '--defaults-extra-file=' . $defaultsFile;
		} elseif ($pass !== '') {
			// Legacy callers/tests: still refuse putting the secret on argv.
			throw new KloxoBackupException('mysql defaults file required for password dump');
		} else {
			$argv[] = '-u';
			$argv[] = $user;
		}
		$argv[] = '--add-drop-table';
		$argv[] = '--default-character-set=utf8mb4';
		$argv[] = '--single-transaction';
		$argv[] = $dbname;

		return $argv;
	}

	/**
	 * @return list<string>
	 */
	public static function restoreDumpArgv(string $mysql, string $dbname, string $user, string $pass, string $defaultsFile = ''): array
	{
		if (!self::dbIdent($dbname) || $mysql === '') {
			throw new KloxoBackupException('invalid mysql client or database');
		}
		if ($user === '' || preg_match('/^[A-Za-z0-9_]+$/', $user) !== 1) {
			throw new KloxoBackupException('invalid restore user');
		}
		$argv = array($mysql);
		if ($defaultsFile !== '') {
			$argv[] = '--defaults-extra-file=' . $defaultsFile;
		} elseif ($pass !== '') {
			throw new KloxoBackupException('mysql defaults file required for password restore');
		} else {
			$argv[] = '-u';
			$argv[] = $user;
		}
		$argv[] = '--default-character-set=utf8mb4';
		$argv[] = $dbname;

		return $argv;
	}

	public static function dumpMysql(string $dbname, string $user, string $pass, string $outfile, string $host = '127.0.0.1'): void
	{
		$bin = self::firstExec(array('/usr/bin/mysqldump', '/usr/bin/mariadb-dump', 'mysqldump'));
		$cnf = '';
		try {
			// Always use a defaults file so host=127.0.0.1 (or localhost+socket)
			// is set. Plain `-u` without -h hits unix_socket and fails for kloxo_pma.
			$cnf = self::mysqlDefaultsFile($user, $pass, $host);
			$argv = self::dumpArgv($bin !== '' ? $bin : 'mysqldump', $dbname, $user, $pass, $cnf);
			$dir = dirname($outfile);
			if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
				@mkdir($dir, 0700, true);
			}
			$r = self::run($argv, $outfile);
			if (($r['code'] ?? 1) !== 0) {
				$detail = trim((string) ($r['out'] ?? ''));
				$detail = preg_replace('/\s+/', ' ', $detail) ?? $detail;
				if (strlen($detail) > 220) {
					$detail = substr($detail, 0, 220);
				}
				throw new KloxoBackupException(
					'mysqldump failed for ' . $dbname
					. ($detail !== '' ? (': ' . $detail) : '')
				);
			}
			if (!is_file($outfile) || filesize($outfile) === 0) {
				throw new KloxoBackupException('mysqldump wrote no data for ' . $dbname);
			}
		} finally {
			if ($cnf !== '' && is_file($cnf)) {
				@unlink($cnf);
			}
		}
	}

	/** Create the schema before import. Restore skips the old sync that used to do this. */
	public static function ensureSchema(string $dbname, string $user, string $pass, string $host = '127.0.0.1'): void
	{
		if (!self::dbIdent($dbname)) {
			throw new KloxoBackupException('invalid database name');
		}
		$bin = self::firstExec(array('/usr/bin/mysql', '/usr/bin/mariadb', 'mysql'));
		$cnf = '';
		try {
			$cnf = self::mysqlDefaultsFile($user, $pass, $host);
			$argv = self::restoreDumpArgv($bin !== '' ? $bin : 'mysql', $dbname, $user, $pass, $cnf);
			// restoreDumpArgv ends with the database name; CREATE must run without selecting it.
			array_pop($argv);
			$argv[] = '-e';
			$argv[] = 'CREATE DATABASE IF NOT EXISTS `' . $dbname . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
			$r = self::run($argv);
			if (($r['code'] ?? 1) !== 0) {
				$detail = trim((string) ($r['out'] ?? ''));
				throw new KloxoBackupException(
					'could not create database ' . $dbname . ($detail !== '' ? (': ' . $detail) : '')
				);
			}
		} finally {
			if ($cnf !== '' && is_file($cnf)) {
				@unlink($cnf);
			}
		}
	}

	public static function restoreMysql(string $dbname, string $user, string $pass, string $infile, string $host = '127.0.0.1'): void
	{
		if (!is_file($infile) || !is_readable($infile)) {
			throw new KloxoBackupException('mysql dump file missing');
		}
		self::ensureSchema($dbname, $user, $pass, $host);
		$bin = self::firstExec(array('/usr/bin/mysql', '/usr/bin/mariadb', 'mysql'));
		$cnf = '';
		try {
			$cnf = self::mysqlDefaultsFile($user, $pass, $host);
			$argv = self::restoreDumpArgv($bin !== '' ? $bin : 'mysql', $dbname, $user, $pass, $cnf);
			$r = self::run($argv, null, $infile);
			if (($r['code'] ?? 1) !== 0) {
				$detail = trim((string) ($r['out'] ?? ''));
				$detail = preg_replace('/\s+/', ' ', $detail) ?? $detail;
				if (strlen($detail) > 220) {
					$detail = substr($detail, 0, 220);
				}
				throw new KloxoBackupException(
					'mysql restore failed for ' . $dbname
					. ($detail !== '' ? (': ' . $detail) : '')
				);
			}
		} finally {
			if ($cnf !== '' && is_file($cnf)) {
				@unlink($cnf);
			}
		}
	}

	/**
	 * Pack /var/vmail/<domain> into $backupdir as {domain}-mmail-any-{id}.tgz.
	 * Empty string means the domain has no mail tree (skip).
	 */
	public static function packMailDomain(string $domain, string $backupdir, string $id): string
	{
		$dir = self::mailDomainDir($domain);
		if (!is_dir($dir)) {
			return '';
		}
		$id = self::safeName($id);
		$d = strtolower($domain);
		$filename = $d . '-mmail-any-' . $id . '.tgz';
		if (!is_dir($backupdir)) {
			@mkdir($backupdir, 0700, true);
		}
		$out = rtrim($backupdir, '/') . '/' . $filename;
		$tar = self::firstExec(array('/usr/bin/tar', '/bin/tar', 'tar'));
		$argv = array(
			$tar !== '' ? $tar : 'tar',
			'-czf',
			$out,
			'-C',
			dirname($dir),
			basename($dir),
		);
		$r = self::run($argv);
		if (($r['code'] ?? 1) !== 0 || !is_file($out)) {
			throw new KloxoBackupException('could not pack mail for ' . $d);
		}

		return $filename;
	}

	public static function unpackMailDomain(string $domain, string $bdir, string $id): bool
	{
		$d = strtolower($domain);
		$archive = self::findMailArchive($bdir, $d, $id);
		if ($archive === '') {
			return false;
		}
		$root = rtrim(self::mailRoot(), '/');
		if (!is_dir($root) && !@mkdir($root, 0750, true) && !is_dir($root)) {
			throw new KloxoBackupException('cannot create ' . $root);
		}
		// Unpack on the mail filesystem so each Maildir can be renamed into place.
		$tmp = $root . '/.kloxo-unpack-' . preg_replace('/[^a-z0-9.-]/', '', $d);
		if (is_dir($tmp)) {
			self::removeTree($tmp);
		}
		@mkdir($tmp, 0700, true);
		try {
			self::extractArchive($archive, $tmp);
			$n = self::installExtractedMaildirs($d, $tmp);
			// Older unpack wrote Kloxo-MR members (user/Maildir) straight into /var/vmail.
			$n += self::installExtractedMaildirs($d, $root, true);
			if ($n < 1) {
				throw new KloxoBackupException('mail archive for ' . $d . ' contained no Maildir');
			}
			self::chownMailDomain($d);
			self::$mailPlaced[$d] = true;
		} finally {
			self::removeTree($tmp);
		}

		return true;
	}

	public static function domainHasMaildir(string $domain): bool
	{
		$dir = self::mailDomainDir($domain);
		if (!is_dir($dir)) {
			return false;
		}
		foreach ((array) @scandir($dir) as $user) {
			if (!is_string($user) || !self::mailUserOk($user)) {
				continue;
			}
			if (self::isMaildir($dir . '/' . $user . '/Maildir') || self::isMaildir($dir . '/' . $user)) {
				return true;
			}
		}

		return false;
	}

	public static function findMailArchive(string $bdir, string $domain, string $id): string
	{
		$d = strtolower($domain);
		$id = self::safeName($id);
		foreach (array('tgz', 'tar', 'zip') as $ext) {
			$direct = rtrim($bdir, '/') . '/' . $d . '-mmail-any-' . $id . '.' . $ext;
			if (is_file($direct)) {
				return $direct;
			}
		}
		$exact = self::findExtractedFile($bdir, '/^' . preg_quote($d, '/') . '-mmail-[^-]+-' . preg_quote($id, '/') . '\.(tgz|tar|zip)$/i');
		if ($exact !== '') {
			return $exact;
		}

		return self::findExtractedFile($bdir, '/^' . preg_quote($d, '/') . '-mmail-.*\.(tgz|tar|zip)$/i');
	}

	/**
	 * Find a file by basename regex under an extracted backup. Does not follow links.
	 */
	public static function findExtractedFile(string $dir, string $baseRegex): string
	{
		if (!is_dir($dir) || $baseRegex === '') {
			return '';
		}
		$root = realpath($dir);
		if ($root === false) {
			return '';
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
		);
		foreach ($it as $f) {
			if (!$f instanceof SplFileInfo || !$f->isFile() || $f->isLink()) {
				continue;
			}
			if (preg_match($baseRegex, $f->getFilename()) === 1) {
				return $f->getPathname();
			}
		}

		return '';
	}

	/**
	 * Place Maildirs at /var/vmail/<domain>/<user>/Maildir (Dovecot mail_home).
	 * Kloxo-MR packs are user/Maildir relative to the old domain mail directory.
	 *
	 * @param bool $onlyDirect When true, only lift user/Maildir sitting directly under $srcRoot.
	 */
	public static function installExtractedMaildirs(string $domain, string $srcRoot, bool $onlyDirect = false): int
	{
		$d = strtolower($domain);
		if (!is_dir($srcRoot)) {
			return 0;
		}
		$destDomain = self::mailDomainDir($d);
		$found = array();
		if ($onlyDirect) {
			foreach ((array) @scandir($srcRoot) as $entry) {
				if (!is_string($entry)) {
					continue;
				}
				$user = self::mailLocalPart($entry, $d);
				if ($user === '') {
					continue;
				}
				$cand = $srcRoot . '/' . $entry . '/Maildir';
				if (self::isMaildir($cand)) {
					$found[$user] = $cand;
				} elseif (self::isMaildir($srcRoot . '/' . $entry)) {
					$found[$user] = $srcRoot . '/' . $entry;
				}
			}
		} else {
			$found = self::collectMaildirs($srcRoot, $d);
		}
		$n = 0;
		foreach ($found as $user => $src) {
			$dest = $destDomain . '/' . $user . '/Maildir';
			if (realpath($src) !== false && realpath($src) === realpath($dest)) {
				$n++;
				continue;
			}
			// Leftover /var/vmail/<user>/Maildir must not replace mail just restored.
			if ($onlyDirect && self::isMaildir($dest)) {
				$n++;
				continue;
			}
			self::placeMaildir($src, $dest);
			$n++;
		}

		return $n;
	}

	/** @return array<string,string> user => maildir path */
	private static function collectMaildirs(string $srcRoot, string $domain): array
	{
		$found = array();
		$root = realpath($srcRoot);
		if ($root === false) {
			return $found;
		}
		foreach (array($root, $root . '/' . $domain) as $base) {
			if (!is_dir($base)) {
				continue;
			}
			foreach ((array) @scandir($base) as $entry) {
				if (!is_string($entry) || $entry === '.' || $entry === '..' || $entry[0] === '.') {
					continue;
				}
				$user = self::mailLocalPart($entry, $domain);
				if ($user === '' || strcasecmp($user, $domain) === 0) {
					continue;
				}
				$cand = $base . '/' . $entry . '/Maildir';
				if (self::isMaildir($cand)) {
					$found[$user] = $cand;
				} elseif (self::isMaildir($base . '/' . $entry)) {
					$found[$user] = $base . '/' . $entry;
				}
			}
		}
		if ($found !== array()) {
			return $found;
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($it as $f) {
			if (!$f instanceof SplFileInfo || !$f->isDir() || $f->isLink()) {
				continue;
			}
			$path = $f->getPathname();
			if (!self::isMaildir($path)) {
				continue;
			}
			// .Sent / .Junk are folders inside a Maildir, not separate mailboxes.
			if (str_contains(str_replace('\\', '/', $path), '/Maildir/')) {
				continue;
			}
			$user = '';
			$baseName = $f->getFilename();
			if (strcasecmp($baseName, 'Maildir') === 0) {
				$user = basename(dirname($path));
			} else {
				$user = $baseName;
			}
			$user = self::mailLocalPart($user, $domain);
			if ($user === '' || strcasecmp($user, $domain) === 0) {
				continue;
			}
			$found[$user] = $path;
		}

		return $found;
	}

	private static function placeMaildir(string $src, string $dest): void
	{
		$parent = dirname($dest);
		if (!is_dir($parent) && !@mkdir($parent, 0750, true) && !is_dir($parent)) {
			throw new KloxoBackupException('cannot create ' . $parent);
		}
		if (is_dir($dest)) {
			self::removeTree($dest);
		}
		if (@rename($src, $dest)) {
			return;
		}
		self::copyTree($src, $dest);
	}

	private static function isMaildir(string $dir): bool
	{
		return is_dir($dir) && (is_dir($dir . '/cur') || is_dir($dir . '/new'));
	}

	private static function mailUserOk(string $user): bool
	{
		return preg_match('/^[A-Za-z0-9._+-]{1,64}$/', $user) === 1
			&& $user !== '.' && $user !== '..' && $user[0] !== '.';
	}

	/** Local part of a mailbox folder: annonce or annonce@domain. */
	private static function mailLocalPart(string $user, string $domain): string
	{
		$user = strtolower(trim($user));
		if (str_contains($user, '@')) {
			$parts = explode('@', $user, 2);
			if (($parts[1] ?? '') !== '' && strcasecmp($parts[1], $domain) !== 0) {
				return '';
			}
			$user = $parts[0];
		}

		return self::mailUserOk($user) ? $user : '';
	}

	/**
	 * Messages in a Dovecot Maildir, for Spam Training. Newest first.
	 *
	 * @return list<array<string,string>>
	 */
	public static function listMailboxMessages(string $mailbox): array
	{
		$page = self::listMailboxPage($mailbox, 0, 0, '', 'mtime', 'desc');

		return $page['rows'];
	}

	/**
	 * One page of a mailbox. Headers are read only for the returned rows.
	 * $limit of 0 returns every row.
	 *
	 * @return array{total:int,rows:list<array<string,string>>}
	 */
	public static function listMailboxPage(string $mailbox, int $offset, int $limit, string $search = '', string $sortby = 'nname', string $sortdir = 'asc'): array
	{
		$empty = array('total' => 0, 'rows' => array());
		$mailbox = strtolower(trim($mailbox));
		if (preg_match('/^[a-z0-9._%+=-]{1,64}@[a-z0-9.-]{1,253}$/', $mailbox) !== 1 || str_contains($mailbox, '..')) {
			return $empty;
		}
		if ($offset < 0) {
			$offset = 0;
		}
		if ($limit < 0) {
			$limit = 0;
		}
		[$user, $domain] = explode('@', $mailbox, 2);
		$domainDir = self::mailDomainDir($domain);
		$homes = array(
			$domainDir . '/' . $user,
			$domainDir . '/' . $user . '@' . $domain,
		);
		$legacy = rtrim(self::mailRoot(), '/') . '/' . $user;
		if (self::isMaildir($legacy) || self::isMaildir($legacy . '/Maildir')) {
			$homes[] = $legacy;
		}
		$files = array();
		$usedHomes = array();
		foreach ($homes as $home) {
			if (!is_dir($home) || is_link($home)) {
				continue;
			}
			$found = self::collectMailboxFiles($home);
			if ($found === array()) {
				continue;
			}
			$usedHomes[] = $home;
			foreach ($found as $file => $mtime) {
				$files[$file] = $mtime;
			}
		}
		$search = strtolower(trim($search));
		if ($search !== '') {
			foreach (array_keys($files) as $file) {
				$row = self::messageRow((string) $file, $usedHomes);
				$hay = strtolower(($row['subject'] ?? '') . "\n" . ($row['from'] ?? '') . "\n"
					. ($row['location'] ?? '') . "\n" . ($row['nname'] ?? '') . "\n" . basename((string) $file));
				if (!str_contains($hay, $search)) {
					unset($files[$file]);
				}
			}
		}
		$sortby = strtolower(trim($sortby));
		if (!in_array($sortby, array('nname', 'location', 'from', 'subject', 'date', 'mtime'), true)) {
			$sortby = 'nname';
		}
		$desc = strtolower(trim($sortdir)) === 'desc';
		// Date and location are known from the path. Reading every header in a
		// multi-gigabyte mailbox is what made the list come back empty.
		$headerSort = ($sortby === 'from' || $sortby === 'subject') && count($files) <= 2000;
		if ($headerSort) {
			$rows = array();
			foreach (array_keys($files) as $file) {
				$rows[] = self::messageRow((string) $file, $usedHomes);
			}
			usort($rows, static function (array $a, array $b) use ($sortby, $desc): int {
				$cmp = strcasecmp((string) ($a[$sortby] ?? ''), (string) ($b[$sortby] ?? ''));

				return $desc ? -$cmp : $cmp;
			});
			$total = count($rows);
			if ($limit > 0) {
				$rows = array_slice($rows, $offset, $limit);
			}

			return array('total' => $total, 'rows' => $rows);
		}
		$ordered = array();
		foreach ($files as $file => $mtime) {
			$file = (string) $file;
			if ($sortby === 'mtime' || $sortby === 'date' || $sortby === 'from' || $sortby === 'subject') {
				$ordered[$file] = (int) $mtime;
			} elseif ($sortby === 'location') {
				$ordered[$file] = strtolower(self::folderLabel($file, $usedHomes));
			} else {
				$ordered[$file] = strtolower(str_replace(array(',', ':'), array('_s_coma_s_', '_s_colon_s_'), $file));
			}
		}
		if ($sortby === 'mtime' || $sortby === 'date' || $sortby === 'from' || $sortby === 'subject') {
			$desc ? arsort($ordered, SORT_NUMERIC) : asort($ordered, SORT_NUMERIC);
		} else {
			$desc ? arsort($ordered, SORT_STRING) : asort($ordered, SORT_STRING);
		}
		$paths = array_keys($ordered);
		$total = count($paths);
		if ($limit > 0) {
			$paths = array_slice($paths, $offset, $limit);
		}
		$rows = self::rowsFromFiles($paths, $usedHomes);

		return array('total' => $total, 'rows' => $rows);
	}

	/** Dovecot names start with the arrival time. Avoid one stat per message. */
	private static function maildirStamp(string $name, string $file): int
	{
		if (preg_match('/^(\d{9,})/', $name, $m) === 1) {
			return (int) $m[1];
		}

		return (int) @filemtime($file);
	}

	/** @return array<string,int> path => mtime */
	private static function collectMailboxFiles(string $root): array
	{
		$files = array();
		self::walkMailbox($root, $files, 0);

		return $files;
	}

	/** @param array<string,int> $files */
	private static function walkMailbox(string $dir, array &$files, int $depth): void
	{
		if ($depth > 12 || $dir === '' || !is_dir($dir) || is_link($dir)) {
			return;
		}
		foreach (array('new', 'cur') as $sub) {
			$box = $dir . '/' . $sub;
			if (!is_dir($box) || is_link($box)) {
				continue;
			}
			foreach ((array) @scandir($box) as $name) {
				if (!is_string($name) || $name === '' || $name === '.' || $name === '..' || $name[0] === '.') {
					continue;
				}
				$file = $box . '/' . $name;
				if (!is_file($file) || is_link($file)) {
					continue;
				}
				$files[$file] = self::maildirStamp($name, $file);
			}
		}
		foreach ((array) @scandir($dir) as $entry) {
			if (!is_string($entry) || $entry === '.' || $entry === '..' || $entry === 'new' || $entry === 'cur' || $entry === 'tmp') {
				continue;
			}
			$child = $dir . '/' . $entry;
			if (!is_dir($child) || is_link($child)) {
				continue;
			}
			self::walkMailbox($child, $files, $depth + 1);
		}
	}

	/**
	 * @param list<string> $paths
	 * @param list<string> $homes
	 * @return list<array<string,string>>
	 */
	private static function rowsFromFiles(array $paths, array $homes): array
	{
		$rows = array();
		foreach ($paths as $file) {
			$rows[] = self::messageRow((string) $file, $homes);
		}

		return $rows;
	}

	/**
	 * @param list<string> $homes
	 * @return array<string,string>
	 */
	private static function messageRow(string $file, array $homes): array
	{
		$row = self::parseMailFile($file);
		$row['location'] = self::folderLabel($file, $homes);

		return $row;
	}

	/** @param list<string> $homes */
	private static function folderLabel(string $file, array $homes): string
	{
		$folder = dirname(dirname($file));
		$home = '';
		foreach ($homes as $cand) {
			$cand = rtrim((string) $cand, '/');
			if ($cand === '') {
				continue;
			}
			if (($folder === $cand || str_starts_with($folder, $cand . '/')) && strlen($cand) > strlen($home)) {
				$home = $cand;
			}
		}
		$rel = $folder;
		if ($home !== '' && $folder === $home) {
			$rel = '';
		} elseif ($home !== '' && str_starts_with($folder, $home . '/')) {
			$rel = substr($folder, strlen($home) + 1);
		}
		$rel = str_replace('\\', '/', $rel);
		if ($rel === '' || strcasecmp($rel, 'Maildir') === 0) {
			return 'INBOX';
		}
		if (str_starts_with($rel, 'Maildir/')) {
			$rel = substr($rel, strlen('Maildir/'));
		}
		if (str_starts_with($rel, '.')) {
			$rel = substr($rel, 1);
		}
		$rel = trim(str_replace('.', '/', $rel), '/');

		return $rel === '' ? 'INBOX' : $rel;
	}

	/**
	 * @param list<array<string,string>> $out
	 */
	private static function parseMaildirMessages(array &$out, string $dir): void
	{
		if (!is_dir($dir)) {
			return;
		}
		foreach ((array) @scandir($dir) as $name) {
			if (!is_string($name) || $name === '.' || $name === '..' || $name[0] === '.') {
				continue;
			}
			$file = $dir . '/' . $name;
			if (!is_file($file) || is_link($file)) {
				continue;
			}
			$out[] = self::parseMailFile($file);
		}
	}

	/** @return array<string,string> */
	private static function parseMailFile(string $file): array
	{
		$ret = array(
			'nname' => str_replace(array(',', ':'), array('_s_coma_s_', '_s_colon_s_'), $file),
			'from' => '',
			'subject' => '[no subject]',
			'date' => '',
			'location' => basename(dirname(dirname($file))),
			'header' => '',
			'body' => '',
		);
		$fp = @fopen($file, 'r');
		if (!is_resource($fp)) {
			return $ret;
		}
		$read = 0;
		$current = '';
		$fields = array();
		while (!feof($fp) && $read < 8192) {
			$line = fgets($fp);
			if ($line === false) {
				break;
			}
			$read += strlen($line);
			if ($line === "\n" || $line === "\r\n") {
				break;
			}
			$ret['header'] .= $line;
			if (($line[0] === ' ' || $line[0] === "\t") && $current !== '') {
				$current .= ' ' . trim($line);
				continue;
			}
			if ($current !== '') {
				$fields[] = $current;
			}
			$current = rtrim($line, "\r\n");
		}
		if ($current !== '') {
			$fields[] = $current;
		}
		fclose($fp);
		foreach ($fields as $field) {
			if (stripos($field, 'From:') === 0) {
				$ret['from'] = self::decodeMailHeader(trim(substr($field, 5)));
			} elseif (stripos($field, 'Subject:') === 0) {
				$ret['subject'] = self::decodeMailHeader(trim(substr($field, 8)));
			} elseif (stripos($field, 'Date:') === 0) {
				$ret['date'] = self::decodeMailHeader(trim(substr($field, 5)));
			}
		}
		if ($ret['subject'] === '') {
			$ret['subject'] = '[no subject]';
		}

		return $ret;
	}

	private static function decodeMailHeader(string $value): string
	{
		$value = trim($value);
		if ($value === '') {
			return '';
		}
		if (function_exists('iconv_mime_decode')) {
			$got = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
			if (is_string($got) && $got !== '') {
				return $got;
			}
		}

		return $value;
	}

	private static function copyTree(string $src, string $dest): void
	{
		if (!is_dir($src)) {
			throw new KloxoBackupException('maildir source missing');
		}
		if (!is_dir($dest) && !@mkdir($dest, 0750, true) && !is_dir($dest)) {
			throw new KloxoBackupException('cannot create ' . $dest);
		}
		if (self::$runCmd === null) {
			$cp = self::firstExec(array('/bin/cp', '/usr/bin/cp', 'cp'));
			$r = self::run(array($cp !== '' ? $cp : 'cp', '-a', rtrim($src, '/') . '/.', $dest));
			if (($r['code'] ?? 1) === 0) {
				return;
			}
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($it as $f) {
			if (!$f instanceof SplFileInfo || $f->isLink()) {
				continue;
			}
			$rel = substr($f->getPathname(), strlen(rtrim($src, '/')) + 1);
			if ($rel === false || $rel === '' || str_contains($rel, '..')) {
				continue;
			}
			$to = $dest . '/' . $rel;
			if ($f->isDir()) {
				if (!is_dir($to)) {
					@mkdir($to, 0750, true);
				}
				continue;
			}
			$parent = dirname($to);
			if (!is_dir($parent)) {
				@mkdir($parent, 0750, true);
			}
			if (!@copy($f->getPathname(), $to)) {
				throw new KloxoBackupException('cannot copy mail file');
			}
		}
	}

	private static function chownMailDomain(string $domain): void
	{
		$dest = self::mailDomainDir($domain);
		if (!is_dir($dest) || !function_exists('posix_getpwnam') || !@posix_getpwnam('vmail')) {
			return;
		}
		if (self::$runCmd === null) {
			$chown = self::firstExec(array('/bin/chown', '/usr/bin/chown', 'chown'));
			$r = self::run(array($chown !== '' ? $chown : 'chown', '-R', 'vmail:vmail', $dest));
			if (($r['code'] ?? 1) === 0) {
				return;
			}
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dest, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		@chown($dest, 'vmail');
		@chgrp($dest, 'vmail');
		foreach ($it as $f) {
			if (!$f instanceof SplFileInfo || $f->isLink()) {
				continue;
			}
			@chown($f->getPathname(), 'vmail');
			@chgrp($f->getPathname(), 'vmail');
		}
	}

	private static function removeTree(string $dir): void
	{
		if (!is_dir($dir) || is_link($dir) || $dir === '' || $dir === '/') {
			return;
		}
		if (self::$runCmd === null) {
			$rm = self::firstExec(array('/bin/rm', '/usr/bin/rm', 'rm'));
			$r = self::run(array($rm !== '' ? $rm : 'rm', '-rf', '--', $dir));
			clearstatcache(true, $dir);
			if (($r['code'] ?? 1) === 0 && !is_dir($dir)) {
				return;
			}
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($it as $f) {
			if (!$f instanceof SplFileInfo) {
				continue;
			}
			if ($f->isDir() && !$f->isLink()) {
				@rmdir($f->getPathname());
			} else {
				@unlink($f->getPathname());
			}
		}
		@rmdir($dir);
	}

	/**
	 * Import every restored customer database dump found in the extract dir.
	 *
	 * @param object $client restored client object
	 * @return list<string>
	 */
	public static function restoreClientDatabases(string $bdir, $client): array
	{
		$done = array();
		$list = (is_object($client) && isset($client->mysqldb_l) && is_array($client->mysqldb_l))
			? $client->mysqldb_l : array();
		$dbTotal = 0;
		foreach ($list as $dbCount) {
			if (is_object($dbCount)) {
				$dbTotal++;
			}
		}
		$dbDone = 0;
		foreach ($list as $db) {
			if (!is_object($db)) {
				continue;
			}
			$dbDone++;
			if (class_exists('KloxoBackupJob', false)) {
				$dbLabel = isset($db->dbname) && is_string($db->dbname) && $db->dbname !== ''
					? $db->dbname : (isset($db->nname) ? (string) $db->nname : 'database');
				KloxoBackupJob::live('databases', $dbLabel, $dbDone, max(1, $dbTotal));
			}
			if (function_exists('exists_in_db') && isset($db->nname)
				&& !exists_in_db(null, 'mysqldb', (string) $db->nname)
				&& !(isset($db->dbname) && exists_in_db(null, 'mysqldb', (string) $db->dbname))) {
				continue;
			}
			$dbname = '';
			if (isset($db->dbname) && is_string($db->dbname) && $db->dbname !== '') {
				$dbname = $db->dbname;
			} elseif (isset($db->nname)) {
				$dbname = (string) $db->nname;
			}
			if (str_contains($dbname, '___')) {
				$dbname = substr($dbname, strrpos($dbname, '___') + 3);
			}
			if (!self::dbIdent($dbname)) {
				self::$restoreDataErrors[] = 'invalid database name ' . $dbname;
				continue;
			}
			$nname = isset($db->nname) ? (string) $db->nname : $dbname;
			$user = isset($db->username) ? (string) $db->username : $dbname;
			$pass = isset($db->dbpassword) ? (string) $db->dbpassword : '';
			$pass = self::normalizeDbPassword($pass);
			if (!empty(self::$dbImported[strtolower($dbname)])) {
				try {
					self::ensureDatabaseUser($dbname, $user, $pass);
					$done[] = $dbname;
				} catch (Throwable $e) {
					self::$restoreDataErrors[] = $dbname . ': ' . $e->getMessage();
				}
				continue;
			}
			$dump = self::locateDatabaseDump($bdir, $dbname, $nname);
			if ($dump === '') {
				self::$restoreDataErrors[] = 'no SQL dump in the backup for database ' . $dbname;
				continue;
			}
			try {
				self::ensureDatabaseUser($dbname, $user, $pass);
				$cred = self::mysqlLoginForDump('', '', $user, $pass);
				$sql = self::extractDatabaseDump($dump, $dbname);
				if ($sql === '') {
					continue;
				}
				self::restoreMysql($dbname, (string) $cred['user'], (string) $cred['pass'], $sql, (string) ($cred['host'] ?? '127.0.0.1'));
				// Dump import runs as kloxo_pma. Re-apply the customer login
				// afterwards so phpMyAdmin is not left with 1045.
				self::ensureDatabaseUser($dbname, $user, $pass);
				$tables = self::schemaTableCount($dbname);
				if ($tables === 0) {
					self::$restoreDataErrors[] = 'database ' . $dbname . ' imported with no tables';
					continue;
				}
				self::$dbImported[strtolower($dbname)] = true;
				$done[] = $dbname;
			} catch (Throwable $e) {
				self::$restoreDataErrors[] = $dbname . ': ' . $e->getMessage();
			}
		}

		return $done;
	}

	/** @var list<string> */
	public static array $restoreDataErrors = array();

	/** Domains whose mail archive was already placed in this restore. */
	public static array $mailPlaced = array();

	/** Databases already imported during the object restore loop. */
	public static array $dbImported = array();

	public static function resetMailRestoreState(): void
	{
		self::$mailPlaced = array();
		self::$dbImported = array();
	}

	public static function markDatabaseImported(string $dbname): void
	{
		$dbname = strtolower(trim($dbname));
		if ($dbname !== '') {
			self::$dbImported[$dbname] = true;
		}
	}

	/**
	 * Live table count. SHOW TABLES, not information_schema, and a short timeout
	 * so the databases list cannot hang the panel.
	 */
	public static function schemaTableCount(string $dbname): int
	{
		if (!self::dbIdent($dbname) || !extension_loaded('pdo_mysql')) {
			return -1;
		}
		try {
			$cred = self::mysqlLoginForDump();
			$opts = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3);
			if (defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')) {
				$opts[PDO::MYSQL_ATTR_CONNECT_TIMEOUT] = 3;
			}
			$host = (string) ($cred['host'] ?? '127.0.0.1');
			$pdo = new PDO(
				'mysql:host=' . $host . ';port=3306;charset=utf8mb4',
				(string) $cred['user'],
				(string) $cred['pass'],
				$opts
			);
			$pdo->exec('SET SESSION max_statement_time=3');
			$st = $pdo->query('SHOW TABLES FROM `' . str_replace('`', '', $dbname) . '`');
			if ($st === false) {
				return -1;
			}
			$n = 0;
			while ($st->fetch(PDO::FETCH_NUM)) {
				$n++;
			}

			return $n;
		} catch (Throwable $e) {
			return -1;
		}
	}

	public static function locateDatabaseDump(string $bdir, string $dbname, string $nname = ''): string
	{
		$names = array($dbname);
		if ($nname !== '' && $nname !== $dbname) {
			$names[] = $nname;
		}
		foreach ($names as $name) {
			$safe = preg_quote($name, '/');
			$hit = self::findExtractedFile($bdir, '/^' . $safe . '-mysqldb-.*\.(tgz|tar|zip)$/i');
			if ($hit !== '') {
				return $hit;
			}
			$hit = self::findExtractedFile($bdir, '/^mysql-' . $safe . '\.dump$/i');
			if ($hit !== '') {
				return $hit;
			}
			$hit = self::findExtractedFile($bdir, '/^' . $safe . '\.sql$/i');
			if ($hit !== '') {
				return $hit;
			}
		}

		return '';
	}

	/** Undo legacy quote mangling and trim a restored dbpassword. */
	public static function normalizeDbPassword(string $pass): string
	{
		$pass = trim($pass);
		if (!function_exists('kloxo_pma_normalize_db_password')) {
			$pma = dirname(__FILE__) . '/kloxo_pma.php';
			if (is_file($pma)) {
				include_once $pma;
			}
		}
		if (function_exists('kloxo_pma_normalize_db_password')) {
			return kloxo_pma_normalize_db_password($pass);
		}
		if ($pass !== '' && str_contains($pass, "\\'")) {
			return str_replace("\\'", "'", $pass);
		}

		return $pass;
	}

	/** Recreate the MariaDB schema user so the restored site can connect. */
	public static function ensureDatabaseUser(string $dbname, string $user, string $pass): void
	{
		$pass = self::normalizeDbPassword($pass);
		if ($user === '' || $pass === '') {
			throw new KloxoBackupException('database user or password missing for ' . $dbname);
		}
		if (strlen($pass) > 128) {
			throw new KloxoBackupException('database password too long for ' . $dbname);
		}
		$mdbFile = dirname(__FILE__) . '/kloxo_mariadb.php';
		if (!class_exists('KloxoMariadb', false) && is_file($mdbFile)) {
			include_once $mdbFile;
		}
		if (!class_exists('KloxoMariadb', false)) {
			throw new KloxoBackupException('MariaDB helper missing for ' . $dbname);
		}
		if (!KloxoMariadb::ident($dbname) || !KloxoMariadb::userIdent($user)) {
			throw new KloxoBackupException('invalid database user for ' . $dbname);
		}
		try {
			KloxoMariadb::connectAdmin()->createDatabase($dbname, $user, $pass);
		} catch (Throwable $e) {
			throw new KloxoBackupException('could not create database user for ' . $dbname . ': ' . $e->getMessage());
		}
	}

	/**
	 * Extract the SQL dump. Empty string means the backup recorded a skipped schema.
	 */
	public static function extractDatabaseDump(string $archive, string $dbname): string
	{
		if (!is_file($archive)) {
			throw new KloxoBackupException('database dump missing');
		}
		$low = strtolower($archive);
		if (str_ends_with($low, '.sql') || str_ends_with($low, '.dump')) {
			return $archive;
		}
		$vd = sys_get_temp_dir() . '/kloxo-dbdump-' . getmypid() . '-' . preg_replace('/[^a-z0-9_]/', '', strtolower($dbname));
		if (is_dir($vd)) {
			self::removeTree($vd);
		}
		@mkdir($vd, 0700, true);
		self::extractArchive($archive, $vd);
		foreach (array('mysql-' . $dbname . '.dump', $dbname . '.sql', $dbname . '.dump') as $want) {
			$hit = self::findExtractedFile($vd, '/^' . preg_quote($want, '/') . '$/i');
			if ($hit !== '') {
				return $hit;
			}
		}
		$hit = self::findExtractedFile($vd, '/\.(sql|dump)$/i');
		if ($hit !== '') {
			return $hit;
		}
		$skip = self::findExtractedFile($vd, '/\.skipped\.txt$/i');
		if ($skip !== '') {
			return '';
		}
		throw new KloxoBackupException('no .sql dump inside archive for ' . $dbname);
	}

	/**
	 * Unpack mail for every restored domain on the client.
	 *
	 * @param object $client
	 * @return list<string>
	 */
	public static function restoreClientMail(string $bdir, $client, string $id): array
	{
		$done = array();
		$domains = (is_object($client) && isset($client->domain_l) && is_array($client->domain_l))
			? $client->domain_l : array();
		$mailTotal = 0;
		foreach ($domains as $domCount) {
			if (is_object($domCount) && isset($domCount->nname)) {
				$mailTotal++;
			}
		}
		$mailDone = 0;
		foreach ($domains as $dom) {
			if (!is_object($dom) || !isset($dom->nname)) {
				continue;
			}
			$mailDone++;
			if (class_exists('KloxoBackupJob', false)) {
				KloxoBackupJob::live('mail', (string) $dom->nname, $mailDone, max(1, $mailTotal));
			}
			$domain = strtolower((string) $dom->nname);
			if ($domain === '' || !self::isDomainName($domain)) {
				continue;
			}
			if (function_exists('exists_in_db') && !exists_in_db(null, 'domain', (string) $dom->nname)) {
				continue;
			}
			if (!empty(self::$mailPlaced[$domain])) {
				$done[] = $domain;
				continue;
			}
			try {
				if (self::unpackMailDomain($domain, $bdir, $id)) {
					$done[] = $domain;
					continue;
				}
			} catch (Throwable $e) {
				self::$restoreDataErrors[] = $domain . ': ' . $e->getMessage();
				continue;
			}
			$hasAccounts = isset($dom->mmail_o) && is_object($dom->mmail_o)
				&& isset($dom->mmail_o->mailaccount_l) && is_array($dom->mmail_o->mailaccount_l)
				&& $dom->mmail_o->mailaccount_l !== array();
			if ($hasAccounts && !self::domainHasMaildir($domain)) {
				self::$restoreDataErrors[] = 'no mail archive in the backup for ' . $domain;
			}
		}

		return $done;
	}

	/** Tests replace live hostname / IPs / PHP / Switch Program. */
	public static ?array $snapshotOverride = null;

	public const ENV_FILE = 'kloxo.env.json';

	/**
	 * What this machine looks like. Extra keys (scope, domains, php_selected)
	 * are filled by Backup Now from the object tree.
	 *
	 * @param array<string,mixed> $extra
	 * @return array<string,mixed>
	 */
	public static function environmentSnapshot(array $extra = array()): array
	{
		$base = self::$snapshotOverride !== null ? self::$snapshotOverride : array(
			'version' => 1,
			'created' => time(),
			'hostname' => self::hostName(),
			'ips' => self::publicIps(),
			'php' => self::phpSeries(),
			'switch' => self::switchProgram(),
			'scope' => 'client',
			'name' => '',
			'domains' => array(),
			'php_selected' => array(),
		);
		foreach ($extra as $k => $v) {
			$base[$k] = $v;
		}
		if (!isset($base['version'])) {
			$base['version'] = 1;
		}

		return $base;
	}

	public static function hostName(): string
	{
		if (is_array(self::$snapshotOverride) && isset(self::$snapshotOverride['hostname'])
			&& is_string(self::$snapshotOverride['hostname'])) {
			return self::$snapshotOverride['hostname'];
		}
		$h = function_exists('gethostname') ? (string) gethostname() : '';

		return self::safeName($h !== '' ? $h : 'localhost');
	}

	/**
	 * @return list<string>
	 */
	public static function publicIps(): array
	{
		if (is_array(self::$snapshotOverride) && isset(self::$snapshotOverride['ips'])
			&& is_array(self::$snapshotOverride['ips'])) {
			$out = array();
			foreach (self::$snapshotOverride['ips'] as $ip) {
				if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
					$out[] = $ip;
				}
			}

			return array_values(array_unique($out));
		}
		$bin = self::firstExec(array('/sbin/ip', '/usr/sbin/ip', '/bin/ip', 'ip'));
		$r = self::run(array($bin !== '' ? $bin : 'ip', '-4', '-o', 'addr', 'show'), null, null, true);
		$out = array();
		if (preg_match_all('/\binet\s+(\d{1,3}(?:\.\d{1,3}){3})/', (string) ($r['out'] ?? ''), $m) > 0) {
			foreach ((array) ($m[1] ?? array()) as $ip) {
				if ($ip !== '127.0.0.1' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
					$out[] = $ip;
				}
			}
		}

		return array_values(array_unique($out));
	}

	/**
	 * @return list<string>
	 */
	public static function phpSeries(): array
	{
		if (is_array(self::$snapshotOverride) && isset(self::$snapshotOverride['php'])
			&& is_array(self::$snapshotOverride['php'])) {
			$out = array();
			foreach (self::$snapshotOverride['php'] as $s) {
				if (is_string($s) && preg_match('/^\d+\.\d+$/', $s) === 1) {
					$out[] = $s;
				}
			}

			return $out;
		}
		$base = self::p('/etc/php');
		if (!is_dir($base)) {
			return array();
		}
		$out = array();
		foreach ((array) @scandir($base) as $e) {
			if (!is_string($e) || preg_match('/^\d+\.\d+$/', $e) !== 1) {
				continue;
			}
			if (is_dir($base . '/' . $e . '/fpm') || is_dir($base . '/' . $e . '/cli')) {
				$out[] = $e;
			}
		}
		sort($out);

		return $out;
	}

	/**
	 * @return array<string,string>
	 */
	public static function switchProgram(): array
	{
		if (is_array(self::$snapshotOverride) && isset(self::$snapshotOverride['switch'])
			&& is_array(self::$snapshotOverride['switch'])) {
			$out = array();
			foreach (self::$snapshotOverride['switch'] as $k => $v) {
				if (is_string($k) && is_string($v) && self::token($k) !== '' && self::token($v) !== '') {
					$out[$k] = $v;
				}
			}

			return $out;
		}
		$file = self::programRoot() . '/etc/slavedb/driver';
		if (!is_file($file)) {
			return array();
		}
		$raw = @file_get_contents($file);
		if (!is_string($raw) || $raw === '') {
			return array();
		}
		// Fail closed without gadget helper (security U6, Z1).
		if (function_exists('kloxo_unserialize_deny_gadgets')) {
			$rmt = kloxo_unserialize_deny_gadgets($raw, array('allowed_classes' => array('Remote', 'stdClass')));
		} else {
			$rmt = false;
		}
		$data = (is_object($rmt) && isset($rmt->data) && is_array($rmt->data)) ? $rmt->data : array();
		$want = array('web', 'dns', 'smtp', 'pop3', 'spam', 'webcache');
		$out = array();
		foreach ($want as $k) {
			if (isset($data[$k]) && is_string($data[$k]) && $data[$k] !== '') {
				$out[$k] = self::token($data[$k]) !== '' ? $data[$k] : '';
			}
		}

		return array_filter($out, static function ($v) {
			return $v !== '';
		});
	}

	/**
	 * @param array<string,mixed> $env
	 */
	public static function writeEnvironment(string $dir, array $env): string
	{
		if ($dir === '' || str_contains($dir, "\0") || !is_dir($dir)) {
			throw new KloxoBackupException('invalid environment directory');
		}
		$path = rtrim($dir, '/') . '/' . self::ENV_FILE;
		$json = json_encode($env, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
		if (!is_string($json) || $json === '') {
			throw new KloxoBackupException('could not write backup environment');
		}
		if (@file_put_contents($path, $json . "\n") === false) {
			throw new KloxoBackupException('could not write backup environment');
		}

		return $path;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function readEnvironment(string $dir): array
	{
		$path = rtrim($dir, '/') . '/' . self::ENV_FILE;
		if (!is_file($path)) {
			return array();
		}
		$raw = (string) file_get_contents($path);
		$env = json_decode($raw, true);
		if (!is_array($env)) {
			return array();
		}

		return $env;
	}

	/**
	 * Copy DKIM keys, Let's Encrypt live files, and (admin) the mail MariaDB
	 * into $dir/extras so they ride in the same archive.
	 *
	 * @param array<string,mixed> $env
	 * @return list<string>
	 */
	public static function packExtras(string $dir, array $env): array
	{
		$packed = array();
		$domains = self::envDomains($env);
		$ex = rtrim($dir, '/') . '/extras';
		foreach ($domains as $d) {
			foreach (self::dkimKeyFiles($d) as $src) {
				$rel = 'extras/dkim/' . basename($src);
				self::copyFile($src, rtrim($dir, '/') . '/' . $rel);
				$packed[] = $rel;
			}
			$live = self::p('/etc/letsencrypt/live/' . $d);
			if (is_dir($live)) {
				foreach (array('privkey.pem', 'fullchain.pem', 'cert.pem', 'chain.pem') as $pem) {
					$src = $live . '/' . $pem;
					if (!is_file($src) && !is_link($src)) {
						continue;
					}
					$rel = 'extras/letsencrypt/live/' . $d . '/' . $pem;
					self::copyFile($src, rtrim($dir, '/') . '/' . $rel);
					$packed[] = $rel;
				}
			}
		}
		if (($env['scope'] ?? '') === 'admin') {
			$ini = self::p('/etc/kloxo/mail.ini');
			if (is_file($ini)) {
				$rel = 'extras/mail.ini';
				self::copyFile($ini, rtrim($dir, '/') . '/' . $rel);
				$packed[] = $rel;
			}
			$sql = self::dumpMailDatabase($ex);
			if ($sql !== '') {
				$packed[] = 'extras/' . basename($sql);
			}
		}

		return $packed;
	}

	/**
	 * @return list<string> restored relative paths
	 */
	public static function unpackExtras(string $dir): array
	{
		$ex = rtrim($dir, '/') . '/extras';
		if (!is_dir($ex)) {
			return array();
		}
		$done = array();
		$iniSrc = $ex . '/mail.ini';
		$iniDst = self::p('/etc/kloxo/mail.ini');
		if (is_file($iniSrc) && !is_file($iniDst)) {
			$iniDir = dirname($iniDst);
			if (!is_dir($iniDir)) {
				@mkdir($iniDir, 0750, true);
			}
			self::copyFile($iniSrc, $iniDst);
			@chmod($iniDst, 0600);
			$done[] = 'mail.ini';
		}
		$dkimSrc = $ex . '/dkim';
		if (is_dir($dkimSrc)) {
			$dest = self::p('/var/lib/rspamd/dkim');
			if (!is_dir($dest)) {
				@mkdir($dest, 0750, true);
			}
			foreach ((array) @scandir($dkimSrc) as $f) {
				if (!is_string($f) || $f === '.' || $f === '..' || str_contains($f, '..')) {
					continue;
				}
				if (preg_match('/^[A-Za-z0-9.-]+\.key$/', $f) !== 1) {
					continue;
				}
				$src = $dkimSrc . '/' . $f;
				if (!is_file($src)) {
					continue;
				}
				self::copyFile($src, $dest . '/' . $f);
				@chmod($dest . '/' . $f, 0640);
				$done[] = 'dkim/' . $f;
			}
		}
		$leSrc = $ex . '/letsencrypt/live';
		if (is_dir($leSrc)) {
			foreach ((array) @scandir($leSrc) as $d) {
				if (!is_string($d) || !self::isDomainName($d)) {
					continue;
				}
				$from = $leSrc . '/' . $d;
				if (!is_dir($from)) {
					continue;
				}
				$to = self::p('/etc/letsencrypt/live/' . $d);
				if (!is_dir($to)) {
					@mkdir($to, 0750, true);
				}
				foreach (array('privkey.pem', 'fullchain.pem', 'cert.pem', 'chain.pem') as $pem) {
					$src = $from . '/' . $pem;
					if (!is_file($src)) {
						continue;
					}
					self::copyFile($src, $to . '/' . $pem);
					@chmod($to . '/' . $pem, $pem === 'privkey.pem' ? 0640 : 0644);
					$done[] = 'letsencrypt/live/' . $d . '/' . $pem;
				}
			}
		}
		$sql = $ex . '/kloxo_mail.sql';
		if (is_file($sql)) {
			try {
				self::restoreMailDatabase($sql);
				$done[] = 'kloxo_mail.sql';
			} catch (Throwable $e) {
				$done[] = 'kloxo_mail.sql:failed:' . $e->getMessage();
			}
		}

		return $done;
	}

	/**
	 * Rebuild site/DNS/mail config after objects and files are in place.
	 *
	 * @param array<string,mixed> $src
	 * @return array{applied:list<string>,failed:list<string>,rewrote_ip:?array{old:string,new:string}}
	 */
	public static function applyAfterRestore(array $src): array
	{
		$applied = array();
		$failed = array();
		$rewrote = null;
		$dst = self::environmentSnapshot();
		$oldIps = self::stringList($src['ips'] ?? array());
		$newIps = self::stringList($dst['ips'] ?? array());
		$old = $oldIps[0] ?? '';
		$new = $newIps[0] ?? '';
		if ($old !== '' && $new !== '' && $old !== $new) {
			$argv = array(
				self::phpBinary(),
				self::programRoot() . '/bin/misc/fixdnschangeip.php',
				'--oldip=' . $old,
				'--newip=' . $new,
			);
			$r = self::run($argv);
			if (($r['code'] ?? 1) === 0) {
				$applied[] = 'fixdnschangeip ' . $old . ' -> ' . $new;
				$rewrote = array('old' => $old, 'new' => $new);
			} else {
				$failed[] = 'fixdnschangeip: ' . self::shortErr($r['out'] ?? '');
			}
		}
		foreach (array(
			'fixweb' => self::programRoot() . '/bin/fix/fixweb.php',
			'fixdns' => self::programRoot() . '/bin/fix/fixdns.php',
			'kloxo-mail apply' => self::programRoot() . '/bin/mail/kloxo-mail',
		) as $label => $script) {
			$argv = array(self::phpBinary(), $script);
			if ($label === 'kloxo-mail apply') {
				$ini = self::p('/etc/kloxo/mail.ini');
				if (!is_file($ini)) {
					$host = self::mailFqdn($src);
					if ($host === '') {
						$failed[] = 'kloxo-mail: /etc/kloxo/mail.ini is missing. As root run: '
							. 'php /opt/kloxo/bin/mail/kloxo-mail init --hostname=mail.example.com'
							. ' && php /opt/kloxo/bin/mail/kloxo-mail apply';
						continue;
					}
					$init = array(self::phpBinary(), $script, 'init', '--hostname=' . $host);
					$ir = self::run($init);
					if (($ir['code'] ?? 1) !== 0) {
						$failed[] = 'kloxo-mail init: ' . self::shortErr($ir['out'] ?? '');
						continue;
					}
					$applied[] = 'kloxo-mail init (' . $host . ')';
				}
				$argv[] = 'apply';
			}
			$r = self::run($argv);
			if (($r['code'] ?? 1) === 0) {
				$applied[] = $label;
			} else {
				$failed[] = $label . ': ' . self::shortErr($r['out'] ?? '');
			}
		}

		return array('applied' => $applied, 'failed' => $failed, 'rewrote_ip' => $rewrote);
	}

	/**
	 * FQDN for `kloxo-mail init --hostname=` (ASCII domain with a dot).
	 * environmentSnapshot hostname is run through safeName (dots stripped), so
	 * prefer a live hostname -f / gethostname, then qualify a short name.
	 *
	 * @param array<string,mixed> $src
	 */
	public static function mailFqdn(array $src = array()): string
	{
		$candidates = array();
		foreach (array($src['mail_hostname'] ?? null, $src['hostname'] ?? null) as $h) {
			if (is_string($h) && trim($h) !== '') {
				$candidates[] = strtolower(trim($h));
			}
		}
		if (function_exists('gethostname')) {
			$g = (string) gethostname();
			if ($g !== '') {
				$candidates[] = strtolower(trim($g));
			}
		}
		$r = self::run(array('hostname', '-f'), null, null, true);
		$hf = trim((string) ($r['out'] ?? ''));
		if ($hf !== '' && !str_contains($hf, ' ')) {
			$candidates[] = strtolower($hf);
		}
		foreach ($candidates as $h) {
			if (self::isMailHostname($h)) {
				return $h;
			}
			if ($h !== '' && !str_contains($h, '.') && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $h) === 1) {
				$fq = strtolower($h) . '.localdomain';
				if (self::isMailHostname($fq)) {
					return $fq;
				}
			}
		}

		return '';
	}

	public static function isMailHostname(string $h): bool
	{
		$h = strtolower(trim($h));
		if ($h === '' || strlen($h) > 253 || str_contains($h, '..')) {
			return false;
		}

		return preg_match(
			'/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/',
			$h
		) === 1;
	}

	/**
	 * Steps a person still has to do. Empty when restore on the same kind of
	 * machine finished applying everything the archive can restore.
	 *
	 * @param array<string,mixed> $src
	 * @param array<string,mixed> $dst
	 * @param array{applied?:list<string>,failed?:list<string>,rewrote_ip?:?array{old:string,new:string}} $applied
	 * @return list<string>
	 */
	public static function leftoverManualSteps(array $src, array $dst, array $applied = array()): array
	{
		$steps = array();
		$oldIps = self::stringList($src['ips'] ?? array());
		$newIps = self::stringList($dst['ips'] ?? array());
		$oldHost = (string) ($src['hostname'] ?? '');
		$newHost = (string) ($dst['hostname'] ?? '');
		$moved = ($oldIps !== array() && $newIps !== array() && $oldIps !== $newIps)
			|| ($oldHost !== '' && $newHost !== '' && $oldHost !== $newHost);
		if ($moved) {
			$steps[] = 'At the domain registrar, point nameservers (and any glue A records) at this server.';
			if ($oldHost !== $newHost) {
				$steps[] = 'Set this server hostname to ' . $oldHost . ' (or update PTR / mail hostname) if mail should keep using it.';
			}
			$steps[] = 'Redo UFW, Fail2Ban, panel SSL and the recovery password if you had customised them on the old server.';
		}
		$swSrc = is_array($src['switch'] ?? null) ? $src['switch'] : array();
		$swDst = is_array($dst['switch'] ?? null) ? $dst['switch'] : array();
		foreach (array('web', 'dns', 'smtp', 'pop3') as $k) {
			$a = (string) ($swSrc[$k] ?? '');
			$b = (string) ($swDst[$k] ?? '');
			if ($a !== '' && $b !== '' && $a !== $b) {
				$steps[] = 'Switch Program ' . $k . ' is ' . $b . ' here (backup had ' . $a . '). Set it to match in Switch Program.';
			}
		}
		$have = self::stringList($dst['php'] ?? array());
		$sel = is_array($src['php_selected'] ?? null) ? $src['php_selected'] : array();
		$missing = array();
		foreach ($sel as $series) {
			$s = self::phpIdSeries((string) $series);
			if ($s !== '' && $have !== array() && !in_array($s, $have, true)) {
				$missing[$s] = $s;
			}
		}
		if ($missing !== array()) {
			$steps[] = 'Install PHP ' . implode(', ', array_values($missing))
				. ' on Webserver Configure (Multiple PHP Install), then re-apply PHP Selected.';
		}
		foreach ((array) ($applied['failed'] ?? array()) as $f) {
			if (is_string($f) && $f !== '') {
				$steps[] = 'Apply did not finish: ' . $f;
			}
		}

		return array_values(array_unique($steps));
	}

	public static function formatLeftover(array $steps): string
	{
		if ($steps === array()) {
			return '';
		}
		$n = 1;
		$lines = array();
		foreach ($steps as $s) {
			$lines[] = $n . '. ' . $s;
			$n++;
		}

		return implode("\n", $lines);
	}

	public static function preBackupNotes(?array $env = null): string
	{
		$env = $env ?? self::environmentSnapshot();
		$host = (string) ($env['hostname'] ?? '');
		$ips = implode(', ', self::stringList($env['ips'] ?? array()));
		$php = implode(', ', self::stringList($env['php'] ?? array()));
		$sw = is_array($env['switch'] ?? null) ? $env['switch'] : array();
		$prog = array();
		foreach (array('web', 'dns', 'smtp', 'pop3') as $k) {
			if (isset($sw[$k]) && is_string($sw[$k]) && $sw[$k] !== '') {
				$prog[] = $k . '=' . $sw[$k];
			}
		}

		return 'Backup saves this account (admin: everyone under you): panel records, website files, '
			. 'mail folders, customer databases, DKIM keys, Let\'s Encrypt files, and the mail database (admin). '
			. 'It is not a copy of the whole server. The other machine must already have Kloxo CP. '
			. 'This server: hostname ' . ($host !== '' ? $host : '(unknown)')
			. ($ips !== '' ? '; IP ' . $ips : '')
			. ($prog !== array() ? '; Switch Program ' . implode(', ', $prog) : '')
			. ($php !== '' ? '; PHP ' . $php : '')
			. '. Match Switch Program and PHP versions on the destination before you restore there. '
			. 'You will still point DNS at the registrar if the IP changes, and redo firewall/panel SSL if those were custom.';
	}

	public static function postRestoreNotes(array $leftover): string
	{
		if ($leftover === array()) {
			return 'Restore puts records, files, mail, databases, DKIM and certificates back, then rebuilds web, DNS and mail. '
				. 'If this is the same server (same IP and programs), you are done. '
				. 'If you moved machines, Last Restore Status lists anything still left for you.';
		}

		return 'Restore will apply web, DNS, mail, DKIM, certificates and DNS IPs automatically. '
			. 'You may still need to: ' . implode(' ', $leftover);
	}

	/**
	 * @param array<string,mixed> $env
	 * @return list<string>
	 */
	private static function envDomains(array $env): array
	{
		$out = array();
		foreach ((array) ($env['domains'] ?? array()) as $d) {
			if (is_string($d) && self::isDomainName($d)) {
				$out[] = strtolower($d);
			}
		}

		return array_values(array_unique($out));
	}

	private static function isDomainName(string $d): bool
	{
		$d = strtolower($d);

		return $d !== '' && $d !== '.' && $d !== '..'
			&& preg_match('/^[A-Za-z0-9.-]+$/', $d) === 1
			&& !str_contains($d, '..');
	}

	/**
	 * @return list<string>
	 */
	private static function dkimKeyFiles(string $domain): array
	{
		$dir = self::p('/var/lib/rspamd/dkim');
		if (!is_dir($dir) || !self::isDomainName($domain)) {
			return array();
		}
		$out = array();
		foreach ((array) @scandir($dir) as $f) {
			if (!is_string($f) || !str_starts_with($f, $domain . '.') || !str_ends_with($f, '.key')) {
				continue;
			}
			if (preg_match('/^[A-Za-z0-9.-]+\.key$/', $f) !== 1) {
				continue;
			}
			$p = $dir . '/' . $f;
			if (is_file($p)) {
				$out[] = $p;
			}
		}

		return $out;
	}

	private static function copyFile(string $src, string $dst): void
	{
		$dir = dirname($dst);
		if ($dir !== '' && $dir !== '.' && !is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
			throw new KloxoBackupException('could not copy ' . basename($src));
		}
		$ok = @copy($src, $dst);
		if (!$ok && is_link($src)) {
			$ok = @copy((string) readlink($src), $dst) || @copy($src, $dst);
			if (!$ok) {
				$real = @realpath($src);
				$ok = is_string($real) && $real !== '' && @copy($real, $dst);
			}
		}
		if (!$ok) {
			throw new KloxoBackupException('could not copy ' . basename($src));
		}
	}

	private static function dumpMailDatabase(string $exDir): string
	{
		$ini = self::mailIni();
		$name = (string) ($ini['db_name'] ?? '');
		$user = (string) ($ini['db_rw_user'] ?? '');
		$pass = (string) ($ini['db_rw_pass'] ?? '');
		if ($name === '' || $user === '' || !self::dbIdent($name)) {
			return '';
		}
		if (!is_dir($exDir)) {
			@mkdir($exDir, 0700, true);
		}
		$out = rtrim($exDir, '/') . '/kloxo_mail.sql';
		try {
			self::dumpMysql($name, $user, $pass, $out);
		} catch (Throwable $e) {
			if (is_file($out)) {
				@unlink($out);
			}

			return '';
		}

		return is_file($out) ? $out : '';
	}

	private static function restoreMailDatabase(string $sql): void
	{
		$ini = self::mailIni();
		$name = (string) ($ini['db_name'] ?? 'kloxo_mail');
		$user = (string) ($ini['db_rw_user'] ?? '');
		$pass = (string) ($ini['db_rw_pass'] ?? '');
		if ($user === '' || !self::dbIdent($name)) {
			throw new KloxoBackupException('mail database is not configured on this server');
		}
		self::restoreMysql($name, $user, $pass, $sql);
	}

	/**
	 * @return array<string,string>
	 */
	public static function mailIni(?string $path = null): array
	{
		$file = $path !== null && $path !== '' ? $path : self::p('/etc/kloxo/mail.ini');
		if (!is_file($file)) {
			return array();
		}
		$out = array();
		foreach (file($file, FILE_IGNORE_NEW_LINES) ?: array() as $line) {
			$line = trim((string) $line);
			if ($line === '' || $line[0] === '#' || $line[0] === ';' || !str_contains($line, '=')) {
				continue;
			}
			[$k, $val] = array_map('trim', explode('=', $line, 2));
			if ($k === '') {
				continue;
			}
			if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
				$decoded = json_decode($val);
				$val = is_string($decoded) ? $decoded : trim($val, "\"'");
			}
			$out[$k] = (string) $val;
		}

		return $out;
	}

	/**
	 * @param mixed $v
	 * @return list<string>
	 */
	private static function stringList($v): array
	{
		$out = array();
		foreach ((array) $v as $s) {
			if (is_string($s) && $s !== '') {
				$out[] = $s;
			}
		}

		return array_values(array_unique($out));
	}

	private static function phpIdSeries(string $id): string
	{
		$id = strtolower(trim($id));
		if (preg_match('/(\d+\.\d+)/', $id, $m) === 1) {
			return $m[1];
		}

		return '';
	}

	private static function shortErr(string $s): string
	{
		$s = trim(preg_replace('/\s+/', ' ', $s) ?? $s);

		return substr($s, 0, 180);
	}

	/**
	 * True when an archive member path cannot escape $dest (no .., absolute,
	 * drive letter, NUL, or option-like names).
	 */
	public static function archiveMemberIsSafe(string $member): bool
	{
		if (str_contains($member, "\0")) {
			return false;
		}
		$m = str_replace('\\', '/', $member);
		$m = preg_replace('#^(?:\./)+#', '', $m) ?? $m;
		if ($m === '' || $m === '.' || $m === '..') {
			return false;
		}
		if ($m[0] === '/' || $m[0] === '-') {
			return false;
		}
		if (preg_match('#^[A-Za-z]:/#', $m) === 1) {
			return false;
		}
		foreach (explode('/', $m) as $part) {
			if ($part === '' && $m[0] === '/') {
				return false;
			}
			if ($part === '..') {
				return false;
			}
		}

		return true;
	}

	/**
	 * Restore metadata: PHP-serialized Remote/lxclass graph from kloxo.file.
	 * Rejects namespaced classes, Phar/C custom serializers, and internals.
	 *
	 * @return mixed
	 */
	public static function unserializeMetadata(string $raw)
	{
		if ($raw === '') {
			throw new KloxoBackupException('backup file corrupted');
		}
		$found = self::serializedClasses($raw);
		$allow = array();
		foreach ($found as $c) {
			if (($c['kind'] ?? '') !== 'O') {
				throw new KloxoBackupException('backup file corrupted');
			}
			$name = (string) ($c['name'] ?? '');
			if (!self::isAllowedBackupClass($name)) {
				throw new KloxoBackupException('backup file corrupted');
			}
			$allow[] = $name;
		}
		$opts = array('allowed_classes' => $allow === array() ? false : array_values(array_unique($allow)));
		$rem = @unserialize($raw, $opts);
		if ($rem === false && $raw !== serialize(false)) {
			throw new KloxoBackupException('backup file corrupted');
		}

		return $rem;
	}

	/**
	 * Relative path of a Restore From File picker value under __backup
	 * (fileselect returns `/file.tgz` or `/dir/file.tgz`). Rejects traversal;
	 * keeps spaces that the old slash/space strip removed.
	 */
	public static function normalizeBackupPick(string $pick): string
	{
		$pick = str_replace(array("\0", ";"), '', $pick);
		$pick = str_replace('\\', '/', $pick);
		$pick = trim($pick);
		$pick = preg_replace('#/+#', '/', $pick) ?? $pick;
		$pick = trim($pick, '/');
		if ($pick === '') {
			throw new KloxoBackupException('invalid backup file name');
		}
		foreach (explode('/', $pick) as $part) {
			if ($part === '' || $part === '.' || $part === '..'
				|| str_contains($part, "\0") || ($part[0] ?? '') === '-') {
				throw new KloxoBackupException('invalid backup file name');
			}
		}

		return $pick;
	}

	/**
	 * Extract a .tgz/.tar/.zip archive into $dest.
	 *
	 * Full extract (empty $members): one tar/unzip pass — never loads every
	 * member name into PHP or argv (multi-GB Kloxo-MR restores hit ARG_MAX
	 * and hung on `tar -tv` of the whole archive). Symlinks and unsafe paths
	 * are scrubbed after extract; traversal members make GNU tar fail.
	 *
	 * Named extract: tries the given names first, then streams a member list
	 * and extracts basename matches via `tar -T` (still no huge argv).
	 *
	 * @param list<string> $members
	 */
	public static function extractArchive(string $archive, string $dest, array $members = array()): void
	{
		if (!is_file($archive) || $dest === '' || str_contains($dest, "\0")) {
			throw new KloxoBackupException('invalid archive or destination');
		}
		if (!is_readable($archive)) {
			throw new KloxoBackupException('archive not readable: ' . basename($archive));
		}
		$size = @filesize($archive);
		if ($size === false || $size < 24) {
			throw new KloxoBackupException('archive empty or truncated: ' . basename($archive));
		}
		if (!is_dir($dest)) {
			@mkdir($dest, 0700, true);
		}
		if (!is_dir($dest)) {
			throw new KloxoBackupException('invalid archive or destination');
		}
		$type = self::archiveType($archive);
		if ($members === array()) {
			if ($type === 'zip') {
				self::extractZipAllSafe($archive, $dest);
			} else {
				self::extractTarAllSafe($archive, $dest, $type === 'tgz');
			}

			return;
		}
		$want = array();
		foreach ($members as $m) {
			$m = str_replace(array(';', "\n", "\r", "\0"), '', (string) $m);
			$m = ltrim(preg_replace('#^(?:\./)+#', '', $m) ?? $m, '/');
			if ($m === '' || str_contains($m, '*') || !self::archiveMemberIsSafe($m)) {
				throw new KloxoBackupException('archive contains an unsafe path');
			}
			$want[] = $m;
		}
		if ($type === 'zip') {
			self::extractZipNamed($archive, $dest, $want);

			return;
		}
		self::extractTarNamed($archive, $dest, $want, $type === 'tgz');
	}

	/**
	 * @param list<string> $want
	 */
	private static function extractTarNamed(string $archive, string $dest, array $want, bool $gzip): void
	{
		$tar = self::firstExec(array('/usr/bin/tar', '/bin/tar', 'tar'));
		$bin = $tar !== '' ? $tar : 'tar';
		$argv = array($bin, '-x', '-C', $dest, '-f', $archive);
		foreach (array_reverse(self::tarGzipFlags($gzip)) as $flag) {
			array_splice($argv, 1, 0, $flag);
		}
		$argv[] = '--';
		foreach ($want as $m) {
			$argv[] = $m;
		}
		$r = self::run($argv);
		$found = self::wantedMembersPresent($dest, $want);
		if ($found) {
			self::scrubExtractTree($dest);

			return;
		}
		// Nested metadata (tmp/.../kloxo.file): stream-match basenames to a
		// -T list so argv stays small even when the archive is multi-GB.
		$listFile = tempnam(sys_get_temp_dir(), 'kloxo-tar-');
		if ($listFile === false) {
			throw new KloxoBackupException(
				'archive missing ' . implode(',', $want)
			);
		}
		try {
			$matched = self::writeTarMemberList($archive, $gzip, $want, $listFile);
			if ($matched === 0) {
				throw new KloxoBackupException(
					'archive missing ' . implode(',', $want)
				);
			}
			$argv2 = array($bin, '-x', '-C', $dest, '-f', $archive, '-T', $listFile);
			foreach (array_reverse(self::tarGzipFlags($gzip)) as $flag) {
				array_splice($argv2, 1, 0, $flag);
			}
			$r2 = self::run($argv2);
			if (($r2['code'] ?? 1) !== 0 && !self::wantedMembersPresent($dest, $want)) {
				$detail = self::shortCmdError($r2['out'] ?? '');
				throw new KloxoBackupException(
					'could not untar ' . basename($archive) . ($detail !== '' ? ': ' . $detail : '')
				);
			}
			if (!self::wantedMembersPresent($dest, $want)) {
				throw new KloxoBackupException(
					'archive missing ' . implode(',', $want)
				);
			}
			self::scrubExtractTree($dest);
		} finally {
			@unlink($listFile);
		}
		unset($r);
	}

	private static function extractTarAllSafe(string $archive, string $dest, bool $gzip): void
	{
		$tar = self::firstExec(array('/usr/bin/tar', '/bin/tar', 'tar'));
		$bin = $tar !== '' ? $tar : 'tar';
		// One extract of the whole archive — never pass every file on argv
		// (ARG_MAX) and never `tar -tv` the whole multi-GB stream first.
		// GNU/bsdtar refuse `..` / absolute members; scrub drops symlinks.
		$argv = array($bin, '-x', '-C', $dest, '-f', $archive);
		foreach (array_reverse(self::tarGzipFlags($gzip)) as $flag) {
			array_splice($argv, 1, 0, $flag);
		}
		$r = self::run($argv);
		self::scrubExtractTree($dest);
		$code = (int) ($r['code'] ?? 1);
		if ($code !== 0 && !self::dirHasExtractedFiles($dest)) {
			$detail = self::shortCmdError($r['out'] ?? '');
			// Traversal-only packs (tar slip tests) land here.
			if ($detail !== '' && (str_contains($detail, '..') || str_contains($detail, 'Absolute')
				|| str_contains(strtolower($detail), 'outside')
				|| str_contains(strtolower($detail), 'reject'))) {
				throw new KloxoBackupException('archive contains an unsafe path');
			}
			throw new KloxoBackupException(
				'could not untar ' . basename($archive) . ($detail !== '' ? ': ' . $detail : '')
			);
		}
	}

	private static function dirHasExtractedFiles(string $dest): bool
	{
		if (!is_dir($dest)) {
			return false;
		}
		$it = @scandir($dest);
		if (!is_array($it)) {
			return false;
		}
		foreach ($it as $e) {
			if ($e !== '.' && $e !== '..') {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<string> $want
	 */
	private static function extractZipNamed(string $archive, string $dest, array $want): void
	{
		$listed = self::listZipMembers($archive);
		$extract = array();
		foreach ($listed as $entry) {
			$name = (string) ($entry['name'] ?? '');
			$norm = ltrim(preg_replace('#^(?:\./)+#', '', str_replace('\\', '/', $name)) ?? $name, '/');
			if ($norm === '' || !self::archiveMemberIsSafe($norm) || !empty($entry['link'])) {
				continue;
			}
			if (in_array($norm, $want, true) || in_array(basename($norm), $want, true)) {
				$extract[] = $name;
			}
		}
		if ($extract === array()) {
			throw new KloxoBackupException('archive missing ' . implode(',', $want));
		}
		self::runUnzip($archive, $dest, $extract);
		self::scrubExtractTree($dest);
	}

	private static function extractZipAllSafe(string $archive, string $dest): void
	{
		$listed = self::listZipMembers($archive);
		$extract = array();
		$skipped = 0;
		foreach ($listed as $entry) {
			$name = (string) ($entry['name'] ?? '');
			$norm = ltrim(preg_replace('#^(?:\./)+#', '', str_replace('\\', '/', $name)) ?? $name, '/');
			if ($norm === '' || !self::archiveMemberIsSafe($norm)) {
				$skipped++;
				continue;
			}
			if (!empty($entry['link'])) {
				continue;
			}
			$extract[] = $name;
		}
		if ($extract === array()) {
			throw new KloxoBackupException(
				'archive has no safe members to extract'
				. ($skipped > 0 ? " ({$skipped} skipped)" : '')
			);
		}
		// Zip: extract entry-by-entry when the list is huge to avoid ARG_MAX.
		if (count($extract) > 500 && class_exists('ZipArchive')) {
			$z = new ZipArchive();
			if ($z->open($archive) === true) {
				foreach ($extract as $name) {
					$norm = ltrim(preg_replace('#^(?:\./)+#', '', str_replace('\\', '/', $name)) ?? $name, '/');
					if (!self::archiveMemberIsSafe($norm)) {
						continue;
					}
					$z->extractTo($dest, array($name));
				}
				$z->close();
				self::scrubExtractTree($dest);

				return;
			}
		}
		self::runUnzip($archive, $dest, $extract);
		self::scrubExtractTree($dest);
	}

	/**
	 * @param list<string> $extract
	 */
	private static function runUnzip(string $archive, string $dest, array $extract): void
	{
		if ($extract === array()) {
			return;
		}
		if (count($extract) > 500) {
			$listFile = tempnam(sys_get_temp_dir(), 'kloxo-zip-');
			if ($listFile === false) {
				throw new KloxoBackupException('could not unzip ' . basename($archive));
			}
			try {
				$fh = fopen($listFile, 'wb');
				if ($fh === false) {
					throw new KloxoBackupException('could not unzip ' . basename($archive));
				}
				foreach ($extract as $m) {
					fwrite($fh, $m . "\n");
				}
				fclose($fh);
				$unzip = self::firstExec(array('/usr/bin/unzip', '/bin/unzip', 'unzip'));
				$r = self::run(array(
					$unzip !== '' ? $unzip : 'unzip', '-oq', $archive, '-d', $dest, '-@',
				), null, $listFile);
				if (($r['code'] ?? 1) !== 0) {
					$detail = self::shortCmdError($r['out'] ?? '');
					throw new KloxoBackupException(
						'could not unzip ' . basename($archive) . ($detail !== '' ? ': ' . $detail : '')
					);
				}
			} finally {
				@unlink($listFile);
			}

			return;
		}
		$unzip = self::firstExec(array('/usr/bin/unzip', '/bin/unzip', 'unzip'));
		$argv = array($unzip !== '' ? $unzip : 'unzip', '-oq', $archive, '-d', $dest);
		foreach ($extract as $m) {
			$argv[] = $m;
		}
		$r = self::run($argv);
		if (($r['code'] ?? 1) !== 0) {
			$detail = self::shortCmdError($r['out'] ?? '');
			throw new KloxoBackupException(
				'could not unzip ' . basename($archive) . ($detail !== '' ? ': ' . $detail : '')
			);
		}
	}

	/**
	 * @param list<string> $want
	 */
	private static function wantedMembersPresent(string $dest, array $want): bool
	{
		foreach ($want as $m) {
			$base = basename($m);
			if (is_file($dest . '/' . $m) || is_file($dest . '/' . $base)) {
				return true;
			}
			if (self::findExtractedBasename($dest, $base) !== null) {
				return true;
			}
		}

		return false;
	}

	private static function findExtractedBasename(string $dest, string $base): ?string
	{
		if ($base === '' || $base === '.' || $base === '..') {
			return null;
		}
		if (function_exists('recursively_get_file')) {
			$found = recursively_get_file($dest, $base);
			if (is_string($found) && $found !== '' && is_file($found)) {
				return $found;
			}
		}
		if (!is_dir($dest)) {
			return null;
		}
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($dest, FilesystemIterator::SKIP_DOTS)
			);
			foreach ($iterator as $info) {
				if ($info->isFile() && $info->getFilename() === $base) {
					return $info->getPathname();
				}
			}
		} catch (Throwable $e) {
			return null;
		}

		return null;
	}

	/**
	 * Stream `tar -t` and write members whose normalised path or basename is
	 * in $want. Returns how many lines were written.
	 *
	 * @param list<string> $want
	 */
	private static function writeTarMemberList(string $archive, bool $gzip, array $want, string $listFile): int
	{
		$wantExact = array_fill_keys($want, true);
		$wantBase = array();
		foreach ($want as $m) {
			$wantBase[basename($m)] = true;
		}
		$tar = self::firstExec(array('/usr/bin/tar', '/bin/tar', 'tar'));
		$bin = $tar !== '' ? $tar : 'tar';
		$argv = array($bin, '-t', '-f', $archive);
		if ($gzip) {
			array_splice($argv, 1, 0, '-z');
		}
		if (self::$runCmd !== null) {
			$r = (self::$runCmd)($argv);
			$lines = preg_split("/\r\n|\n|\r/", (string) ($r['out'] ?? '')) ?: array();
			$fh = fopen($listFile, 'wb');
			if ($fh === false) {
				return 0;
			}
			$n = 0;
			foreach ($lines as $line) {
				$name = trim((string) $line);
				if ($name === '' || str_starts_with($name, 'tar:')) {
					continue;
				}
				$norm = ltrim(preg_replace('#^(?:\./)+#', '', str_replace('\\', '/', $name)) ?? $name, '/');
				if ($norm === '' || !self::archiveMemberIsSafe($norm)) {
					continue;
				}
				if (isset($wantExact[$norm]) || isset($wantBase[basename($norm)])) {
					fwrite($fh, $name . "\n");
					$n++;
				}
			}
			fclose($fh);

			return $n;
		}
		$fh = fopen($listFile, 'wb');
		if ($fh === false) {
			return 0;
		}
		$n = 0;
		try {
			self::streamTarLines($argv, static function (string $line) use ($fh, $wantExact, $wantBase, &$n): bool {
				$name = trim($line);
				if ($name === '' || str_starts_with($name, 'tar:')
					|| str_starts_with($name, 'gzip:') || str_contains($name, ': ')) {
					return true;
				}
				$norm = ltrim(preg_replace('#^(?:\./)+#', '', str_replace('\\', '/', $name)) ?? $name, '/');
				if ($norm === '' || !self::archiveMemberIsSafe($norm)) {
					return true;
				}
				if (isset($wantExact[$norm]) || isset($wantBase[basename($norm)])) {
					fwrite($fh, $name . "\n");
					$n++;
				}

				return true;
			});
		} finally {
			fclose($fh);
		}

		return $n;
	}

	/** @return list<string> */
	private static function tarGzipFlags(bool $gzip): array
	{
		if (!$gzip) {
			return array();
		}
		if (self::$runCmd === null) {
			foreach (array('/usr/bin/pigz', '/bin/pigz') as $pigz) {
				if (is_executable($pigz)) {
					return array('-I', $pigz);
				}
			}
		}

		return array('-z');
	}

	/** Remove symlinks and any path that fails archiveMemberIsSafe under $dest. */
	private static function scrubExtractTree(string $dest): void
	{
		$destReal = realpath($dest);
		if ($destReal === false || !is_dir($destReal)) {
			return;
		}
		if (self::$runCmd === null) {
			$find = '';
			foreach (array('/usr/bin/find', '/bin/find') as $cand) {
				if (is_executable($cand)) {
					$find = $cand;
					break;
				}
			}
			if ($find !== '') {
				$r = self::run(array(
					$find, $destReal, '-xdev',
					'(', '-type', 'l', '-o', '-type', 'b', '-o', '-type', 'c',
					'-o', '-type', 'p', '-o', '-type', 's', ')',
					'-delete',
				));
				if (($r['code'] ?? 1) === 0) {
					return;
				}
			}
		}
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($destReal, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($iterator as $info) {
			$path = $info->getPathname();
			$rel = ltrim(str_replace('\\', '/', substr($path, strlen($destReal))), '/');
			if ($rel === '') {
				continue;
			}
			if ($info->isLink() || !self::archiveMemberIsSafe($rel)) {
				if ($info->isDir() && !$info->isLink()) {
					@rmdir($path);
				} else {
					@unlink($path);
				}
			}
		}
	}

	/**
	 * @return list<array{name:string,link:bool}>
	 */
	public static function listArchiveMembers(string $archive): array
	{
		$type = self::archiveType($archive);
		if ($type === 'zip') {
			return self::listZipMembers($archive);
		}

		return self::listTarMembers($archive, $type === 'tgz');
	}

	/**
	 * Walk archive members without holding the whole `tar -t` listing.
	 * $fn receives array{name:string,link:bool}. Return false to stop.
	 *
	 * @param callable(array{name:string,link:bool}): (bool|void) $fn
	 */
	public static function eachArchiveMember(string $archive, callable $fn): void
	{
		$type = self::archiveType($archive);
		if ($type === 'zip') {
			foreach (self::listZipMembers($archive) as $row) {
				if ($fn($row) === false) {
					return;
				}
			}

			return;
		}
		self::eachTarMember($archive, $type === 'tgz', $fn);
	}

	/** @return list<array{kind:string,name:string}> */
	public static function serializedClasses(string $raw): array
	{
		$out = array();
		$i = 0;
		$n = strlen($raw);
		while ($i < $n) {
			while ($i < $n && ($raw[$i] === '{' || $raw[$i] === '}' || $raw[$i] === ';' || $raw[$i] === ':')) {
				$i++;
			}
			if ($i >= $n) {
				break;
			}
			$t = $raw[$i];
			if ($t === 'N') {
				$i++;
				continue;
			}
			if ($t === 'R' || $t === 'r' || $t === 'i' || $t === 'd' || $t === 'b') {
				$semi = strpos($raw, ';', $i);
				if ($semi === false) {
					break;
				}
				$i = $semi + 1;
				continue;
			}
			if ($t === 's' && ($raw[$i + 1] ?? '') === ':') {
				if (preg_match('/\Gs:(\d+):"/', $raw, $m, 0, $i) !== 1) {
					throw new KloxoBackupException('backup file corrupted');
				}
				$len = (int) $m[1];
				$start = $i + strlen($m[0]);
				if ($start + $len > $n) {
					throw new KloxoBackupException('backup file corrupted');
				}
				$i = $start + $len;
				if ($i < $n && $raw[$i] === '"') {
					$i++;
				}
				continue;
			}
			if ($t === 'a' && preg_match('/\Ga:\d+:{/', $raw, $m, 0, $i) === 1) {
				$i += strlen($m[0]);
				continue;
			}
			if (($t === 'O' || $t === 'C' || $t === 'E') && ($raw[$i + 1] ?? '') === ':') {
				if (preg_match('/\G[OCE]:(\d+):"/', $raw, $m, 0, $i) !== 1) {
					throw new KloxoBackupException('backup file corrupted');
				}
				$len = (int) $m[1];
				$start = $i + strlen($m[0]);
				if ($start + $len > $n) {
					throw new KloxoBackupException('backup file corrupted');
				}
				$name = substr($raw, $start, $len);
				$i = $start + $len;
				if ($i < $n && $raw[$i] === '"') {
					$i++;
				}
				$out[] = array('kind' => $t, 'name' => $name);
				if ($t === 'C' || $t === 'E') {
					if (preg_match('/\G:(\d+):{/', $raw, $mm, 0, $i) === 1) {
						$pay = (int) $mm[1];
						$i += strlen($mm[0]) + $pay;
					}
				}
				continue;
			}
			$i++;
		}

		return $out;
	}

	public static function isAllowedBackupClass(string $name): bool
	{
		if ($name === 'Remote' || $name === 'stdClass') {
			return true;
		}
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
			return false;
		}
		$deny = array(
			'phar', 'pdo', 'sqlite3', 'simplexmlelement', 'splfileobject',
			'splfileinfo', 'directoryiterator', 'filesystemiterator',
			'soapclient', 'phpmailer', 'smtp', 'pop3', 'imagick',
		);

		return !in_array(strtolower($name), $deny, true);
	}

	/** @return list<array{name:string,link:bool}> */
	private static function shortCmdError(string $out): string
	{
		$out = trim(preg_replace('/\s+/', ' ', $out) ?? '');
		if ($out === '') {
			return '';
		}

		return strlen($out) > 220 ? substr($out, 0, 220) . '…' : $out;
	}

	private static function listTarMembers(string $archive, bool $gzip): array
	{
		$out = array();
		self::eachTarMember($archive, $gzip, static function (array $row) use (&$out): void {
			$out[] = $row;
		});

		return $out;
	}

	/**
	 * @param callable(array{name:string,link:bool}): (bool|void) $fn
	 */
	private static function eachTarMember(string $archive, bool $gzip, callable $fn): void
	{
		if (self::$runCmd !== null) {
			foreach (self::listTarMembersViaRun($archive, $gzip) as $row) {
				if ($fn($row) === false) {
					return;
				}
			}

			return;
		}
		$tar = self::firstExec(array('/usr/bin/tar', '/bin/tar', 'tar'));
		$bin = $tar !== '' ? $tar : 'tar';
		$argv = array($bin, '-t', '-f', $archive);
		if ($gzip) {
			array_splice($argv, 1, 0, '-z');
		}
		$listed = self::consumeTarListing($argv, $fn);
		if ($listed['code'] !== 0 && $listed['got'] === 0) {
			$alt = $argv;
			$zPos = array_search('-z', $alt, true);
			if ($gzip && $zPos !== false) {
				unset($alt[$zPos]);
				$alt = array_values($alt);
			} elseif (!$gzip) {
				array_splice($alt, 1, 0, '-z');
			} else {
				$alt = array();
			}
			if ($alt !== array()) {
				$listed = self::consumeTarListing($alt, $fn);
			}
		}
		if ($listed['code'] !== 0) {
			$detail = self::shortCmdError($listed['err']);
			throw new KloxoBackupException(
				'could not list ' . basename($archive) . ($detail !== '' ? ': ' . $detail : '')
			);
		}
	}

	/**
	 * Read `tar -t` from a pipe, one member at a time. A temp listing file
	 * made GNU tar fail with "stdout: write error" when the panel private
	 * /tmp could not hold the names.
	 *
	 * @param list<string> $argv
	 * @param callable(array{name:string,link:bool}): (bool|void) $fn
	 * @return array{code:int,err:string,got:int}
	 */
	private static function consumeTarListing(array $argv, callable $fn): array
	{
		$got = 0;
		$listed = self::streamTarLines($argv, static function (string $line) use ($fn, &$got): bool {
			$name = trim($line);
			if ($name === '' || str_starts_with($name, 'tar:')
				|| str_starts_with($name, 'gzip:') || str_contains($name, ': ')) {
				return true;
			}
			$got++;

			return $fn(array('name' => $name, 'link' => false)) !== false;
		});
		$listed['got'] = $got;

		return $listed;
	}

	/**
	 * @param list<string> $argv
	 * @param callable(string): (bool|void) $onLine Return false to stop delivering lines.
	 *        Remaining stdout is still drained so tar does not get a write error.
	 * @return array{code:int,err:string}
	 */
	private static function streamTarLines(array $argv, callable $onLine): array
	{
		$p = @proc_open($argv, array(
			0 => array('file', '/dev/null', 'r'),
			1 => array('pipe', 'w'),
			2 => array('pipe', 'w'),
		), $pipes);
		if (!is_resource($p)) {
			return array('code' => 127, 'err' => 'could not start tar');
		}
		stream_set_blocking($pipes[1], false);
		stream_set_blocking($pipes[2], false);
		$err = '';
		$carry = '';
		$deliver = true;
		try {
			while (true) {
				$read = array();
				if (!feof($pipes[1])) {
					$read[] = $pipes[1];
				}
				if (!feof($pipes[2])) {
					$read[] = $pipes[2];
				}
				if ($read === array()) {
					break;
				}
				$write = null;
				$except = null;
				$ready = @stream_select($read, $write, $except, null);
				if ($ready === false) {
					break;
				}
				if ($ready === 0) {
					continue;
				}
				foreach ($read as $stream) {
					$chunk = fread($stream, 65536);
					if (!is_string($chunk) || $chunk === '') {
						continue;
					}
					if ($stream === $pipes[2]) {
						$err .= $chunk;
						if (strlen($err) > 8000) {
							$err = substr($err, -8000);
						}
						continue;
					}
					$carry .= $chunk;
					while (($pos = strpos($carry, "\n")) !== false) {
						$line = substr($carry, 0, $pos);
						$carry = substr($carry, $pos + 1);
						if ($deliver && $onLine($line) === false) {
							$deliver = false;
						}
					}
				}
			}
			if ($carry !== '' && $deliver) {
				$onLine($carry);
			}
		} finally {
			fclose($pipes[1]);
			fclose($pipes[2]);
		}

		return array('code' => proc_close($p), 'err' => $err);
	}

	/**
	 * Fake-command path used by tests: keep the old slurped listing.
	 *
	 * @return list<array{name:string,link:bool}>
	 */
	private static function listTarMembersViaRun(string $archive, bool $gzip): array
	{
		$tar = self::firstExec(array('/usr/bin/tar', '/bin/tar', 'tar'));
		$bin = $tar !== '' ? $tar : 'tar';
		$argv = array($bin, '-t', '-f', $archive);
		if ($gzip) {
			array_splice($argv, 1, 0, '-z');
		}
		$r = self::run($argv, null, null, false);
		if (($r['code'] ?? 1) !== 0) {
			$detail = self::shortCmdError($r['out'] ?? '');
			throw new KloxoBackupException(
				'could not list ' . basename($archive) . ($detail !== '' ? ': ' . $detail : '')
			);
		}
		$out = array();
		foreach (preg_split("/\r\n|\n|\r/", (string) ($r['out'] ?? '')) as $line) {
			$name = trim($line);
			if ($name === '' || str_starts_with($name, 'tar:')
				|| str_starts_with($name, 'gzip:') || str_contains($name, ': ')) {
				continue;
			}
			$out[] = array('name' => $name, 'link' => false);
		}

		return $out;
	}

	/** @return list<array{name:string,link:bool}> */
	private static function listZipMembers(string $archive): array
	{
		if (class_exists('ZipArchive')) {
			$z = new ZipArchive();
			if ($z->open($archive) === true) {
				$out = array();
				for ($i = 0; $i < $z->numFiles; $i++) {
					$stat = $z->statIndex($i);
					if (!is_array($stat) || !isset($stat['name'])) {
						continue;
					}
					$name = str_replace('\\', '/', (string) $stat['name']);
					$mode = isset($stat['external']) ? (((int) $stat['external']) >> 16) : 0;
					$link = ($mode & 0120000) === 0120000;
					$out[] = array('name' => $name, 'link' => $link);
				}
				$z->close();

				return $out;
			}
		}
		$unzip = self::firstExec(array('/usr/bin/unzip', '/bin/unzip', 'unzip'));
		$r = self::run(array($unzip !== '' ? $unzip : 'unzip', '-Z1', $archive), null, null, true);
		if (($r['code'] ?? 1) !== 0) {
			throw new KloxoBackupException('could not list ' . basename($archive));
		}
		$out = array();
		foreach (preg_split("/\r\n|\n|\r/", (string) ($r['out'] ?? '')) as $line) {
			$name = str_replace('\\', '/', trim($line));
			if ($name === '') {
				continue;
			}
			$out[] = array('name' => $name, 'link' => false);
		}

		return $out;
	}

	public static function archiveType(string $file): string
	{
		$fh = @fopen($file, 'rb');
		if (!is_resource($fh)) {
			$ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));

			return $ext === 'zip' ? 'zip' : ($ext === 'tar' ? 'tar' : 'tgz');
		}
		$head = (string) fread($fh, 4);
		fclose($fh);
		if (str_starts_with($head, "PK")) {
			return 'zip';
		}
		if (strlen($head) >= 2 && $head[0] === "\x1f" && $head[1] === "\x8b") {
			return 'tgz';
		}

		return 'tar';
	}

	public static function dbIdent(string $name): bool
	{
		if (class_exists('KloxoMariadb', false) && is_callable(array('KloxoMariadb', 'ident'))) {
			return KloxoMariadb::ident($name);
		}

		return preg_match('/^[a-z0-9_]{1,64}$/', $name) === 1
			&& !in_array($name, array('mysql', 'information_schema', 'performance_schema', 'sys', 'kloxo'), true);
	}

	/** @param list<string> $cands */
	private static function firstExec(array $cands): string
	{
		foreach ($cands as $p) {
			if ($p !== '' && ($p[0] ?? '') === '/' && is_executable($p)) {
				return $p;
			}
			if ($p !== '' && ($p[0] ?? '') !== '/' && self::$runCmd !== null) {
				return $p;
			}
		}

		return $cands[0] ?? '';
	}

	/**
	 * @param list<string> $argv
	 * @return array{code:int,out:string}
	 */
	private static function run(array $argv, ?string $stdoutFile = null, ?string $stdinFile = null, bool $stdoutOnly = false): array
	{
		if (self::$runCmd !== null) {
			$r = (self::$runCmd)($argv);
			$code = (int) ($r['code'] ?? 1);
			$out = (string) ($r['out'] ?? '');
			if ($stdoutFile !== null && $stdoutFile !== '' && $code === 0) {
				@file_put_contents($stdoutFile, $out !== '' ? $out : "-- dump\n");
			}

			return array('code' => $code, 'out' => $out);
		}
		if ($argv === [] || !is_string($argv[0]) || $argv[0] === '') {
			return array('code' => 127, 'out' => 'empty command');
		}
		$spec = array(
			0 => $stdinFile !== null && is_file($stdinFile)
				? array('file', $stdinFile, 'r')
				: array('file', '/dev/null', 'r'),
			1 => $stdoutFile !== null && $stdoutFile !== ''
				? array('file', $stdoutFile, 'w')
				: array('pipe', 'w'),
			2 => array('pipe', 'w'),
		);
		// backup.php / restore.php use relative includes; force httpdocs cwd.
		$cwd = null;
		$script = isset($argv[1]) && is_string($argv[1]) ? $argv[1] : '';
		if ($script !== '' && (str_ends_with($script, '/backup.php') || str_ends_with($script, '/restore.php'))) {
			$docs = self::programRoot() . '/httpdocs';
			if (is_dir($docs)) {
				$cwd = $docs;
			}
		}
		$p = @proc_open($argv, $spec, $pipes, $cwd);
		if (!is_resource($p)) {
			return array('code' => 127, 'out' => 'could not start ' . $argv[0]);
		}
		$err = '';
		$out = '';
		if (isset($pipes[1]) && is_resource($pipes[1])) {
			$out = (string) stream_get_contents($pipes[1]);
			fclose($pipes[1]);
		}
		if (isset($pipes[2]) && is_resource($pipes[2])) {
			$err = (string) stream_get_contents($pipes[2]);
			fclose($pipes[2]);
		}

		$combined = $stdoutOnly ? $out : ($out . "\n" . $err);

		return array('code' => proc_close($p), 'out' => trim($combined));
	}

	/**
	 * @param list<string> $argv
	 */
	private static function launch(array $argv, string $kind): void
	{
		if (self::$runCmd !== null || self::$launchDirect) {
			self::run($argv);

			return;
		}
		$unit = 'kloxo-' . $kind . '-' . (string) getmypid() . '-' . (string) time();
		$systemd = '/usr/bin/systemd-run';
		if (is_executable($systemd)) {
			$r = self::run(array_merge(array(
				$systemd,
				'--quiet',
				'--collect',
				'--no-block',
				'--unit=' . $unit,
			), $argv));
			if (($r['code'] ?? 1) === 0) {
				return;
			}
		}
		if (function_exists('lxshell_background')) {
			$rest = array_slice($argv, 1);
			lxshell_background($argv[0], ...$rest);

			return;
		}
		throw new KloxoBackupException('could not start ' . $kind);
	}

	private static function token(string $s, bool $allowDot = false): string
	{
		$pat = $allowDot ? '/^[A-Za-z0-9._-]+$/' : '/^[A-Za-z0-9_-]+$/';
		$s = trim($s);
		if ($s === '' || str_contains($s, '..') || preg_match($pat, $s) !== 1) {
			return '';
		}

		return $s;
	}

	private static function p(string $path): string
	{
		if (self::$fsPrefix !== '') {
			return rtrim(self::$fsPrefix, '/') . $path;
		}

		return $path;
	}

	private static function chownLxlabs(string $path, int $mode): void
	{
		@chmod($path, $mode);
		if (function_exists('posix_getpwnam') && @posix_getpwnam('lxlabs')) {
			@chown($path, 'lxlabs');
			@chgrp($path, 'lxlabs');
		}
	}
}
