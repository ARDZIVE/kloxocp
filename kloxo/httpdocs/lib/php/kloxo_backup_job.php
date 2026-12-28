<?php

declare(strict_types=1);

/**
 * Live Backup / Restore job status. Restore runs in the background; this file
 * is the server's answer for the current step, percent and remaining time,
 * including after the user leaves the page and comes back.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoBackupJob
{
	public const FILE = '.kloxo-job.json';

	/** Tests point the job directory at a temp folder. */
	public static string $dirOverride = '';

	/** Account whose restore is running in this process. */
	public static string $liveAccount = '';

	public static function accountName(string $accountOrLxbackup): string
	{
		if (!class_exists('KloxoBackup', false)) {
			require_once __DIR__ . '/kloxo_backup.php';
		}

		return KloxoBackup::clientAccountName($accountOrLxbackup);
	}

	/**
	 * Ordered restore steps and their share of the estimate.
	 *
	 * @return array<string,array{label:string,weight:int}>
	 */
	public static function restoreSteps(): array
	{
		return array(
			'extract' => array('label' => 'Unpacking the archive', 'weight' => 25),
			'records' => array('label' => 'Writing account records', 'weight' => 12),
			'files' => array('label' => 'Restoring website files', 'weight' => 18),
			'databases' => array('label' => 'Importing databases', 'weight' => 18),
			'mail' => array('label' => 'Restoring mailboxes', 'weight' => 15),
			'extras' => array('label' => 'Restoring certificates and extras', 'weight' => 4),
			'services' => array('label' => 'Applying web, DNS and mail', 'weight' => 6),
			'finish' => array('label' => 'Finishing', 'weight' => 2),
		);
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
	 * @param array<string,mixed> $job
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
		$pid = array_key_exists('pid', $job)
			? (int) $job['pid']
			: (int) ($prev['pid'] ?? (function_exists('posix_getpid') ? posix_getpid() : getmypid()));
		$out = array(
			'account' => self::accountName($account),
			'kind' => self::token((string) ($job['kind'] ?? ($prev['kind'] ?? 'restore'))),
			'stage' => self::token((string) ($job['stage'] ?? 'doing')),
			'text' => self::clip((string) ($job['text'] ?? ($prev['text'] ?? 'Working...')), 160),
			'pid' => $pid > 0 ? $pid : 0,
			'started' => $started,
			'updated' => $now,
			'step' => self::stepToken((string) ($job['step'] ?? ($prev['step'] ?? ''))),
			'detail' => self::clip((string) ($job['detail'] ?? ($prev['detail'] ?? '')), 160),
			'step_index' => isset($job['step_index']) ? (int) $job['step_index'] : (int) ($prev['step_index'] ?? 0),
			'step_total' => isset($job['step_total']) ? (int) $job['step_total'] : (int) ($prev['step_total'] ?? 0),
			'percent' => self::clampPercent(isset($job['percent']) ? (int) $job['percent'] : (int) ($prev['percent'] ?? 0)),
			'eta' => isset($job['eta']) ? max(0, (int) $job['eta']) : (int) ($prev['eta'] ?? 0),
			'bytes' => isset($job['bytes']) ? max(0, (int) $job['bytes']) : (int) ($prev['bytes'] ?? 0),
			'step_started' => isset($job['step_started']) ? (int) $job['step_started'] : (int) ($prev['step_started'] ?? $started),
			'item' => isset($job['item']) ? max(0, (int) $job['item']) : (int) ($prev['item'] ?? 0),
			'items' => isset($job['items']) ? max(0, (int) $job['items']) : (int) ($prev['items'] ?? 0),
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

	public static function beginRestore(string $account, string $file = '', int $bytes = 0): void
	{
		$account = self::accountName($account);
		if ($account === '') {
			return;
		}
		self::$liveAccount = $account;
		if ($bytes < 1 && $file !== '' && is_file($file)) {
			$got = @filesize($file);
			$bytes = is_int($got) ? $got : 0;
		}
		self::write($account, array(
			'kind' => 'restore',
			'stage' => 'doing',
			'text' => 'Starting restore...',
			'pid' => 0,
			'started' => time(),
			'step' => 'extract',
			'detail' => $file !== '' ? basename($file) : '',
			'bytes' => $bytes,
			'percent' => 0,
			'eta' => self::guessEta($bytes, 0),
			'step_started' => time(),
			'item' => 0,
			'items' => 0,
			'step_index' => 1,
			'step_total' => count(self::restoreSteps()),
		));
	}

	public static function progress(string $account, string $step, string $detail = '', int $item = 0, int $items = 0): void
	{
		$account = self::accountName($account);
		$steps = self::restoreSteps();
		if ($account === '' || !isset($steps[$step])) {
			return;
		}
		$cur = self::read($account);
		if ($cur === array()) {
			self::beginRestore($account);
			$cur = self::read($account);
		}
		$ids = array_keys($steps);
		$index = (int) array_search($step, $ids, true);
		$base = 0;
		for ($i = 0; $i < $index; $i++) {
			$base += (int) $steps[$ids[$i]]['weight'];
		}
		$weight = (int) $steps[$step]['weight'];
		$frac = 0.0;
		if ($items > 0) {
			$frac = min(1.0, max(0.0, $item / $items));
		}
		$percent = (int) round($base + ($weight * $frac));
		if ($percent < 1 && $step !== 'extract') {
			$percent = max(1, $base);
		}
		$label = (string) $steps[$step]['label'];
		$text = $detail !== '' ? ($label . ': ' . $detail) : $label;
		$prevStep = (string) ($cur['step'] ?? '');
		self::write($account, array(
			'kind' => 'restore',
			'stage' => 'doing',
			'text' => $text,
			'pid' => (int) ($cur['pid'] ?? 0),
			'started' => (int) ($cur['started'] ?? time()),
			'step' => $step,
			'detail' => $detail,
			'step_index' => $index + 1,
			'step_total' => count($steps),
			'percent' => $percent,
			'eta' => 0,
			'bytes' => (int) ($cur['bytes'] ?? 0),
			'step_started' => $prevStep === $step ? (int) ($cur['step_started'] ?? time()) : time(),
			'item' => $item,
			'items' => $items,
		));
	}

	public static function live(string $step, string $detail = '', int $item = 0, int $items = 0): void
	{
		if (self::$liveAccount === '') {
			return;
		}
		self::progress(self::$liveAccount, $step, $detail, $item, $items);
	}

	public static function touch(string $account, ?int $pid = null): void
	{
		$cur = self::read($account);
		if ($cur === array() || (($cur['stage'] ?? '') !== 'doing' && ($cur['stage'] ?? '') !== 'extract')) {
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
		$done = str_starts_with(trim($stage), 'done') || $stage === 'ready';
		self::write($account, array(
			'kind' => (string) ($cur['kind'] ?? 'restore'),
			'stage' => $stage !== '' ? $stage : 'done',
			'text' => $text !== '' ? $text : (string) ($cur['text'] ?? ''),
			'pid' => 0,
			'started' => (int) ($cur['started'] ?? time()),
			'step' => $done ? 'finish' : (string) ($cur['step'] ?? ''),
			'detail' => (string) ($cur['detail'] ?? ''),
			'step_index' => $done ? count(self::restoreSteps()) : (int) ($cur['step_index'] ?? 0),
			'step_total' => count(self::restoreSteps()),
			'percent' => $done ? 100 : (int) ($cur['percent'] ?? 0),
			'eta' => 0,
			'bytes' => (int) ($cur['bytes'] ?? 0),
			'step_started' => (int) ($cur['step_started'] ?? time()),
			'item' => (int) ($cur['item'] ?? 0),
			'items' => (int) ($cur['items'] ?? 0),
		));
		if (self::$liveAccount === self::accountName($account)) {
			self::$liveAccount = '';
		}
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
	 * Status for the Backup page and the wait modal.
	 *
	 * @return array<string,mixed>
	 */
	public static function status(string $account): array
	{
		$account = self::accountName($account);
		$empty = self::emptyStatus($account !== '');
		if ($account === '') {
			return $empty;
		}
		$job = self::read($account);
		$stages = self::readStages($account);
		$empty['restorestage'] = $stages['restorestage'];
		$empty['backupstage'] = $stages['backupstage'];
		$queued = false;
		$queueFile = __DIR__ . '/kloxo_backup_queue.php';
		if (!class_exists('KloxoBackupQueue', false) && is_file($queueFile)) {
			require_once $queueFile;
		}
		if (class_exists('KloxoBackupQueue', false)) {
			$queued = KloxoBackupQueue::isPending($account);
		}
		$stage = (string) ($job['stage'] ?? '');
		if ($queued && $stage !== 'doing' && $stage !== 'extract') {
			$text = class_exists('KloxoBackupQueue', false)
				? KloxoBackupQueue::pendingMessage($account)
				: 'A scheduled backup will be done shortly during the day.';
			$empty['scheduled'] = true;
			$empty['kind'] = 'backup';
			$empty['stage'] = 'scheduled';
			$empty['text'] = $text;
			$empty['backupstage'] = $stages['backupstage'] !== '' ? $stages['backupstage'] : 'scheduled';

			return $empty;
		}
		$pid = (int) ($job['pid'] ?? 0);
		$started = (int) ($job['started'] ?? 0);
		$updated = (int) ($job['updated'] ?? 0);
		$kind = (string) ($job['kind'] ?? '');
		$text = (string) ($job['text'] ?? '');
		$alive = self::pidAlive($pid);
		$doing = ($stage === 'doing' || $stage === 'extract');
		$starting = ($doing && $pid < 1 && $updated > 0 && (time() - $updated) < 90);
		if ($doing && ($alive || $starting)) {
			return self::withProgress(array(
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
			), $job, true);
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

			return self::withProgress(array(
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
			), $job, false);
		}
		// SQLite still says doing after a crash that never wrote a job file.
		if ($stages['restorestage'] === 'doing' || $stages['backupstage'] === 'doing') {
			$lockAlive = self::restoreLockAlive($account) || self::backupLockAlive($account);
			if ($lockAlive) {
				$kind = $stages['restorestage'] === 'doing' ? 'restore' : 'backup';

				return self::withProgress(array(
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
				), $job, true);
			}
		}

		return self::withProgress(array(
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
		), $job, false);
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

	public static function guessEta(int $bytes, int $percent): int
	{
		$unpack = $bytes > 0 ? (int) max(8, (int) ceil($bytes / (25 * 1024 * 1024))) : 20;
		$rest = 40;
		$total = $unpack + $rest;
		if ($percent >= 100) {
			return 0;
		}
		if ($percent <= 0) {
			return $total;
		}

		return (int) max(1, (int) round($total * (100 - $percent) / 100));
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

	/** @return array<string,mixed> */
	private static function emptyStatus(bool $ok): array
	{
		return array(
			'ok' => $ok,
			'running' => false,
			'interrupted' => false,
			'kind' => '',
			'stage' => '',
			'text' => '',
			'started' => 0,
			'elapsed' => 0,
			'restorestage' => '',
			'backupstage' => '',
			'scheduled' => false,
			'step' => '',
			'detail' => '',
			'step_index' => 0,
			'step_total' => 0,
			'percent' => 0,
			'eta' => 0,
			'bytes' => 0,
			'steps' => array(),
		);
	}

	/**
	 * @param array<string,mixed> $status
	 * @param array<string,mixed> $job
	 * @return array<string,mixed>
	 */
	private static function withProgress(array $status, array $job, bool $running): array
	{
		$kind = (string) ($status['kind'] ?? '');
		$step = (string) ($job['step'] ?? '');
		$percent = (int) ($job['percent'] ?? 0);
		$bytes = (int) ($job['bytes'] ?? 0);
		$elapsed = (int) ($status['elapsed'] ?? 0);
		$stepStarted = (int) ($job['step_started'] ?? 0);
		if ($running && $kind === 'restore' && $step === 'extract' && $percent < 24) {
			$est = $bytes > 0 ? (int) max(8, (int) ceil($bytes / (25 * 1024 * 1024))) : 20;
			$spent = $stepStarted > 0 ? max(0, time() - $stepStarted) : $elapsed;
			$frac = min(0.92, $est > 0 ? ($spent / $est) : 0);
			$percent = max($percent, (int) round(25 * $frac));
		}
		if (!$running && (str_starts_with((string) ($status['stage'] ?? ''), 'done')
			|| (string) ($status['stage'] ?? '') === 'ready')) {
			$percent = 100;
		}
		$eta = 0;
		if ($running) {
			if ($percent >= 3 && $elapsed >= 4) {
				$eta = (int) max(1, (int) round($elapsed * (100 - $percent) / max($percent, 1)));
			} else {
				$eta = self::guessEta($bytes, $percent);
			}
		}
		$status['step'] = $step;
		$status['detail'] = (string) ($job['detail'] ?? '');
		$status['step_index'] = (int) ($job['step_index'] ?? 0);
		$status['step_total'] = (int) ($job['step_total'] ?? count(self::restoreSteps()));
		$status['percent'] = self::clampPercent($percent);
		$status['eta'] = $eta;
		$status['bytes'] = $bytes;
		$status['steps'] = self::stepView($step, $running, (string) ($status['stage'] ?? ''));

		return $status;
	}

	/**
	 * @return list<array{id:string,label:string,state:string}>
	 */
	private static function stepView(string $current, bool $running, string $stage): array
	{
		$out = array();
		$seen = false;
		$doneAll = !$running && (str_starts_with($stage, 'done') || $stage === 'ready');
		foreach (self::restoreSteps() as $id => $info) {
			$state = 'pending';
			if ($doneAll) {
				$state = 'done';
			} elseif ($id === $current) {
				$state = $running ? 'doing' : 'done';
				$seen = true;
			} elseif (!$seen && $current !== '') {
				$state = 'done';
			}
			$out[] = array(
				'id' => $id,
				'label' => (string) $info['label'],
				'state' => $state,
			);
		}

		return $out;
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

	private static function stepToken(string $s): string
	{
		$s = strtolower(trim($s));
		if ($s === '' || preg_match('/^[a-z0-9._-]{1,40}$/', $s) !== 1) {
			return '';
		}

		return $s;
	}

	private static function clampPercent(int $n): int
	{
		if ($n < 0) {
			return 0;
		}
		if ($n > 100) {
			return 100;
		}

		return $n;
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
