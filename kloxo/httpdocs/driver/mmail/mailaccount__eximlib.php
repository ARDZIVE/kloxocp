<?php
declare(strict_types=1);

/**
 * Mailbox create/update/delete → kloxo-mail mailbox:* (Argon2id in mail DB).
 */
class Mailaccount__Exim extends lxDriverClass
{
	function dbactionAdd()
	{
		$email = strtolower(trim((string) ($this->main->nname ?? '')));
		if ($email === '' || !str_contains($email, '@')) {
			return;
		}
		[, $domain] = array_pad(explode('@', $email, 2), 2, '');
		$domain = strtolower($domain);
		$dkim = true;
		try {
			$flag = db_get_value('servermail', (string) ($this->main->syncserver ?? 'localhost'), 'domainkey_flag');
			$dkim = isOn($flag) || $flag === '' || $flag === null;
		} catch (Throwable $e) {
			$dkim = true;
		}
		$dr = KloxoMail::ensureDomain($domain, $dkim);
		if (empty($dr['ok'])) {
			$msg = 'Could not provision mail domain for mailbox: ' . (string) ($dr['err'] ?? '');
			throw class_exists('lxException') ? new lxException($msg, '', $domain) : new RuntimeException($msg);
		}
		$pass = (string) ($this->main->realpass ?? '');
		if ($pass === '' && isset($this->main->password) && is_string($this->main->password)
			&& !str_starts_with($this->main->password, '{') && strlen($this->main->password) < 200) {
			// Prefer realpass; never send an Argon/crypt hash as the mailbox password.
			$pass = '';
		}
		if ($pass === '') {
			$msg = 'Mailbox password missing for kloxo-mail (realpass)';
			throw class_exists('lxException') ? new lxException($msg, 'password', $email) : new RuntimeException($msg);
		}
		$quota = 0;
		if (isset($this->main->priv) && is_object($this->main->priv) && isset($this->main->priv->totaldisk_usage)
			&& is_numeric($this->main->priv->totaldisk_usage)) {
			$quota = (int) $this->main->priv->totaldisk_usage;
		}
		$r = KloxoMail::ensureMailbox($email, $pass, $quota);
		if (empty($r['ok'])) {
			$msg = 'Could not create mailbox: ' . (string) ($r['err'] ?? 'kloxo-mail failed');
			throw class_exists('lxException') ? new lxException($msg, '', $email) : new RuntimeException($msg);
		}
		$this->syncDeliverabilityDns($domain);
	}

	function dbactionDelete()
	{
		$email = strtolower(trim((string) ($this->main->nname ?? '')));
		if ($email === '') {
			return;
		}
		KloxoMail::run(['mailbox:del', $email]);
	}

	function dbactionUpdate($subaction)
	{
		$email = strtolower(trim((string) ($this->main->nname ?? '')));
		if ($email === '') {
			return;
		}
		if ($subaction === 'password' || $subaction === 'update') {
			$pass = (string) ($this->main->realpass ?? '');
			if ($pass !== '') {
				$r = KloxoMail::run(['mailbox:passwd', $email, '--password-env=KLOXO_MAIL_PASS'], '', $pass);
				if (empty($r['ok'])) {
					$msg = 'Could not update mailbox password: ' . (string) ($r['err'] ?? '');
					throw class_exists('lxException') ? new lxException($msg, 'password', $email) : new RuntimeException($msg);
				}
			}
		}
	}

	private function syncDeliverabilityDns(string $domain): void
	{
		try {
			$parent = $this->main->getParentO();
			$dom = null;
			if (is_object($parent) && method_exists($parent, 'getParentO')) {
				// mmail → domain
				$dom = $parent->getParentO();
			}
			if (!is_object($dom) || !method_exists($dom, 'getObject')) {
				return;
			}
			$dns = $dom->getObject('dns');
			if (!is_object($dns)) {
				return;
			}
			$ip = KloxoMail::primaryIpv4();
			if (KloxoMail::syncDnsObject($dns, $domain, $ip) && method_exists($dns, 'was')) {
				$dns->was();
			}
		} catch (Throwable $e) {
			log_log('mail', 'deliverability DNS sync: ' . $e->getMessage());
		}
	}
}
