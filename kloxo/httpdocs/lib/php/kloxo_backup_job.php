<?php

declare(strict_types=1);

/**
 * Live Backup / Restore job status. The wait modal is only the browser
 * waiting on one request; this file is the server's answer for "still
 * running", "interrupted", or "finished" after a refresh.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoBackupJob
{
	public const FILE = '.kloxo-job.json';

	/** Tests point the job directory at a temp folder. */
	public static string $dirOverride = '';

	public static function accountName(string $accountOrLxbackup): string
	{
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}

		return KloxoBackup::clientAccountName($accountOrLxbackup);
	}

	public static function jobPath(string $account): string
	{
		$account = self::accountName($account);
		if ($account === '') {
			return '';
		}
		if (self::$dirOverride !== '') {
			return rtrim(self::$dirOverride, '/') . '/' . $account . '.json';
		}
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}
		try {
			$dir = KloxoBackup::backupDir('client', $account);
		} catch (Throwable $e) {
			$dir = '';
		}
		if ($dir !== '' && (is_dir($dir) || @mkdir($dir, 0750, true) || is_dir($dir)) && is_writable($dir)) {
			return $dir . '/' . self::FILE;
		}
		$fallback = self::programRoot() . '/var/backup-job';
		if (!is_dir($fallback) && !@mkdir($fallback, 0750, true) && !is_dir($fallback)) {
			return '';
		}

		return $fallback . '/' . $account . '.json';
	}

	/**
	 * @param array{kind?:string,stage?:string,text?:string,pid?:int,started?:int} $job
	 */
	public static function write(string $account, array $job): void
	{
		$path = self::jobPath($account);
		if ($path === '') {
			return;
		}
		$dir = dirname($path);
		if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
			return;
		}
		$now = time();
		$prev = self::readFile($path);
		$started = isset($job['started']) ? (int) $job['started'] : (int) ($prev['started'] ?? $now);
		if ($started < 1) {
			$started = $now;
		}
		$pid = isset($job['pid']) ? (int) $job['pid'] : (int) (function_exists('posix_getpid') ? posix_getpid() : getmypid());
		$out = array(
			'account' => self::accountName($account),
			'kind' => self::token((string) ($job['kind'] ?? ($prev['kind'] ?? 'restore'))),
			'stage' => self::token((string) ($job['stage'] ?? 'doing')),
			'text' => self::clip((string) ($job['text'] ?? ($prev['text'] ?? 'Working...')), 120),
			'pid' => $pid > 0 ? $pid : 0,
			'started' => $started,
			'updated' => $now,
		);
		$tmp = $path . '.tmp';
		$json = json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if (!is_string($json) || @file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
			@unlink($tmp);

			return;
		}
		@chmod($tmp, 0640);
		if (!@rename($tmp, $path)) {
			@unlink($tmp);

			return;
		}
		@chmod($path, 0640);
		if (function_exists('posix_getpwnam') && @posix_getpwnam('lxlabs')) {
			@chown($path, 'lxlabs');
			@chgrp($path, 'lxlabs');
		}
	}

	public static function touch(string $account, ?int $pid = null): void
	{
		$cur = self::read($account);
		if ($cur === array() || ($cur['stage'] ?? '') !== 'doing') {
			return;
		}
		if ($pid !== null && $pid > 0) {
			$cur['pid'] = $pid;
		}
		self::write($account, $cur);
	}

	public static function finish(string $account, string $stage, string $text = ''): void
	{
		$cur = self::read($account);
		self::write($account, array(
			'kind' => (string) ($cur['kind'] ?? 'restore'),
			'stage' => $stage !== '' ? $stage : 'done',
			'text' => $text !== '' ? $text : (string) ($cur['text'] ?? ''),
			'pid' => 0,
			'started' => (int) ($cur['started'] ?? time()),
		));
	}

	public static function clear(string $account): void
	{
		$path = self::jobPath($account);
		if ($path !== '' && is_file($path)) {
			@unlink($path);
		}
	}

	/** @return array<string,mixed> */
	public static function read(string $account): array
	{
		$path = self::jobPath($account);

		return $path === '' ? array() : self::readFile($path);
	}

	public static function pidAlive(int $pid): bool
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

	/**
	 * Status for the wait modal and the Backup page.
	 *
	 * @return array{ok:bool,running:bool,interrupted:bool,kind:string,stage:string,text:string,started:int,elapsed:int,restorestage:string,backupstage:string}
	 */
	public static function status(string $account): array
	{
		$account = self::accountName($account);
		$empty = array(
			'ok' => $account !== '',
			'running' => false,
			'interrupted' => false,
			'kind' => '',
			'stage' => '',
			'text' => '',
			'started' => 0,
			'elapsed' => 0,
			'restorestage' => '',
			'backupstage' => '',
		);
		if ($account === '') {
			$empty['ok'] = false;

			return $empty;
		}
		$job = self::read($account);
		$stages = self::readStages($account);
		$empty['restorestage'] = $stages['restorestage'];
		$empty['backupstage'] = $stages['backupstage'];
		$stage = (string) ($job['stage'] ?? '');
		$pid = (int) ($job['pid'] ?? 0);
		$started = (int) ($job['started'] ?? 0);
		$kind = (string) ($job['kind'] ?? '');
		$text = (string) ($job['text'] ?? '');
		$alive = self::pidAlive($pid);
		$doing = ($stage === 'doing' || $stage === 'extract');
		if ($doing && $alive) {
			return array(
				'ok' => true,
				'running' => true,
				'interrupted' => false,
				'kind' => $kind,
				'stage' => $stage,
				'text' => $text !== '' ? $text : self::defaultText($kind),
				'started' => $started,
				'elapsed' => $started > 0 ? max(0, time() - $started) : 0,
				'restorestage' => $stages['restorestage'],
				'backupstage' => $stages['backupstage'],
			);
		}
		if ($doing && !$alive) {
			self::finish($account, 'program_interrupted', 'The restore or backup stopped before it finished.');
			if ($kind === 'backup' && ($stages['backupstage'] === 'doing' || $stages['backupstage'] === '')) {
				self::writeStage($account, 'backupstage', 'program_interrupted');
				$stages['backupstage'] = 'program_interrupted';
			}
			if ($kind !== 'backup' && ($stages['restorestage'] === 'doing' || $stages['restorestage'] === '')) {
				self::writeStage($account, 'restorestage', 'program_interrupted');
				$stages['restorestage'] = 'program_interrupted';
			}

			return array(
				'ok' => true,
				'running' => false,
				'interrupted' => true,
				'kind' => $kind,
				'stage' => 'program_interrupted',
				'text' => 'The restore or backup stopped before it finished.',
				'started' => $started,
				'elapsed' => $started > 0 ? max(0, time() - $started) : 0,
				'restorestage' => $stages['restorestage'],
				'backupstage' => $stages['backupstage'],
			);
		}
		// SQLite still says doing after a crash that never wrote a job file.
		if ($stages['restorestage'] === 'doing' || $stages['backupstage'] === 'doing') {
			$lockAlive = self::restoreLockAlive($account) || self::backupLockAlive($account);
			if ($lockAlive) {
				$kind = $stages['restorestage'] === 'doing' ? 'restore' : 'backup';

				return array(
					'ok' => true,
					'running' => true,
					'interrupted' => false,
					'kind' => $kind,
					'stage' => 'doing',
					'text' => self::defaultText($kind),
					'started' => 0,
					'elapsed' => 0,
					'restorestage' => $stages['restorestage'],
					'backupstage' => $stages['backupstage'],
				);
			}
		}

		return array(
			'ok' => true,
			'running' => false,
			'interrupted' => $stage === 'program_interrupted',
			'kind' => $kind,
			'stage' => $stage !== '' ? $stage : ($stages['restorestage'] !== '' ? $stages['restorestage'] : $stages['backupstage']),
			'text' => $text,
			'started' => $started,
			'elapsed' => $started > 0 ? max(0, time() - $started) : 0,
			'restorestage' => $stages['restorestage'],
			'backupstage' => $stages['backupstage'],
		);
	}

	public static function defaultText(string $kind): string
	{
		if ($kind === 'backup') {
			return 'Running backup...';
		}
		if ($kind === 'extract') {
			return 'Reading backup...';
		}

		return 'Restoring...';
	}

	/** @return array{restorestage:string,backupstage:string} */
	public static function readStages(string $account): array
	{
		$out = array('restorestage' => '', 'backupstage' => '');
		$pdo = self::panelPdo();
		if (!$pdo instanceof PDO) {
			return $out;
		}
		$account = self::accountName($account);
		$nname = 'client-' . $account;
		try {
			$st = $pdo->prepare('SELECT restorestage, backupstage FROM lxbackup WHERE nname = ? OR parent_clname = ? LIMIT 1');
			$st->execute(array($nname, $nname));
			$row = $st->fetch(PDO::FETCH_ASSOC);
			if (is_array($row)) {
				$out['restorestage'] = trim((string) ($row['restorestage'] ?? ''));
				$out['backupstage'] = trim((string) ($row['backupstage'] ?? ''));
			}
		} catch (Throwable $e) {
			return $out;
		}

		return $out;
	}

	public static function writeStage(string $account, string $column, string $value): void
	{
		if ($column !== 'restorestage' && $column !== 'backupstage') {
			return;
		}
		$pdo = self::panelPdo();
		if (!$pdo instanceof PDO) {
			return;
		}
		$account = self::accountName($account);
		$nname = 'client-' . $account;
		try {
			$st = $pdo->prepare('UPDATE lxbackup SET ' . $column . ' = ? WHERE nname = ? OR parent_clname = ?');
			$st->execute(array($value, $nname, $nname));
		} catch (Throwable $e) {
			// status poll must not throw
		}
	}

	private static function restoreLockAlive(string $account): bool
	{
		return self::lockPidAlive('client-' . self::accountName($account) . '.restore');
	}

	private static function backupLockAlive(string $account): bool
	{
		return self::lockPidAlive('client-' . self::accountName($account) . '.backup');
	}

	private static function lockPidAlive(string $file): bool
	{
		$root = self::programRoot();
		$path = $root . '/pid/' . basename($file);
		if (!is_file($path)) {
			return false;
		}
		$pid = (int) trim((string) @file_get_contents($path));

		return self::pidAlive($pid);
	}

	public static function programRoot(): string
	{
		global $sgbl;
		if (is_object($sgbl) && isset($sgbl->__path_program_root) && is_string($sgbl->__path_program_root)
			&& $sgbl->__path_program_root !== '') {
			return rtrim($sgbl->__path_program_root, '/');
		}
		$env = getenv('KLOXO_ROOT');
		if (is_string($env) && $env !== '' && !str_contains($env, "\0")) {
			return rtrim($env, '/');
		}

		return dirname(__DIR__, 3);
	}

	private static function panelPdo(): ?PDO
	{
		if (!class_exists('KloxoSqlite', false)) {
			$sqlite = __DIR__ . '/kloxo_sqlite.php';
			if (is_file($sqlite)) {
				require_once $sqlite;
			}
		}
		if (!class_exists('KloxoSqlite', false)) {
			return null;
		}
		$path = '/var/lib/kloxo/panel.sqlite';
		$env = getenv('KLOXO_VAR_LIB');
		if (is_string($env) && $env !== '' && !str_contains($env, "\0")) {
			$path = rtrim($env, '/') . '/panel.sqlite';
		}
		if (!is_readable($path)) {
			return null;
		}
		try {
			return KloxoSqlite::open($path);
		} catch (Throwable $e) {
			return null;
		}
	}

	/** @return array<string,mixed> */
	private static function readFile(string $path): array
	{
		if ($path === '' || !is_file($path) || !is_readable($path)) {
			return array();
		}
		$raw = @file_get_contents($path);
		if (!is_string($raw) || $raw === '') {
			return array();
		}
		$got = json_decode($raw, true);

		return is_array($got) ? $got : array();
	}

	private static function token(string $s): string
	{
		$s = strtolower(trim($s));
		if ($s === '' || preg_match('/^[a-z0-9._-]{1,40}$/', $s) !== 1) {
			return 'doing';
		}

		return $s;
	}

	private static function clip(string $s, int $max): string
	{
		$s = trim(preg_replace('/\s+/', ' ', $s) ?? $s);
		if (strlen($s) > $max) {
			return substr($s, 0, $max);
		}

		return $s;
	}
}
