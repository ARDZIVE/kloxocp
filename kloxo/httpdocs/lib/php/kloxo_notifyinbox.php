<?php
declare(strict_types=1);

/**
 * In-panel inbox for the four Notification Configure events:
 * ticket added, ticket changed, client added, client deleted.
 * Tickets and panel messages stay on their own lists.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoNotifyInbox
{
	public const KINDS = ['ticketadd', 'ticketchange', 'addstuff', 'deletestuff'];
	public const KEEP = 200;

	public static function recipientOk(string $recipient): bool
	{
		return preg_match('/^[A-Za-z0-9][A-Za-z0-9._@-]{0,127}$/', $recipient) === 1;
	}

	public static function hrefOk(string $href): bool
	{
		if ($href === '' || strlen($href) > 400) {
			return false;
		}
		if (!str_starts_with($href, '/display.php?frm_action=')) {
			return false;
		}

		return preg_match('/^[A-Za-z0-9._~:\/?&=%\\[\\]-]+$/', $href) === 1;
	}

	public static function kindOk(string $kind): bool
	{
		return in_array($kind, self::KINDS, true);
	}

	/** @return array{id:int,recipient:string,kind:string,title:string,body:string,href:string,unread:bool,created_at:int}|null */
	public static function add(?PDO $pdo, string $recipient, string $kind, string $title, string $body, string $href): ?array
	{
		$recipient = trim($recipient);
		$kind = trim($kind);
		$title = self::clip($title, 180);
		$body = self::clip($body, 2000);
		$href = trim($href);
		if (!self::recipientOk($recipient) || !self::kindOk($kind) || $title === '' || !self::hrefOk($href)) {
			return null;
		}
		$pdo = self::pdo($pdo);
		self::ensure($pdo);
		$now = time();
		$st = $pdo->prepare(
			'INSERT INTO kloxo_notify (recipient, kind, title, body, href, unread, created_at)
			 VALUES (:r, :k, :t, :b, :h, 1, :c)'
		);
		$st->execute([
			':r' => $recipient,
			':k' => $kind,
			':t' => $title,
			':b' => $body,
			':h' => $href,
			':c' => $now,
		]);
		$id = (int) $pdo->lastInsertId();
		self::trim($pdo, $recipient);

		return [
			'id' => $id,
			'recipient' => $recipient,
			'kind' => $kind,
			'title' => $title,
			'body' => $body,
			'href' => $href,
			'unread' => true,
			'created_at' => $now,
		];
	}

	public static function unreadCount(?PDO $pdo, string $recipient): int
	{
		if (!self::recipientOk($recipient)) {
			return 0;
		}
		try {
			$pdo = self::pdo($pdo);
			self::ensure($pdo);
			$st = $pdo->prepare('SELECT COUNT(*) FROM kloxo_notify WHERE recipient = :r AND unread = 1');
			$st->execute([':r' => $recipient]);

			return (int) $st->fetchColumn();
		} catch (Throwable $e) {
			return 0;
		}
	}

	/** @return list<array{id:int,recipient:string,kind:string,title:string,body:string,href:string,unread:bool,created_at:int}> */
	public static function listFor(?PDO $pdo, string $recipient, int $limit = 100): array
	{
		if (!self::recipientOk($recipient)) {
			return [];
		}
		$limit = max(1, min(200, $limit));
		$pdo = self::pdo($pdo);
		self::ensure($pdo);
		$st = $pdo->prepare(
			'SELECT id, recipient, kind, title, body, href, unread, created_at
			 FROM kloxo_notify WHERE recipient = :r
			 ORDER BY unread DESC, created_at DESC, id DESC LIMIT ' . $limit
		);
		$st->execute([':r' => $recipient]);
		$out = [];
		foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$item = self::row($row);
			if ($item !== null) {
				$out[] = $item;
			}
		}

		return $out;
	}

	/** @return array{id:int,recipient:string,kind:string,title:string,body:string,href:string,unread:bool,created_at:int}|null */
	public static function open(?PDO $pdo, string $recipient, int $id): ?array
	{
		if (!self::recipientOk($recipient) || $id < 1) {
			return null;
		}
		$pdo = self::pdo($pdo);
		self::ensure($pdo);
		$st = $pdo->prepare(
			'SELECT id, recipient, kind, title, body, href, unread, created_at
			 FROM kloxo_notify WHERE id = :i AND recipient = :r'
		);
		$st->execute([':i' => $id, ':r' => $recipient]);
		$row = $st->fetch(PDO::FETCH_ASSOC);
		$item = is_array($row) ? self::row($row) : null;
		if ($item === null) {
			return null;
		}
		$up = $pdo->prepare('UPDATE kloxo_notify SET unread = 0 WHERE id = :i AND recipient = :r');
		$up->execute([':i' => $id, ':r' => $recipient]);
		$item['unread'] = false;

		return $item;
	}

	public static function markAllRead(?PDO $pdo, string $recipient): int
	{
		if (!self::recipientOk($recipient)) {
			return 0;
		}
		$pdo = self::pdo($pdo);
		self::ensure($pdo);
		$st = $pdo->prepare('UPDATE kloxo_notify SET unread = 0 WHERE recipient = :r AND unread = 1');
		$st->execute([':r' => $recipient]);

		return $st->rowCount();
	}

	public static function ticketHref(object $account, string $ticketId): string
	{
		$name = isset($account->nname) ? (string) $account->nname : '';
		$class = 'client';
		if (method_exists($account, 'get__table')) {
			$got = (string) $account->get__table();
			if ($got !== '') {
				$class = $got;
			}
		}
		if (!preg_match('/^[A-Za-z0-9._@-]+$/', $name) || !preg_match('/^[A-Za-z0-9._-]+$/', $ticketId)
			|| !preg_match('/^[a-z0-9_]+$/', $class)) {
			return '/display.php?frm_action=list&frm_o_cname=ticket';
		}

		return '/display.php?frm_action=show'
			. '&frm_o_o[0][class]=' . rawurlencode($class)
			. '&frm_o_o[0][nname]=' . rawurlencode($name)
			. '&frm_o_o[1][class]=ticket'
			. '&frm_o_o[1][nname]=' . rawurlencode($ticketId);
	}

	public static function clientHref(object $parent, string $clientName, bool $deleted): string
	{
		$parentName = isset($parent->nname) ? (string) $parent->nname : '';
		if (!preg_match('/^[A-Za-z0-9._@-]+$/', $parentName)) {
			return '/display.php?frm_action=list&frm_o_cname=client';
		}
		if ($deleted || !preg_match('/^[A-Za-z0-9._@-]+$/', $clientName)) {
			return '/display.php?frm_action=list'
				. '&frm_o_o[0][class]=client'
				. '&frm_o_o[0][nname]=' . rawurlencode($parentName)
				. '&frm_o_cname=client';
		}

		return '/display.php?frm_action=show'
			. '&frm_o_o[0][class]=client'
			. '&frm_o_o[0][nname]=' . rawurlencode($parentName)
			. '&frm_o_o[1][class]=client'
			. '&frm_o_o[1][nname]=' . rawurlencode($clientName);
	}

	public static function recordTicket(object $account, string $action, string $ticketId, string $subject, string $actxt, string $message): void
	{
		$kind = $action === 'ticketadd' ? 'ticketadd' : 'ticketchange';
		$who = method_exists($account, 'getClName') ? (string) $account->getClName() : '';
		static $seen = [];
		$key = $who . '|' . $ticketId . '|' . $kind;
		if (isset($seen[$key])) {
			return;
		}
		$seen[$key] = true;
		$title = $kind === 'ticketadd' ? 'Ticket added' : 'Ticket changed';
		if ($subject !== '') {
			$title .= ': ' . $subject;
		}
		$body = 'A ticket ' . $actxt . "\n" . $message;
		try {
			self::add(null, $who, $kind, $title, $body, self::ticketHref($account, $ticketId));
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'notify inbox ticket: ' . $e->getMessage());
			}
		}
	}

	public static function recordAccount(object $parent, object $child, string $type): void
	{
		$kind = $type === 'delete' ? 'deletestuff' : 'addstuff';
		$who = method_exists($parent, 'getClName') ? (string) $parent->getClName() : '';
		$childName = isset($child->nname) ? (string) $child->nname : '';
		$parentName = isset($parent->nname) ? (string) $parent->nname : '';
		$class = method_exists($child, 'get__table') ? (string) $child->get__table() : 'client';
		$title = $kind === 'deletestuff' ? 'Account deleted' : 'Account added';
		if ($childName !== '') {
			$title .= ': ' . $childName;
		}
		$body = $kind === 'deletestuff'
			? "$class $childName has been deleted from your account $parentName"
			: "$class $childName has been added to your account $parentName";
		try {
			self::add(null, $who, $kind, $title, $body, self::clientHref($parent, $childName, $kind === 'deletestuff'));
		} catch (Throwable $e) {
			if (function_exists('log_log')) {
				log_log('error', 'notify inbox account: ' . $e->getMessage());
			}
		}
	}

	private static function clip(string $text, int $max): string
	{
		$text = trim(preg_replace("/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F]/", '', $text) ?? '');
		if (strlen($text) <= $max) {
			return $text;
		}

		return substr($text, 0, $max);
	}

	/** @param array<string,mixed> $row */
	private static function row(array $row): ?array
	{
		$id = (int) ($row['id'] ?? 0);
		$recipient = (string) ($row['recipient'] ?? '');
		$kind = (string) ($row['kind'] ?? '');
		$href = (string) ($row['href'] ?? '');
		if ($id < 1 || !self::recipientOk($recipient) || !self::kindOk($kind) || !self::hrefOk($href)) {
			return null;
		}

		return [
			'id' => $id,
			'recipient' => $recipient,
			'kind' => $kind,
			'title' => (string) ($row['title'] ?? ''),
			'body' => (string) ($row['body'] ?? ''),
			'href' => $href,
			'unread' => ((int) ($row['unread'] ?? 0)) === 1,
			'created_at' => (int) ($row['created_at'] ?? 0),
		];
	}

	private static function trim(PDO $pdo, string $recipient): void
	{
		$st = $pdo->prepare('SELECT COUNT(*) FROM kloxo_notify WHERE recipient = :r');
		$st->execute([':r' => $recipient]);
		$n = (int) $st->fetchColumn();
		if ($n <= self::KEEP) {
			return;
		}
		$drop = $n - self::KEEP;
		$ids = $pdo->prepare(
			'SELECT id FROM kloxo_notify WHERE recipient = :r ORDER BY created_at ASC, id ASC LIMIT ' . $drop
		);
		$ids->execute([':r' => $recipient]);
		$del = $pdo->prepare('DELETE FROM kloxo_notify WHERE id = :i AND recipient = :r');
		foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
			$del->execute([':i' => (int) $id, ':r' => $recipient]);
		}
	}

	private static function pdo(?PDO $pdo): PDO
	{
		if ($pdo instanceof PDO) {
			return $pdo;
		}
		if (!class_exists('KloxoStore')) {
			require_once __DIR__ . '/storage/KloxoStore.php';
		}

		return KloxoStore::panel(true);
	}

	private static function ensure(PDO $pdo): void
	{
		static $done = [];
		$id = spl_object_id($pdo);
		if (isset($done[$id])) {
			return;
		}
		$pdo->exec(
			'CREATE TABLE IF NOT EXISTS kloxo_notify (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				recipient TEXT NOT NULL,
				kind TEXT NOT NULL,
				title TEXT NOT NULL,
				body TEXT NOT NULL,
				href TEXT NOT NULL,
				unread INTEGER NOT NULL DEFAULT 1,
				created_at INTEGER NOT NULL
			)'
		);
		$pdo->exec('CREATE INDEX IF NOT EXISTS kloxo_notify_recip ON kloxo_notify (recipient, unread, created_at)');
		$done[$id] = true;
	}
}
