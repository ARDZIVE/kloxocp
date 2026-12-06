<?php
declare(strict_types=1);

/**
 * Mail Server Settings for Postfix: the SMTP protection (the Spamdyke replacement)
 * is rendered by `kloxo-mail policy:apply --mta=postfix` (see lib/php/kloxo_mailpolicy.php).
 * Selected by Switch Program > SMTP (pg_servermail resolves to pg_smtp).
 */
class Servermail__Postfix extends lxDriverClass
{
	function dbactionAdd()
	{
	}

	function dbactionDelete()
	{
	}

	function dbactionUpdate($subaction)
	{
		if ($subaction === 'update') {
			$r = KloxoMail::applyServerSettings($this->main);
			if (empty($r['ok'])) {
				$msg = 'Mail server settings could not be applied: ' . (string) ($r['error'] ?? '');
				throw class_exists('lxException') ? new lxException($msg, '', '') : new RuntimeException($msg);
			}
		}
		if (in_array($subaction, KloxoMailPolicy::SUBACTIONS, true)) {
			KloxoMailPolicy::applyOrThrow($this->main, 'postfix');
		}
	}
}
