<?php
			$mess_url = "/display.php?frm_action=list&frm_o_cname=smessage";

			$loginas = $login->nname;
			// Prefer clname; quote via helpers (security WW1).
			$cl = (is_object($login) && method_exists($login, 'getClName'))
				? (string) $login->getClName()
				: ('client-' . (string) $loginas);
			$msgRecvWhere = function_exists('kloxo_sql_like')
				? kloxo_sql_like('text_sent_to_cmlist', $cl, 'csv')
				: ("text_sent_to_cmlist LIKE '%," . str_replace("'", "''", $cl) . ",%'");
			$msgReadWhere = function_exists('kloxo_sql_like')
				? kloxo_sql_like('text_readby_cmlist', $cl, 'csv')
				: ("text_readby_cmlist LIKE '%," . str_replace("'", "''", $cl) . ",%'");
			$ticketWhere = function_exists('kloxo_sql_eq')
				? kloxo_sql_eq('sent_to', $cl)
				: ("sent_to = '" . str_replace("'", "''", $cl) . "'");
			$ticketOpenWhere = function_exists('kloxo_sql_and_eq')
				? kloxo_sql_and_eq(array('sent_to' => $cl, 'state' => 'open'))
				: ($ticketWhere . " AND state = 'open'");

			$total_message_received = db_get_count("smessage", $msgRecvWhere);
			// Unread = sent to me and not read by me. (received - readby went wrong whenever the two counts
			// did not describe the same rows, and a NULL read list must count as unread.)
			$total_message_unreadby = db_get_count("smessage", '(' . $msgRecvWhere . ') AND (text_readby_cmlist IS NULL OR NOT (' . $msgReadWhere . '))');

			$message_text = $login->getKeywordUc('message') . ": {$total_message_unreadby}/{$total_message_received}";

			$total_ticket_received = db_get_count("ticket", $ticketWhere);
			$total_ticket_open = db_get_count("ticket", $ticketOpenWhere);

			$ticket_text = $login->getKeywordUc('ticket') . ": {$total_ticket_open}/{$total_ticket_received}";
			$ticket_unread = 0;
			if (is_object($login) && method_exists($login, 'checkTicketUnread')) {
				try {
					$ticket_unread = (int) $login->checkTicketUnread();
				} catch (Throwable $e) {
					$ticket_unread = 0;
				}
			}
			$ticket_unread_class = ($ticket_unread > 0) ? ' kloxo-has-unread' : '';
			$ticket_unread_dot = ($ticket_unread > 0)
				? '<span class="kloxo-unread-dot" aria-hidden="true"></span>'
				: '';
			$ticket_title = $login->getKeywordUc('ticket_title');
			if ($ticket_unread > 0) {
				$ticket_title .= ' (' . $ticket_unread . ' unread)';
			}
			$notify_unread = 0;
			if (class_exists('KloxoNotifyInbox') && is_object($login) && method_exists($login, 'getClName')) {
				try {
					$notify_unread = KloxoNotifyInbox::unreadCount(null, (string) $login->getClName());
				} catch (Throwable $e) {
					$notify_unread = 0;
				}
			}
			$notify_unread_class = ($notify_unread > 0) ? ' kloxo-has-unread' : '';
			$notify_unread_dot = ($notify_unread > 0)
				? '<span class="kloxo-unread-dot" aria-hidden="true"></span>'
				: '';
			$notify_title = 'Notifications';
			if ($notify_unread > 0) {
				$notify_title .= ' (' . $notify_unread . ' unread)';
			}
			$message_text_esc = htmlspecialchars((string) $message_text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$ticket_text_esc = htmlspecialchars((string) $ticket_text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			$notify_text_esc = htmlspecialchars('Notifications: ' . $notify_unread, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

				<div class="div_fixed_left">
						<a href="<?="/display.php?frm_action=list&frm_o_cname=smessage";?>">
							<div id="div_smessage" class="div_header_message" onMouseOver="this.style.backgroundColor='#fff'; this.style.color='#000';" onMouseOut="this.style.backgroundColor='#3498db'; this.style.color='#fff';" title="<?= htmlspecialchars((string) $login->getKeywordUc('message_title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">&nbsp;<?=$message_text_esc;?>&nbsp;</div>
						</a>
						<a href="<?="/display.php?frm_action=list&frm_o_cname=ticket";?>">
							<div id="div_ticket" class="div_header_message<?= $ticket_unread_class ?>" onMouseOver="this.style.backgroundColor='#fff'; this.style.color='#000';" onMouseOut="this.style.backgroundColor='#3498db'; this.style.color='#fff';" title="<?= htmlspecialchars((string) $ticket_title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">&nbsp;<?=$ticket_text_esc;?>&nbsp;<?= $ticket_unread_dot ?></div>
						</a>
						<a href="/theme/lbin/notify-inbox.php<?= (isset($ghtml) && is_object($ghtml) && isset($ghtml->frm_consumedlogin) && $ghtml->frm_consumedlogin === 'true') ? '?frm_consumedlogin=true' : '' ?>">
							<div id="div_notify" class="div_header_message<?= $notify_unread_class ?>" title="<?= htmlspecialchars($notify_title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">&nbsp;<?= $notify_text_esc ?>&nbsp;<?= $notify_unread_dot ?></div>
						</a>
				</div>
