<?php

declare(strict_types=1);

/**
 * On-demand account backup queue for admin, reseller and client.
 *
 * Schedule Backup writes one job per account. A root worker starts the backup
 * only when the 1-minute load is below the CPU count, so other panel and site
 * requests stay responsive. A job that has waited is allowed a higher load,
 * and after eight hours it starts anyway so it still finishes during the day.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoBackupQueue
{
	public const FILE = '.kloxo-schedule.json';

	public const WAIT_TEXT = 'A scheduled backup will be done shortly during the day, depending on the server load, so other requests stay responsive.';

	public const READY_TEXT = 'The backup runs in the background when the server is not busy. An email is sent to the account address when it finishes.';

	/** Tests point the queue at a temp folder. */
	public static string $dirOverride = '';

	/** @var callable|null fn(): float */
	public static $loadProbe = null;

	/** @var callable|null fn(): int */
	public static $cpuProbe = null;

	/** @var callable|null fn(): int */
	public static $nowProbe = null;

	/** @var callable|null fn(array<string,mixed>): string */
	public static $runBackup = null;

	/** @var callable|null fn(): void */
	public static $kickProbe = null;

	public static function now(): int
	{
		if (self::$nowProbe !== null) {
			return (int) (self::$nowProbe)();
		}

		return time();
	}

	public static function accountName(string $account): string
	{
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}

		return KloxoBackup::clientAccountName($account);
	}

	public static function queuePath(string $account): string
	{
		$account = self::accountName($account);
		if ($account === '') {
			return '';
		}
		if (self::$dirOverride !== '') {
			$dir = rtrim(self::$dirOverride, '/');
			if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
				return '';
			}

			return $dir . '/' . $account . '.json';
		}
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}
		try {
			$dir = KloxoBackup::ensureDir('client', $account);
		} catch (Throwable $e) {
			$dir = '';
		}
		if ($dir !== '' && is_dir($dir) && is_writable($dir)) {
			return $dir . '/' . self::FILE;
		}
		$fallback = KloxoBackup::programRoot() . '/var/backup-queue';
		if (!is_dir($fallback) && !@mkdir($fallback, 0750, true) && !is_dir($fallback)) {
			return '';
		}

		return $fallback . '/' . $account . '.json';
	}

	/** @return array<string,mixed> */
	public static function read(string $account): array
	{
		$path = self::queuePath($account);
		if ($path === '' || !is_file($path)) {
			return array();
		}
		$raw = @file_get_contents($path);
		if (!is_string($raw) || $raw === '') {
			return array();
		}
		$data = json_decode($raw, true);

		return is_array($data) ? $data : array();
	}

	public static function isPending(string $account): bool
	{
		$job = self::read($account);
		$state = (string) ($job['state'] ?? '');

		return $state === 'scheduled' || $state === 'running';
	}

	public static function pendingMessage(string $account): string
	{
		if (!self::isPending($account)) {
			return '';
		}
		$job = self::read($account);
		if ((string) ($job['state'] ?? '') === 'running') {
			return 'A backup for this account is running in the background. An email is sent to the account address when it finishes.';
		}

		return self::WAIT_TEXT;
	}

	/**
	 * @param array<string,mixed> $param
	 */
	public static function schedule(string $class, string $name, string $prefix, array $param = array()): void
	{
		$class = self::token($class);
		$name = self::token($name, true);
		$account = self::accountName($name);
		if ($class === '' || $name === '' || $account === '') {
			throw new RuntimeException('invalid backup account');
		}
		if (self::isPending($account)) {
			throw new RuntimeException(self::WAIT_TEXT);
		}
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}
		$prefix = KloxoBackup::safeName($prefix);
		$clean = array();
		foreach ($param as $k => $v) {
			if (!is_string($k) || !is_scalar($v)) {
				continue;
			}
			if ($k === 'backup_to_file_f' || str_starts_with($k, 'backupextra_') || $k === 'upload_to_ftp') {
				$clean[$k] = (string) $v;
			}
		}
		$clean['backup_to_file_f'] = $prefix;
		$job = array(
			'account' => $account,
			'class' => $class,
			'name' => $name,
			'prefix' => $prefix,
			'state' => 'scheduled',
			'requested' => self::now(),
			'started' => 0,
			'pid' => 0,
			'param' => $clean,
		);
		self::write($account, $job);
		self::markJob($account, 'scheduled', self::WAIT_TEXT);
	}

	public static function clear(string $account): void
	{
		$path = self::queuePath($account);
		if ($path !== '' && is_file($path)) {
			@unlink($path);
		}
	}

	public static function cpuCount(): int
	{
		if (self::$cpuProbe !== null) {
			return max(1, (int) (self::$cpuProbe)());
		}
		$n = 0;
		$info = @file_get_contents('/proc/cpuinfo');
		if (is_string($info) && $info !== '') {
			$n = substr_count($info, 'processor');
		}
		if ($n < 1 && is_executable('/usr/sbin/sysctl')) {
			// macOS has no /proc/cpuinfo.
			$p = @proc_open(array('/usr/sbin/sysctl', '-n', 'hw.ncpu'), array(
				0 => array('file', '/dev/null', 'r'),
				1 => array('pipe', 'w'),
				2 => array('file', '/dev/null', 'w'),
			), $pipes);
			if (is_resource($p)) {
				$out = isset($pipes[1]) && is_resource($pipes[1]) ? (string) stream_get_contents($pipes[1]) : '';
				if (isset($pipes[1]) && is_resource($pipes[1])) {
					fclose($pipes[1]);
				}
				proc_close($p);
				$n = (int) trim($out);
			}
		}

		return max(1, $n);
	}

	public static function load1(): float
	{
		if (self::$loadProbe !== null) {
			return (float) (self::$loadProbe)();
		}
		if (function_exists('sys_getloadavg')) {
			$avg = sys_getloadavg();
			if (is_array($avg) && isset($avg[0])) {
				return (float) $avg[0];
			}
		}
		$raw = @file_get_contents('/proc/loadavg');
		if (is_string($raw) && preg_match('/^([0-9.]+)/', $raw, $m) === 1) {
			return (float) $m[1];
		}

		return 0.0;
	}

	/**
	 * Start when the server is not busy. A job that has waited may start under
	 * a higher load, and after eight hours it starts anyway.
	 */
	public static function loadAllows(int $queuedFor): bool
	{
		$cpus = self::cpuCount();
		$load = self::load1();
		if ($queuedFor >= 8 * 3600) {
			return true;
		}
		if ($queuedFor >= 4 * 3600) {
			return $load <= ($cpus * 1.5);
		}

		return $load <= (float) $cpus;
	}

	/**
	 * Run at most one due job. Returns the account name when a backup ran.
	 */
	public static function processDue(): string
	{
		$lockPath = self::lockPath();
		$lock = $lockPath !== '' ? @fopen($lockPath, 'c') : false;
		if ($lock === false) {
			return '';
		}
		if (!flock($lock, LOCK_EX | LOCK_NB)) {
			fclose($lock);

			return '';
		}
		$ran = '';
		try {
			$jobs = self::listJobs();
			usort($jobs, static function (array $a, array $b): int {
				return ((int) ($a['requested'] ?? 0)) <=> ((int) ($b['requested'] ?? 0));
			});
			foreach ($jobs as $job) {
				$account = (string) ($job['account'] ?? '');
				$state = (string) ($job['state'] ?? '');
				if ($account === '') {
					continue;
				}
				if ($state === 'running') {
					$pid = (int) ($job['pid'] ?? 0);
					if ($pid > 0 && self::pidAlive($pid)) {
						return '';
					}
					$job['state'] = 'scheduled';
					$job['pid'] = 0;
					$job['started'] = 0;
					self::write($account, $job);
					$state = 'scheduled';
				}
				if ($state !== 'scheduled') {
					continue;
				}
				$age = max(0, self::now() - (int) ($job['requested'] ?? self::now()));
				if (!self::loadAllows($age)) {
					self::markJob($account, 'scheduled', self::WAIT_TEXT);

					return '';
				}
				$ran = self::runJob($job);
				break;
			}
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}

		return $ran;
	}

	/** Start the root worker without waiting for the backup. */
	public static function kick(): void
	{
		if (self::$kickProbe !== null) {
			(self::$kickProbe)();

			return;
		}
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
		if ($euid !== 0) {
			return;
		}
		$php = KloxoBackup::phpBinary();
		$script = KloxoBackup::programRoot() . '/bin/common/backup-queue.php';
		if (!is_file($script)) {
			return;
		}
		$argv = array($php, $script);
		$systemd = '/usr/bin/systemd-run';
		if (is_executable($systemd)) {
			$unit = 'kloxo-backup-queue-' . (string) getmypid() . '-' . (string) time();
			$cmd = array_merge(array(
				$systemd, '--quiet', '--collect', '--no-block', '--unit=' . $unit,
			), $argv);
			$p = @proc_open($cmd, array(
				0 => array('file', '/dev/null', 'r'),
				1 => array('file', '/dev/null', 'w'),
				2 => array('file', '/dev/null', 'w'),
			), $pipes);
			if (is_resource($p)) {
				proc_close($p);

				return;
			}
		}
		if (function_exists('lxshell_background')) {
			lxshell_background($php, $script);
		}
	}

	public static function hasPendingAnywhere(): bool
	{
		foreach (self::listJobs() as $job) {
			$state = (string) ($job['state'] ?? '');
			if ($state === 'scheduled' || $state === 'running') {
				return true;
			}
		}

		return false;
	}

	/** @return list<array<string,mixed>> */
	public static function listJobs(): array
	{
		$out = array();
		$dirs = array();
		if (self::$dirOverride !== '') {
			$dirs[] = rtrim(self::$dirOverride, '/');
		} else {
			if (!class_exists('KloxoBackup', false)) {
				require_once __DIR__ . '/kloxo_backup.php';
			}
			$home = KloxoBackup::programHome() . '/client';
			foreach (glob($home . '/*/__backup', GLOB_ONLYDIR) ?: array() as $dir) {
				$dirs[] = $dir;
			}
			$dirs[] = KloxoBackup::programRoot() . '/var/backup-queue';
		}
		foreach ($dirs as $dir) {
			if (!is_dir($dir)) {
				continue;
			}
			$pattern = self::$dirOverride !== '' ? $dir . '/*.json' : $dir . '/' . self::FILE;
			if (self::$dirOverride === '' && str_ends_with($dir, '/var/backup-queue')) {
				$pattern = $dir . '/*.json';
			}
			foreach (glob($pattern) ?: array() as $file) {
				$raw = @file_get_contents($file);
				$data = is_string($raw) ? json_decode($raw, true) : null;
				if (is_array($data) && isset($data['account'])) {
					$out[] = $data;
				}
			}
		}

		return $out;
	}

	/**
	 * @param array<string,mixed> $job
	 */
	private static function runJob(array $job): string
	{
		$account = (string) $job['account'];
		$job['state'] = 'running';
		$job['started'] = self::now();
		$job['pid'] = function_exists('posix_getpid') ? (int) posix_getpid() : (int) getmypid();
		self::write($account, $job);
		self::markJob($account, 'doing', 'Running backup...');
		$stage = 'Failed due to: backup did not finish';
		try {
			if (self::$runBackup !== null) {
				$stage = (string) (self::$runBackup)($job);
			} else {
				$stage = self::runBackupProcess($job);
			}
		} catch (Throwable $e) {
			$stage = 'Failed due to: ' . $e->getMessage();
		}
		$ok = str_starts_with(trim($stage), 'done');
		self::clear($account);
		self::markJob($account, $ok ? 'done' : 'failed', $stage);
		if (!$ok && str_contains($stage, 'could not start backup')) {
			self::mailFailure($job, $stage);
		}

		return $account;
	}

	/**
	 * @param array<string,mixed> $job
	 */
	private static function runBackupProcess(array $job): string
	{
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}
		$class = (string) ($job['class'] ?? 'client');
		$name = (string) ($job['name'] ?? '');
		$prefix = (string) ($job['prefix'] ?? 'kloxo');
		$extra = is_array($job['param'] ?? null) ? $job['param'] : array();
		$argv = KloxoBackup::backupArgv($class, $name, $prefix, $extra);
		if (is_executable('/usr/bin/ionice')) {
			array_unshift($argv, '-c', '3');
			array_unshift($argv, '/usr/bin/ionice');
		}
		if (is_executable('/usr/bin/nice')) {
			array_unshift($argv, '-n', '15');
			array_unshift($argv, '/usr/bin/nice');
		}
		$docs = KloxoBackup::programRoot() . '/httpdocs';
		$spec = array(
			0 => array('file', '/dev/null', 'r'),
			1 => array('pipe', 'w'),
			2 => array('pipe', 'w'),
		);
		$p = @proc_open($argv, $spec, $pipes, is_dir($docs) ? $docs : null);
		if (!is_resource($p)) {
			return 'Failed due to: could not start backup';
		}
		$out = '';
		if (isset($pipes[1]) && is_resource($pipes[1])) {
			$out .= (string) stream_get_contents($pipes[1]);
			fclose($pipes[1]);
		}
		if (isset($pipes[2]) && is_resource($pipes[2])) {
			$out .= (string) stream_get_contents($pipes[2]);
			fclose($pipes[2]);
		}
		$code = proc_close($p);
		if (class_exists('lxbackup') || is_file(KloxoBackup::programRoot() . '/httpdocs/lib/html/lxbackuplib.php')) {
			if (!class_exists('lxbackup', false)) {
				include_once KloxoBackup::programRoot() . '/httpdocs/lib/html/lxbackuplib.php';
			}
			if (class_exists('lxbackup', false) && method_exists('lxbackup', 'readBackupStage')) {
				$stage = lxbackup::readBackupStage($class, $name);
				if ($stage !== '' && $stage !== 'doing' && $stage !== 'scheduled') {
					return $stage;
				}
			}
		}
		if (str_contains($out, 'Backup has been saved')) {
			return 'done';
		}
		if (preg_match('/Backup failed due to:\s*(.*)/', $out, $m) === 1) {
			return 'Failed due to: ' . trim($m[1]);
		}

		return 'Failed due to: backup did not finish' . ($code !== 0 ? ' (exit ' . $code . ')' : '');
	}

	/**
	 * Success mail is sent by the backup itself. A failure that never reached
	 * that mail still tells the account address.
	 *
	 * @param array<string,mixed> $job
	 */
	private static function mailFailure(array $job, string $stage): void
	{
		if (!function_exists('lx_mail')) {
			return;
		}
		$name = (string) ($job['name'] ?? '');
		$email = '';
		try {
			if ($name !== '' && class_exists('client')) {
				$client = new client(null, 'localhost', $name);
				$client->get();
				$email = trim((string) ($client->contactemail ?? ''));
			}
		} catch (Throwable $e) {
			$email = '';
		}
		if ($email === '') {
			return;
		}
		lx_mail(null, $email, 'Backup failed for ' . $name, $stage . "\n");
	}

	private static function markJob(string $account, string $stage, string $text): void
	{
		if (!class_exists('KloxoBackupJob', false)) {
			$jobFile = __DIR__ . '/kloxo_backup_job.php';
			if (is_file($jobFile)) {
				require_once $jobFile;
			}
		}
		if (!class_exists('KloxoBackupJob', false)) {
			return;
		}
		if ($stage === 'done' || $stage === 'failed') {
			KloxoBackupJob::finish($account, $stage === 'done' ? 'done' : 'failed', $text);

			return;
		}
		KloxoBackupJob::write($account, array(
			'kind' => 'backup',
			'stage' => $stage,
			'text' => $text,
			'pid' => $stage === 'doing' ? (function_exists('posix_getpid') ? (int) posix_getpid() : (int) getmypid()) : 0,
			'started' => self::now(),
		));
	}

	/** @param array<string,mixed> $job */
	private static function write(string $account, array $job): void
	{
		$path = self::queuePath($account);
		if ($path === '') {
			throw new RuntimeException('could not write the backup schedule');
		}
		$tmp = $path . '.tmp';
		$json = json_encode($job, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if (!is_string($json) || @file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
			@unlink($tmp);
			throw new RuntimeException('could not write the backup schedule');
		}
		@chmod($tmp, 0640);
		if (!@rename($tmp, $path)) {
			@unlink($tmp);
			throw new RuntimeException('could not write the backup schedule');
		}
		@chmod($path, 0640);
		if (function_exists('posix_getpwnam') && @posix_getpwnam('lxlabs')) {
			@chown($path, 'lxlabs');
			@chgrp($path, 'lxlabs');
		}
	}

	private static function lockPath(): string
	{
		if (self::$dirOverride !== '') {
			return rtrim(self::$dirOverride, '/') . '/queue.lock';
		}
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}
		$dir = KloxoBackup::programRoot() . '/var/backup-queue';
		if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
			return '';
		}

		return $dir . '/queue.lock';
	}

	private static function pidAlive(int $pid): bool
	{
		if ($pid < 1) {
			return false;
		}
		if (is_dir('/proc/' . $pid)) {
			return true;
		}
		if (function_exists('posix_kill')) {
			return @posix_kill($pid, 0);
		}

		return false;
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
}
