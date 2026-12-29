<?php
declare(strict_types=1);

/**
 * Detect a cPanel account backup and convert it into a Kloxo restore archive.
 * Restore From File then uses the existing Kloxo unpack / records / files /
 * databases / mail path.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoCpanelException extends RuntimeException
{
}

final class KloxoCpanel
{
	/** @var list<string> */
	public static array $notes = array();

	/**
	 * @return array{format:string,user:string,root:string,detail:string}
	 */
	public static function detect(string $archive): array
	{
		$empty = array('format' => 'unknown', 'user' => '', 'root' => '', 'detail' => '');
		if ($archive === '' || !is_file($archive) || !is_readable($archive)) {
			$empty['detail'] = 'archive missing';

			return $empty;
		}
		if (!class_exists('KloxoBackup', false)) {
			include_once __DIR__ . '/kloxo_backup.php';
		}
		$state = self::emptyDetectState();
		try {
			KloxoBackup::eachArchiveMember($archive, static function (array $row) use (&$state): bool {
				$name = isset($row['name']) ? (string) $row['name'] : '';
				if ($name === '' || !self::safeMember($name)) {
					$state['unsafe'] = true;

					return false;
				}
				self::noteMember($state, $name);

				return true;
			});
		} catch (Throwable $e) {
			$empty['detail'] = $e->getMessage();

			return $empty;
		}
		if (!empty($state['unsafe'])) {
			$empty['detail'] = 'unsafe archive member';

			return $empty;
		}

		return self::detectFromState($state);
	}

	public static function hasKloxoMetadata(string $archive): bool
	{
		if ($archive === '' || !is_file($archive)) {
			return false;
		}
		if (!class_exists('KloxoBackup', false)) {
			include_once __DIR__ . '/kloxo_backup.php';
		}
		$tmp = self::scratchDir($archive, 'kloxo-meta-');
		if ($tmp === '') {
			return false;
		}
		try {
			KloxoBackup::extractArchive($archive, $tmp, array('kloxo.file', 'lxadmin.file'));
			foreach (array('kloxo.file', 'lxadmin.file') as $need) {
				if (is_file($tmp . '/' . $need)) {
					return true;
				}
			}
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS)
			);
			foreach ($it as $f) {
				if ($f instanceof SplFileInfo && $f->isFile()
					&& ($f->getFilename() === 'kloxo.file' || $f->getFilename() === 'lxadmin.file')) {
					return true;
				}
			}
		} catch (Throwable $e) {
			return false;
		} finally {
			self::removeTree($tmp);
		}

		return false;
	}

	/**
	 * @param list<string> $names
	 * @return array{format:string,user:string,root:string,detail:string}
	 */
	public static function detectFromMembers(array $names): array
	{
		$state = self::emptyDetectState();
		foreach ($names as $raw) {
			if (!self::safeMember((string) $raw)) {
				return array('format' => 'unknown', 'user' => '', 'root' => '', 'detail' => 'unsafe archive member');
			}
			self::noteMember($state, (string) $raw);
		}

		return self::detectFromState($state);
	}

	/** @return array{kloxo:bool,homedir:bool,cp:bool,userdata:bool,mysql:bool,root:string,user:string,unsafe:bool} */
	private static function emptyDetectState(): array
	{
		return array(
			'kloxo' => false,
			'homedir' => false,
			'cp' => false,
			'userdata' => false,
			'mysql' => false,
			'root' => '',
			'user' => '',
			'unsafe' => false,
		);
	}

	/**
	 * @param array{kloxo:bool,homedir:bool,cp:bool,userdata:bool,mysql:bool,root:string,user:string,unsafe:bool} $state
	 */
	private static function noteMember(array &$state, string $raw): void
	{
		$name = self::normMember($raw);
		if ($name === '') {
			return;
		}
		$base = basename($name);
		if ($base === 'kloxo.file' || $base === 'lxadmin.file') {
			$state['kloxo'] = true;
		}
		if ($name === 'homedir' || str_starts_with($name, 'homedir/')
			|| str_contains($name, '/homedir/') || str_ends_with($name, '/homedir')) {
			$state['homedir'] = true;
		}
		if (preg_match('#(?:^|/)cp/([^/]+)$#', $name, $m) === 1) {
			$state['cp'] = true;
			$state['user'] = $state['user'] !== '' ? $state['user'] : $m[1];
		}
		if ($name === 'userdata' || str_starts_with($name, 'userdata/')
			|| str_contains($name, '/userdata/')) {
			$state['userdata'] = true;
		}
		if ($name === 'mysql' || str_starts_with($name, 'mysql/')
			|| str_contains($name, '/mysql/') || $base === 'mysql.sql') {
			$state['mysql'] = true;
		}
		if ($state['root'] === '' && preg_match('#^(cpmove-[A-Za-z0-9._-]+|backup-[^/]+)/#', $name, $m) === 1) {
			$state['root'] = $m[1];
			if ($state['user'] === '' && str_starts_with($state['root'], 'cpmove-')) {
				$state['user'] = substr($state['root'], 7);
			}
		}
	}

	/**
	 * @param array{kloxo:bool,homedir:bool,cp:bool,userdata:bool,mysql:bool,root:string,user:string,unsafe:bool} $state
	 * @return array{format:string,user:string,root:string,detail:string}
	 */
	private static function detectFromState(array $state): array
	{
		if (!empty($state['kloxo'])) {
			return array('format' => 'kloxo', 'user' => '', 'root' => '', 'detail' => 'Kloxo backup');
		}
		if (!empty($state['homedir']) && (!empty($state['cp']) || !empty($state['userdata']) || !empty($state['mysql']))) {
			return array(
				'format' => 'cpanel',
				'user' => (string) $state['user'],
				'root' => (string) $state['root'],
				'detail' => 'cPanel account backup',
			);
		}

		return array('format' => 'unknown', 'user' => '', 'root' => (string) $state['root'], 'detail' => 'unrecognised backup');
	}

	/**
	 * If $archive is cPanel, write a Kloxo pack and return that path.
	 * A Kloxo archive is returned unchanged.
	 *
	 * @param object|null $client Destination client being restored onto.
	 */
	public static function prepareRestoreArchive(string $archive, $client = null): string
	{
		self::$notes = array();
		if (self::hasKloxoMetadata($archive)) {
			return $archive;
		}
		$got = self::detect($archive);
		if (($got['format'] ?? '') === 'kloxo') {
			return $archive;
		}
		if (($got['format'] ?? '') !== 'cpanel') {
			throw new KloxoCpanelException(
				'This archive is not a Kloxo or cPanel backup'
				. (($got['detail'] ?? '') !== '' ? ' (' . $got['detail'] . ')' : '')
			);
		}
		$dir = dirname($archive);
		$base = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($archive)) ?: 'cpanel';
		$who = (is_object($client) && isset($client->nname)) ? (string) $client->nname : 'account';
		$who = preg_replace('/[^A-Za-z0-9._-]+/', '_', $who) ?: 'account';
		$out = $dir . '/cpanel-converted-' . $who . '-' . $base . '.tgz';
		if (is_file($out) && (int) @filemtime($out) >= (int) @filemtime($archive)
			&& (int) @filesize($out) > 24 && self::hasKloxoMetadata($out)) {
			return $out;
		}
		self::convert($archive, $out, $client);

		return $out;
	}

	/**
	 * @param object|null $client
	 * @return array<string,mixed>
	 */
	public static function convert(string $archive, string $destTgz, $client = null): array
	{
		if (!class_exists('KloxoBackup', false)) {
			include_once __DIR__ . '/kloxo_backup.php';
		}
		$work = self::scratchDir($archive, 'kloxo-cpanel-');
		$extract = $work . '/extract';
		$pack = $work . '/pack';
		if ($work === '' || !@mkdir($extract, 0700, true) || !@mkdir($pack, 0700, true)) {
			if ($work !== '') {
				self::removeTree($work);
			}
			throw new KloxoCpanelException('could not create convert directory');
		}
		try {
			KloxoBackup::extractArchive($archive, $extract);
			$root = self::findPackRoot($extract);
			$inv = self::readInventory($root);
			$id = (string) time();
			$clientName = (is_object($client) && isset($client->nname) && (string) $client->nname !== '')
				? (string) $client->nname
				: ($inv['user'] !== '' ? $inv['user'] : 'account');
			self::stageHome($root, $pack, $inv, $clientName, $id);
			self::stageDatabases($root, $pack, $inv, $id);
			self::stageMail($root, $pack, $inv, $id);
			self::writeMeta($pack, $inv, $client, $clientName, $id);
			self::packDir($pack, $destTgz);
			$inv['converted'] = $destTgz;
			$inv['backupid'] = $id;
			$inv['notes'] = self::$notes;

			return $inv;
		} finally {
			self::removeTree($work);
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function readInventory(string $root): array
	{
		$root = rtrim($root, '/');
		if ($root === '' || !is_dir($root)) {
			throw new KloxoCpanelException('cPanel pack root missing');
		}
		$user = '';
		$cp = self::firstCpFile($root);
		$cfg = $cp !== '' ? self::parseCpFile($cp) : array();
		if ($cp !== '') {
			$user = basename($cp);
		}
		if ($user === '' && isset($cfg['USER'])) {
			$user = (string) $cfg['USER'];
		}
		$main = '';
		if (isset($cfg['DNS']) && self::isDomain((string) $cfg['DNS'])) {
			$main = strtolower((string) $cfg['DNS']);
		}
		$domains = array();
		if ($main !== '') {
			$domains[$main] = array('name' => $main, 'docroot' => 'public_html', 'type' => 'main');
		}
		foreach (self::userdataDomains($root . '/userdata') as $name => $row) {
			$domains[$name] = $row;
			if ($main === '' && ($row['type'] ?? '') === 'main') {
				$main = $name;
			}
		}
		if ($main === '' && $domains !== array()) {
			$main = (string) array_key_first($domains);
		}
		if ($main !== '' && !isset($domains[$main])) {
			$domains[$main] = array('name' => $main, 'docroot' => 'public_html', 'type' => 'main');
		}
		$mail = self::readMailboxes($root, array_keys($domains));
		$dbs = self::readDatabases($root);

		return array(
			'user' => $user,
			'main' => $main,
			'domains' => array_values($domains),
			'mail' => $mail,
			'databases' => $dbs,
			'config' => $cfg,
		);
	}

	public static function findPackRoot(string $extract): string
	{
		if (is_dir($extract . '/homedir') || is_file($extract . '/mysql.sql')) {
			return $extract;
		}
		foreach ((array) @scandir($extract) as $name) {
			if (!is_string($name) || $name === '.' || $name === '..') {
				continue;
			}
			$cand = $extract . '/' . $name;
			if (is_dir($cand) && (is_dir($cand . '/homedir') || is_dir($cand . '/cp') || is_dir($cand . '/userdata'))) {
				return $cand;
			}
		}

		throw new KloxoCpanelException('cPanel pack has no homedir');
	}

	/** @return array<string,string> */
	public static function parseCpFile(string $file): array
	{
		$out = array();
		$raw = @file($file, FILE_IGNORE_NEW_LINES);
		if (!is_array($raw)) {
			return $out;
		}
		foreach ($raw as $line) {
			$line = trim((string) $line);
			if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
				continue;
			}
			[$k, $v] = explode('=', $line, 2);
			$k = strtoupper(trim($k));
			if ($k !== '') {
				$out[$k] = trim($v);
			}
		}

		return $out;
	}

	private static function writeMeta(string $pack, array $inv, $client, string $clientName, string $id): void
	{
		$domains = array();
		foreach ((array) ($inv['domains'] ?? array()) as $row) {
			if (is_array($row) && isset($row['name'])) {
				$domains[] = (string) $row['name'];
			}
		}
		$env = array(
			'version' => 1,
			'created' => time(),
			'scope' => 'client',
			'name' => $clientName,
			'domains' => $domains,
			'source' => 'cpanel',
			'cpanel_user' => (string) ($inv['user'] ?? ''),
		);
		if (class_exists('KloxoBackup', false)) {
			KloxoBackup::writeEnvironment($pack, $env);
		} else {
			file_put_contents($pack . '/kloxo.env.json', json_encode($env) . "\n");
		}
		file_put_contents(
			$pack . '/cpanel-inventory.json',
			json_encode($inv, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
		);
		if (self::$notes !== array()) {
			file_put_contents($pack . '/cpanel-notes.txt', implode("\n", self::$notes) . "\n");
		}
		if (!class_exists('Remote') || !class_exists('Client') || !is_object($client)) {
			return;
		}
		$ob = self::buildClientTree($client, $inv);
		$rem = new Remote();
		$rem->version = '10.1';
		$rem->ddate = (int) $id;
		$rem->bobject = $ob;
		$raw = serialize($rem);
		file_put_contents($pack . '/kloxo.file', $raw);
		file_put_contents($pack . '/kloxo.metadata', $raw);
	}

	/**
	 * @param object $client
	 * @return object
	 */
	private static function buildClientTree($client, array $inv)
	{
		if (method_exists($client, 'get')) {
			$client->get();
		}
		if (method_exists($client, 'getList')) {
			$client->getList('domain');
			$client->getList('mysqldb');
		}
		$parentCl = method_exists($client, 'getClName') ? (string) $client->getClName() : ('client-' . $client->nname);
		$user = isset($client->username) && (string) $client->username !== ''
			? (string) $client->username : (string) $client->nname;
		foreach ((array) ($inv['domains'] ?? array()) as $row) {
			if (!is_array($row)) {
				continue;
			}
			$name = strtolower((string) ($row['name'] ?? ''));
			if ($name === '' || !self::isDomain($name)) {
				continue;
			}
			if (isset($client->domain_l[$name]) && is_object($client->domain_l[$name])) {
				$dom = $client->domain_l[$name];
			} else {
				$dom = new Domain(null, 'localhost', $name);
				if (method_exists($dom, 'initThisDef')) {
					$dom->initThisDef();
				}
				$dom->nname = $name;
				$dom->parent_clname = $parentCl;
				$dom->syncserver = 'localhost';
				$dom->username = $user;
				$dom->docroot = $name;
				$dom->ttype = (($row['type'] ?? '') === 'addon') ? 'forward' : 'virtual';
				$dom->dtype = 'domain';
				$client->addToList('domain', $dom);
			}
			self::attachMail($dom, $inv, $name, $parentCl);
		}
		foreach ((array) ($inv['databases'] ?? array()) as $db) {
			if (!is_array($db)) {
				continue;
			}
			$dbname = strtolower((string) ($db['name'] ?? ''));
			if ($dbname === '' || !KloxoBackup::dbIdent($dbname)) {
				self::$notes[] = 'skipped database ' . $dbname;
				continue;
			}
			if (isset($client->mysqldb_l[$dbname]) && is_object($client->mysqldb_l[$dbname])) {
				continue;
			}
			$obj = new mysqldb(null, 'localhost', $dbname);
			if (method_exists($obj, 'initThisDef')) {
				$obj->initThisDef();
			}
			$obj->nname = $dbname;
			$obj->dbname = $dbname;
			$obj->username = substr((string) ($db['user'] ?? $dbname), 0, 15);
			$obj->dbpassword = (string) ($db['password'] ?? self::randomPass());
			$obj->dbtype = 'mysql';
			$obj->syncserver = 'localhost';
			$obj->parent_clname = $parentCl;
			$client->addToList('mysqldb', $obj);
		}
		if (self::$notes === array() || !in_array('Set mailbox and database passwords after restore.', self::$notes, true)) {
			self::$notes[] = 'Set mailbox and database passwords after restore.';
		}

		return $client;
	}

	private static function attachMail($dom, array $inv, string $domain, string $parentCl): void
	{
		$boxes = array();
		foreach ((array) ($inv['mail'] ?? array()) as $box) {
			if (is_array($box) && strtolower((string) ($box['domain'] ?? '')) === $domain) {
				$boxes[] = $box;
			}
		}
		if ($boxes === array()) {
			return;
		}
		if (!isset($dom->mmail_o) || !is_object($dom->mmail_o)) {
			$m = new Mmail(null, 'localhost', $domain);
			if (method_exists($m, 'initThisDef')) {
				$m->initThisDef();
			}
			$m->nname = $domain;
			$m->parent_clname = method_exists($dom, 'getClName') ? (string) $dom->getClName() : ('domain-' . $domain);
			$m->syncserver = 'localhost';
			$dom->mmail_o = $m;
		}
		$mmail = $dom->mmail_o;
		if (method_exists($mmail, 'getList')) {
			$mmail->getList('mailaccount');
		}
		foreach ($boxes as $box) {
			$local = strtolower((string) ($box['user'] ?? ''));
			if ($local === '') {
				continue;
			}
			$nname = $local . '@' . $domain;
			if (isset($mmail->mailaccount_l[$nname]) && is_object($mmail->mailaccount_l[$nname])) {
				continue;
			}
			$acc = new Mailaccount(null, 'localhost', $nname);
			if (method_exists($acc, 'initThisDef')) {
				$acc->initThisDef();
			}
			$acc->nname = $nname;
			$acc->parent_clname = method_exists($mmail, 'getClName') ? (string) $mmail->getClName() : ('mmail-' . $domain);
			$acc->syncserver = 'localhost';
			$pass = self::randomPass();
			$acc->password = $pass;
			if (property_exists($acc, 'realpass') || !isset($acc->realpass)) {
				$acc->realpass = $pass;
			}
			$mmail->addToList('mailaccount', $acc);
		}
	}

	private static function stageHome(string $root, string $pack, array $inv, string $clientName, string $id): void
	{
		$home = $root . '/homedir';
		if (!is_dir($home)) {
			throw new KloxoCpanelException('cPanel homedir missing');
		}
		$stage = $pack . '/.home';
		@mkdir($stage, 0700, true);
		self::copyTree($home, $stage, array('mail'));
		foreach ((array) ($inv['domains'] ?? array()) as $row) {
			if (!is_array($row)) {
				continue;
			}
			$name = strtolower((string) ($row['name'] ?? ''));
			$doc = (string) ($row['docroot'] ?? '');
			if ($name === '' || $doc === '') {
				continue;
			}
			$src = self::homeDocroot($home, $doc);
			$dest = $stage . '/' . $name;
			if ($src !== '' && is_dir($src) && !is_dir($dest)) {
				self::copyTree($src, $dest, array());
			}
		}
		$tgz = $pack . '/' . $clientName . '-client-any-' . $id . '.tgz';
		self::tarCreate($tgz, $stage, self::dirNames($stage));
		self::removeTree($stage);
	}

	private static function stageDatabases(string $root, string $pack, array &$inv, string $id): void
	{
		$mysql = $root . '/mysql';
		$grantFile = is_file($root . '/mysql.sql') ? $root . '/mysql.sql' : '';
		$out = array();
		foreach ((array) ($inv['databases'] ?? array()) as $db) {
			if (!is_array($db)) {
				continue;
			}
			$name = strtolower((string) ($db['name'] ?? ''));
			$sql = (string) ($db['file'] ?? '');
			if ($name === '' || $sql === '' || !is_file($sql)) {
				continue;
			}
			$user = $name;
			$pass = self::randomPass();
			$grant = $grantFile !== '' ? self::grantForDatabase($grantFile, $name) : array('user' => '', 'password' => '');
			if ($grant['user'] !== '') {
				$user = $grant['user'];
				if ($grant['password'] !== '') {
					$pass = $grant['password'];
				}
			}
			$stage = $pack . '/.db-' . $name;
			@mkdir($stage, 0700, true);
			copy($sql, $stage . '/mysql-' . $name . '.dump');
			$tgz = $pack . '/' . $name . '-mysqldb-any-' . $id . '.tgz';
			self::tarCreate($tgz, $stage, array('mysql-' . $name . '.dump'));
			self::removeTree($stage);
			$out[] = array('name' => $name, 'user' => $user, 'password' => $pass, 'file' => $sql);
		}
		$inv['databases'] = $out;
		unset($mysql);
	}

	/** @return array{user:string,password:string} */
	private static function grantForDatabase(string $file, string $db): array
	{
		$empty = array('user' => '', 'password' => '');
		$fh = @fopen($file, 'r');
		if ($fh === false) {
			return $empty;
		}
		$pat = "/GRANT\\s+.+\\s+ON\\s+`?" . preg_quote($db, '/') . "`?\\.\\*\\s+TO\\s+'([^']+)'@[^ ]+\\s+IDENTIFIED BY(?: PASSWORD)?\\s+'([^']*)'/i";
		$carry = '';
		while (($line = fgets($fh)) !== false) {
			$carry .= $line;
			if (strlen($carry) > 8192) {
				$carry = substr($carry, -4096);
			}
			if (preg_match($pat, $carry, $m) === 1) {
				fclose($fh);
				$pass = (string) $m[2];
				if ($pass !== '' && $pass[0] === '*') {
					$pass = '';
				}

				return array('user' => (string) $m[1], 'password' => $pass);
			}
			if (str_ends_with(rtrim($carry), ';')) {
				$carry = '';
			}
		}
		fclose($fh);

		return $empty;
	}

	private static function stageMail(string $root, string $pack, array $inv, string $id): void
	{
		$mailRoot = $root . '/homedir/mail';
		if (!is_dir($mailRoot)) {
			return;
		}
		foreach ((array) ($inv['domains'] ?? array()) as $row) {
			if (!is_array($row)) {
				continue;
			}
			$domain = strtolower((string) ($row['name'] ?? ''));
			$src = $mailRoot . '/' . $domain;
			if ($domain === '' || !is_dir($src)) {
				continue;
			}
			$tgz = $pack . '/' . $domain . '-mmail-any-' . $id . '.tgz';
			self::tarCreate($tgz, $mailRoot, array($domain));
		}
	}

	/**
	 * @param list<string> $domains
	 * @return list<array{user:string,domain:string}>
	 */
	private static function readMailboxes(string $root, array $domains): array
	{
		$out = array();
		$seen = array();
		foreach ($domains as $domain) {
			$domain = strtolower((string) $domain);
			$passwd = $root . '/homedir/etc/' . $domain . '/passwd';
			if (is_file($passwd)) {
				foreach ((array) file($passwd, FILE_IGNORE_NEW_LINES) as $line) {
					$parts = explode(':', (string) $line);
					$user = strtolower(trim((string) ($parts[0] ?? '')));
					if ($user === '' || isset($seen[$user . '@' . $domain])) {
						continue;
					}
					$seen[$user . '@' . $domain] = true;
					$out[] = array('user' => $user, 'domain' => $domain);
				}
			}
			$mail = $root . '/homedir/mail/' . $domain;
			if (!is_dir($mail)) {
				continue;
			}
			foreach ((array) @scandir($mail) as $box) {
				if (!is_string($box) || $box === '.' || $box === '..' || $box[0] === '.') {
					continue;
				}
				$user = strtolower($box);
				if (isset($seen[$user . '@' . $domain])) {
					continue;
				}
				if (is_dir($mail . '/' . $box)) {
					$seen[$user . '@' . $domain] = true;
					$out[] = array('user' => $user, 'domain' => $domain);
				}
			}
		}

		return $out;
	}

	/** @return list<array{name:string,file:string}> */
	private static function readDatabases(string $root): array
	{
		$out = array();
		$dir = $root . '/mysql';
		if (!is_dir($dir)) {
			return $out;
		}
		foreach ((array) @scandir($dir) as $name) {
			if (!is_string($name) || !str_ends_with(strtolower($name), '.sql')) {
				continue;
			}
			$db = strtolower(substr($name, 0, -4));
			if ($db === '' || $db === 'mysql') {
				continue;
			}
			$out[] = array('name' => $db, 'file' => $dir . '/' . $name);
		}

		return $out;
	}

	/** @return array<string,array{name:string,docroot:string,type:string}> */
	private static function userdataDomains(string $dir): array
	{
		$out = array();
		if (!is_dir($dir)) {
			return $out;
		}
		$main = '';
		if (is_file($dir . '/main')) {
			$main = strtolower(trim((string) file_get_contents($dir . '/main')));
		}
		foreach ((array) @scandir($dir) as $name) {
			if (!is_string($name) || $name === '.' || $name === '..' || $name === 'main'
				|| $name === 'cache' || $name === 'cache.json' || str_contains($name, '.')) {
				continue;
			}
			$domain = strtolower($name);
			if (!self::isDomain($domain)) {
				continue;
			}
			$doc = self::userdataDocroot($dir . '/' . $name);
			$type = ($main !== '' && $domain === $main) ? 'main' : 'addon';
			$out[$domain] = array(
				'name' => $domain,
				'docroot' => $doc !== '' ? $doc : ($type === 'main' ? 'public_html' : $domain),
				'type' => $type,
			);
		}
		if ($main !== '' && self::isDomain($main) && !isset($out[$main])) {
			$out[$main] = array('name' => $main, 'docroot' => 'public_html', 'type' => 'main');
		}

		return $out;
	}

	private static function userdataDocroot(string $file): string
	{
		if (!is_file($file)) {
			return '';
		}
		foreach ((array) file($file, FILE_IGNORE_NEW_LINES) as $line) {
			if (preg_match('/^\s*documentroot:\s*(\S+)/i', (string) $line, $m) === 1) {
				$path = str_replace('\\', '/', $m[1]);
				if (preg_match('#/home/[^/]+/(.+)$#', $path, $h) === 1) {
					return $h[1];
				}

				return basename($path);
			}
		}

		return '';
	}

	private static function homeDocroot(string $home, string $doc): string
	{
		$doc = trim(str_replace('\\', '/', $doc), '/');
		if ($doc === '' || str_contains($doc, '..')) {
			return '';
		}
		$cand = $home . '/' . $doc;
		if (is_dir($cand)) {
			return $cand;
		}
		if (is_dir($home . '/' . basename($doc))) {
			return $home . '/' . basename($doc);
		}

		return '';
	}

	private static function firstCpFile(string $root): string
	{
		$dir = $root . '/cp';
		if (!is_dir($dir)) {
			return '';
		}
		foreach ((array) @scandir($dir) as $name) {
			if (is_string($name) && $name !== '.' && $name !== '..' && is_file($dir . '/' . $name)) {
				return $dir . '/' . $name;
			}
		}

		return '';
	}

	private static function packDir(string $pack, string $destTgz): void
	{
		$names = self::dirNames($pack);
		if ($names === array()) {
			throw new KloxoCpanelException('converted pack is empty');
		}
		self::tarCreate($destTgz, $pack, $names);
		if (!is_file($destTgz)) {
			throw new KloxoCpanelException('could not write converted archive');
		}
	}

	/** @param list<string> $names */
	private static function tarCreate(string $tgz, string $cwd, array $names): void
	{
		if ($names === array()) {
			$names = array('.');
		}
		$tar = is_executable('/usr/bin/tar') ? '/usr/bin/tar' : 'tar';
		$argv = array_merge(array($tar, '-czf', $tgz, '-C', $cwd), $names);
		$p = proc_open($argv, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
		if (!is_resource($p)) {
			throw new KloxoCpanelException('could not start tar');
		}
		fclose($pipes[0]);
		$err = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		if (proc_close($p) !== 0) {
			throw new KloxoCpanelException('tar failed: ' . trim((string) $err));
		}
	}

	/** @return list<string> */
	private static function dirNames(string $dir): array
	{
		$out = array();
		foreach ((array) @scandir($dir) as $name) {
			if (is_string($name) && $name !== '.' && $name !== '..') {
				$out[] = $name;
			}
		}

		return $out;
	}

	/** @param list<string> $skip */
	private static function copyTree(string $src, string $dest, array $skip): void
	{
		if (!is_dir($src)) {
			return;
		}
		if (!is_dir($dest) && !@mkdir($dest, 0750, true) && !is_dir($dest)) {
			throw new KloxoCpanelException('could not create ' . $dest);
		}
		$cp = is_executable('/bin/cp') ? '/bin/cp' : (is_executable('/usr/bin/cp') ? '/usr/bin/cp' : '');
		if ($cp !== '') {
			$ok = true;
			foreach ((array) @scandir($src) as $entry) {
				if (!is_string($entry) || $entry === '.' || $entry === '..') {
					continue;
				}
				if (in_array($entry, $skip, true)) {
					continue;
				}
				$from = $src . '/' . $entry;
				if (is_link($from)) {
					continue;
				}
				$p = proc_open(
					array($cp, '-a', $from, $dest . '/' . $entry),
					array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
					$pipes
				);
				if (!is_resource($p)) {
					$ok = false;
					break;
				}
				fclose($pipes[0]);
				stream_get_contents($pipes[1]);
				stream_get_contents($pipes[2]);
				fclose($pipes[1]);
				fclose($pipes[2]);
				if (proc_close($p) !== 0) {
					$ok = false;
					break;
				}
			}
			if ($ok) {
				return;
			}
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		$srcLen = strlen(rtrim($src, '/')) + 1;
		foreach ($it as $f) {
			if (!$f instanceof SplFileInfo || $f->isLink()) {
				continue;
			}
			$rel = substr($f->getPathname(), $srcLen);
			if ($rel === false || $rel === '' || str_contains($rel, '..')) {
				continue;
			}
			$top = explode('/', str_replace('\\', '/', $rel), 2)[0];
			if (in_array($top, $skip, true)) {
				continue;
			}
			$to = $dest . '/' . $rel;
			if ($f->isDir()) {
				if (!is_dir($to)) {
					@mkdir($to, 0750, true);
				}
			} elseif ($f->isFile()) {
				$parent = dirname($to);
				if (!is_dir($parent)) {
					@mkdir($parent, 0750, true);
				}
				@copy($f->getPathname(), $to);
			}
		}
	}

	/**
	 * Scratch space beside the backup. The panel PHP pool uses PrivateTmp,
	 * so a multi-GB cPanel unpack must not land in /tmp.
	 */
	private static function scratchDir(string $archive, string $prefix): string
	{
		$suffix = getmypid() . '-' . bin2hex(random_bytes(4));
		$parent = dirname($archive);
		if ($parent !== '' && $parent !== '.' && is_dir($parent) && is_writable($parent)) {
			$dir = $parent . '/.' . $prefix . $suffix;
			if (@mkdir($dir, 0700, true)) {
				return $dir;
			}
		}
		$dir = sys_get_temp_dir() . '/' . $prefix . $suffix;
		if (@mkdir($dir, 0700, true)) {
			return $dir;
		}

		return '';
	}

	private static function removeTree(string $dir): void
	{
		if ($dir === '' || $dir === '/' || !is_dir($dir) || is_link($dir)) {
			return;
		}
		$rm = is_executable('/bin/rm') ? '/bin/rm' : (is_executable('/usr/bin/rm') ? '/usr/bin/rm' : '');
		if ($rm !== '') {
			$p = proc_open(
				array($rm, '-rf', '--', $dir),
				array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
				$pipes
			);
			if (is_resource($p)) {
				fclose($pipes[0]);
				stream_get_contents($pipes[1]);
				stream_get_contents($pipes[2]);
				fclose($pipes[1]);
				fclose($pipes[2]);
				$code = proc_close($p);
				clearstatcache(true, $dir);
				if ($code === 0 && !is_dir($dir)) {
					return;
				}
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

	private static function safeMember(string $name): bool
	{
		$name = str_replace('\\', '/', $name);
		if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/')
			|| preg_match('#(^|/)\.\.(/|$)#', $name) === 1) {
			return false;
		}

		return true;
	}

	private static function normMember(string $name): string
	{
		$name = str_replace('\\', '/', $name);
		$name = preg_replace('#^\./#', '', $name) ?? $name;

		return trim($name, '/');
	}

	private static function isDomain(string $name): bool
	{
		return preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', strtolower($name)) === 1;
	}

	private static function randomPass(): string
	{
		return rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Aa'), '=');
	}
}
