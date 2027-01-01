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
	public const PAGE = '/display.php?frm_action=show&frm_subaction=notifyinbox';
	public const VIEW = '/display.php?frm_action=show&frm_subaction=notifyview';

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

	public static function consumedOn(): bool
	{
		if (isset($_GET['frm_consumedlogin']) && $_GET['frm_consumedlogin'] === 'true') {
			return true;
		}
		if (isset($_POST['frm_consumedlogin']) && $_POST['frm_consumedlogin'] === 'true') {
			return true;
		}
		global $ghtml;
		if (is_object($ghtml) && isset($ghtml->frm_consumedlogin) && (string) $ghtml->frm_consumedlogin === 'true') {
			return true;
		}

		return false;
	}

	public static function withConsumed(string $url): string
	{
		if ($url === '' || !self::consumedOn() || str_contains($url, 'frm_consumedlogin=')) {
			return $url;
		}

		return $url . (str_contains($url, '?') ? '&' : '?') . 'frm_consumedlogin=true';
	}

	public static function kindOk(string $kind): bool
	{
		return in_array($kind, self::KINDS, true);
	}

	public static function kindLabel(string $kind): string
	{
		return match ($kind) {
			'ticketadd' => 'Ticket added',
			'ticketchange' => 'Ticket changed',
			'addstuff' => 'Account added',
			'deletestuff' => 'Account deleted',
			default => 'Notification',
		};
	}

	public static function kindGroup(string $kind): string
	{
		return ($kind === 'ticketadd' || $kind === 'ticketchange') ? 'ticket' : 'account';
	}

	public static function sourceLabel(string $kind): string
	{
		return self::kindGroup($kind) === 'ticket' ? 'HelpDesk' : 'Accounts';
	}

	public static function viewUrl(int $id): string
	{
		if ($id < 1) {
			return self::PAGE;
		}

		return self::PAGE . '&frm_notification_id=' . $id;
	}

	public static function kindPageUrl(string $kind): string
	{
		if (!self::kindOk($kind)) {
			return self::PAGE;
		}

		return self::PAGE . '&frm_notify_kind=' . rawurlencode($kind);
	}

	public static function readNotifyKind(): string
	{
		global $ghtml;
		if (is_object($ghtml) && isset($ghtml->frm_notify_kind) && is_string($ghtml->frm_notify_kind)) {
			$k = trim($ghtml->frm_notify_kind);

			return self::kindOk($k) ? $k : '';
		}
		if (isset($_GET['frm_notify_kind']) && is_string($_GET['frm_notify_kind'])) {
			$k = trim($_GET['frm_notify_kind']);

			return self::kindOk($k) ? $k : '';
		}

		return '';
	}

	public static function readNotificationId(): int
	{
		global $ghtml;
		if (is_object($ghtml) && isset($ghtml->frm_notification_id)) {
			return (int) $ghtml->frm_notification_id;
		}
		if (isset($_GET['frm_notification_id'])) {
			return (int) $_GET['frm_notification_id'];
		}

		return 0;
	}

	public static function summaryShort(string $title, string $body): string
	{
		if (preg_match('/:\s*(.+)$/u', $title, $m)) {
			$s = trim($m[1]);
			if ($s !== '') {
				return self::clip($s, 88);
			}
		}
		$flat = trim(preg_replace('/\s+/', ' ', $body) ?? '');
		if ($flat !== '') {
			return self::clip($flat, 88);
		}

		return self::clip($title, 88);
	}

	public static function relatedActionLabel(string $kind): string
	{
		return match ($kind) {
			'ticketadd', 'ticketchange' => 'Open ticket',
			'addstuff' => 'Open account',
			'deletestuff' => 'View accounts',
			default => 'Open related item',
		};
	}

	/** @param array{id:int,recipient:string,kind:string,title:string,body:string,href:string,unread:bool,created_at:int} $item
	 *  @return array{ok:bool,id:int,kind:string,group:string,kind_label:string,source_label:string,title:string,body:string,when:string,related_href:string,related_label:string,kind_all_href:string,kind_all_label:string} */
	public static function viewData(array $item): array
	{
		$kind = $item['kind'];

		return [
			'ok' => true,
			'id' => $item['id'],
			'kind' => $kind,
			'group' => self::kindGroup($kind),
			'kind_label' => self::kindLabel($kind),
			'source_label' => self::sourceLabel($kind),
			'title' => $item['title'],
			'body' => $item['body'],
			'when' => self::whenLabel($item['created_at']),
			'related_href' => self::withConsumed($item['href']),
			'related_label' => self::relatedActionLabel($kind),
			'kind_all_href' => self::withConsumed(self::kindPageUrl($kind)),
			'kind_all_label' => 'See all ' . self::kindLabel($kind),
		];
	}

	public static function agoLabel(int $createdAt, ?int $now = null): string
	{
		if ($createdAt < 1) {
			return '';
		}
		$now = $now ?? time();
		$d = max(0, $now - $createdAt);
		if ($d < 60) {
			return 'just now';
		}
		if ($d < 3600) {
			return (int) floor($d / 60) . ' min ago';
		}
		if ($d < 86400) {
			$h = (int) floor($d / 3600);

			return $h . ($h === 1 ? ' hour ago' : ' hours ago');
		}
		if ($d < 86400 * 30) {
			$dd = (int) floor($d / 86400);

			return $dd . ($dd === 1 ? ' day ago' : ' days ago');
		}
		if ($d < 86400 * 365) {
			$mm = (int) floor($d / (86400 * 30));

			return $mm . ($mm === 1 ? ' month ago' : ' months ago');
		}
		$yy = (int) floor($d / (86400 * 365));

		return $yy . ($yy === 1 ? ' year ago' : ' years ago');
	}

	public static function bucketLabel(int $createdAt, ?int $now = null): string
	{
		if ($createdAt < 1) {
			return 'Earlier';
		}
		$now = $now ?? time();
		$d = max(0, $now - $createdAt);
		if ($d < 86400) {
			return 'Today';
		}
		if ($d < 86400 * 2) {
			return 'Yesterday';
		}
		if ($d < 86400 * 7) {
			return 'This week';
		}
		if ($d < 86400 * 31) {
			return 'This month';
		}

		return 'Earlier';
	}

	public static function whenLabel(int $createdAt): string
	{
		if ($createdAt < 1) {
			return '';
		}
		$day = date('Y-m-d', $createdAt);
		$today = date('Y-m-d');
		$yesterday = date('Y-m-d', time() - 86400);
		$clock = date('H:i', $createdAt);
		if ($day === $today) {
			return 'Today, ' . $clock;
		}
		if ($day === $yesterday) {
			return 'Yesterday, ' . $clock;
		}

		return date('Y-m-d', $createdAt) . ', ' . $clock;
	}

	/** @return array{unread:int,all:string,items:list<array{id:int,kind:string,group:string,source_label:string,kind_label:string,summary:string,when:string,ts:int,unread:bool,open:string}>} */
	public static function payload(?PDO $pdo, string $recipient, int $limit = 20): array
	{
		$items = [];
		foreach (self::listFor($pdo, $recipient, $limit) as $item) {
			$items[] = self::itemCard($item);
		}

		return [
			'unread' => self::unreadCount($pdo, $recipient),
			'all' => self::withConsumed(self::PAGE),
			'items' => $items,
		];
	}

	/** @param array{id:int,recipient:string,kind:string,title:string,body:string,href:string,unread:bool,created_at:int} $item
	 *  @return array{id:int,kind:string,group:string,source_label:string,kind_label:string,summary:string,when:string,ts:int,unread:bool,open:string} */
	private static function itemCard(array $item): array
	{
		return [
			'id' => $item['id'],
			'kind' => $item['kind'],
			'group' => self::kindGroup($item['kind']),
			'source_label' => self::sourceLabel($item['kind']),
			'kind_label' => self::kindLabel($item['kind']),
			'summary' => self::summaryShort($item['title'], $item['body']),
			'when' => self::whenLabel($item['created_at']),
			'ts' => $item['created_at'],
			'unread' => $item['unread'],
			'open' => '#',
		];
	}

	public static function printPage(string $recipient, string $token): void
	{
		$kindFilter = self::readNotifyKind();
		$rows = self::listNewest(null, $recipient, 100);
		$unread = self::unreadCount(null, $recipient);
		$ticketN = 0;
		$accountN = 0;
		$items = [];
		foreach ($rows as $row) {
			$group = self::kindGroup($row['kind']);
			if ($group === 'ticket') {
				$ticketN++;
			} else {
				$accountN++;
			}
			if ($kindFilter !== '' && $row['kind'] !== $kindFilter) {
				continue;
			}
			$card = self::itemCard($row);
			$items[] = [
				'id' => $card['id'],
				'kind' => $card['kind'],
				'group' => $card['group'],
				'source_label' => $card['source_label'],
				'kind_label' => $card['kind_label'],
				'summary' => $card['summary'],
				'ts' => $card['ts'],
				'unread' => $card['unread'],
				'open' => $card['open'],
			];
		}
		$filteredUnread = 0;
		foreach ($items as $it) {
			if ($it['unread']) {
				$filteredUnread++;
			}
		}
		$pendingOpen = self::readNotificationId();
		$esc = static function (string $text): string {
			return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$now = time();
		$bell = '<svg class="bk-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9"/><path d="M10 21a2 2 0 0 0 4 0"/></svg>';
		$searchIc = '<svg class="nf-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>';
		$refreshIc = '<svg class="nf-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v4h-4"/></svg>';
		$checkIc = '<svg class="nf-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4 10-10"/></svg>';
		$ticketIc = '<svg class="nf-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9a2 2 0 0 0 0 6v3h18v-3a2 2 0 0 1 0-6V6H3v3Z"/><path d="M13 6v12"/></svg>';
		$userIc = '<svg class="nf-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.6-4 3.2-6 7-6s6.4 2 7 6"/></svg>';
		$emptyIc = '<svg class="nf-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9"/><path d="M10 21a2 2 0 0 0 4 0"/></svg>';
		$pageTitle = $kindFilter !== '' ? self::kindLabel($kindFilter) : 'Notifications';
		$lead = $kindFilter !== ''
			? 'All ' . strtolower(self::kindLabel($kindFilter)) . ' events from Notification Configure.'
			: ($unread > 0
				? 'Ticket and account events from Notification Configure. Open one to read the full message.'
				: 'Ticket and account events from Notification Configure. You are up to date.');
		$listUnread = $kindFilter !== '' ? $filteredUnread : $unread;
		$pack = [
			'unread' => $unread,
			'tickets' => $ticketN,
			'accounts' => $accountN,
			'items' => $items,
			'kind' => $kindFilter,
		];
		?>
		<main class="nf<?= $kindFilter !== '' ? ' nf-kind-filter' : '' ?>" id="kloxo-notify-board"<?= $kindFilter !== '' ? ' data-nf-kind="' . $esc($kindFilter) . '"' : '' ?>>
			<script type="application/json" id="kloxo-notify-data"><?= json_encode($pack, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
			<?php if ($pendingOpen > 0) { ?><script type="application/json" id="kloxo-notify-open"><?= (int) $pendingOpen ?></script><?php } ?>
			<div class="bk-hero nf-hero">
				<div class="bk-hero-top">
					<div class="bk-hero-badge"><?= $bell ?></div>
					<div class="bk-hero-txt">
						<?php if ($kindFilter !== '') { ?>
						<p class="nf-kind-back"><a href="<?= $esc(self::withConsumed(self::PAGE)) ?>">&larr; All notification types</a></p>
						<?php } ?>
						<h2><?= $esc($pageTitle) ?></h2>
						<p><?= $esc($lead) ?></p>
					</div>
					<?php if ($listUnread > 0 && $kindFilter === '') { ?>
					<div class="nf-hero-act">
						<form method="post" action="<?= $esc(self::withConsumed('/theme/lbin/notify-inbox.php')) ?>">
							<input type="hidden" name="frm_token" value="<?= $esc($token) ?>">
							<input type="hidden" name="act" value="readall">
							<?php if (self::consumedOn()) { ?><input type="hidden" name="frm_consumedlogin" value="true"><?php } ?>
							<button class="nf-new" type="submit"><?= $checkIc ?><span>Mark all read</span></button>
						</form>
					</div>
					<?php } ?>
				</div>
				<div class="bk-chips">
					<div class="bk-chip<?= $listUnread > 0 ? ' bk-on' : '' ?>"><em>Unread</em><b><?= (int) $listUnread ?></b></div>
					<?php if ($kindFilter === '') { ?>
					<div class="bk-chip"><em>Tickets</em><b><?= (int) $ticketN ?></b></div>
					<div class="bk-chip"><em>Accounts</em><b><?= (int) $accountN ?></b></div>
					<?php } ?>
					<div class="bk-chip"><em>Total</em><b><?= count($items) ?></b></div>
				</div>
			</div>
			<div class="nf-bar">
				<div class="nf-seg" role="tablist">
					<button class="nf-seg-b nf-seg-on" type="button" data-f="all"><span>All</span><i><?= count($items) ?></i></button>
					<button class="nf-seg-b" type="button" data-f="unread"><span>Unread</span><i><?= (int) $listUnread ?></i></button>
					<?php if ($kindFilter === '') { ?>
					<button class="nf-seg-b" type="button" data-f="ticket"><span>Tickets</span><i><?= (int) $ticketN ?></i></button>
					<button class="nf-seg-b" type="button" data-f="account"><span>Accounts</span><i><?= (int) $accountN ?></i></button>
					<?php } ?>
				</div>
				<label class="nf-search"><?= $searchIc ?>
					<input type="search" placeholder="Search notifications" aria-label="Search notifications" autocomplete="off">
				</label>
				<div class="nf-tools">
					<a class="nf-tool" href="<?= $esc(self::withConsumed(self::PAGE)) ?>"><?= $refreshIc ?><span>Refresh</span></a>
				</div>
			</div>
			<?php if ($items === []) { ?>
			<div class="nf-empty">
				<div class="nf-empty-ic"><?= $emptyIc ?></div>
				<h3>No notifications yet</h3>
				<p>Ticket and account events from Notification Configure appear here.</p>
			</div>
			<?php } else { ?>
			<div class="nf-list" role="list">
				<?php
				$lastBucket = '';
				foreach ($items as $item) {
					$bucket = self::bucketLabel((int) $item['ts'], $now);
					if ($bucket !== $lastBucket) {
						echo '<div class="nf-group" data-group="' . $esc($bucket) . '">' . $esc($bucket) . '</div>';
						$lastBucket = $bucket;
					}
					$hay = strtolower($item['kind_label'] . ' ' . $item['source_label'] . ' ' . $item['summary']);
					$icon = $item['group'] === 'ticket' ? $ticketIc : $userIc;
					?>
				<article class="nf-item nf-k-<?= $esc($item['kind']) ?> nf-g-<?= $esc($item['group']) ?><?= $item['unread'] ? ' nf-unread' : '' ?>" role="listitem" data-group="<?= $esc($item['group']) ?>" data-unread="<?= $item['unread'] ? '1' : '0' ?>" data-bucket="<?= $esc($bucket) ?>" data-hay="<?= $esc($hay) ?>">
					<a class="nf-main" href="#" data-notify-id="<?= (int) $item['id'] ?>" data-kloxo-nobusy="1">
						<span class="nf-avs"><span class="nf-av nf-av-<?= $esc($item['group']) ?>"><?= $icon ?></span></span>
						<span class="nf-cbody">
							<span class="nf-top">
								<span class="nf-from nf-src nf-src-<?= $esc($item['group']) ?>"><?= $esc($item['source_label']) ?></span>
								<?php if ($item['unread']) { ?><span class="nf-new-pill">New</span><?php } ?>
								<time class="nf-time" datetime="<?= $esc(gmdate('c', (int) $item['ts'])) ?>"><?= $esc(self::agoLabel((int) $item['ts'], $now)) ?></time>
							</span>
							<span class="nf-subj"><?= $esc($item['summary']) ?></span>
							<span class="nf-meta">
								<span class="nf-pill nf-pill-<?= $esc($item['kind']) ?>"><?= $esc($item['kind_label']) ?></span>
								<span class="nf-id">#<?= (int) $item['id'] ?></span>
							</span>
						</span>
					</a>
				</article>
					<?php
				}
				?>
			</div>
			<div class="nf-empty nf-empty-filter" hidden>
				<div class="nf-empty-ic"><?= $emptyIc ?></div>
				<h3>Nothing matches</h3>
				<p>Try another filter or search.</p>
			</div>
			<?php } ?>
		</main>
		<?php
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
	public static function listNewest(?PDO $pdo, string $recipient, int $limit = 100): array
	{
		return self::listOrdered($pdo, $recipient, $limit, 'created_at DESC, id DESC');
	}

	/** @return list<array{id:int,recipient:string,kind:string,title:string,body:string,href:string,unread:bool,created_at:int}> */
	public static function listFor(?PDO $pdo, string $recipient, int $limit = 100): array
	{
		return self::listOrdered($pdo, $recipient, $limit, 'unread DESC, created_at DESC, id DESC');
	}

	/** @return list<array{id:int,recipient:string,kind:string,title:string,body:string,href:string,unread:bool,created_at:int}> */
	private static function listOrdered(?PDO $pdo, string $recipient, int $limit, string $order): array
	{
		if (!self::recipientOk($recipient)) {
			return [];
		}
		$limit = max(1, min(200, $limit));
		$order = $order === 'created_at DESC, id DESC' ? $order : 'unread DESC, created_at DESC, id DESC';
		$pdo = self::pdo($pdo);
		self::ensure($pdo);
		$st = $pdo->prepare(
			'SELECT id, recipient, kind, title, body, href, unread, created_at
			 FROM kloxo_notify WHERE recipient = :r
			 ORDER BY ' . $order . ' LIMIT ' . $limit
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
