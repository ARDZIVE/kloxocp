<?php
declare(strict_types=1);

/**
 * Mail Server Settings for Exim: SMTP protection via KloxoMailPolicy, and
 * first-tab fields (hostname / size / DKIM) via KloxoMail → mail.ini + apply.
 * Selected by Switch Program > SMTP (pg_servermail resolves to pg_smtp).
 */
class Servermail__Exim extends lxDriverClass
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
			KloxoMailPolicy::applyOrThrow($this->main, 'exim');
		}
	}
}
